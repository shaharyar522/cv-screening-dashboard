<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function login(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink([...$request->only('email'), 'is_active' => true]);

        // Same answer either way, so nobody can find out which emails have accounts.
        return back()->with('status', 'If that email has an account, a reset link is on its way.');
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password was changed. You can sign in now.')
            : back()->withErrors(['email' => __($status)]);
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $request->user()->update(['password' => $request->password]);
        Auth::logoutOtherDevices($request->password);
        ActivityLog::record('Changed own password');

        return back()->with('status', 'Password changed.');
    }
}
