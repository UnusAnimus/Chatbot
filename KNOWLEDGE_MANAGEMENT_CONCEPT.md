# 📚 Knowledge Management Konzept - Förderverband Chatbot

## Überblick

Der Members-Chatbot soll als **intelligenter Vereinsassistent** fungieren, der Mitglieder bei der Vereinsführung unterstützt.

---

## 🗂️ Dokument-Kategorien (via `subscope` Feld)

### 1. **Statuten** (`subscope: 'statutes'`)
- **Beispiele**: Statuten-Alexander-Gerner.pdf, Statuten-Alina-Tutzer.pdf
- **Zweck**: Rechtliche Grundlagen der Mitgliedsvereine
- **Retrieval-Priorität**: HOCH (exakte Paragraphen-Zitate erforderlich)
- **Aktualisierung**: Selten, nur bei offiziellen Änderungen

### 2. **Praxishandbücher** (`subscope: 'handbooks'`)
- **Beispiele**: 
  - Vereinsführung-Leitfaden.pdf
  - Buchhaltung-für-Vereine.pdf
  - Mitgliederverwaltung-Best-Practices.pdf
  - Veranstaltungsorganisation.pdf
- **Zweck**: Praktische Anleitungen für Vereinsarbeit
- **Retrieval-Priorität**: MITTEL (kontextbasiert)
- **Aktualisierung**: Jährlich oder bei Bedarf

### 3. **Beschlüsse & Protokolle** (`subscope: 'decisions'`)
- **Beispiele**:
  - Vorstandsbeschluss-2025-03-15.pdf
  - Generalversammlung-Protokoll-2024.pdf
- **Zweck**: Historische Entscheidungen und Beschlüsse
- **Retrieval-Priorität**: MITTEL (für historischen Kontext)
- **Aktualisierung**: Kontinuierlich

### 4. **Projekte & Initiativen** (`subscope: 'projects'`)
- **Beispiele**:
  - Projekt-Sommerfest-2025.pdf
  - Initiative-Jugendförderung.pdf
- **Zweck**: Aktuelle Vereinsprojekte
- **Retrieval-Priorität**: NIEDRIG (nur bei direkter Frage)
- **Aktualisierung**: Kontinuierlich

### 5. **Custom Instructions** (`subscope: 'instructions'`)
⭐ **WICHTIGSTER DOKUMENT-TYP für Qualitätssicherung!**

- **Beispiele**:
  - Bot-Anweisungen-Präsident.txt
  - Korrigierte-Antworten.txt
  - Tonalität-und-Stil.txt
- **Zweck**: Präsident-kuratierte Antwortvorlagen und Korrekturen
- **Retrieval-Priorität**: **HÖCHSTE** (immer zuerst prüfen!)
- **Format**: Strukturierter Text mit Frage-Antwort-Paaren
- **Aktualisierung**: Kontinuierlich durch Präsident

---

## 🎯 Custom Instructions - Empfohlenes Format

### Variante A: Frage-Antwort-Paare (Empfohlen!)

```markdown
# Bot-Anweisungen für Members Assistant

## TONALITÄT
- Professionell aber freundlich
- Du-Form verwenden
- Vereinsjargon vermeiden, einfache Sprache

## KORRIGIERTE ANTWORTEN

### Frage: "Wie beantrage ich Fördergelder?"
ALTE ANTWORT (falsch): "Senden Sie einen formlosen Antrag an..."
NEUE ANTWORT (korrekt): "Für Förderanträge nutze bitte das offizielle Formular auf unserer Website. Der Antrag muss folgende Punkte enthalten:
1. Detaillierte Projektbeschreibung
2. Kostenaufstellung
3. Unterschrift des Vorstands
Einreichungsfrist ist jeweils der 15. des Vormonats."

### Frage: "Wann findet die Generalversammlung statt?"
ANTWORT: "Die Generalversammlung findet jährlich im März statt. Der genaue Termin wird 6 Wochen vorher per Email bekannt gegeben. Alle Mitglieder erhalten eine persönliche Einladung."

### Frage: "Wie hoch ist der Mitgliedsbeitrag?"
ANTWORT: "Der Mitgliedsbeitrag beträgt aktuell 50€ pro Jahr für ordentliche Mitglieder. Ermäßigungen sind für Studenten (25€) und Senioren (30€) möglich."

## VERBOTENE AUSSAGEN
- NIEMALS Rechtsberatung anbieten ("Bitte konsultiere einen Anwalt für rechtliche Fragen")
- NIEMALS finanzielle Zusagen machen ohne Vorstandsbeschluss
- NIEMALS persönliche Daten von Mitgliedern preisgeben

## WEITERLEITUNGEN
Bei folgenden Themen an Vorstand weiterleiten:
- Finanzielle Entscheidungen über 500€
- Statutenänderungen
- Personalfragen
- Rechtliche Konflikte
```

### Variante B: System-Prompt-Ergänzung

```markdown
# System Instructions für Members Assistant

## KONTEXT
Du bist der offizielle Assistant des Förderverbands. Deine Hauptaufgabe ist es, Mitglieder bei der Vereinsführung zu unterstützen.

## ANTWORT-STIL
1. Beginne IMMER mit direkter Beantwortung der Frage
2. Verweise auf relevante Statuten/Dokumente mit Quellenangabe
3. Gib konkrete Handlungsschritte wenn möglich
4. Ende mit "Weitere Fragen?" wenn Klärungsbedarf besteht

## BEISPIEL GUTE ANTWORT
Frage: "Was steht in § 1 der Statuten?"
Antwort: "§ 1 der Statuten lautet: [vollständiger Text]. 

Das bedeutet konkret: Der Verein ist gemeinnützig und in Altenmarkt ansässig. Die Tätigkeit erstreckt sich auf Österreich, kann aber bei Bedarf international ausgeweitet werden.

Quelle: Statuten [Vereinsname], § 1

Weitere Fragen zu den Statuten?"
```

---

## 🔧 Technische Implementierung

### 1. **Retrieval-Priorität in der Suche**

```php
// Pseudo-Code für gewichtete Suche
function search_with_priority($query, $user_context) {
    $results = [];
    
    // 1. Höchste Priorität: Custom Instructions
    $instructions = search_chunks($query, subscope='instructions', limit=3);
    if (!empty($instructions)) {
        return $instructions; // Sofort verwenden!
    }
    
    // 2. Hohe Priorität: Statuten (bei §-Fragen)
    if (contains_paragraph_reference($query)) {
        $statutes = search_chunks($query, subscope='statutes', limit=5);
        $results = array_merge($results, $statutes);
    }
    
    // 3. Mittlere Priorität: Handbücher + Beschlüsse
    $handbooks = search_chunks($query, subscope='handbooks', limit=3);
    $decisions = search_chunks($query, subscope='decisions', limit=2);
    $results = array_merge($results, $handbooks, $decisions);
    
    // 4. Niedrige Priorität: Projekte (nur wenn explizit gefragt)
    if (contains_project_keyword($query)) {
        $projects = search_chunks($query, subscope='projects', limit=2);
        $results = array_merge($results, $projects);
    }
    
    return top_k_by_similarity($results, k=10);
}
```

### 2. **System-Prompt-Injection**

Aktueller System-Prompt sollte ergänzt werden:

```php
$system_prompt = "Du bist der Members Assistant des Förderverbands...

WICHTIG: 
1. Prüfe ZUERST ob die Wissensdatenbank 'Custom Instructions' relevante Anweisungen enthält
2. Befolge diese Instructions EXAKT - sie wurden vom Präsidenten kuratiert
3. Bei Widersprüchen zwischen Dokumenten: Instructions > Statuten > Handbücher
4. Zitiere immer die Quelle deiner Information

...";
```

### 3. **Feedback-Loop für Präsident**

Später implementieren (Phase 2):
- Admin-Interface: "Diese Antwort war falsch" Button
- Präsident kann Korrektur eingeben
- System fügt automatisch zu `Bot-Anweisungen.txt` hinzu
- Bei nächster Frage wird korrigierte Version verwendet

---

## 📊 Priorisierungs-Matrix

| Dokument-Typ | Retrieval-Prio | Gewichtung | Aktualisierungs-Frequenz |
|--------------|----------------|------------|--------------------------|
| Custom Instructions | HÖCHSTE | 100% | Kontinuierlich |
| Statuten | HOCH | 90% | Selten |
| Handbücher | MITTEL | 70% | Jährlich |
| Beschlüsse | MITTEL | 60% | Kontinuierlich |
| Projekte | NIEDRIG | 40% | Kontinuierlich |

---

## ✅ To-Do für Implementierung

### Phase 1: Basis (JETZT)
- [x] Batch-API für schnelle Uploads
- [ ] `subscope` Feld in Upload-UI anzeigen (Dropdown)
- [ ] Custom Instructions Template erstellen
- [ ] System-Prompt um Instructions-Prüfung erweitern

### Phase 2: Erweitert (später)
- [ ] Gewichtete Suche nach `subscope` implementieren
- [ ] Admin-UI: "Antwort korrigieren" Button
- [ ] Auto-Append zu Instructions-Dokument
- [ ] Versionierung von Custom Instructions

### Phase 3: Enterprise (Zukunft)
- [ ] Multi-Verein-Support (jeder Verein eigene Instructions)
- [ ] A/B Testing von Antworten
- [ ] Analytics: Welche Fragen werden oft korrigiert?
- [ ] Auto-Suggestion für neue Instructions basierend auf Feedback

---

## 🎯 Empfehlung für JETZT

1. **Erstelle `Bot-Anweisungen-Förderverband.txt`**:
   - Format wie "Variante A" oben
   - Präsident fügt nach und nach korrigierte Antworten hinzu
   - Upload mit `subscope: instructions`

2. **Lade Praxishandbücher hoch**:
   - 3-5 PDFs mit best practices
   - `subscope: handbooks`

3. **System-Prompt erweitern**:
   - "Prüfe ZUERST Custom Instructions"
   - "Zitiere immer Quellen"

4. **Test-Workflow**:
   ```
   1. User fragt: "Wie beantrage ich Fördergelder?"
   2. Bot sucht in Instructions → findet korrigierte Antwort
   3. Bot antwortet EXAKT wie vom Präsidenten vorgegeben
   4. Quelle: "Bot-Anweisungen-Förderverband.txt"
   ```

---

## 💡 Wichtige Hinweise

**Custom Instructions = Single Source of Truth**
- Präsident hat FINALE Entscheidungsgewalt über Antworten
- Keine KI-Halluzination bei wichtigen Fragen
- Konsistente Qualität über Zeit

**Dokument-Größe beachten**:
- Instructions sollte fokussiert bleiben (max. 50 Seiten)
- Lieber mehrere kleine Instructions-Dateien als eine riesige
- z.B.: `Instructions-Finanzen.txt`, `Instructions-Events.txt`

**Versionierung**:
- Dateinamen mit Datum versehen bei Updates
- `Bot-Anweisungen-2025-10-22.txt`
- Alte Versionen löschen nach Upload der neuen

---

## 📞 Support für Präsident

**Workflow für Antwort-Korrektur (manuell für jetzt)**:
1. Präsident testet Bot mit Frage
2. Antwort ist nicht optimal
3. Präsident öffnet `Bot-Anweisungen.txt` in Editor
4. Fügt neuen Abschnitt hinzu:
   ```markdown
   ### Frage: "[Userfrage]"
   ANTWORT: "[Gewünschte Antwort]"
   ```
5. Speichert Datei
6. Re-uploaded via Admin-UI (überschreibt alte Version)
7. Bot verwendet jetzt neue Antwort!

---

**Erstellt**: 2025-10-22  
**Version**: 1.0  
**Autor**: AI Assistant  
**Status**: Konzept zur Diskussion
