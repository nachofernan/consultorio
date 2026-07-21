<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Global scope que aisla el dominio por tenant (axioma 4). Toda consulta sobre un
 * modelo que use este scope queda automaticamente acotada al profesional_id del
 * user logueado: nadie ve pacientes, cargos ni pagos de otro consultorio.
 *
 * Sin user autenticado (seeders, comandos de consola, tests sin login) el scope
 * NO filtra: en esos contextos se opera sobre todos los tenants a proposito (un
 * seeder crea datos para el profesional que le pasan explicitamente).
 *
 * Deny-by-default: si el user logueado tiene profesional_id null (el superadmin
 * del back-office, Fase 3), el filtro `= null` no matchea ninguna fila. Preferimos
 * que un superadmin sin tenant no vea NADA a que vea todo por error.
 */
class ProfesionalScope implements Scope
{
    /**
     * Aplica el filtro por profesional_id a la query.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $builder->where(
            $model->getTable().'.profesional_id',
            Auth::user()->profesional_id
        );
    }
}
