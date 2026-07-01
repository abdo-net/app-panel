<!-- Sidebar -->
<aside class="sidebar">
    <div class="logo-area">
        <img src="assets/logo_3d.png" style="width: 45px; height: 45px; object-fit: contain; filter: drop-shadow(0 5px 10px rgba(0,0,0,0.1));" alt="Logo">
        <h2><?php echo __('app_name'); ?></h2>
    </div>
    
    <ul class="nav-menu">
        <li class="nav-item">
            <a href="?tab=home" class="nav-link <?php echo $tab == 'home' ? 'active' : ''; ?>">
                <img src="assets/dashboard_new.png" alt="home">
                <span><?php echo __('nav_home'); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?tab=sessions" class="nav-link <?php echo $tab == 'sessions' ? 'active' : ''; ?>">
                <img src="assets/sessions_new.png" alt="sessions">
                <span><?php echo __('nav_sessions'); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?tab=invoices" class="nav-link <?php echo $tab == 'invoices' ? 'active' : ''; ?>">
                <img src="assets/billing_new.png" alt="billing">
                <span><?php echo __('nav_invoices'); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?tab=recharge" class="nav-link <?php echo $tab == 'recharge' ? 'active' : ''; ?>">
                <img src="assets/recharge_new.png" alt="recharge">
                <span><?php echo __('nav_recharge'); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?tab=profiles" class="nav-link <?php echo $tab == 'profiles' ? 'active' : ''; ?>">
                <img src="assets/profiles_new.png" alt="profiles">
                <span><?php echo __('nav_profiles'); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?tab=activate" class="nav-link <?php echo $tab == 'activate' ? 'active' : ''; ?>">
                <img src="assets/profiles_new.png" alt="activate">
                <span><?php echo __('activate_service'); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?tab=settings" class="nav-link <?php echo $tab == 'settings' ? 'active' : ''; ?>">
                <img src="assets/settings_3d.png" alt="settings">
                <span><?php echo __('nav_settings'); ?></span>
            </a>
        </li>
    </ul>

    <div style="margin-top: auto;">
        <a href="?logout=1" class="nav-link" style="color: var(--danger);">
            <span style="margin-right: 39px;"><?php echo __('logout'); ?></span>
        </a>
    </div>
</aside>
