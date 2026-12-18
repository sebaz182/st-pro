<?php

return [

    'statuses' => [
        'received' => 'Recibida',
        'in_diagnosis' => 'En diagnóstico',
        'awaiting_approval' => 'Esperando aprobación',
        'in_repair' => 'En reparación',
        'waiting_parts' => 'Esperando repuesto',
        'ready_for_pickup' => 'Lista para retirar',
        'delivered' => 'Entregada',
        'abandoned' => 'Abandonada',
        'cancelled' => 'Anulada',
    ],

    // What the client reads (public link, notices). Editable from Step 7.
    'client_texts' => [
        'received' => 'Recibimos tu equipo y está en cola para ser revisado.',
        'in_diagnosis' => 'Estamos revisando tu equipo para encontrar la falla.',
        'awaiting_approval' => 'Tenemos el presupuesto listo y esperamos tu aprobación.',
        'in_repair' => 'Tu equipo está en reparación.',
        'waiting_parts' => 'Estamos esperando un repuesto para seguir con la reparación.',
        'ready_for_pickup' => 'Tu equipo está listo para retirar.',
        'delivered' => 'El equipo fue entregado.',
        'abandoned' => 'El equipo está listo desde hace tiempo y todavía no fue retirado.',
        'cancelled' => 'El ingreso fue anulado.',
    ],

    'outcomes' => [
        'repaired' => 'Reparado',
        'not_repairable' => 'No tiene reparación',
        'no_fault_found' => 'Sin falla encontrada',
        'quote_rejected' => 'Presupuesto rechazado',
        'withdrawn' => 'Retirado sin reparar',
    ],

    'password_types' => [
        'pin' => 'PIN',
        'password' => 'Contraseña',
        'pattern' => 'Patrón',
    ],

    'checklist_results' => [
        'works' => 'Funciona',
        'fails' => 'No funciona',
        'untested' => 'No se pudo probar',
    ],

    'documents' => [
        'intake_receipt' => 'Comprobante de ingreso',
    ],

    // Quick tabs of the list.
    'tabs' => [
        'open' => 'Abiertas',
        'to_diagnose' => 'Para diagnosticar',
        'awaiting_approval' => 'Esperando aprobación',
        'in_repair' => 'En reparación',
        'ready' => 'Listas',
        'abandoned' => 'Abandonadas',
        'all' => 'Todas',
    ],

    'flash' => [
        'created' => 'Equipo ingresado: :code.',
        'updated' => 'Datos de ingreso actualizados.',
        'assigned' => 'Técnico asignado.',
        'diagnosis_started' => 'Tomaste la orden: está en diagnóstico.',
        'diagnosis_saved' => 'Diagnóstico guardado.',
        'estimated_delivery_saved' => 'Fecha tentativa de entrega guardada.',
        'ready' => 'La orden quedó lista para retirar.',
        'paused' => 'La orden quedó esperando repuesto.',
        'resumed' => 'La orden volvió a reparación.',
        'withdrawn' => 'Se registró el retiro del equipo sin reparar.',
        'cancelled' => 'La orden fue anulada.',
        'note_saved' => 'Nota guardada.',
        'note_deleted' => 'Nota eliminada.',
    ],

    'errors' => [
        'stale' => 'La orden cambió mientras la mirabas. Recargá para ver el estado actual.',
        'closed' => 'La orden ya está cerrada y no se puede modificar.',
        'client_deleted' => 'El cliente fue dado de baja: la orden es solo de lectura.',
        'no_password' => 'La orden no tiene contraseña guardada.',
    ],

    'validation' => [
        'device_required' => 'Elegí un equipo del cliente o cargá uno nuevo.',
        'device_of_other_client' => 'El equipo no existe o no es de este cliente.',
        'checklist_key' => 'Un ítem del checklist no corresponde a este tipo de equipo.',
        'checklist_incomplete' => 'Completá el checklist: marcá cada ítem como funciona, no funciona o no se pudo probar.',
        'accessory_unknown' => 'Un accesorio no está entre los del tipo de equipo. Usá "Otros" para los demás.',
        'password_required' => 'Cargá la contraseña, el PIN o el patrón del equipo.',
        'password_pin' => 'El PIN tiene que tener entre 4 y 16 dígitos.',
        'password_pattern' => 'El patrón tiene que unir entre 4 y 9 puntos distintos de la grilla (1 a 9).',
        'password_password' => 'La contraseña no puede tener caracteres de control.',
        'fee_note_required' => 'Explicá por qué el monto del diagnóstico es distinto del configurado.',
        'no_control' => 'El campo no puede tener caracteres de control.',
        'technician_not_assignable' => 'El usuario no puede ser asignado como técnico: tiene que estar activo y marcado como técnico.',
        'reason_required' => 'Indicá el motivo.',
        'outcome_invalid' => 'El resultado elegido no corresponde al estado actual de la orden.',
        'diagnosis_required' => 'Cargá el diagnóstico antes de marcar la orden como lista.',
        'work_performed_required' => 'Contá el trabajo realizado o el motivo por el que no se pudo reparar.',
        'date_past' => 'La fecha tentativa no puede ser anterior a hoy.',
        'date_format' => 'La fecha tiene que tener el formato AAAA-MM-DD.',
    ],

    'attributes' => [
        'client_id' => 'cliente',
        'device_id' => 'equipo',
        'device' => 'equipo',
        'problem_description' => 'falla declarada',
        'reported_fault_ids' => 'fallas',
        'intake_checklist' => 'checklist',
        'accessories' => 'accesorios',
        'accessories_other' => 'otros accesorios',
        'physical_condition' => 'estado físico',
        'data_backup_authorized' => 'respaldo autorizado',
        'device_password' => 'contraseña del equipo',
        'device_password_type' => 'tipo de bloqueo',
        'brought_by_name' => 'nombre de quien trae el equipo',
        'brought_by_phone' => 'teléfono de quien trae el equipo',
        'diagnosis_fee' => 'monto del diagnóstico',
        'diagnosis_fee_note' => 'motivo del monto',
        'notify_client' => 'avisar al cliente',
        'technician_id' => 'técnico',
        'diagnosis' => 'diagnóstico',
        'estimated_delivery_on' => 'fecha tentativa de entrega',
        'outcome' => 'resultado',
        'work_performed' => 'trabajo realizado',
        'reason' => 'motivo',
        'body' => 'nota',
    ],

];
