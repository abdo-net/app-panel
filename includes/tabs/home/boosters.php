<!-- Service Extensions / Boosters (Phase 3) -->
<?php if (!empty($available_extensions)): ?>
<div class="glass-panel" style="text-align: right; margin-top: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <img src="assets/boosters_new.png" style="width: 30px; height: 30px;" alt="booster">
            <h3 style="margin: 0;"><?php echo __('boosters'); ?></h3>
        </div>
        <span class="badge-info"><?php echo __('booster_desc'); ?></span>
    </div>

    <?php if ($extension_msg): ?>
        <div style="padding: 15px; border-radius: 12px; margin-bottom: 20px; background: <?php echo $extension_msg['status'] == 'success' ? 'rgba(40, 167, 69, 0.1)' : 'rgba(247, 37, 133, 0.1)'; ?>; color: <?php echo $extension_msg['status'] == 'success' ? '#28a745' : '#f72585'; ?>;">
            <?php echo $extension_msg['message']; ?>
        </div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 15px;">
        <?php foreach ($available_extensions as $ext): ?>
            <div class="stat-card" style="padding: 20px; border: 1px solid rgba(139, 92, 246, 0.1); background: rgba(139, 92, 246, 0.02); flex-direction: column; align-items: flex-start;">
                <div style="width: 100%; display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <h4 style="margin: 0; color: #7c3aed;"><?php echo htmlspecialchars($ext['name']); ?></h4>
                    <span style="font-weight: 800; color: #28a745; font-size: 1.1rem;"><?php echo number_format($ext['price'], 0); ?> ل.س</span>
                </div>
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 15px;"><?php echo htmlspecialchars($ext['description']); ?></p>
                
                <form method="POST" style="width: 100%;">
                    <input type="hidden" name="action" value="extend_service">
                    <input type="hidden" name="extension_id" value="<?php echo $ext['id']; ?>">
                    <?php echo csrfField(); ?>
                    <button type="submit" class="btn-modern" style="width: 100%; justify-content: center; background: #7c3aed; color: white;">
                        <?php echo __('activate_booster'); ?>
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
