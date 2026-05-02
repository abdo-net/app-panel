<?php if ($tab == 'settings'): ?>


    <div class="settings-container fade-in-up">
        <div class="settings-grid">
            <!-- Right Column: Profile & Quick Stats (RTL: Starts on Right) -->
            <div class="settings-sidebar">
                <!-- Profile Card -->
                <div class="glass-panel profile-card-large mb-4">
                    <div class="profile-header-bg"></div>
                    <div class="profile-avatar-wrapper">
                        <div class="avatar-large premium-avatar-box">
                            <img src="assets/subscriber_avatar.svg" alt="Profile" style="width: 100%; height: 100%; border-radius: 50%;">
                        </div>
                        <div class="online-badge pulse"></div>
                    </div>
                    <div class="profile-info-center">
                        <h2 class="user-name-large"><?php echo htmlspecialchars($user['firstname'] . ' ' . $user['lastname']); ?></h2>
                        <span class="user-role-pill"><?php echo __('subscriber'); ?></span>
                    </div>
                    
                    <div class="profile-stats-grid">
                        <div class="stat-box">
                            <span class="stat-icon">🆔</span>
                            <span class="stat-value">#<?php echo htmlspecialchars($stats['contract_id']); ?></span>
                            <span class="stat-label"><?php echo __('contract_id'); ?></span>
                        </div>
                        <div class="stat-box">
                            <span class="stat-icon">📡</span>
                            <span class="stat-value" style="color: <?php echo $stats['status_color']; ?>"><?php echo $stats['status_label']; ?></span>
                            <span class="stat-label"><?php echo __('status'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Info Card -->
                <div class="glass-panel info-note-card">
                    <div class="card-header-small">
                        <h3>💡 <?php echo __('note'); ?></h3>
                    </div>
                    <p class="note-text"><?php echo __('password_note'); ?></p>
                </div>
            </div>

            <!-- Left Column: Settings Form -->
            <div class="settings-main">
                <form method="POST" class="modern-form">
                    <input type="hidden" name="action" value="update_profile">
                    <?php echo csrfField(); ?>

                    <!-- Header -->
                    <div class="settings-header-block mb-4">
                        <div>
                            <h2 class="page-title"><?php echo __('title_settings'); ?></h2>
                            <p class="page-subtitle"><?php echo __('settings_subtitle'); ?></p>
                        </div>
                        <?php if ($profile_msg): ?>
                            <div class="toast-inline <?php echo $profile_msg['status']; ?>">
                                <?php echo $profile_msg['status'] == 'success' ? '✅' : '⚠️'; ?> <?php echo $profile_msg['message']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- 1. Personal Information Card -->
                    <div class="glass-panel mb-4">
                        <div class="section-title-wrapper">
                            <div class="section-icon-box"><i class="fas fa-user-edit"></i></div>
                            <h3 class="section-title-text"><?php echo __('personal_info'); ?></h3>
                        </div>
                        
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="input-label">👤 <?php echo __('full_name'); ?></label>
                                <input type="text" class="form-input readonly-style" value="<?php echo htmlspecialchars($stats['fullname']); ?>" readonly>
                            </div>
                            <div class="form-group">
                                <label class="input-label">📧 <?php echo __('email'); ?></label>
                                <input type="text" name="email" class="form-input" value="<?php echo htmlspecialchars($stats['email']); ?>" placeholder="example@mail.com">
                            </div>
                            <div class="form-group">
                                <label class="input-label">📱 <?php echo __('phone'); ?></label>
                                <input type="text" name="phone" class="form-input" value="<?php echo htmlspecialchars($stats['phone']); ?>" placeholder="09xxxxxxxx">
                            </div>
                            <div class="form-group">
                                <label class="input-label">🏢 <?php echo __('company'); ?></label>
                                <input type="text" name="company" class="form-input" value="<?php echo htmlspecialchars($stats['company']); ?>" placeholder="Company Name">
                            </div>
                        </div>
                        <div class="form-group mt-3">
                            <label class="input-label">📍 <?php echo __('address'); ?></label>
                            <input type="text" name="address" class="form-input" value="<?php echo htmlspecialchars($stats['address']); ?>" placeholder="Full Address">
                        </div>
                    </div>

                    <!-- 2. Preferences & Notifications (The "Smart" Section) -->
                    <div class="glass-panel mb-4 highlight-border">
                        <div class="section-title-wrapper">
                            <div class="section-icon-box pulse-slow"><i class="fas fa-bell"></i></div>
                            <h3 class="section-title-text">التفضيلات والتنبيهات</h3>
                        </div>

                        <div class="preferences-grid">
                            <!-- Notification Control -->
                            <div class="pref-card" id="push-pref-card">
                                <div class="pref-icon-large"><i class="fas fa-comment-alt"></i></div>
                                <div class="pref-content">
                                    <h4>إشعارات النظام</h4>
                                    <p id="push-permission-status" class="status-text">جاري التحقق...</p>
                                </div>
                                <div class="pref-actions">
                                    <label class="switch-modern big-switch">
                                        <input type="checkbox" id="push-global-toggle" onchange="togglePushService(this)">
                                        <span class="slider-modern"></span>
                                    </label>
                                    <button type="button" onclick="testPushNotification()" class="btn-text-action" title="إرسال تجربة">
                                        <i class="fas fa-paper-plane"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- Auto Renew Control -->
                            <div class="pref-card">
                                <div class="pref-icon-large"><i class="fas fa-sync-alt"></i></div>
                                <div class="pref-content">
                                    <h4><?php echo __('auto_renew'); ?></h4>
                                    <p><?php echo __('auto_renew_desc'); ?></p>
                                </div>
                                <div class="pref-actions">
                                    <input type="hidden" name="auto_renew" value="0">
                                    <label class="switch-modern big-switch">
                                        <input type="checkbox" name="auto_renew" value="1" <?php echo $stats['auto_renew'] ? 'checked' : ''; ?>>
                                        <span class="slider-modern"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Security Section -->
                    <div class="glass-panel mb-4">
                        <div class="section-title-wrapper">
                            <div class="section-icon-box"><i class="fas fa-shield-alt"></i></div>
                            <h3 class="section-title-text"><?php echo __('security'); ?></h3>
                        </div>
                        <div class="security-row">
                            <div class="form-group flex-grow-1">
                                <?php 
                                require_once __DIR__ . '/../../panel/includes/user_modules/password_store.php';
                                $stored_pass = PortalPasswordStore::get($user['username']);
                                $real_pass = $stored_pass ? $stored_pass['password'] : '';
                                ?>
                                
                                <div class="premium-password-group">
                                    <div class="premium-pass-label-area">
                                        <div class="lock-icon" style="opacity: 0.8;"><i class="fas fa-lock-open"></i> 🔓</div>
                                        <span><?php echo __('change_password'); ?></span>
                                    </div>
                                    <div class="premium-input-wrapper">
                                        <input type="password" name="password" id="settings_pass" class="premium-pass-input" 
                                               placeholder="<?php echo __('leave_blank_to_keep'); ?>" 
                                               value="<?php echo htmlspecialchars($real_pass); ?>">
                                        <button type="button" onclick="toggleSettingsPass()" class="premium-pass-toggle">
                                            <i class="fas fa-eye" id="eye_icon_class"></i>
                                            <span style="font-size: 1rem; margin-right: 5px;">👁️</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Action -->
                    <div class="form-footer">
                        <button type="submit" class="btn-save-changes">
                            <span class="btn-content">
                                <i class="fas fa-save"></i>
                                <?php echo __('save_changes'); ?>
                            </span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <script>
    function toggleSettingsPass() {
        const passInput = document.getElementById('settings_pass');
        const eyeIcon = document.getElementById('eye_icon_class');
        if (passInput.type === 'password') {
            passInput.type = 'text';
            eyeIcon.classList.remove('fa-eye');
            eyeIcon.classList.add('fa-eye-slash');
        } else {
            passInput.type = 'password';
            eyeIcon.classList.remove('fa-eye-slash');
            eyeIcon.classList.add('fa-eye');
        }
    }
    </script>
<?php endif; ?>
