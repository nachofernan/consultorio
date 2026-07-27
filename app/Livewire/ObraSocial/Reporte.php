<?php

namespace App\Livewire\ObraSocial;

use App\Services\ReporteObraSocial;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * El reporte "Pendiente por obra social" (README §11, D-025 paso 2d). No calcula nada
 * —eso es {@see ReporteObraSocial}, logica de dominio testeada (axioma 3)—: pide el
 * panorama al "hoy" y lo muestra agrupado por institucion con sus tres alertas.
 */
#[Layout('components.layouts.panel')]
class Reporte extends Component
{
    public function render()
    {
        $panorama = app(ReporteObraSocial::class)->panorama(Carbon::now());

        return view('livewire.obra-social.reporte', $panorama);
    }
}
