<?php

namespace App\Console\Commands;

use App\Identity\ActorKeys;
use App\Identity\LocalIdentity;
use App\Identity\OAuthClient;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class ConfigureLocalIdentity extends Command
{
    protected $signature = 'core:configure-local-identity {email}';

    protected $description = 'Register the loopback ProjectForge client and grant one explicit active local Core account access';

    public function handle(ActorKeys $keys): int
    {
        $clientId = config('identity.client_id');
        if (! LocalIdentity::enabled() || ! is_string($clientId) || ! Uuid::isValid($clientId)
            || strlen(config('identity.status_secret')) < 32
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_dev') {
            $this->error('Refusing an unexpected or unconfigured identity target.');

            return self::FAILURE;
        }
        // Validate the retained signing material before registering the client.
        $keys->publicKeys();
        $private = openssl_pkey_get_private(config('identity.private_key'));
        $public = openssl_pkey_get_public(config('identity.public_key'));
        $privateDetails = $private === false ? false : openssl_pkey_get_details($private);
        $publicDetails = $public === false ? false : openssl_pkey_get_details($public);
        if ($privateDetails === false || $publicDetails === false || $privateDetails['key'] !== $publicDetails['key']) {
            $this->error('OAuth signing material does not match.');

            return self::FAILURE;
        }
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $result = DB::transaction(function () use ($clientId, $email) {
            $user = User::query()->where('email_normalized', $email)->lockForUpdate()->first();
            if (! $user || $user->state !== 'active' || $user->password_hash === null || $user->version >= 9007199254740991) {
                return false;
            }
            $client = DB::table('identity_oauth_clients')->where('id', $clientId)->lockForUpdate()->first();
            if ($client) {
                if ($client->revoked || $client->secret !== null || $client->provider !== 'users'
                    || json_decode($client->redirect_uris, true) !== [LocalIdentity::FORGE.'/identity/callback']
                    || json_decode($client->grant_types, true) !== ['authorization_code']) {
                    return false;
                }
            } else {
                (new OAuthClient)->forceFill(['id' => $clientId, 'name' => 'ProjectForge local browser', 'secret' => null, 'provider' => 'users',
                    'redirect_uris' => [LocalIdentity::FORGE.'/identity/callback'], 'grant_types' => ['authorization_code'], 'revoked' => false])->save();
            }
            if (! $user->projectforge_entitlement) {
                $user->forceFill(['projectforge_entitlement' => true, 'version' => $user->version + 1])->save();
                // The CLI operator is not an authenticated user; record that provenance explicitly.
                DB::table('audit_events')->insert(['id' => Uuid::uuid7()->getBytes(), 'actor_id' => null, 'resource_id' => $user->getKey(),
                    'event_type' => 'account.local_forge_entitlement_granted', 'outcome' => 'accepted',
                    'metadata_json' => json_encode(['source' => 'local_operator_cli', 'version' => (int) $user->version], JSON_THROW_ON_ERROR),
                    'occurred_at' => now()->format('Y-m-d H:i:s.u')]);
            }

            return true;
        });
        if (! $result) {
            $this->error('No matching active account or the retained OAuth client configuration conflicts. Nothing was changed.');

            return self::FAILURE;
        }
        $this->info('Local ProjectForge sign-in configured for the specified Core account.');

        return self::SUCCESS;
    }
}
