<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Password Reset Language Lines
    |--------------------------------------------------------------------------
    */

    'reset' => 'Tu contraseña fue restablecida.',
    'sent' => 'Te enviamos por correo el link para restablecer tu contraseña.',
    'throttled' => 'Esperá un momento antes de volver a intentarlo.',
    'token' => 'El link para restablecer la contraseña es inválido o venció.',
    'user' => 'No encontramos ningún usuario con ese correo electrónico.',

    // Same answer whether the account exists or not (no user enumeration).
    'link_requested' => 'Si el correo corresponde a una cuenta activa, vas a recibir un link para restablecer la contraseña.',

    'mail' => [
        'subject' => 'Restablecer tu contraseña de :app',
        'intro' => 'Recibiste este correo porque se pidió restablecer la contraseña de tu cuenta.',
        'action' => 'Restablecer contraseña',
        'expires' => '{1} Este link vence en :count minuto.|[2,*] Este link vence en :count minutos.',
        'ignore' => 'Si no pediste restablecer la contraseña, ignorá este correo: tu contraseña no cambia.',
    ],

];
