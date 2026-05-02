<?php
/**
 * Service Expired Page - Enhanced UX
 * Standalone page for Mikrotik Web Proxy redirect
 * Features: Dynamic reason detection, DB-driven settings, Card layout, Mobile optimization
 */

// Load configuration
require_once 'config.php';

// Get settings from database (Backup/Legacy)
$settings = [
    'company_name' => 'ISP Core',
    'support_phone' => '01000000000',
    'whatsapp' => 'https://wa.me/201000000000',
    'business_hours' => 'يومياً من 10 صباحاً حتى 10 مساءً',
    'reassurance' => 'لا تقلق، يمكنك إعادة الخدمة خلال دقائق بعد التجديد',
    'logo' => 'assets/img/push/icon_default.svg',
    'notice' => '',
    'notice_enabled' => 0
];

try {
    $db = get_db_connection();
    $stmt = $db->query("SELECT rule_key, msg_body, is_enabled FROM sas_push_rules WHERE rule_key LIKE 'expired_page_%' OR rule_key = 'expired_page_notice'");
    $rows = $stmt->fetchAll();

    foreach ($rows as $row) {
        $key = str_replace('expired_page_', '', $row['rule_key']);
        if ($key == 'support_phone') $settings['support_phone'] = $row['msg_body'];
        if ($key == 'whatsapp') $settings['whatsapp'] = $row['msg_body'];
        if ($key == 'business_hours') $settings['business_hours'] = $row['msg_body'];
        if ($key == 'reassurance') $settings['reassurance'] = $row['msg_body'];
        if ($key == 'company_name') $settings['company_name'] = $row['msg_body'];
        if ($key == 'logo') $settings['logo'] = $row['msg_body'];
        if ($key == 'notice') {
            $settings['notice'] = $row['msg_body'];
            $settings['notice_enabled'] = $row['is_enabled'];
        }
    }

    // Override with JSON if exists (Preferred)
    $brandingFile = 'push/branding.json';
    if (file_exists($brandingFile)) {
        $branding = json_decode(file_get_contents($brandingFile), true);
        if ($branding) {
            foreach ($branding as $k => $v) {
                if (isset($settings[$k])) $settings[$k] = $v;
            }
        }
    }
}
catch (Exception $e) {
// Use defaults if fails
}

// Detect reason from URL
$reason = isset($_GET['reason']) ? strtolower($_GET['reason']) : 'unknown';

$reasons = [
    'expired' => [
        'icon' => '⏰',
        'title' => 'انتهت صلاحية الاشتراك',
        'subtitle' => 'عفواً، فترة اشتراكك في الإنترنت قد انتهت.',
        'color' => '#ef4444'
    ],
    'quota' => [
        'icon' => '📊',
        'title' => 'نفدت باقة الإنترنت',
        'subtitle' => 'لقد استهلكت كامل باقة البيانات المتاحة لك.',
        'color' => '#f97316'
    ],
    'disabled' => [
        'icon' => '🔒',
        'title' => 'الخدمة موقوفة مؤقتاً',
        'subtitle' => 'تم إيقاف الخدمة مؤقتاً. يرجى التواصل مع الدعم الفني.',
        'color' => '#eab308'
    ],
    'unknown' => [
        'icon' => '⚠️',
        'title' => 'تم إيقاف الخدمة',
        'subtitle' => 'عذراً، خدمة الإنترنت غير متاحة حالياً.',
        'color' => '#ef4444'
    ]
];

$current = isset($reasons[$reason]) ? $reasons[$reason] : $reasons['unknown'];
$portal_url = 'index.php';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $current['title']; ?> - <?php echo $settings['company_name']; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Cairo', 'Tahoma', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #f72585 100%);
            padding: 20px;
            overflow-x: hidden;
        }
        
        /* Particles - Desktop Only */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: 0;
            pointer-events: none;
        }
        
        .particle {
            position: absolute;
            width: 10px;
            height: 10px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            animation: float 15s infinite;
        }
        
        .particle:nth-child(1) { left: 10%; animation-delay: 0s; animation-duration: 20s; }
        .particle:nth-child(2) { left: 20%; animation-delay: 2s; animation-duration: 25s; }
        .particle:nth-child(3) { left: 30%; animation-delay: 4s; animation-duration: 18s; }
        .particle:nth-child(4) { left: 50%; animation-delay: 6s; animation-duration: 22s; }
        .particle:nth-child(5) { left: 70%; animation-delay: 8s; animation-duration: 30s; }
        .particle:nth-child(6) { left: 90%; animation-delay: 10s; animation-duration: 17s; }
        
        @keyframes float {
            0%, 100% { transform: translateY(100vh) scale(0); opacity: 0; }
            10%, 90% { opacity: 1; }
            100% { transform: translateY(-100vh) scale(1); opacity: 0; }
        }
        
        /* Hide particles on mobile */
        @media (max-width: 768px) {
            .particles { display: none; }
        }
        
        .container {
            position: relative;
            z-index: 10;
            max-width: 500px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 24px;
            padding: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            backdrop-filter: blur(20px);
            animation: cardEntry 0.6s ease-out;
        }
        
        .card:nth-child(2) { animation-delay: 0.1s; }
        .card:nth-child(3) { animation-delay: 0.2s; }
        .card:nth-child(4) { animation-delay: 0.3s; }
        
        @keyframes cardEntry {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        /* Card 1: Main Status */
        .status-card {
            text-align: center;
            background: <?php echo $current['color']; ?>;
            color: white;
        }
        
        .status-icon {
            font-size: 4rem;
            margin-bottom: 15px;
            animation: bounce 2s ease-in-out infinite;
        }
        
        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }
        
        .status-title {
            font-size: 1.8rem;
            font-weight: 800;
            color: #ffffff;
            margin-bottom: 10px;
        }
        
        .status-subtitle {
            font-size: 1rem;
            color: rgba(255, 255, 255, 0.9);
            line-height: 1.7;
        }
        
        .hours-badge {
            display: inline-block;
            margin-top: 15px;
            padding: 10px 20px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 600;
            color: white;
        }
        
        /* Card 2: Info Box */
        .info-card {
            background: rgba(255, 255, 255, 0.98);
            border: 2px solid rgba(99, 102, 241, 0.15);
        }
        
        .info-card h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1rem;
            color: #6366f1;
            margin-bottom: 15px;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
        }
        
        .info-item:last-child { border-bottom: none; }
        
        .info-label {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .info-value {
            font-weight: 700;
            color: #1e293b;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 700;
            background: <?php echo $current['color']; ?>15;
            color: <?php echo $current['color']; ?>;
            border: 1px solid <?php echo $current['color']; ?>30;
        }
        
        /* Card 3: CTA Actions */
        .actions-card {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        
        .cta-button {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 18px;
            font-size: 1.1rem;
            font-weight: 700;
            color: white;
            border: none;
            border-radius: 16px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .cta-primary {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            box-shadow: 0 10px 25px rgba(16, 185, 129, 0.3);
        }
        
        .cta-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(16, 185, 129, 0.4);
        }
        
        .cta-secondary {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            box-shadow: 0 10px 25px rgba(99, 102, 241, 0.3);
        }
        
        .cta-secondary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(99, 102, 241, 0.4);
        }
        
        .cta-whatsapp {
            background: linear-gradient(135deg, #25d366 0%, #128c7e 100%);
            box-shadow: 0 10px 25px rgba(37, 211, 102, 0.3);
        }
        
        .cta-whatsapp:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(37, 211, 102, 0.4);
        }
        
        /* Card 4: Contact */
        .contact-card {
            text-align: center;
            padding: 20px;
        }
        
        .contact-title {
            font-size: 0.9rem;
            color: #64748b;
            margin-bottom: 15px;
        }
        
        .contact-items {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 15px;
        }
        
        .contact-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: #f1f5f9;
            border-radius: 12px;
            color: #334155;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            transition: 0.3s;
        }
        
        .contact-item:hover {
            background: #e2e8f0;
        }
        
        .hours {
            margin-top: 15px;
            font-size: 0.85rem;
            color: #94a3b8;
        }
        
        /* Reassurance Message */
        .reassurance {
            text-align: center;
            padding: 20px 25px;
            background: rgba(255, 255, 255, 0.95);
            border: 2px solid rgba(16, 185, 129, 0.3);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .reassurance p {
            color: #047857;
            font-size: 1rem;
            font-weight: 600;
            line-height: 1.7;
        }
        
        /* Company Branding */
        .branding-section {
            text-align: center;
            margin-bottom: 5px;
            animation: fadeInDown 0.8s ease-out;
        }
        
        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .branding-logo {
            width: 90px;
            height: 90px;
            object-fit: contain;
            filter: drop-shadow(0 10px 15px rgba(0,0,0,0.2));
            margin-bottom: 10px;
        }

        .branding-name {
            color: white;
            font-size: 1.5rem;
            font-weight: 800;
            text-shadow: 0 2px 10px rgba(0,0,0,0.2);
            margin-bottom: 0;
        }

        /* Notice Alert */
        .notice-card {
            background: rgba(255, 243, 205, 0.95);
            border: 2px solid #ffc107;
            border-radius: 20px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }

        .notice-icon {
            font-size: 1.8rem;
            color: #856404;
        }

        .notice-text {
            color: #856404;
            font-size: 0.95rem;
            font-weight: 600;
            line-height: 1.6;
            margin: 0;
        }
        
        /* Mobile Optimization */
        @media (max-width: 480px) {
            body { padding: 15px; }
            .card { padding: 22px; border-radius: 20px; }
            .status-icon { font-size: 3rem; }
            .status-title { font-size: 1.5rem; }
            .cta-button { padding: 16px; font-size: 1rem; }
            .contact-items { flex-direction: column; }
            .contact-item { justify-content: center; }
        }
    </style>
</head>
<body>
    <!-- Particles (Desktop Only) -->
    <div class="particles">
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
    </div>

    <div class="container">
        <!-- Branding Header -->
        <div class="branding-section">
            <?php if (!empty($settings['logo'])): ?>
                <img src="<?php echo htmlspecialchars($settings['logo']); ?>" alt="Logo" class="branding-logo">
            <?php endif; ?>
            <h2 class="branding-name"><?php echo htmlspecialchars($settings['company_name']); ?></h2>
        </div>

        <!-- Global Notice -->
        <?php if (!empty($settings['notice_enabled']) && !empty($settings['notice'])): ?>
        <div class="card notice-card">
            <div class="notice-icon"><i class="fas fa-bullhorn"></i></div>
            <p class="notice-text"><?php echo nl2br(htmlspecialchars($settings['notice'])); ?></p>
        </div>
        <?php endif; ?>


        <!-- Card 1: Main Status -->
        <div class="card status-card">
            <div class="status-icon"><?php echo $current['icon']; ?></div>
            <h1 class="status-title"><?php echo $current['title']; ?></h1>
            <p class="status-subtitle"><?php echo $current['subtitle']; ?></p>
            <div class="hours-badge">⏰ <?php echo htmlspecialchars($settings['business_hours']); ?></div>
        </div>

        <!-- Card 2: Actions -->
        <div class="card actions-card">
            <a href="<?php echo $portal_url; ?>" class="cta-button cta-primary">
                <i class="fas fa-sync-alt"></i> تجديد الاشتراك الآن
            </a>
            <a href="<?php echo $portal_url; ?>?tab=recharge" class="cta-button cta-secondary">
                <i class="fas fa-coins"></i> شحن الرصيد
            </a>
            <a href="<?php echo htmlspecialchars($settings['whatsapp']); ?>" target="_blank" class="cta-button cta-whatsapp">
                <i class="fab fa-whatsapp"></i> تواصل عبر واتساب
            </a>
        </div>

        <!-- Reassurance Message -->
        <div class="reassurance">
            <p>✨ <?php echo htmlspecialchars($settings['reassurance']); ?></p>
        </div>
    </div>
</body>
</html>
