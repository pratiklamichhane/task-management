<?php

namespace App\Enums;

enum ReleaseStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Ready = 'ready';
    case Released = 'released';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::InProgress => 'In Progress',
            self::Ready => 'Ready for Release',
            self::Released => 'Released',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
