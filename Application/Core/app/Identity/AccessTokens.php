<?php

namespace App\Identity;

use App\Support\IdentityAudit;
use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Passport\Bridge\AccessTokenRepository;
use Laravel\Passport\Events\AccessTokenCreated;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;

class AccessTokens extends AccessTokenRepository
{
    public function __construct(Dispatcher $events, private TokenContext $context)
    {
        parent::__construct($events);
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $token): void
    {
        $code = $this->context->code;
        abort_unless($code && $code->user_id === $token->getUserIdentifier(), 401);
        $user = Authority::user($code->user_id);
        abort_unless($user->projectforge_entitlement && Authority::current($user, (int) $code->generation, $code->session_hash), 401);
        (new OAuthToken)->forceFill(['id' => $token->getIdentifier(), 'user_id' => $code->user_id,
            'client_id' => $token->getClient()->getIdentifier(), 'scopes' => $token->getScopes(), 'revoked' => false,
            'expires_at' => $token->getExpiryDateTime(), 'generation' => $code->generation, 'session_hash' => $code->session_hash])->save();
        $this->events->dispatch(new AccessTokenCreated($token->getIdentifier(), $code->user_id, $token->getClient()->getIdentifier()));
        IdentityAudit::record('identity.token_issued', $user);
    }
}
