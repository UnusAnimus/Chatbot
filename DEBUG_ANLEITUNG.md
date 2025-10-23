# Debug-Anleitung: Form Submission 404

## Wenn Form Submission immer noch "Route nicht gefunden" zeigt:

### 1. Browser DevTools öffnen
- **Chrome/Edge**: F12 oder Rechtsklick → "Untersuchen"
- Tab **"Network"** (Netzwerk) öffnen

### 2. Formular absenden
- Im Chatbot: "Ich brauche Kontakt" → Formular ausfüllen → Absenden
- In DevTools auf den **failed request** (rot markiert) klicken

### 3. Folgende Infos kopieren:

**Request URL:** (sollte sein: `http://localhost/wordpress/wp-json/chatbot/v1/capture_lead`)
```
[URL hier einfügen]
```

**Request Method:** (sollte sein: POST)
```
[Methode hier einfügen]
```

**Status Code:** (aktuell: 404)
```
[Status hier einfügen]
```

**Request Headers:**
```
[Headers hier einfügen - besonders Content-Type und X-WP-Nonce]
```

**Request Payload (Body):**
```
[JSON payload hier einfügen]
```

**Response:**
```
[Response body hier einfügen]
```

### 4. JavaScript Console überprüfen
- Tab **"Console"** in DevTools
- Alle Fehler/Warnungen kopieren

### 5. Datei überprüfen
Öffnen Sie im Browser:
```
http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/assets/js/chatbot-webhooks.js
```

Suchen Sie nach dieser Zeile (ca. Zeile 230):
```javascript
const url = `${DualChatbotConfig.restUrl}chatbot/v1/capture_lead`;
```

Kopieren Sie die **komplette submitLeadCapture Funktion** (Zeilen 220-245).

## Mögliche Probleme & Lösungen:

### Problem A: Falsche URL
**Symptom**: URL ist nicht `http://localhost/wordpress/wp-json/chatbot/v1/capture_lead`

**Lösung**: `DualChatbotConfig.restUrl` ist falsch. Prüfen Sie in der Konsole:
```javascript
console.log(DualChatbotConfig.restUrl);
```

### Problem B: GET statt POST
**Symptom**: Request Method ist "GET" statt "POST"

**Lösung**: JavaScript-Fehler verhindert fetch(). Konsole prüfen.

### Problem C: OPTIONS Request (CORS)
**Symptom**: Request Method ist "OPTIONS" vor dem eigentlichen POST

**Lösung**: Credentials Problem. Prüfen Sie `credentials: 'same-origin'` in fetch().

### Problem D: 404 trotz korrekter URL
**Symptom**: URL ist korrekt, aber 404 Response

**Lösung**: 
1. Rewrite Rules erneut flushen: `http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/flush-rewrite-rules.php`
2. WordPress Permalinks neu speichern: Admin → Einstellungen → Permalinks → "Änderungen speichern"

### Problem E: Browser cached alte Version
**Symptom**: JavaScript-Code zeigt alte Version ohne `credentials: 'same-origin'`

**Lösung**:
1. Strg+Shift+Entf → Cache komplett leeren
2. ODER: Incognito/Private Browsing Mode verwenden
3. ODER: Hard Refresh auf chatbot-webhooks.js: Strg+F5

## Quick Test:
Öffnen Sie Browser Console und führen Sie aus:
```javascript
fetch('http://localhost/wordpress/wp-json/chatbot/v1/capture_lead', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': DualChatbotConfig.nonce
  },
  credentials: 'same-origin',
  body: JSON.stringify({
    name: 'Console Test',
    email: 'test@example.com',
    interest: 'Debug Test'
  })
})
.then(r => r.json())
.then(d => console.log('SUCCESS:', d))
.catch(e => console.error('ERROR:', e));
```

**Erwartetes Ergebnis:**
```json
{
  "success": true,
  "message": "Vielen Dank für Ihr Interesse! Wir werden uns in Kürze bei Ihnen melden."
}
```
