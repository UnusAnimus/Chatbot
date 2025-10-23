# 🚀 Quick Start: Custom Instructions für Präsident

## Was sind Custom Instructions?

Custom Instructions sind **vom Präsidenten kuratierte Antworten**, die der Chatbot **exakt** so verwenden soll, wie sie definiert sind. 

**Zweck**: Qualitätssicherung - der Präsident hat finale Kontrolle über alle wichtigen Antworten.

---

## ✅ 3-Schritte-Setup (Einmalig)

### Schritt 1: Template herunterladen
1. Öffne `Bot-Anweisungen-Template.txt` (in diesem Ordner)
2. Speichere als `Bot-Anweisungen-Förderverband.txt` auf deinem PC

### Schritt 2: Template anpassen
Öffne die Datei und ergänze:
- Deinen Namen bei "Bearbeitet von"
- Mindestens 3-5 wichtige Fragen mit Antworten
- Beispiele sind schon drin - einfach anpassen!

### Schritt 3: Hochladen
1. Gehe zu WordPress Admin → Dual Chatbot → Wissensverwaltung
2. Tab: "Mitglieder Dokumente"
3. Upload `Bot-Anweisungen-Förderverband.txt`
4. **Wichtig**: Wähle bei "Kategorie" → `instructions` (falls Dropdown vorhanden)
5. Klicke "Hochladen"

**Fertig!** Der Bot nutzt jetzt deine Anweisungen. 🎉

---

## 🔄 Workflow: Antwort korrigieren

### Szenario
Ein Mitglied fragt: "Wie beantrage ich Fördergelder?"  
Der Bot antwortet falsch oder unvollständig.

### Lösung
1. **Öffne** `Bot-Anweisungen-Förderverband.txt`
2. **Kopiere** diesen Block:

```markdown
### Frage: "Wie beantrage ich Fördergelder?"

**ANTWORT**:  
[Hier deine gewünschte Antwort einfügen]

Konkrete Schritte:
1. [Schritt 1]
2. [Schritt 2]
3. [Schritt 3]

**Quelle**: [z.B. "Förderrichtlinien 2025"]

---
```

3. **Füge ein** unter "KORRIGIERTE ANTWORTEN"
4. **Ersetze** `[...]` mit deinen Inhalten
5. **Speichere** Datei
6. **Upload** via Admin (überschreibt alte Version automatisch)
7. **Teste** im Chatbot → Bot verwendet jetzt deine Antwort!

---

## 📋 Checkliste für gute Antworten

✅ **DO**:
- Kurz und präzise (max. 200 Wörter pro Antwort)
- Konkrete Handlungsschritte
- Quellenangabe am Ende
- Du-Form verwenden
- Listen und Struktur für Lesbarkeit

❌ **DON'T**:
- Lange Textblöcke ohne Absätze
- Fachjargon ohne Erklärung
- Vage Aussagen ("eventuell", "möglicherweise")
- Rechtliche Garantien
- Persönliche Daten von Mitgliedern

---

## 🎯 Häufige Fragen (FAQ für Präsident)

### "Wie oft muss ich die Datei aktualisieren?"
**Antwort**: Nur wenn:
- Ein Mitglied eine falsche Antwort meldet
- Sich Regeln/Richtlinien ändern (z.B. neuer Mitgliedsbeitrag)
- Neue wichtige Themen auftauchen

→ In der Praxis: Ca. 1x pro Monat oder bei Bedarf

---

### "Was passiert wenn ich zwei Versionen hochlade?"
**Antwort**: Beide werden gespeichert und der Bot könnte gemischte Antworten geben.

**Lösung**: Vor Upload die alte Version **löschen**:
1. Admin → Wissensverwaltung → Mitglieder Dokumente
2. Finde alte `Bot-Anweisungen...` Datei
3. Klicke "Löschen"
4. Lade neue Version hoch

---

### "Kann ich mehrere Instructions-Dateien haben?"
**Antwort**: Ja! Empfehlung für große Vereine:
- `Bot-Anweisungen-Finanzen.txt` (Buchhaltung, Förderung)
- `Bot-Anweisungen-Events.txt` (Veranstaltungen)
- `Bot-Anweisungen-Mitglieder.txt` (Beiträge, Rechte)

→ Bot durchsucht alle und findet relevante Antworten

---

### "Der Bot ignoriert meine Instructions!"
**Mögliche Ursachen**:
1. Datei nicht richtig hochgeladen → Check Admin-Interface
2. Kategorie nicht als `instructions` markiert → Re-upload mit Kategorie
3. Frage wird anders formuliert → Füge Varianten hinzu:

```markdown
### Frage: "Wie beantrage ich Fördergelder?" / "Förderantrag stellen" / "Geld beantragen"
```

---

### "Wie teste ich ob es funktioniert?"
**Antwort**: 
1. Upload die Instructions
2. Warte 1 Minute (Verarbeitung)
3. Öffne Chatbot im Frontend
4. Stelle exakte Frage aus Instructions
5. Bot sollte EXAKT deine Antwort geben + Quelle nennen

**Beispiel-Test**:
- Frage: "Wie hoch ist der Mitgliedsbeitrag?"
- Erwartete Antwort: [Dein definierter Text]
- Quelle: "Bot-Anweisungen Förderverband (geprüft)"

---

## 🛠️ Technische Details (optional)

### Wie funktioniert die Priorisierung?

1. **User stellt Frage** → "Wie beantrage ich Fördergelder?"
2. **Bot sucht in dieser Reihenfolge**:
   - ① Custom Instructions (höchste Prio) ← **Deine Antworten hier!**
   - ② Statuten (bei §-Fragen)
   - ③ Praxishandbücher
   - ④ Beschlüsse
   - ⑤ Projekte
3. **Findet der Bot Antwort in Instructions?** → Verwendet diese EXAKT
4. **Keine Instructions gefunden?** → Sucht in anderen Dokumenten + generiert Antwort

**Das bedeutet**: Deine Instructions überschreiben ALLES andere!

---

### Dateiformat-Details

**Unterstützte Formate**:
- `.txt` (empfohlen - einfach zu bearbeiten)
- `.md` (Markdown - für Formatierung)
- `.pdf` (geht auch, aber schwer zu bearbeiten)

**Encoding**: UTF-8 (Standard bei modernen Editoren)

**Maximale Größe**: 
- Technisch: 50 MB
- Empfohlen: < 1 MB (ca. 50 Seiten)
- Wenn größer: In mehrere Dateien aufteilen

---

## 📞 Support

### Bei Problemen:
1. **Check** WordPress Admin → Wissensverwaltung → Sehe ich die Datei?
2. **Check** Wurde sie "verarbeitet"? (Chunks = Anzahl > 0)
3. **Test** im Chatbot mit exakter Frage
4. **Immer noch Problem?** → Kontakt IT-Team

### Hilfreiche Debug-Infos:
- Screenshot der Datei-Liste (Admin)
- Exact Frage die gestellt wurde
- Erhaltene Antwort (vs. erwartete Antwort)

---

## 🎓 Best Practices

### Präsident-Tipp #1: Starte klein
Füge **5 wichtigste Fragen** zuerst hinzu:
1. Mitgliedsbeitrag
2. Förderantrag
3. Generalversammlung
4. Veranstaltungen
5. Kontakt/Weiterleitung

→ Erweitere nach und nach basierend auf Member-Feedback

---

### Präsident-Tipp #2: Sammle Feedback
Nach jedem Chatbot-Gespräch frage Mitglieder:
- "War die Antwort hilfreich?"
- "Fehlt etwas?"

→ Korrigiere/ergänze Instructions entsprechend

---

### Präsident-Tipp #3: Versionierung
Speichere Datei immer mit Datum:
- `Bot-Anweisungen-2025-10-22.txt`
- `Bot-Anweisungen-2025-11-15.txt`

→ Bei Problemen kannst du alte Version wiederherstellen

---

### Präsident-Tipp #4: Delegation
Wenn der Verein wächst:
- Kassier pflegt Finanz-Instructions
- Event-Manager pflegt Event-Instructions
- Du koordinierst und prüfst vor Upload

→ Versionskontrolle via Datum-Präfix

---

## 🎉 Erfolgsmetriken

Nach 3 Monaten solltest du sehen:
- ✅ 80%+ der Antworten sind korrekt
- ✅ Weniger Rückfragen an Vorstand per Email
- ✅ Mitglieder nutzen Chatbot aktiv
- ✅ Du musst nur noch 1x/Monat updaten

**Wenn nicht** → Mehr Instructions hinzufügen oder Format anpassen

---

**Viel Erfolg mit deinem AI-Assistenten!** 🚀

Bei Fragen: [deine-email@foerderverband.at]

---

**Erstellt**: 2025-10-22  
**Für**: Präsident Förderverband  
**Version**: 1.0
