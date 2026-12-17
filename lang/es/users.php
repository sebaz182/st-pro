<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Users (security module)
    |--------------------------------------------------------------------------
    */

    'status' => [
        'pending' => 'Pendiente',
        'active' => 'Activo',
        'inactive' => 'Inactivo',
    ],

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo electrónico',
        'is_technician' => 'puede ser asignado como técnico',
        'roles' => 'roles',
        'roles.*' => 'rol',
    ],

    'flash' => [
        'created' => 'Usuario creado. Le enviamos la invitación a :email.',
        'updated' => 'Usuario actualizado.',
        'updated_invitation_sent' => 'Usuario actualizado. Le enviamos una nueva invitación a :email.',
        'updated_email_changed' => 'Usuario actualizado. Se cerraron sus sesiones abiertas y se avisó del cambio al correo anterior.',
        'deleted' => 'Usuario eliminado.',
        'deactivated' => 'Usuario desactivado.',
        'activated' => 'Usuario activado.',
        'activated_invitation_sent' => 'Usuario activado. Como nunca aceptó la invitación, le enviamos una nueva a :email.',
        'invitation_resent' => 'Invitación reenviada a :email.',
        'password_reset_sent' => 'Le enviamos a :email un link para restablecer la contraseña.',
        'password_reset_throttled' => 'Ya se envió un link hace poco. Esperá un momento antes de volver a intentarlo.',
    ],

    'mail' => [
        'email_changed' => [
            'subject' => 'Cambió el correo de tu cuenta en :app',
            'greeting' => 'Hola, :name',
            'intro' => 'Un administrador cambió el correo electrónico de tu cuenta en :app. A partir de ahora, la cuenta usa el correo :email y este correo ya no sirve para ingresar.',
            'when' => 'Fecha del cambio: :date a las :time (:timezone).',
            'sessions' => 'Por seguridad, se cerraron todas las sesiones abiertas de tu cuenta.',
            'not_you' => 'Si no reconocés este cambio, contactá a un administrador del sistema lo antes posible.',
        ],
    ],

    // Console command admin:recover (access recovery).
    'recover_command' => [
        'not_found' => 'No existe un usuario con el correo ":email". Revisá que esté bien escrito.',
        'warning' => 'Se va a recuperar el acceso de :name (:email): se reactiva si estaba desactivado, recibe el rol Administrador, se borra su contraseña, se cierran todas sus sesiones y se le envía una invitación nueva para elegir contraseña.',
        'confirm' => '¿Continuar?',
        'cancelled' => 'Operación cancelada. No se modificó nada.',
        'reactivated' => 'El usuario estaba desactivado y se reactivó.',
        'role_assigned' => 'Se le asignó el rol Administrador.',
        'done' => 'Listo. Se envió una invitación a :email para que elija una contraseña nueva.',
    ],

    'session_ended' => 'Tu sesión se cerró porque tu usuario está desactivado.',

    'validation' => [
        'email_taken' => 'Ya existe un usuario con ese correo electrónico.',
        'cannot_change_own_roles' => 'No podés cambiar tus propios roles.',
        'cannot_change_own_email' => 'No podés cambiar tu propio email: pedíselo a otro administrador.',
        'role_not_grantable' => 'No podés asignar el rol ":role" porque tiene permisos que vos no tenés.',
        'last_admin_roles' => 'No se le puede quitar el rol de administrador: es el último administrador activo.',
        'last_admin_deactivate' => 'No se puede desactivar al último administrador activo.',
    ],

    'policy' => [
        'self' => 'No podés realizar esta acción sobre tu propio usuario.',
        'not_subset' => 'No podés gestionar a un usuario que tiene permisos que vos no tenés.',
        'not_pending' => 'Esta acción solo está disponible para usuarios con invitación pendiente.',
        'not_active' => 'Esta acción solo está disponible para usuarios activos.',
        'not_inactive' => 'El usuario no está desactivado.',
        'already_inactive' => 'El usuario ya está desactivado.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Interface texts (resources/js/pages/users)
    |--------------------------------------------------------------------------
    */

    'index' => [
        'title' => 'Usuarios',
        'description' => 'Personas que pueden ingresar al sistema y los roles que tiene cada una.',
        'create' => 'Nuevo usuario',
        'search' => 'Buscar usuarios',
        'search_placeholder' => 'Buscar por nombre o correo',
        'status_filter' => 'Estado',
        'role_filter' => 'Rol',
        'all_statuses' => 'Todos los estados',
        'all_roles' => 'Todos los roles',
        'empty' => 'Todavía no hay usuarios.',
        'empty_filtered' => 'No encontramos usuarios con esos filtros.',
        'no_roles' => 'Sin roles',
        'more_permissions' => 'Tiene permisos que vos no tenés',
        'technician' => 'Técnico',
    ],

    'columns' => [
        'name' => 'Nombre',
        'email' => 'Correo electrónico',
        'status' => 'Estado',
        'roles' => 'Roles',
        'last_login_at' => 'Último acceso',
        'created_at' => 'Creado',
    ],

    'create' => [
        'title' => 'Nuevo usuario',
        'description' => 'Le vamos a enviar una invitación por correo para que elija su contraseña.',
        'submit' => 'Crear y enviar invitación',
    ],

    'edit' => [
        'title' => 'Editar usuario',
        'heading' => 'Editar a :name',
        'submit' => 'Guardar cambios',
        'active_email_hint' => 'Si cambiás el correo, se cierran todas sus sesiones abiertas y se le avisa del cambio al correo anterior.',
        'pending_email_hint' => 'Si cambiás el correo, la invitación anterior deja de valer y se envía una nueva al correo nuevo.',
        'own_email_readonly' => 'No podés cambiar tu propio correo: pedíselo a otro administrador.',
        'email_readonly' => 'No tenés permiso para cambiar el correo de los usuarios.',
        'info' => 'Información',
        'status' => 'Estado',
        'last_login_at' => 'Último acceso',
        'deactivated_at' => 'Desactivado el',
        'created_at' => 'Creado el',
        'created_by' => 'Creado por',
        'updated_at' => 'Modificado el',
        'updated_by' => 'Modificado por',
        'actions' => 'Acciones de la cuenta',
        'actions_description' => 'Gestioná el acceso de este usuario al sistema.',
    ],

    'form' => [
        'name' => 'Nombre',
        'name_placeholder' => 'Nombre y apellido',
        'is_technician' => 'Puede ser asignado como técnico',
        'is_technician_hint' => 'Marcalo si esta persona repara equipos: va a aparecer para asignarle órdenes de trabajo y turnos. No le da permisos.',
        'email' => 'Correo electrónico',
        'email_placeholder' => 'nombre@ejemplo.com',
        'roles' => 'Roles',
        'roles_help' => 'Los roles definen qué puede hacer el usuario en el sistema.',
        'roles_empty' => 'Todavía no hay roles creados.',
        'roles_readonly' => 'No tenés permiso para asignar roles.',
        'roles_own' => 'No podés cambiar tus propios roles.',
        'role_not_grantable' => 'No podés asignarlo: tiene permisos que vos no tenés.',
        'system_role' => 'Rol del sistema',
        'no_roles_warning' => 'Sin roles, el usuario solo va a ver la pantalla de Inicio.',
    ],

    'self' => 'Vos',

    'actions' => [
        'edit' => 'Editar',
        'resend_invitation' => 'Reenviar invitación',
        'send_password_reset' => 'Enviar link de restablecimiento',
        'deactivate' => 'Desactivar',
        'activate' => 'Activar',
        'delete' => 'Eliminar',
    ],

    'confirm' => [
        'resend_invitation' => [
            'title' => '¿Reenviar la invitación?',
            'description' => 'Le vamos a enviar a :email un nuevo link de invitación. El link anterior deja de funcionar.',
            'action' => 'Reenviar invitación',
        ],
        'send_password_reset' => [
            'title' => '¿Enviar link de restablecimiento?',
            'description' => 'Le vamos a enviar a :email un link para que elija una nueva contraseña. Su contraseña actual sigue valiendo hasta que la cambie.',
            'action' => 'Enviar link',
        ],
        'deactivate' => [
            'title' => '¿Desactivar a :name?',
            'description' => 'No va a poder ingresar al sistema y se van a cerrar todas sus sesiones abiertas. Podés volver a activarlo cuando quieras.',
            'action' => 'Desactivar',
        ],
        'activate' => [
            'title' => '¿Activar a :name?',
            'description' => 'Va a poder volver a ingresar al sistema con su contraseña.',
            'description_pending' => 'Todavía no eligió su contraseña. Se le va a enviar una nueva invitación a :email para que elija su contraseña.',
            'action' => 'Activar',
        ],
        'delete' => [
            'title' => '¿Eliminar a :name?',
            'description' => 'Se elimina el usuario y su invitación pendiente. Esta acción no se puede deshacer.',
            'action' => 'Eliminar',
        ],
    ],

];
