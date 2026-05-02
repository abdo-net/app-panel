<header class="top-bar">
    <h1><?php 
        switch($tab) {
            case 'sessions': echo __('title_sessions'); break;
            case 'invoices': echo __('title_invoices'); break;
            case 'recharge': echo __('title_recharge'); break;
            case 'profiles': echo __('title_profiles'); break;
            case 'activate': echo __('title_activate'); break;
            default: echo __('title_home');
        }
    ?></h1>
    <div class="user-dropdown">
        <div class="user-pill" onclick="toggleDropdown()">
            <div style="display: flex; align-items: center; gap: 8px; margin-left: 10px;">
                <span class="status-dot <?php echo ($stats['online'] ? 'pulse' : ''); ?>" style="width: 8px; height: 8px; background: <?php echo ($stats['online'] ? '#10b981' : '#94a3b8'); ?>; border-radius: 50%;"></span>
                <span style="color: <?php echo ($stats['online'] ? '#10b981' : 'var(--text-main)'); ?>; font-weight: 800; font-size: 0.9rem;">
                    <?php echo htmlspecialchars($user['firstname']); ?>
                </span>
            </div>
            <div class="avatar" style="border: 2px solid <?php echo ($stats['online'] ? '#10b981' : 'transparent'); ?>; padding: 2px;">
                <img src="assets/avatar.png" alt="User" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
            </div>
        </div>
        <div id="userDropdown" class="dropdown-content">
            <div style="padding: 10px 15px; border-bottom: 1px solid var(--glass-border); margin-bottom: 5px;">
                <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0;"><?php echo __('welcome'); ?> 👋</p>
                <p style="font-weight: bold; margin: 0;"><?php echo htmlspecialchars($user['firstname'] . ' ' . $user['lastname']); ?></p>
            </div>
            
            <!-- Theme Toggle -->
            <div style="padding: 8px 15px; border-bottom: 1px solid var(--glass-border); margin-bottom: 5px;">
                <p style="font-size: 0.75rem; color: var(--text-muted); margin: 0 0 8px 0;"><?php echo __('theme', 'Appearance'); ?></p>
                <button onclick="toggleTheme()" id="themeToggle" style="width: 100%; display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; background: var(--bg-body); border: 1px solid var(--glass-border); border-radius: 8px; cursor: pointer; color: var(--text-main); font-family: 'Cairo'; font-size: 0.85rem;">
                    <span id="themeText">الوضع الليلي</span>
                    <span id="themeIcon">🌙</span>
                </button>
            </div>
            
            <div style="padding: 8px 15px; border-bottom: 1px solid var(--glass-border); margin-bottom: 5px;">
                <p style="font-size: 0.75rem; color: var(--text-muted); margin: 0 0 8px 0;"><?php echo __('language'); ?></p>
                <div style="display: flex; gap: 8px;">
                    <a href="?lang=ar&tab=<?php echo $tab; ?>" 
                       style="flex: 1; padding: 6px 10px; border-radius: 8px; text-align: center; font-size: 0.8rem; text-decoration: none; <?php echo getCurrentLang() === 'ar' ? 'background: var(--primary); color: white;' : 'background: var(--bg-body); border: 1px solid var(--glass-border); color: var(--text-main);'; ?>">
                        العربية
                    </a>
                    <a href="?lang=en&tab=<?php echo $tab; ?>" 
                       style="flex: 1; padding: 6px 10px; border-radius: 8px; text-align: center; font-size: 0.8rem; text-decoration: none; <?php echo getCurrentLang() === 'en' ? 'background: var(--primary); color: white;' : 'background: var(--bg-body); border: 1px solid var(--glass-border); color: var(--text-main);'; ?>">
                        English
                    </a>
                </div>
            </div>
            
            <?php if (!empty($linked_accounts)): ?>
            <div style="padding: 8px 15px; border-bottom: 1px solid var(--glass-border); margin-bottom: 5px; background: rgba(67, 97, 238, 0.03);">
                <p style="font-size: 0.75rem; font-weight: 700; color: var(--primary); margin: 0 0 10px 0; font-family: 'Cairo';"><?php echo __('linked_accounts'); ?></p>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <?php foreach ($linked_accounts as $la): ?>
                    <button type="button" onclick="openSwitchModal('<?php echo htmlspecialchars($la['username']); ?>', '<?php echo htmlspecialchars($la['firstname']); ?>')" 
                            style="width: 100%; border: 1px solid var(--glass-border); background: var(--bg-body); padding: 8px 12px; border-radius: 12px; cursor: pointer; display: flex; align-items: center; gap: 10px; color: var(--text-main); font-family: 'Cairo'; transition: 0.2s;">
                        <div class="avatar" style="width: 28px; height: 28px; font-size: 0.75rem; min-width: 28px; background: linear-gradient(135deg, var(--primary), var(--primary-light));"><?php echo strtoupper(substr($la['username'], 0, 1)); ?></div>
                        <div style="text-align: <?php echo isRTL() ? 'right' : 'left'; ?>; overflow: hidden; flex: 1;">
                            <span style="font-size: 0.8rem; font-weight: 800; display: block; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo htmlspecialchars($la['firstname']); ?></span>
                            <span style="font-size: 0.65rem; color: var(--text-muted); font-family: monospace;"><?php echo htmlspecialchars($la['username']); ?></span>
                        </div>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <a href="?tab=settings">
                <img src="assets/dashboard_new.png" style="width: 18px;">
                <?php echo __('account_settings'); ?>
            </a>
            
            <a href="javascript:void(0)" onclick="showPushPopup()" style="gap: 12px; padding: 10px 15px; border-bottom: 1px solid var(--glass-border); border-radius: 0;">
                <img src="assets/bell_3d.png" style="width: 24px; height: 24px; object-fit: contain;" alt="">
                <span><?php echo __('enable_notifications'); ?></span>
            </a>
            
            <a href="javascript:void(0)" onclick="showManageDevices()" style="gap: 12px; padding: 10px 15px;">
                <img src="assets/data_3d.png" style="width: 24px; height: 24px; object-fit: contain;" alt="">
                <span><?php echo __('manage_devices'); ?></span>
            </a>
            
            <a href="?logout=1" class="danger">
                <img src="assets/dashboard_new.png" style="width: 18px; filter: grayscale(1) opacity(0.5);">
                <?php echo __('logout'); ?>
            </a>
        </div>
    </div>
    
    <script>
        function toggleDropdown() {
            document.getElementById("userDropdown").classList.toggle("show");
        }
        
        function toggleTheme() {
            document.documentElement.classList.toggle('dark-mode');
            var isDark = document.documentElement.classList.contains('dark-mode');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
            updateThemeUI();
        }

        function updateThemeUI() {
            var isDark = document.documentElement.classList.contains('dark-mode');
            var text = document.getElementById('themeText');
            var icon = document.getElementById('themeIcon');
            var lang = "<?php echo getCurrentLang(); ?>";
            var manualTheme = localStorage.getItem('theme');
            
            if (isDark) {
                text.innerText = lang === 'ar' ? 'الوضع النهاري' : 'Light Mode';
                icon.innerText = '☀️';
            } else {
                text.innerText = lang === 'ar' ? 'الوضع الليلي' : 'Dark Mode';
                icon.innerText = '🌙';
            }

            // Sync text reflecting if it's automatic or manual
            if (!manualTheme) {
                // Could add " (Auto)" if needed, but keeping it simple as per request
            }
        }

        document.addEventListener('DOMContentLoaded', updateThemeUI);

        // Close dropdown if clicked outside
        window.onclick = function(event) {
            if (!event.target.closest('.user-dropdown')) {
                var dropdowns = document.getElementsByClassName("dropdown-content");
                for (var i = 0; i < dropdowns.length; i++) {
                    var openDropdown = dropdowns[i];
                    if (openDropdown.classList.contains('show')) {
                        openDropdown.classList.remove('show');
                    }
                }
            }
            if (event.target.classList.contains('modal-overlay')) {
                event.target.style.display = 'none';
            }
        }

        function openSwitchModal(username, name) {
            document.getElementById('target_username_display').innerText = name;
            document.getElementById('target_username_input').value = username;
            document.getElementById('switchModal').style.display = 'flex';
            document.getElementById('userDropdown').classList.remove('show');
        }
        function closeSwitchModal() {
            document.getElementById('switchModal').style.display = 'none';
        }
    </script>
</header>
