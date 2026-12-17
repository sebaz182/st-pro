<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mail protection outside production (App\Support\Mail\MailSafety)
    |--------------------------------------------------------------------------
    */

    'errors' => [
        'unsafe_mailer' => 'Fuera de producción solo se puede enviar correo por un servidor SMTP local (Mailpit). El envío se bloqueó.',
    ],

];
