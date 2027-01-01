<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Owner = 'owner';       // School Owner / Principal
    case Clerk = 'clerk';       // Front-desk clerk / accountant
    case Teacher = 'teacher';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Owner => 'Owner / Principal',
            self::Clerk => 'Front-Desk Clerk',
            self::Teacher => 'Teacher',
        };
    }

    public function isSchoolStaff(): bool
    {
        return $this !== self::SuperAdmin;
    }
}
