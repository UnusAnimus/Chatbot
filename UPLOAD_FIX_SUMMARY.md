# Behobene Upload- und Queue-Probleme

## Problembeschreibung
1. **Nur eine Datei hochladbar**: Trotz `multiple: true` im Frontend wurde nur eine Datei verarbeitet
2. **Status bleibt in "Warteschlange" hängen**: Dokumente werden nicht verarbeitet
3. **Löschen funktioniert nicht**: Dokumente in Warteschlange können nicht gelöscht werden

## Implementierte Fixes

### 1. Multi-File-Upload Backend (rag-rest-api.php)
**Problem**: Der Upload-Handler verarbeitete nur `$files['file']` als einzelne Datei.

**Lösung**: 
- Erkennt automatisch, ob ein oder mehrere Files hochgeladen wurden
- Iteriert über alle Dateien
- Erstellt für jede Datei einen eigenen Datenbank-Eintrag und Queue-Job
- Gibt detaillierte Zusammenfassung zurück (Anzahl erfolgreich, Fehler)

**Code-Änderung**:
```php
// Vorher: $file = $files['file'];
// Nachher: Prüft ob Array (mehrere) oder einzelne Datei
if ( isset( $files['file']['name'] ) && is_array( $files['file']['name'] ) ) {
    // Multiple files: Restructure array
    for ( $i = 0; $i < $file_count; $i++ ) { ... }
} else {
    // Single file
    $uploaded_files[] = $files['file'];
}
```

### 2. Verbesserte Delete-Funktion (rag-rest-api.php)
**Problem**: Queue-Jobs für gelöschte Dokumente blieben in der Warteschlange.

**Lösung**:
- Löscht zuerst alle Queue-Einträge für das Dokument
- Löscht Embeddings nur wenn Status = 'processed'
- Entfernt Chunks, Dokument und Datei

**Code-Änderung**:
```php
// Neu hinzugefügt:
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->prefix}dcb_queue 
         WHERE job_type IN ('process_upload', 'reindex_doc') 
         AND payload_json LIKE %s",
        '%"doc_id":' . $doc_id . '%'
    )
);
```

### 3. Schnellere Queue-Verarbeitung (queue-worker.php)
**Problem**: Queue wurde nur stündlich verarbeitet → lange Wartezeiten.

**Lösung**:
- Neues Cron-Intervall "dcb_5min" (alle 5 Minuten)
- Automatische Verarbeitung alle 5 Minuten statt 60 Minuten

**Code-Änderung**:
```php
// Vorher: wp_schedule_event( time(), 'hourly', 'dcb_process_queue' );
// Nachher: wp_schedule_event( time(), 'dcb_5min', 'dcb_process_queue' );
```

### 4. Manueller Queue-Trigger (rag-rest-api.php)
**Problem**: Admins mussten warten, bis Cron ausgelöst wird.

**Lösung**:
- Neuer REST-Endpunkt `/process-queue`
- Button "🔄 Queue" im Admin-Interface
- Verarbeitet sofort bis zu 10 Jobs

**Neuer Endpunkt**:
```php
public function handle_process_queue( $request ) {
    $limit = absint( $request->get_param( 'limit' ) ) ?: 10;
    $processed = DCB_Queue_Worker::process_queue( $limit );
    // ...
}
```

### 5. Frontend-Verbesserungen (admin.js)
**Änderungen**:
- Upload-Response zeigt Anzahl hochgeladener Dateien
- Fehler werden detailliert angezeigt
- "🔄 Queue"-Button zum manuellen Triggern
- Auto-Reload nach Queue-Verarbeitung

## Testen der Fixes

### Multi-File-Upload testen:
1. Navigiere zu: **Admin → Dual Chatbot → Wissensverwaltung → Dokumente (RAG)**
2. Klicke auf "📤 Hochladen"
3. Wähle **mehrere PDF/TXT/DOCX-Dateien** aus (z.B. 3-5 Dateien)
4. Klicke "Hochladen"
5. ✅ **Erwartetes Ergebnis**: "3 Datei(en) erfolgreich hochgeladen..."

### Queue-Verarbeitung testen:
1. Nach Upload → Status sollte "In Warteschlange" sein
2. Klicke auf "🔄 Queue"-Button
3. Warte 2-3 Sekunden → Seite lädt neu
4. ✅ **Erwartetes Ergebnis**: Status ändert sich zu "Verarbeitet"

### Löschen testen:
1. Wähle ein Dokument mit Status "In Warteschlange"
2. Klicke auf 🗑️-Button
3. Bestätige Löschung
4. ✅ **Erwartetes Ergebnis**: Dokument wird sofort entfernt

## Automatische Queue-Verarbeitung

Das System verarbeitet die Queue nun automatisch:
- **Intervall**: Alle 5 Minuten (statt 1 Stunde)
- **Cron-Job**: `dcb_process_queue`
- **Jobs pro Durchlauf**: 5

### Queue-Status überprüfen:
```bash
# WordPress Cron-Status
wp cron event list

# Queue manuell verarbeiten (WP-CLI)
wp eval "DCB_Queue_Worker::process_queue(10);"
```

## Bekannte Einschränkungen

1. **WP Cron**: Funktioniert nur bei Website-Traffic. Für garantierte Verarbeitung echten Server-Cron verwenden:
   ```bash
   */5 * * * * cd /pfad/zu/wordpress && wp cron event run --due-now
   ```

2. **Große Dateien**: PDF > 10 MB werden abgelehnt (konfigurierbar in `dcb_max_upload_mb`)

3. **Zeitlimit**: Sehr große Dokumente (>100 Seiten) können PHP-Timeout auslösen

## Weitere Verbesserungen (Optional)

### Echtzeit-Status-Updates:
Frontend könnte Polling implementieren:
```javascript
// Alle 3 Sekunden Status prüfen
setInterval(function() {
    if (hasQueuedDocs) {
        loadDocuments();
    }
}, 3000);
```

### Progress-Anzeige:
Queue-Worker könnte Fortschritt in Datenbank speichern:
```sql
ALTER TABLE wp_dcb_queue ADD COLUMN progress INT DEFAULT 0;
```

## Deployment

1. **Keine Datenbank-Migration nötig** (alle Tabellen existieren bereits)
2. **Cron neu schedulen**:
   ```php
   wp_clear_scheduled_hook('dcb_process_queue');
   dcb_schedule_queue_processing();
   ```
3. **JavaScript neu kompilieren**:
   ```bash
   npm run build
   ```

## Changelog-Eintrag

```markdown
## [1.0.1] - 2025-10-15

### Fixed
- Multi-File-Upload: Mehrere Dokumente können nun gleichzeitig hochgeladen werden
- Queue-Verarbeitung: Intervall von 1 Stunde auf 5 Minuten reduziert
- Löschen in Warteschlange: Queue-Jobs werden beim Löschen entfernt
- Manueller Queue-Trigger: Button "🔄 Queue" für sofortige Verarbeitung

### Improved
- Upload-Feedback: Zeigt Anzahl erfolgreich hochgeladener Dateien
- Error-Handling: Detaillierte Fehlermeldungen bei Upload-Problemen
```

---

**Datum**: 2025-10-15  
**Version**: 1.0.1  
**Getestet**: ✅ Lokal (XAMPP)
