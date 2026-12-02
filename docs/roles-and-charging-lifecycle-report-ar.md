# تقرير الأدوار ودورة الحجز والشحن والدفع

## 1. ملخص النظام

يستخدم المشروع نموذج `User` واحداً لحسابات لوحة الإدارة والمستخدمين، وتُميّز الصلاحيات بواسطة أدوار Spatie. تستخدم واجهة الإدارة حارس `admin`، بينما تستخدم واجهة التطبيق API tokens من Sanctum؛ ودور `ev-user` هو الدور الذي يفتح وظائف التطبيق.

العلاقة الأساسية للعملية:

```text
User → Reservation → ChargingSession → Payment
                 ├── Station
                 ├── Charger
                 └── Connector
```

الحجز يحدد المستخدم والمركبة والمحطة والشاحن والموصل. كل حجز له جلسة شحن واحدة كحد أقصى، وكل جلسة لها سجل دفع واحد كحد أقصى (`payments.session_id` فريد).

## 2. الأدوار ووظيفة كل دور

| الدور | الوظيفة والصلاحيات |
| --- | --- |
| `super-admin` / `superadmin` | إدارة النظام بالكامل. يملك الأذونات التي ينشئها `RolesAndPermissionsSeeder` لكل الموارد، ومنها المستخدمون والمحطات والشواحن والحجوزات والجلسات والمدفوعات والأدوار. يمكنه إدارة موظفي المحطات وتعيين موظفي الدعم للمحطات. |
| `station-manager` | إدارة ومتابعة المحطات المسندة إليه. يحدد `StationAccessService` نطاقه باستخدام `stations.manager_id = user.id`. يمكنه، بحسب الأذونات المسندة، متابعة الشواحن والحجوزات والجلسات والتذاكر والأسعار والتقارير. |
| `support-staff` | تشغيل أعمال الدعم والعمليات في المحطة المسندة إليه: متابعة الحجوزات والجلسات، بدء الشحن وإيقافه وتأكيد المغادرة، ومتابعة تذاكر الدعم. يجب أن يكون الموظف مرتبطاً بمحطة واحدة فقط؛ يمكن للمحطة نفسها أن تضم عدة موظفين. إسناده لمحطة أخرى ينقله من إسناده السابق. |
| `ev-user` | مستخدم تطبيق المركبات الكهربائية. يدير مركباته، ويستعرض المحطات، وينشئ ويلغي حجوزاته المسموح بها، ويتابع جلساته ومدفوعاته وتذاكره. تتحقق المتحكمات من ملكيته للمركبة أو الحجز أو الجلسة أو الدفع قبل إرجاع بياناتها أو تعديلها. |

تُعرّف الأدوار والأذونات الافتراضية في [RolesAndPermissionsSeeder.php](../database/seeders/RolesAndPermissionsSeeder.php). ويُحدد نطاق الوصول إلى المحطات في [StationAccessService.php](../app/Services/StationAccessService.php). قيد المحطة الواحدة لموظف الدعم مطبق في قاعدة البيانات بواسطة [2026_12_02_000001_enforce_single_station_per_support_staff.php](../database/migrations/2026_12_02_000001_enforce_single_station_per_support_staff.php).

### التحقق من حسابات الإدارة

تتحقق طبقة الإدارة من وجود المستخدم، وأن حالته `active`، وأن بريده موثّق، وأن لديه دور إدارة مسموحاً. في API الإدارة، يتحقق middleware أيضاً من رمز الإدارة المخصص. بعد ذلك تطبق المسارات أذونات مثل `sessions.update` و`reservations.update`؛ لذلك وجود الدور وحده لا يتجاوز فحوصات الصلاحية ونطاق المحطة.

## 3. دورة الحجز والشحن

### أ. حساب الحجز وإنشاؤه

1. يرسل مستخدم `ev-user` المركبة والمحطة، ويمكنه تحديد الشاحن، مع نسبة الشحن الحالية والمستهدفة.
2. `ReservationController::calculate` يتحقق من ملكية المركبة، نشاط المحطة، توافق نوع الطاقة والموصل، وتوفر الشاحن والموصل، ثم يعرض الطاقة والمدة والتكلفة التقديرية.
3. `ReservationController::store` يعيد التحقق قبل الحفظ. يجب أن يكون الشاحن والموصل متاحين.
4. داخل معاملة قاعدة بيانات، يحجز النظام الشاحن ويشغل حالة الموصل، ثم ينشئ Reservation بحالة `Confirmed`.
5. يرسل النظام إشعار تأكيد الحجز.

المسارات:

- `POST /api/v1/reservations/calculate` — حساب تقديري.
- `POST /api/v1/reservations` — إنشاء الحجز.
- `PATCH /api/v1/reservations/{reservation}/cancel` — إلغاء الحجز المملوك للمستخدم، إذا كان لا يزال `Confirmed`. يؤدي الإلغاء إلى تحرير الشاحن والموصل.

### ب. بدء جلسة الشحن

يبدأ موظف المحطة العملية عبر مسار الإدارة `POST /api/v1/admin/reservations/{reservation}/start` أو مسار لوحة الإدارة `POST /admin/staff/reservations/{reservation}/start`.

في `StationStaffController::startSession`:

1. يتحقق النظام من أن الموظف يستطيع الوصول إلى محطة الحجز.
2. يقفل سجل الحجز والشاحن والموصل أثناء المعاملة.
3. لا يبدأ إلا حجزاً بحالة `Confirmed` وشاحناً `reserved` وموصلاً `occupied`.
4. يحول الحجز إلى `Charging` والشاحن إلى `charging`.
5. ينشئ `ChargingSession` بحالة `InProgress` ويرسل إشعار بدء الشحن.

### ج. إيقاف الشحن ومغادرة المركبة

إيقاف الشحن ومغادرة المركبة خطوتان منفصلتان عمداً:

1. `POST /api/v1/admin/sessions/{session}/stop` أو `POST /admin/staff/sessions/{session}/stop` ينفذ `stopCharging`.
2. تنتهي الطاقة المسلّمة، وتسجل الجلسة `actual_end_time` وتصبح `Completed`. يبدأ بعدها وقت سماح للمغادرة مدته عشر دقائق.
3. خلال فترة السماح، يبقى الشاحن `reserved` والموصل `occupied` حتى لا يُعاد تخصيص موصل قد تكون المركبة ما زالت متصلة به.
4. عند تأكيد مغادرة المركبة، يستدعي النظام `confirmDeparture` عبر `POST /api/v1/admin/sessions/{session}/departure` أو `POST /admin/staff/sessions/{session}/depart`.
5. بعد تسجيل `vacated_at`، يحسب النظام رسوم التأخير والتكلفة النهائية، ويحرر الشاحن والموصل إلى `available`، وينشئ دفعة بحالة `Pending`، ويغير الحجز إلى `WaitingPayment`.
6. بعد تحرير الموصل يمكن استخدامه في حجز جديد. يغطي اختبار دورة المحطة هذه الحالة في [StationCommunityFeaturesTest.php](../tests/Feature/StationCommunityFeaturesTest.php).

## 4. دورة الدفع

### حساب المبلغ

منطق حساب الدفع المشترك في `ChargingCalculationService::calculatePaymentAmounts`:

```text
تكلفة الطاقة = الطاقة المسلّمة × تعرفة الموصل المرتبط بالحجز
المبلغ الكلي = تكلفة الطاقة + رسوم التأخير
```

تُحفظ المبالغ بدقة منزلتين عشريتين. رسوم التأخير مأخوذة من `overstay_fee_accrued` المسجلة عند تأكيد المغادرة.

### Stripe

1. يبدأ المستخدم الدفع بعد المغادرة عبر `POST /api/v1/sessions/{session}/payment-intent`.
2. `PaymentController::processPayment` يتحقق من ملكية المستخدم للجلسة ومن وجود `vacated_at`.
3. `PaymentService::createPaymentIntent` ينشئ PaymentIntent بالدولار الأمريكي، ويحافظ على سجل الدفع الموجود للجلسة، ويرفض تبديل وسيلة الدفع أو استبدال دفعة نهائية.
4. يتلقى webhook على `POST /api/webhooks/stripe`. يتحقق `PaymentController::stripeWebhook` من توقيع Stripe، ومعرّف PaymentIntent وطريقة الدفع والمبلغ والعملة قبل قبول الحدث.
5. الانتقالات المسموحة هي `Pending → Paid` أو `Pending → Failed`. تقفل الخدمة سجل الدفع أثناء الانتقال لتفادي معالجة متزامنة أو مكررة.
6. عند `Paid` تصبح حالة الحجز `Completed`، ويحرر النظام الشاحن والموصل ويعيد `no_show_count` إلى صفر. إشعار النتيجة يُرسل بعد اعتماد تغيير الحالة.

### الدفع التجريبي Mock

مسارات Mock:

- `POST /api/mock/sessions/{session}/payment`
- `POST /api/mock/payments/{payment}/success`
- `POST /api/mock/payments/{payment}/fail`

تعمل هذه المسارات فقط في بيئتي `local` و`testing` وعند تفعيل `services.mock_payments.enabled`. ينشئ `MockPaymentService` مرجعاً تجريبياً ولا يستخدم Stripe SDK ولا يرسل طلبات إلى Stripe. تأكيد النجاح يكمل الحجز ويصدر إشعاراً؛ والفشل يحول حالة الدفع من `Pending` إلى `Failed` دون إكمال الحجز. لا يمكن للمستخدم معالجة جلسة أو دفعة تخص مستخدماً آخر.

## 5. شرح أهم ملفات الكود

| الملف | مسؤوليته |
| --- | --- |
| [routes/api.php](../routes/api.php) | تعريف مسارات API للمستخدمين والإدارة والحجوزات والجلسات والمدفوعات وStripe وMock، وربط مجموعات المسارات بالمصادقة والأدوار. |
| [routes/web.php](../routes/web.php) | مسارات لوحة الإدارة، عمليات موظفي المحطة، إدارة الموظفين وتعيينهم للمحطات. |
| [ReservationController.php](../app/Http/Controllers/ReservationController.php) | حساب الحجز، التحقق من ملكية المركبة وتوفر الموارد، إنشاء الحجز وإلغاؤه. |
| [StationStaffController.php](../app/Http/Controllers/StationStaffController.php) | بدء جلسة الشحن، إيقافها، تسجيل مغادرة المركبة، وإدارة بيانات التشغيل المرتبطة. |
| [ChargingSessionController.php](../app/Http/Controllers/Api/ChargingSessionController.php) | عرض جلسات المستخدم مع التحقق من الملكية، وعرض جلسات الإدارة مع حدود النطاق المناسبة. |
| [PaymentController.php](../app/Http/Controllers/PaymentController.php) | واجهة طلبات الدفع، التحقق من الملكية، استقبال webhook Stripe، وتمرير عمليات Mock إلى خدمتها. |
| [PaymentService.php](../app/Services/PaymentService.php) | تكامل Stripe، إنشاء PaymentIntent، تطبيق انتقالات الحالة والتحقق من الدفع وإشعارات النتيجة. |
| [MockPaymentService.php](../app/Services/MockPaymentService.php) | إنشاء الدفع التجريبي ومحاكاة النجاح والفشل داخل معاملات قاعدة البيانات، مع منع العمل خارج local/testing. |
| [ChargingCalculationService.php](../app/Services/ChargingCalculationService.php) | حساب الطاقة والمدة والقدرة ورسوم التأخير ومبالغ الدفع المشتركة. |
| [Reservation.php](../app/Models/Reservation.php) | علاقات الحجز بالمستخدم والمركبة والمحطة والشاحن والموصل وجلسة الشحن. |
| [ChargingSession.php](../app/Models/ChargingSession.php) | بيانات الجلسة وأوقاتها والطاقة والحالة ورسوم التأخير. |
| [Payment.php](../app/Models/Payment.php) | بيانات الدفع وطريقته وحالته ومبالغه ومرجعه وعلاقته بجلسة واحدة. |

## 6. حالات الكيانات باختصار

```text
Reservation:
Confirmed → Charging → WaitingPayment → Completed (بعد نجاح الدفع)
    └── Cancelled (إذا ألغاه المستخدم قبل بدء الشحن)

ChargingSession:
InProgress → Completed عند إيقاف الشحن
vacated_at يُسجل لاحقاً عند تأكيد مغادرة المركبة

Payment:
Pending → Paid
Pending → Failed
```

`ChargingSession::Completed` تعني أن عملية الشحن توقفت؛ لا تعني وحدها أن المركبة غادرت أو أن الدفع اكتمل. تحرير الموصل يحصل عند تأكيد المغادرة، أما إكمال الحجز فيحصل عند نجاح الدفع.

## 7. ملاحظات تشغيلية

- يجب تطبيق migrations قبل تشغيل النظام، بما فيها migration التي تفرض محطة واحدة لموظف الدعم.
- إنشاء PaymentIntent حقيقي يتطلب إعداد Stripe المناسب؛ اختبارات Mock لا تحتاج إلى Stripe ولا ترسل طلبات حقيقية.
- لا تشارك مفاتيح Stripe أو Firebase أو رموز المستخدمين في التقارير أو Postman.
- يمكن مراجعة تفاصيل تغطية الاختبارات الخارجية في [testing-report.md](./testing-report.md).
