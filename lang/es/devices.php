<?php

return [

    'flash' => [
        'created' => 'Equipo cargado.',
        'updated' => 'Equipo actualizado.',
    ],

    'validation' => [
        'client_gone' => 'El cliente no existe o fue dado de baja.',
        'type_inactive' => 'El tipo de equipo no existe o está desactivado.',
        'brand_inactive' => 'La marca no existe o está desactivada.',
        'model_mismatch' => 'El modelo no existe, está desactivado o no es de esa marca y ese tipo de equipo.',
        'imei_required' => 'Cargá el IMEI o marcá que no se pudo obtener.',
        'imei_invalid' => 'El IMEI tiene que tener 15 dígitos y un dígito verificador válido.',
        'no_control' => 'El campo no puede tener caracteres de control.',
        'duplicates' => 'Ya hay equipos con ese número de serie o IMEI. Revisalos o cargá el equipo igual.',
    ],

    'duplicates' => [
        'this_client' => 'este cliente',
        'other_client' => 'otro cliente',
    ],

    'attributes' => [
        'client_id' => 'cliente',
        'device_type_id' => 'tipo de equipo',
        'device_brand_id' => 'marca',
        'device_model_id' => 'modelo',
        'variant' => 'variante',
        'serial_number' => 'número de serie',
        'imei' => 'IMEI',
        'notes' => 'notas',
    ],

];
