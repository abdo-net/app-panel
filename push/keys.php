<?php
/**
 * VAPID Keys Generator - SAS PANEL
 * PHP 7.x/8.x Compatible (PDO)
 */

require_once dirname(__FILE__) . '/../config.php';

function getVapidKeys() {
    $keyFile = dirname(__FILE__) . '/vapid_keys.json';
    $dbKey = 'vapid_keys';
    
    if (file_exists($keyFile)) {
        $keys = json_decode(file_get_contents($keyFile), true);
        if ($keys && isset($keys['publicKey']) && isset($keys['privateKey'])) {
            return $keys;
        }
    }
    
    try {
        $db = get_db_connection();
        $stmt = $db->prepare("SELECT msg_body FROM sas_push_rules WHERE rule_key = ?");
        $stmt->execute([$dbKey]);
        $row = $stmt->fetch();
        
        if ($row) {
            $keys = json_decode($row['msg_body'], true);
            if ($keys) {
                file_put_contents($keyFile, $row['msg_body']);
                return $keys;
            }
        }
    } catch (PDOException $e) {}
    
    // Generate new if missing
    $tmpDir = sys_get_temp_dir();
    $privateKeyPath = $tmpDir . DIRECTORY_SEPARATOR . 'vapid_private.pem';
    $publicKeyPath = $tmpDir . DIRECTORY_SEPARATOR . 'vapid_public.der';
    
    exec("openssl ecparam -name prime256v1 -genkey -noout -out \"$privateKeyPath\" 2>&1", $out1, $ret1);
    exec("openssl ec -in \"$privateKeyPath\" -pubout -outform DER -out \"$publicKeyPath\" 2>&1", $out2, $ret2);
    
    if ($ret1 === 0 && $ret2 === 0) {
        $derData = file_get_contents($publicKeyPath);
        $rawPublicKey = substr($derData, -65);
        $publicKeyBase64 = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($rawPublicKey));
        
        $keys = [
            'publicKey' => $publicKeyBase64,
            'privateKey' => file_get_contents($privateKeyPath)
        ];
        
        $json = json_encode($keys);
        file_put_contents($keyFile, $json);
        
        try {
            $db = get_db_connection();
            $stmtInsert = $db->prepare("INSERT INTO sas_push_rules (rule_key, is_enabled, msg_title, msg_body) 
                                      VALUES (?, 1, 'VAPID System Keys', ?) 
                                      ON DUPLICATE KEY UPDATE msg_body = VALUES(msg_body)");
            $stmtInsert->execute([$dbKey, $json]);
        } catch (PDOException $e) {}
        
        @unlink($privateKeyPath);
        @unlink($publicKeyPath);
        return $keys;
    }
    
    return [
        'publicKey' => 'BP8QIuIDtqFw9bgtgT29XTTnHX9PkU66DSKoMxBsToLboXvmaBSODLxfQ6fRKmzGaUUKHT1QzshBsbgNTnZE3u8', 
        'privateKey' => ''
    ];
}

if (isset($_SERVER['PHP_SELF']) && basename($_SERVER['PHP_SELF']) == 'keys.php') {
    $keys = getVapidKeys();
    header('Content-Type: application/json');
    echo json_encode(['publicKey' => $keys['publicKey']]);
}
?>
