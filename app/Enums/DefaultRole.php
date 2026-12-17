<?php

namespace App\Enums;

/**
 * Roles every installation starts with (docs/proyecto.md section 2.1). The
 * value is the stable roles.key, so seeders and migrations find the role
 * even after an administrator renamed it. Roles only group permissions:
 * authorization never checks them.
 */
enum DefaultRole: string
{
    case Admin = 'admin';
    case Reception = 'reception';
    case Technician = 'technician';

    /**
     * Name the role is created with (editable afterwards, except the administrator).
     */
    public function defaultName(): string
    {
        return __('roles.defaults.'.$this->value);
    }

    /**
     * System roles cannot be renamed, deleted nor have their permissions edited.
     */
    public function isSystem(): bool
    {
        return $this === self::Admin;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
