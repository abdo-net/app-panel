<?php if ($tab == 'recharge'): ?>
    <div class="login-wrapper">
        <div class="glass-panel" style="text-align: center;">
            <img src="assets/recharge_new.png" style="width: 120px; margin-bottom: 20px;" alt="rec">
            <h2><?php echo __('title_recharge'); ?></h2>
            <p style="color: var(--text-muted); margin-bottom: 30px;"><?php echo __('recharge_inst'); ?></p>

            <?php if ($recharge_msg): ?>
                <div style="padding: 15px; border-radius: 12px; margin-bottom: 20px; background: <?php echo $recharge_msg['status'] == 'success' ? 'rgba(40, 167, 69, 0.1)' : 'rgba(247, 37, 133, 0.1)'; ?>; color: <?php echo $recharge_msg['status'] == 'success' ? '#28a745' : '#f72585'; ?>;">
                    <?php echo $recharge_msg['message']; ?>
                </div>
            <?php endif; ?>

            <form action="?tab=recharge" id="rechargeForm" method="POST">
                <input type="hidden" name="action" value="recharge">
                <?php echo csrfField(); ?>
                <div style="text-align: right; position: relative;">
                    <label style="font-weight: 700; font-size: 0.9rem;"><?php echo __('recharge_pin'); ?></label>
                    <div style="position: relative; display: flex; gap: 10px; align-items: center; margin-top: 5px;">
                        <input type="text" id="voucher_pin" name="pin" class="form-input" placeholder="0000-0000-0000" required style="flex: 1; margin: 0;">
                        <button type="button" onclick="startScanner()" class="btn-modern" style="padding: 10px; width: 50px; height: 50px; flex-shrink: 0; background: rgba(67, 97, 238, 0.05); color: #4361ee; border: 1px solid rgba(67, 97, 238, 0.1);">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect><line x1="7" y1="7" x2="7.01" y2="7"></line><line x1="17" y1="7" x2="17.01" y2="7"></line><line x1="17" y1="17" x2="17.01" y2="17"></line><line x1="7" y1="17" x2="7.01" y2="17"></line></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn-modern" style="width: 100%; margin-top: 30px; justify-content: center;"><?php echo __('recharge_now'); ?></button>
            </form>
        </div>
    </div>

    <!-- QR Scanner Modal -->
    <div id="qrModal" class="modal-overlay" style="display: none; z-index: 2000;">
        <div class="modal-content" style="max-width: 500px; padding: 20px;">
            <button class="modal-close" onclick="stopScanner()">&times;</button>
            <h3 style="text-align: center; margin-bottom: 20px; font-family: 'Cairo';"><?php echo __('scan_voucher', 'Scan Voucher'); ?></h3>
            <div id="reader" style="width: 100%; border-radius: 12px; overflow: hidden; background: #000;"></div>
            
            <div style="margin-top: 20px; text-align: center; border-top: 1px solid #eee; padding-top: 20px;">
                <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 15px;"><?php echo __('scanner_hint', 'Point camera at the QR code'); ?></p>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <button type="button" onclick="document.getElementById('qr-file').click()" class="btn-modern" style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; justify-content: center;">
                        🖼️ <?php echo __('choose_image', 'Choose or Take Image'); ?>
                    </button>
                    <input type="file" id="qr-file" accept="image/*" style="display: none;" onchange="scanFile(this)">
                </div>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/html5-qrcode"></script>
    <script>
    let html5QrCode;

    function startScanner() {
        document.getElementById('qrModal').style.display = 'flex';
        
        // Wait a small moment to ensure DOM is ready and modal is visible
        setTimeout(() => {
            if (html5QrCode && html5QrCode.isScanning) {
                html5QrCode.stop().then(() => startScannerAction());
            } else {
                startScannerAction();
            }
        }, 300);
    }

    function startScannerAction() {
        html5QrCode = new Html5Qrcode("reader");
        const config = { fps: 10, qrbox: { width: 250, height: 250 } };

        html5QrCode.start(
            { facingMode: "environment" }, 
            config, 
            (decodedText) => {
                handleScanSuccess(decodedText);
            },
            (errorMessage) => {
                // Scanning...
            }
        ).catch((err) => {
            console.error("Scanner error:", err);
            // Don't alert here immediately, user can still use file upload
            document.getElementById('reader').innerHTML = '<div style="padding: 20px; color: #666; font-size: 0.9rem;">تعذر فتح الكاميرا المباشرة في التطبيق. يرجى استخدام زر "اختيار صورة" بالأسفل لتصوير الكود أو اختياره من الاستوديو.</div>';
        });
    }

    function scanFile(input) {
        if (!input.files || input.files.length === 0) return;
        
        const file = input.files[0];
        if (!html5QrCode) html5QrCode = new Html5Qrcode("reader");
        
        html5QrCode.scanFile(file, true)
            .then(decodedText => {
                handleScanSuccess(decodedText);
            })
            .catch(err => {
                alert("لم يتم العثور على كود QR في الصورة. يرجى محاولة تصوير الكود بشكل أوضح.");
            });
    }

    function handleScanSuccess(decodedText) {
        document.getElementById('voucher_pin').value = decodedText;
        stopScanner();
        setTimeout(() => {
            document.getElementById('rechargeForm').submit();
        }, 500);
    }

    function stopScanner() {
        document.getElementById('qrModal').style.display = 'none';
        if (html5QrCode) {
            if (html5QrCode.isScanning) {
                html5QrCode.stop().then(() => {
                    html5QrCode.clear();
                });
            } else {
                html5QrCode.clear();
            }
        }
    }
    </script>
<?php endif; ?>
