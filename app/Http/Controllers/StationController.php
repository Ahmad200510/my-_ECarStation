<?php

namespace App\Http\Controllers;

use App\Enums\ChargingType;
use App\Enums\ConnectorType;
use App\Models\Charger;
use App\Models\Connector;
use App\Models\Reservation;
use App\Models\Station;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StationController extends Controller
{
    /**
     * عرض قائمة المحطات مع البحث والفلترة
     */
    public function index(Request $request)
    {
        $query = Station::with('manager')->withCount('chargers');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $stations = $query->latest()->paginate(10);

        return view('admin.stations.index', compact('stations'));
    }

    /**
     * صفحة إضافة محطة جديدة
     */
    public function create(Request $request)
    {
        $isSuperadmin = $this->isSuperadmin($request);
        $managers = $isSuperadmin ? $this->activeStationManagers() : collect();
        $chargerRows = old('chargers', []);

        return view('admin.stations.create', [
            'managers' => $managers,
            'isSuperadmin' => $isSuperadmin,
            'chargerRows' => $chargerRows,
            'chargerTemplates' => $this->chargerTemplates(),
            'connectorTypes' => ConnectorType::cases(),
        ]);
    }

    /**
     * حفظ المحطة الجديدة
     */
    public function store(Request $request)
    {
        $isSuperadmin = $this->isSuperadmin($request);
        $validated = $this->validateStation($request, $isSuperadmin);
        $this->ensureActiveStationManager($isSuperadmin ? ($validated['manager_id'] ?? null) : null);

        DB::transaction(function () use ($validated, $isSuperadmin) {
            $station = Station::create([
                'manager_id' => $isSuperadmin ? ($validated['manager_id'] ?? null) : null,
                'name' => $validated['name'],
                'code' => $this->generateStationCode(),
                'address' => $validated['address'],
                'city' => $validated['city'],
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'status' => $validated['status'],
                'contact_phone' => $validated['contact_phone'] ?? null,
                'operating_hours' => $validated['operating_hours'] ?? null,
            ]);

            $this->saveChargerConfiguration($station, $validated['chargers'] ?? []);
        });

        return redirect()->route('admin.stations.index')
            ->with('success', __('dashboard.station_created'));
    }

    /**
     * تفاصيل المحطة والشواحن التابعة لها
     */
    public function show(Station $station)
    {
        $station->load(['manager', 'chargers']);

        return view('admin.stations.show', compact('station'));
    }

    /**
     * صفحة تعديل المحطة
     */
    public function edit(Request $request, Station $station)
    {
        $isSuperadmin = $this->isSuperadmin($request);
        $managers = $isSuperadmin ? $this->activeStationManagers() : collect();
        $station->load('chargers.connectors');
        $chargerRows = old('chargers', $station->chargers->map(fn (Charger $charger) => [
            'id' => $charger->id,
            'charging_type' => $this->templateKey($charger),
            'charger_code' => $charger->charger_code,
            'connectors' => $charger->connectors->map(fn (Connector $connector) => [
                'id' => $connector->id,
                'type' => $connector->type?->value,
                'connector_number' => $connector->connector_number,
                'tariff_per_kwh' => $connector->tariff_per_kwh,
            ])->all(),
        ])->all());

        return view('admin.stations.edit', [
            'station' => $station,
            'managers' => $managers,
            'isSuperadmin' => $isSuperadmin,
            'chargerRows' => $chargerRows,
            'chargerTemplates' => $this->chargerTemplates(),
            'connectorTypes' => ConnectorType::cases(),
        ]);
    }

    /**
     * تحديث بيانات المحطة
     */
    public function update(Request $request, Station $station)
    {
        $isSuperadmin = $this->isSuperadmin($request);
        $validated = $this->validateStation($request, $isSuperadmin, true);
        $this->ensureActiveStationManager($isSuperadmin ? ($validated['manager_id'] ?? null) : null);

        DB::transaction(function () use ($station, $validated, $isSuperadmin, $request) {
            $station->update([
                'manager_id' => $isSuperadmin
                    ? ($validated['manager_id'] ?? null)
                    : $station->manager_id,
                'name' => $validated['name'],
                'address' => $validated['address'],
                'city' => $validated['city'],
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'status' => $validated['status'],
                'contact_phone' => $validated['contact_phone'] ?? null,
                'operating_hours' => $validated['operating_hours'] ?? null,
            ]);

            if ($request->boolean('chargers_present')) {
                $this->saveChargerConfiguration($station, $validated['chargers'] ?? []);
            }
        });

        return redirect()->route('admin.stations.index')
            ->with('success', __('dashboard.station_updated'));
    }

    /**
     * حذف المحطة
     */
    public function destroy(Station $station)
    {
        if ($station->chargers()->count() > 0) {
            return back()->with('error', 'Cannot delete station because of chargers .');
        }

        $station->delete();

        return redirect()->route('admin.stations.index')
            ->with('success', 'تم حذف المحطة بنجاح.');
    }

    public function editSupportStaff(Station $station)
    {
        $station->load('supportStaff:id,full_name,email');
        $supportStaff = User::role('support-staff', 'admin')
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'email']);

        return view('admin.stations.support-staff', compact('station', 'supportStaff'));
    }

    public function updateSupportStaff(Request $request, Station $station)
    {
        $validated = $request->validate([
            'support_staff_ids' => ['sometimes', 'array', 'max:100'],
            'support_staff_ids.*' => ['integer', 'distinct'],
        ]);

        $staffIds = $validated['support_staff_ids'] ?? [];

        DB::transaction(function () use ($station, $staffIds) {
            $lockedStaffIds = User::role('support-staff', 'admin')
                ->where('status', 'active')
                ->whereIn('id', $staffIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            if (count($lockedStaffIds) !== count($staffIds)) {
                throw ValidationException::withMessages([
                    'support_staff_ids' => 'Select only active users with the support-staff role.',
                ]);
            }

            DB::table('station_staff')
                ->whereIn('user_id', $lockedStaffIds)
                ->where('station_id', '!=', $station->id)
                ->delete();

            $station->supportStaff()->sync($staffIds);
        });

        return redirect()->route('admin.stations.support-staff.edit', $station)
            ->with('success', 'Station support staff assignments updated.');
    }

    private function ensureActiveStationManager(?int $managerId): void
    {
        if ($managerId !== null && ! User::role('station-manager', 'admin')
            ->where('status', 'active')
            ->whereKey($managerId)
            ->exists()) {
            throw ValidationException::withMessages([
                'manager_id' => __('dashboard.manager_must_be_active'),
            ]);
        }
    }

    private function isSuperadmin(Request $request): bool
    {
        return $request->user('admin')?->hasAnyRole(['superadmin', 'super-admin'], 'admin') ?? false;
    }

    private function activeStationManagers()
    {
        return User::role('station-manager', 'admin')
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get();
    }

    private function validateStation(Request $request, bool $isSuperadmin, bool $updating = false): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', 'in:active,inactive,maintenance'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'operating_hours' => ['nullable', 'string', 'max:100'],
            'chargers_present' => ['sometimes', 'boolean'],
            'chargers' => ['sometimes', 'array', 'max:50'],
            'chargers.*.id' => ['sometimes', 'integer', 'distinct'],
            'chargers.*.charging_type' => [
                'required',
                Rule::in(array_merge(
                    ['AC_7', 'AC_11'],
                    array_map(fn (ChargingType $type) => $type->value, ChargingType::cases())
                )),
            ],
            'chargers.*.charger_code' => ['nullable', 'string', 'max:100'],
            'chargers.*.connectors' => ['required', 'array', 'min:1', 'max:8'],
            'chargers.*.connectors.*.id' => ['sometimes', 'integer', 'distinct'],
            'chargers.*.connectors.*.type' => ['required', Rule::enum(ConnectorType::class)],
            'chargers.*.connectors.*.connector_number' => ['required', 'integer', 'between:1,32'],
            'chargers.*.connectors.*.tariff_per_kwh' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ];

        if ($isSuperadmin) {
            $rules['manager_id'] = ['nullable', 'integer', 'exists:users,id'];
        }

        $messages = [
            '*.required' => __('dashboard.validation_required'),
            '*.string' => __('dashboard.validation_string'),
            '*.max' => __('dashboard.validation_max'),
            '*.integer' => __('dashboard.validation_integer'),
            '*.numeric' => __('dashboard.validation_numeric'),
            '*.between' => __('dashboard.validation_between'),
            '*.in' => __('dashboard.validation_invalid'),
            '*.enum' => __('dashboard.validation_invalid'),
            '*.exists' => __('dashboard.validation_exists'),
            '*.array' => __('dashboard.validation_array'),
            '*.boolean' => __('dashboard.validation_invalid'),
            '*.distinct' => __('dashboard.validation_invalid'),
            '*.min' => __('dashboard.validation_min'),
            'chargers.*.connectors.min' => __('dashboard.validation_required'),
        ];

        $validated = $request->validate($rules, $messages);
        $templates = $this->chargerTemplates();

        foreach ($validated['chargers'] ?? [] as $chargerIndex => $chargerData) {
            $template = $templates[$chargerData['charging_type']];
            $chargerCode = trim($chargerData['charger_code'] ?? '');
            if ($chargerCode !== '') {
                $existingCode = Charger::where('charger_code', $chargerCode)
                    ->when(! empty($chargerData['id']), fn ($query) => $query->whereKeyNot($chargerData['id']))
                    ->exists();
                if ($existingCode || isset($chargerCodes[$chargerCode])) {
                    throw ValidationException::withMessages([
                        "chargers.{$chargerIndex}.charger_code" => __('dashboard.charger_code_taken'),
                    ]);
                }
                $chargerCodes[$chargerCode] = true;
            }
            $connectorNumbers = array_column($chargerData['connectors'], 'connector_number');
            if (count($connectorNumbers) !== count(array_unique($connectorNumbers))) {
                throw ValidationException::withMessages([
                    "chargers.{$chargerIndex}.connectors" => __('dashboard.connector_number_duplicate'),
                ]);
            }
            foreach ($chargerData['connectors'] as $connectorIndex => $connectorData) {
                if (! in_array($connectorData['type'], $template['connectors'], true)) {
                    throw ValidationException::withMessages([
                        "chargers.{$chargerIndex}.connectors.{$connectorIndex}.type" => __('api.connector_incompatible'),
                    ]);
                }
            }
        }

        if ($updating) {
            foreach ($validated['chargers'] ?? [] as $chargerIndex => $chargerData) {
                if (! empty($chargerData['id']) && ! $request->route('station')->chargers()->whereKey($chargerData['id'])->exists()) {
                    throw ValidationException::withMessages([
                        "chargers.{$chargerIndex}.id" => __('dashboard.validation_invalid'),
                    ]);
                }
            }
        }

        return $validated;
    }

    private function chargerTemplates(): array
    {
        $templates = [
            'AC_7' => [
                'label' => __('dashboard.ac_wallbox_7'),
                'model' => 'AC Wallbox',
                'power_type' => 'AC',
                'power_kw' => 7,
                'connectors' => [ConnectorType::TYPE_2->value],
            ],
            'AC_11' => [
                'label' => __('dashboard.ac_wallbox_11'),
                'model' => 'AC Wallbox',
                'power_type' => 'AC',
                'power_kw' => 11,
                'connectors' => [ConnectorType::TYPE_2->value],
            ],
        ];

        foreach (ChargingType::cases() as $type) {
            $templates[$type->value] = [
                'label' => $type->label(),
                'model' => $type->modelName(),
                'power_type' => $type->currentType()->value,
                'power_kw' => $type->powerKw(),
                'connectors' => array_map(
                    fn (ConnectorType $connectorType) => $connectorType->value,
                    $type->supportedConnectors()
                ),
            ];
        }

        return $templates;
    }

    private function templateKey(Charger $charger): string
    {
        if ($charger->power_type === 'AC' && in_array((float) $charger->max_power_kw, [7.0, 11.0], true)) {
            return 'AC_'.(int) $charger->max_power_kw;
        }

        foreach (ChargingType::cases() as $type) {
            if ($type->currentType()->value === $charger->power_type && $type->powerKw() === (int) $charger->max_power_kw) {
                return $type->value;
            }
        }

        return '';
    }

    private function saveChargerConfiguration(Station $station, array $chargerRows): void
    {
        $existingChargers = $station->chargers()->with('connectors')->get()->keyBy('id');
        $retainedChargerIds = [];

        foreach ($chargerRows as $chargerRow) {
            $template = $this->chargerTemplates()[$chargerRow['charging_type']];
            $charger = null;
            if (! empty($chargerRow['id'])) {
                $charger = $existingChargers->get($chargerRow['id']);
                if (! $charger) {
                    throw ValidationException::withMessages([
                        'chargers' => __('dashboard.validation_invalid'),
                    ]);
                }
                $retainedChargerIds[] = $charger->id;
            }

            $chargerData = [
                'manufacturer' => 'ABB',
                'charger_code' => ($chargerRow['charger_code'] ?? null) ?: ($charger?->charger_code ?? $this->generateChargerCode()),
                'model' => $template['model'],
                'firmware_version' => $template['power_type'] === 'AC' ? '1.0.0' : '2.0.0',
                'power_type' => $template['power_type'],
                'max_power_kw' => $template['power_kw'],
                'status' => $charger?->status ?? 'available',
            ];
            if ($charger) {
                $charger->update($chargerData);
            } else {
                $charger = $station->chargers()->create($chargerData);
            }

            $existingConnectors = $charger->connectors()->get()->keyBy('id');
            $retainedConnectorIds = [];
            foreach ($chargerRow['connectors'] as $connectorRow) {
                $connector = null;
                if (! empty($connectorRow['id'])) {
                    $connector = $existingConnectors->get($connectorRow['id']);
                    if (! $connector) {
                        throw ValidationException::withMessages([
                            'chargers' => __('dashboard.validation_invalid'),
                        ]);
                    }
                    $retainedConnectorIds[] = $connector->id;
                }

                $connectorData = [
                    'connector_number' => $connectorRow['connector_number'],
                    'type' => $connectorRow['type'],
                    'max_power_kw' => $template['power_kw'],
                    'tariff_per_kwh' => $connectorRow['tariff_per_kwh']
                        ?? ($template['power_type'] === 'AC' ? 0.25 : 0.40),
                    'status' => $connector?->status ?? 'available',
                ];
                if ($connector) {
                    $connector->update($connectorData);
                } else {
                    $charger->connectors()->create($connectorData);
                }
            }

            foreach ($existingConnectors->except($retainedConnectorIds) as $connector) {
                if (Reservation::where('connector_id', $connector->id)->exists()) {
                    throw ValidationException::withMessages([
                        'chargers' => __('dashboard.connector_in_use'),
                    ]);
                }
                $connector->delete();
            }
        }

        foreach ($existingChargers->except($retainedChargerIds) as $charger) {
            if (Reservation::where('charger_id', $charger->id)->exists()) {
                throw ValidationException::withMessages([
                    'chargers' => __('dashboard.charger_in_use'),
                ]);
            }
            $charger->delete();
        }
    }

    private function generateChargerCode(): string
    {
        do {
            $code = 'CHG-'.strtoupper(Str::random(10));
        } while (Charger::where('charger_code', $code)->exists());

        return $code;
    }

    private function generateStationCode(): string
    {
        do {
            $code = 'STN-'.strtoupper(Str::random(8));
        } while (Station::where('code', $code)->exists());

        return $code;
    }
}
