<?php

namespace App\Livewire\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::guest')]
#[Title('Log In')]
class Login extends Component
{
    private const MAX_ATTEMPTS_PER_ACCOUNT = 5;

    private const MAX_ATTEMPTS_PER_IP = 20;

    private const MAX_ATTEMPTS_PER_EMAIL = 10;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    /**
     * Authenticate the user and start their session.
     */
    public function authenticate(): void
    {
        $credentials = $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($credentials, $this->remember)) {
            RateLimiter::hit($this->accountThrottleKey(), 60);
            RateLimiter::hit($this->ipThrottleKey(), 60);
            RateLimiter::hit($this->emailThrottleKey(), 60);

            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($this->accountThrottleKey());
        RateLimiter::clear($this->emailThrottleKey());
        session()->regenerate();

        $user = Auth::user();

        if ($user?->isSuperAdmin()) {
            $this->redirectRoute('admin.overview', navigate: true);

            return;
        }

        $business = $user?->currentBusiness();

        if ($business !== null) {
            session(['current_business_id' => $business->getKey()]);
        }

        if ((bool) $user?->must_change_password) {
            $this->redirectRoute('profile.index', navigate: true);

            return;
        }

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }

    /**
     * Block password guessing: per minute, 5 failed attempts per email and IP, 20 per IP across all emails,
     * and 10 per email from any IP (so faking the client IP cannot bypass the limit).
     *
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        $limits = [
            $this->accountThrottleKey() => self::MAX_ATTEMPTS_PER_ACCOUNT,
            $this->ipThrottleKey() => self::MAX_ATTEMPTS_PER_IP,
            $this->emailThrottleKey() => self::MAX_ATTEMPTS_PER_EMAIL,
        ];

        foreach ($limits as $key => $maxAttempts) {
            if (! RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                continue;
            }

            event(new Lockout(request()));

            throw ValidationException::withMessages([
                'email' => 'Too many sign-in attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }
    }

    private function accountThrottleKey(): string
    {
        return 'login:'.Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }

    private function emailThrottleKey(): string
    {
        return 'login-email:'.Str::transliterate(Str::lower($this->email));
    }

    private function ipThrottleKey(): string
    {
        return 'login-ip:'.request()->ip();
    }
}
