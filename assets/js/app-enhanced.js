/**
 * Enhanced Dashboard Logic - Real-Time Updates & Notifications
 */
const AppEnhanced = {
    updateInterval: 5000, // 5 seconds (Highly Responsive)

    init: function () {
        this.createNotificationContainer();
        this.startPolling();
        console.log('AppEnhanced: Initialized with 5s interval');
    },

    createNotificationContainer: function () {
        if (!document.getElementById('notifications-container')) {
            const container = document.createElement('div');
            container.id = 'notifications-container';
            container.className = 'notifications-container';
            document.body.appendChild(container);
        }
    },

    showNotification: function (message, type = 'info', duration = 5000) {
        const container = document.getElementById('notifications-container');
        const notification = document.createElement('div');
        notification.className = `toast toast-${type}`;

        const icons = {
            success: 'check-circle',
            error: 'exclamation-circle',
            info: 'info-circle',
            warning: 'exclamation-triangle'
        };

        notification.innerHTML = `
            <div class="toast-icon"><i class="fas fa-${icons[type] || 'info-circle'}"></i></div>
            <div class="toast-content">
                <div class="toast-message">${message}</div>
            </div>
            <button class="notification-close" onclick="this.parentElement.remove()" style="background:none; border:none; color:inherit; cursor:pointer; opacity:0.5; font-size: 0.8rem;">
                <i class="fas fa-times"></i>
            </button>
        `;

        container.appendChild(notification);

        // Triggers animation
        setTimeout(() => notification.classList.add('show'), 100);

        // Auto removal
        setTimeout(() => {
            if (notification.parentNode) {
                notification.classList.remove('show');
                setTimeout(() => notification.remove(), 500);
            }
        }, duration);
    },

    // For backward compatibility with previous version
    showToast: function (title, message, type) {
        this.showNotification(`${title}: ${message}`, type);
    },

    startPolling: function () {
        setInterval(() => this.fetchStats(), this.updateInterval);
    },

    fetchStats: function () {
        fetch('ajax/get_realtime_stats.php')
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    this.updateUI(data.data);
                }
            })
            .catch(err => console.error('AppEnhanced: Polling failed', err));
    },

    updateUI: function (data) {
        // Universal data-realtime update (DMA Style)
        const elements = document.querySelectorAll('[data-realtime]');
        elements.forEach(element => {
            const key = element.getAttribute('data-realtime');
            if (data[key] !== undefined) {
                const newValue = data[key];
                const currentValue = element.innerText.trim();

                if (currentValue !== String(newValue)) {
                    element.innerHTML = newValue;
                    element.classList.add('updated-flash');
                    setTimeout(() => element.classList.remove('updated-flash'), 2000);
                }
            }
        });

        // Special handling for SVG Gauge
        const trafficPercentEl = document.getElementById('traffic-percent-svg');
        if (trafficPercentEl && data.traffic_percent !== undefined) {
            const dasharray = 264;
            const offset = dasharray - (dasharray * data.traffic_percent / 100);
            trafficPercentEl.style.strokeDashoffset = offset;
        }

        // Online Status Pulse (Special Case)
        const statusDot = document.querySelector('.status-dot');
        if (statusDot && data.online !== undefined) {
            if (data.online) {
                statusDot.classList.add('pulse');
                statusDot.style.background = '#10b981';
            } else {
                statusDot.classList.remove('pulse');
                statusDot.style.background = '#94a3b8';
            }
        }
    }
};

// Initialize on load
document.addEventListener('DOMContentLoaded', () => AppEnhanced.init());
