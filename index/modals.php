<?php if ($user && $stats): ?>
<!-- Push Notification Prompt Modal -->
<div id="pushPrompt" class="modal-overlay centered-modal" style="display: none; z-index: 9999;">
    <div class="modal-content" style="max-width: 400px; text-align: center; border-radius: 24px;">
        <div style="width: 60px; height: 60px; background: rgba(67, 97, 238, 0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
            <span style="font-size: 2rem;">🔔</span>
        </div>
        <h3 style="font-family: 'Cairo'; margin-bottom: 10px;"><?php echo __('enable_notifications', 'التنبيهات المباشرة'); ?></h3>
        <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 25px;">هل تود استقبال تنبيهات فورية على هاتفك عند اقتراب انتهاء باقتك أو رصيدك حتى والموقع مغلق؟</p>
        
        <div style="display: flex; gap: 10px;">
            <button onclick="dismissPushPrompt()" class="btn-modern" style="flex: 1; background: rgba(0,0,0,0.05); color: var(--text-main);"><?php echo __('cancel', 'لاحقاً'); ?></button>
            <button onclick="subscribeUser()" class="btn-modern" style="flex: 1;"><?php echo __('yes', 'نعم، فعل التنبيهات'); ?></button>
        </div>
        <div id="pushError" style="margin-top: 15px; color: #ef4444; font-size: 0.8rem; display: none;"></div>
    </div>
</div>

<!-- Account Switch Modal -->
<div id="switchModal" class="modal-overlay centered-modal" style="display: none; z-index: 10001;">
    <div class="modal-content" style="max-width: 400px; border-radius: 24px;">
        <button class="modal-close" onclick="closeSwitchModal()">&times;</button>
        <div style="text-align: center; margin-bottom: 20px;">
            <div style="width: 60px; height: 60px; background: rgba(67, 97, 238, 0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <img src="assets/dashboard_new.png" style="width: 30px; height: 30px;">
            </div>
            <h3 style="font-family: 'Cairo'; margin: 0;"><?php echo __('switch_account_confirm'); ?></h3>
            <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 5px;">
                <?php echo __('switch_account'); ?>: <span id="target_username_display" style="font-weight: 800; color: var(--primary);"></span>
            </p>
        </div>

        <form action="index.php" method="POST">
            <input type="hidden" name="action" value="switch_account">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="target_username" id="target_username_input" value="">
            
            <div class="form-group" style="margin-bottom: 20px;">
                <label style="font-family: 'Cairo'; font-size: 0.85rem; margin-bottom: 8px; display: block;"><?php echo __('enter_target_password'); ?></label>
                <input type="password" name="target_password" required class="form-control" style="text-align: center; letter-spacing: 5px;" placeholder="••••••••">
            </div>

            <div style="display: flex; gap: 10px;">
                <button type="button" onclick="closeSwitchModal()" class="btn-modern" style="flex: 1; background: rgba(0,0,0,0.05); color: var(--text-main);"><?php echo __('cancel'); ?></button>
                <button type="submit" class="btn-modern" style="flex: 1;"><?php echo __('confirm'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Manage Devices Modal -->
<div id="manageDevicesModal" class="modal-overlay centered-modal" style="display: none; z-index: 10000;">
    <div class="modal-content" style="max-width: 500px;">
        <button class="modal-close" onclick="closeManageDevices()">&times;</button>
        <div style="text-align: center; margin-bottom: 25px;">
            <img src="assets/data_3d.png" style="width: 60px; height: 60px; object-fit: contain; margin-bottom: 10px;">
            <h2 style="font-family: 'Cairo'; margin: 0;"><?php echo __('manage_devices', 'إدارة الأجهزة المسجلة'); ?></h2>
        </div>
        
        <div id="devicesList" style="display: flex; flex-direction: column; gap: 12px; margin-bottom: 20px; max-height: 350px; overflow-y: auto; padding: 5px;">
            <div style="text-align: center; padding: 20px; color: var(--text-muted);"><?php echo __('loading', 'جاري التحميل...'); ?></div>
        </div>
    </div>
</div>
<!-- Generic Success Modal -->
<div id="successModal" class="modal-overlay centered-modal" style="display: none; z-index: 10005;">
    <div class="modal-content" style="max-width: 400px; text-align: center; border-radius: 24px; padding: 30px;">
        <div style="width: 70px; height: 70px; background: rgba(16, 185, 129, 0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px;">
            <span style="font-size: 2.5rem;">✅</span>
        </div>
        <h3 id="successModalTitle" style="font-family: 'Cairo'; margin-bottom: 10px; font-weight: 800; color: var(--text-main);"><?php echo __('operation_success', 'تمت العملية بنجاح'); ?></h3>
        <p id="successModalMessage" style="font-size: 1rem; color: var(--text-muted); margin-bottom: 25px; line-height: 1.5;"></p>
        
        <button onclick="closeSuccessModal()" class="btn-modern" style="width: 100%; background: var(--primary); color: white; justify-content: center; padding: 12px; font-size: 1rem;"><?php echo __('ok', 'موافق'); ?></button>
    </div>
</div>

<?php endif; ?>
