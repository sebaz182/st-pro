<?php

/*
|--------------------------------------------------------------------------
| ST Pro parameters: defaults (docs/proyecto.md section 4.3)
|--------------------------------------------------------------------------
|
| Without a row in the "settings" table (key "<group>.<name>"), the value
| here applies. They are read through App\Support\AppSettings, which also
| writes them (and logs the change). Texts that are not set here (null) come
| from lang/es. Infrastructure and secrets stay in .env, never here.
*/

return [

    'numbering' => [
        'work_order_prefix' => 'OT-',
        'work_order_start' => 1,
        'quote_prefix' => 'P-',
    ],

    // Workshop parameters (used from the work orders step on).
    'workshop' => [
        'diagnosis_fee' => 0,
        'diagnosis_fee_deductible' => true,
        'warranty_days' => 90,
        'warranty_claim_charges_fee' => false,
        'quote_validity_days' => 15,
        'vat_mode' => 'included', // included | itemized
        'vat_rate' => 21,
        'prices_text' => 'Precios con IVA incluido',
        'intake_receipt_format' => 'a4', // a4 | thermal
        'thermal_width_mm' => 80,
        'public_quote_decision' => true,
        'pickup_reminder_days' => 7,
        'abandon_warning_days' => 15,
        'abandon_days' => 90,
        'pickup_code_enabled' => true,
        'public_link_days_after_close' => 30,
        'payment_methods' => ['cash', 'transfer', 'debit', 'credit', 'mercado_pago'],
        'label_width_mm' => 62,
        'label_height_mm' => 29,
        'label_copies' => 1,
        'intake_terms' => null,
        'warranty_terms' => null,
        'pickup_info' => null,
        'status_texts' => [],
    ],

    // Notice templates: "messages.<template>.enabled" / ".text".
    'messages' => [],

    // Modules that exist in this version: the others are shown as "coming soon"
    // and cannot be switched on. A module is added here when it is released.
    'available_modules' => ['agenda'],

    // Modules (docs/proyecto.md 1.6): default state (switched on or off).
    'modules' => [
        'agenda' => true,
        'stock' => false,
        'whatsapp' => false,
        'online_booking' => false,
    ],

    'appearance' => [
        // null: the company theme if it is active, otherwise "system".
        'default_theme' => null,
    ],

];
