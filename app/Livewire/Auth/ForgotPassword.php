<?php

namespace App\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::guest')]
#[Title('Reset Password')]
class ForgotPassword extends Component
{
    public string $email = '';

    public ?string $statusMessage = null;

    /**
     * Send a password reset link if the account exists.
     */
    public function sendResetLink(): void
    {
        $validated = $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink(['email' => $validated['email']]);

        $this->statusMessage = 'If an account matches that email, we have sent a password reset link.';
    }

    public function render(): View
    {
        return view('livewire.auth.forgot-password');
    }
}
