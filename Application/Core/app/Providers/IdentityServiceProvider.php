<?php

namespace App\Providers;

use App\Identity\AccessTokens;
use App\Identity\AuthCodes;
use App\Identity\NoRefreshTokens;
use App\Identity\OAuthClient;
use App\Identity\OAuthCode;
use App\Identity\OAuthToken;
use App\Identity\TokenContext;
use DateInterval;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Bridge\AccessTokenRepository;
use Laravel\Passport\Bridge\AuthCodeRepository;
use Laravel\Passport\Bridge\ClientRepository;
use Laravel\Passport\Bridge\ScopeRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\PassportServiceProvider;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\AuthCodeGrant;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! config('identity.enabled')) {
            return;
        }
        Passport::ignoreRoutes();
        $this->app->register(PassportServiceProvider::class);
        Passport::useClientModel(OAuthClient::class);
        Passport::useAuthCodeModel(OAuthCode::class);
        Passport::useTokenModel(OAuthToken::class);
        Passport::tokensCan(['identity' => 'Current immutable Core identity']);
        $this->app->scoped(TokenContext::class);
        $this->app->bind(AuthCodeRepository::class, AuthCodes::class);
        $this->app->bind(AccessTokenRepository::class, AccessTokens::class);
        $this->app->singleton(AuthorizationServer::class, function ($app) {
            $server = new AuthorizationServer($app->make(ClientRepository::class),
                $app->make(AccessTokens::class), $app->make(ScopeRepository::class),
                new CryptKey(config('identity.private_key'), null, false), Passport::tokenEncryptionKey($app->make('encrypter')));
            $server->enableGrantType(new AuthCodeGrant($app->make(AuthCodes::class), $app->make(NoRefreshTokens::class), new DateInterval('PT5M')), new DateInterval('PT5M'));

            return $server;
        });
        config(['passport.public_key' => config('identity.public_key')]);
    }
}
