# Frontend Webhook Integration - Implementierungsdetails

## 🎯 Übersicht

Die Frontend-Integration ermöglicht **Lead Capture** (FAQ-Bot) und **Event-Registrierung** (Advisor-Bot) direkt im Chatbot durch automatische Keyword-Erkennung.

---

## 📦 Neue Dateien

### 1. `assets/js/chatbot-webhooks.js` (580 Zeilen)

**Hauptfunktionen:**
- Keyword-Erkennung für Lead Capture und Event Registration
- Dynamische Formularerstellung (HTML-Injektion)
- REST API Integration mit Fetch
- Event-Listener für Submit/Cancel
- Validierung (E-Mail, Pflichtfelder)
- Error Handling und Status-Anzeige

**Öffentliche API:**
```javascript
window.DualChatbotWebhooks = {
  interceptMessage(message, botType),  // Hauptfunktion
  showLeadForm(),                       // Manuell Lead-Form öffnen
  showEventForm(eventName)              // Manuell Event-Form öffnen
}
```

### 2. `assets/css/chatbot-webhooks.css` (350 Zeilen)

**Features:**
- Responsive Design (Mobile-optimiert)
- Dark Mode Support
- Accessibility (ARIA, Focus States)
- Animationen (prefers-reduced-motion)
- High Contrast Mode

---

## 🔌 Integration in bestehendes System

### Änderungen in `dual-chatbot-plugin.php`

**Zeile ~865:**
```php
// Webhook Integration (Lead Capture & Event Registration)
$webhook_script_path = plugin_dir_path(__FILE__) . 'assets/js/chatbot-webhooks.js';
if (file_exists($webhook_script_path)) {
    wp_enqueue_script(
        'dual-chatbot-webhooks',
        plugins_url('assets/js/chatbot-webhooks.js', __FILE__),
        ['dual-chatbot-script'],
        (string) filemtime($webhook_script_path),
        true
    );
}

$webhook_css_path = plugin_dir_path(__FILE__) . 'assets/css/chatbot-webhooks.css';
if (file_exists($webhook_css_path)) {
    wp_enqueue_style(
        'dual-chatbot-webhooks-style',
        plugins_url('assets/css/chatbot-webhooks.css', __FILE__),
        ['dual-chatbot-style'],
        (string) filemtime($webhook_css_path)
    );
}
```

**Abhängigkeiten:**
- Lädt nach `dual-chatbot-script`
- Cache-Busting via `filemtime()`

### Änderungen in `assets/js/chatbot.js`

**Zeile ~729 (`sendMessage` Funktion):**
```javascript
// Webhook Integration: Check for keyword triggers BEFORE processing
if (typeof window.DualChatbotWebhooks !== 'undefined' && window.DualChatbotWebhooks.interceptMessage) {
  const botType = advisorMode ? 'advisor' : 'faq';
  const intercepted = window.DualChatbotWebhooks.interceptMessage(safe, botType);
  if (intercepted) {
    // Message was intercepted by webhook system (form shown)
    if (!advisorMode) {
      appendMessage('user', safe);
    }
    return; // Don't continue with normal flow
  }
}
```

**Logik:**
1. Prüft ob Webhook-Modul geladen
2. Ruft `interceptMessage()` mit Bot-Typ auf
3. Bei `true`: Zeigt Formular, stoppt normale Nachricht
4. Bei `false`: Normale Chatbot-Antwort

---

## 🎬 Workflow

### Lead Capture (FAQ-Bot)

```
User: "Ich möchte gerne Kontakt aufnehmen"
  ↓
chatbot.js: sendMessage()
  ↓
chatbot-webhooks.js: interceptMessage()
  ↓ (Keyword erkannt: "kontakt")
Zeigt Quick Reply Buttons:
  [✓ Ja, bitte]  [✗ Nein, danke]
  ↓ (User klickt "Ja")
Zeigt Lead Capture Form:
  - Name (Pflichtfeld)
  - E-Mail (Pflichtfeld + Validierung)
  - Interesse (Dropdown)
  ↓ (User klickt "Absenden")
POST /wp-json/chatbot/v1/capture_lead
  {
    "name": "Max Mustermann",
    "email": "max@example.com",
    "interest": "Mitgliedschaft"
  }
  ↓
includes/rest-api.php: handle_capture_lead()
  ↓
includes/webhooks.php: dcb_capture_lead()
  ↓
DCB_Webhook_Manager::trigger_webhook()
  ↓
[Webhook URL] + [E-Mail Fallback]
  ↓
Success Message im Chat:
  "Vielen Dank! Wir melden uns bei Ihnen."
```

### Event Registration (Advisor-Bot)

```
User: "Ich möchte mich zur Jahreshauptversammlung anmelden"
  ↓
chatbot.js: sendMessage()
  ↓
chatbot-webhooks.js: interceptMessage()
  ↓ (Keyword erkannt: "jahreshauptversammlung")
Prüfung: User eingeloggt? (DualChatbotConfig.userId)
  ↓ (Ja)
Zeigt Event Registration Form:
  - Veranstaltung (vorausgefüllt aus Nachricht)
  - Anzahl Personen (1-10)
  - Nachricht (optional)
  ↓ (User klickt "Jetzt anmelden")
POST /wp-json/chatbot/v1/register_event
  {
    "event_name": "Jahreshauptversammlung 2025",
    "attendee_count": 2,
    "message": "Vegetarisches Menü bitte"
  }
  ↓
includes/rest-api.php: handle_register_event()
  ↓
includes/webhooks.php: dcb_register_event()
  ↓
DCB_Webhook_Manager::trigger_webhook()
  ↓
[Webhook URL] + [E-Mail Fallback]
  ↓
Success Message im Chat:
  "Anmeldung erfolgreich!"
```

---

## 🔑 Keywords (Trigger-Wörter)

### Lead Capture Keywords
- `kontakt`
- `beratung`
- `mitglied werden`
- `mitgliedschaft`
- `ansprechpartner`
- `rückruf`
- `anfragen`
- `informationen anfordern`

**Case-Insensitive, Substring-Match:**
```javascript
"Ich brauche eine Beratung"  → Trigger ✓
"Wie kann ich Mitglied werden?" → Trigger ✓
"KONTAKT" → Trigger ✓
```

### Event Registration Keywords
- `jahreshauptversammlung`
- `jhv`
- `veranstaltung`
- `event`
- `anmelden`
- `workshop`
- `seminar`
- `treffen`

---

## 🔐 Sicherheit

### REST API Endpoints

**Nonce-Validierung:**
```javascript
headers: {
  'X-WP-Nonce': DualChatbotConfig.nonce
}
```

**Rate Limiting:**
- Lead Capture: 2 Anfragen / 5 Minuten
- Event Registration: 5 Anfragen / 5 Minuten

**Input Sanitization:**
```php
// rest-api.php
$name = sanitize_text_field($params['name'] ?? '');
$email = sanitize_email($params['email'] ?? '');
```

### XSS-Schutz

**HTML Escaping:**
```javascript
function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;  // Automatisches Escaping
  return div.innerHTML;
}
```

---

## 🎨 UI/UX Features

### Lead Capture Form

**Felder:**
1. **Name** (Pflichtfeld, `autocomplete="name"`)
2. **E-Mail** (Pflichtfeld, Regex-Validierung, `autocomplete="email"`)
3. **Interesse** (Optional, Dropdown):
   - Mitgliedschaft
   - Förderprogramme
   - Beratung
   - Veranstaltungen
   - Sonstiges

**Validierung:**
- Pflichtfelder-Check
- E-Mail-Format: `/^[^\s@]+@[^\s@]+\.[^\s@]+$/`
- Live-Error-Highlighting (rote Border)

### Event Registration Form

**Felder:**
1. **Veranstaltung** (Pflichtfeld, vorausgefüllt wenn erkannt)
2. **Anzahl Personen** (Pflichtfeld, `min=1`, `max=10`)
3. **Nachricht** (Optional, Textarea)

**Extras:**
- Auto-Erkennung von Event-Namen aus Nachricht
- Hilfetext: "Maximal 10 Personen"

### Quick Reply Buttons

**Design:**
- Rounded Corners (`border-radius: 20px`)
- Primary Color Border
- Hover: Background Fill + Shadow
- Mobile: Full-Width

**Beispiel:**
```
Bot: "Möchten Sie, dass wir Sie kontaktieren?"
[✓ Ja, bitte]  [✗ Nein, danke]
```

---

## 📱 Responsive Design

### Breakpoints

**Desktop (>480px):**
- Form: Max-Width Auto
- Buttons: Nebeneinander
- 2-Column Layout möglich

**Mobile (≤480px):**
- Form: Full-Width
- Buttons: Stacked (Vertical)
- Input-Padding reduziert

### Touch-Optimierung

- Button Min-Height: 44px (Apple HIG)
- Touch-Target-Padding
- No Hover Effects (Touch Devices)

---

## ♿ Accessibility

### WCAG 2.1 AA Compliance

**Keyboard Navigation:**
- Tab-Order: Name → Email → Interest → Cancel → Submit
- Enter-Key: Form Submit
- Escape-Key: Cancel (optional)

**Focus States:**
```css
.dcb-btn:focus-visible {
  outline: 3px solid var(--dual-chatbot-primary);
  outline-offset: 2px;
}
```

**Screen Reader Support:**
- Pflichtfeld-Label: `<span class="dcb-required">*</span>`
- Error Messages: `role="alert"`
- Form Status: `aria-live="polite"`

**High Contrast Mode:**
```css
@media (prefers-contrast: high) {
  .dcb-webhook-form {
    border: 2px solid currentColor;
  }
}
```

**Reduced Motion:**
```css
@media (prefers-reduced-motion: reduce) {
  .dcb-btn { transition: none; }
}
```

---

## 🧪 Testing

### Manual Tests

**Lead Capture:**
1. ✅ Keyword "kontakt" → Formular erscheint
2. ✅ Leerformular abschicken → Fehler
3. ✅ Ungültige E-Mail → Fehler
4. ✅ Gültige Daten → Webhook empfängt Payload
5. ✅ Cancel-Button → Formular verschwindet

**Event Registration:**
1. ✅ Keyword "jhv" ohne Login → Fehler
2. ✅ Mit Login + "jahreshauptversammlung 2025" → Event-Name vorausgefüllt
3. ✅ Anzahl > 10 → Browser-Validierung
4. ✅ Gültige Daten → Webhook empfängt Payload

### Browser Console Tests

```javascript
// Lead Form manuell öffnen
window.DualChatbotWebhooks.showLeadForm();

// Event Form manuell öffnen
window.DualChatbotWebhooks.showEventForm('Test Event');

// Nachricht intercepten
window.DualChatbotWebhooks.interceptMessage('Ich brauche Kontakt', 'faq');
```

### Network Tab Tests

**Erwartete Requests:**

```
POST /wp-json/chatbot/v1/capture_lead
Headers:
  Content-Type: application/json
  X-WP-Nonce: [nonce]
Body:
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

## 🚀 Deployment

### Produktionsumgebung

**Checkliste:**
1. ✅ `chatbot-webhooks.js` hochgeladen
2. ✅ `chatbot-webhooks.css` hochgeladen
3. ✅ WordPress Admin: Webhook-URL konfiguriert
4. ✅ Test-Nachricht mit "kontakt" → Formular erscheint
5. ✅ Webhook-Empfänger prüft Signatur (HMAC-SHA256)

### Fehlerbehandlung

**Netzwerkfehler:**
```
❌ "Netzwerkfehler. Bitte überprüfen Sie Ihre Internetverbindung."
```

**Rate Limit (429):**
```
❌ "Zu viele Anfragen. Bitte warten Sie 2 Minuten."
```

**Server-Fehler (500):**
```
❌ "Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut."
```

---

## 🔧 Anpassung

### Keywords erweitern

**Datei:** `assets/js/chatbot-webhooks.js`

```javascript
const LEAD_KEYWORDS = [
  'kontakt',
  'beratung',
  // Neu hinzufügen:
  'support',
  'hilfe',
  'frage'
];
```

### Formularfelder ändern

**Lead Capture:**
```javascript
// Neues Feld hinzufügen
<div class="dcb-form-group">
  <label for="dcb-lead-phone">Telefon</label>
  <input type="tel" id="dcb-lead-phone" name="phone" />
</div>
```

**REST Endpoint:**
```php
// rest-api.php, handle_capture_lead()
$phone = sanitize_text_field($params['phone'] ?? '');
$result = dcb_capture_lead($name, $email, $interest, $phone);
```

### Styling anpassen

**CSS-Variablen:**
```css
:root {
  --dual-chatbot-primary: #0066cc;  /* Aus Plugin-Settings */
}

.dcb-btn-primary {
  background-color: var(--dual-chatbot-primary);
}
```

---

## 📊 Analytics

### Tracking-Events

**Frontend (automatisch):**
```javascript
trackEvent('form_shown', { form_type: 'lead' });
trackEvent('form_submitted', { form_type: 'lead', success: true });
trackEvent('form_cancelled', { form_type: 'lead' });
```

**Backend (logs):**
```php
dcb_webhook_log('info', 'Lead captured: ' . $email_hash);
dcb_webhook_log('error', 'Webhook failed: ' . $error);
```

---

## 🐛 Troubleshooting

### "Formular erscheint nicht"

**Prüfen:**
1. Console: `window.DualChatbotWebhooks` vorhanden?
2. Network Tab: `chatbot-webhooks.js` geladen (200)?
3. Keyword korrekt? (z.B. "kontakt" nicht "Contact")

**Fix:**
```javascript
// Browser Console
console.log(window.DualChatbotWebhooks);  // Muss Object sein
```

### "Submit funktioniert nicht"

**Prüfen:**
1. Network Tab: POST-Request gesendet?
2. Nonce gültig? (Console: `DualChatbotConfig.nonce`)
3. Rate Limit erreicht?

**Fix:**
```javascript
// Nonce neu laden (Seite refreshen)
location.reload();
```

### "Styling falsch"

**Prüfen:**
1. `chatbot-webhooks.css` geladen?
2. Theme-Class auf `<body>`? (`dual-chatbot-theme-light`)
3. CSS-Variable gesetzt? (`--dual-chatbot-primary`)

**Fix:**
```css
/* Browser DevTools: Computed Styles prüfen */
.dcb-btn-primary {
  background-color: var(--dual-chatbot-primary, #0066cc);
}
```

---

## 📚 Weitere Dokumentation

- **Backend-Integration:** `docs/WEBHOOKS.md`
- **REST API:** `DEVELOPERS.md`
- **Analytics:** `PRIVACY.md`

---

## ✅ Zusammenfassung

**Neue Komponenten:**
- `chatbot-webhooks.js` (JavaScript-Modul)
- `chatbot-webhooks.css` (Styles)

**Änderungen:**
- `dual-chatbot-plugin.php` (Asset Enqueue)
- `chatbot.js` (Interceptor-Integration)

**Features:**
- ✅ Lead Capture (FAQ-Bot)
- ✅ Event Registration (Advisor-Bot)
- ✅ Keyword-Erkennung
- ✅ Responsive Design
- ✅ Accessibility
- ✅ Error Handling

**Status:** 🟢 **PRODUKTIONSBEREIT**
