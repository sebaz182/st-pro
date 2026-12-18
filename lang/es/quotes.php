<?php

return [
    'draft_label' => 'Presupuesto (borrador)',

    'kinds' => [
        'initial' => 'Presupuesto',
        'extension' => 'Ampliación',
    ],

    'statuses' => [
        'draft' => 'Borrador',
        'sent' => 'Enviado',
        'accepted' => 'Aceptado',
        'rejected' => 'Rechazado',
        'expired' => 'Vencido',
        'superseded' => 'Reemplazado',
    ],

    'vat_modes' => [
        'included' => 'Precios con IVA incluido',
        'itemized' => 'IVA discriminado',
    ],

    'channels' => [
        'counter' => 'En el mostrador',
        'phone' => 'Por teléfono',
        'whatsapp' => 'Por WhatsApp',
        'email' => 'Por correo',
        'public_link' => 'Desde el link del cliente',
    ],

    'line_kinds' => [
        'labor' => 'Mano de obra',
        'part' => 'Repuesto',
        'other' => 'Otro',
    ],

    // Reasons stored in the status timeline of the work order.
    'reasons' => [
        'sent' => 'Presupuesto :code enviado',
        'accepted' => 'Presupuesto :code aceptado',
        'rejected' => 'Presupuesto :code rechazado',
        'withdrawn' => 'Retiro sin reparar',
    ],

    'flash' => [
        'created' => 'Presupuesto en preparación.',
        'revised' => 'Nueva revisión en preparación.',
        'saved' => 'Presupuesto guardado.',
        'discarded' => 'Borrador descartado.',
        'sent' => 'Presupuesto :code enviado.',
        'accepted' => 'Presupuesto :code aceptado: la orden pasó a reparación.',
        'accepted_late' => 'Presupuesto :code aceptado fuera de término: la orden pasó a reparación.',
        'rejected' => 'Presupuesto :code rechazado.',
    ],

    'errors' => [
        'stale' => 'El presupuesto cambió mientras lo mirabas. Recargá para ver el estado actual.',
        'draft_exists' => 'La orden ya tiene un presupuesto en preparación.',
        'not_draft' => 'Solo se puede modificar un presupuesto en borrador.',
        'expired' => 'El presupuesto venció. Para aceptarlo hay que confirmar que se acepta fuera de término.',
        'accepted_exists' => 'La orden ya tiene un presupuesto aceptado: rechazá la ampliación y marcá la orden como lista para retirar.',
    ],

    'validation' => [
        'lines_required' => 'Cargá al menos una línea.',
        'too_many_lines' => 'Un presupuesto admite hasta :max líneas.',
        'amount_format' => 'Ingresá un monto válido, con hasta dos decimales.',
        'total_too_big' => 'El total del presupuesto es demasiado grande.',
        'diagnosis_required' => 'Cargá el diagnóstico de la orden antes de enviar el presupuesto.',
        'estimated_delivery_required' => 'Indicá la fecha tentativa de entrega (hoy o posterior).',
        'valid_until_range' => 'La validez tiene que ser entre hoy y los próximos 90 días.',
        'vat_rate_required' => 'Elegí la alícuota de IVA.',
        'no_control' => 'El campo no puede tener caracteres de control.',
    ],

    'attributes' => [
        'lines' => 'líneas',
        'lines.*.kind' => 'tipo',
        'lines.*.description' => 'descripción',
        'lines.*.quantity' => 'cantidad',
        'lines.*.unit_price' => 'precio unitario',
        'vat_mode' => 'modo de IVA',
        'vat_rate' => 'alícuota de IVA',
        'notes_for_client' => 'nota para el cliente',
        'valid_until' => 'validez',
        'estimated_delivery_on' => 'fecha tentativa de entrega',
        'channel' => 'canal de la respuesta',
        'accept_late' => 'aceptación fuera de término',
        'reason' => 'motivo',
    ],
];
