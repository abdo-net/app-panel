<div class="adaptive-item info-box">
    <div class="glass-panel" style="text-align: right;">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px; border-bottom: 1px solid var(--glass-border); padding-bottom: 15px;">
            <img src="assets/dashboard_new.png" style="width: 30px; height: 30px; object-fit: contain;" alt="client">
            <h3 style="margin: 0;"><?php echo __('account_info'); ?></h3>
        </div>
    
    <div style="display: flex; flex-direction: column; gap: 12px;">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px dashed var(--glass-border);">
            <span style="color: var(--text-muted); font-size: 0.85rem;"><?php echo __('full_name'); ?></span>
            <span style="font-weight: 700; color: var(--text-main);"><?php echo htmlspecialchars($stats['fullname']); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px dashed var(--glass-border);">
            <span style="color: var(--text-muted); font-size: 0.85rem;"><?php echo __('username'); ?></span>
            <span style="font-weight: 700; color: var(--text-main); direction: ltr;"><?php echo htmlspecialchars($stats['username']); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px dashed var(--glass-border);">
            <span style="color: var(--text-muted); font-size: 0.85rem;"><?php echo __('phone'); ?></span>
            <span style="font-weight: 700; color: var(--text-main);"><?php echo htmlspecialchars($stats['phone']); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px dashed var(--glass-border);">
            <span style="color: var(--text-muted); font-size: 0.85rem;"><?php echo __('current_balance'); ?></span>
            <span style="font-weight: 700; color: #10b981;"><span data-realtime="balance"><?php echo number_format($stats['balance'], 2); ?></span> <?php echo $stats['currency']; ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px dashed var(--glass-border);">
            <span style="color: var(--text-muted); font-size: 0.85rem;"><?php echo __('debit', 'Debt'); ?></span>
            <span style="font-weight: 700; color: #e11d48;"><span data-realtime="loan_balance"><?php echo number_format($stats['loan_balance'], 2); ?></span> <?php echo $stats['currency']; ?></span>
        </div>
        
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 20px;">
            <button type="button" class="btn-modern" onclick="openActivationModal()" style="width: 100%; justify-content: center; background: #10b981; color: white; border-radius: 10px; padding: 12px; font-size: 0.9rem;">
                <?php echo __('activate_account'); ?>
            </button>
            <a href="?tab=profiles" class="btn-modern" style="background: linear-gradient(135deg, #8b5cf6, #6366f1); color: white; font-size: 0.9rem; padding: 12px; border-radius: 10px; justify-content: center;">
                <?php echo __('nav_profiles'); ?>
            </a>
        </div>
    </div>
</div>
</div>
