<script src="https://www.gstatic.com/firebasejs/10.12.0/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.0/firebase-messaging-compat.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const enableButton = document.getElementById("enable-fcm-notifications");
    const statusElement = document.getElementById("fcm-notification-status");
    const isArabic = @json(app()->isLocale('ar'));
    const localized = (english, arabic) => isArabic ? arabic : english;
    const showStatus = (message, isError = false) => {
        if (!statusElement) {
            return;
        }

        statusElement.textContent = message;
        statusElement.classList.toggle("text-danger", isError);
        statusElement.classList.toggle("text-success", !isError);
    };

    const showRegistrationError = (error) => {
        console.error("FCM device registration failed.", error);
        if (enableButton) {
            enableButton.hidden = false;
        }
        showStatus(error.message || localized(
            "FCM registration failed. Check this browser's permissions and try again.",
            "فشل تسجيل FCM. تحقق من أذونات المتصفح وحاول مجددًا."
        ), true);
    };

    const showForegroundNotification = (title, body) => {
        let container = document.getElementById("fcm-foreground-notifications");
        if (!container) {
            container = document.createElement("div");
            container.id = "fcm-foreground-notifications";
            container.className = "position-fixed top-0 end-0 p-3";
            container.style.zIndex = "1090";
            document.body.appendChild(container);
        }

        const alert = document.createElement("div");
        alert.className = "alert alert-info alert-dismissible shadow";
        alert.setAttribute("role", "alert");
        alert.setAttribute("aria-live", "polite");

        const heading = document.createElement("strong");
        heading.textContent = title;
        alert.appendChild(heading);

        if (body) {
            const message = document.createElement("div");
            message.textContent = body;
            alert.appendChild(message);
        }

        const dismissButton = document.createElement("button");
        dismissButton.type = "button";
        dismissButton.className = "btn-close";
        dismissButton.setAttribute("aria-label", localized("Dismiss notification", "إغلاق الإشعار"));
        dismissButton.addEventListener("click", () => alert.remove());
        alert.appendChild(dismissButton);

        container.appendChild(alert);
    };

    const firebaseConfig = {
        apiKey: "AIzaSyBj4aYWDizpBEs2NQsSTxOPewFHW6A_x8M",
        authDomain: "ev-charging-system-2005.firebaseapp.com",
        projectId: "ev-charging-system-2005",
        storageBucket: "ev-charging-system-2005.firebasestorage.app",
        messagingSenderId: "942965683398",
        appId: "1:942965683398:web:9d683f50298dffb39ad3c7"
    };

    if (!("Notification" in window) || !("serviceWorker" in navigator)) {
        showStatus(localized(
            "This browser does not support web push notifications.",
            "هذا المتصفح لا يدعم إشعارات الويب."
        ), true);
        return;
    }

    const vapidKey = @json(config('services.firebase.vapid_key'));
    if (!vapidKey) {
        showStatus(localized(
            "FCM is not configured: set FIREBASE_VAPID_KEY.",
            "إعداد FCM غير مكتمل: أضف FIREBASE_VAPID_KEY."
        ), true);
        return;
    }

    firebase.initializeApp(firebaseConfig);
    const messaging = firebase.messaging();

    const registerDevice = async (requestPermission = false) => {
        if (Notification.permission !== "granted") {
            if (!requestPermission) {
                return false;
            }

            const permission = await Notification.requestPermission();
            if (permission !== "granted") {
                showStatus(localized(
                    "Notifications are blocked for this site. In Chrome, open site settings next to the address, set Notifications to Allow, then reload.",
                    "إشعارات هذا الموقع محظورة. من إعدادات الموقع بجانب العنوان في Chrome، اضبط الإشعارات على السماح ثم أعد تحميل الصفحة."
                ), true);
                return false;
            }
        }

        const serviceWorkerRegistration = await navigator.serviceWorker.register("/firebase-messaging-sw.js");
        const currentToken = await messaging.getToken({ vapidKey, serviceWorkerRegistration });
        if (!currentToken) {
            throw new Error(localized(
                "Firebase did not return a device token.",
                "لم يُرجع Firebase رمزًا لهذا الجهاز."
            ));
        }

        const response = await fetch("{{ route('fcm.store') }}", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": "{{ csrf_token() }}"
            },
            body: JSON.stringify({ token: currentToken, device_type: "web" })
        });
        if (!response.ok) {
            throw new Error(localized(
                `Saving the FCM token failed (HTTP ${response.status}).`,
                `فشل حفظ رمز FCM على الخادم (HTTP ${response.status}).`
            ));
        }

        return true;
    };

    if (Notification.permission === "granted") {
        if (enableButton) {
            enableButton.hidden = true;
        }
        registerDevice().catch(showRegistrationError);
    } else if (enableButton) {
        enableButton.hidden = false;
        enableButton.addEventListener("click", async () => {
            enableButton.disabled = true;
            try {
                if (await registerDevice(true)) {
                    enableButton.hidden = true;
                }
            } catch (error) {
                showRegistrationError(error);
            } finally {
                enableButton.disabled = false;
            }
        });
    }

    messaging.onMessage((payload) => {
        const notification = payload.notification || {};
        const title = notification.title || "Notification";
        const body = notification.body || "";
        showForegroundNotification(title, body);

        navigator.serviceWorker.ready
            .then((registration) => registration.showNotification(title, {
                body,
                icon: "/assets/img/favicon/favicon.ico",
                data: payload.data || {}
            }))
            .catch((error) => {
                console.error("Unable to display foreground FCM notification.", error);
                showStatus(localized(
                    "A notification arrived, but the browser could not display it.",
                    "وصل إشعار، لكن المتصفح لم يتمكن من عرضه."
                ), true);
            });
    });
});
</script>
