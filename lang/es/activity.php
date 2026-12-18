<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Activity log
    |--------------------------------------------------------------------------
    */

    'events' => [
        'created' => 'Creado',
        'updated' => 'Modificado',
        'deleted' => 'Eliminado',
        'restored' => 'Restaurado',
        'invitation_sent' => 'Invitación enviada',
        'invitation_resent' => 'Invitación reenviada',
        'invitation_accepted' => 'Invitación aceptada',
        'deactivated' => 'Usuario desactivado',
        'activated' => 'Usuario activado',
        'roles_changed' => 'Roles cambiados',
        'permissions_changed' => 'Permisos cambiados',
        'password_reset_sent' => 'Link de restablecimiento enviado',
        'email_changed' => 'Correo electrónico cambiado',
        'password_changed' => 'Contraseña cambiada',
        'access_recovered' => 'Acceso de administrador recuperado',
        'login' => 'Inicio de sesión',
        'logout' => 'Cierre de sesión',
        'login_failed' => 'Inicio de sesión fallido',
        'password_viewed' => 'Contraseña del equipo vista',
        'estimated_delivery_changed' => 'Fecha tentativa de entrega cambiada',
        'document_regenerated' => 'Comprobante regenerado',
        'public_link_regenerated' => 'Link público regenerado',
    ],

    // Full sentence per subject type and event; falls back to "events".
    'descriptions' => [
        'user' => [
            'created' => 'Usuario creado',
            'updated' => 'Usuario modificado',
            'deleted' => 'Usuario eliminado',
            'email_changed' => 'Correo electrónico cambiado: se cerraron sus sesiones y se avisó al correo anterior',
            'password_changed' => 'Contraseña cambiada por el propio usuario: se cerraron sus otras sesiones',
            'access_recovered' => 'Acceso de administrador recuperado desde la consola del servidor: se reactivó, recibió el rol Administrador, se cerraron sus sesiones y se le envió una invitación nueva',
        ],
        'role' => [
            'created' => 'Rol creado',
            'updated' => 'Rol modificado',
            'deleted' => 'Rol eliminado',
        ],
        'client' => [
            'created' => 'Cliente creado',
            'updated' => 'Cliente modificado',
            'deleted' => 'Cliente eliminado',
            'restored' => 'Cliente restaurado',
        ],
        'device_type' => [
            'created' => 'Tipo de equipo creado',
            'updated' => 'Tipo de equipo modificado',
            'deleted' => 'Tipo de equipo eliminado',
        ],
        'device_brand' => [
            'created' => 'Marca creada',
            'updated' => 'Marca modificada',
            'deleted' => 'Marca eliminada',
        ],
        'device_model' => [
            'created' => 'Modelo creado',
            'updated' => 'Modelo modificado',
            'deleted' => 'Modelo eliminado',
        ],
        'device' => [
            'created' => 'Equipo creado',
            'updated' => 'Equipo modificado',
            'deleted' => 'Equipo eliminado',
            'restored' => 'Equipo restaurado',
        ],
        'common_fault' => [
            'created' => 'Falla frecuente creada',
            'updated' => 'Falla frecuente modificada',
            'deleted' => 'Falla frecuente eliminada',
        ],
        'work_order' => [
            'created' => 'Orden de trabajo ingresada',
            'updated' => 'Orden de trabajo modificada',
            'password_viewed' => 'Se vio la contraseña del equipo',
            'estimated_delivery_changed' => 'Fecha tentativa de entrega cambiada',
            'document_regenerated' => 'Se regeneró el comprobante de ingreso',
            'public_link_regenerated' => 'Se regeneró el link público (el QR impreso anterior dejó de funcionar)',
        ],
        'work_order_note' => [
            'created' => 'Nota interna creada',
            'updated' => 'Nota interna modificada',
            'deleted' => 'Nota interna eliminada',
        ],
    ],

    // Log names (activity_log.log_name).
    'logs' => [
        'security' => 'Seguridad',
        'auth' => 'Autenticación',
        'settings' => 'Configuración',
        'clients' => 'Clientes',
        'workshop' => 'Taller',
    ],

    'subjects' => [
        'user' => 'Usuario',
        'role' => 'Rol',
        'business_profile' => 'Datos del negocio',
        'setting' => 'Parámetro',
        'client' => 'Cliente',
        'device_type' => 'Tipo de equipo',
        'device_brand' => 'Marca',
        'device_model' => 'Modelo',
        'device' => 'Equipo',
        'common_fault' => 'Falla frecuente',
        'work_order' => 'Orden de trabajo',
        'work_order_note' => 'Nota de orden de trabajo',
    ],

    'fields' => [
        'name' => 'Nombre',
        'email' => 'Correo electrónico',
        'deactivated_at' => 'Desactivado el',
        'is_technician' => 'Puede ser asignado como técnico',
        'roles' => 'Roles',
        'permissions' => 'Permisos',
        'type' => 'Tipo',
        'document_type' => 'Tipo de documento',
        'document_number' => 'Número de documento',
        'tax_condition' => 'Condición frente al IVA',
        'mobile_phone' => 'Celular',
        'phone' => 'Teléfono',
        'address' => 'Dirección',
        'city' => 'Ciudad',
        'notes' => 'Notas internas',
        'accessory_options' => 'Accesorios',
        'intake_checklist' => 'Checklist de ingreso',
        'requires_imei' => 'Pide IMEI',
        'sort_order' => 'Orden',
        'is_active' => 'Activo',
        'client_id' => 'Cliente',
        'device_type_id' => 'Tipo de equipo',
        'device_brand_id' => 'Marca',
        'device_model_id' => 'Modelo',
        'variant' => 'Variante',
        'serial_number' => 'Número de serie o IMEI',
        'number' => 'Número',
        'technician_id' => 'Técnico',
        'status' => 'Estado',
        'outcome' => 'Resultado',
        'brought_by_name' => 'Quién trae el equipo',
        'brought_by_phone' => 'Teléfono de quien trae el equipo',
        'problem_description' => 'Falla declarada',
        'reported_faults' => 'Fallas elegidas',
        'accessories' => 'Accesorios',
        'accessories_other' => 'Otros accesorios',
        'physical_condition' => 'Estado físico',
        'data_backup_authorized' => 'Respaldo autorizado',
        'device_password_type' => 'Tipo de bloqueo',
        'diagnosis_fee' => 'Monto del diagnóstico',
        'diagnosis_fee_note' => 'Motivo del monto',
        'diagnosis' => 'Diagnóstico',
        'estimated_delivery_on' => 'Fecha tentativa de entrega',
        'work_performed' => 'Trabajo realizado',
        'cancel_reason' => 'Motivo de la anulación',
        'notify_client' => 'Avisar al cliente',
        'body' => 'Nota',
    ],

    'context' => [
        'ip' => 'Dirección IP',
        'user_agent' => 'Navegador',
        'email' => 'Correo intentado',
        'remember' => 'Con "recordarme"',
        'via' => 'Origen',
        'reactivated' => 'Se reactivó el usuario',
        'admin_role_assigned' => 'Se asignó el rol Administrador',
    ],

    // Field labels that depend on the subject (the generic ones are in "fields"):
    // 'subject_fields' => ['<subject>' => ['<field>' => '<label>']].
    'subject_fields' => [],

    /*
    |--------------------------------------------------------------------------
    | Interface texts (resources/js/pages/activity)
    |--------------------------------------------------------------------------
    */

    'index' => [
        'title' => 'Actividad',
        'description' => 'Registro de lo que se hizo en el sistema: quién, qué y cuándo. No se puede modificar.',
        'empty' => 'Todavía no hay actividad registrada.',
        'empty_filtered' => 'No hay actividad para los filtros elegidos.',
        'deleted_subject' => '(eliminado)',
        'no_causer' => 'Sistema o visitante',
        'by' => 'por :name',
        'changes' => 'Cambios',
        'context' => 'Datos de la solicitud',
        'before' => 'Antes',
        'after' => 'Después',
    ],

    'filters' => [
        'log' => 'Registro',
        'all_logs' => 'Todos los registros',
        'causer' => 'Usuario',
        'all_causers' => 'Todos los usuarios',
        'subject_type' => 'Tipo',
        'all_subject_types' => 'Todos los tipos',
        'event' => 'Evento',
        'all_events' => 'Todos los eventos',
        'from' => 'Desde',
        'to' => 'Hasta',
    ],

];
