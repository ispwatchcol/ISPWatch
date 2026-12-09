<?php

/*
|--------------------------------------------------------------------------
| Reconexión al pagar (KAN-128, parte B)
|--------------------------------------------------------------------------
|
| Sin variables de entorno a propósito: la pantalla de pagos promete contestar
| en menos de 25 s y el planificador, no pasarse de su candado. Cambiar uno de
| estos números sin los otros rompe una de las dos cosas.
|
*/

return [

    'reconnect' => [
        // Lo que un pago (o el botón «Reintentar») espera por el router. El
        // resto, hasta los 25 s prometidos, es para guardar y responder.
        'request_seconds' => 18,

        // Lo que espera un intento en segundo plano o desde la ficha, donde no
        // hay un cajero delante. Un ssh-exec sano puede pasar de 25 s.
        'background_seconds' => 90,

        // Lo que dura como mucho UNA corrida de billing:reconcile-reconnections.
        // Tiene que ser menor que su candado (4 min): si no, vence a mitad y el
        // siguiente tick arranca otra en paralelo. Da para dos intentos que se
        // agoten: el último empieza con 90 s por delante o no empieza.
        'run_seconds' => 200,

        // Porciones del plazo, para que un paso no se lo coma entero.
        'resolve_seconds'    => 4, // IP viva del router en el CORE
        'client_api_seconds' => 6, // túnel + login en la API del cliente

        // Lo que el candado sobrevive al intento. Al cortar por tiempo, el
        // ssh-exec puede seguir corriendo dentro del CORE un rato más.
        'lock_grace_seconds' => 60,

        // Cuándo reintenta el reconciliador lo que un pago no alcanzó.
        'retry_after_seconds' => 120,
    ],

];
