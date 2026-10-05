<?php

namespace App\Enums;

enum RoleName: string
{
    case ADMINISTRATOR = 'Administrator';
    case FRONT_OFFICE = 'Front Office';
    case STAFF = 'Staff';
    case REGISTERED_VISITOR = 'Registered Visitor';
    case LEADERSHIP_SECRETARY = 'Sekretaris Pimpinan';

    /**
     * Get all role values as an array.
     *
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get the badge color identifier for the role.
     */
    public function getBadgeColor(): string
    {
        return match ($this) {
            self::ADMINISTRATOR => 'danger',
            self::FRONT_OFFICE => 'warning',
            self::STAFF => 'info',
            self::REGISTERED_VISITOR => 'success',
            self::LEADERSHIP_SECRETARY => 'info',
        };
    }
}
