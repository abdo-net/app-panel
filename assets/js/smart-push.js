/**
 * SmartPush - SAS PANEL
 * Robust, Self-Healing Notification Manager
 */
const SmartPush = {
    publicKey: null,
    isSupported: ('serviceWorker' in navigator) && ('PushManager' in window),
    swRegistration: null,

    init: async function () {
        if (!this.isSupported) {
            console.warn('SmartPush: Notifications not supported in this browser.');
            return;
        }

        try {
            // 1. Register Service Worker
            this.swRegistration = await navigator.serviceWorker.register('sw.js');
            console.log('SmartPush: SW Registered');

            // 2. Fetch VAPID Key
            const response = await fetch('push/keys.php');
            const data = await response.json();
            this.publicKey = data.publicKey;

            if (!this.publicKey) throw new Error('VAPID Key missing');

            // 3. Check & Heal
            await this.checkAndHeal();

            // 4. Start Health Monitor (Every 10 mins)
            setInterval(() => this.checkAndHeal(), 10 * 60 * 1000);

            // 5. Expose status for UI
            this.updateUIStatus();

        } catch (error) {
            console.error('SmartPush Init Error:', error);
        }
    },

    checkAndHeal: async function () {
        if (Notification.permission === 'denied') {
            console.log('SmartPush: Permission Denied. User must unblock manually.');
            this.updateUIStatus('denied');
            return;
        }

        const sub = await this.swRegistration.pushManager.getSubscription();

        if (Notification.permission === 'granted') {
            if (!sub) {
                // Healed! Permission granted but no sub? Fix it.
                console.log('SmartPush: Healing... (Granted but no subscription)');
                await this.subscribe();
            } else {
                // Healthy. Sync to be sure.
                await this.syncServer(sub);
            }
        } else if (Notification.permission === 'default') {
            // Ask nicely if haven't asked recently
            const lastPrompt = localStorage.getItem('smartpush_last_prompt');
            const now = Date.now();

            // Re-prompt every 1 day if ignored
            if (!lastPrompt || (now - lastPrompt > 24 * 60 * 60 * 1000)) {
                this.showSoftPrompt();
            }
        }

        this.updateUIStatus();
    },

    subscribe: async function () {
        try {
            const sub = await this.swRegistration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: this.urlBase64ToUint8Array(this.publicKey)
            });
            await this.syncServer(sub);
            localStorage.setItem('smartpush_subscribed', 'true');
            return true;
        } catch (e) {
            console.error('SmartPush Subscribe Error:', e);
            return false;
        }
    },

    syncServer: async function (subscription) {
        try {
            await fetch('push/register.php', {
                method: 'POST',
                body: JSON.stringify(subscription),
                headers: { 'Content-Type': 'application/json' }
            });
            console.log('SmartPush: Server Synced');
        } catch (e) {
            console.error('SmartPush Sync Error:', e);
        }
    },

    requestPermission: async function () {
        const result = await Notification.requestPermission();
        if (result === 'granted') {
            await this.subscribe();
            return true;
        }
        return false;
    },

    showSoftPrompt: function () {
        // Prevent showing if recently dismissed (e.g. 1 day cooldown)
        const lastPrompt = localStorage.getItem('smartpush_last_prompt');
        const now = Date.now();
        if (lastPrompt && (now - lastPrompt < 24 * 60 * 60 * 1000)) {
            return;
        }

        Swal.fire({
            title: 'تفعيل التنبيهات؟ 🔔',
            text: 'اشترك الآن لتصلك تنبيهات هامة حول استهلاك الباقة وميعاد التجديد.',
            icon: 'info',
            showCancelButton: true,
            confirmButtonText: 'نعم، اشترك الآن',
            cancelButtonText: 'لاحقاً',
            confirmButtonColor: '#4361ee',
            cancelButtonColor: '#d33',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                this.requestPermission();
            }
            // Update last prompt time regardless of choice to avoid spamming
            localStorage.setItem('smartpush_last_prompt', Date.now());
        });
    },

    urlBase64ToUint8Array: function (base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
        return outputArray;
    },

    // UI Helpers for Settings Page
    updateUIStatus: function (forceStatus = null) {
        const status = forceStatus || Notification.permission;
        const subStatusEl = document.getElementById('push-permission-status');
        const toggleEl = document.getElementById('push-global-toggle');

        if (subStatusEl) {
            if (status === 'granted') {
                subStatusEl.innerHTML = '<span class="text-success">مفعل ✅</span>';
                if (toggleEl) toggleEl.checked = true;
            } else if (status === 'denied') {
                subStatusEl.innerHTML = '<span class="text-danger">محظور من المتصفح 🚫</span> <small><a href="#" onclick="alert(\'يرجى الضغط على القفل بجوار الرابط وإعادة تفعيل التنبيهات\')">كيف أصلح هذا؟</a></small>';
                if (toggleEl) toggleEl.checked = false;
            } else {
                subStatusEl.innerHTML = '<span class="text-warning">غير مفعل ⚠️</span>';
                if (toggleEl) toggleEl.checked = false;
            }
        }
    }
};

// Auto-start
if (document.readyState === 'complete') SmartPush.init();
else window.addEventListener('load', () => SmartPush.init());
