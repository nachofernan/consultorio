<?php

namespace App\Models\Concerns;

use App\Models\Profesional;
use App\Models\Scopes\ProfesionalScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Marca a un modelo del dominio como perteneciente a un tenant (Profesional) y le
 * da el comportamiento multi-tenant completo (axioma 4):
 *
 *  1. Global scope {@see ProfesionalScope}: toda consulta queda acotada al
 *     profesional del user logueado.
 *  2. Autocompletado de profesional_id al crear: si no se setea a mano y hay un
 *     user logueado, se toma su profesional_id. Asi ningun componente Livewire ni
 *     controller tiene que acordarse de asignarlo.
 *  3. La relacion belongsTo hacia el Profesional.
 *
 * Lo usan Paciente y, a medida que se construyan, el resto de las entidades del
 * dominio (sesiones, cargos, pagos, ...). Es la pieza que hace real el aislamiento
 * de datos entre consultorios.
 */
trait BelongsToProfesional
{
    /**
     * Engancha el scope y el autocompletado al boot del modelo. Laravel llama a
     * este metodo automaticamente por la convencion boot{TraitName}.
     */
    public static function bootBelongsToProfesional(): void
    {
        static::addGlobalScope(new ProfesionalScope);

        static::creating(function ($model) {
            if ($model->profesional_id === null && Auth::hasUser()) {
                $model->profesional_id = Auth::user()->profesional_id;
            }
        });
    }

    /**
     * El tenant dueno de este registro.
     *
     * @return BelongsTo<Profesional, $this>
     */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }
}
