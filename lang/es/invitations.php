<?php

return [

    /*
    |--------------------------------------------------------------------------
    | User invitations
    |--------------------------------------------------------------------------
    */

    'invalid' => 'La invitación es inválida o venció. Pedile a un administrador que te la reenvíe.',
    'accepted' => 'Tu cuenta quedó activada. Ya podés iniciar sesión con tu nueva contraseña.',

    // Interface texts (resources/js/pages/auth/AcceptInvitation.vue).
    'page' => [
        'head' => 'Activar cuenta',
        'title' => 'Activá tu cuenta',
        'description' => 'Elegí la contraseña con la que vas a ingresar al sistema',
        'invalid_title' => 'Invitación no válida',
        'submit' => 'Activar mi cuenta',
        'go_to_login' => 'Ir a iniciar sesión',
    ],

    'mail' => [
        'subject' => 'Te invitaron a :app',
        'greeting' => 'Hola, :name',
        'intro' => 'Te crearon una cuenta en :app. Para activarla, elegí tu contraseña desde el siguiente link.',
        'action' => 'Activar mi cuenta',
        'expires' => '{0} Este link vence en menos de una hora.|{1} Este link vence en :count hora.|[2,*] Este link vence en :count horas.',
        'ignore' => 'Si no esperabas este mail, ignoralo.',
    ],

];
