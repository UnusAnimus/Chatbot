# 🔍 SOFORT-DEBUG: Webhook Integration

## Problem
Nachricht "Ich brauche Kontakt" triggert kein Formular → Bot antwortet normal

---

## ✅ Schnell-Checks (5 Minuten)

### 1. Browser Cache leeren
```
Strg + Shift + R
(oder Strg + F5)
```

### 2. WordPress-Seite öffnen
```
http://localhost/wordpress/
```

### 3. Browser Console öffnen (F12)

**Erwartete Ausgabe beim Chatbot-Öffnen:**
```
[Dual Chatbot Webhooks] Initialized
```

**Falls NICHT vorhanden:**
→ Webhook-Modul wurde nicht geladen! Siehe Schritt 4.

### 4. In Console eingeben:
```javascript
window.DualChatbotWebhooks
```

**Erwartung:**
```javascript
{
  interceptMessage: ƒ interceptMessage(message, botType),
  showLeadForm: ƒ (),
  showEventForm: ƒ (eventName)
}
```

**Falls `undefined`:**
→ `chatbot-webhooks.js` wurde nicht geladen!

---

## 🛠️ Fix: Webhook-Modul wird nicht geladen

### Option 1: Plugin neu aktivieren
1. WordPress Admin → Plugins
2. "Dual Chatbot" **deaktivieren**
3. "Dual Chatbot" **aktivieren**
4. Browser Cache leeren (Strg+Shift+R)
5. Erneut testen

### Option 2: Permalinks neu generieren
1. WordPress Admin → Einstellungen → **Permalinks**
2. Unten: **Änderungen speichern** klicken
3. Browser Cache leeren
4. Erneut testen

### Option 3: Manuelle Asset-Prüfung
```javascript
// Browser Console
Array.from(document.scripts).map(s => s.src).filter(s => s.includes('webhook'))
```

**Erwartung:**
```
[
  "http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/assets/js/chatbot-webhooks.js?ver=..."
]
```

**Falls leeres Array `[]`:**
→ Asset wird nicht enqueued! Prüfen Sie `dual-chatbot-plugin.php` Zeile ~865

---

## 🧪 Live-Test: Keyword-Erkennung

### Test in Browser Console:
```javascript
// Formular manuell öffnen (sollte im Chat erscheinen)
window.DualChatbotWebhooks.showLeadForm();
```

**Erwartung:**
- Lead-Formular erscheint im Chatbot
- Mit Feldern: Name, E-Mail, Interesse

**Falls Fehler:**
```javascript
// Chat-Bereich prüfen
document.querySelector('.dual-chatbot-chat-area')
```
→ Sollte ein Element zurückgeben, nicht `null`

### Test: Intercept-Funktion direkt
```javascript
// Keyword-Check testen
window.DualChatbotWebhooks.interceptMessage('Ich brauche Kontakt', 'faq')
```

**Erwartung:**
- Console-Log: `[Dual Chatbot Webhooks] interceptMessage called: ...`
- Console-Log: `[Dual Chatbot Webhooks] Lead keyword detected!`
- Rückgabe: `true`
- Quick Reply Buttons erscheinen im Chat

---

## 📋 Debug-Checklist

### Console-Logs prüfen

**Nach "Ich brauche Kontakt" eingeben, sollten erscheinen:**
```
[DEBUG] sendMessage called, advisorMode: false, text: Ich brauche Kontakt
[DEBUG] Webhook module found, checking for keywords...
[Dual Chatbot Webhooks] interceptMessage called: {message: "Ich brauche Kontakt", botType: "faq"}
[Dual Chatbot Webhooks] Checking lead keywords: {message: "ich brauche kontakt", found: true}
[Dual Chatbot Webhooks] Lead keyword detected!
[DEBUG] Intercepted: true
```

**Wenn einer dieser Logs fehlt:**

| Fehlender Log | Problem | Lösung |
|--------------|---------|--------|
| `Webhook module found` | `chatbot.js` nicht aktualisiert | Browser-Cache leeren |
| `interceptMessage called` | Funktion nicht verfügbar | Webhook-Modul fehlt |
| `found: true` | Keywords nicht erkannt | Keyword-Liste prüfen |
| `Intercepted: true` | Rückgabewert fehlt | Logik-Fehler |

---

## 🔧 Weitere Debug-Tools

### Test-Page verwenden
```
http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-webhook-integration.html
```

**Funktionen:**
1. ✅ Plugin-Status prüfen
2. ✅ Webhook-Modul prüfen
3. ✅ DualChatbotConfig prüfen
4. ✅ Keywords anzeigen
5. ✅ Formulare manuell öffnen
6. ✅ Interceptor testen
7. ✅ Assets prüfen

### Network Tab prüfen
1. **F12** → **Network** Tab
2. Filter: **JS**
3. Seite neu laden
4. Suchen: `chatbot-webhooks.js`

**Status sollte `200` sein**

Falls `404`:
→ Datei existiert nicht oder falscher Pfad

Falls nicht in Liste:
→ Asset wird nicht enqueued

---

## 🐛 Bekannte Probleme & Lösungen

### Problem 1: "Webhook module not loaded"
**Ursache:** `chatbot-webhooks.js` wird nicht geladen

**Lösung:**
```bash
# Datei existiert?
ls assets/js/chatbot-webhooks.js

# Sollte: chatbot-webhooks.js anzeigen
```

Falls nicht existiert:
→ Datei wurde nicht erstellt! Gehen Sie zurück zu "Try Again"

### Problem 2: Formular erscheint, aber doppelt
**Ursache:** User-Nachricht wird zweimal hinzugefügt

**Lösung:** Bereits gefixt in neuester Version (`chatbot.js` Zeile ~734)

### Problem 3: Bot antwortet normal (kein Intercept)
**Ursache:** Keyword nicht erkannt ODER Interceptor wird nicht aufgerufen

**Debug:**
```javascript
// Console
window.DualChatbotWebhooks.interceptMessage('kontakt', 'faq')
// Sollte: true zurückgeben
```

Falls `false`:
→ Keyword-Liste prüfen (`chatbot-webhooks.js` Zeile ~24)

---

## ✅ Wenn alles funktioniert

**Erwartetes Verhalten:**
1. User tippt: `"Ich brauche Kontakt"`
2. User-Nachricht erscheint im Chat
3. Console-Logs zeigen Keyword-Erkennung
4. Bot zeigt Quick Reply: [✓ Ja, bitte] [✗ Nein, danke]
5. Klick "Ja, bitte" → Formular erscheint
6. Formular ausfüllen → Submit
7. Success: "Vielen Dank! Wir melden uns bei Ihnen."
8. Webhook.site empfängt Payload

**Falls NICHT:**
→ Öffnen Sie `test-webhook-integration.html` für detaillierte Diagnose

---

## 🚨 Letzte Notlösung

Falls nichts funktioniert:

### 1. Alle Dateien neu erstellen
```powershell
cd C:\xampp\htdocs\wordpress\wp-content\plugins\dual-chatbot-plugin-main

# Backup erstellen
Copy-Item assets/js/chatbot.js assets/js/chatbot.js.backup
Copy-Item dual-chatbot-plugin.php dual-chatbot-plugin.php.backup

# Neu erstellen lassen (in Chat: "Erstelle chatbot-webhooks.js neu")
```

### 2. WordPress Debug aktivieren
```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('SCRIPT_DEBUG', true);
```

### 3. PHP Error Log prüfen
```
wp-content/debug.log
```

---

## 📞 Support-Info sammeln

**Vor dem Fragen bitte bereitstellen:**

1. **Browser Console Output** (kompletter Text)
2. **Network Tab Screenshot** (zeige `chatbot-webhooks.js`)
3. **Asset-Check Ausgabe:**
   ```javascript
   Array.from(document.scripts).map(s => s.src).join('\n')
   ```
4. **Webhook-Check:**
   ```javascript
   typeof window.DualChatbotWebhooks
   ```
5. **Test-Page Ergebnisse** (alle 7 Tests)

---

**Erstellt:** 2025-01-10  
**Für:** Dual Chatbot Plugin v1.1.0  
**Kontext:** Webhook Frontend-Integration Debugging
