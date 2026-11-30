<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ConfirmPasswordController extends Controller
{
    public function store(Request $request)
    {
        $input = $request->validate(['password' => ['required', 'string', 'max:128']]);
        if (! Hash::check($input['password'], $request->user()->password_hash)) {
            throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
        }
        $request->session()->put('auth.password_confirmed_at', now()->timestamp);

        return redirect('/security/two-factor')->with('status', 'Password confirmed. You can continue your sensitive action.');
    }
}
