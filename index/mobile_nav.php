<!-- Mobile Nav (Floating Island) -->
<nav class="mobile-nav">
    <a href="?tab=home" class="mobile-nav-item <?php echo $tab == 'home' ? 'active' : ''; ?>">
        <img src="assets/dashboard_new.png" alt="home">
        <span><?php echo __('nav_home'); ?></span>
    </a>
    <a href="?tab=profiles" class="mobile-nav-item <?php echo $tab == 'profiles' ? 'active' : ''; ?>">
        <img src="assets/profiles_new.png" alt="profiles">
        <span><?php echo __('nav_profiles'); ?></span>
    </a>
    <a href="?tab=recharge" class="mobile-nav-item <?php echo $tab == 'recharge' ? 'active' : ''; ?>">
        <img src="assets/recharge_new.png" alt="recharge">
        <span><?php echo __('nav_recharge'); ?></span>
    </a>
    <a href="?tab=invoices" class="mobile-nav-item <?php echo $tab == 'invoices' ? 'active' : ''; ?>">
        <img src="assets/billing_new.png" alt="billing">
        <span><?php echo __('nav_invoices'); ?></span>
    </a>
</nav>
