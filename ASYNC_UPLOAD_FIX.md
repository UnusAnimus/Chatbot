# Asynchroner Upload - Fix für Browser-Freeze

## Problem
Upload friert bei 100% ein, Browser muss neu geladen werden. Grund: Synchrone Chunk-Erstellung mit 100+ OpenAI API-Calls dauert mehrere Minuten.

## Lösung
**Asynchroner Upload mit Queue-System**

### Was wurde geändert?

#### 1. Upload-Funktion (`includes/rag-rest-api.php`)
- ❌ **Vorher**: Chunks sofort erstellen → 2-5 Minuten Wartezeit → Browser-Timeout
- ✅ **Jetzt**: Dokument speichern → Job in Queue → Sofortige Antwort (< 1 Sekunde)

```php
// Dokument wird gespeichert
$doc_id = $wpdb->insert_id;

// Job wird in Queue gestellt
$wpdb->insert(
    $wpdb->prefix . 'dcb_queue',
    array(
        'job_type'     => 'create_chunks',
        'payload_json' => wp_json_encode($job_data),
        'status'       => 'pending',
    )
);

// Hintergrund-Verarbeitung wird getriggert
$this->trigger_background_processing();

// Browser erhält sofort Erfolg-Antwort ✅
```

#### 2. Queue Worker (`includes/queue-worker.php`)
- Neue Methode `create_chunks_job()` hinzugefügt
- Verarbeitet `create_chunks` Job-Typ
- Erstellt Chunks und Embeddings im Hintergrund

#### 3. Hintergrund-Triggering
Neue Methoden in `Dual_Chatbot_RAG_REST_API`:
- `trigger_background_processing()` - Startet Queue-Verarbeitung
- `spawn_background_worker()` - Non-blocking HTTP-Request

## Workflow

```
1. User klickt "Hochladen"
   ↓
2. PDF wird gespeichert (wp_chatbot_knowledge)
   ↓
3. Job wird erstellt (wp_dcb_queue)
   ↓
4. Browser erhält SOFORT Erfolg → Kein Freeze! ✅
   ↓
5. Hintergrund-Worker startet automatisch
   ↓
6. Chunks werden erstellt (wp_rag_chunks)
   ↓
7. Embeddings werden via OpenAI generiert
   ↓
8. Fertig! (User refreshed Seite und sieht Chunks)
```

## Testing

### Test 1: System Check
```
http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-async-upload.php
```

Prüft:
- ✅ Klassen geladen
- ✅ Queue-Tabelle existiert
- ✅ Methoden vorhanden
- ✅ Queue-Status

### Test 2: Upload
1. Admin → Wissensverwaltung
2. Datei hochladen (z.B. Statuten.pdf)
3. **Erwartung**: Upload erfolgreich in < 1 Sekunde
4. Seite refreshen → Chunks sollten nach 30-60 Sekunden erscheinen

### Test 3: Queue Processing
```
http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-async-upload.php?process=1
```

Manuell Queue verarbeiten (zu Testzwecken).

## Monitoring

### Queue Status prüfen
```sql
SELECT * FROM wp_dcb_queue 
WHERE status = 'pending' 
ORDER BY created_at DESC;
```

### Chunk-Erstellung prüfen
```sql
SELECT 
    k.title,
    COUNT(c.id) as chunks
FROM wp_chatbot_knowledge k
LEFT JOIN wp_rag_chunks c ON c.document_id = k.id
GROUP BY k.id
ORDER BY k.uploaded_at DESC;
```

### Logs prüfen
```
wp-content/debug.log
```

Suche nach:
- `[UPLOAD] Document X queued for processing`
- `[QUEUE] Processing document X`
- `[QUEUE] Created X chunks`
- `[QUEUE] Completed: X chunks with embeddings`

## Automatische Verarbeitung

### Methode 1: WordPress Cron (empfohlen)
Queue wird alle 5 Minuten automatisch verarbeitet:
```php
wp_schedule_event( time(), 'dcb_5min', 'dcb_process_queue' );
```

### Methode 2: Sofort nach Upload
Non-blocking HTTP-Request startet Worker sofort:
```php
wp_remote_post( rest_url('dualchatbot/v1/process-queue'), [
    'blocking' => false,
    'timeout' => 0.01
]);
```

### Methode 3: Manuell
```php
DCB_Queue_Worker::process_queue( 10 );
```

## Vorteile

✅ **Kein Browser-Freeze** - Upload kehrt sofort zurück  
✅ **Bessere UX** - User kann weiterarbeiten  
✅ **Skalierbar** - Mehrere Uploads gleichzeitig möglich  
✅ **Fehlertoleranz** - Fehlerhafte Jobs werden 3× wiederholt  
✅ **Monitoring** - Queue-Status in Datenbank  
✅ **Performance** - Hintergrund-Verarbeitung belastet Browser nicht

## Troubleshooting

### Problem: Chunks werden nicht erstellt
**Diagnose:**
```php
// Prüfe Queue
SELECT * FROM wp_dcb_queue WHERE status = 'pending';
```

**Lösung:**
```php
// Manuell verarbeiten
http://localhost/.../test-async-upload.php?process=1
```

### Problem: Queue bleibt bei "running" hängen
**Grund:** PHP-Timeout während Verarbeitung

**Lösung:**
```sql
-- Status zurücksetzen
UPDATE wp_dcb_queue 
SET status = 'pending' 
WHERE status = 'running' 
AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE);
```

### Problem: Viele Failed Jobs
**Diagnose:**
```sql
SELECT last_error, COUNT(*) 
FROM wp_dcb_queue 
WHERE status = 'failed' 
GROUP BY last_error;
```

**Mögliche Ursachen:**
- OpenAI API Key fehlt/ungültig
- Rate Limit überschritten
- Speicher-Limit erreicht
- Netzwerk-Fehler

## Migration von altem System

Alte Uploads mit 0 Chunks reparieren:
```
http://localhost/.../repair-last-upload.php
```

Oder alle auf einmal:
```php
global $wpdb;
$docs = $wpdb->get_results("
    SELECT k.* 
    FROM wp_chatbot_knowledge k
    LEFT JOIN wp_rag_chunks c ON c.document_id = k.id
    WHERE c.id IS NULL
");

foreach ($docs as $doc) {
    $wpdb->insert($wpdb->prefix . 'dcb_queue', [
        'job_type' => 'create_chunks',
        'payload_json' => json_encode([
            'document_id' => $doc->id,
            'filename' => $doc->title,
            'bot_type' => $doc->bot_type,
            'content' => $doc->content
        ]),
        'status' => 'pending'
    ]);
}
```

## Nächste Schritte

1. ✅ Teste Upload im Admin
2. ✅ Beobachte debug.log
3. ✅ Prüfe Queue-Status
4. ✅ Verifiziere Chunk-Erstellung
5. ✅ Teste Bot mit "Was steht in § 1?"

---

**Implementiert:** 2025-10-20  
**Getestet:** Pending  
**Status:** Ready for Testing ✅
