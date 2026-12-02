<?php

namespace App\Http\Controllers\Api;

use App\Enums\ConnectorStatus;
use App\Enums\ConnectorType;
use App\Http\Controllers\Controller;
use App\Models\Charger;
use App\Models\Connector;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConnectorController extends Controller
{
    public function index(Request $request, Charger $charger)
    {
        if ($request->user()?->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            $this->authorizeCharger($request, $charger);
        }

        return $this->success(
            $charger->connectors()->where('status', '!=', 'offline')->get()
        );
    }

    public function store(Request $request, Charger $charger)
    {
        $this->authorizeCharger($request, $charger);
        $connector = $charger->connectors()->create($this->validateConnector($request, $charger));

        return $this->success($connector, 201);
    }

    public function update(Request $request, Charger $charger, Connector $connector)
    {
        $this->authorizeConnector($request, $charger, $connector);
        $connector->update($this->validateConnector($request, $charger, true, $connector));

        return $this->success($connector->refresh());
    }

    public function destroy(Request $request, Charger $charger, Connector $connector)
    {
        $this->authorizeConnector($request, $charger, $connector);
        $connector->delete();

        return response()->json([
            'success' => true,
            'message' => 'Connector deleted.',
            'data' => null,
        ]);
    }

    private function validateConnector(
        Request $request,
        Charger $charger,
        bool $partial = false,
        ?Connector $connector = null
    ): array {
        $required = $partial ? 'sometimes|required' : 'required';
        $connectorNumberRule = Rule::unique('connectors', 'connector_number')
            ->where(fn ($query) => $query->where('charger_id', $charger->id));
        if ($connector) {
            $connectorNumberRule->ignore($connector->id);
        }

        $validated = $request->validate([
            'connector_number' => [$required, 'integer', 'min:1', $connectorNumberRule],
            'type' => [$required, Rule::enum(ConnectorType::class)],
            'max_power_kw' => [$required, 'numeric', 'gt:0', 'max:1000'],
            'tariff_per_kwh' => [$required, 'numeric', 'min:0', 'max:100000'],
            'status' => [$required, Rule::in(array_map(
                fn (ConnectorStatus $status) => $status->value,
                ConnectorStatus::cases()
            ))],
        ], [
            'connector_number.unique' => __('api.validation_invalid'),
            'type.enum' => __('api.invalid_connector_type'),
        ]);

        $type = $validated['type'] ?? $connector?->type?->value;
        $power = (float) ($validated['max_power_kw'] ?? $connector?->max_power_kw ?? 0);
        $connectorType = $type !== null ? ConnectorType::tryFrom($type) : null;
        if ($type !== null && (
            ! $connectorType ||
            $connectorType->powerType()->value !== $charger->power_type ||
            $power > (float) $charger->max_power_kw
        )) {
            throw ValidationException::withMessages([
                'type' => __('api.connector_charger_power_mismatch'),
            ]);
        }

        return $validated;
    }

    private function authorizeConnector(Request $request, Charger $charger, Connector $connector): void
    {
        abort_unless($connector->charger_id === $charger->id, 404);
        $this->authorizeCharger($request, $charger);
    }

    private function authorizeCharger(Request $request, Charger $charger): void
    {
        if ($request->user()->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            abort_unless($charger->station?->manager_id === $request->user()->id, 404);
        }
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
