    <div class="login-page-container">
        <div class="login-wrapper">
            <div class="glass-panel login-card">
                <div class="login-logo">
                    <img src="assets/logo_3d.png" alt="SAS Logo">
                </div>
                <h1><?php echo __('login'); ?></h1>
                <p class="subtitle"><?php echo __('login_subtitle'); ?></p>

                <?php if ($error): ?>
                    <div class="error-msg">
                        <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <?php echo csrfField(); ?>
                    <div class="form-group">
                        <label><?php echo __('username_or_phone'); ?></label>
                        <input type="text" name="username" class="form-input" placeholder="username / 09xxxxxxxx" required>
                    </div>
                    <div class="form-group">
                        <label><?php echo __('password'); ?></label>
                        <input type="password" name="password" class="form-input" placeholder="••••••••" required>
                    </div>
                    <button type="submit" class="btn-modern login-btn"><?php echo __('login_button'); ?></button>
                </form>
                
                <p class="ip-info">
                    <?php echo __('current_ip'); ?> <span><?php echo getVisitorIP(); ?></span>
                </p>
            </div>
        </div>
    </div>

<script>
    // Clear alert history when on login page so new login gets fresh alerts
    sessionStorage.removeItem('sas_alert_expiry_shown');
    sessionStorage.removeItem('sas_alert_quota_shown');
    sessionStorage.removeItem('sas_alert_low_data_shown');
</script>
