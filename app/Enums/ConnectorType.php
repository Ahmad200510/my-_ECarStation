<?php

namespace App\Enums;

enum ConnectorType: string
{
    case TYPE_2 = 'Type2';
    case CCS2 = 'CCS2';
    case CHADEMO = 'CHAdeMO';

    public function label(): string
    {
        return __('enums.connector_type.'.match ($this) {
            self::TYPE_2 => 'type_2',
            self::CCS2 => 'ccs2',
            self::CHADEMO => 'chademo',
        });
    }

    public function powerType(): PowerType
    {
        return match ($this) {
            self::TYPE_2 => PowerType::AC,
            self::CCS2, self::CHADEMO => PowerType::DC,
        };
    }
}
