<?php

namespace App\Models;

use App\Support\AuditContext;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Un evento del expediente de un ticket. PR #3 · F1-17.
 *
 * APPEND-ONLY, Y SE HACE CUMPLIR AQUÍ
 *
 * El requerimiento dice que «la auditoría no debe ser editable desde la
 * operación ordinaria». Eso no se garantiza con disciplina: se garantiza
 * haciendo que `update()` y `delete()` LANCEN. Cualquier código que lo intente
 * —hoy o dentro de dos años— revienta en los tests antes de llegar a producción.
 *
 * No hay endpoints de edición ni de borrado, y no debe haberlos. Corregir un
 * evento equivocado se hace añadiendo otro, como en cualquier libro contable.
 */
class SupportTicketHistory extends Model
{
    use BelongsToTenant;

    protected $table = 'support_ticket_history';

    // ── Tipos de evento ──────────────────────────────────────────────────
    //
    // Constantes y no cadenas sueltas: son el vocabulario que la interfaz
    // traduce y que los tests afirman, y un typo en una cadena no lo detecta
    // nadie hasta que el historial sale vacío.

    public const CREATED           = 'ticket_created';
    public const STATUS            = 'status_changed';
    public const PRIORITY          = 'priority_changed';
    public const CATEGORY          = 'category_changed';
    public const STAFF             = 'staff_changed';
    public const SYMPTOM           = 'symptom_changed';
    public const SUSPECTED_CAUSE   = 'suspected_cause_changed';
    public const CONFIRMED_CAUSE   = 'confirmed_cause_changed';
    public const SOLUTION          = 'solution_changed';
    public const RESULT            = 'result_changed';
    public const NOTE_ADDED        = 'note_added';
    public const ATTACHMENT_ADDED  = 'attachment_added';
    public const CHARGE_CREATED    = 'charge_created';

    /**
     * Cambió el asunto del ticket (texto y/o asunto del catálogo). Se registra
     * porque desde el catálogo de asuntos el asunto es una CLASIFICACIÓN que
     * alimenta el filtro, y se puede corregir al cerrar la visita.
     */
    public const SUBJECT           = 'subject_changed';

    /**
     * PR F3 · Movimiento de inventario hecho desde el ticket.
     *
     * Eventos propios y no `note_added`, aunque la nota fuera más barata: esto
     * es un aparato que cambió de manos y que alguien tiene que poder rastrear
     * sin leer el expediente entero.
     *
     * CUATRO TIPOS Y NO DOS, Y EL SENTIDO **NO** VIAJA EN `metadata`
     *
     * La primera versión tenía `equipment_added` / `equipment_removed` y metía
     * entrega-o-retiro en `metadata.direction` y la baja en `metadata.scrapped`.
     * Leerlo exigía abrir el JSON, y las tres preguntas que de verdad se le
     * hacen a este historial —«qué se le entregó», «qué se le retiró», «qué
     * se dio de baja»— no se podían responder con un `where` sobre
     * `event_type`, que es el único campo indexado.
     *
     * Y sobre todo: `equipment_removed` nombraba mal lo que pasó. No se quitó
     * un equipo del ticket —la línea sigue ahí—, se **revirtió** un movimiento.
     * Un tipo que miente sobre el hecho es peor que uno que falta.
     *
     *   · `equipment_delivered` — salió de la bodega y quedó en casa del cliente.
     *   · `equipment_returned`  — volvió del cliente al inventario.
     *   · `equipment_scrapped`  — volvió quemado y no vuelve a circular.
     *   · `equipment_reversed`  — alguien deshizo uno de los tres, con motivo.
     *     En `metadata` van `of_event` (cuál se deshizo) y `reason`.
     */
    public const EQUIPMENT_DELIVERED = 'equipment_delivered';
    public const EQUIPMENT_RETURNED  = 'equipment_returned';
    public const EQUIPMENT_SCRAPPED  = 'equipment_scrapped';
    public const EQUIPMENT_REVERSED  = 'equipment_reversed';

    // PR C · Archivado. Los dos eventos que registran que un expediente salió
    // de la operación ordinaria y que volvió. El motivo —obligatorio— viaja en
    // `metadata`, no en `new_value`: es prosa de 10 a 500 caracteres, no un
    // valor de campo, y meterlo ahí lo haría indistinguible de un cambio de
    // dato en la pantalla de historial.
    public const ARCHIVED          = 'ticket_archived';
    public const RESTORED          = 'ticket_restored';

    // Workflow formal · las cuatro decisiones del ciclo de vida.
    //
    // Van APARTE de `status_changed`, que el observer escribe solo al detectar
    // el cambio de `status_id`. No son lo mismo: `status_changed` dice que el
    // ticket se movió, y estos dicen QUÉ SE DECIDIÓ y por qué. Un cierre
    // excepcional es un `status_changed` a `cerrado` idéntico al ordinario; lo
    // que lo distingue —el requisito que faltaba y quién lo autorizó— sólo cabe
    // en un evento propio.
    public const CLOSURE_PROPOSED  = 'closure_proposed';
    public const CLOSED            = 'ticket_closed';
    public const CLOSED_EXCEPTION  = 'ticket_closed_exception';
    public const REOPENED          = 'ticket_reopened';

    /** Motivo escrito en una transición ordinaria, cuando quien la hace lo da. */
    public const TRANSITION_NOTE   = 'transition_note';

    /**
     * Se decidió que la visita no se le cobra al cliente, o se deshizo esa
     * decisión. Evento propio y no un `field_changed` cualquiera: es dinero
     * perdonado, y tiene que poder buscarse sin leer el expediente entero.
     */
    public const NO_CHARGE         = 'no_charge_changed';

    /**
     * PR F1 - intervenciones tecnicas (seccion 14).
     *
     * `intervention_reopened` es el que sostiene la regla de preservacion:
     * una intervencion finalizada no se edita, se REABRE con motivo. Sin
     * este evento la correccion seria invisible y el registro dejaria de
     * ser auditable, que es justo lo que se quiere evitar al no dar
     * borrado.
     */
    public const INTERVENTION_STARTED  = 'intervention_started';
    public const INTERVENTION_FINISHED = 'intervention_finished';
    public const INTERVENTION_EDITED   = 'intervention_edited';
    public const INTERVENTION_REOPENED = 'intervention_reopened';

    /**
     * PR F2 - mediciones tecnicas (secciones 12, 13 y 15.5).
     *
     * `final_test_waived` es el que sostiene la regla 5 del parrafo 15: cuando un
     * ticket se cierra SIN medicion final, el expediente tiene que decir con que
     * razon y con que justificacion. Sin este evento la excepcion seria invisible.
     */
    public const MEASUREMENT_RECORDED = 'measurement_recorded';
    public const MEASUREMENT_UPDATED  = 'measurement_updated';
    public const FINAL_TEST_WAIVED    = 'final_test_waived';

    /**
     * PR #6 de CNO · Vinculos entre tickets (§ 16). Eventos propios y no una
     * nota: el vinculo es un dato del expediente —«duplicado DE CUAL»,
     * «asociado A CUAL»— y tiene que poder rastrearse por tipo.
     */
    public const DUPLICATE_LINKED     = 'duplicate_linked';
    public const INCIDENT_LINKED      = 'incident_linked';
    /** Se saco del incidente masivo: resulto ser otra falla (KAN-129 R2b). */
    public const INCIDENT_UNLINKED    = 'incident_unlinked';
    /** El incidente padre se restablecio y arrastro a este ticket asociado. */
    public const RESTORED_BY_INCIDENT = 'restored_by_incident';

    /**
     * F1-16 de CNO · Cambio de la cifra de servicios afectados de un masivo
     * (cantidad o naturaleza estimada/confirmada). Un solo evento aunque
     * cambien las dos: para quien lee es una sola correccion.
     */
    public const AFFECTED_SERVICES    = 'affected_services_changed';

    protected $fillable = [
        'tenant_id',
        'support_ticket_id',
        'actor_user_id',
        'event_type',
        'field',
        'old_value',
        'new_value',
        'metadata',
        'source',
    ];

    protected $casts = [
        'metadata'   => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException(
                'El historial del ticket es inalterable: no se puede modificar un evento ya registrado. '
                . 'Para corregir, registra un evento nuevo.'
            );
        });

        static::deleting(function (): void {
            throw new RuntimeException(
                'El historial del ticket es inalterable: no se puede borrar un evento. '
                . 'Los eventos sólo desaparecen si se borra el ticket entero.'
            );
        });
    }

    public function ticket()
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Registra un evento.
     *
     * EL ACTOR NO SE PASA POR PARÁMETRO A PROPÓSITO. Sale de `AuditContext`,
     * que lo resuelve de la sesión del servidor. Aceptarlo desde fuera sería
     * repetir el fallo que el endurecimiento posterior al PR #2 acaba de
     * corregir en las notas: allí el cliente mandaba `user_id` y podía firmar
     * en nombre de otro.
     *
     * `AuditContext::actorId()` además distingue un `User` de un `ApiClient`:
     * la API pública autentica un ApiClient, cuyo id vive en otra tabla, y
     * meterlo en una columna con clave foránea contra `users` reventaría en
     * PostgreSQL —y pasaría inadvertido en SQLite, que no aplica las foráneas—.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public static function registrar(
        SupportTicket $ticket,
        string $eventType,
        ?string $field = null,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?array $metadata = null,
    ): self {
        $actorId = AuditContext::actorId();

        return static::create([
            'tenant_id'         => $ticket->tenant_id,
            'support_ticket_id' => $ticket->getKey(),
            'actor_user_id'     => $actorId,
            'event_type'        => $eventType,
            'field'             => $field,
            'old_value'         => $oldValue,
            'new_value'         => $newValue,
            'metadata'          => $metadata,
            // Sin actor humano es el sistema quien actuó: el scheduler, un
            // comando de consola o una automatización. El requerimiento pide
            // distinguir «usuario o aplicación», y ésta es la distinción.
            'source'            => $actorId === null ? 'system' : AuditContext::source(),
        ]);
    }
}
