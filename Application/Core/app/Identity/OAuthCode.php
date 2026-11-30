<?php

namespace App\Identity;

use Laravel\Passport\AuthCode;

class OAuthCode extends AuthCode
{
    protected $table = 'identity_oauth_codes';
}
