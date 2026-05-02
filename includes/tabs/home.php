<?php if ($tab == 'home'): ?>
    
    <div class="adaptive-dashboard-row">
        <!-- Left: Service Gauge -->
        <?php include 'home/service_gauge.php'; ?>

        <!-- Right: Client Information Core List -->
        <?php include 'home/account_info.php'; ?>
    </div>

    <!-- Activation Modal Popup (and messages) -->
    <?php include 'home/activation_modal.php'; ?>

    <!-- Service Extensions / Boosters -->
    <?php include 'home/boosters.php'; ?>

    <!-- Usage Chart Section -->
    <?php include 'home/usage_chart.php'; ?>

<?php endif; ?>
