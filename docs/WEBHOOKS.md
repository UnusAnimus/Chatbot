# Webhook-System für Förderverbände

## Übersicht

Das Webhook-System ermöglicht automatische Benachrichtigungen bei wichtigen Bot-Events:
- **Lead-Generierung** (FAQ-Bot): Interessent möchte Beratungsgespräch
- **Event-Anmeldungen** (Advisor-Bot): Mitglied meldet sich zu Veranstaltung an

## Features

✅ **Flexible Integration**: Webhook-URLs oder E-Mail-Fallback  
✅ **HMAC-Signatur**: Sichere Verifizierung mit SHA-256  
✅ **Rate Limiting**: Schutz vor Spam (2-5 Anfragen/5min)  
✅ **DSGVO-konform**: Nur Hashes in Logs, keine PII  
✅ **Test-Funktion**: Admin-Interface zum Testen der Webhooks  

---

## Installation & Aktivierung

### 1. Datenbank-Tabelle erstellen

Das Plugin erstellt automatisch beim Aktivieren die `wp_chatbot_webhook_log` Tabelle.

Falls manuelle Aktivierung nötig:

```php
DCB_Database_Schema::create_webhook_log_table();
```

### 2. Admin-Oberfläche aufrufen

WordPress Admin → **Dual Chatbot** → **Webhooks**

### 3. E-Mail-Empfänger konfigurieren

```
Standard: [Admin-E-Mail]
Empfohlen: support@foerderverband.com
```

Wenn **kein Webhook** konfiguriert ist, werden alle Events an diese E-Mail gesendet.

---

## REST API Endpunkte

### Lead Capture (FAQ-Bot)

**Endpunkt**: `POST /wp-json/chatbot/v1/capture_lead`

**Headers**:
```
X-WP-Nonce: [WordPress REST Nonce]
Content-Type: application/json
```

**Body**:
```json
{
  "name": "Max Mustermann",
  "email": "max@example.com",
  "interest": "Mitgliedschaft im Förderverband"
}
```

**Response** (200 OK):
```json
{
  "success": true,
  "message": "Vielen Dank für Ihr Interesse! Wir werden uns in Kürze bei Ihnen melden."
}
```

### Event Registration (Advisor-Bot)

**Endpunkt**: `POST /wp-json/chatbot/v1/register_event`

**Authentication**: Nur für eingeloggte Mitglieder

**Headers**:
```
X-WP-Nonce: [WordPress REST Nonce]
Content-Type: application/json
Cookie: [WordPress Auth Cookie]
```

**Body**:
```json
{
  "event_name": "Jahreshauptversammlung 2025",
  "attendee_count": 2,
  "message": "Ich bringe meinen Partner mit"
}
```

**Response** (200 OK):
```json
{
  "success": true,
  "message": "Ihre Anmeldung wurde erfolgreich registriert. Sie erhalten in Kürze eine Bestätigung."
}
```

---

## Webhook-Konfiguration

### Webhook-URLs einrichten

#### Zapier Integration

1. Zapier → **Webhooks by Zapier** → **Catch Hook**
2. URL kopieren: `https://hooks.zapier.com/hooks/catch/12345/abcde/`
3. In Plugin einfügen unter **Lead-Generierung** oder **Event-Anmeldungen**
4. **Aktivieren** anhaken
5. **Einstellungen speichern**

#### Make.com Integration

1. Make → **Webhooks** → **Custom Webhook**
2. URL kopieren
3. In Plugin unter Webhooks einfügen

#### Custom Webhook-Empfänger

Beispiel PHP-Empfänger:

```php
<?php
// webhook-receiver.php

$json = file_get_contents('php://input');
$payload = json_decode($json, true);

// Signatur verifizieren
$secret = 'your_webhook_secret';
$expected_sig = hash_hmac('sha256', json_encode($payload['data']), $secret);

if (!hash_equals($expected_sig, $payload['signature'])) {
    http_response_code(403);
    die('Invalid signature');
}

// Event verarbeiten
switch ($payload['event']) {
    case 'lead.captured':
        handle_lead($payload['data']);
        break;
        
    case 'event.registration':
        handle_event_registration($payload['data']);
        break;
}

http_response_code(200);
echo json_encode(['received' => true]);
```

---

## Webhook-Payload-Struktur

### Lead Capture Payload

```json
{
  "event": "lead.captured",
  "timestamp": "2025-10-22 14:30:00",
  "site": "Förderverband Website",
  "site_url": "https://example.com",
  "data": {
    "name": "Max Mustermann",
    "email": "max@example.com",
    "interest": "Mitgliedschaft",
    "source": "faq_bot",
    "user_agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64)...",
    "ip_hash": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"
  },
  "signature": "a1b2c3d4e5f6..."
}
```

### Event Registration Payload

```json
{
  "event": "event.registration",
  "timestamp": "2025-10-22 14:30:00",
  "site": "Förderverband Website",
  "site_url": "https://example.com",
  "data": {
    "event_name": "Jahreshauptversammlung 2025",
    "attendee_count": 2,
    "message": "Ich bringe meinen Partner mit",
    "member_id": 42,
    "member_name": "Max Mustermann",
    "member_email": "max@example.com"
  },
  "signature": "a1b2c3d4e5f6..."
}
```

### Payload-Felder

| Feld | Typ | Beschreibung |
|------|-----|--------------|
| `event` | string | Event-Typ (`lead.captured` oder `event.registration`) |
| `timestamp` | string | MySQL-Timestamp (UTC) |
| `site` | string | WordPress-Site-Name |
| `site_url` | string | WordPress-Home-URL |
| `data` | object | Event-spezifische Daten |
| `signature` | string | HMAC-SHA256-Signatur für Verifizierung |

---

## E-Mail-Templates

### Lead-Capture E-Mail

**Betreff**: `[Dual Chatbot] Neuer Interessent - Beratungsgespräch`

```html
🎯 Neuer Interessent über FAQ-Bot

Zeitpunkt: 22.10.2025 14:30 Uhr
Name: Max Mustermann
E-Mail: max@example.com
Interesse: Mitgliedschaft

Bitte kontaktieren Sie den Interessenten zeitnah für ein Beratungsgespräch.

Gesendet von Förderverband Website via Dual Chatbot Plugin
```

### Event-Anmeldungs E-Mail

**Betreff**: `[Dual Chatbot] Neue Veranstaltungs-Anmeldung`

```html
📅 Neue Veranstaltungs-Anmeldung

Veranstaltung: Jahreshauptversammlung 2025
Anmeldedatum: 22.10.2025 14:30 Uhr
Personenanzahl: 2

Mitglied: Max Mustermann (ID: 42)
E-Mail: max@example.com

Nachricht des Mitglieds:
Ich bringe meinen Partner mit.

Gesendet von Förderverband Website via Dual Chatbot Plugin
```

---

## Programmatische Nutzung

### PHP Helper-Funktionen

#### Lead erfassen

```php
// Einfache Nutzung
dcb_capture_lead('Max Mustermann', 'max@example.com', 'Mitgliedschaft');

// Mit allen Parametern
dcb_capture_lead(
    'Max Mustermann',
    'max@example.com',
    'Förderprogramm XY'
);
```

#### Event-Anmeldung

```php
// Einfache Anmeldung (1 Person)
dcb_register_event('Jahreshauptversammlung 2025');

// Mit Personenanzahl und Nachricht
dcb_register_event(
    'Jahreshauptversammlung 2025',
    2,
    'Ich bringe meinen Partner mit'
);

// Fehlerbehandlung
$result = dcb_register_event('Workshop AI', 1);
if (is_wp_error($result)) {
    echo 'Fehler: ' . $result->get_error_message();
}
```

### WordPress Hooks

#### Webhook-Daten filtern

```php
// Lead-Daten anpassen
add_filter('dcb_webhook_data_lead.captured', function($data) {
    $data['custom_field'] = 'Zusätzliche Info';
    return $data;
});

// Payload vor dem Senden anpassen
add_filter('dcb_webhook_payload', function($payload, $webhook, $data) {
    if ($payload['event'] === 'lead.captured') {
        $payload['priority'] = 'high';
    }
    return $payload;
}, 10, 3);
```

#### Nach Webhook-Trigger reagieren

```php
// Auf erfolgreiche Webhook-Trigger reagieren
add_action('dcb_webhook_triggered', function($event_type, $data, $webhook_sent) {
    if ($event_type === 'lead.captured' && $webhook_sent) {
        // Eigene Logik ausführen
        update_option('last_lead_captured', time());
    }
}, 10, 3);
```

#### Fallback-E-Mail anpassen

```php
// E-Mail-Empfänger ändern
add_filter('dcb_webhook_fallback_email', function($email, $event_type) {
    if ($event_type === 'lead.captured') {
        return 'sales@foerderverband.com';
    }
    return $email;
}, 10, 2);

// E-Mail-Template anpassen
add_filter('dcb_lead_email_html', function($html, $data) {
    // Eigenes HTML-Template verwenden
    return custom_lead_email_template($data);
}, 10, 2);
```

---

## Sicherheit

### HMAC-Signatur verifizieren

Die Signatur wird automatisch generiert und im Payload mitgesendet:

```php
// In Ihrem Webhook-Empfänger:
$secret = 'your_webhook_secret'; // Aus Admin-Panel
$expected_sig = hash_hmac('sha256', json_encode($payload['data']), $secret);

if (!hash_equals($expected_sig, $payload['signature'])) {
    http_response_code(403);
    die('Invalid signature');
}
```

### Rate Limiting

- **Lead Capture**: Max. 2 Anfragen pro E-Mail alle 5 Minuten
- **Event Registration**: Max. 5 Anfragen pro User alle 5 Minuten

Bei Überschreitung: `429 Too Many Requests` mit `Retry-After` Header

### DSGVO-Konformität

✅ **Webhook-Logs**: Nur Event-Typ + Hash (keine PII)  
✅ **IP-Adressen**: SHA-256-Hash statt Klartext  
✅ **E-Mails**: Nur an konfigurierte Admin-Adressen  
✅ **Retention**: Automatische Löschung nach konfigurierter Zeit  

---

## Testing

### Admin-Interface

1. WordPress Admin → **Dual Chatbot** → **Webhooks**
2. Scroll zu **"Webhook testen"**
3. Klick auf **"Lead-Webhook testen"** oder **"Event-Webhook testen"**
4. Prüfe E-Mail-Posteingang oder Webhook-Ziel (z.B. Zapier)

### cURL-Tests

#### Lead Capture testen

```bash
curl -X POST https://example.com/wp-json/chatbot/v1/capture_lead \
  -H "X-WP-Nonce: YOUR_NONCE" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Test User",
    "email": "test@example.com",
    "interest": "Testing"
  }'
```

#### Event Registration testen

```bash
curl -X POST https://example.com/wp-json/chatbot/v1/register_event \
  -H "X-WP-Nonce: YOUR_NONCE" \
  -H "Cookie: wordpress_logged_in_xxx=..." \
  -H "Content-Type: application/json" \
  -d '{
    "event_name": "Test Event",
    "attendee_count": 1,
    "message": "Test registration"
  }'
```

---

## Troubleshooting

### Webhook wird nicht gesendet

1. **Prüfe Admin-Panel**: Webhook aktiviert? ✓
2. **Test-Funktion**: Funktioniert der Test?
3. **Debug-Log aktivieren**: 
   ```php
   define('DCB_LOG_WEBHOOKS', true);
   ```
4. **Logs prüfen**: `wp-content/plugins/dual-chatbot-plugin/logs/`

### E-Mail kommt nicht an

1. **SMTP korrekt konfiguriert?** (z.B. mit WP Mail SMTP Plugin)
2. **Spam-Ordner prüfen**
3. **E-Mail-Adresse korrekt?**: Admin → Webhooks → E-Mail-Benachrichtigungen
4. **WordPress-Logging aktivieren**:
   ```php
   add_action('wp_mail_failed', function($error) {
       error_log('Mail Error: ' . $error->get_error_message());
   });
   ```

### Signatur-Verifizierung schlägt fehl

1. **Secret korrekt kopiert?** → Kein trailing whitespace
2. **JSON-Encoding konsistent?** → `json_encode($payload['data'])`
3. **Hash-Algorithmus**: SHA-256, nicht SHA-1

### Rate Limit-Fehler (429)

- **Zu viele Anfragen**: Warte 5 Minuten
- **Retry-After Header beachten**: `Retry-After: 300` (Sekunden)

---

## Best Practices

### Zapier-Integration

1. **Trigger**: Webhooks → Catch Hook
2. **Action 1**: Gmail → Send Email (für Lead-Benachrichtigung)
3. **Action 2**: Google Sheets → Create Row (für Lead-Tracking)
4. **Filter**: Nur bei `event === "lead.captured"`

### Make.com Szenario

```
Webhook → Router → 
  ├─ Lead captured → Google Sheets + Email
  └─ Event registration → Calendar + Email
```

### E-Mail-Optimierung

- **SMTP Plugin**: WP Mail SMTP oder SendGrid
- **HTML-Templates**: Filter `dcb_lead_email_html` verwenden
- **Tracking**: Google Analytics Parameter anhängen

---

## Changelog

### Version 1.1.0 (2025-10-22)

✨ **Neue Features**:
- Lead Capture Webhook für FAQ-Bot
- Event Registration Webhook für Advisor-Bot
- HMAC-Signatur-Verifizierung
- E-Mail-Fallback-System
- Admin-Oberfläche mit Test-Funktion
- DSGVO-konforme Logging-Tabelle

---

## Support

Bei Fragen oder Problemen:
- **Dokumentation**: `/docs/WEBHOOKS.md`
- **GitHub Issues**: https://github.com/KI-Kraft/dual-chatbot-plugin/issues
- **E-Mail**: support@ki-kraft.at
