<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business settings (docs/proyecto.md section 4)
    |--------------------------------------------------------------------------
    */

    'default_name' => 'Mi servicio técnico',

    'title' => 'Datos del negocio',
    'description' => 'Identidad del negocio: datos, logo, colores y zona horaria.',

    'sections' => [
        'address' => 'Domicilio',
        'contact' => 'Contacto',
        'fiscal' => 'Datos fiscales',
    ],

    // Labels of the printable items (also used by App\Support\BusinessDetails).
    'fields' => [
        'name' => 'Nombre',
        'address' => 'Domicilio',
        'phone' => 'Teléfono',
        'whatsapp' => 'WhatsApp',
        'email' => 'Correo electrónico',
        'website' => 'Sitio web',
        'social_media' => 'Redes sociales',
        'opening_hours_text' => 'Horario de atención',
        'legal_name' => 'Razón social',
        'tax_id' => 'CUIT',
        'tax_condition' => 'Condición frente al IVA',
    ],

    'social_networks' => [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'x' => 'X',
        'youtube' => 'YouTube',
    ],

    'provinces' => [
        'buenos_aires' => 'Buenos Aires',
        'caba' => 'Ciudad Autónoma de Buenos Aires',
        'catamarca' => 'Catamarca',
        'chaco' => 'Chaco',
        'chubut' => 'Chubut',
        'cordoba' => 'Córdoba',
        'corrientes' => 'Corrientes',
        'entre_rios' => 'Entre Ríos',
        'formosa' => 'Formosa',
        'jujuy' => 'Jujuy',
        'la_pampa' => 'La Pampa',
        'la_rioja' => 'La Rioja',
        'mendoza' => 'Mendoza',
        'misiones' => 'Misiones',
        'neuquen' => 'Neuquén',
        'rio_negro' => 'Río Negro',
        'salta' => 'Salta',
        'san_juan' => 'San Juan',
        'san_luis' => 'San Luis',
        'santa_cruz' => 'Santa Cruz',
        'santa_fe' => 'Santa Fe',
        'santiago_del_estero' => 'Santiago del Estero',
        'tierra_del_fuego' => 'Tierra del Fuego',
        'tucuman' => 'Tucumán',
    ],

    'tax_conditions' => [
        'registered' => 'IVA Responsable Inscripto',
        'monotax' => 'Responsable Monotributo',
        'exempt' => 'IVA Sujeto Exento',
        'not_applicable' => 'IVA No Alcanzado',
        'final_consumer' => 'Consumidor final',
    ],

    'themes' => [
        'light' => 'Claro',
        'dark' => 'Oscuro',
        'system' => 'Según el sistema',
        'brand' => 'Tema de la empresa',
    ],

    'palettes' => [
        'technical_blue' => 'Azul técnico',
        'green' => 'Verde',
        'orange' => 'Naranja',
        'graphite' => 'Grafito',
        'burgundy' => 'Bordó',
    ],

    'theme_colors' => [
        'primary' => 'Principal',
        'secondary' => 'Secundario',
        'background' => 'Fondo de la página',
        'card' => 'Fondo de tarjetas',
        'sidebar' => 'Menú lateral',
        'sidebar_active' => 'Menú lateral activo',
        'muted' => 'Fondo atenuado',
        'destructive' => 'Color de error',
    ],

    // Contrast warnings of the company theme (ThemePalette::warnings).
    'theme_warnings' => [
        'text' => 'El texto sobre :color no llega a un contraste de :required:1 (queda en :ratio:1).',
        'primary' => 'El color :color casi no se distingue del fondo (contraste :ratio:1, se pide :required:1).',
        'destructive' => 'Los avisos de error casi no se distinguen del fondo (contraste :ratio:1, se pide :required:1).',
        'sidebar_active' => 'El menú lateral activo casi no se distingue del menú lateral (contraste :ratio:1).',
    ],

    'flash' => [
        'updated' => 'Datos del negocio guardados.',
        'logo_updated' => 'Logo actualizado.',
        'logo_removed' => 'Logo quitado.',
    ],

    'mail' => [
        'regards' => 'Saludos,',
    ],

    'attributes' => [
        'name' => 'nombre',
        'logo' => 'logo',
        'logo_raster' => 'logo en PNG',
        'brand_color' => 'color de marca',
        'street' => 'calle y número',
        'city' => 'localidad',
        'province' => 'provincia',
        'postal_code' => 'código postal',
        'phone' => 'teléfono',
        'whatsapp' => 'WhatsApp',
        'email' => 'correo electrónico',
        'website' => 'sitio web',
        'social_media' => 'redes sociales',
        'opening_hours_text' => 'horario de atención',
        'legal_name' => 'razón social',
        'tax_id' => 'CUIT',
        'tax_condition' => 'condición frente al IVA',
        'document_footer' => 'pie de los comprobantes',
        'timezone' => 'zona horaria',
        'currency_code' => 'código de moneda',
        'currency_symbol' => 'símbolo de moneda',
        'theme' => 'tema de la empresa',
        'theme.base' => 'base del tema',
        'theme.primary' => 'color principal',
        'theme.secondary' => 'color secundario',
        'theme.background' => 'color de fondo',
        'theme.card' => 'color de las tarjetas',
        'theme.sidebar' => 'color del menú lateral',
        'theme.sidebar_active' => 'color del menú lateral activo',
        'theme_enabled' => 'tema de la empresa',
        'default_theme' => 'tema por defecto',
    ],

    'validation' => [
        'no_control' => 'El campo :attribute no puede tener saltos de línea ni caracteres de control.',
        'brand_color' => 'El color de marca debe tener el formato #rrggbb.',
        'theme_color' => 'El color debe tener el formato #rrggbb.',
        'theme_required' => 'Para activar el tema de la empresa tenés que definir sus colores.',
        'default_theme_brand' => 'El tema de la empresa solo se puede elegir como tema por defecto si está activo.',
        'postal_code' => 'El código postal debe tener 4 dígitos o el formato C1425ABC.',
        'phone' => 'Ingresá un número válido: solo dígitos, espacios, +, paréntesis y guiones, con al menos 6 dígitos.',
        'whatsapp' => 'El WhatsApp debe estar con código de país, por ejemplo +54 9 11 1234-5678.',
        'currency_code' => 'El código de moneda debe tener 3 letras (por ejemplo ARS).',
        'logo_invalid' => 'El archivo no es una imagen válida (PNG, JPG o SVG).',
        'logo_type' => 'El logo debe ser un archivo PNG, JPG o SVG.',
        'logo_max' => 'El logo no puede superar 1 MB.',
        'logo_dimensions' => 'El logo debe medir entre 64 y 4000 píxeles de lado.',
        'logo_raster_without_svg' => 'La versión PNG solo se acepta junto con un logo SVG.',
        'theme_brand_inactive' => 'El tema de la empresa no está activo.',
    ],

];
