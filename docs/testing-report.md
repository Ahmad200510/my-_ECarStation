# ECar Stations Testing Report

## Execution summary

| Check | Result |
| --- | --- |
| `php artisan test` | Passed — 49 tests, 377 assertions |
| Laravel Pint (`--test`) on the new FCM implementation files | Passed |
| `php artisan route:list --path=fcm` | Passed — authenticated web and API registration/removal routes listed |
| `php artisan route:list --path=webhooks/stripe` | Passed — Stripe webhook route remains registered |
| `php artisan migrate:status` | Read-only check; the new device-token migration and one earlier station-staff migration are pending locally |
| Postman collection JSON parse | Passed |
| Postman route coverage comparison | Passed — no registered API method/route was uncovered (95 requests in the collection) |
| `php artisan schedule:list` | Passed — reservation reminders scheduled every minute |

## Covered scenarios

| Area | Scenarios and result |
| --- | --- |
| EV user authentication | Registration sends an OTP through the WhatsApp service; OTP verification enables phone/password login; unverified login returns verification-required without a token; logout revokes the bearer token. Passed. |
| EV password reset | WhatsApp OTP reset updates the password and revokes existing tokens. Passed. |
| Administrator authentication | Email reset notification delivery, valid reset token, and invalid reset token behavior. Passed. |
| Admin RBAC | `super-admin`, `station-manager`, `support-staff`, and their title-case role aliases can authenticate and access permitted admin API resources; EV users receive 403 on admin resources. Passed. |
| Notifications | Database notification listing, marking a notification as read, preventing access to another user's notification, and queueing platform-event pushes for EV users and Super Admins with registered devices. Passed. |
| FCM devices | Multiple devices per user, duplicate registration, ownership transfer for globally duplicated tokens, unregistering, and removal of unknown Firebase tokens. Passed with mocked Firebase messaging; no live Firebase request was made by the test suite. |
| Support-ticket notifications | Ticket replies generate a `TicketUpdated` notification. Passed. |
| UltraMsg | HTTP-faked provider response, credential forwarding, international phone formatting, and OTP message payload. Passed; no live provider call was made. |
| Existing dashboard/community tests | Dashboard locale/translations, session handling, station operations, ticket visibility, favorites, reviews, and user isolation. Passed. |

## External service validation

UltraMsg delivery was verified with Laravel's HTTP fake; live delivery requires valid `ULTRAMSG_*` credentials. A live FCM foreground test was accepted by Firebase and displayed in the active dashboard browser. Platform-event routing to registered Super Admin devices is covered by a feature test; actual delivery still requires each recipient to register a token, and browser/OS settings can suppress visible notifications.
