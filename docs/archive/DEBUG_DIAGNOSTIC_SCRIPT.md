# 🐛 DEBUG DIAGNOSTIC SCRIPT

Führe dieses Script aus, um Server-Capabilities und Plugin-Status zu prüfen:

```php
<?php
/**
 * Dual Chatbot Plugin - Debug Diagnostic
 * Speichere diese Datei als: wp-content/plugins/dual-chatbot-plugin/debug-diagnostic.php
 * Rufe auf: http://192.168.0.25/wp-content/plugins/dual-chatbot-plugin/debug-diagnostic.php
 */

// Sicherheitscheck (ändere diesen Token!)
if (!isset($_GET['token']) || $_GET['token'] !== 'debug123') {
    die('Access denied. Add ?token=debug123');
}

echo '<h1>🔍 Dual Chatbot Plugin - Debug Diagnostic</h1>';
echo '<pre>';

// 1. PHP-Version & Extensions
echo "\n=== PHP ENVIRONMENT ===\n";
echo "PHP Version: " . phpversion() . "\n";
echo "WordPress: " . (defined('ABSPATH') ? 'Not loaded (standalone script)' : 'Loaded') . "\n";
echo "\n--- Required Extensions ---\n";
$required_exts = ['curl', 'openssl', 'json', 'mbstring', 'mysqli'];
foreach ($required_exts as $ext) {
    $status = extension_loaded($ext) ? '✅ Loaded' : '❌ MISSING';
    echo "$ext: $status\n";
}

// 2. cURL Test
echo "\n=== cURL CAPABILITIES ===\n";
if (function_exists('curl_version')) {
    $curl_version = curl_version();
    echo "cURL Version: " . $curl_version['version'] . "\n";
    echo "SSL Version: " . $curl_version['ssl_version'] . "\n";
    echo "Protocols: " . implode(', ', $curl_version['protocols']) . "\n";
} else {
    echo "❌ cURL not available\n";
}

// 3. OpenSSL Test
echo "\n=== OpenSSL TEST ===\n";
if (extension_loaded('openssl')) {
    echo "OpenSSL Version: " . OPENSSL_VERSION_TEXT . "\n";
    $transports = stream_get_transports();
    echo "SSL Transports: " . implode(', ', array_filter($transports, function($t) {
        return strpos($t, 'ssl') !== false || strpos($t, 'tls') !== false;
    })) . "\n";
} else {
    echo "❌ OpenSSL not loaded\n";
}

// 4. WordPress REST API Test
echo "\n=== WORDPRESS REST API ===\n";
$rest_url = 'http://192.168.0.25/wp-json/';
$ch = curl_init($rest_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "REST Root URL: $rest_url\n";
echo "HTTP Status: $http_code\n";
if ($http_code === 200) {
    echo "✅ REST API reachable\n";
    $json = json_decode($response, true);
    if (isset($json['namespaces'])) {
        $has_dc = in_array('dual-chatbot/v1', $json['namespaces']);
        echo "Dual Chatbot Namespace: " . ($has_dc ? '✅ Registered' : '❌ NOT FOUND') . "\n";
    }
} else {
    echo "❌ REST API Error: $curl_error\n";
}

// 5. External API Test (OpenAI)
echo "\n=== EXTERNAL API CONNECTIVITY ===\n";
$openai_url = 'https://api.openai.com/v1/models';
$ch = curl_init($openai_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "OpenAI API Test: $openai_url\n";
echo "HTTP Status: $http_code\n";
if ($http_code === 401 || $http_code === 200) {
    echo "✅ OpenAI reachable (401 = auth required = GOOD)\n";
} else {
    echo "❌ Cannot reach OpenAI: $curl_error\n";
}

// 6. Memory & Limits
echo "\n=== PHP LIMITS ===\n";
echo "Memory Limit: " . ini_get('memory_limit') . "\n";
echo "Max Execution Time: " . ini_get('max_execution_time') . "s\n";
echo "Post Max Size: " . ini_get('post_max_size') . "\n";
echo "Upload Max Filesize: " . ini_get('upload_max_filesize') . "\n";

// 7. File Permissions
echo "\n=== FILE PERMISSIONS ===\n";
$plugin_dir = __DIR__;
$writable_dirs = [
    $plugin_dir . '/logs',
    $plugin_dir . '/../uploads/dual-chatbot'
];
foreach ($writable_dirs as $dir) {
    if (is_dir($dir)) {
        $perms = substr(sprintf('%o', fileperms($dir)), -4);
        $writable = is_writable($dir) ? '✅ Writable' : '❌ NOT WRITABLE';
        echo "$dir: $perms $writable\n";
    } else {
        echo "$dir: ❌ Does not exist\n";
    }
}

// 8. Error Log Location
echo "\n=== ERROR LOGGING ===\n";
echo "error_log: " . ini_get('error_log') . "\n";
echo "display_errors: " . ini_get('display_errors') . "\n";
echo "log_errors: " . ini_get('log_errors') . "\n";

echo "\n=== RECOMMENDATIONS ===\n";
$issues = [];
if (!extension_loaded('curl')) $issues[] = "Install php-curl";
if (!extension_loaded('openssl')) $issues[] = "Install php-openssl";
if ($http_code !== 200 && $http_code !== 401) $issues[] = "Check firewall/proxy settings";
if (ini_get('max_execution_time') < 60) $issues[] = "Increase max_execution_time to 60+";

if (empty($issues)) {
    echo "✅ All checks passed!\n";
} else {
    echo "❌ Issues found:\n";
    foreach ($issues as $issue) {
        echo "  - $issue\n";
    }
}

echo '</pre>';
?>
```

## WIE MAN DAS SCRIPT NUTZT:

1. **Speichere** die Datei als `debug-diagnostic.php` im Plugin-Ordner
2. **Öffne im Browser**: `http://192.168.0.25/wp-content/plugins/dual-chatbot-plugin/debug-diagnostic.php?token=debug123`
3. **Analysiere die Ausgabe** und schicke mir das Ergebnis

---

## ALTERNATIV: WordPress Health Check

```bash
# In WordPress Admin:
1. Werkzeuge → Site Health
2. Info-Tab → Server
3. Prüfe: PHP-Version, Extensions, Memory Limit
```
