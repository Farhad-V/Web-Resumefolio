<?php

namespace App\Identity;

use App\Auth\SessionContext;
use App\Support\IdentityAudit;
use Laravel\Passport\Bridge\AuthCodeRepository;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;

class AuthCodes extends AuthCodeRepository
{
    public function __construct(private TokenContext $context) {}

    public function persistNewAuthCode(AuthCodeEntityInterface $code): void
    {
        $user = Authority::user($code->getUserIdentifier());
        $request = request();
        abort_unless($request->user()?->getAuthIdentifier() === $user->getAuthIdentifier()
            && $request->hasSession() && SessionContext::fromRequest($request)->admitted($user)
            && $user->projectforge_entitlement, 403);
        (new OAuthCode)->forceFill(['id' => $code->getIdentifier(), 'user_id' => $user->getAuthIdentifier(),
            'client_id' => $code->getClient()->getIdentifier(), 'scopes' => json_encode($code->getScopes(), JSON_THROW_ON_ERROR),
            'revoked' => false, 'expires_at' => $code->getExpiryDateTime(), 'generation' => $user->session_generation,
            'session_hash' => hash('sha256', $request->session()->getId())])->save();
        IdentityAudit::record('identity.code_authorized', $user);
    }

    public function isAuthCodeRevoked(string $id): bool
    {
        $row = OAuthCode::query()->whereKey($id)->lockForUpdate()->first();
        if (! $row || $row->revoked || $row->expires_at->isPast()
            || ! ($user = Authority::user($row->user_id))->projectforge_entitlement
            || ! Authority::current($user, (int) $row->generation, $row->session_hash)) {
            return true;
        }
        $this->context->code = $row;

        return false;
    }
}
