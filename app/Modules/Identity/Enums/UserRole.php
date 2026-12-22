<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Customer = 'customer';

    /**
     * @return list<self>
     */
    public static function staffRoles(): array
    {
        return [
            self::Admin,
        ];
    }

    public function canAccessAdmin(): bool
    {
        return in_array($this, self::staffRoles(), true);
    }
}
