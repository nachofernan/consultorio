<?php

use App\Livewire\Agenda\Index as AgendaIndex;
use App\Livewire\Auth\Login;
use App\Livewire\Facturas\Index as FacturasIndex;
use App\Livewire\Financiadores\Form as FinanciadorForm;
use App\Livewire\Financiadores\Index as FinanciadoresIndex;
use App\Livewire\Pacientes\Form as PacienteForm;
use App\Livewire\Pacientes\Index as PacientesIndex;
use App\Livewire\Pacientes\Show as PacienteShow;
use App\Livewire\Presentaciones\Index as PresentacionesIndex;
use App\Livewire\Tablero;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->to(Auth::check() ? '/dashboard' : '/login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', Tablero::class)->name('dashboard');

    Route::get('/agenda', AgendaIndex::class)->name('agenda.index');

    Route::get('/pacientes', PacientesIndex::class)->name('pacientes.index');
    Route::get('/pacientes/crear', PacienteForm::class)->name('pacientes.crear');
    Route::get('/pacientes/{paciente}/editar', PacienteForm::class)->name('pacientes.editar');
    Route::get('/pacientes/{paciente}', PacienteShow::class)->name('pacientes.ficha');

    Route::get('/facturas', FacturasIndex::class)->name('facturas.index');

    Route::get('/presentaciones', PresentacionesIndex::class)->name('presentaciones.index');

    Route::get('/financiadores', FinanciadoresIndex::class)->name('financiadores.index');
    Route::get('/financiadores/crear', FinanciadorForm::class)->name('financiadores.crear');
    Route::get('/financiadores/{financiador}/editar', FinanciadorForm::class)->name('financiadores.editar');

    Route::view('/manual', 'manual')->name('manual');

    Route::post('/logout', function () {
        Auth::logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->to('/login');
    })->name('logout');
});
