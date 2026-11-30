<?php

namespace App\Identity;

use Laravel\Passport\Token;

class OAuthToken extends Token
{
    protected $table = 'identity_oauth_tokens';
}
