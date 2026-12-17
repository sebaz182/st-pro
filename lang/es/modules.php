<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Modules (docs/proyecto.md section 1.6, App\Enums\Module)
    |--------------------------------------------------------------------------
    */

    'labels' => [
        'agenda' => 'Agenda',
        'stock' => 'Stock de repuestos',
        'whatsapp' => 'WhatsApp',
        'online_booking' => 'Reserva online',
    ],

    'descriptions' => [
        'agenda' => 'Turnos que carga el personal, horario de atención, días no laborables, recordatorios y recepción del equipo desde el turno.',
        'stock' => 'Catálogo de repuestos, existencias, movimientos, proveedores y consumo desde la orden de trabajo.',
        'whatsapp' => 'Envío de avisos al cliente por la API de WhatsApp.',
        'online_booking' => 'El cliente saca turno solo, desde internet.',
    ],

    'coming_soon' => 'Próximamente',

    'flash' => [
        'enabled' => 'Módulo :module prendido.',
        'disabled' => 'Módulo :module apagado. Los datos se conservan.',
    ],

    'validation' => [
        'unavailable' => 'El módulo :module todavía no está disponible.',
        'missing_dependencies' => 'Para prender :module primero hay que prender: :dependencies.',
        'required_by' => 'No se puede apagar :module porque lo necesita: :dependents.',
    ],

];
