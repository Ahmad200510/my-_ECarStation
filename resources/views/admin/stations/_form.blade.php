<form action="{{ $action }}" method="POST">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    <input type="hidden" name="chargers_present" value="1">

    <div class="row">
        <div class="col-md-6 mb-3">
            <label for="name" class="form-label">{{ __('dashboard.station_name') }}</label>
            <input id="name" name="name" value="{{ old('name', $station->name ?? '') }}" class="form-control" required maxlength="255">
        </div>
        @if ($isSuperadmin)
            <div class="col-md-6 mb-3">
                <label for="manager_id" class="form-label">{{ __('dashboard.manager_assignment') }}</label>
                <select id="manager_id" name="manager_id" class="form-select">
                    <option value="">{{ __('dashboard.unassigned') }}</option>
                    @foreach ($managers as $manager)
                        <option value="{{ $manager->id }}" @selected((string) old('manager_id', $station->manager_id ?? '') === (string) $manager->id)>
                            {{ $manager->full_name }} — {{ $manager->email }}
                        </option>
                    @endforeach
                </select>
                @error('manager_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                @if ($managers->isEmpty())<div class="form-text">{{ __('dashboard.no_managers') }}</div>@endif
            </div>
        @endif
        <div class="col-md-6 mb-3">
            <label for="address" class="form-label">{{ __('dashboard.address') }}</label>
            <input id="address" name="address" value="{{ old('address', $station->address ?? '') }}" class="form-control" required maxlength="500">
        </div>
        <div class="col-md-6 mb-3">
            <label for="city" class="form-label">{{ __('dashboard.city') }}</label>
            <input id="city" name="city" value="{{ old('city', $station->city ?? '') }}" class="form-control" required maxlength="100">
        </div>
        <div class="col-md-4 mb-3">
            <label for="latitude" class="form-label">{{ __('dashboard.latitude') }}</label>
            <input id="latitude" type="number" step="any" min="-90" max="90" name="latitude" value="{{ old('latitude', $station->latitude ?? '') }}" class="form-control" required>
        </div>
        <div class="col-md-4 mb-3">
            <label for="longitude" class="form-label">{{ __('dashboard.longitude') }}</label>
            <input id="longitude" type="number" step="any" min="-180" max="180" name="longitude" value="{{ old('longitude', $station->longitude ?? '') }}" class="form-control" required>
        </div>
        <div class="col-md-4 mb-3">
            <label for="status" class="form-label">{{ __('dashboard.status') }}</label>
            <select id="status" name="status" class="form-select" required>
                @foreach (['active', 'inactive', 'maintenance'] as $status)
                    <option value="{{ $status }}" @selected(old('status', $station->status ?? 'active') === $status)>{{ __('dashboard.'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-6 mb-3">
            <label for="contact_phone" class="form-label">{{ __('dashboard.contact_phone') }}</label>
            <input id="contact_phone" name="contact_phone" value="{{ old('contact_phone', $station->contact_phone ?? '') }}" class="form-control" maxlength="20">
        </div>
        <div class="col-md-6 mb-3">
            <label for="operating_hours" class="form-label">{{ __('dashboard.operating_hours') }}</label>
            <input id="operating_hours" name="operating_hours" value="{{ old('operating_hours', $station->operating_hours ?? '') }}" class="form-control" maxlength="100">
        </div>
    </div>

    <p class="text-body-secondary">{{ __('dashboard.select_map_location') }}</p>
    <div id="stationLocationPicker" class="rounded mb-4" style="height: 380px" aria-label="{{ __('dashboard.select_map_location') }}"></div>

    <div class="d-flex align-items-center justify-content-between mb-3">
        <h5 class="mb-0">{{ __('dashboard.charger_configuration') }}</h5>
        <button type="button" class="btn btn-outline-primary btn-sm" id="addCharger">{{ __('dashboard.add_charger') }}</button>
    </div>
    <div id="chargerRows">
        @foreach ($chargerRows as $chargerIndex => $chargerRow)
            <div class="card border mb-3 charger-row">
                <div class="card-body">
                    @if (!empty($chargerRow['id']))
                        <input type="hidden" data-field="id" value="{{ $chargerRow['id'] }}">
                    @endif
                    <div class="row align-items-end">
                        <div class="col-lg-6 mb-3">
                            <label class="form-label">{{ __('dashboard.charger_template') }}</label>
                            <select class="form-select" data-field="charging_type" required>
                                <option value="">{{ __('dashboard.select_charger_type') }}</option>
                                @foreach ($chargerTemplates as $templateKey => $template)
                                    <option value="{{ $templateKey }}" @selected(($chargerRow['charging_type'] ?? '') === $templateKey)>{{ $template['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-4 mb-3">
                            <label class="form-label">{{ __('dashboard.charger_code') }}</label>
                            <input class="form-control" data-field="charger_code" value="{{ $chargerRow['charger_code'] ?? '' }}" maxlength="100">
                        </div>
                        <div class="col-lg-2 mb-3">
                            <button type="button" class="btn btn-outline-danger w-100 remove-charger">{{ __('dashboard.remove_charger') }}</button>
                        </div>
                    </div>
                    <div class="connector-rows">
                        @foreach (($chargerRow['connectors'] ?? []) as $connectorIndex => $connectorRow)
                            <div class="row align-items-end connector-row mb-2">
                                @if (!empty($connectorRow['id']))
                                    <input type="hidden" data-field="id" value="{{ $connectorRow['id'] }}">
                                @endif
                                <div class="col-md-4 mb-2">
                                    <label class="form-label">{{ __('dashboard.connector_type') }}</label>
                                    <select class="form-select" data-field="type" required>
                                        <option value="">{{ __('dashboard.select_connector_type') }}</option>
                                        @foreach ($connectorTypes as $connectorType)
                                            <option value="{{ $connectorType->value }}" @selected(($connectorRow['type'] ?? '') === $connectorType->value)>{{ $connectorType->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="form-label">{{ __('dashboard.connector_number') }}</label>
                                    <input type="number" min="1" max="32" class="form-control" data-field="connector_number" value="{{ $connectorRow['connector_number'] ?? ($connectorIndex + 1) }}" required>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="form-label">{{ __('dashboard.tariff_per_kwh') }}</label>
                                    <input type="number" min="0" step="0.01" class="form-control" data-field="tariff_per_kwh" value="{{ $connectorRow['tariff_per_kwh'] ?? '' }}">
                                </div>
                                <div class="col-md-2 mb-2">
                                    <button type="button" class="btn btn-outline-danger w-100 remove-connector">{{ __('dashboard.remove_connector') }}</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm add-connector">{{ __('dashboard.add_connector') }}</button>
                </div>
            </div>
        @endforeach
    </div>

    <template id="chargerTemplate">
        <div class="card border mb-3 charger-row">
            <div class="card-body">
                <div class="row align-items-end">
                    <div class="col-lg-6 mb-3">
                        <label class="form-label">{{ __('dashboard.charger_template') }}</label>
                        <select class="form-select" data-field="charging_type" required>
                            <option value="">{{ __('dashboard.select_charger_type') }}</option>
                            @foreach ($chargerTemplates as $templateKey => $template)
                                <option value="{{ $templateKey }}">{{ $template['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-4 mb-3">
                        <label class="form-label">{{ __('dashboard.charger_code') }}</label>
                        <input class="form-control" data-field="charger_code" maxlength="100">
                    </div>
                    <div class="col-lg-2 mb-3">
                        <button type="button" class="btn btn-outline-danger w-100 remove-charger">{{ __('dashboard.remove_charger') }}</button>
                    </div>
                </div>
                <div class="connector-rows"></div>
                <button type="button" class="btn btn-outline-secondary btn-sm add-connector">{{ __('dashboard.add_connector') }}</button>
            </div>
        </div>
    </template>
    <template id="connectorTemplate">
        <div class="row align-items-end connector-row mb-2">
            <div class="col-md-4 mb-2">
                <label class="form-label">{{ __('dashboard.connector_type') }}</label>
                <select class="form-select" data-field="type" required>
                    <option value="">{{ __('dashboard.select_connector_type') }}</option>
                    @foreach ($connectorTypes as $connectorType)
                        <option value="{{ $connectorType->value }}">{{ $connectorType->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-2">
                <label class="form-label">{{ __('dashboard.connector_number') }}</label>
                <input type="number" min="1" max="32" class="form-control" data-field="connector_number" required>
            </div>
            <div class="col-md-3 mb-2">
                <label class="form-label">{{ __('dashboard.tariff_per_kwh') }}</label>
                <input type="number" min="0" step="0.01" class="form-control" data-field="tariff_per_kwh">
            </div>
            <div class="col-md-2 mb-2">
                <button type="button" class="btn btn-outline-danger w-100 remove-connector">{{ __('dashboard.remove_connector') }}</button>
            </div>
        </div>
    </template>

    <button type="submit" class="btn btn-primary mt-4">{{ $submitLabel }}</button>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const chargerRows = document.getElementById('chargerRows');
    const templates = @js($chargerTemplates);
    const chargerTemplate = document.getElementById('chargerTemplate');
    const connectorTemplate = document.getElementById('connectorTemplate');

    const reindex = () => {
        chargerRows.querySelectorAll('.charger-row').forEach((charger, chargerIndex) => {
            charger.querySelectorAll('[data-field]').forEach(field => {
                if (field.closest('.connector-row')) return;
                field.name = `chargers[${chargerIndex}][${field.dataset.field}]`;
            });
            charger.querySelectorAll('.connector-row').forEach((connector, connectorIndex) => {
                connector.querySelectorAll('[data-field]').forEach(field => {
                    field.name = `chargers[${chargerIndex}][connectors][${connectorIndex}][${field.dataset.field}]`;
                });
            });
        });
    };

    const filterConnectors = charger => {
        const selectedTemplate = charger.querySelector('[data-field="charging_type"]').value;
        const allowed = templates[selectedTemplate]?.connectors || [];
        charger.querySelectorAll('.connector-row [data-field="type"]').forEach(select => {
            const previousValue = select.value;
            Array.from(select.options).forEach(option => {
                if (!option.value) return;
                option.hidden = !allowed.includes(option.value);
                option.disabled = !allowed.includes(option.value);
            });
            if (!allowed.includes(previousValue)) select.value = allowed[0] || '';
        });
    };

    const addConnector = (charger, number) => {
        const fragment = connectorTemplate.content.cloneNode(true);
        const row = fragment.querySelector('.connector-row');
        row.querySelector('[data-field="connector_number"]').value = number;
        charger.querySelector('.connector-rows').append(row);
        filterConnectors(charger);
        reindex();
    };

    document.getElementById('addCharger').addEventListener('click', () => {
        chargerRows.append(chargerTemplate.content.cloneNode(true));
        const charger = chargerRows.lastElementChild;
        addConnector(charger, 1);
        reindex();
    });

    chargerRows.addEventListener('click', event => {
        const charger = event.target.closest('.charger-row');
        if (event.target.closest('.remove-charger')) {
            charger.remove();
            reindex();
        } else if (event.target.closest('.add-connector')) {
            addConnector(charger, charger.querySelectorAll('.connector-row').length + 1);
        } else if (event.target.closest('.remove-connector')) {
            event.target.closest('.connector-row').remove();
            reindex();
        }
    });

    chargerRows.addEventListener('change', event => {
        if (event.target.matches('[data-field="charging_type"]')) {
            filterConnectors(event.target.closest('.charger-row'));
        }
    });

    chargerRows.querySelectorAll('.charger-row').forEach(charger => filterConnectors(charger));
    if (!chargerRows.querySelector('.charger-row')) {
        document.getElementById('addCharger').click();
    }
    reindex();
});
</script>
