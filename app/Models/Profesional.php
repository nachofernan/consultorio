<?php

namespace App\Models;

use Database\Factories\ProfesionalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * El tenant del sistema. Cada profesional de la salud es una cuenta aislada:
 * todo el dominio (pacientes, sesiones, cargos, pagos) cuelga de un profesional_id.
 * En el MVP hay un unico Profesional (Catalina Arnal); el multi-tenant se prepara
 * desde el dia uno (axioma 4) aunque el aislamiento efectivo llegue en Fase 3.
 */
class Profesional extends Model
{
    /** @use HasFactory<ProfesionalFactory> */
    use HasFactory;

    /**
     * Laravel pluralizaria "Profesional" a "profesionals"; la tabla real es
     * "profesionales" (glosario en castellano, README §7).
     *
     * @var string
     */
    protected $table = 'profesionales';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nombre',
        'email',
    ];

    /**
     * Los users que loguean y operan como este profesional. En el MVP es uno solo,
     * pero la relacion es hasMany para no cerrarle la puerta a un secretario/asistente
     * del mismo consultorio mas adelante.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
