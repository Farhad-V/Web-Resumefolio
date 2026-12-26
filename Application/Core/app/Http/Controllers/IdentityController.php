<?php

namespace App\Http\Controllers;

use App\Identity\ActorKeys;
use App\Identity\Authority;
use App\Identity\LocalIdentity;
use App\Identity\OAuthToken;
use App\Models\User;
use App\Support\DomainUuid;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Ramsey\Uuid\Uuid;

class IdentityController extends Controller
{
    private function settings(): void
    {
        foreach (['issuer', 'redirect'] as $name) {
            $url = config('identity.'.$name);
            $valid = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && ! parse_url($url, PHP_URL_USER) && ! parse_url($url, PHP_URL_QUERY) && ! parse_url($url, PHP_URL_FRAGMENT);
            $secure = parse_url($url, PHP_URL_SCHEME) === 'https';
            $fixture = app()->environment('testing') && in_array(parse_url($url, PHP_URL_HOST), ['identity-core', 'identity-forge'], true);
            abort_unless($valid && ($secure || $fixture || LocalIdentity::enabled()), 503);
        }
        abort_unless(Uuid::isValid(config('identity.client_id')) && strlen(config('identity.status_secret')) >= 32, 503);
    }

    public function authorize(Request $request, AuthorizationServer $server)
    {
        $this->settings();
        abort_unless(array_diff(array_keys($request->query()), ['client_id', 'redirect_uri', 'response_type', 'scope', 'state', 'code_challenge', 'code_challenge_method', 'approval_prompt']) === [], 422);
        abort_unless(in_array($request->query('approval_prompt'), [null, 'auto'], true), 400);
        $challenge = $request->query('code_challenge');
        $state = $request->query('state');
        abort_unless($request->query('client_id') === config('identity.client_id') && $request->query('redirect_uri') === config('identity.redirect')
            && $request->query('response_type') === 'code' && $request->query('scope') === 'identity'
            && $request->query('code_challenge_method') === 'S256'
            && is_string($challenge) && preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge)
            && is_string($state) && preg_match('/\A[A-Za-z0-9_-]{32,128}\z/', $state), 400);

        return DB::transaction(function () use ($request, $server) {
            $user = Authority::user($request->user()->getAuthIdentifier());
            $authorization = $server->validateAuthorizationRequest((new ServerRequest('GET', config('identity.issuer').'/identity/authorize'))->withQueryParams($request->query()));
            $authorization->setUser(new \Laravel\Passport\Bridge\User($user->getAuthIdentifier()));
            $authorization->setAuthorizationApproved(true);
            $response = $server->completeAuthorizationRequest($authorization, new Response);

            return redirect()->away($response->getHeaderLine('Location'))->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
        });
    }

    public function token(Request $request, AuthorizationServer $server)
    {
        $this->settings();
        abort_unless(array_diff(array_keys($request->all()), ['grant_type', 'client_id', 'redirect_uri', 'code', 'code_verifier']) === []
            && $request->input('grant_type') === 'authorization_code' && $request->input('client_id') === config('identity.client_id')
            && $request->input('redirect_uri') === config('identity.redirect'), 400);
        $request->validate(['code' => 'required|string|max:8192', 'code_verifier' => ['required', 'string', 'regex:/\A[A-Za-z0-9._~-]{43,128}\z/']]);
        try {
            return DB::transaction(function () use ($request, $server) {
                $response = $server->respondToAccessTokenRequest((new ServerRequest('POST', config('identity.issuer').'/api/identity/token'))->withParsedBody($request->all()), new Response);

                return response((string) $response->getBody(), $response->getStatusCode(), ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
            });
        } catch (OAuthServerException) {
            return response()->json(['error' => 'invalid_grant'], 400)->header('Cache-Control', 'no-store');
        }
    }

    private function credential(Request $request): array
    {
        $this->settings();
        try {
            $psr = (new ServerRequest('GET', config('identity.issuer').'/api/identity/user-info'))->withHeader('Authorization', 'Bearer '.$request->bearerToken());
            $attributes = app(ResourceServer::class)->validateAuthenticatedRequest($psr)->getAttributes();
            abort_unless(($attributes['oauth_client_id'] ?? null) === config('identity.client_id')
                && ($attributes['oauth_scopes'] ?? []) === ['identity'], 401);
            $token = OAuthToken::query()->whereKey($attributes['oauth_access_token_id'])->firstOrFail();
            $user = Authority::user($attributes['oauth_user_id']);

            return [$user, $token];
        } catch (OAuthServerException) {
            abort(401, 'Invalid identity credential.');
        }
    }

    public function userInfo(Request $request)
    {
        abort_unless($request->all() === [], 422);

        return DB::transaction(function () use ($request) {
            [$user,$token] = $this->credential($request);
            $active = Authority::current($user, (int) $token->generation, $token->session_hash);

            return response()->json(['userId' => $user->getAuthIdentifier(), 'active' => $active, 'entitled' => (bool) $user->projectforge_entitlement])->header('Cache-Control', 'no-store');
        });
    }

    public function status(Request $request, string $subject)
    {
        $this->settings();
        abort_unless(is_string($request->bearerToken()) && hash_equals(config('identity.status_secret'), $request->bearerToken()), 401);
        abort_unless(array_diff(array_keys($request->all()), ['generation', 'session']) === [], 422);
        $request->validate(['generation' => 'required|integer|min:1|max:9007199254740991', 'session' => ['required', 'regex:/\A[a-f0-9]{64}\z/']]);

        return DB::transaction(function () use ($request, $subject) {
            $user = User::query()->whereKey(DomainUuid::bytes($subject))->lockForUpdate()->first();

            return response()->json(['userId' => $subject, 'active' => $user ? Authority::current($user, (int) $request->input('generation'), $request->input('session')) : false,
                'entitled' => $user ? (bool) $user->projectforge_entitlement : false])->header('Cache-Control', 'no-store');
        });
    }

    public function actorToken(Request $request)
    {
        $scope = $request->input('scope');
        abort_unless(array_keys($request->all()) === ['scope'] && in_array($scope, ['identity:inspect', 'repository:read', 'issue:read', 'issue:write'], true), 422);

        return DB::transaction(function () use ($request, $scope) {
            [$user,$token] = $this->credential($request);
            abort_unless($user->projectforge_entitlement && Authority::current($user, (int) $token->generation, $token->session_hash), 403);
            $now = time();
            $jwt = app(ActorKeys::class)->sign(['iss' => config('identity.issuer'), 'aud' => 'projectforge-api', 'sub' => $user->getAuthIdentifier(),
                'iat' => $now, 'nbf' => $now, 'exp' => min($now + 300, $token->expires_at->timestamp), 'jti' => (string) Uuid::uuid7(),
                'scope' => [$scope], 'generation' => (int) $token->generation, 'session' => $token->session_hash]);

            return response()->json(['token' => $jwt, 'tokenType' => 'Bearer'])->header('Cache-Control', 'no-store');
        });
    }

    public function accountStatus(Request $request, string $subject)
    {
        $this->settings();
        abort_unless(is_string($request->bearerToken()) && hash_equals(config('identity.status_secret'), $request->bearerToken()), 401);
        abort_unless(array_keys($request->all()) === ['generation'] && Uuid::isValid($subject)
            && (string) Uuid::fromString($subject) === $subject, 422);
        $request->validate(['generation' => 'required|integer|min:1|max:9007199254740991']);

        return DB::transaction(function () use ($request, $subject) {
            $user = User::query()->whereKey(DomainUuid::bytes($subject))->lockForUpdate()->first();

            return response()->json(['userId' => $subject,
                'active' => $user && $user->state === 'active' && (int) $user->session_generation === (int) $request->input('generation'),
                'entitled' => $user ? (bool) $user->projectforge_entitlement : false])->header('Cache-Control', 'no-store');
        });
    }
}
