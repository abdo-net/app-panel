<?php if ($tab == 'invoices'): ?>
    <?php 
        // SECURITY: Whitelist sub-tabs
        $allowed_subs = ['invoices', 'receipts', 'journal'];
        $sub = (isset($_GET['sub']) && in_array($_GET['sub'], $allowed_subs, true)) ? $_GET['sub'] : 'invoices';
        $invoices = getUserInvoices($user['id']);
        $receipts = getUserReceipts($user['id']);
        $journal = getUserJournal($user['id']);
    ?>
    
    <!-- Sub-tabs -->
    <div style="display: flex; gap: 10px; margin-bottom: 20px;">
        <a href="?tab=invoices&sub=invoices" class="btn-modern" style="<?php echo $sub == 'invoices' ? 'background: #6366f1; color: white;' : 'background: rgba(99,102,241,0.1); color: #6366f1;'; ?> padding: 10px 20px; font-size: 0.85rem;"><?php echo __('invoices'); ?></a>
        <a href="?tab=invoices&sub=receipts" class="btn-modern" style="<?php echo $sub == 'receipts' ? 'background: #6366f1; color: white;' : 'background: rgba(99,102,241,0.1); color: #6366f1;'; ?> padding: 10px 20px; font-size: 0.85rem;"><?php echo __('receipts'); ?></a>
        <a href="?tab=invoices&sub=journal" class="btn-modern" style="<?php echo $sub == 'journal' ? 'background: #6366f1; color: white;' : 'background: rgba(99,102,241,0.1); color: #6366f1;'; ?> padding: 10px 20px; font-size: 0.85rem;"><?php echo __('journal'); ?></a>
    </div>

    <style>
        .tree-group { margin-bottom: 15px; }
        .year-header { 
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white; padding: 15px 20px; border-radius: 16px; cursor: pointer;
            display: flex; justify-content: space-between; align-items: center;
            font-weight: bold; position: relative; z-index: 2;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.2);
        }
        .month-group { margin: 10px 15px 0 0; border-right: 2px solid var(--glass-border); padding-right: 15px; }
        .month-header {
            background: var(--card-bg); padding: 12px 15px; border-radius: 12px; cursor: pointer;
            display: flex; justify-content: space-between; align-items: center;
            border: 1px solid var(--glass-border); color: var(--text-main); font-size: 0.95rem; font-weight: 600;
            margin-bottom: 8px;
        }
        .stats-pill { font-size: 0.7rem; padding: 4px 10px; border-radius: 20px; white-space: nowrap; display: flex; gap: 8px; align-items: center; }
        .stats-pill.in { background: rgba(16, 185, 129, 0.2); color: #10b981; }
        .stats-pill.out { background: rgba(239, 68, 68, 0.2); color: #ef4444; }
        .stats-pill.count { background: rgba(255, 255, 255, 0.2); color: white; }
        .month-header .stats-pill.count { background: rgba(0, 0, 0, 0.05); color: var(--text-muted); }
        
        .items-list { padding: 5px 0 15px 0; }
        .financial-item {
            background: var(--card-bg); border: 1px solid var(--glass-border); border-radius: 12px;
            padding: 12px 15px; margin-top: 10px; display: grid; grid-template-columns: 1fr auto; gap: 10px;
            transition: all 0.2s;
        }
        .financial-item:hover { transform: translateY(-2px); box-shadow: var(--shadow-sm); }
        
        .toggle-input { display: none; }
        .group-content { display: none; }
        .toggle-input:checked ~ .group-content { display: block; }
        .chevron { transition: transform 0.3s; font-size: 0.7rem; }
        .toggle-input:checked ~ label .chevron { transform: rotate(180deg); }

        @media (max-width: 768px) {
            .year-header { padding: 12px 15px; font-size: 0.9rem; }
            .month-header { font-size: 0.85rem; padding: 10px; }
            .stats-pill { font-size: 0.65rem; padding: 2px 8px; }
            .year-header .stats-pill { display: none; } /* Hide stats on year header for mobile to save space */
            .year-header .stats-pill.count { display: flex; }
        }
    </style>

    <div class="glass-panel">
        <h3 style="margin-bottom: 25px; display: flex; align-items: center; gap: 12px;">
            <img src="assets/billing_new.png" style="width: 35px; height: 35px; object-fit: contain;" alt="billing">
            <?php 
                if ($sub == 'invoices') echo __('title_invoices');
                elseif ($sub == 'receipts') echo __('title_receipts');
                else echo __('title_journal');
            ?>
        </h3>

        <?php 
        $raw_data = ($sub == 'invoices') ? $invoices : (($sub == 'receipts') ? $receipts : $journal);
        $grouped = getGroupedFinancialData($raw_data, $sub);
        
        if (empty($grouped)):
        ?>
            <div style="text-align: center; padding: 50px 20px; color: var(--text-muted);">
                <i class="fas fa-history" style="font-size: 3rem; opacity: 0.2; margin-bottom: 15px; display: block;"></i>
                <p><?php echo __('no_transactions', 'No records found'); ?></p>
            </div>
        <?php 
        else:
            $y_idx = 0;
            foreach ($grouped as $year => $yearData): 
                $y_idx++;
        ?>
            <div class="tree-group">
                <input type="checkbox" id="y-<?php echo $y_idx; ?>" class="toggle-input" <?php echo $y_idx == 1 ? 'checked' : ''; ?>>
                <label for="y-<?php echo $y_idx; ?>" class="year-header">
                    <span><i class="fas fa-calendar-alt" style="margin-left: 8px;"></i> <?php echo $year; ?> <i class="fas fa-chevron-down chevron" style="margin-right: 10px;"></i></span>
                    <div style="display: flex; gap: 8px;">
                        <span class="stats-pill count"><?php echo $yearData['count']; ?> 📄</span>
                        <span class="stats-pill in">+<?php echo number_format($yearData['total_in'], 2); ?></span>
                        <span class="stats-pill out">-<?php echo number_format($yearData['total_out'], 2); ?></span>
                    </div>
                </label>
                
                <div class="group-content">
                    <?php 
                    $m_idx = 0;
                    foreach ($yearData['months'] as $monthNum => $month): 
                        $m_idx++;
                    ?>
                        <div class="month-group">
                            <input type="checkbox" id="m-<?php echo $y_idx.'-'.$m_idx; ?>" class="toggle-input" <?php echo ($y_idx == 1 && $m_idx == 1) ? 'checked' : ''; ?>>
                            <label for="m-<?php echo $y_idx.'-'.$m_idx; ?>" class="month-header">
                                <span><?php echo $month['label']; ?> <i class="fas fa-chevron-down chevron" style="margin-right: 8px;"></i></span>
                                <div style="display: flex; gap: 5px;">
                                    <span class="stats-pill count"><?php echo $month['count']; ?></span>
                                    <span class="stats-pill in">+<?php echo number_format($month['total_in'], 2); ?></span>
                                    <span class="stats-pill out">-<?php echo number_format($month['total_out'], 2); ?></span>
                                </div>
                            </label>
                            
                            <div class="group-content items-list">
                                <?php foreach ($month['items'] as $item): 
                                    $color = $item['is_in'] ? '#10b981' : '#ef4444';
                                    $sign = $item['is_in'] ? '+' : '-';
                                ?>
                                    <div class="financial-item">
                                        <div>
                                            <div style="font-weight: 700; color: var(--text-main); margin-bottom: 4px;">
                                                <?php 
                                                    if ($sub == 'invoices') echo '#' . htmlspecialchars($item['invoice_number']);
                                                    elseif ($sub == 'receipts') echo '#' . htmlspecialchars($item['receipt_number']);
                                                    else echo $item['is_in'] ? __('credit') : __('debit');
                                                ?>
                                            </div>
                                            <div style="font-size: 0.85rem; color: var(--text-muted);">
                                                <?php echo htmlspecialchars($item['description'] ?? $item['comment'] ?? ''); ?>
                                            </div>
                                            <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 5px; display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                                                <span><i class="far fa-clock"></i> <?php echo date('Y-m-d H:i', strtotime($item['created_at'])); ?></span>
                                                
                                                <?php if (!empty($item['manager_name'])): ?>
                                                    <span style="background: rgba(67, 97, 238, 0.05); color: var(--primary); padding: 2px 8px; border-radius: 6px; font-weight: 600;">
                                                        <i class="fas fa-user-tie" style="font-size: 0.7rem; margin-left: 4px;"></i>
                                                        <?php echo htmlspecialchars($item['manager_name']); ?>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if (!empty($item['card_creator'])): ?>
                                                    <span style="background: rgba(16, 185, 129, 0.05); color: #10b981; padding: 2px 8px; border-radius: 6px; font-weight: 600;">
                                                        <i class="fas fa-print" style="font-size: 0.7rem; margin-left: 4px;"></i>
                                                        المنشئ: <?php echo htmlspecialchars($item['card_creator']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div style="text-align: left; display: flex; flex-direction: column; align-items: flex-end; justify-content: center;">
                                            <div style="font-weight: 800; color: <?php echo $color; ?>; font-size: 1.1rem;">
                                                <?php echo $sign . number_format($item['amount'], 2); ?>
                                            </div>
                                            <div style="font-size: 0.7rem; color: var(--text-muted); font-weight: 600;">
                                                <?php echo $stats['currency']; ?>
                                            </div>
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

<?php endif; ?>
