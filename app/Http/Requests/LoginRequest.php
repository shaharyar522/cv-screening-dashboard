<?php

namespace App\Http\Requests;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return ['email' => 'required|string|email', 'password' => 'required|string'];
    }

    public function authenticate(): void
    {
        $key = Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes.']);
        }
        if (! Auth::attempt([...$this->only('email', 'password'), 'is_active' => true], $this->boolean('remember'))) {
            RateLimiter::hit($key, 300);
            // The account is noted only when it exists. What was typed is not kept.
            ActivityLog::record('Failed sign-in', null, 'From '.$this->ip(), User::where('email', $this->string('email'))->value('id'));
            throw ValidationException::withMessages(['email' => 'The email or password is not correct.']);
        }
        RateLimiter::clear($key);
        ActivityLog::record('Signed in');
    }
}
