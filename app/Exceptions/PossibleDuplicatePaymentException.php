<?php

namespace App\Exceptions;

use App\Models\Payment;
use RuntimeException;

/**
 * Ya hay un pago que se parece demasiado al que se quiere registrar
 * (KAN-128 · P-54). Ver BillingService::findPossibleDuplicatePayment().
 *
 * Es un AVISO, no una restricción: el cajero lo ve con los datos del pago
 * anterior y decide. Por eso viaja como excepción hasta el controlador, que lo
 * convierte en un 409 con `existing`, y no como un rechazo definitivo. Con
 * `confirm_duplicate` el mismo pago se registra igual y queda auditado.
 */
class PossibleDuplicatePaymentException extends RuntimeException
{
    public function __construct(public readonly Payment $existing)
    {
        parent::__construct(
            'Este cliente ya tiene un pago por el mismo valor y la misma fecha'
            . ($existing->reference ? ' con la misma referencia' : ', registrado hace unos minutos')
            . '. Revisa que no sea el mismo dinero antes de registrarlo otra vez.'
        );
    }
}
