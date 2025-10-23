# 🔧 Development Mode Aktivierung

Um während der Entwicklung **immer** die unminifizierten Assets zu laden, fügen Sie in Ihre `wp-config.php` hinzu:

```php
// Vor der Zeile "/* That's all, stop editing! */"
define('SCRIPT_DEBUG', true);
```

**Vorteile**:
- ✅ WordPress lädt immer `.css` und `.js` (nicht `.min.css`/`.min.js`)
- ✅ Besseres Debugging (unminified Code)
- ✅ Keine manuellen Löschungen nötig

**Location**: `c:\xampp\htdocs\wordpress\wp-config.php`

---

## Aktueller Status

✅ **Minifizierte Dateien wurden gelöscht**  
✅ WordPress lädt jetzt `chatbot.css` und `chatbot.js`  
✅ Alle UX-Verbesserungen sollten jetzt sichtbar sein

---

## Hard Refresh im Browser

Falls die Änderungen immer noch nicht sichtbar sind:

**Chrome/Edge**: `Ctrl + Shift + R` oder `Ctrl + F5`  
**Firefox**: `Ctrl + Shift + R` oder `Ctrl + F5`  
**Safari**: `Cmd + Shift + R`

Oder:
1. DevTools öffnen (F12)
2. Network Tab öffnen
3. "Disable cache" aktivieren
4. Seite neu laden

---

## Verifizierung

Im Browser DevTools → Network Tab:

**CSS sollte laden**:
```
chatbot.css?ver=1728282257  ← filemtime = 2025-10-07 05:04:17
```

**JS sollte laden**:
```
chatbot.js?ver=1728282325   ← filemtime = 2025-10-07 05:05:25
```

Die `?ver=` Parameter sind automatische Cache-Buster basierend auf der letzten Änderungszeit!

---

## Optional: Build-System verwenden

Wenn Sie die minifizierten Dateien neu generieren möchten:

```powershell
cd c:\xampp\htdocs\wordpress\wp-content\plugins\dual-chatbot-plugin
npm run build
```

Dies erstellt neue `.min.css` und `.min.js` Dateien mit Ihren Änderungen.
