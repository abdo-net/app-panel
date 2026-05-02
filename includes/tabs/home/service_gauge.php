<div class="adaptive-item gauge-box">
    <div class="glass-panel" style="display: flex; flex-direction: column; align-items: center; text-align: center; position: relative;">
        <div style="width: 100%; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div style="display: flex; flex-direction: column; align-items: <?php echo isRTL() ? 'flex-start' : 'flex-end'; ?>;">
                <h3 style="margin: 0; font-family: 'Cairo'; color: var(--text-main); font-size: 1rem;"><?php echo __('current_package'); ?></h3>
                <span style="color: #6366f1; font-weight: bold; background: rgba(99, 102, 241, 0.1); padding: 3px 12px; border-radius: 8px; font-size: 0.75rem; margin-top: 5px;"><?php echo htmlspecialchars($stats['profile_name']); ?></span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <?php if (isset($stats['status_label'])): ?>
                    <span class="status-pill" style="font-size: 0.75rem; padding: 4px 12px; border: 1px solid <?php echo $stats['status_color']; ?>20; background: <?php echo $stats['status_color']; ?>10; color: <?php echo $stats['status_color']; ?>;">
                       <?php echo $stats['status_label']; ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div style="position: relative; width: 220px; height: 220px; display: flex; align-items: center; justify-content: center; margin-bottom: 20px;">
            <a href="?tab=recharge" style="position: absolute; right: -10px; top: 50%; transform: translateY(-50%); width: 35px; height: 35px; background: var(--card-bg); border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border: 1px solid var(--glass-border); text-decoration: none; font-size: 1.2rem; color: #a855f7; font-weight: bold; z-index: 5; transition: 0.3s;" onmouseover="this.style.transform='translateY(-50%) scale(1.1)'" onmouseout="this.style.transform='translateY(-50%) scale(1)'">
                +
            </a>

            <svg viewBox="0 0 100 100" style="width: 100%; height: 100%; transform: rotate(-90deg);">
                <circle cx="50" cy="50" r="42" fill="none" stroke="rgba(168, 85, 247, 0.05)" stroke-width="12" />
                <circle cx="50" cy="50" r="42" fill="none" stroke="var(--bg-body)" stroke-width="7" />
                <?php for($i=0; $i<24; $i++): ?>
                    <line x1="50" y1="8" x2="50" y2="12" stroke="var(--glass-border)" stroke-width="1" transform="rotate(<?php echo $i * 15; ?> 50 50)" />
                <?php endfor; ?>
                <circle cx="50" cy="50" r="42" fill="none" stroke="url(#imgGradient)" stroke-width="7" 
                        id="traffic-percent-svg"
                        stroke-dasharray="264" 
                        stroke-dashoffset="<?php echo 264 - (264 * $stats['traffic_percent'] / 100); ?>" 
                        stroke-linecap="round"
                        style="transition: stroke-dashoffset 2s ease-in-out; filter: drop-shadow(0 0 5px rgba(168, 85, 247, 0.3));" />
                <defs>
                    <linearGradient id="imgGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#ec4899" />
                        <stop offset="100%" stop-color="#8b5cf6" />
                    </linearGradient>
                </defs>
            </svg>

            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 100%;">
                <div style="font-size: 2.2rem; font-weight: 800; color: var(--text-main); line-height: 1; display: flex; align-items: center; justify-content: center; gap: 5px;">
                    <?php 
                        $rem_parts = explode(' ', $stats['remaining_traffic']);
                        $rem_value = floatval($rem_parts[0]);
                        $rem_unit = isset($rem_parts[1]) ? $rem_parts[1] : 'GiB';
                        
                        // Convert to MB if less than 1 GB
                        if ($rem_unit == 'GiB' || $rem_unit == 'GB') {
                            if ($rem_value < 1 && $rem_value > 0) {
                                $rem_value = round($rem_value * 1024, 0);
                                $display_unit = __('unit_mb', 'MB');
                            } else {
                                $display_unit = __('unit_gb', 'GB');
                            }
                        } elseif ($rem_unit == 'MiB' || $rem_unit == 'MB') {
                            $display_unit = __('unit_mb', 'MB');
                        } elseif ($rem_unit == 'TiB' || $rem_unit == 'TB') {
                            $display_unit = __('unit_tb', 'TB');
                        } else {
                            $display_unit = $rem_unit;
                        }
                        
                        echo '<span data-realtime="remaining_traffic">' . number_format($rem_value, (floor($rem_value) == $rem_value) ? 0 : 2) . '</span>';
                    ?>
                    <span style="font-size: 0.8rem; color: var(--text-muted); margin-top: 10px; font-weight: 700;"><?php echo $display_unit; ?></span>
                </div>
                <div style="margin: 5px 0;"><span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;"><?php echo __('remaining_of'); ?></span></div>
                <div style="font-size: 1rem; font-weight: 700; color: var(--text-main);"><?php echo $stats['total_traffic']; ?></div>
            </div>
        </div>

        <!-- Boxed Footer Grid 2x2 -->
        <div style="width: 100%; display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 20px;">
            <!-- Remaining Time -->
            <div style="background: var(--bg-body); padding: 12px; border-radius: 12px; text-align: <?php echo isRTL() ? 'right' : 'left'; ?>; border: 1px solid var(--glass-border); box-shadow: 0 2px 4px rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: space-between;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                    <small style="color: var(--text-muted); display: block; font-size: 0.7rem; font-weight: 700;"><?php echo __('remaining_time'); ?></small>
                    <img src="assets/sessions_new.png" style="width: 20px; height: 20px; object-fit: contain;">
                </div>
                <strong style="color: var(--text-main); font-size: 0.95rem; margin-top: 5px;">
                    <span data-realtime="remaining_days"><?php echo $stats['remaining_days']; ?></span> <?php echo __('days'); ?>
                </strong>
            </div>

            <!-- Expiration Date -->
            <div style="background: var(--bg-body); padding: 12px; border-radius: 12px; text-align: <?php echo isRTL() ? 'right' : 'left'; ?>; border: 1px solid var(--glass-border); box-shadow: 0 2px 4px rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: space-between;">
                 <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                    <small style="color: #7c3aed; display: block; font-size: 0.7rem; font-weight: 700;"><?php echo __('expiration', 'Expiry'); ?></small>
                     <div style="font-size: 1.2rem;">📅</div> 
                </div>
                <strong style="color: var(--text-main); font-size: 0.95rem; margin-top: 5px;" data-realtime="expiration_date">
                    <?php echo date('Y-m-d', strtotime($stats['expiration'])); ?>
                </strong>
            </div>

            <!-- Remaining Data -->
            <div style="background: var(--bg-body); padding: 12px; border-radius: 12px; text-align: <?php echo isRTL() ? 'right' : 'left'; ?>; border: 1px solid var(--glass-border); box-shadow: 0 2px 4px rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: space-between;">
                 <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                    <small style="color: var(--text-muted); display: block; font-size: 0.7rem; font-weight: 700;"><?php echo __('remaining_data'); ?></small>
                </div>
                <strong style="color: var(--text-main); font-size: 0.95rem; margin-top: 5px;">
                    <?php echo $stats['remaining_traffic']; ?>
                </strong>
            </div>

            <!-- Consumed Data -->
            <div style="background: rgba(236, 72, 153, 0.05); padding: 12px; border-radius: 12px; text-align: <?php echo isRTL() ? 'right' : 'left'; ?>; border: 1px solid rgba(236, 72, 153, 0.1); box-shadow: 0 2px 4px rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: space-between;">
                 <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                    <small style="color: #db2777; display: block; font-size: 0.7rem; font-weight: 700;"><?php echo __('consumed'); ?></small>
                     <img src="assets/dashboard_new.png" style="width: 20px; height: 20px; object-fit: contain;">
                </div>
                <strong style="color: var(--text-main); font-size: 0.95rem; margin-top: 5px;" data-realtime="consumed_traffic">
                    <?php echo $stats['consumed_traffic']; ?>
                </strong>
            </div>
        </div>
    </div>
</div>
