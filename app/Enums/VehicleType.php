<?php

namespace App\Enums;

enum VehicleType: string
{
    case SEDAN = 'SEDAN';
    case SUV = 'SUV';
    case HATCHBACK = 'HATCHBACK';
    case CROSSOVER = 'CROSSOVER';
    case VAN = 'VAN';
    case TRUCK = 'TRUCK';

    public function label(): string
    {
        return __('enums.vehicle_type.'.strtolower($this->value));
    }

    /**
     * @return list<ConnectorType>
     */
    public function supportedConnectors(): array
    {
        return ConnectorType::cases();
    }

    /**
     * @return list<PowerType>
     */
    public function supportedPowerTypes(): array
    {
        return [PowerType::AC, PowerType::DC];
    }
}
