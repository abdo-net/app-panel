/**
 * PWA Helper - SAS PANEL
 * Handles "Add to Home Screen" prompts and iOS installation guidance
 */
const PWAHelper = {
    deferredPrompt: null,

    init: function () {
        this.registerSW();
        this.handleInstallPrompt();
        this.checkAndShowGuidance();
        console.log('PWAHelper: Initialized');
    },

    registerSW: function () {
        if ('serviceWorker' in navigator) {
            // Check if we are in /panel/ or root
            const swPath = window.location.pathname.includes('/panel/') ? 'sw.js' : 'sw.js';
            window.addEventListener('load', () => {
                navigator.serviceWorker.register(swPath).then(reg => {
                    console.log('PWA: SW Registered', reg.scope);
                }).catch(err => {
                    console.error('PWA: SW Registration Failed', err);
                });
            });
        }
    },

    handleInstallPrompt: function () {
        window.addEventListener('beforeinstallprompt', (e) => {
            // Prevent Chrome 67 and earlier from automatically showing the prompt
            e.preventDefault();
            // Stash the event so it can be triggered later.
            this.deferredPrompt = e;

            // Optionally show a custom "Install App" button/banner for Android/Chrome
            this.showAndroidPrompt();
        });
    },

    isIOS: function () {
        return /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
    },

    isInStandaloneMode: function () {
        return (window.matchMedia('(display-mode: standalone)').matches) || (window.navigator.standalone);
    },

    checkAndShowGuidance: function () {
        // Don't show if already installed
        if (this.isInStandaloneMode()) return;

        const now = Date.now();
        const lastPrompt = localStorage.getItem('pwa_prompt_last');
        const COOLDOWN = 24 * 60 * 60 * 1000; // 24 hours

        if (lastPrompt && (now - lastPrompt < COOLDOWN)) return;

        if (this.isIOS()) {
            this.showIOSPrompt();
        } else if (!this.deferredPrompt) {
            // For other browsers that don't support beforeinstallprompt but are mobile
            if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
                // We might want a generic "How to install" for other browsers
            }
        }
    },

    showIOSPrompt: function () {
        localStorage.setItem('pwa_prompt_last', Date.now());

        Swal.fire({
            title: 'تثبيت التطبيق على آيفون 📱',
            html: `
                <div style="text-align: right; direction: rtl; font-size: 0.95rem; line-height: 1.6;">
                    للإضافة إلى الشاشة الرئيسية:
                    <ol style="margin-top: 10px;">
                        <li>اضغط على أيقونة <b>المشاركة (Share)</b> <i class="fas fa-external-link-alt" style="color: #007aff;"></i> في أسفل المتصفح.</li>
                        <li>مرر للأسفل واختر <b>إضافة إلى الشاشة الرئيسية (Add to Home Screen)</b> <i class="fas fa-plus-square"></i>.</li>
                        <li>اضغط على <b>إضافة (Add)</b> في الزاوية العلوية.</li>
                    </ol>
                </div>
            `,
            icon: 'info',
            confirmButtonText: 'فهمت',
            confirmButtonColor: '#4361ee'
        });
    },

    showAndroidPrompt: function () {
        // If we have the deferredPrompt, we can show a more direct button
        if (!this.deferredPrompt) return;

        const lastPrompt = localStorage.getItem('pwa_prompt_last');
        const now = Date.now();
        if (lastPrompt && (now - lastPrompt < 24 * 60 * 60 * 1000)) return;

        localStorage.setItem('pwa_prompt_last', Date.now());

        Swal.fire({
            title: 'تثبيت التطبيق 📲',
            text: 'هل تود إضافة بوابة ساس إلى الشاشة الرئيسية للوصول السريع؟',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'تثبيت الآن',
            cancelButtonText: 'ليس الآن',
            confirmButtonColor: '#4361ee'
        }).then((result) => {
            if (result.isConfirmed && this.deferredPrompt) {
                this.deferredPrompt.prompt();
                this.deferredPrompt.userChoice.then((choiceResult) => {
                    if (choiceResult.outcome === 'accepted') {
                        console.log('User accepted the A2HS prompt');
                    }
                    this.deferredPrompt = null;
                });
            }
        });
    }
};

// Initialize
if (document.readyState === 'complete') PWAHelper.init();
else window.addEventListener('load', () => PWAHelper.init());
