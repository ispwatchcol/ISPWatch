<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\FreezesCustomerSnapshot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Payment extends Model
{
    use HasFactory;
    use BelongsToTenant;
    use FreezesCustomerSnapshot;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        // Titular congelado (P-43). El pago sobrevive al borrado del cliente y
        // estos dos campos son lo único que permite seguir atribuyéndolo.
        'customer_name',
        'customer_document',
        'amount',
        'payment_date',
        // Texto con el que se registró el pago: se conserva aunque el catálogo
        // cambie. La referencia estable es payment_method_id (KAN-109).
        'method',
        'payment_method_id',
        'reference',
        'notes',
        'status',
        'created_by',
        // Orden cuya cartera creó el pago (KAN-124). Es lo único que la
        // cartera puede tocar: los abonos de Facturación van sin esta marca.
        'installation_id',
        // Clave de idempotencia del recaudo (KAN-128): la genera la pantalla al
        // abrir el formulario, y un reenvío con la misma clave devuelve este
        // pago en vez de crear otro. Única por (tenant_id, client_request_id).
        'client_request_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    /**
     * La cédula congelada no sale en el JSON.
     *
     * `filteredPaymentsQuery()` carga el perfil del cliente pidiendo sólo
     * `user_id,name,last_name` — a propósito, para no arrastrar la ficha
     * entera en un listado. Dejar `customer_document` visible habría metido por
     * la puerta de atrás justo el dato que esa selección evitaba: la cédula de
     * cada pagador, servida a cualquiera con `view_billing`.
     *
     * `$hidden` sólo afecta a la serialización: el PDF y el resolutor de
     * marcadores lo siguen leyendo del modelo con normalidad.
     */
    protected $hidden = ['customer_document'];

    /**
     * Resultado de la reconexión automática que dispara este pago, si estaba
     * cortado el cliente. Ver BillingService::reactivateIfCleared().
     *
     * Es una propiedad PHP declarada a propósito, NO un atributo Eloquent: no
     * existe la columna, y si entrara al array de atributos el primer `save()`
     * posterior intentaría escribirla y reventaría. El controlador la mete a
     * mano en el JSON de la respuesta.
     *
     * @var array{was_suspended:bool,reactivated:bool,router_ok:bool,message:string}|null
     */
    public ?array $reactivation = null;

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * Staff user who registered this payment. Nullable: payments created
     * automatically (installation billing, etc.) have no human registrant.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Forma de pago del catálogo. Null en pagos cuyo texto no empareja con
     * ninguna (método histórico) o cuya forma de pago se borró: en ese caso
     * `method` es lo que se muestra. Ver PaymentMethodLinker.
     */
    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** Nombre a mostrar: el vigente del catálogo si está enlazado, si no el texto con que se registró. */
    public function methodLabel(): string
    {
        return $this->paymentMethod?->name ?? (string) $this->method;
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function invoices()
    {
        return $this->belongsToMany(Invoice::class, 'payment_allocations')
            ->withPivot('amount')
            ->withTimestamps();
    }
}
