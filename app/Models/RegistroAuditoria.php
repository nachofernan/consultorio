<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;

/**
 * Registro de auditoria por campo (D-013). Una fila = un cambio de un campo
 * auditable de una entidad del dominio: quien lo hizo, sobre que, de que valor a
 * que valor, y cuando. Append-only e inmutable (sin updated_at).
 *
 * No se audita por Observer ni por modelo completo a proposito: cada Action que
 * cambia un campo auditable llama {@see RegistroAuditoria::registrar()} de forma
 * explicita, respetando el axioma 3 y el YAGNI tecnico. Arranca acotado a los
 * campos de seguimiento del Paciente (estado, forma_pago); los de contacto quedan
 * afuera.
 */
class RegistroAuditoria extends Model
{
    // Aislamiento por tenant: el registro cuelga del mismo profesional que la
    // entidad auditada. Ver el trait.
    use BelongsToProfesional;

    /**
     * @var string
     */
    protected $table = 'registros_auditoria';

    /**
     * Tabla append-only: solo created_at, gestionado por el default de la
     * migracion (useCurrent). Sin updated_at, una fila nunca se edita.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'usuario_id',
        'auditable_type',
        'auditable_id',
        'campo',
        'valor_anterior',
        'valor_nuevo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * Deja asentado el cambio de un campo de una entidad del dominio. No hace nada
     * si el valor no cambio ($anterior === $nuevo): evita ruido de no-cambios en la
     * tabla. El profesional_id se toma de la entidad auditada (no de Auth) para que
     * el registro quede en el tenant correcto tambien fuera de una sesion (seeder,
     * consola). El usuario_id es quien esta logueado, o null si no hay sesion.
     *
     * Lo llaman las Actions que tocan campos auditables (p. ej.
     * ActualizarPacienteAction::ejecutar()).
     *
     * Cubierto por: tests de ActualizarPacienteActionTest ('audita el cambio de
     * estado', 'no audita cuando el valor no cambia').
     */
    public static function registrar(Model $auditable, string $campo, ?string $anterior, ?string $nuevo): void
    {
        if ($anterior === $nuevo) {
            return;
        }

        static::create([
            'profesional_id' => $auditable->profesional_id,
            'usuario_id' => Auth::id(),
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => $auditable->getKey(),
            'campo' => $campo,
            'valor_anterior' => $anterior,
            'valor_nuevo' => $nuevo,
        ]);
    }

    /**
     * La entidad auditada (Paciente hoy; cualquier modelo del dominio manana).
     *
     * @return MorphTo<Model, $this>
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * El usuario que hizo el cambio. Null si el registro nacio sin sesion.
     *
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
