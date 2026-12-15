<?php

namespace App\Enums;

enum RelationType: string
{
    case Related = 'related';
    case Blocks = 'blocks';
    case Duplicate = 'duplicate';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
