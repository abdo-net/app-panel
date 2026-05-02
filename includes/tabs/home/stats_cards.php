<div class="stats-grid-top">
    <div class="stat-card">
        <div class="stat-info">
            <h3><?php echo __('current_balance'); ?></h3>
            <p><?php echo number_format($stats['balance'], 2); ?> <?php echo $stats['currency']; ?></p>
        </div>
        <img src="assets/billing_new.png" class="stat-icon-3d" alt="bal">
    </div>
    
    <!-- Debt Card with Details -->
    <div class="stat-card" style="background: var(--card-bg); border: 1px solid rgba(225, 29, 72, 0.2);">
        <div class="stat-info">
            <h3><?php echo __('debit', 'Debt'); ?></h3>
            <p style="color: #e11d48;"><?php echo number_format($stats['loan_balance'], 2); ?> <?php echo $stats['currency']; ?></p>
            <?php if ($stats['debt']['traffic'] > 0 || $stats['debt']['days'] > 0): ?>
                <div style="font-size: 0.7rem; color: #e11d48; opacity: 0.8; margin-top: 4px;">
                    <?php if ($stats['debt']['traffic'] > 0) echo $stats['debt']['traffic'] . ' MB '; ?>
                    <?php if ($stats['debt']['days'] > 0) echo '+ ' . $stats['debt']['days'] . ' ' . __('days'); ?>
                </div>
            <?php endif; ?>
        </div>
        <img src="assets/billing_new.png" class="stat-icon-3d" alt="debt" style="filter: hue-rotate(300deg);">
    </div>

    <!-- Remaining Time / Uptime -->
    <div class="stat-card">
        <div class="stat-info">
            <h3><?php echo __('remaining_time'); ?></h3>
            <p><?php echo $stats['remaining_days']; ?> <?php echo __('days'); ?></p>
            <?php if ($stats['remaining_uptime'] > 0): ?>
                <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">
                    ⏱ <?php echo $stats['remaining_uptime_fmt']; ?>
                </div>
            <?php endif; ?>
        </div>
        <img src="assets/sessions_new.png" class="stat-icon-3d" alt="days">
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <h3><?php echo __('remaining_data'); ?></h3>
            <p><?php echo $stats['remaining_traffic']; ?></p>
        </div>
        <img src="assets/recharge_new.png" class="stat-icon-3d" alt="data">
    </div>
</div>
