<?php

namespace App\Enums;

enum PowerType: string
{
    case AC = 'AC';
    case DC = 'DC';

    public function label(): string
    {
        return __('enums.power_type.'.strtolower($this->value));
    }
}
