<?php

namespace App\Actions;

use App\Support\AccountPassword;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetAccountPassword implements ResetsUserPasswords
{
    public function reset($user, array $input): void
    {
        Validator::make($input, ['password' => AccountPassword::rules()])->validate();
        $user->forceFill(['password_hash' => Hash::make($input['password']), 'version' => $user->version + 1, 'session_generation' => $user->session_generation + 1])->save();
        DB::table('sessions')->where('user_id', $user->getAuthIdentifier())->delete();
        IdentityAudit::record('account.password_reset', $user);
    }
}
