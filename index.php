<?php
/**
 * Main Entry Point - SAS (Radius Manager)
 * Refactored & Modularized
 */

// 1. Initial Logic, Auth & Database Stats
require_once 'index/actions.php';

// 2. HTML Head & CSS
require_once 'index/head.php';

if ($user && $stats): ?>

    <!-- Desktop Sidebar -->
    <?php require_once 'index/sidebar.php'; ?>

    <!-- Main Content Area -->
    <main class="main-content">
        
        <!-- Top Bar & User Pill -->
        <?php require_once 'index/header.php'; ?>

        <!-- Mobile Bottom Nav -->
        <?php require_once 'index/mobile_nav.php'; ?>

        <!-- Tab Content Loader -->
        <?php 
            $tab_file = "includes/tabs/" . $tab . ".php";
            if (file_exists($tab_file)) {
                include $tab_file;
            } else {
                include "includes/tabs/home.php";
            }
        ?>
    </main>

<?php else: ?>
    <!-- Login Page -->
    <?php include "includes/login.php"; ?>
<?php endif; ?>

<!-- Modals & Overlays (Includes check for $user) -->
<?php require_once 'index/modals.php'; ?>

<!-- WhatsApp Support Button (Includes check for config) -->
<?php require_once 'index/whatsapp_btn.php'; ?>

<!-- Global Scripts, PWA & Interactive Logic (Includes check for $user) -->
<?php require_once 'index/scripts.php'; ?>

</body>
</html>
