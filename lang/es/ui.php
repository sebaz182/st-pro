<?php

return [

    /*
    |--------------------------------------------------------------------------
    | General interface texts (layout, navigation and shared components)
    |--------------------------------------------------------------------------
    |
    | Used by the Vue frontend through laravel-vue-i18n. Keep values as plain
    | strings (no concatenation): the Vite plugin parses this file statically.
    |
    */

    // Footer of the sidebar.
    'version' => 'Versión :version',

    'nav' => [
        'platform' => 'Plataforma',
        'operation' => 'Operación',
        'work_orders' => 'Órdenes de trabajo',
        'new_intake' => 'Nuevo ingreso',
        'workshop' => 'Taller',
        'install_app' => 'Instalar en este equipo',
        'clients' => 'Clientes',
        'devices' => 'Equipos',
        'administration' => 'Administración',
        'dashboard' => 'Inicio',
        'users' => 'Usuarios',
        'roles' => 'Roles',
        'activity' => 'Actividad',
        'settings' => 'Configuración',
        'business' => 'Negocio',
        'modules' => 'Módulos',
        'theme' => 'Tema',
        'logout' => 'Cerrar sesión',
        'menu' => 'Menú de navegación',
        'open_menu' => 'Abrir el menú',
        'user_menu' => 'Menú de usuario',
        'toggle_sidebar' => 'Mostrar u ocultar el menú lateral',
        'breadcrumb' => 'Ubicación',
        'more' => 'Más',
        'badge_label' => 'pendientes',
    ],

    'common' => [
        'save' => 'Guardar',
        'saving' => 'Guardando...',
        'saved' => 'Guardado.',
        'cancel' => 'Cancelar',
        'close' => 'Cerrar',
        'confirm' => 'Confirmar',
        'back' => 'Volver',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
        'search' => 'Buscar',
        'filters' => 'Filtros',
        'clear_filters' => 'Limpiar filtros',
        'all' => 'Todos',
        'actions' => 'Acciones',
        'actions_for' => 'Acciones para :name',
        'loading' => 'Cargando...',
        'yes' => 'Sí',
        'no' => 'No',
        'never' => 'Nunca',
        'empty_value' => '(vacío)',
        'unknown' => 'Desconocido',
        'system' => 'Sistema',
        'you' => 'Vos',
        'details' => 'Detalles',
        'show_details' => 'Ver detalle',
        'hide_details' => 'Ocultar detalle',
        'error_title' => 'No se pudo completar la acción',
    ],

    // Errors of requests that do not return an Inertia page (shown as toasts).
    'errors' => [
        'forbidden' => 'No tenés permiso para realizar esta acción.',
        'not_found' => 'No encontramos lo que buscabas. Puede que haya sido eliminado.',
        'throttled' => 'Hiciste demasiados intentos seguidos. Esperá un minuto y volvé a probar.',
        'expired' => 'La página venció por inactividad. Recargala y volvé a intentarlo.',
        'server' => 'Ocurrió un error inesperado. Probá de nuevo en unos minutos.',
    ],

    'table' => [
        'sort_by' => 'Ordenar por :column',
        'sorted_asc' => 'orden ascendente',
        'sorted_desc' => 'orden descendente',
        'no_results' => 'No hay resultados para los filtros elegidos.',
    ],

    'pagination' => [
        'label' => 'Paginación',
        'previous' => 'Anterior',
        'next' => 'Siguiente',
        'page' => 'Página :page',
        'summary' => 'Mostrando :from a :to de :total',
        'summary_empty' => 'Sin resultados',
    ],

    'appearance' => [
        'light' => 'Claro',
        'dark' => 'Oscuro',
        'system' => 'Sistema',
    ],

    'dashboard' => [
        'title' => 'Inicio',
        'welcome' => 'Hola, :name',
        'welcome_description' => 'Te damos la bienvenida a :app. Usá el menú lateral para acceder a cada sección.',
        'coming_soon' => 'Acá vas a ver el resumen del taller a medida que se sumen los módulos.',
    ],

    'auth' => [
        'email' => 'Correo electrónico',
        'email_placeholder' => 'nombre@ejemplo.com',
        'password' => 'Contraseña',
        'password_confirmation' => 'Repetí la contraseña',
        'new_password' => 'Nueva contraseña',
        'remember' => 'Recordarme',
        'login' => [
            'head' => 'Iniciar sesión',
            'title' => 'Ingresá a tu cuenta',
            'description' => 'Ingresá tu correo electrónico y tu contraseña',
            'forgot' => '¿Olvidaste tu contraseña?',
            'submit' => 'Ingresar',
            'help' => '¿Nunca activaste tu cuenta o no podés ingresar? Pedile a un administrador que te reenvíe la invitación.',
        ],
        'forgot' => [
            'head' => 'Olvidé mi contraseña',
            'title' => '¿Olvidaste tu contraseña?',
            'description' => 'Ingresá tu correo electrónico y te enviamos un link para restablecerla',
            'submit' => 'Enviar link de restablecimiento',
            'back' => 'O volvé a',
            'back_link' => 'iniciar sesión',
        ],
        'reset' => [
            'head' => 'Restablecer contraseña',
            'title' => 'Restablecer contraseña',
            'description' => 'Elegí tu nueva contraseña',
            'submit' => 'Restablecer contraseña',
        ],
        'confirm' => [
            'head' => 'Confirmar contraseña',
            'title' => 'Confirmá tu contraseña',
            'description' => 'Esta es una sección protegida. Confirmá tu contraseña para continuar.',
            'submit' => 'Confirmar contraseña',
        ],
    ],

    'date_input' => [
        'placeholder' => 'dd/mm/aaaa',
        'format_hint' => 'Formato: día/mes/año',
        'open_calendar' => 'Elegir en el calendario',
        'calendar' => 'Calendario',
        'previous_month' => 'Mes anterior',
        'next_month' => 'Mes siguiente',
        'invalid' => 'Fecha inválida. Usá dd/mm/aaaa.',
        'before_min' => 'La fecha no puede ser anterior al :date.',
        'after_max' => 'La fecha no puede ser posterior al :date.',
    ],

    'settings' => [
        'title' => 'Configuración',
        'description' => 'Administrá tu perfil y tu cuenta',
        'nav' => [
            'profile' => 'Perfil',
            'password' => 'Contraseña',
            'appearance' => 'Apariencia',
        ],
        'profile' => [
            'head' => 'Perfil',
            'title' => 'Datos del perfil',
            'description' => 'Actualizá tu nombre',
            'name' => 'Nombre',
            'name_placeholder' => 'Nombre y apellido',
            'email' => 'Correo electrónico',
            'email_help' => 'Para cambiar tu correo electrónico, pedíselo a un administrador.',
        ],
        'password' => [
            'head' => 'Contraseña',
            'title' => 'Cambiar contraseña',
            'description' => 'Usá una contraseña larga y difícil de adivinar para mantener tu cuenta segura. Al cambiarla se cierran tus sesiones abiertas en otros dispositivos',
            'current' => 'Contraseña actual',
            'new' => 'Nueva contraseña',
            'confirmation' => 'Repetí la nueva contraseña',
            'submit' => 'Guardar contraseña',
        ],
        'appearance' => [
            'head' => 'Apariencia',
            'title' => 'Apariencia',
            'description' => 'Elegí cómo querés ver el sistema. Se guarda en tu usuario y te sigue en cualquier equipo',
        ],
    ],

    // Change history shared by the history screens.
    'history' => [
        'before' => 'Antes',
        'after' => 'Después',
        'by' => 'por :name',
        'no_causer' => 'por el sistema',
        'empty' => 'Todavía no hay cambios registrados.',
    ],

    // Install the app (PWA).
    'pwa' => [
        'ios_title' => 'Instalar en tu iPhone o iPad',
        'ios_description' => 'Se agrega a la pantalla de inicio y se abre como una aplicación.',
        'ios_step_share' => 'Tocá el botón Compartir de Safari (el cuadrado con la flecha hacia arriba).',
        'ios_step_add' => 'Elegí "Agregar a inicio".',
        'ios_step_confirm' => 'Confirmá con "Agregar".',
        'ios_close' => 'Entendido',
    ],

];
