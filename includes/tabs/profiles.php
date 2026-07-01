<?php if ($tab == 'profiles'): ?>
    <!-- Service Selection -->
    <div class="glass-panel" id="service-selection" style="text-align: right; margin-top: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <img src="assets/profiles_new.png" style="width: 30px; height: 30px;" alt="serv">
                <h3 style="margin: 0;"><?php echo __('title_profiles'); ?></h3>
            </div>
            <span class="badge-info"><?php echo __('profiles_inst'); ?></span>
        </div>

        <?php if ($service_change_msg): ?>
            <div style="padding: 15px; border-radius: 12px; margin-bottom: 20px; background: <?php echo $service_change_msg['status'] == 'success' ? 'rgba(40, 167, 69, 0.1)' : 'rgba(247, 37, 133, 0.1)'; ?>; color: <?php echo $service_change_msg['status'] == 'success' ? '#28a745' : '#f72585'; ?>;">
                <?php echo $service_change_msg['message']; ?>
            </div>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 15px;">
            <?php foreach ($available_profiles as $profile): ?>
                <div class="stat-card" style="flex-direction: column; align-items: flex-start; gap: 10px; padding: 20px; border: 1px solid <?php echo $profile['current'] ? '#4361ee' : 'var(--glass-border)'; ?>; background: <?php echo $profile['current'] ? 'rgba(67, 97, 238, 0.05)' : 'var(--card-bg)'; ?>;">
                    <div style="width: 100%; display: flex; justify-content: space-between; align-items: flex-start;">
                        <h4 style="margin: 0; color: var(--text-main);"><?php echo htmlspecialchars($profile['name']); ?></h4>
                        <?php if ($profile['current']): ?>
                            <span style="font-size: 0.7rem; background: #4361ee; color: white; padding: 2px 8px; border-radius: 20px;"><?php echo __('current_package_pill'); ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0;"><?php echo htmlspecialchars($profile['description']); ?></p>
                    
                    <div style="width: 100%; display: flex; justify-content: space-between; align-items: center; margin-top: 10px; border-top: 1px dashed #eee; padding-top: 10px;">
                        <div style="text-align: right;">
                            <small style="display: block; color: var(--text-muted); font-size: 0.7rem;"><?php echo __('price'); ?></small>
                            <span style="font-weight: 700; color: #28a745;"><?php echo number_format($profile['price'], 0); ?> <?php echo $stats['currency']; ?></span>
                        </div>
                        <div style="text-align: right;">
                            <small style="display: block; color: var(--text-muted); font-size: 0.7rem;"><?php echo __('quota'); ?></small>
                            <span style="font-weight: 700; color: #4361ee;"><?php echo $profile['traffic']; ?></span>
                        </div>
                    </div>

                    <?php if (!$profile['current']): ?>
                        <button type="button" class="btn-modern" 
                                onclick="openProfileChangeModal(<?php echo $profile['id']; ?>, '<?php echo htmlspecialchars($profile['name'], ENT_QUOTES); ?>', <?php echo $profile['price']; ?>)"
                                style="width: 100%; justify-content: center; background: rgba(67, 97, 238, 0.1); color: #4361ee; padding: 8px; margin-top: 10px;">
                            <?php echo __('select_package'); ?>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

<!-- Profile Change Confirmation Modal -->
<div id="profileChangeModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 450px;">
        <button class="modal-close" onclick="closeProfileChangeModal()">&times;</button>
        <h2 style="text-align: center; margin-bottom: 25px; color: var(--primary);"><?php echo __('change_confirm'); ?></h2>
        
        <div style="text-align: center; padding: 20px;">
            <div style="background: rgba(99, 102, 241, 0.1); border-radius: 15px; padding: 20px; margin-bottom: 20px;">
                <p style="margin: 0; color: var(--text-muted);"><?php echo __('change_confirm_text'); ?></p>
                <h3 id="selectedProfileName" style="margin: 10px 0; color: var(--primary);"></h3>
                <p style="margin: 0; font-size: 0.9rem; color: var(--text-muted);">
                    <?php echo __('price'); ?>: <strong id="selectedProfilePrice" style="color: #28a745;"></strong> <?php echo getCurrency(); ?>
                </p>
            </div>
            
            <div id="dataLossWarning" style="background: rgba(231, 76, 60, 0.1); border-radius: 10px; padding: 15px; margin-bottom: 25px; display: none;">
                <p style="margin: 0; font-size: 0.9rem; color: #e74c3c; font-weight: bold;">
                    ⚠️ تنبيه:
                </p>
                <p style="margin: 5px 0 0 0; font-size: 0.85rem; color: #c0392b;">
                    الباقة الحالية لا تدعم ترحيل الميجابايتس (Carry-over).<br>
                    عند تغيير الباقة الآن، <strong>ستفقد جميع الميجابايتس المتبقية</strong> في رصيدك.
                </p>
            </div>
            
            <div style="background: rgba(231, 76, 60, 0.1); border-radius: 10px; padding: 15px; margin-bottom: 25px;">
                <p style="margin: 0; font-size: 0.85rem; color: #e74c3c;">
                    <?php echo __('change_warning'); ?>
                </p>
            </div>
            
            <form id="profileChangeForm" method="POST">
                <input type="hidden" name="action" value="change_service">
                <input type="hidden" name="new_profile_id" id="selectedProfileId" value="">
                <input type="hidden" name="confirmed" id="confirmedInput" value="0">
                <?php echo csrfField(); ?>
                
                <div style="display: flex; gap: 15px; justify-content: center;">
                    <button type="button" onclick="closeProfileChangeModal()" 
                            style="padding: 12px 30px; border-radius: 10px; border: 1px solid var(--glass-border); background: var(--card-bg); color: var(--text-muted); cursor: pointer; font-size: 1rem;">
                        <?php echo __('cancel'); ?>
                    </button>
                    <button type="button" id="confirmChangeBtn" onclick="attemptChange()" class="btn-activate" style="padding: 12px 30px;">
                        <?php echo __('confirm_change'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* btn-activate is used only in profiles page */
.btn-activate {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
}

.btn-activate:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
}

.btn-danger-glow {
    background: linear-gradient(135deg, #e53935 0%, #e35d5b 100%) !important;
    box-shadow: 0 5px 15px rgba(229, 57, 53, 0.4);
}
</style>

<script>
function openProfileChangeModal(profileId, profileName, profilePrice) {
    document.getElementById('selectedProfileId').value = profileId;
    document.getElementById('selectedProfileName').textContent = profileName;
    document.getElementById('selectedProfilePrice').textContent = profilePrice.toLocaleString();
    
    // Reset Modal State
    document.getElementById('dataLossWarning').style.display = 'none';
    document.getElementById('confirmedInput').value = '0';
    const btn = document.getElementById('confirmChangeBtn');
    btn.textContent = '<?php echo __('confirm_change'); ?>';
    btn.onclick = attemptChange;
    btn.classList.remove('btn-danger-glow');

    document.getElementById('profileChangeModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function attemptChange() {
    const btn = document.getElementById('confirmChangeBtn');
    const originalText = btn.textContent;
    btn.textContent = '...';
    btn.disabled = true;

    const formData = new FormData();
    formData.append('action', 'check_service_change');
    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

    fetch('index.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        btn.disabled = false;
        
        if (data.status === 'allowed') {
            document.getElementById('profileChangeForm').submit();
        } else if (data.status === 'warning_data_loss') {
            // Show warning
            document.getElementById('dataLossWarning').style.display = 'block';
            
            // Change button behavior to confirm
            btn.textContent = 'موافق - تغيير وفقدان البيانات';
            btn.classList.add('btn-danger-glow');
            
            btn.onclick = function() {
                document.getElementById('confirmedInput').value = '1';
                document.getElementById('profileChangeForm').submit();
            };
        } else {
             // Fallback for errors or session issues
             document.getElementById('profileChangeForm').submit();
        }
    })
    .catch(err => {
        console.error(err);
        btn.textContent = originalText;
        btn.disabled = false;
        // Try submitting anyway if fetch fails
        document.getElementById('profileChangeForm').submit();
    });
}

function closeProfileChangeModal() {
    document.getElementById('profileChangeModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Close modal on overlay click
document.getElementById('profileChangeModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeProfileChangeModal();
});

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeProfileChangeModal();
});
</script>

<?php endif; ?>
