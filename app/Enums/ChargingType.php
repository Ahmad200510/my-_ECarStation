<?php

namespace App\Enums;

enum ChargingType: string
{
    case AC_22 = 'AC_22';
    case DC_50 = 'DC_50';
    case DC_100 = 'DC_100';
    case DC_150 = 'DC_150';
    case DC_250 = 'DC_250';

    public function label(): string
    {
        return __('enums.charging_type.'.strtolower($this->value));
    }

    public function modelName(): string
    {
        return match ($this) {
            self::AC_22 => 'Terra AC',
            self::DC_50 => 'Terra 54',
            self::DC_100 => 'Terra 100',
            self::DC_150 => 'Terra 150',
            self::DC_250 => 'Terra 250',
        };
    }

    public function powerKw(): int
    {
        return match ($this) {
            self::AC_22 => 22,
            self::DC_50 => 50,
            self::DC_100 => 100,
            self::DC_150 => 150,
            self::DC_250 => 250,
        };
    }

    public function currentType(): PowerType
    {
        return $this === self::AC_22 ? PowerType::AC : PowerType::DC;
    }

    /**
     * @return list<ConnectorType>
     */
    public function supportedConnectors(): array
    {
        return match ($this) {
            self::AC_22 => [ConnectorType::TYPE_2],
            self::DC_50, self::DC_100 => [ConnectorType::CCS2, ConnectorType::CHADEMO],
            self::DC_150, self::DC_250 => [ConnectorType::CCS2],
        };
    }
}
