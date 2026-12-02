@props(['stations' => collect()])

<form class="card p-4 js-support-ticket-form">
    <h5>Contact support</h5>
    @if($stations->isNotEmpty())
        <label for="support-station" class="form-label">Station</label>
        <select id="support-station" name="station_id" class="form-select mb-3">
            <option value="">General request</option>
            @foreach($stations as $station)
                <option value="{{ $station->id }}">{{ $station->name }}</option>
            @endforeach
        </select>
    @endif
    <label for="support-subject" class="form-label">Subject</label>
    <input id="support-subject" name="subject" class="form-control mb-3" maxlength="150" required>
    <label for="support-priority" class="form-label">Priority</label>
    <select id="support-priority" name="priority" class="form-select mb-3">
        @foreach(['Low', 'Normal', 'High', 'Urgent'] as $priority)
            <option value="{{ $priority }}" @selected($priority === 'Normal')>{{ $priority }}</option>
        @endforeach
    </select>
    <label for="support-message" class="form-label">Message</label>
    <textarea id="support-message" name="message" rows="5" maxlength="10000" class="form-control mb-3" required></textarea>
    <button type="submit" class="btn btn-primary align-self-start">Submit ticket</button>
    <p class="js-support-ticket-message mt-3 mb-0" role="status"></p>
</form>

@once
    <script>
        (() => {
            const initializeTicketForms = () => {
                document.querySelectorAll('.js-support-ticket-form:not([data-ready])').forEach((form) => {
                    form.dataset.ready = 'true';
                    form.addEventListener('submit', async (event) => {
                        event.preventDefault();
                        const status = form.querySelector('.js-support-ticket-message');
                        const token = window.ecarApiToken;
                        if (!token) {
                            status.textContent = 'Sign in to submit a support ticket.';
                            return;
                        }

                        const values = new FormData(form);
                        const payload = {
                            subject: values.get('subject'),
                            message: values.get('message'),
                            priority: values.get('priority'),
                        };
                        if (values.get('station_id')) payload.station_id = Number(values.get('station_id'));

                        const submit = form.querySelector('button[type="submit"]');
                        submit.disabled = true;
                        status.textContent = '';
                        try {
                            const response = await fetch('/api/v1/support-tickets', {
                                method: 'POST',
                                headers: {
                                    Accept: 'application/json',
                                    Authorization: `Bearer ${token}`,
                                    'Content-Type': 'application/json',
                                },
                                body: JSON.stringify(payload),
                            });
                            const result = await response.json();
                            if (!response.ok || !result.success) {
                                throw new Error(result.message || Object.values(result.errors || {}).flat().join(' ') || 'Unable to submit ticket.');
                            }

                            form.reset();
                            status.textContent = `Ticket #${result.data.id} was submitted.`;
                        } catch (error) {
                            status.textContent = error.message;
                        } finally {
                            submit.disabled = false;
                        }
                    });
                });
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initializeTicketForms, { once: true });
            } else {
                initializeTicketForms();
            }
        })();
    </script>
@endonce
