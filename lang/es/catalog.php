<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Device catalog (Configuración > Equipos)
    |--------------------------------------------------------------------------
    */

    'flash' => [
        'type_created' => 'Tipo de equipo creado.',
        'type_updated' => 'Tipo de equipo actualizado.',
        'type_activated' => 'Tipo de equipo activado.',
        'type_deactivated' => 'Tipo de equipo desactivado.',
        'type_deleted' => 'Tipo de equipo eliminado.',
        'type_in_use' => 'El tipo de equipo está en uso, así que no se borró: se desactivó.',

        'brand_created' => 'Marca creada.',
        'brand_updated' => 'Marca actualizada.',
        'brand_activated' => 'Marca activada.',
        'brand_deactivated' => 'Marca desactivada.',
        'brand_deleted' => 'Marca eliminada.',
        'brand_in_use' => 'La marca está en uso, así que no se borró: se desactivó.',

        'model_created' => 'Modelo creado.',
        'model_updated' => 'Modelo actualizado.',
        'model_activated' => 'Modelo activado.',
        'model_deactivated' => 'Modelo desactivado.',
        'model_deleted' => 'Modelo eliminado.',
        'model_in_use' => 'El modelo está en uso, así que no se borró: se desactivó.',

        'fault_created' => 'Falla frecuente creada.',
        'fault_updated' => 'Falla frecuente actualizada.',
        'fault_activated' => 'Falla frecuente activada.',
        'fault_deactivated' => 'Falla frecuente desactivada.',
        'fault_deleted' => 'Falla frecuente eliminada.',
        'fault_in_use' => 'La falla frecuente está en uso, así que no se borró: se desactivó.',
    ],

    'validation' => [
        'no_control' => 'El campo no puede tener caracteres de control.',
        'name_invalid' => 'El nombre tiene que tener al menos una letra o un número.',
        'type_taken' => 'Ya existe un tipo de equipo con ese nombre.',
        'brand_taken' => 'Ya existe una marca con ese nombre (puede estar desactivada).',
        'model_taken' => 'Ya existe un modelo con ese nombre para esa marca y ese tipo (puede estar desactivado).',
        'brand_inactive' => 'La marca no existe o está desactivada.',
        'type_inactive' => 'El tipo de equipo no existe o está desactivado.',
        'checklist_label_required' => 'Escribí el texto de cada ítem del checklist.',
    ],

    'attributes' => [
        'name' => 'nombre',
        'requires_imei' => 'pide IMEI',
        'sort_order' => 'orden',
        'is_active' => 'activo',
        'accessory_options' => 'accesorios',
        'accessory_options.*' => 'accesorio',
        'intake_checklist' => 'checklist',
        'intake_checklist.*.label' => 'ítem del checklist',
        'device_brand_id' => 'marca',
        'device_type_id' => 'tipo de equipo',
    ],

];
