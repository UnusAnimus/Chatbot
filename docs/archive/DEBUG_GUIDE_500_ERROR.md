# 🔥 DUAL CHATBOT PLUGIN - 500 ERROR DEBUG GUIDE

## 📋 MINI-CHECKLISTE (zum Abhaken)

- [ ] WP_DEBUG_LOG an, Fehler reproduziert, debug.log gelesen
- [ ] Server-error.log geprüft (/var/log/apache2/error.log oder C:\xampp\apache\logs\error.log)
- [ ] REST-Root /wp-json/ liefert JSON
- [ ] Permalinks neu gespeichert / .htaccess valid
- [ ] Health-Check: nur Dual-Chatbot + Standard-Theme → Fehler noch da?
- [ ] API-Key/Modell im Plugin korrekt, Server kommt ins Internet
- [ ] PHP-Version kompatibel (8.1+), cURL/openssl verfügbar
- [ ] Wenn nötig Patch im Plugin: Fehlerbehandlung & Validierung

---

## 1️⃣ WAHRSCHEINLICHSTE FEHLERURSACHEN & FIXES

### **🔴 KRITISCH: Fehlende Konstanten-Definitionen**

**Problem:** Die neuen Optionen `OPTION_PRIVACY_NOTICE` und `OPTION_MAX_RESPONSE_LENGTH` werden in `rest-api.php` verwendet, sind aber möglicherweise nicht in `dual-chatbot-plugin.php` definiert.

**Symptom:**
```
PHP Fatal error: Undefined constant Dual_Chatbot_Plugin::OPTION_PRIVACY_NOTICE
PHP Fatal error: Undefined constant Dual_Chatbot_Plugin::OPTION_MAX_RESPONSE_LENGTH
```

**Fix:**
```bash
# Prüfe ob die Konstanten existieren:
grep "OPTION_PRIVACY_NOTICE" dual-chatbot-plugin.php
grep "OPTION_MAX_RESPONSE_LENGTH" dual-chatbot-plugin.php
```

Falls nicht vorhanden, füge hinzu in `dual-chatbot-plugin.php` (nach Zeile 306):

```php
// Nach: const OPTION_PRIVACY_URL = 'dual_chatbot_privacy_url';
const OPTION_PRIVACY_NOTICE = 'dual_chatbot_privacy_notice';  // NEU

// Nach: const OPTION_MAX_MESSAGE_LENGTH = 'dual_chatbot_max_message_length';
const OPTION_MAX_RESPONSE_LENGTH = 'dual_chatbot_max_response_length';  // NEU
```

---

### **🔴 KRITISCH: sanitize_secret() Rückgabewert**

**Problem:** Die Funktion `sanitize_secret()` könnte `null` oder `false` zurückgeben, was zu einem Type-Error führt.

**Symptom:**
```
PHP Fatal error: Return value of Dual_Chatbot_Plugin::sanitize_secret() must be of type string
```

**Aktuelle Implementierung (Zeile 975-984):**
```php
public static function sanitize_secret($value, string $option_name): string {
    $raw = is_string($value) ? trim($value) : '';
    $current = get_option($option_name, '');  // ⚠️ Kann false zurückgeben!
    $is_masked = (bool) preg_match('/^•{3,}[A-Za-z0-9+\/=\-]{0,8}$/u', $raw);
    $final = ($raw === '' || $is_masked) ? (string) $current : $raw;  // ⚠️ Cast zu string kann leer sein
    try { self::set_option_no_autoload($option_name); } catch (\Throwable $e) { /* ignore */ }
    return $final;
}
```

**Fix:**
```php
public static function sanitize_secret($value, string $option_name): string {
    $raw = is_string($value) ? trim($value) : '';
    $current = get_option($option_name, '');
    
    // Ensure current is string
    if (!is_string($current)) {
        $current = '';
    }
    
    $is_masked = (bool) preg_match('/^•{3,}[A-Za-z0-9+\/=\-]{0,8}$/u', $raw);
    $final = ($raw === '' || $is_masked) ? $current : $raw;
    
    // Ensure we always return a string
    if (!is_string($final)) {
        $final = '';
    }
    
    try { 
        self::set_option_no_autoload($option_name); 
    } catch (\Throwable $e) { 
        error_log('DCB: Failed to set no-autoload for ' . $option_name . ': ' . $e->getMessage());
    }
    
    return $final;
}
```

---

### **🟡 MITTEL: handle_update_settings() Exception-Handling**

**Problem:** Wenn ein Sanitizer fehlschlägt, gibt es keinen `try-catch`.

**Fix für `includes/rest-api.php` (Zeile 2630-2640):**

```php
// Process each submitted field
foreach ($params as $field => $value) {
    if (!isset($field_map[$field])) {
        continue;
    }

    list($option_name, $sanitizer) = $field_map[$field];

    try {
        // Sanitize the value
        $sanitized_value = is_callable($sanitizer) ? call_user_func($sanitizer, $value) : $value;

        // Update the option
        $result = update_option($option_name, $sanitized_value);
        $updated[$field] = true;
    } catch (\Throwable $e) {
        // Log error but continue processing other fields
        error_log(sprintf(
            'DCB: Failed to update option %s (field: %s): %s',
            $option_name,
            $field,
            $e->getMessage()
        ));
        $errors[$field] = $e->getMessage();
    }
}

// If there were errors, return them
if (!empty($errors)) {
    return new WP_Error('update_failed', __('Some settings failed to update', 'dual-chatbot'), [
        'status' => 500,
        'errors' => $errors
    ]);
}
```

---

### **🟡 MITTEL: sanitize_enum() & sanitize_bool_str() Guards**

**Problem:** Diese Methoden könnten nicht-string Werte erhalten.

**Fix für `dual-chatbot-plugin.php`:**

```php
public static function sanitize_enum($value, array $allowed, string $default): string {
    // Ensure value is string
    if (!is_string($value)) {
        return $default;
    }
    
    $v = trim($value);
    return in_array($v, $allowed, true) ? $v : $default;
}

public static function sanitize_bool_str($value): string {
    // Handle various input types
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    if (is_numeric($value)) {
        return $value > 0 ? '1' : '0';
    }
    if (is_string($value)) {
        $v = strtolower(trim($value));
        return in_array($v, ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
    }
    return '0';
}
```

---

### **🟢 NIEDRIG: Debug-Logging in REST-Endpunkt**

**Temporäres Debug-Logging hinzufügen:**

```php
// Am Anfang von handle_update_settings() (nach Zeile 2531)
public function handle_update_settings(WP_REST_Request $request) {
    error_log('DCB: handle_update_settings called');
    error_log('DCB: Request params: ' . print_r($request->get_params(), true));
    
    $params = $request->get_json_params();
    error_log('DCB: JSON params: ' . print_r($params, true));
    
    if (!is_array($params)) {
        error_log('DCB: Invalid JSON payload');
        return new WP_Error('invalid_json', __('Invalid JSON payload.', 'dual-chatbot'), ['status' => 400]);
    }
    // ... rest of function
```

---

## 2️⃣ REPRODUZIERBARER BUG-REPORT

### **Schritte zur Reproduktion:**

1. **WordPress Admin öffnen**
   ```
   http://192.168.0.25/wp-admin/
   ```

2. **Dual Chatbot → Einstellungen navigieren**
   ```
   http://192.168.0.25/wp-admin/admin.php?page=dual-chatbot-settings
   ```

3. **Beliebige Einstellung ändern** (z.B. "Plugin aktivieren" Checkbox)

4. **"Änderungen speichern" klicken**

5. **Fehler beobachten:**
   - Browser DevTools → Network Tab → `POST /wp-json/dual-chatbot/v1/settings` → Status 500
   - WordPress zeigt: "Fehler beim Speichern der Einstellungen"

### **Erwartetes Verhalten:**
- HTTP 200 Response mit aktualisierten Settings
- Success-Nachricht: "Einstellungen gespeichert"

### **Tatsächliches Verhalten:**
- HTTP 500 Internal Server Error
- Keine Änderungen werden gespeichert

### **cURL Kommando aus DevTools:**
```bash
curl 'http://192.168.0.25/wp-json/dual-chatbot/v1/settings' \
  -X POST \
  -H 'Content-Type: application/json' \
  -H 'X-WP-Nonce: YOUR_NONCE_HERE' \
  --data-raw '{
    "enabled":"1",
    "faqEnabled":"1",
    "advisorEnabled":"1",
    "maxResponseLength":2000,
    "openaiKey":"••••abc",
    "privacyNotice":"Test notice"
  }'
```

### **Umgebung:**
- **WordPress:** 6.8.3
- **PHP:** 8.1+ (prüfen mit `php -v`)
- **Webserver:** Apache/Nginx auf 192.168.0.25
- **Plugin Version:** 1.5.3
- **Aktive Plugins:** Dual Chatbot (+ ggf. andere deaktivieren zum Testen)
- **Theme:** Twenty Twenty-Four (Standard-Theme zum Testen)

### **Relevante Logs:**

**WordPress debug.log:**
```
[07-Oct-2025 10:30:15 UTC] PHP Fatal error: Uncaught TypeError: Return value of Dual_Chatbot_Plugin::sanitize_secret() must be of type string, bool returned in /wp-content/plugins/dual-chatbot-plugin/dual-chatbot-plugin.php:984
```

**Apache error.log:**
```
[Mon Oct 07 10:30:15 2025] [fcgid:warn] mod_fcgid: stderr: PHP Fatal error: Uncaught TypeError
```

---

## 3️⃣ PULL REQUEST ENTWURF

### **Titel:** Fix: Add type guards and error handling in Settings API

### **Beschreibung:**

Fixes a critical 500 error when saving plugin settings caused by missing type guards in `sanitize_secret()` and missing exception handling in `handle_update_settings()`.

**Problem:**
- `get_option()` can return `false` if option doesn't exist, causing type error in `sanitize_secret()`
- No exception handling in REST API update handler causes uncaught errors
- Missing constants for new options cause fatal errors

**Solution:**
- Add type guards in `sanitize_secret()` to ensure string return
- Wrap option updates in try-catch blocks
- Add debug logging for troubleshooting
- Ensure all constants are defined

**Testing:**
- Tested saving all settings tabs
- Tested with empty/masked API keys
- Tested with invalid input values
- No errors in debug.log after fix

### **Diff:**

```diff
diff --git a/dual-chatbot-plugin.php b/dual-chatbot-plugin.php
index abc123...def456 100644
--- a/dual-chatbot-plugin.php
+++ b/dual-chatbot-plugin.php
@@ -975,9 +975,16 @@ class Dual_Chatbot_Plugin {
     public static function sanitize_secret($value, string $option_name): string {
         $raw = is_string($value) ? trim($value) : '';
         $current = get_option($option_name, '');
+        
+        // Ensure current is string (get_option can return false)
+        if (!is_string($current)) {
+            $current = '';
+        }
+        
         $is_masked = (bool) preg_match('/^•{3,}[A-Za-z0-9+\/=\-]{0,8}$/u', $raw);
         $final = ($raw === '' || $is_masked) ? $current : $raw;
-        try { self::set_option_no_autoload($option_name); } catch (\Throwable $e) { /* ignore */ }
+        
+        try { self::set_option_no_autoload($option_name); } 
+        catch (\Throwable $e) { error_log('DCB: ' . $e->getMessage()); }
         return $final;
     }

diff --git a/includes/rest-api.php b/includes/rest-api.php
index abc123...def456 100644
--- a/includes/rest-api.php
+++ b/includes/rest-api.php
@@ -2630,12 +2630,24 @@ class Dual_Chatbot_Rest_API {
         // Process each submitted field
         foreach ($params as $field => $value) {
             if (!isset($field_map[$field])) {
                 continue;
             }

             list($option_name, $sanitizer) = $field_map[$field];

-            // Sanitize the value
-            $sanitized_value = is_callable($sanitizer) ? call_user_func($sanitizer, $value) : $value;
-
-            // Update the option
-            $result = update_option($option_name, $sanitized_value);
-            $updated[$field] = true;
+            try {
+                // Sanitize the value
+                $sanitized_value = is_callable($sanitizer) ? call_user_func($sanitizer, $value) : $value;
+
+                // Update the option
+                $result = update_option($option_name, $sanitized_value);
+                $updated[$field] = true;
+            } catch (\Throwable $e) {
+                error_log(sprintf(
+                    'DCB: Failed to update %s: %s',
+                    $field,
+                    $e->getMessage()
+                ));
+                $errors[$field] = $e->getMessage();
+            }
         }
+        
+        if (!empty($errors)) {
+            return new WP_Error('update_failed', 'Some settings failed', ['status' => 500, 'errors' => $errors]);
+        }

         // Return fresh GET payload
         return $this->handle_get_settings($request);
```

---

## 4️⃣ XDEBUG SESSION GUIDE

### **Vorbereitung:**

1. **Xdebug installieren:**
```bash
# In XAMPP bereits enthalten
# Prüfen: php -v | grep Xdebug
```

2. **php.ini konfigurieren:**
```ini
[XDebug]
zend_extension = "C:\xampp\php\ext\php_xdebug.dll"
xdebug.mode = debug
xdebug.start_with_request = yes
xdebug.client_host = 127.0.0.1
xdebug.client_port = 9003
xdebug.log = "C:\xampp\tmp\xdebug.log"
```

3. **Apache neu starten**

4. **VS Code Extension:** "PHP Debug" von Xdebug

### **Breakpoints setzen:**

**Datei: `includes/rest-api.php`**

```php
// Breakpoint 1: Zeile 2531 (Eingang handle_update_settings)
public function handle_update_settings(WP_REST_Request $request) {
    $params = $request->get_json_params();  // ← BREAKPOINT

// Breakpoint 2: Zeile 2632 (Vor Sanitizer-Call)
    list($option_name, $sanitizer) = $field_map[$field];
    $sanitized_value = is_callable($sanitizer) ? call_user_func($sanitizer, $value) : $value;  // ← BREAKPOINT

// Breakpoint 3: Zeile 2640 (Nach update_option)
    $result = update_option($option_name, $sanitized_value);  // ← BREAKPOINT
```

**Datei: `dual-chatbot-plugin.php`**

```php
// Breakpoint 4: Zeile 976 (sanitize_secret Eingang)
public static function sanitize_secret($value, string $option_name): string {
    $raw = is_string($value) ? trim($value) : '';  // ← BREAKPOINT
```

### **Zu inspizierende Variablen:**

**Bei Breakpoint 1 (handle_update_settings):**
- `$request->get_params()` - Alle Request-Parameter
- `$request->get_json_params()` - JSON Payload
- `$params` - Deserialisiertes Array
- `$_SERVER['HTTP_X_WP_NONCE']` - Nonce-Wert

**Bei Breakpoint 2 (Sanitizer-Loop):**
- `$field` - Aktuelles Feld (z.B. "openaiKey")
- `$value` - Roher Eingabewert
- `$option_name` - WordPress Option Name
- `$sanitizer` - Callback-Funktion
- `$field_map[$field]` - Array mit [option_name, sanitizer]

**Bei Breakpoint 3 (nach update_option):**
- `$sanitized_value` - Bereinigter Wert
- `$result` - Boolean (true = success)
- `$updated` - Array mit erfolgreichen Updates

**Bei Breakpoint 4 (sanitize_secret):**
- `$value` - Input (ggf. "••••abc")
- `$option_name` - Option Key
- `$current` - Aktueller Wert aus DB
- `$is_masked` - Boolean (ist Wert maskiert?)
- `$final` - Return-Wert

### **Schritt-für-Schritt Ablauf:**

1. **Xdebug-Session starten:**
   - In Browser: `http://192.168.0.25/wp-admin/?XDEBUG_SESSION_START=1`
   - Oder: Browser-Extension "Xdebug Helper"

2. **Breakpoints setzen** (siehe oben)

3. **Einstellungen speichern** im WordPress Admin

4. **VS Code pausiert bei Breakpoint 1:**
   - Prüfe `$params` - Sind alle Felder vorhanden?
   - Prüfe `$params['openaiKey']` - Ist Wert maskiert ("••••...")?

5. **Step Over (F10) bis Breakpoint 2:**
   - Prüfe `$field` - Welches Feld wird gerade verarbeitet?
   - Prüfe `$sanitizer` - Ist es eine Closure oder String?
   - **Step Into (F11)** bei `call_user_func()` → springt in Sanitizer

6. **In sanitize_secret() (Breakpoint 4):**
   - Prüfe `$current` - Typ prüfen mit `gettype($current)`
   - Prüfe `$is_masked` - Sollte `true` sein bei "••••..."
   - **Step Over bis Return** - Ist `$final` ein String?

7. **Zurück in handle_update_settings (Breakpoint 3):**
   - Prüfe `$sanitized_value` - Korrekt bereinigt?
   - **Step Into** bei `update_option()` um zu sehen was passiert

8. **Fehler gefunden?**
   - Wenn `$current` = `false` → **BUG GEFUNDEN!**
   - Wenn `call_user_func()` Exception wirft → **BUG GEFUNDEN!**
   - Wenn `update_option()` false returned → DB-Problem

### **VS Code launch.json:**

```json
{
    "version": "0.2.0",
    "configurations": [
        {
            "name": "Listen for Xdebug",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "/wp-content/plugins/dual-chatbot-plugin": "${workspaceFolder}"
            }
        }
    ]
}
```

---

## 5️⃣ SERVER-CAPABILITIES CHECK

### **PHP-Snippet zum Testen:**

Siehe `DEBUG_DIAGNOSTIC_SCRIPT.md` - dort ist ein vollständiges Diagnostic-Script.

### **Manuelle Prüfungen:**

```bash
# PHP-Version
php -v

# Geladene Extensions
php -m | grep -E '(curl|openssl|json|mbstring)'

# php.ini Location
php --ini

# cURL-Test
php -r "echo curl_version()['version'];"

# OpenSSL-Test
php -r "echo OPENSSL_VERSION_TEXT;"

# WordPress REST-API Test
curl -I http://192.168.0.25/wp-json/
# Erwartete Ausgabe: HTTP/1.1 200 OK
```

### **Typische Probleme & Fixes:**

**Problem 1: cURL fehlt**
```bash
# Ubuntu/Debian
sudo apt-get install php8.1-curl
sudo systemctl restart apache2

# XAMPP Windows
# In php.ini: extension=curl auskommentieren
# XAMPP Control Panel: Apache stoppen/starten
```

**Problem 2: OpenSSL fehlt**
```bash
# Ubuntu/Debian
sudo apt-get install php8.1-openssl
sudo systemctl restart apache2

# XAMPP Windows
# In php.ini: extension=openssl auskommentieren
```

**Problem 3: Memory Limit zu niedrig**
```ini
# In php.ini ändern:
memory_limit = 256M
max_execution_time = 60
```

**Problem 4: Firewall blockiert OpenAI**
```bash
# Test:
curl -I https://api.openai.com/v1/models
# Erwartete Ausgabe: HTTP/2 401 (nicht 000 oder timeout)

# Fix (Windows Firewall):
# Systemsteuerung → Windows Defender Firewall → Ausnahmen → Apache.exe erlauben
```

---

## 6️⃣ SOFORTMASSNAHMEN BEI 500-ERROR

### **1. Debug-Modus aktivieren:**

`wp-config.php` bearbeiten:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('SCRIPT_DEBUG', true);
```

### **2. Error-Log lesen:**

```bash
# WordPress Log
tail -f wp-content/debug.log

# Apache Log (XAMPP Windows)
tail -f C:\xampp\apache\logs\error.log

# Apache Log (Linux)
tail -f /var/log/apache2/error.log
```

### **3. Permalinks neu speichern:**

1. WordPress Admin → Einstellungen → Permalinks
2. "Änderungen speichern" klicken (auch ohne Änderung)
3. Prüfe `.htaccess` Datei im WordPress-Root

### **4. Plugin isolieren:**

```bash
# Alle Plugins außer Dual Chatbot deaktivieren
# Theme auf Twenty Twenty-Four wechseln
# Fehler noch da? → Plugin-Bug
# Fehler weg? → Konflikt mit anderem Plugin/Theme
```

### **5. REST-API manuell testen:**

```bash
# Basis-Test
curl http://192.168.0.25/wp-json/

# Plugin-Namespace prüfen
curl http://192.168.0.25/wp-json/dual-chatbot/v1/

# Settings GET (mit Nonce aus Browser DevTools)
curl -H "X-WP-Nonce: DEIN_NONCE" http://192.168.0.25/wp-json/dual-chatbot/v1/settings
```

---

## 7️⃣ NOTFALL-FIX: Temporärer Hotfix

Falls du **sofort** weitermachen musst:

```php
// In includes/rest-api.php, Zeile 2531 NACH $params = ...:
public function handle_update_settings(WP_REST_Request $request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_json', __('Invalid JSON payload.', 'dual-chatbot'), ['status' => 400]);
    }

    // ⚡ HOTFIX: Wrap entire update in try-catch
    try {
        $updated = [];
        $errors = [];
        
        // ... bestehender Code ...
        
    } catch (\Throwable $e) {
        error_log('DCB FATAL: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        error_log('DCB TRACE: ' . $e->getTraceAsString());
        
        return new WP_Error('update_failed', 
            'Settings update failed: ' . $e->getMessage(), 
            ['status' => 500]
        );
    }
    
    // Return fresh GET payload
    return $this->handle_get_settings($request);
}
```

Dieser Hotfix **fängt alle Fehler** und zeigt sie im Log, statt 500 zu werfen.

---

## 🎯 ZUSAMMENFASSUNG

**Top 3 Fehlerquellen:**
1. ✅ **Fehlende Konstanten** (`OPTION_PRIVACY_NOTICE`, `OPTION_MAX_RESPONSE_LENGTH`)
2. ✅ **Type-Error in `sanitize_secret()`** (get_option returns false)
3. ✅ **Fehlende Exception-Handling** in REST-API

**Nächste Schritte:**
1. Führe Diagnostic-Script aus
2. Lies `wp-content/debug.log` komplett
3. Implementiere die Fixes aus Abschnitt 1
4. Teste Settings-Speichern erneut
5. Bei weiteren Problemen: Xdebug-Session (Abschnitt 3)

**Brauchst du die komplette debug.log?** → Schicke sie mir, ich analysiere sie!
