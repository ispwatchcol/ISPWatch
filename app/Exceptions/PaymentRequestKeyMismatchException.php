<?php

namespace App\Exceptions;

use App\Models\Payment;
use RuntimeException;

/**
 * La clave de idempotencia (`client_request_id`) ya registró un pago, pero con
 * otros datos (KAN-128).
 *
 * Una repetición legítima manda exactamente lo mismo: es el mismo formulario
 * reenviado tras un 504. Si cambió el monto, la fecha, el cliente, la
 * referencia o la forma de pago, ya no es «el mismo pago otra vez». Devolver el
 * pago viejo como si fuera éste haría creer al cajero que entró lo que acaba de
 * digitar. Se rechaza con 422 y se le muestra lo que de verdad quedó guardado.
 */
class PaymentRequestKeyMismatchException extends RuntimeException
{
    public function __construct(public readonly Payment $existing)
    {
        parent::__construct(
            'Esta solicitud ya registró un pago con otros datos. '
            . 'Revisa el pago guardado antes de registrar uno nuevo.'
        );
    }
}
