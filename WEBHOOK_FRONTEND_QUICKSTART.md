# 🚀 Frontend Webhook Integration - Quick Start

## Sofort testen (5 Minuten)

### 1️⃣ Dateien prüfen

```bash
# Neue Dateien existieren?
assets/js/chatbot-webhooks.js     ✓
assets/css/chatbot-webhooks.css   ✓
docs/FRONTEND_WEBHOOKS.md         ✓
```

### 2️⃣ WordPress Backend öffnen

**URL:** `http://localhost/wordpress/wp-admin/admin.php?page=dual-chatbot`

**Navigation:** Dual Chatbot → **Webhooks**

**Einstellungen:**
- Webhook-URL: `https://webhook.site/#!/[IHRE-UUID]`
- E-Mail: `stojakovicnemanja@mailfence.com`
- **Speichern**

### 3️⃣ Frontend testen

**URL:** `http://localhost/wordpress/`

**Test 1: Lead Capture (FAQ-Bot)**
1. Chatbot öffnen (unten rechts)
2. Nachricht eingeben: `"Ich brauche Kontakt"`
3. ✅ Erwartung: Quick Reply Buttons erscheinen
4. Klick: **[✓ Ja, bitte]**
5. ✅ Erwartung: Formular erscheint
6. Ausfüllen:
   - Name: `Max Mustermann`
   - E-Mail: `max@example.com`
   - Interesse: `Mitgliedschaft`
7. Klick: **Absenden**
8. ✅ Erwartung: "Vielen Dank! Wir melden uns bei Ihnen."

**Test 2: Event Registration (Advisor-Bot)**
1. Als Admin einloggen (falls nicht bereits)
2. Chatbot öffnen → **Mitglieder-Bot**
3. Nachricht: `"Anmeldung zur Jahreshauptversammlung"`
4. ✅ Erwartung: Formular erscheint (direkt, keine Quick Reply)
5. Ausfüllen:
   - Veranstaltung: `Jahreshauptversammlung 2025` (vorausgefüllt)
   - Anzahl: `2`
   - Nachricht: `Vegetarisches Menü bitte`
6. Klick: **Jetzt anmelden**
7. ✅ Erwartung: "Anmeldung erfolgreich!"

### 4️⃣ Webhook.site prüfen

**Erwartung:** 2 neue Webhooks empfangen

**Payload 1 (Lead):**
```json
{
  "event": "lead_capture",
  "timestamp": "2025-01-10T16:45:23+01:00",
  "data": {
    "name": "Max Mustermann",
    "email_hash": "sha256:...",
    "interest": "Mitgliedschaft"
  }
}
```

**Payload 2 (Event):**
```json
{
  "event": "event_registration",
  "timestamp": "2025-01-10T16:46:15+01:00",
  "data": {
    "event_name": "Jahreshauptversammlung 2025",
    "attendee_count": 2,
    "message_hash": "sha256:..."
  }
}
```

---

## 🔑 Alle Keywords (Trigger)

### Lead Capture (FAQ-Bot)
- `kontakt`
- `beratung`
- `mitglied werden`
- `mitgliedschaft`
- `ansprechpartner`
- `rückruf`
- `anfragen`
- `informationen anfordern`

**Beispiele:**
- "Ich brauche eine **Beratung**" ✓
- "Wie kann ich **Mitglied werden**?" ✓
- "**Kontakt** aufnehmen" ✓

### Event Registration (Advisor-Bot, nur eingeloggt)
- `jahreshauptversammlung`
- `jhv`
- `veranstaltung`
- `event`
- `anmelden`
- `workshop`
- `seminar`
- `treffen`

**Beispiele:**
- "**Anmeldung** zur **JHV**" ✓
- "**Workshop** buchen" ✓
- "Zum **Seminar** **anmelden**" ✓

---

## 🐛 Troubleshooting (Häufige Probleme)

### ❌ "Formular erscheint nicht"

**Ursache:** JavaScript nicht geladen

**Fix:**
1. Browser Console öffnen (F12)
2. Eingeben: `window.DualChatbotWebhooks`
3. **Erwartung:** `{interceptMessage: ƒ, showLeadForm: ƒ, showEventForm: ƒ}`
4. **Falls `undefined`:**
   - Cache leeren (Strg+Shift+R)
   - Prüfen: `assets/js/chatbot-webhooks.js` existiert
   - WordPress Admin: Plugin neu aktivieren

### ❌ "Submit gibt Fehler"

**Ursache 1:** Nonce abgelaufen

**Fix:**
1. Seite neu laden (F5)
2. Erneut testen

**Ursache 2:** Rate Limit erreicht

**Fix:**
1. 5 Minuten warten
2. Oder: `wp_options` Tabelle → `dcb_rl_*` löschen

**Ursache 3:** REST API blockiert

**Fix:**
1. Browser Console → Network Tab
2. POST Request suchen
3. Status-Code prüfen:
   - `403`: Nonce-Problem
   - `429`: Rate Limit
   - `500`: Server-Fehler (PHP-Logs prüfen)

### ❌ "Styling sieht falsch aus"

**Ursache:** CSS nicht geladen

**Fix:**
1. Browser DevTools → Network Tab
2. `chatbot-webhooks.css` suchen
3. **Status sollte 200 sein**
4. Falls 404:
   - Prüfen: `assets/css/chatbot-webhooks.css` existiert
   - WordPress Admin: Einstellungen > Permalinks → **Speichern** (flush)

---

## 📝 Browser Console Tests

### Formular manuell öffnen

```javascript
// Lead Capture Formular
window.DualChatbotWebhooks.showLeadForm();

// Event Registration Formular
window.DualChatbotWebhooks.showEventForm('Test Event 2025');
```

### Nachricht intercepten (Test)

```javascript
// FAQ Bot
window.DualChatbotWebhooks.interceptMessage('Ich brauche Kontakt', 'faq');
// Erwartung: true (Formular gezeigt)

// Advisor Bot
window.DualChatbotWebhooks.interceptMessage('JHV Anmeldung', 'advisor');
// Erwartung: true (Formular gezeigt)

// Kein Keyword
window.DualChatbotWebhooks.interceptMessage('Was ist ein Förderverband?', 'faq');
// Erwartung: false (normale Antwort)
```

### DualChatbotConfig prüfen

```javascript
console.log(DualChatbotConfig);
// Erwartung:
// {
//   nonce: "abc123...",
//   restUrl: "http://localhost/wordpress/wp-json/",
//   userId: "1",  // Wenn eingeloggt
//   debugEnabled: true
// }
```

---

## 🎨 Anpassungen vornehmen

### Eigene Keywords hinzufügen

**Datei:** `assets/js/chatbot-webhooks.js` (Zeile ~23)

```javascript
const LEAD_KEYWORDS = [
  'kontakt',
  'beratung',
  // Neu hinzufügen:
  'support',
  'hilfe',
  'anfrage'
];
```

**Nach Änderung:**
- Browser Cache leeren (Strg+Shift+R)
- Testen: `"Ich brauche Support"` → Formular ✓

### Formularfelder hinzufügen

**Beispiel: Telefonnummer im Lead-Formular**

**Schritt 1:** `chatbot-webhooks.js` Zeile ~79 (in `createLeadCaptureForm()`)

```javascript
<div class="dcb-form-group">
  <label for="dcb-lead-phone">
    Telefonnummer
  </label>
  <input 
    type="tel" 
    id="dcb-lead-phone" 
    name="phone"
    placeholder="+43 123 456789"
    autocomplete="tel"
  />
</div>
```

**Schritt 2:** REST Endpoint erweitern (`includes/rest-api.php` Zeile ~2119)

```php
$phone = sanitize_text_field($params['phone'] ?? '');
$result = dcb_capture_lead($name, $email, $interest, $phone);
```

**Schritt 3:** Webhook-Daten anpassen (`includes/webhooks.php` Zeile ~120)

```php
$webhook_data = [
    'event' => 'lead_capture',
    // ...
    'phone_hash' => !empty($phone) ? hash('sha256', $phone . AUTH_SALT) : null,
];
```

### CSS-Farben ändern

**Datei:** `assets/css/chatbot-webhooks.css` (Zeile ~13)

```css
.dcb-webhook-form {
  background: #ffffff;
  border-radius: 12px;  /* Mehr/weniger gerundet */
  padding: 20px;         /* Mehr/weniger Innenabstand */
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);  /* Schatten anpassen */
}
```

**Primary Color wird automatisch aus Plugin-Settings übernommen:**
```css
.dcb-btn-primary {
  background-color: var(--dual-chatbot-primary);  /* Aus Admin-Einstellungen */
}
```

---

## 📊 Logs & Debugging

### PHP Error Log

**Location:** `wp-content/debug.log` (wenn `WP_DEBUG_LOG` aktiv)

**Erwartete Einträge:**
```
[10-Jan-2025 16:45:23 UTC] [DCB Webhooks] Lead captured (email: sha256:...)
[10-Jan-2025 16:45:23 UTC] [DCB Webhooks] Webhook triggered: lead_capture
[10-Jan-2025 16:45:24 UTC] [DCB Webhooks] Webhook HTTP 200: Success
```

**Bei Fehlern:**
```
[10-Jan-2025 16:45:23 UTC] [DCB Webhooks] ERROR: Webhook failed (HTTP 500)
```

### Browser Console

**Aktivieren:** F12 → Console Tab

**Erwartete Logs:**
```
[Dual Chatbot Webhooks] Initialized
[DEBUG] sendMessage called, advisorMode: false, text: Ich brauche Kontakt
[Dual Chatbot] Lead capture success
```

**Bei Fehlern:**
```
[Dual Chatbot] Lead capture error: Network request failed
```

### Network Tab (DevTools)

**POST Requests prüfen:**

1. **F12** → **Network** Tab → **XHR** Filter
2. Formular absenden
3. Request klicken → **Headers** & **Response** prüfen

**Erwartung (Lead Capture):**
```
Request URL: http://localhost/wordpress/wp-json/chatbot/v1/capture_lead
Request Method: POST
Status Code: 200 OK

Request Headers:
  Content-Type: application/json
  X-WP-Nonce: abc123...

Request Payload:
  {
    "name": "Max Mustermann",
    "email": "max@example.com",
    "interest": "Mitgliedschaft"
  }

Response:
  {
    "success": true,
    "message": "Vielen Dank! Wir melden uns bei Ihnen."
  }
```

---

## 🔒 Sicherheit überprüfen

### Nonce-Validierung testen

**Test 1: Gültiger Nonce**
```javascript
// Browser Console
fetch(DualChatbotConfig.restUrl + 'chatbot/v1/capture_lead', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': DualChatbotConfig.nonce
  },
  body: JSON.stringify({
    name: 'Test',
    email: 'test@example.com'
  })
})
.then(r => r.json())
.then(console.log);
// Erwartung: {success: true, ...}
```

**Test 2: Falscher Nonce (sollte fehlschlagen)**
```javascript
fetch(DualChatbotConfig.restUrl + 'chatbot/v1/capture_lead', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': 'FAKE_NONCE'
  },
  body: JSON.stringify({
    name: 'Test',
    email: 'test@example.com'
  })
})
.then(r => r.json())
.then(console.log);
// Erwartung: {code: 'rest_forbidden', message: 'Sorry, you are not allowed to do that.'}
```

### Rate Limiting testen

**Schnell 3x absenden:**
```javascript
// Lead Capture hat Limit: 2 / 5 Minuten
for(let i=0; i<3; i++) {
  window.DualChatbotWebhooks.showLeadForm();
  // Formular ausfüllen und absenden
}
// Erwartung beim 3. Versuch: "Zu viele Anfragen. Bitte warten Sie 2 Minuten."
```

---

## ✅ Checkliste: Alles funktioniert?

### Frontend
- [ ] Keyword "kontakt" → Quick Reply erscheint
- [ ] Quick Reply "Ja, bitte" → Formular erscheint
- [ ] Formular-Felder ausfüllbar
- [ ] Leer-Submit → Fehler "Pflichtfelder"
- [ ] Ungültige E-Mail → Fehler
- [ ] Gültige Daten → "Vielen Dank!"
- [ ] Cancel-Button → Formular verschwindet
- [ ] Keyword "jhv" (eingeloggt) → Event-Formular
- [ ] Event-Formular Submit → "Anmeldung erfolgreich!"

### Backend
- [ ] Webhook.site empfängt Payloads
- [ ] E-Mail-Fallback konfiguriert
- [ ] `wp_chatbot_webhook_log` Tabelle enthält Einträge
- [ ] PHP Error Log ohne Fehler
- [ ] WordPress Admin → Webhooks → Test → "Erfolg"

### Browser
- [ ] Console: `window.DualChatbotWebhooks` definiert
- [ ] Console: Keine Fehler
- [ ] Network Tab: `chatbot-webhooks.js` geladen (200)
- [ ] Network Tab: `chatbot-webhooks.css` geladen (200)
- [ ] Network Tab: POST Requests erfolgreich (200)

### Mobile
- [ ] Responsive Design korrekt
- [ ] Touch-Targets groß genug
- [ ] Buttons nicht abgeschnitten
- [ ] Formular scrollbar

---

## 🎉 Fertig!

**System Status:** 🟢 **FULLY OPERATIONAL**

**Nächste Schritte:**
1. Produktiv-Webhook-URL eintragen
2. Weitere Keywords hinzufügen (optional)
3. Formularfelder anpassen (optional)
4. Monitoring einrichten (webhook.site Logs)

**Support:**
- Vollständige Doku: `docs/FRONTEND_WEBHOOKS.md`
- Backend-Integration: `docs/WEBHOOKS.md`
- Entwickler-Infos: `DEVELOPERS.md`

**Fragen? Probleme?**
→ Browser Console + Network Tab Screenshots helfen beim Debuggen!
