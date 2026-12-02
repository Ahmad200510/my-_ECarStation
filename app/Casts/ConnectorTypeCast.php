<?php

namespace App\Casts;

use App\Enums\ConnectorType;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class ConnectorTypeCast implements CastsAttributes, SerializesCastableAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?ConnectorType
    {
        if ($value === 'Type 2') {
            $value = ConnectorType::TYPE_2->value;
        }

        return ConnectorType::tryFrom((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value instanceof ConnectorType) {
            return $value->value;
        }

        if ($value === null) {
            return null;
        }

        if ($value === 'Type 2') {
            return ConnectorType::TYPE_2->value;
        }

        return ConnectorType::tryFrom((string) $value)?->value
            ?? throw new InvalidArgumentException("Unsupported connector type [{$value}].");
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof ConnectorType ? $value->value : null;
    }
}
