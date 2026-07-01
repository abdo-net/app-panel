<!-- Usage Chart Section - Compact Design -->
<div class="glass-panel" style="padding: 20px;">
    <?php 
        $view_type = $_GET['view_type'] ?? 'daily';
        $selected_day = null;
        if (!empty($_GET['view_date'])) {
            $date_input = $_GET['view_date'];
            $date = DateTime::createFromFormat('Y-m-d', $date_input);
            if ($date && $date->format('Y-m-d') === $date_input) {
                $selected_day = $date_input;
            }
        }
        
        // Get data based on view type
        $chartData = getUsageChartData($user['id'], $view_type, ($view_type === 'monthly' ? 12 : 30));
        
        $labels = [];
        $values = [];
        $title = __('usage_history');
        $display_total = 0;

        if ($selected_day) {
            $hourly = getHourlyUsageData($user['id'], $selected_day);
            $title = date('Y-m-d', strtotime($selected_day));
            
            foreach($hourly as $h_data) $display_total += ($h_data['rx'] + $h_data['tx']);

            for ($h=0; $h<24; $h++) {
                $labels[] = $h . ":00";
                $found = false;
                foreach($hourly as $hr_data) {
                    if ((int)$hr_data['hr'] == $h) {
                        $values[] = round(($hr_data['rx'] + $hr_data['tx']) / (1024 * 1024), 2);
                        $found = true;
                        break;
                    }
                }
                if (!$found) $values[] = 0;
            }
        } else {
            foreach($chartData as $d) {
                $day_total = $d['rx'] + $d['tx'];
                $display_total += $day_total;
                
                if ($view_type === 'monthly') {
                    $month_name = date('F', strtotime($d['day'] . '-01'));
                    $labels[] = __($month_name) . ' ' . date('Y', strtotime($d['day'] . '-01'));
                } else {
                    $labels[] = date('d/m', strtotime($d['day']));
                }
                $values[] = round($day_total / (1024 * 1024), 2);
            }
        }
    ?>

    <!-- Header with date picker and toggle -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <h3 style="margin: 0; font-size: 0.95rem; color: var(--text-main);"><?php echo $title; ?></h3>
            <div style="display: flex; background: var(--bg-body); padding: 2px; border-radius: 8px; border: 1px solid var(--glass-border);">
                <a href="?tab=home&view_type=daily" style="padding: 4px 10px; font-size: 0.7rem; text-decoration: none; border-radius: 6px; <?php echo $view_type === 'daily' ? 'background: var(--primary); color: white;' : 'color: var(--text-muted);'; ?>">
                    <?php echo __('view_daily'); ?>
                </a>
                <a href="?tab=home&view_type=monthly" style="padding: 4px 10px; font-size: 0.7rem; text-decoration: none; border-radius: 6px; <?php echo $view_type === 'monthly' ? 'background: var(--primary); color: white;' : 'color: var(--text-muted);'; ?>">
                    <?php echo __('view_monthly'); ?>
                </a>
            </div>
        </div>
        
        <form method="GET" style="margin: 0; display: flex; gap: 8px; align-items: center;">
            <input type="hidden" name="tab" value="home">
            <input type="hidden" name="view_type" value="<?php echo $view_type; ?>">
            <input type="date" name="view_date" value="<?php echo $selected_day; ?>" onchange="this.form.submit()" 
                   max="<?php echo date('Y-m-d'); ?>"
                   style="padding: 5px 10px; border-radius: 8px; border: 1px solid var(--glass-border); font-size: 0.75rem; background: var(--bg-body); color: var(--text-main); font-family: 'Cairo';">
            
            <?php if ($selected_day): ?>
                <a href="?tab=home&view_type=<?php echo $view_type; ?>" style="font-size: 0.75rem; color: #6366f1; text-decoration: none; font-weight: 700;">✕</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Mini Summary Stats -->
    <div style="margin-bottom: 15px;">
        <div style="background: rgba(67, 97, 238, 0.08); padding: 12px; border-radius: 12px; text-align: center; border: 1px solid rgba(67, 97, 238, 0.1);">
            <div style="font-size: 0.7rem; color: var(--text-muted); font-weight: 700; margin-bottom: 4px;">
                <?php 
                    if ($selected_day) echo __('usage_today');
                    else echo $view_type === 'monthly' ? __('total_usage') : __('usage_mb');
                ?>
            </div>
            <div style="font-size: 1.1rem; font-weight: 800; color: var(--primary);"><?php echo formatBytes($display_total); ?></div>
        </div>
    </div>

    <!-- Compact Chart -->
    <div style="height: 150px;">
        <canvas id="usageChart"></canvas>
    </div>
</div>

<script>
    (function() {
        const ctx = document.getElementById('usageChart').getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 400);
        gradient.addColorStop(0, 'rgba(67, 97, 238, 0.8)');
        gradient.addColorStop(1, 'rgba(67, 97, 238, 0.1)');

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($labels); ?>,
                datasets: [{
                    label: '<?php echo __('usage_mb'); ?>',
                    data: <?php echo json_encode($values); ?>,
                    backgroundColor: gradient,
                    borderColor: '#4361ee',
                    borderWidth: 1,
                    borderRadius: 8,
                    hoverBackgroundColor: '#4361ee'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1e1b4b',
                        padding: 12,
                        titleFont: { size: 14, family: 'Cairo' },
                        bodyFont: { size: 13, family: 'Cairo' },
                        callbacks: {
                            label: function(context) {
                                return context.parsed.y + ' MB';
                            }
                        }
                    }
                },
                scales: {
                    y: { 
                        beginAtZero: true, 
                        grid: { color: 'rgba(0,0,0,0.05)', drawBorder: false },
                        ticks: { font: { family: 'Cairo' } }
                    },
                    x: { 
                        grid: { display: false },
                        ticks: { font: { family: 'Cairo', size: 10 } }
                    }
                }
            }
        });
    })();
</script>
