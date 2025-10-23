# Frontend-Integration: Webhook-Trigger in Chatbot

## Übersicht

Die Webhook-REST-Endpunkte sind jetzt verfügbar und müssen in das Frontend-Chatbot-UI integriert werden.

---

## 🎯 Integration-Punkte

### 1. FAQ-Bot: Lead Capture

**Wann triggern?**
- Nutzer fragt nach Beratungsgespräch
- Keywords: "kontakt", "beratung", "ansprechpartner", "mitglied werden"
- Nach Bestätigung durch Nutzer

**Implementierung in `assets/js/chatbot.js`**:

```javascript
// Lead Capture Flow
async function handleLeadCapture(name, email, interest) {
  try {
    const response = await fetch(`${DualChatbotConfig.restUrl}chatbot/v1/capture_lead`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': DualChatbotConfig.nonce
      },
      body: JSON.stringify({ name, email, interest })
    });
    
    const data = await response.json();
    
    if (data.success) {
      // Erfolgsbestätigung im Chat anzeigen
      addMessageToChat('bot', data.message);
    } else {
      // Fehler behandeln
      addMessageToChat('bot', 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.');
    }
  } catch (error) {
    console.error('Lead capture failed:', error);
  }
}
```

**UI-Flow Beispiel**:

```
Bot: "Möchten Sie von unserem Team kontaktiert werden?"
User: "Ja, gerne!"

Bot: "Perfekt! Bitte geben Sie Ihre Kontaktdaten ein:"

[Formular einblenden]
- Name: [Input]
- E-Mail: [Input]
- Interesse: [Dropdown: Mitgliedschaft / Förderprogramme / Allgemeine Info]
[Absenden-Button]

Bot: "Vielen Dank! Wir werden uns in Kürze bei Ihnen melden."
```

---

### 2. Advisor-Bot: Event Registration

**Wann triggern?**
- Nutzer möchte sich zu Event anmelden
- Keywords: "anmelden", "veranstaltung", "jahreshauptversammlung", "workshop"
- Nur für eingeloggte Mitglieder

**Implementierung in `assets/js/chatbot.js`**:

```javascript
// Event Registration Flow
async function handleEventRegistration(eventName, attendeeCount, message) {
  // Check if user is logged in
  if (!DualChatbotConfig.userId) {
    addMessageToChat('bot', 'Bitte loggen Sie sich ein, um sich zu Events anzumelden.');
    return;
  }
  
  try {
    const response = await fetch(`${DualChatbotConfig.restUrl}chatbot/v1/register_event`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': DualChatbotConfig.nonce
      },
      body: JSON.stringify({ 
        event_name: eventName, 
        attendee_count: attendeeCount,
        message: message 
      })
    });
    
    const data = await response.json();
    
    if (data.success) {
      addMessageToChat('bot', data.message);
    } else {
      addMessageToChat('bot', 'Anmeldung fehlgeschlagen. Bitte kontaktieren Sie unser Büro.');
    }
  } catch (error) {
    console.error('Event registration failed:', error);
  }
}
```

**UI-Flow Beispiel**:

```
User: "Ich möchte mich zur Jahreshauptversammlung anmelden"

Bot: "Gerne! Für wie viele Personen möchten Sie sich anmelden?"

User: "2 Personen"

Bot: "Möchten Sie noch etwas mitteilen?"

[Textfeld]
User: "Ich bringe meinen Partner mit"

Bot: "Vielen Dank! Ihre Anmeldung wurde registriert. Sie erhalten in Kürze eine Bestätigung per E-Mail."
```

---

## 🔧 Technische Details

### Vorhandene Config

Das Frontend hat bereits Zugriff auf:

```javascript
// In assets/js/chatbot.js verfügbar
window.DualChatbotConfig = {
  restUrl: 'https://example.com/wp-json/',
  nonce: 'abc123...',
  userId: 42, // oder 0 für nicht eingeloggt
  botType: 'faq' // oder 'advisor'
};
```

### Rate Limiting Handling

```javascript
async function apiCall(url, body) {
  try {
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': DualChatbotConfig.nonce
      },
      body: JSON.stringify(body)
    });
    
    // Handle rate limiting
    if (response.status === 429) {
      const retryAfter = response.headers.get('Retry-After');
      addMessageToChat('bot', `Bitte warten Sie ${retryAfter} Sekunden, bevor Sie es erneut versuchen.`);
      return null;
    }
    
    return await response.json();
  } catch (error) {
    console.error('API call failed:', error);
    return null;
  }
}
```

---

## 📋 TODO für Frontend-Entwickler

### FAQ-Bot Lead Capture

- [ ] Keyword-Detection für Lead-Anfragen implementieren
- [ ] Kontaktformular-UI erstellen (Name, E-Mail, Interesse)
- [ ] API-Call zu `/capture_lead` integrieren
- [ ] Erfolgs-/Fehler-Handling
- [ ] Rate-Limit-Handling (429 Response)

### Advisor-Bot Event Registration

- [ ] Keyword-Detection für Event-Anfragen implementieren
- [ ] Event-Auswahl-UI erstellen (Name, Personenanzahl, Nachricht)
- [ ] Login-Check vor Anmeldung
- [ ] API-Call zu `/register_event` integrieren
- [ ] Erfolgs-/Fehler-Handling
- [ ] Rate-Limit-Handling (429 Response)

### Testing

- [ ] FAQ-Bot: Lead-Capture-Flow testen
- [ ] Advisor-Bot: Event-Registration-Flow testen
- [ ] Rate Limiting testen (mehrfache Anfragen)
- [ ] Error-Handling testen (Netzwerkfehler, 400/500 Responses)
- [ ] Mobile-Responsiveness prüfen

---

## 🎨 UI-Vorschläge

### Lead-Capture-Formular

```html
<div class="dcb-lead-form">
  <h4>Kontaktdaten für Rückruf</h4>
  <input type="text" placeholder="Ihr Name" id="lead-name" required>
  <input type="email" placeholder="Ihre E-Mail" id="lead-email" required>
  <select id="lead-interest">
    <option value="">Worum geht es?</option>
    <option value="Mitgliedschaft">Mitgliedschaft</option>
    <option value="Förderprogramme">Förderprogramme</option>
    <option value="Allgemeine Anfrage">Allgemeine Anfrage</option>
  </select>
  <button onclick="submitLeadForm()">Absenden</button>
</div>
```

### Event-Registration-Formular

```html
<div class="dcb-event-form">
  <h4>Anmeldung: Jahreshauptversammlung 2025</h4>
  <label>Anzahl Personen:</label>
  <input type="number" min="1" max="10" value="1" id="event-attendees">
  <label>Nachricht (optional):</label>
  <textarea placeholder="Haben Sie besondere Wünsche?" id="event-message"></textarea>
  <button onclick="submitEventForm()">Jetzt anmelden</button>
</div>
```

---

## 🧪 Test-Szenarien

### Szenario 1: FAQ-Bot Lead Capture

1. User: "Ich interessiere mich für eine Mitgliedschaft"
2. Bot: "Möchten Sie von uns kontaktiert werden?"
3. User: "Ja"
4. Bot: [Formular einblenden]
5. User: [Füllt aus] Name: "Max", E-Mail: "max@test.com", Interesse: "Mitgliedschaft"
6. Bot: "Vielen Dank! Wir melden uns in Kürze."
7. **Erwartung**: E-Mail an `support@foerderverband.com` oder Webhook getriggert

### Szenario 2: Advisor-Bot Event Registration

1. User (eingeloggt): "Ich möchte zur JHV 2025"
2. Bot: "Für wie viele Personen?"
3. User: "2"
4. Bot: "Möchten Sie etwas mitteilen?"
5. User: "Bringe Partner mit"
6. Bot: "Anmeldung erfolgreich registriert!"
7. **Erwartung**: E-Mail mit Anmeldedaten oder Webhook getriggert

### Szenario 3: Rate Limiting

1. User: [Sendet 3x hintereinander Lead-Anfragen]
2. Bot: "Bitte warten Sie 300 Sekunden..."
3. **Erwartung**: 429 Response mit Retry-After Header

---

## 📦 Alternative: OpenAI Function Calling

Falls der Bot OpenAI's Function Calling nutzt:

```javascript
// In System Prompt oder Tools definieren
{
  "name": "capture_lead",
  "description": "Erfasse Kontaktdaten eines Interessenten",
  "parameters": {
    "type": "object",
    "properties": {
      "name": { "type": "string", "description": "Name des Interessenten" },
      "email": { "type": "string", "description": "E-Mail-Adresse" },
      "interest": { "type": "string", "description": "Interessengebiet" }
    },
    "required": ["name", "email"]
  }
}

{
  "name": "register_event",
  "description": "Melde ein Mitglied zu einer Veranstaltung an",
  "parameters": {
    "type": "object",
    "properties": {
      "event_name": { "type": "string", "description": "Name der Veranstaltung" },
      "attendee_count": { "type": "integer", "description": "Anzahl Personen" },
      "message": { "type": "string", "description": "Optionale Nachricht" }
    },
    "required": ["event_name"]
  }
}
```

Dann kann OpenAI automatisch entscheiden, wann diese Functions aufgerufen werden sollen.

---

## 📞 Support

Bei Fragen zur Integration:
- **Backend-Endpunkte**: Siehe `docs/WEBHOOKS.md`
- **REST API**: `includes/rest-api.php` (Zeilen 2119-2256)
- **Frontend-Beispiele**: Siehe oben

---

**Status**: ⏳ WARTET AUF FRONTEND-INTEGRATION  
**Backend**: ✅ FERTIG  
**Nächster Schritt**: Frontend-Entwickler implementiert UI-Flows
