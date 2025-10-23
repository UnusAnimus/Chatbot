# RAG Integration Plan - Schrittweise Implementierung

## Phase 1: Basis-Integration ✅ ABGESCHLOSSEN
- [x] State-Management erweitert (RAG_FAQ, RAG_MEMBERS)
- [x] scopeCounts erweitert
- [x] Upload-Modal States hinzugefügt

## Phase 2: Tab-Navigation (IN ARBEIT)
- [ ] 4 Tabs in Tab-Navigation einbauen
- [ ] Visuellen Trenner hinzufügen
- [ ] Badge-Counter für RAG-Tabs

## Phase 3: Content-Rendering
- [ ] renderRAGDocuments() Funktion erstellen
- [ ] renderTextEntries() Funktion (Refactoring bestehender Code)
- [ ] Dynamisches Switching zwischen beiden Views

## Phase 4: RAG API-Integration
- [ ] loadRAGDocuments() implementieren
- [ ] handleRAGUpload() implementieren
- [ ] handleRAGDelete() implementieren
- [ ] handleReindex() implementieren

## Phase 5: Upload-Modal
- [ ] RAGUploadModal Component erstellen
- [ ] File-Input mit Drag&Drop
- [ ] Progress-Bar
- [ ] Subscope-Feld

## Phase 6: Helper-Funktionen
- [ ] getFileIcon()
- [ ] getMimeLabel()
- [ ] getStatusColor()
- [ ] getStatusLabel()

## Phase 7: REST-API Anpassungen
- [ ] /doc/{id}/reindex Endpunkt hinzufügen
- [ ] /docs Endpunkt um Pagination erweitern
- [ ] Counts für RAG-Dokumente zurückgeben

---

## Aktueller Status
**Fehler bei großflächiger Änderung** - Rollback durchgeführt
**Neuer Ansatz:** Inkrementell, getestet, Step-by-Step

**Nächster Schritt:** Minimal Working Example - Nur Tab-Buttons hinzufügen ohne Funktionalität
