<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\BootstrapAdministrator;
use App\Support\AccountPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BootstrapAdministratorCommand extends Command
{
    protected $signature = 'core:bootstrap-admin {email} {--environment=} {--database=} {--review=}';

    protected $description = 'Provision the initial local/test Core administrator under an explicit operator review';

    public function handle(BootstrapAdministrator $bootstrap): int
    {
        $environment = $this->option('environment');
        $database = $this->option('database');
        $review = $this->option('review');
        $expected = app()->environment('testing') ? ['resumefolio_core_test', 'rf_core_test'] : ['resumefolio_core_dev', 'rf_core'];
        if (! app()->environment('local', 'testing') || $environment !== app()->environment()
            || $database !== $expected[0] || config('database.default') !== 'mysql'
            || config('database.connections.mysql.database') !== $database
            || config('database.connections.mysql.username') !== $expected[1]
            || config('database.connections.mysql.host') !== 'core-db' || (int) config('database.connections.mysql.port') !== 3306
            || ! is_string($review) || ! preg_match('~\A[A-Za-z0-9._/#-]{1,128}\z~', $review)) {
            $this->error('Refusing an unreviewed or unexpected target. Explicit matching local/test environment, Core database and review reference are required.');

            return self::FAILURE;
        }
        if (DB::selectOne('SELECT DATABASE() AS name')->name !== $database || User::query()->where('is_admin', true)->exists()
            || DB::table('identity_control')->where('id', 1)->value('bootstrap_completed_at') !== null) {
            $this->error('Initial administrator bootstrap is unavailable for this target.');

            return self::FAILURE;
        }
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $this->info('Reviewed target: '.$environment.' / '.$database.'; reference '.$review);
        $password = $this->secret('Password');
        $confirmation = $this->secret('Confirm password');
        if (Validator::make(['email' => $email, 'password' => $password, 'password_confirmation' => $confirmation], ['email' => ['required', 'email:rfc', 'max:254'], 'password' => AccountPassword::rules()])->fails()) {
            $this->error('Email or password policy validation failed. No account was created.');

            return self::FAILURE;
        }
        try {
            $bootstrap->create($email, (string) $password, $review);
        } catch (\RuntimeException) {
            $this->error('Bootstrap did not complete; no new administrator was committed. Check the reviewed target before retrying.');

            return self::FAILURE;
        }
        $this->info('Initial administrator provisioned. Sign in and confirm TOTP before administrative use.');

        return self::SUCCESS;
    }
}
