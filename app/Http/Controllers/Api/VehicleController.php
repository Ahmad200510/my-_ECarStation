<?php

namespace App\Http\Controllers\Api;

use App\Enums\ConnectorType;
use App\Enums\PowerType;
use App\Enums\VehicleType;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    public function types()
    {
        return $this->success([
            'vehicle_types' => array_map(
                fn (VehicleType $type) => ['value' => $type->value, 'label' => $type->label()],
                VehicleType::cases()
            ),
            'connector_types' => array_map(
                fn (ConnectorType $type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'power_type' => $type->powerType()->value,
                ],
                ConnectorType::cases()
            ),
            'power_types' => array_map(
                fn (PowerType $type) => ['value' => $type->value, 'label' => $type->label()],
                PowerType::cases()
            ),
        ]);
    }

    public function index(Request $request)
    {
        return $this->success(
            $request->user()->vehicles()->latest()->paginate(20)
        );
    }

    public function store(Request $request)
    {
        $vehicle = $request->user()->vehicles()->create($this->validateVehicle($request));

        return $this->success($vehicle, 201);
    }

    public function show(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($request, $vehicle);

        return $this->success($vehicle);
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($request, $vehicle);
        $vehicle->update($this->validateVehicle($request, true, $vehicle));

        return $this->success($vehicle->refresh());
    }

    public function destroy(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($request, $vehicle);
        abort_if($vehicle->reservations()->exists(), 409, 'Vehicles with reservations cannot be deleted.');
        $vehicle->delete();

        return response()->json([
            'success' => true,
            'message' => 'Vehicle deleted.',
            'data' => null,
        ]);
    }

    private function validateVehicle(Request $request, bool $partial = false, ?Vehicle $vehicle = null): array
    {
        $required = $partial ? 'sometimes|required' : 'required';
        $validated = $request->validate([
            'vehicle_type' => [$required, Rule::enum(VehicleType::class)],
            'make' => [$required, 'string', 'max:100'],
            'model' => [$required, 'string', 'max:100'],
            'year' => [$required, 'integer', 'between:1990,'.(now()->year + 1)],
            'battery_capacity_kwh' => [$required, 'numeric', 'gt:0', 'max:1000'],
            'max_ac_power_kw' => [$required, 'numeric', 'gt:0', 'max:1000'],
            'max_dc_power_kw' => [$required, 'numeric', 'gt:0', 'max:1000'],
            'connector_type' => [$required, Rule::enum(ConnectorType::class)],
            'power_type' => [$required, Rule::enum(PowerType::class)],
        ], [
            '*.required' => __('api.validation_required'),
            '*.string' => __('api.validation_string'),
            '*.max' => __('api.validation_max'),
            '*.integer' => __('api.validation_integer'),
            '*.between' => __('api.validation_between'),
            '*.numeric' => __('api.validation_numeric'),
            '*.gt' => __('api.validation_gt'),
            'vehicle_type.enum' => __('api.invalid_vehicle_type'),
            'connector_type.enum' => __('api.invalid_connector_type'),
            'power_type.enum' => __('api.invalid_power_type'),
        ]);

        $connectorValue = $validated['connector_type'] ?? $vehicle?->connector_type?->value;
        $powerValue = $validated['power_type'] ?? $vehicle?->power_type?->value;
        $vehicleTypeValue = $validated['vehicle_type'] ?? $vehicle?->vehicle_type?->value;

        if ($connectorValue !== null && $powerValue !== null) {
            $connectorType = ConnectorType::from($connectorValue);
            if ($connectorType->powerType()->value !== $powerValue) {
                throw ValidationException::withMessages([
                    'power_type' => __('api.vehicle_connector_power_mismatch'),
                ]);
            }
        }

        if ($vehicleTypeValue !== null && $connectorValue !== null) {
            $vehicleType = VehicleType::from($vehicleTypeValue);
            if (! in_array(ConnectorType::from($connectorValue), $vehicleType->supportedConnectors(), true)) {
                throw ValidationException::withMessages([
                    'connector_type' => __('api.vehicle_type_connector_mismatch'),
                ]);
            }
        }

        return $validated;
    }

    private function authorizeOwner(Request $request, Vehicle $vehicle): void
    {
        abort_unless($vehicle->user_id === $request->user()->id, 404);
    }

    private function success(mixed $data, int $status = 200)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $data,
        ], $status);
    }
}
