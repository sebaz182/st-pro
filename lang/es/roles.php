<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Roles (security module)
    |--------------------------------------------------------------------------
    */

    'attributes' => [
        'name' => 'nombre',
        'permissions' => 'permisos',
        'permissions.*' => 'permiso',
    ],

    // Permission groups (first segment of the permission name).
    'groups' => [
        'users' => 'Usuarios',
        'roles' => 'Roles',
        'activity' => 'Registro de actividad',
        'settings' => 'Configuración',
        'clients' => 'Clientes',
        'work_orders' => 'Órdenes de trabajo',
    ],

    // Names the default roles are created with (App\Enums\DefaultRole).
    'defaults' => [
        'admin' => 'Administrador',
        'reception' => 'Recepción',
        'technician' => 'Técnico',
    ],

    'flash' => [
        'created' => 'Rol creado.',
        'updated' => 'Rol actualizado.',
        'deleted' => 'Rol eliminado.',
    ],

    'validation' => [
        'name_taken' => 'Ya existe un rol con ese nombre.',
        'permission_not_grantable' => 'No podés dar el permiso ":permission" porque vos no lo tenés.',
        'has_users' => 'No se puede eliminar el rol porque tiene usuarios asignados.',
    ],

    'policy' => [
        'system' => 'Los roles del sistema no se pueden modificar ni eliminar.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Interface texts (resources/js/pages/roles)
    |--------------------------------------------------------------------------
    */

    'index' => [
        'title' => 'Roles',
        'description' => 'Los roles agrupan permisos. Cada usuario tiene uno o más roles.',
        'create' => 'Nuevo rol',
        'search' => 'Buscar roles',
        'search_placeholder' => 'Buscar por nombre',
        'empty' => 'Todavía no hay roles.',
        'empty_filtered' => 'No encontramos roles con ese nombre.',
        'view_permissions' => 'Ver permisos',
        'permissions_of' => 'Permisos del rol :name',
    ],

    'columns' => [
        'name' => 'Nombre',
        'users' => 'Usuarios',
        'permissions' => 'Permisos',
    ],

    'users_count' => '{0} Sin usuarios|{1} :count usuario|[2,*] :count usuarios',
    'permissions_count' => ':count de :total permisos',
    'system' => 'Sistema',
    'system_help' => 'Es un rol del sistema: no se puede renombrar, eliminar ni cambiar sus permisos.',

    'create' => [
        'title' => 'Nuevo rol',
        'description' => 'Elegí un nombre y los permisos que va a tener el rol.',
        'submit' => 'Crear rol',
    ],

    'edit' => [
        'title' => 'Editar rol',
        'heading' => 'Editar el rol :name',
        'submit' => 'Guardar cambios',
        'has_users' => 'No se puede eliminar porque tiene usuarios asignados.',
    ],

    'form' => [
        'name' => 'Nombre',
        'name_placeholder' => 'Por ejemplo: Mostrador',
        'permissions' => 'Permisos',
        'permissions_help' => 'Solo podés dar permisos que vos también tenés.',
        'select_all' => 'Seleccionar todos los permisos de :group',
        'not_grantable' => 'No tenés este permiso, así que no lo podés dar.',
        'selected' => ':count de :total seleccionados',
    ],

    'actions' => [
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ],

    'confirm' => [
        'delete' => [
            'title' => '¿Eliminar el rol :name?',
            'description' => 'Esta acción no se puede deshacer.',
            'action' => 'Eliminar rol',
        ],
    ],

];
