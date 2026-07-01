    <style>
        .session-group { margin-bottom: 12px; }
        .month-header { 
            background: linear-gradient(135deg, var(--primary), #4e82f5);
            color: white; padding: 12px 15px; border-radius: 12px; cursor: pointer;
            display: flex; justify-content: space-between; align-items: center;
            font-weight: bold; position: relative; z-index: 2;
            box-shadow: 0 4px 12px rgba(43, 97, 238, 0.15);
        }
        .day-group { margin: 8px 0 0 10px; border-right: 2px solid var(--glass-border); padding-right: 12px; }
        .day-header {
            background: var(--bg-body); padding: 10px 12px; border-radius: 10px; cursor: pointer;
            display: flex; justify-content: space-between; align-items: center;
            border: 1px solid var(--glass-border); color: var(--text-main); font-size: 0.9rem; font-weight: 600;
        }
        .sessions-list { padding: 5px 0 10px 0; }
        .session-item {
            background: var(--card-bg); border: 1px solid var(--glass-border); border-radius: 10px;
            padding: 10px; margin-top: 8px; display: grid; grid-template-columns: 1fr auto; gap: 8px;
            transition: transform 0.2s;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        .session-item:active { transform: scale(0.98); }
        .usage-badge { background: rgba(43, 97, 238, 0.1); color: var(--primary); padding: 2px 8px; border-radius: 6px; font-size: 0.75rem; }
        .month-usage { font-size: 0.75rem; opacity: 0.9; background: rgba(255,255,255,0.2); padding: 3px 8px; border-radius: 20px; white-space: nowrap; }
        
        @media (max-width: 480px) {
            .month-header { padding: 10px; font-size: 0.9rem; }
            .day-header { font-size: 0.85rem; }
            .session-item { padding: 8px; }
            .usage-badge { font-size: 0.7rem; }
        }

        /* Modern Accordion Logic (CSS Only) */
        .group-content { display: none; }
        .toggle-input { display: none; }
        .toggle-input:checked ~ .group-content { display: block; }
        .chevron { transition: transform 0.3s; font-size: 0.6rem; }
        .toggle-input:checked ~ label .chevron { transform: rotate(180deg); }
    </style>

    <div class="glass-panel">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 25px; border-bottom: 1px solid rgba(0,0,0,0.05); padding-bottom: 15px;">
            <img src="assets/sessions_new.png" style="width: 40px; height: 40px; object-fit: contain;" alt="sessions">
            <h3 style="margin: 0;"><?php echo __('session_history'); ?></h3>
        </div>

        <?php 
        $grouped = getGroupedSessions($user['username']); 
        if (empty($grouped)):
        ?>
            <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                <p><?php echo __('no_sessions_found'); ?></p>
            </div>
        <?php 
        else:
            $m_idx = 0;
            foreach ($grouped as $monthKey => $month): 
                $m_idx++;
        ?>
            <div class="session-group">
                <input type="checkbox" id="m-<?php echo $m_idx; ?>" class="toggle-input" <?php echo $m_idx == 1 ? 'checked' : ''; ?>>
                <label for="m-<?php echo $m_idx; ?>" class="month-header">
                    <span><?php echo $month['label']; ?> <i class="fas fa-chevron-down chevron" style="margin-right: 8px;"></i></span>
                    <span class="month-usage"><?php echo __('total'); ?>: <?php echo formatBytes($month['usage']); ?></span>
                </label>
                
                <div class="group-content">
                    <?php 
                    $d_idx = 0;
                    foreach ($month['days'] as $dayKey => $day): 
                        $d_idx++;
                    ?>
                        <div class="day-group">
                            <input type="checkbox" id="d-<?php echo $m_idx.'-'.$d_idx; ?>" class="toggle-input">
                            <label for="d-<?php echo $m_idx.'-'.$d_idx; ?>" class="day-header">
                                <span style="font-size: 0.9rem;"><?php echo $day['label']; ?> <i class="fas fa-chevron-down chevron" style="margin-right: 5px;"></i></span>
                                <span class="usage-badge"><?php echo formatBytes($day['usage']); ?></span>
                            </label>
                            
                            <div class="group-content sessions-list">
                                <?php foreach ($day['sessions'] as $s): 
                                    $is_active = is_null($s['acctstoptime']);
                                ?>
                                    <div class="session-item">
                                        <div style="flex-grow: 1;">
                                            <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 5px; display: flex; align-items: center; gap: 8px;">
                                                <span><i class="far fa-clock"></i> <?php echo date('H:i', strtotime($s['acctstarttime'])); ?> 
                                                <?php if (!$is_active) echo ' - ' . date('H:i', strtotime($s['acctstoptime'])); ?></span>
                                                
                                                <?php if ($s['acctterminatecause']): ?>
                                                    <span style="font-size: 0.7rem; background: rgba(0,0,0,0.05); padding: 1px 6px; border-radius: 4px;">
                                                        <?php echo htmlspecialchars($s['acctterminatecause']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <div style="font-family: monospace; font-size: 0.8rem; color: var(--primary); display: flex; flex-wrap: wrap; gap: 10px;">
                                                <span title="IP Address"><i class="fas fa-network-wired" style="font-size: 0.7rem; opacity: 0.7;"></i> <?php echo $s['framedipaddress']; ?></span>
                                                <span title="MAC Address" style="color: var(--text-muted);"><i class="fas fa-laptop" style="font-size: 0.7rem; opacity: 0.7;"></i> <?php echo $s['callingstationid']; ?></span>
                                                <?php if ($s['nasipaddress']): ?>
                                                    <span title="NAS IP" style="color: var(--text-muted);"><i class="fas fa-server" style="font-size: 0.7rem; opacity: 0.7;"></i> <?php echo $s['nasipaddress']; ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <div style="text-align: left; display: flex; flex-direction: column; align-items: flex-end; gap: 5px;">
                                            <div style="font-weight: bold; color: var(--text-main); font-size: 0.9rem;">
                                                <?php echo formatBytes($s['acctoutputoctets'] + $s['acctinputoctets']); ?>
                                            </div>
                                            <?php if ($is_active): ?>
                                                <div style="display: flex; align-items: center; gap: 8px;">
                                                    <form method="POST" action="index.php?tab=sessions" onsubmit="return confirm('<?php echo __('confirm_kick', 'Are you sure you want to disconnect this session?'); ?>')">
                                                        <input type="hidden" name="action" value="kick_session">
                                                        <input type="hidden" name="username" value="<?php echo htmlspecialchars($user['username']); ?>">
                                                        <button type="submit" class="btn-modern" style="padding: 2px 8px; font-size: 0.65rem; background: rgba(225, 29, 72, 0.1); color: #e11d48; border: 1px solid rgba(225, 29, 72, 0.2);">
                                                            <i class="fas fa-sign-out-alt"></i> <?php echo __('kick', 'Kick'); ?>
                                                        </button>
                                                    </form>
                                                    <span class="status-pill online" style="font-size: 0.7rem; padding: 2px 6px;"><span class="status-dot pulse"></span><?php echo __('online'); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
