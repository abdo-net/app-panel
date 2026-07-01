<!DOCTYPE html>
<html lang="<?php echo getCurrentLang(); ?>" dir="<?php echo isRTL() ? 'rtl' : 'ltr'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('app_name'); ?></title>

    <!-- PWA & Mobile Optimization -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#4361ee">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="بوابة ساس">
    <meta name="application-name" content="بوابة ساس">
    <meta name="msapplication-TileColor" content="#4361ee">
    <meta name="msapplication-tap-highlight" content="no">
    <link rel="apple-touch-icon" href="assets/logo_3d.png">
    <link rel="apple-touch-icon" sizes="152x152" href="assets/logo_3d.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/logo_3d.png">
    <link rel="apple-touch-icon" sizes="167x167" href="assets/logo_3d.png">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/logo_3d.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/logo_3d.png">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&family=Cairo:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/main.css?v=1.1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/notifications.css">
    <!-- Chart.js for usage statistics -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.all.min.js"></script>
    <script src="assets/js/app-enhanced.js"></script>
    <!-- Theme persistence script (prevent flicker) -->
    <script>
        (function() {
            var theme = localStorage.getItem('theme');
            var systemDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            
            if (theme === 'dark' || (!theme && systemDark)) {
                document.documentElement.classList.add('dark-mode');
                document.addEventListener('DOMContentLoaded', function() {
                    document.body.classList.add('dark-mode');
                });
            }

            // Listen for system theme changes
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
                if (!localStorage.getItem('theme')) { // Only if user hasn't set manual override
                    if (e.matches) {
                        document.documentElement.classList.add('dark-mode');
                        document.body.classList.add('dark-mode');
                    } else {
                        document.documentElement.classList.remove('dark-mode');
                        document.body.classList.remove('dark-mode');
                    }
                    if (typeof updateThemeUI === 'function') updateThemeUI();
                }
            });
        })();
    </script>
</head>
<body>
