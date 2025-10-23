<?php
/**
 * Direkte DB-Prüfung ohne WordPress
 */

// DB-Credentials (anpassen falls nötig)
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'wordpress';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "🔍 Direkte Datenbank-Prüfung\n";
    echo str_repeat('=', 80) . "\n\n";
    
    // 1. Prüfe Dokumente
    echo "1️⃣  Dokumente in Wissensdatenbank:\n";
    $stmt = $pdo->query("SELECT id, title, bot_type, created_at FROM wp_chatbot_knowledge ORDER BY id DESC LIMIT 10");
    $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($docs)) {
        echo "❌ KEINE DOKUMENTE GEFUNDEN!\n";
        echo "   Problem: Es wurden keine Statuten hochgeladen.\n";
        echo "   Lösung: Gehe zu WP-Admin > Dual Chatbot > Wissens-DB und lade die Statuten hoch.\n\n";
        exit(1);
    }
    
    echo "Gefundene Dokumente: " . count($docs) . "\n\n";
    foreach ($docs as $doc) {
        echo "  📄 Doc #{$doc['id']}: {$doc['title']} ({$doc['bot_type']})\n";
    }
    echo "\n";
    
    // 2. Prüfe Chunks für jedes Dokument
    echo "2️⃣  Chunks pro Dokument:\n";
    foreach ($docs as $doc) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN embedding IS NOT NULL AND embedding != '' THEN 1 ELSE 0 END) as with_emb FROM wp_rag_chunks WHERE document_id = ?");
        $stmt->execute([$doc['id']]);
        $counts = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo "  📄 {$doc['title']}: {$counts['total']} Chunks, {$counts['with_emb']} mit Embeddings\n";
        
        if ($counts['total'] == 0) {
            echo "     ❌ PROBLEM: Keine Chunks! Dokument nicht verarbeitet.\n";
        } elseif ($counts['with_emb'] == 0) {
            echo "     ❌ PROBLEM: Keine Embeddings! OpenAI-Verarbeitung fehlgeschlagen.\n";
        }
    }
    echo "\n";
    
    // 3. Suche nach § 1 in Chunks
    echo "3️⃣  Suche nach '§ 1' in Chunks:\n";
    $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM wp_rag_chunks WHERE bot_type = 'advisor' AND (chunk_text LIKE '%§ 1%' OR chunk_text LIKE '%§1%')");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "Chunks mit '§ 1': {$result['cnt']}\n\n";
    
    if ($result['cnt'] == 0) {
        echo "❌ KEIN § 1 in den Chunks gefunden!\n";
        echo "   Entweder sind die Statuten nicht hochgeladen oder § 1 ist nicht enthalten.\n\n";
    } else {
        echo "✅ § 1 ist vorhanden!\n";
        
        // Zeige ein Beispiel
        $stmt = $pdo->query("SELECT c.chunk_text, k.title FROM wp_rag_chunks c INNER JOIN wp_chatbot_knowledge k ON c.document_id = k.id WHERE c.bot_type = 'advisor' AND (c.chunk_text LIKE '%§ 1%' OR c.chunk_text LIKE '%§1%') LIMIT 1");
        $example = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($example) {
            echo "\nBeispiel aus '{$example['title']}':\n";
            $pos = stripos($example['chunk_text'], '§');
            if ($pos !== false) {
                $excerpt = substr($example['chunk_text'], max(0, $pos - 50), 400);
                echo "..." . $excerpt . "...\n";
            }
        }
        echo "\n";
    }
    
    // 4. Prüfe ob Embeddings existieren
    echo "4️⃣  Embedding-Status:\n";
    $stmt = $pdo->query("SELECT COUNT(*) as total, SUM(CASE WHEN embedding IS NOT NULL AND embedding != '' THEN 1 ELSE 0 END) as with_emb FROM wp_rag_chunks WHERE bot_type = 'advisor'");
    $emb_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $percentage = $emb_stats['total'] > 0 ? round(($emb_stats['with_emb'] / $emb_stats['total']) * 100) : 0;
    
    echo "Total Advisor-Chunks: {$emb_stats['total']}\n";
    echo "Mit Embeddings: {$emb_stats['with_emb']} ({$percentage}%)\n\n";
    
    if ($percentage < 100) {
        echo "⚠️ Nicht alle Chunks haben Embeddings!\n";
        echo "   {$emb_stats['total']} Chunks, aber nur {$emb_stats['with_emb']} mit Embeddings.\n\n";
    } else {
        echo "✅ Alle Chunks haben Embeddings!\n\n";
    }
    
    // Zusammenfassung
    echo str_repeat('=', 80) . "\n";
    echo "📊 ZUSAMMENFASSUNG:\n\n";
    
    if (empty($docs)) {
        echo "❌ HAUPTPROBLEM: Keine Dokumente hochgeladen!\n";
        echo "   Lösung: Statuten in WP-Admin hochladen.\n";
    } elseif ($emb_stats['total'] == 0) {
        echo "❌ HAUPTPROBLEM: Dokumente vorhanden, aber keine Chunks!\n";
        echo "   Lösung: Dokumente neu hochladen (Chunking funktioniert nicht).\n";
    } elseif ($emb_stats['with_emb'] == 0) {
        echo "❌ HAUPTPROBLEM: Chunks vorhanden, aber keine Embeddings!\n";
        echo "   Lösung: Prüfe OpenAI API Key und lade Dokumente neu hoch.\n";
    } elseif ($result['cnt'] == 0) {
        echo "⚠️ PROBLEM: Keine Chunks mit '§ 1' gefunden!\n";
        echo "   Lösung: Prüfe ob die hochgeladene PDF wirklich die Statuten enthält.\n";
    } else {
        echo "✅ ALLES OK! Statuten sind in der DB und haben Embeddings.\n";
        echo "   Wenn der Bot trotzdem keine Antwort gibt, liegt es am RAG-Matching.\n";
        echo "   Teste mit dem Diagnose-Script oder prüfe die Logs.\n";
    }
    
    echo "\n";
    
} catch (PDOException $e) {
    echo "❌ DB-Fehler: " . $e->getMessage() . "\n";
    exit(1);
}
