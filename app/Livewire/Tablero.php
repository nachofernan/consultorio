<?php

namespace App\Livewire;

use App\Services\Tablero as TableroFinanciero;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * El tablero de cobros: la vista de control de la plata del profesional (axioma 1).
 * No calcula nada -eso es App\Services\Tablero, lógica de dominio testeada (axioma 3)-
 * solo pide el panorama del mes corriente y lo muestra.
 */
#[Layout('components.layouts.panel')]
class Tablero extends Component
{
    public function render()
    {
        $panorama = app(TableroFinanciero::class)->panorama(Carbon::now());

        return view('livewire.tablero', $panorama);
    }
}
