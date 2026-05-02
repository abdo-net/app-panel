<script src="assets/js/smart-push.js"></script>
<script src="assets/js/pwa-helper.js"></script>

<?php if ($user && $stats): ?>
<script>
    // Device Management Functions
    function showManageDevices() {
        document.getElementById('manageDevicesModal').style.display = 'flex';
        loadRegisteredDevices();
    }
    function closeManageDevices() {
        document.getElementById('manageDevicesModal').style.display = 'none';
    }

    function loadRegisteredDevices() {
        const list = document.getElementById('devicesList');
        fetch('push/manage.php').then(res => res.json()).then(data => {
            if (!data || data.length === 0) {
                list.innerHTML = '<div style="text-align: center; padding: 20px; color: var(--text-muted);"><?php echo __('no_devices', 'لا توجد أجهزة مسجلة'); ?></div>';
                return;
            }
            let html = '';
            data.forEach(d => {
                html += `
                    <div style="background: var(--bg-body); border: 1px solid var(--glass-border); padding: 15px; border-radius: 15px; display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                        <div style="display: flex; align-items: center; gap: 12px; flex: 1; overflow: hidden;">
                            <div style="font-size: 1.8rem; background: rgba(67, 97, 238, 0.05); padding: 10px; border-radius: 12px; min-width: 55px; text-align: center;">${d.device_icon}</div>
                            <div style="overflow: hidden;">
                                <div style="font-weight: 800; font-size: 1rem; color: var(--primary);">${d.device_name}</div>
                                <div style="font-size: 0.75rem; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${d.display_name}</div>
                                <div style="font-size: 0.7rem; opacity: 0.6; margin-top: 2px;">${d.created_at}</div>
                            </div>
                        </div>
                        <button onclick="deleteDevice(${d.id}, '${d.endpoint}')" class="btn-modern danger" style="padding: 10px; min-width: 45px; height: 45px; border-radius: 12px; justify-content: center; box-shadow: none; background: #ef4444;">🗑️</button>
                    </div>
                `;
            });
            list.innerHTML = html;
        });
    }

    async function deleteDevice(id, endpoint) {
        if (!confirm('<?php echo __('confirm_delete_device', 'هل أنت متأكد من حذف هذا الجهاز؟'); ?>')) return;
        
        try {
            // First delete from server
            const response = await fetch('push/manage.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id: id })
            });
            const data = await response.json();
            
            if (data.status === 'success') {
                // Check if deleted device is this browser's subscription
                if ('serviceWorker' in navigator && 'PushManager' in window) {
                    const registration = await navigator.serviceWorker.ready;
                    const subscription = await registration.pushManager.getSubscription();
                    
                    // If the deleted endpoint matches current browser subscription, unsubscribe
                    if (subscription && endpoint && subscription.endpoint === endpoint) {
                        await subscription.unsubscribe();
                        console.log('Browser subscription unsubscribed');
                        localStorage.removeItem('push_subscribed');
                    }
                }
                loadRegisteredDevices();
            } else {
                alert('Error: ' + data.message);
            }
        } catch (error) {
            console.error('Delete device error:', error);
            alert('حدث خطأ أثناء الحذف');
        }
    }

    // Generic Success Modal Functions
    function showSuccessModal(message) {
        const modal = document.getElementById('successModal');
        const msgEl = document.getElementById('successModalMessage');
        if (modal && msgEl) {
            msgEl.innerText = message;
            modal.style.display = 'flex';
        }
    }

    function closeSuccessModal() {
        document.getElementById('successModal').style.display = 'none';
        // Optional: reload page if needed to clear states, but for now just close
        // window.location.href = window.location.href.split('?')[0] + '?tab=<?php echo $tab; ?>';
    }

    // Push Notification Functions
    function showPushPopup() {
        const popup = document.getElementById('pushPrompt');
        if (popup) {
            popup.style.display = 'flex';
            const dropdown = document.getElementById('userDropdown');
            if (dropdown) dropdown.classList.remove('show');
        }
    }

    function dismissPushPrompt() {
        localStorage.setItem('push_dismissed', Date.now());
        closePushPrompt();
    }

    function closePushPrompt() {
        document.getElementById('pushPrompt').style.display = 'none';
    }

    function subscribeUser() {
        const btn = event.target;
        const originalText = btn.innerText;
        btn.innerText = 'جاري التفعيل...';
        btn.disabled = true;
        const errorEl = document.getElementById('pushError');
        errorEl.style.display = 'none';

        if (!('serviceWorker' in navigator)) {
            showPushError('المتصفح لا يدعم الخدمة');
            resetBtn(btn, originalText);
            return;
        }

        fetch('push/keys.php?v=' + Date.now())
            .then(response => response.json())
            .then(data => {
                const publicVapidKey = data.publicKey;
                return navigator.serviceWorker.ready.then(function(registration) {
                    return registration.pushManager.getSubscription().then(function(existingSubscription) {
                        // If already subscribed, just return existing - don't unsubscribe
                        if (existingSubscription) {
                            return existingSubscription;
                        }
                        // Only create new subscription if none exists
                        // Only create new subscription if none exists
                        const subscribeOptions = {
                            userVisibleOnly: true,
                            applicationServerKey: urlBase64ToUint8Array(publicVapidKey)
                        };

                        // Timeout Promise (10 seconds)
                        const timeoutPromise = new Promise((_, reject) => {
                            setTimeout(() => reject(new Error('تأخرت الاستجابة. يرجى التأكد من الضغط على "سماح" (Allow) في نافذة الإشعارات التي ظهرت لك.')), 10000);
                        });

                        return Promise.race([
                            registration.pushManager.subscribe(subscribeOptions),
                            timeoutPromise
                        ]);
                    });
                });
            })
            .then(function(pushSubscription) {
                return fetch('push/register.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(pushSubscription)
                });
            })
            .then(function(response) {
                if (response.ok) {
                    localStorage.setItem('push_subscribed', 'true');
                    document.getElementById('pushPrompt').style.display = 'none';
                    alert('✅ تم تفعيل التنبيهات بنجاح!');
                } else throw new Error('فشل الحفظ');
            })
            .catch(function(error) {
                document.getElementById('pushError').innerText = error.message;
                document.getElementById('pushError').style.display = 'block';
                btn.innerText = originalText;
                btn.disabled = false;
            });
    }

    function showPushError(msg) {
        const errorEl = document.getElementById('pushError');
        errorEl.innerText = msg;
        errorEl.style.display = 'block';
    }

    function resetBtn(btn, text) {
        btn.innerText = text;
        btn.disabled = false;
    }

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
        return outputArray;
    }

    // WhatsApp Draggable Logic
    (function() {
        const btn = document.getElementById('wa-draggable-btn');
        if (!btn) return;
        let isDragging = false, startX, startY, startLeft, startBottom, moved = false;
        const savedPos = localStorage.getItem('wa_btn_pos');
        if (savedPos) {
            try {
                const pos = JSON.parse(savedPos);
                btn.style.left = pos.left;
                btn.style.bottom = pos.bottom;
                btn.style.right = 'auto';
                btn.style.top = 'auto';
            } catch(e) {}
        }
        const onStart = (e) => {
            isDragging = true;
            moved = false;
            const clientX = e.type === 'touchstart' ? e.touches[0].clientX : e.clientX;
            const clientY = e.type === 'touchstart' ? e.touches[0].clientY : e.clientY;
            startX = clientX;
            startY = clientY;
            const rect = btn.getBoundingClientRect();
            startLeft = rect.left;
            startBottom = window.innerHeight - rect.bottom;
            btn.style.transition = 'none';
            btn.style.animation = 'none';
        };
        const onMove = (e) => {
            if (!isDragging) return;
            moved = true;
            const clientX = e.type === 'touchmove' ? e.touches[0].clientX : e.clientX;
            const clientY = e.type === 'touchmove' ? e.touches[0].clientY : e.clientY;
            let newLeft = startLeft + (clientX - startX);
            let newBottom = startBottom + (startY - clientY);
            newLeft = Math.max(0, Math.min(window.innerWidth - btn.offsetWidth, newLeft));
            newBottom = Math.max(0, Math.min(window.innerHeight - btn.offsetHeight, newBottom));
            btn.style.left = newLeft + 'px';
            btn.style.bottom = newBottom + 'px';
            if (e.cancelable) e.preventDefault();
        };
        const onEnd = () => {
            if (!isDragging) return;
            isDragging = false;
            btn.style.transition = 'all 0.3s ease';
            btn.style.animation = 'wa-pulse 2s infinite';
            localStorage.setItem('wa_btn_pos', JSON.stringify({ left: btn.style.left, bottom: btn.style.bottom }));
        };
        btn.addEventListener('mousedown', onStart);
        btn.addEventListener('touchstart', onStart, {passive: false});
        window.addEventListener('mousemove', onMove);
        window.addEventListener('touchmove', onMove, {passive: false});
        window.addEventListener('mouseup', onEnd);
        window.addEventListener('touchend', onEnd);
    })();
</script>
</script>
<?php endif; ?>

<?php if ($user && $stats): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // --- Client Alert System ---
        
        // Data from PHP
        const isExpired = <?php echo ($stats['status_label'] == __('status_expired')) ? 'true' : 'false'; ?>;
        const isQuotaFinished = <?php echo ($stats['status_label'] == __('status_quota_finished')) ? 'true' : 'false'; ?>;
        const trafficPercent = <?php echo (int)($stats['traffic_percent'] ?? 0); ?>;

        // Session Keys to ensure "Once per Login/Browser Session" behavior
        const KEY_EXPIRY = 'sas_alert_expiry_shown';
        const KEY_QUOTA = 'sas_alert_quota_shown';
        const KEY_LOW_DATA = 'sas_alert_low_data_shown';

        // 1. Expiration Alert (Red) - Highest Priority
        if (isExpired) {
            if (!sessionStorage.getItem(KEY_EXPIRY)) {
                Swal.fire({
                    title: 'تم انتهاء الاشتراك',
                    html: `
                        <div class="sub-id-badge">رقم الاشتراك: ${<?php echo $user['id']; ?>}</div>
                        <p style="margin-bottom: 25px;">يرجى إعادة الشحن للمتابعة</p>
                        <div class="d-flex gap-2 justify-content-center">
                            <a href="index.php?tab=recharge" class="premium-btn-glass"><i class="fas fa-credit-card"></i> شحن كارت</a>
                            <a href="index.php?tab=activate" class="premium-btn-white"><i class="fas fa-sync-alt"></i> شحن كاش</a>
                        </div>
                    `,
                    showConfirmButton: false,
                    showCloseButton: true,
                    allowOutsideClick: false,
                    customClass: {
                        popup: 'premium-alert alert-expired'
                    },
                    didOpen: () => sessionStorage.setItem(KEY_EXPIRY, '1')
                });
                return; 
            }
        }

        // 2. Quota Exhausted (Orange) - Second Priority
        if (!isExpired && isQuotaFinished) {
            if (!sessionStorage.getItem(KEY_QUOTA)) {
                Swal.fire({
                    icon: 'warning',
                    title: 'نفدت باقة الإنترنت',
                    html: `
                        <p style="margin-bottom: 25px;">لقد استهلكت كامل حصتك من البيانات</p>
                        <div class="d-flex gap-2 justify-content-center">
                            <a href="index.php?tab=recharge" class="premium-btn-glass"><i class="fas fa-credit-card"></i> شحن كارت</a>
                            <a href="index.php?tab=activate" class="premium-btn-white"><i class="fas fa-sync-alt"></i> تجديد الباقة</a>
                        </div>
                    `,
                    showConfirmButton: false,
                    showCloseButton: true,
                    allowOutsideClick: false,
                    customClass: {
                        popup: 'premium-alert alert-quota'
                    },
                    didOpen: () => sessionStorage.setItem(KEY_QUOTA, '1')
                });
                return;
            }
        }

        // 3. Low Data Warning (Yellow) - Info Priority
        // trafficPercent is REMAINING percentage.
        // We warn if remaining is <= 10%
        if (!isExpired && !isQuotaFinished && trafficPercent <= 10) {
            if (!sessionStorage.getItem(KEY_LOW_DATA)) {
                const consumedPercent = 100 - trafficPercent;
                Swal.fire({
                    icon: 'info',
                    title: 'اقترب انتهاء الباقة',
                    html: `
                        <p style="margin-bottom: 25px;">لقد استهلكت ${consumedPercent}% من باقتك</p>
                        <div class="d-flex gap-2 justify-content-center">
                            <button onclick="Swal.close()" class="premium-btn-white">حسناً، فهمت</button>
                        </div>
                    `,
                    showConfirmButton: false, 
                    customClass: {
                        popup: 'premium-alert alert-warning'
                    },
                    didOpen: () => sessionStorage.setItem(KEY_LOW_DATA, '1')
                });
            }
        }
    });

    // Helper functions for alerts to call
    function redirectTo(tab) {
        window.location.href = 'index.php?tab=' + tab;
    }
</script>
<?php endif; ?>

<?php
// Auto-Trigger Success Modal if Action Succeeded
// Consolidate all possible success messages
$success_message_to_show = '';

if ($recharge_msg && $recharge_msg['status'] == 'success') $success_message_to_show = $recharge_msg['message'];
elseif ($activation_msg && $activation_msg['status'] == 'success') $success_message_to_show = $activation_msg['message'];
elseif ($service_change_msg && $service_change_msg['status'] == 'success') $success_message_to_show = $service_change_msg['message'];
elseif ($extension_msg && $extension_msg['status'] == 'success') $success_message_to_show = $extension_msg['message'];
// Profile update usually stays on same page or redirects, but we can handle it
elseif ($profile_msg && $profile_msg['status'] == 'success') $success_message_to_show = $profile_msg['message'];

if (!empty($success_message_to_show)):
?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        showSuccessModal("<?php echo addslashes($success_message_to_show); ?>");
    });
</script>
<?php endif; ?>
