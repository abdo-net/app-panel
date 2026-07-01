<?php if ($activation_msg): ?>
    <div style="padding: 15px; border-radius: 12px; margin-bottom: 20px; border: 1px solid <?php echo $activation_msg['status'] == 'success' ? 'rgba(40, 167, 69, 0.2)' : 'rgba(247, 37, 133, 0.2)'; ?>; background: <?php echo $activation_msg['status'] == 'success' ? '#f0fdf4' : '#fef2f2'; ?>; color: <?php echo $activation_msg['status'] == 'success' ? '#166534' : '#991b1b'; ?>; display: flex; align-items: center; gap: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
        <div style="width: 10px; height: 10px; border-radius: 50%; background: currentColor;"></div>
        <span style="font-weight: 700; font-family: 'Cairo';"><?php echo $activation_msg['message']; ?></span>
    </div>
<?php endif; ?>

<!-- Activation Modal Popup -->
<?php $activation_info = getActivationInfo($user['id']); ?>
<div id="activationModal" class="modal-overlay" style="display: none;">
    <div class="modal-content">
        <button class="modal-close" onclick="closeActivationModal()">&times;</button>
        <h2 style="text-align: center; margin-bottom: 25px; color: var(--primary);"><?php echo __('nav_activate'); ?></h2>
        
        <div class="modal-grid">
            <!-- Right: Service Details -->
            <div class="modal-details">
                <div class="detail-row">
                    <span class="detail-label"><?php echo __('active_service'); ?></span>
                    <span class="detail-value"><?php echo htmlspecialchars($activation_info['profile_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label"><?php echo __('service_details'); ?></span>
                    <span class="detail-value"><?php echo htmlspecialchars($activation_info['profile_desc'] ?: 'N/A'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label"><?php echo __('connection_status'); ?></span>
                    <span class="detail-value" style="color: <?php echo $activation_info['is_expired'] ? '#e74c3c' : '#27ae60'; ?>;">
                        <?php echo $activation_info['is_expired'] ? __('expired') : __('active'); ?>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label"><?php echo __('expiry_date'); ?></span>
                    <span class="detail-value"><?php echo htmlspecialchars($activation_info['expiration']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label"><?php echo __('price'); ?></span>
                    <span class="detail-value" style="color: var(--primary); font-weight: bold;">
                        <?php echo number_format($activation_info['price'], 2); ?> <?php echo getCurrency(); ?>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label"><?php echo __('current_balance'); ?></span>
                    <span class="detail-value" style="color: #27ae60; font-weight: bold;">
                        <?php echo number_format($activation_info['balance'], 2); ?> <?php echo getCurrency(); ?>
                    </span>
                </div>
                
                <!-- Toggle Switch -->
                <div class="toggle-row">
                    <span class="detail-label"><?php echo __('use_balance'); ?></span>
                    <label class="toggle-switch">
                        <input type="checkbox" id="useBalanceToggle" checked onchange="togglePaymentMethod()">
                        <span class="slider"></span>
                    </label>
                </div>
            </div>
            
            <!-- Left: Payment Section -->
            <div class="modal-payment">
                <h3 style="margin-bottom: 20px; color: var(--text-muted);"><?php echo __('select_payment'); ?></h3>
                
                <!-- Balance Payment -->
                <div id="balancePayment" class="payment-method active">
                    <!-- Data Loss Alert -->
                    <div id="activationDataLossWarning" style="background: rgba(231, 76, 60, 0.1); border-radius: 10px; padding: 15px; margin-bottom: 20px; text-align: right; display: none;">
                        <p style="margin: 0; font-size: 0.9rem; color: #e74c3c; font-weight: bold;">
                             ⚠️ تنبيه هام:
                        </p>
                        <p style="margin: 5px 0 0 0; font-size: 0.85rem; color: #c0392b;">
                            سيتم فقدان الميجابايتس المتبقية لأن الباقة الحالية لا تدعم الترحيل.<br>
                            هل أنت متأكد من رغبتك في التجديد الآن؟
                        </p>
                    </div>

                    <?php if ($activation_info['can_activate']): ?>
                        <form id="activationForm" method="POST" action="">
                            <input type="hidden" name="action" value="activate_service">
                            <input type="hidden" name="confirmed" id="activationConfirmed" value="0">
                            <?php echo csrfField(); ?>
                            <button type="button" id="btnActivate" onclick="attemptActivation()" class="btn-activate"><?php echo __('activate'); ?></button>
                        </form>
                        <p style="margin-top: 15px; color: var(--text-muted); font-size: 0.85rem; text-align: center;">
                            <?php echo number_format($activation_info['price'], 2); ?> <?php echo getCurrency(); ?> <?php echo __('balance_deduction_msg'); ?>
                        </p>
                    <?php else: ?>
                        <p style="color: #e74c3c; text-align: center; font-weight: bold;"><?php echo __('insufficient_balance'); ?></p>
                        <p style="color: var(--text-muted); font-size: 0.85rem; text-align: center;">
                            <?php echo __('needed'); ?> <?php echo number_format($activation_info['price'], 2); ?> <?php echo getCurrency(); ?>
                        </p>
                    <?php endif; ?>
                </div>
                
                <!-- Voucher Payment -->
                <div id="voucherPayment" class="payment-method" style="display: none;">
                    <p style="color: var(--text-muted); margin-bottom: 15px; text-align: center;"><?php echo __('payment_unavailable'); ?></p>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="activate_with_voucher">
                        <?php echo csrfField(); ?>
                        <div style="margin-bottom: 15px;">
                            <label style="display: block; margin-bottom: 8px; color: #666; font-size: 0.9rem;"><?php echo __('voucher_pin'); ?></label>
                            <input type="text" name="voucher_pin" class="voucher-input" placeholder="<?php echo __('enter_pin'); ?>" required>
                        </div>
                        <button type="submit" class="btn-activate"><?php echo __('activate_voucher'); ?></button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Modal Styles */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(5px);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal-content {
    background: var(--card-bg);
    color: var(--text-main);
    border-radius: 20px;
    padding: 30px;
    max-width: 700px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    position: relative;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    animation: modalSlideIn 0.3s ease;
}

@keyframes modalSlideIn {
    from { opacity: 0; transform: translateY(-20px); }
    to { opacity: 1; transform: translateY(0); }
}

.modal-close {
    position: absolute;
    top: 15px;
    left: 15px;
    background: none;
    border: none;
    font-size: 1.8rem;
    cursor: pointer;
    color: var(--text-muted);
    transition: 0.3s;
}

.modal-close:hover {
    color: var(--text-main);
    transform: rotate(90deg);
}

.modal-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
}

.modal-details {
    border-left: 1px solid var(--glass-border);
    padding-left: 20px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px dashed var(--glass-border);
}

.detail-label {
    color: var(--text-muted);
    font-size: 0.9rem;
}

.detail-value {
    font-weight: 600;
    color: var(--text-main);
}

.toggle-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 0;
    margin-top: 10px;
}

.toggle-switch {
    position: relative;
    width: 50px;
    height: 26px;
}

.toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: var(--glass-border);
    transition: 0.4s;
    border-radius: 26px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 20px;
    width: 20px;
    left: 3px;
    bottom: 3px;
    background-color: white;
    transition: 0.4s;
    border-radius: 50%;
}

.toggle-switch input:checked + .slider {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.toggle-switch input:checked + .slider:before {
    transform: translateX(24px);
}

.modal-payment {
    text-align: center;
}

.payment-method {
    padding: 30px 20px;
}

.btn-activate {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    padding: 15px 40px;
    border-radius: 12px;
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    width: 100%;
    transition: 0.3s;
}

.btn-activate:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
}

.voucher-input {
    width: 100%;
    padding: 15px;
    border: 2px solid var(--glass-border);
    border-radius: 12px;
    font-size: 1.1rem;
    text-align: center;
    letter-spacing: 3px;
    transition: 0.3s;
}

.voucher-input:focus {
    border-color: #667eea;
    outline: none;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .modal-content {
        padding: 20px;
        border-radius: 15px;
    }
    
    .modal-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    .modal-details {
        border-left: none;
        padding-left: 0;
        border-bottom: 1px solid var(--glass-border);
        padding-bottom: 20px;
    }
    
    .detail-row {
        flex-direction: column;
        align-items: flex-start;
        gap: 5px;
    }
    
    .toggle-row {
        flex-direction: row;
    }
}
</style>

<script>
function openActivationModal() {
    document.getElementById('activationModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeActivationModal() {
    document.getElementById('activationModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

function togglePaymentMethod() {
    const toggle = document.getElementById('useBalanceToggle');
    const balancePayment = document.getElementById('balancePayment');
    const voucherPayment = document.getElementById('voucherPayment');
    
    if (toggle.checked) {
        balancePayment.style.display = 'block';
        voucherPayment.style.display = 'none';
    } else {
        balancePayment.style.display = 'none';
        voucherPayment.style.display = 'block';
    }
}

// Close modal on overlay click
document.getElementById('activationModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeActivationModal();
});

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeActivationModal();
});

function attemptActivation() {
    const btn = document.getElementById('btnActivate');
    const originalText = btn.textContent;
    btn.textContent = '...';
    btn.disabled = true;

    // Reset warning
    document.getElementById('activationDataLossWarning').style.display = 'none';

    const formData = new FormData();
    formData.append('action', 'check_activation');
    // We need to fetch CSRF token from the form inside the modal
    const csrfToken = document.querySelector('#activationForm input[name="csrf_token"]').value;
    formData.append('csrf_token', csrfToken);

    fetch('index.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        btn.disabled = false;
        
        if (data.status === 'allowed') {
            document.getElementById('activationForm').submit();
        } else if (data.status === 'warning_data_loss') {
            // Show warning
            document.getElementById('activationDataLossWarning').style.display = 'block';
            
            // Update button to confirm
            btn.textContent = 'موافق - تجديد وفقدان البيانات';
            btn.classList.add('btn-danger-glow'); // Reusing the class from profiles
            btn.style.background = 'linear-gradient(135deg, #e53935 0%, #e35d5b 100%)';
            btn.style.boxShadow = '0 5px 15px rgba(229, 57, 53, 0.4)';
            
            btn.onclick = function() {
                document.getElementById('activationConfirmed').value = '1';
                document.getElementById('activationForm').submit();
            };
        } else {
             // Fallback
             document.getElementById('activationForm').submit();
        }
    })
    .catch(err => {
        console.error(err);
        btn.textContent = originalText;
        btn.disabled = false;
        document.getElementById('activationForm').submit();
    });
}
</script>
