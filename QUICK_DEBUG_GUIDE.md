# 🔍 SCHNELLE DIAGNOSE-ANLEITUNG

## ✅ Schritt 1: Browser DevTools öffnen

1. **F12 drücken** in Edge/Chrome
2. **Network-Tab** öffnen
3. Filter auf **"Fetch/XHR"** setzen

## ✅ Schritt 2: Fehler reproduzieren

1. Einstellungen ändern (z.B. Checkbox aktivieren)
2. **"Änderungen speichern"** klicken
3. Im Network-Tab suchen nach: **`POST /wp-json/dual-chatbot/v1/settings`**

## ✅ Schritt 3: Request analysieren

### **Wenn Status = 500:**

**Klicke auf den Request → Tabs:**

**A) Headers-Tab:**
```
General:
  Request URL: http://192.168.0.25/wp-json/dual-chatbot/v1/settings
  Request Method: POST
  Status Code: 500 Internal Server Error  ← DAS IST DER FEHLER
```

**B) Payload-Tab:**
```json
{
  "enabled": "1",
  "faqEnabled": "1",
  "openaiKey": "••••sk-abc",
  "privacyNotice": "Test"  ← Neue Felder
}
```

**C) Response-Tab:**
```json
{
  "code": "rest_no_route",
  "message": "Keine Route gefunden",
  "data": {
    "status": 404
  }
}
```
ODER
```html
<br />
<b>Fatal error</b>: Uncaught Error: Undefined constant ...
```

**D) Console-Tab (im Browser):**
```
POST http://192.168.0.25/wp-json/dual-chatbot/v1/settings 500 (Internal Server Error)
```

---

## 🎯 MÖGLICHE FEHLER-SZENARIEN:

### **Szenario A: Status 500 + HTML-Response**
→ **PHP Fatal Error** → Konstanten fehlen (bereits gefixed!)

### **Szenario B: Status 404 + "rest_no_route"**
→ **Permalinks Problem** → Fix:
```
WordPress Admin → Einstellungen → Permalinks → "Speichern"
```

### **Szenario C: Status 403 + "rest_forbidden"**
→ **Nonce-Problem** → Fix:
```
Seite neu laden (F5), erneut versuchen
```

### **Szenario D: Status 200 aber keine Änderung**
→ **Sanitizer Problem** → Fix:
```php
// In rest-api.php Debug-Logging hinzufügen
```

---

## 🔧 SOFORT-CHECK:

### **Test 1: REST-API grundsätzlich erreichbar?**
```powershell
# In PowerShell ausführen:
curl http://192.168.0.25/wp-json/

# Erwartete Ausgabe: JSON mit WordPress-Routen
```

### **Test 2: Plugin-Namespace erreichbar?**
```powershell
curl http://192.168.0.25/wp-json/dual-chatbot/v1/

# Erwartete Ausgabe: JSON mit Plugin-Routes
```

### **Test 3: Settings GET funktioniert?**
```powershell
# Nonce aus Browser DevTools holen (siehe unten)
curl -H "X-WP-Nonce: DEIN_NONCE_HIER" http://192.168.0.25/wp-json/dual-chatbot/v1/settings

# Erwartete Ausgabe: JSON mit allen Settings
```

---

## 📝 WIE FINDE ICH DEN NONCE?

1. **DevTools → Network-Tab**
2. Beliebige Anfrage an `/wp-json/...` anklicken
3. **Headers-Tab → Request Headers**
4. Suchen nach: `X-WP-Nonce: abc123def456...`
5. Kopieren für Tests

---

## 🚨 WENN NICHTS FUNKTIONIERT:

### **Notfall-Reset:**

```powershell
# 1. Alle Plugins außer Dual-Chatbot deaktivieren
wp plugin deactivate --all --allow-root
wp plugin activate dual-chatbot --allow-root

# 2. Permalinks neu speichern
wp rewrite flush --allow-root

# 3. Cache leeren
wp cache flush --allow-root

# 4. Erneut testen
```

---

## 📋 CHECKLISTE FÜR SCREENSHOT:

Bitte mache **3 Screenshots**:

### **Screenshot 1: Network-Tab**
- F12 → Network → Fetch/XHR Filter
- Einstellungen speichern
- Screenshot vom **POST /wp-json/.../settings** Request
- **Zeige mir: Status Code + Response**

### **Screenshot 2: Console-Tab**
- F12 → Console
- Scrolle ganz nach unten
- Screenshot von allen **ROTEN** Fehlern
- **Warnings (gelb/orange) ignorieren**

### **Screenshot 3: WordPress Debug-Log**
```powershell
# In PowerShell ausführen:
Get-Content C:\xampp\htdocs\wordpress\wp-content\debug.log -Tail 50

# Mache Screenshot vom Output
```

---

## 🎯 VERMUTUNG:

Basierend auf deinem Screenshot sehe ich **nur Deprecation-Warnings**, aber:
- ❌ **Kein 500-Fehler sichtbar**
- ❌ **Kein roter Error sichtbar**
- ✅ **Nur gelbe Warnings (harmlos)**

**Möglichkeit 1:** Der Fehler ist bereits behoben durch die Konstanten-Fixes!

**Möglichkeit 2:** Der Fehler tritt nur beim **Speichern** auf, nicht beim Laden.

---

## ✅ NÄCHSTER SCHRITT:

**Teste bitte folgendes:**

1. **Seite neu laden** (F5)
2. **DevTools öffnen** (F12)
3. **Network-Tab** öffnen
4. **Einstellung ändern** (z.B. Checkbox)
5. **"Speichern" klicken**
6. **Screenshot vom Network-Tab** während/nach dem Speichern
7. **Schicke mir den Screenshot**

Dann kann ich dir **genau** sagen, was das Problem ist! 🎯
