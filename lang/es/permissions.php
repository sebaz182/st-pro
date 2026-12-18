<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Permission labels
    |--------------------------------------------------------------------------
    |
    | Labels for each value of App\Enums\PermissionName. Keys contain dots,
    | so they are looked up as literal keys by the translator.
    |
    */

    'users.view' => 'Ver usuarios',
    'users.create' => 'Crear usuarios y reenviar invitaciones',
    'users.update' => 'Editar usuarios y enviar link de restablecimiento de contraseña',
    'users.deactivate' => 'Activar y desactivar usuarios',
    'users.delete' => 'Eliminar usuarios con invitación pendiente',
    'users.change_email' => 'Cambiar el email de los usuarios',

    'roles.view' => 'Ver roles',
    'roles.create' => 'Crear roles',
    'roles.update' => 'Editar roles y sus permisos',
    'roles.delete' => 'Eliminar roles',
    'roles.assign' => 'Asignar roles a usuarios',

    'activity.view' => 'Ver el registro de actividad completo (auditoría de todo el sistema)',

    'settings.business' => 'Editar los datos del negocio: logo, colores y temas',
    'settings.workshop' => 'Editar los parámetros del taller y el catálogo de equipos',
    'settings.agenda' => 'Editar el horario de atención, los días no laborables y los motivos de turno (módulo Agenda)',
    'settings.modules' => 'Prender y apagar módulos',

    'clients.view' => 'Ver el listado y la ficha de los clientes',
    'clients.create' => 'Cargar clientes nuevos',
    'clients.update' => 'Editar los datos de los clientes',
    'clients.delete' => 'Dar de baja clientes',
    'clients.history' => 'Ver el historial de cambios de un cliente',

    'work_orders.view' => 'Ver el listado y la ficha de las órdenes de trabajo y de los equipos',
    'work_orders.create' => 'Cargar equipos nuevos e ingresar órdenes de trabajo',
    'work_orders.update' => 'Editar los datos de los equipos y de las órdenes de trabajo',
    'work_orders.assign' => 'Asignar o reasignar el técnico de una orden de trabajo',
    'work_orders.diagnose' => 'Tomar órdenes, cargar el diagnóstico y marcarlas como listas',
    'work_orders.decide' => 'Registrar el retiro del equipo sin reparar',
    'work_orders.cancel' => 'Anular órdenes de trabajo',
    'work_orders.view_password' => 'Ver la contraseña o el patrón de desbloqueo del equipo',
    'work_orders.history' => 'Ver el historial de cambios de las órdenes de trabajo',
    'work_orders.notes_all' => 'Editar y borrar las notas internas de otros usuarios',
    'work_orders.quote' => 'Crear, editar y enviar presupuestos y ampliaciones',

];
