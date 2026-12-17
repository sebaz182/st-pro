<?php

return [

    'types' => [
        'individual' => 'Particular',
        'business' => 'Empresa',
    ],

    'document_types' => [
        'dni' => 'DNI',
        'cuit' => 'CUIT',
        'cuil' => 'CUIL',
        'passport' => 'Pasaporte',
        'other' => 'Otro',
    ],

    'flash' => [
        'created' => 'Cliente cargado.',
        'updated' => 'Cliente actualizado.',
        'deleted' => 'Cliente dado de baja.',
        'deleted_with_open_orders' => 'Cliente dado de baja. Tenía :count órdenes de trabajo abiertas.',
    ],

    'validation' => [
        'contact_required' => 'Cargá al menos un medio de contacto: celular o correo electrónico.',
        'mobile_invalid' => 'El celular no es un número válido de Argentina.',
        'no_control' => 'El campo no puede tener caracteres de control.',
        'document_type_required' => 'Elegí el tipo de documento.',
        'duplicates' => 'Ya hay clientes con el mismo celular, documento o correo. Revisalos o cargá el cliente igual.',
    ],

    'attributes' => [
        'type' => 'tipo',
        'name' => 'nombre',
        'document_type' => 'tipo de documento',
        'document_number' => 'número de documento',
        'tax_condition' => 'condición frente al IVA',
        'mobile_phone' => 'celular',
        'phone' => 'teléfono',
        'email' => 'correo electrónico',
        'address' => 'dirección',
        'city' => 'ciudad',
        'notes' => 'notas',
    ],

    'tabs' => [
        'pending' => 'Disponible en un paso próximo.',
    ],

];
