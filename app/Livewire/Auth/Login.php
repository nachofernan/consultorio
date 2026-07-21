<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Login extends Component
{
    // MVP unipersonal: se precargan las credenciales de Catalina a proposito (D-008).
    public string $email = 'cata@cata.com';

    public string $password = 'password';

    public bool $remember = false;

    public function autenticar()
    {
        $credenciales = $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credenciales, $this->remember)) {
            $this->addError('email', 'Esas credenciales no coinciden.');

            return null;
        }

        request()->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
