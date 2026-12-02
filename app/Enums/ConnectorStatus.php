<?php

namespace App\Enums;

enum ConnectorStatus: string
{
    case AVAILABLE = 'available';
    case OCCUPIED = 'occupied';
    case RESERVED = 'reserved';
    case FAULTED = 'faulted';
    case UNAVAILABLE = 'unavailable';
    case OFFLINE = 'offline';
    case MAINTENANCE = 'maintenance';

    public function label(): string
    {
        return __('enums.status.'.strtolower($this->value));
    }
}
