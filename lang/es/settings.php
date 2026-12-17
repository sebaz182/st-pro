<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Settings screens: business, modules and appearance (Vue frontend)
    |--------------------------------------------------------------------------
    |
    | Keep values as plain strings: the Vite plugin parses this file statically.
    |
    */

    'color' => [
        'picker' => 'Elegir el color: :color',
        'sample' => 'Muestra del color: :color',
        'clear' => 'Quitar',
        'suggested' => 'Colores sugeridos',
        'use' => 'Usar el color :color',
    ],

    'logo' => [
        'alt' => 'Logo del negocio',
        'empty' => 'Sin logo',
        'description' => 'PNG, JPG o SVG, hasta 1 MB. Se guarda apenas lo elegís y se usa en el menú, el ingreso, los comprobantes y los mails. De él sale también el ícono de la pestaña.',
        'file' => 'Archivo del logo',
        'choose' => 'Elegir logo',
        'change' => 'Cambiar logo',
        'uploading' => 'Subiendo...',
        'remove' => 'Quitar logo',
        'remove_title' => '¿Quitar el logo?',
        'remove_description' => 'El sistema vuelve a mostrar el ícono neutro hasta que subas otro logo.',
        'too_big' => 'El logo no puede superar 1 MB.',
        'wrong_type' => 'El logo debe ser un archivo PNG, JPG o SVG.',
    ],

    'preview' => [
        'menu_active' => 'Inicio',
        'menu_item' => 'Equipos',
        'menu_item_2' => 'Clientes',
        'title' => 'Órdenes',
        'button' => 'Nueva orden',
        'card' => 'Orden de ejemplo',
        'table_head' => 'Equipo',
        'table_state' => 'Estado',
        'table_row' => 'Notebook',
        'table_value' => 'Listo',
        'notice' => 'Falta el repuesto',
        'pdf' => 'Comprobante',
        'company_off' => 'Activá "Tema de la empresa" para ver cómo queda.',
    ],

    'business' => [
        'title' => 'Negocio',
        'description' => 'Los datos, el logo, los colores y la zona horaria de tu servicio técnico.',
        'not_configured' => 'Todavía no cargaste los datos del negocio. Empezá por el nombre: es el que se ve en el menú, los comprobantes y los mails.',
        'read_only' => 'Podés ver estos datos, pero no tenés permiso para cambiarlos.',
        'leave_confirm' => 'Tenés cambios sin guardar. Si salís ahora se pierden. ¿Querés salir igual?',
        'unsaved' => 'Tenés cambios sin guardar.',
        'discard' => 'Descartar cambios',
        'reset' => 'Restablecer',
        'preview_updating' => 'Actualizando...',
        'preview_failed' => 'No pudimos actualizar la vista previa. Los colores se guardan igual.',
        'not_specified' => 'Sin especificar',
        'default_theme_auto' => 'Automático (el tema de la empresa si está activo)',
        'social_placeholder' => 'Usuario o enlace',

        'sections' => [
            'data' => 'Datos',
            'data_description' => 'Quién sos y cómo te encuentran tus clientes. Lo que cargues acá aparece en los comprobantes y los mails.',
            'logo' => 'Logo',
            'logo_description' => 'La imagen de tu negocio.',
            'appearance' => 'Apariencia',
            'appearance_description' => 'El color de tu marca y, si querés, una paleta completa propia para el sistema.',
            'regional' => 'Regional',
            'regional_description' => 'Zona horaria y moneda. Definen las fechas y los importes del sistema.',
            'details' => 'Así se ve en los comprobantes y mails',
            'details_description' => 'Estos son los datos guardados. Lo que no está cargado no se imprime. Se actualiza cuando guardás.',
        ],

        'groups' => [
            'identity' => 'Identidad',
            'fiscal' => 'Datos fiscales',
            'address' => 'Domicilio',
            'contact' => 'Contacto',
            'social' => 'Redes sociales',
            'footer' => 'Pie de los comprobantes',
            'brand_color' => 'Color de marca',
            'company_theme' => 'Tema de la empresa',
            'default_theme' => 'Tema por defecto de los usuarios',
            'preview' => 'Vista previa',
        ],

        'fields' => [
            'name' => 'Nombre del negocio',
            'legal_name' => 'Razón social',
            'tax_id' => 'CUIT',
            'tax_condition' => 'Condición frente al IVA',
            'street' => 'Calle y número',
            'city' => 'Localidad',
            'province' => 'Provincia',
            'postal_code' => 'Código postal',
            'phone' => 'Teléfono',
            'whatsapp' => 'WhatsApp',
            'email' => 'Correo electrónico',
            'website' => 'Sitio web',
            'opening_hours_text' => 'Horario de atención',
            'document_footer' => 'Texto al pie',
            'timezone' => 'Zona horaria',
            'currency_code' => 'Código de moneda',
            'currency_symbol' => 'Símbolo de moneda',
            'default_theme' => 'Tema por defecto',
        ],

        'help' => [
            'tax_id' => 'Solo números, con o sin guiones.',
            'whatsapp' => 'Con código de país, por ejemplo +54 9 11 1234-5678.',
            'opening_hours_text' => 'Por ejemplo: Lunes a viernes de 9 a 18 h.',
            'social' => 'Escribí el usuario o el enlace. Las que dejes vacías no se muestran.',
            'document_footer' => 'Un texto corto que se imprime al final de cada comprobante, por ejemplo las condiciones del servicio.',
            'brand_color' => 'Se usa en botones, enlaces y menú, en los temas Claro, Oscuro y Según el sistema. Si lo dejás vacío, el sistema usa colores neutros.',
            'company_theme' => 'Una paleta completa a tu gusto. Cada usuario puede elegir trabajar con ella.',
            'default_theme' => 'Es el tema que ven los usuarios nuevos, o quienes todavía no eligieron uno. Ahora se usa: :theme.',
            'preview' => 'Así se ve cada tema con el nombre, el logo y los colores de este formulario, aunque todavía no los hayas guardado.',
        ],

        'palettes' => [
            'title' => 'Paletas sugeridas',
            'help' => 'Elegí una como punto de partida y después retocá los colores.',
        ],

        'theme' => [
            'base' => 'Base del tema',
            'base_help' => 'Define si el tema parte de fondos claros o de fondos oscuros.',
            'base_light' => 'Clara',
            'base_dark' => 'Oscura',
            'help_primary' => 'Botones y enlaces.',
            'help_secondary' => 'Acentos y botones secundarios.',
            'help_background' => 'Fondo de las pantallas.',
            'help_card' => 'Fondo de tarjetas y paneles.',
            'help_sidebar' => 'Fondo del menú lateral.',
            'help_sidebar_active' => 'Ítem marcado en el menú lateral.',
            'automatic' => 'Los colores de los textos, los bordes y los avisos se calculan solos para que siempre se lean bien.',
            'warnings_note' => 'Son solo avisos: podés guardar igual, pero conviene revisar esos colores.',
        ],
    ],

    'modules' => [
        'title' => 'Módulos',
        'description' => 'Prendé solo lo que tu negocio usa. Apagar un módulo lo oculta, pero no borra ningún dato: al prenderlo de nuevo todo vuelve.',
        'on' => 'Prendido',
        'off' => 'Apagado',
        'requires' => 'Necesita',
        'disable_title' => '¿Apagar :module?',
        'disable_description' => 'El módulo :module deja de verse en el menú y en las pantallas. Los datos no se borran: al prenderlo de nuevo vuelven a estar.',
        'disable_confirm' => 'Apagar módulo',
    ],

    'appearance' => [
        'current' => 'En uso',
        'company_off' => 'Tu empresa todavía no activó su tema.',
        'company_off_link' => 'Activarlo en Negocio',
        'using_default' => 'Todavía no elegiste un tema: usás el que definió tu empresa. Al elegir uno, se guarda para tu usuario en cualquier equipo.',
        'descriptions' => [
            'light' => 'Fondos claros, con el color de tu empresa.',
            'dark' => 'Fondos oscuros, más cómodos con poca luz.',
            'system' => 'Claro u oscuro, según la configuración de tu equipo.',
            'brand' => 'La paleta completa que definió tu empresa.',
        ],
    ],

];
