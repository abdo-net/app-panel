<?php
/**
 * Activation Tab - Service Purchase Page
 * SAS 4 Compatible
 */

// Get activation info
$activation_info = getActivationInfo($user['id']);
$activation_msg = $activation_msg ?? null;
?>

<div class="tab-header">
    <h2><img src="assets/sessions_new.png" alt="" style="width:28px;vertical-align:middle;margin-left:8px;"> <?php echo __('nav_activate'); ?></h2>
</div>

<?php if ($activation_msg): ?>
    <div class="alert alert-<?php echo $activation_msg['status'] === 'success' ? 'success' : 'error'; ?>">
        <?php echo htmlspecialchars($activation_msg['message']); ?>
    </div>
<?php endif; ?>

<div class="glass-panel" style="max-width: 800px; margin: 0 auto;">
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px;">
        
        <!-- Right: Service Details -->
        <div style="border-left: 1px solid rgba(255,255,255,0.1); padding-left: 20px;">
            <h3 style="margin-bottom: 20px; color: var(--primary);"><?php echo __('service_details'); ?></h3>
            
            <div style="margin-bottom: 15px;">
                <span style="color: #888;"><?php echo __('active_service'); ?></span>
                <div style="font-weight: bold; font-size: 1.1em;"><?php echo htmlspecialchars($activation_info['profile_name']); ?></div>
            </div>
            
            <div style="margin-bottom: 15px;">
                <span style="color: #888;"><?php echo __('service_desc'); ?></span>
                <div><?php echo htmlspecialchars($activation_info['profile_desc'] ?: 'N/A'); ?></div>
            </div>
            
            <div style="margin-bottom: 15px;">
                <span style="color: #888;"><?php echo __('connection_status'); ?></span>
                <div style="color: <?php echo $activation_info['is_expired'] ? '#e74c3c' : '#27ae60'; ?>; font-weight: bold;">
                    <?php echo $activation_info['is_expired'] ? __('expired') : __('active'); ?>
                </div>
            </div>
            
            <div style="margin-bottom: 15px;">
                <span style="color: #888;"><?php echo __('expiry_date'); ?></span>
                <div><?php echo htmlspecialchars($activation_info['expiration']); ?></div>
            </div>
            
            <div style="margin-bottom: 15px;">
                <span style="color: #888;"><?php echo __('price'); ?></span>
                <div style="font-weight: bold; color: var(--primary);">
                    <?php echo number_format($activation_info['price'], 2); ?> <?php echo getCurrency(); ?>
                </div>
            </div>
            
            <div style="margin-bottom: 15px;">
                <span style="color: #888;"><?php echo __('current_balance'); ?></span>
                <div style="font-weight: bold; color: #27ae60;">
                    <?php echo number_format($activation_info['balance'], 2); ?> <?php echo getCurrency(); ?>
                </div>
            </div>
            
            <!-- Toggle: Use Balance -->
            <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid rgba(255,255,255,0.1);">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                    <span style="color: #888;"><?php echo __('use_balance'); ?></span>
                    <input type="checkbox" id="use_balance_toggle" checked 
                           style="width: 40px; height: 20px; cursor: pointer;"
                           onchange="togglePaymentMethod()">
                </label>
            </div>
        </div>
        
        <!-- Left: Payment Method -->
        <div id="payment_section">
            <h3 style="margin-bottom: 20px;"><?php echo __('select_payment'); ?></h3>
            
            <!-- Balance Payment (default) -->
            <div id="balance_payment" style="text-align: center; padding: 40px 20px;">
                <?php if ($activation_info['can_activate']): ?>
                    <form id="activation_form" method="POST" action="">
                        <input type="hidden" name="action" value="activate_service">
                        <input type="hidden" name="payment_method" value="balance">
                        <input type="hidden" name="confirmed" id="activation_confirmed" value="0">
                        <?php echo csrfField(); ?>
                        <button type="button" onclick="attemptActivation()" class="btn-primary" style="padding: 15px 40px; font-size: 1.1em;">
                            <?php echo __('activate'); ?>
                        </button>
                    </form>
                    <p style="margin-top: 15px; color: #888; font-size: 0.9em;">
                        <?php echo number_format($activation_info['price'], 2); ?> <?php echo getCurrency(); ?> <?php echo __('balance_deduction_msg'); ?>
                    </p>
                <?php else: ?>
                    <p style="color: #e74c3c;"><?php echo __('insufficient_balance'); ?></p>
                    <p style="color: #888; font-size: 0.9em;">
                        <?php echo __('needed'); ?> <?php echo number_format($activation_info['price'], 2); ?> <?php echo getCurrency(); ?>
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- Voucher Payment (hidden by default) -->
            <div id="voucher_payment" style="display: none; padding: 40px 20px;">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="activate_with_voucher">
                    <?php echo csrfField(); ?>
                    <div style="margin-bottom: 20px;">
                        <label style="display: block; margin-bottom: 8px; color: #888;"><?php echo __('voucher_pin'); ?></label>
                        <input type="text" name="voucher_pin" class="form-input" 
                               placeholder="<?php echo __('enter_pin'); ?>"
                               style="width: 100%; padding: 12px; font-size: 1.1em; text-align: center; letter-spacing: 2px;">
                    </div>
                    <button type="submit" class="btn-primary" style="width: 100%; padding: 15px;">
                        <?php echo __('activate_voucher'); ?>
                    </button>
                </form>
            </div>
        </div>
        
    </div>
</div>

<script>
function togglePaymentMethod() {
    const toggle = document.getElementById('use_balance_toggle');
    const balanceDiv = document.getElementById('balance_payment');
    const voucherDiv = document.getElementById('voucher_payment');
    
    if (toggle.checked) {
        balanceDiv.style.display = 'block';
        voucherDiv.style.display = 'none';
    } else {
        balanceDiv.style.display = 'none';
        voucherDiv.style.display = 'block';
    }
}

function attemptActivation() {
    const form = document.getElementById('activation_form');
    
    // Create FormData for AJAX check
    const formData = new FormData();
    formData.append('action', 'check_activation');
    formData.append('csrf_token', form.querySelector('[name="csrf_token"]').value);

    // Show loading if needed, but fetch is fast
    fetch('index.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'warning_data_loss') {
            // Show SweetAlert popup
            Swal.fire({
                title: 'تنبيه هام',
                html: `
                    <div style="direction: rtl; text-align: center;">
                        <p style="color: #e74c3c; font-weight: bold; margin-bottom: 10px;">⚠️ سيتم فقدان الميجابايتس المتبقية لأن الباقة لا تدعم الترحيل.</p>
                        <p>هل أنت متأكد من رغبتك في التجديد الآن؟</p>
                    </div>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'نعم، تفعيل الآن',
                cancelButtonText: 'إلغاء'
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById('activation_confirmed').value = '1';
                    form.submit();
                }
            });
        } else {
            // No data loss or other status, proceed with activation
            form.submit();
        }
    })
    .catch(error => {
        console.error('Check failed:', error);
        form.submit(); // Fallback to direct submission if AJAX fails
    });
}
</script>

<style>
@media (max-width: 768px) {
    .glass-panel > div {
        grid-template-columns: 1fr !important;
    }
    .glass-panel > div > div:first-child {
        border-left: none !important;
        padding-left: 0 !important;
        border-bottom: 1px solid rgba(255,255,255,0.1);
        padding-bottom: 20px;
        margin-bottom: 20px;
    }
}
</style>
