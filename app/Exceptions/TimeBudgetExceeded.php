<?php

namespace App\Exceptions;

/**
 * Se acabó el tiempo de la operación en curso (ver App\Support\TimeBudget).
 *
 * El texto llega al operador (error_message de suspension_action_logs), así que
 * dice qué pasó y no menciona presupuestos ni plazos internos.
 */
class TimeBudgetExceeded extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('el router no respondió a tiempo.');
    }
}
