importScripts('https://www.gstatic.com/firebasejs/10.12.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.12.0/firebase-messaging-compat.js');

firebase.initializeApp({
    apiKey: "AIzaSyBj4aYWDizpBEs2NQsSTxOPewFHW6A_x8M",
  authDomain: "ev-charging-system-2005.firebaseapp.com",
  projectId: "ev-charging-system-2005",
  storageBucket: "ev-charging-system-2005.firebasestorage.app",
  messagingSenderId: "942965683398",
  appId: "1:942965683398:web:9d683f50298dffb39ad3c7"

});

const messaging = firebase.messaging();

// استقبال الإشعار عندما يكون المتصفح في الخلفية
messaging.onBackgroundMessage((payload) => {
    const notification = payload.notification || {};
    const notificationTitle = notification.title || 'Notification';
    const notificationOptions = {
        body: notification.body || '',
        icon: '/assets/img/favicon/favicon.ico',
        data: payload.data || {}
    };

    self.registration.showNotification(notificationTitle, notificationOptions).catch((error) => {
        console.error('FCM background notification display failed.', error);
    });
});
