<?php

use App\Livewire\Auth\Login;
use App\Livewire\Pacientes\Form as PacienteForm;
use App\Livewire\Pacientes\Index as PacientesIndex;
use App\Livewire\Pacientes\Show as PacienteShow;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->to(Auth::check() ? '/dashboard' : '/login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/pacientes', PacientesIndex::class)->name('pacientes.index');
    Route::get('/pacientes/crear', PacienteForm::class)->name('pacientes.crear');
    Route::get('/pacientes/{paciente}/editar', PacienteForm::class)->name('pacientes.editar');
    Route::get('/pacientes/{paciente}', PacienteShow::class)->name('pacientes.ficha');

    Route::post('/logout', function () {
        Auth::logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->to('/login');
    })->name('logout');
});
