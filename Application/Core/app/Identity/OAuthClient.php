<?php

namespace App\Identity;

use Laravel\Passport\Client;

class OAuthClient extends Client
{
    protected $table = 'identity_oauth_clients';
}
