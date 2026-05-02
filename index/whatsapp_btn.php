<!-- WhatsApp Floating Button -->
<?php if ($whatsapp_config['enabled'] && !empty($whatsapp_config['link'])): 
    $full_name = trim($user['firstname'] . ' ' . $user['lastname']);
    $whatsapp_msg = "السلام عليكم، أنا المشترك: " . $full_name . " (رقم الحساب: " . $user['username'] . "). احتاج للمساعدة بخصوص اشتراكي.";
    
    // Extract and sanitize phone number
    $raw_link = $whatsapp_config['link'];
    $phone = '';
    if (preg_match('/(?:wa\.me\/|phone=)?\+?([0-9]{10,})/', $raw_link, $matches)) {
        $phone = $matches[1];
        $phone = ltrim($phone, '0');
    }

    if (!empty($phone)) {
        $final_wa_url = "https://wa.me/" . $phone . "?text=" . urlencode($whatsapp_msg);
    } else {
        $separator = (strpos($raw_link, '?') !== false) ? '&' : '?';
        $final_wa_url = $raw_link . $separator . 'text=' . urlencode($whatsapp_msg);
    }
?>
<style>
.wa-float {
    position: fixed;
    width: 60px;
    height: 60px;
    bottom: 30px;
    left: 30px;
    background-color: #25d366;
    color: #FFF;
    border-radius: 50px;
    text-align: center;
    font-size: 30px;
    box-shadow: 2px 2px 10px rgba(0,0,0,0.2);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    transition: transform 0.3s ease, background-color 0.3s ease;
    animation: wa-pulse 2s infinite;
    cursor: move;
    touch-action: none;
}
.wa-float:hover {
    background-color: #128C7E;
    color: #FFF;
    transform: scale(1.1);
    text-decoration: none;
}
@keyframes wa-pulse {
    0% { box-shadow: 2px 2px 10px rgba(0,0,0,0.2); }
    50% { box-shadow: 0 0 0 15px rgba(37, 211, 102, 0); }
    100% { box-shadow: 2px 2px 10px rgba(0,0,0,0.2); }
}
@media (max-width: 768px) {
    .wa-float { width: 50px; height: 50px; font-size: 24px; }
}
</style>
<a href="<?php echo $final_wa_url; ?>" class="wa-float" id="wa-draggable-btn" target="_blank" title="تواصل مع الدعم الفني">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="32" height="32" fill="currentColor">
        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.304-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
    </svg>
</a>
<?php endif; ?>
