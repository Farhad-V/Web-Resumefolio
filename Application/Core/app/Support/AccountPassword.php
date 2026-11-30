<?php

namespace App\Support;

class AccountPassword
{
    public static function rules(): array
    {
        return ['required', 'string', 'min:15', 'max:128', 'confirmed',
            'not_in:passwordpassword,password123456789,123456789012345,qwertyuiopasdfgh,letmeinletmeinletmein'];
    }
}
