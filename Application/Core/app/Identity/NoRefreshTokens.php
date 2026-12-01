<?php

namespace App\Identity;

use Laravel\Passport\Bridge\RefreshTokenRepository;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;

class NoRefreshTokens extends RefreshTokenRepository
{
    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return null;
    }
}
