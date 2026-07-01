/**
 * Service Worker - SAS PANEL
 * Responsible for background notifications and PWA features
 */

self.addEventListener('push', function (event) {
    var promise = Promise.resolve();

    if (event.data) {
        // Option 1: Encrypted Payload
        try {
            var data = event.data.json();
            promise = Promise.resolve(data);
        } catch (e) {
            promise = Promise.resolve(null);
        }
    } else {
        // Option 2: Empty Signal - Fetch from server
        promise = self.registration.pushManager.getSubscription()
            .then(function (subscription) {
                if (!subscription) {
                    console.log('SW: No subscription available, skipping notification');
                    return null; // No subscription, don't show notification
                }

                var baseUrl = self.location.origin + self.location.pathname.replace('sw.js', '');
                var fetchUrl = baseUrl + 'push/get_latest.php?e=' + encodeURIComponent(subscription.endpoint);

                return fetch(fetchUrl, {
                    credentials: 'include',
                    headers: { 'Cache-Control': 'no-cache' }
                })
                    .then(function (response) {
                        if (!response.ok) {
                            console.log('SW: Server error ' + response.status + ', skipping notification');
                            return null; // Server error, don't show notification
                        }
                        return response.json();
                    })
                    .then(function (data) {
                        // If server returns null or empty, don't show notification
                        if (!data || (!data.title && !data.body)) {
                            console.log('SW: No pending notification from server');
                            return null;
                        }
                        return data;
                    })
                    .catch(function (err) {
                        console.error('SW: Fetch Error:', err);
                        return null; // Network error, don't show default notification
                    });
            });
    }

    event.waitUntil(
        promise.then(function (data) {
            // If no data, don't show any notification (silent ping)
            if (!data) {
                console.log('SW: No notification data, skipping display');
                return Promise.resolve();
            }

            var origin = self.location.origin;
            var pathParts = self.location.pathname.split('/');
            pathParts.pop();
            var basePath = origin + pathParts.join('/') + '/';

            // Default PNG icon - MUST be PNG, not SVG for Windows compatibility
            var defaultIcon = basePath + 'assets/logo_3d.png';
            var defaultBadge = basePath + 'assets/logo_3d.png';

            // Only use custom icons if they are valid PNG/JPG (not SVG)
            var iconUrl = defaultIcon;
            var badgeUrl = defaultBadge;

            if (data && data.icon && data.icon.length > 0) {
                var iconPath = data.icon.toLowerCase();
                // Skip SVG files - they don't work well on Windows
                if (!iconPath.endsWith('.svg')) {
                    iconUrl = data.icon.startsWith('http') ? data.icon : basePath + data.icon;
                }
            }

            if (data && data.badge && data.badge.length > 0) {
                var badgePath = data.badge.toLowerCase();
                if (!badgePath.endsWith('.svg')) {
                    badgeUrl = data.badge.startsWith('http') ? data.badge : basePath + data.badge;
                }
            }

            var title = (data && data.title) ? data.title : 'إشعار من بوابة ساس';
            var body = (data && data.body) ? data.body : 'لديك تحديث جديد بخصوص حسابك. يرجى مراجعة التطبيق.';
            var clickUrl = (data && data.url) ? (data.url.startsWith('http') ? data.url : basePath + data.url) : basePath + 'index.php?tab=home';

            var options = {
                body: body,
                icon: iconUrl,
                badge: badgeUrl,
                vibrate: [200, 100, 200],
                tag: 'sas-alert-' + Date.now(), // Unique tag to ensure notification shows
                renotify: true,
                requireInteraction: false, // Changed to false - less intrusive on desktop
                silent: false,
                actions: [
                    { action: 'open', title: 'فتح' }
                ],
                data: {
                    url: clickUrl
                }
            };

            console.log('SW: Showing notification:', title, options);
            return self.registration.showNotification(title, options);
        }).catch(function (error) {
            console.error('SW: Error showing notification:', error);
            // Fallback notification
            return self.registration.showNotification('إشعار جديد', {
                body: 'لديك إشعار جديد من بوابة ساس',
                icon: self.location.origin + '/assets/logo_3d.png'
            });
        })
    );
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    event.waitUntil(
        clients.openWindow(event.notification.data.url)
    );
});

// Minimal cache
var CACHE_NAME = 'sas-cache-v3';
var urlsToCache = [
    'manifest.json',
    'assets/logo_3d.png',
    'assets/css/main.css',
    'assets/js/main.js',
    'assets/js/pwa-helper.js'
];

self.addEventListener('install', function (event) {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            // Use addAll for required assets, but catch individual failures
            return Promise.all(
                urlsToCache.map(function (url) {
                    return cache.add(url).catch(function (error) {
                        console.log('SW Cache: Failed to cache ' + url + ':', error);
                    });
                })
            );
        })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function (event) {
    event.respondWith(
        caches.match(event.request).then(function (response) {
            return response || fetch(event.request);
        })
    );
});
