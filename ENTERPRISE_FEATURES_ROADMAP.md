# 🚀 Enterprise Features Roadmap - Dual Chatbot Plugin

**Status:** In Entwicklung  
**Version:** 1.1.0  
**Datum:** 7. Oktober 2025

---

## ✅ BEREITS VORHANDEN (Gut implementiert)

### 1. **Datenbank-Schema** (`includes/db-schema.php`)
- ✅ 5 Tabellen vollständig definiert
- ✅ FAQ Index mit Embeddings
- ✅ Retention Policies (DSGVO & §132 BAO)
- ✅ Audit Log
- ✅ FAQ Categories (6 Default-Kategorien)
- ✅ FAQ Feedback
- ✅ 2 Stored Procedures
- ✅ Migration-System für bestehende Daten

### 2. **FAQ Matcher** (`includes/faq-matcher.php`)
- ✅ 5 Matching-Strategien implementiert
- ✅ Exact Match (SHA-256 Hash)
- ✅ Semantic Match (OpenAI Embeddings + Cosine Similarity)
- ✅ Fuzzy Match (Levenshtein)
- ✅ Context Match (FULLTEXT Search)
- ✅ RAG Fallback (Knowledge Base Integration)
- ✅ Performance-Tracking (match_time_ms)
- ✅ Embedding-Cache (1 Stunde)
- ✅ Feedback-System (store_feedback)
- ✅ Success Rate Berechnung

### 3. **Retention Engine** (`includes/retention-engine.php`)
- ✅ 6 Aufbewahrungskategorien
  - Buchhaltung (2555 Tage / 7 Jahre - §132 BAO)
  - Rechtlich (1095 Tage / 3 Jahre - §1486 ABGB)
  - Operativ Mitglieder (210 Tage)
  - Operativ Gäste (30 Tage)
  - Operativ Allgemein (90 Tage)
  - Temporär (7 Tage)
- ✅ Automatische Kategorisierung via Keywords
- ✅ Legal Hold Management
- ✅ Compliance Reporting
- ✅ DSGVO Art. 15 Export
- ✅ DSGVO Art. 17 Löschung
- ✅ Audit Trail Logging
- ✅ IP-Adresse Tracking

### 4. **Content Sync** (`includes/content-sync.php`)
- ✅ 2 FAQ-Erkennungs-Pattern
  - Explizit: "Frage: ... Antwort: ..."
  - Implizit: Überschrift + Absatz
- ✅ Real-time Hooks (save_post, delete_post)
- ✅ Change Detection (letzte 24h)
- ✅ Sprach-Erkennung (de_DE / en_US)
- ✅ Kategorie-Zuordnung via Keywords
- ✅ Source-Tracking (wordpress_post/page)
- ✅ Hash-basierte Deduplizierung
- ✅ Sync-Status API

### 5. **Admin UI Basis** (`assets/js/admin.js`)
- ✅ React + Gutenberg Components
- ✅ Tab-System (Allgemein, Design, API, Wissensdatenbank, etc.)
- ✅ Modern Color Picker
- ✅ Sticky Save Bar
- ✅ REST API Integration
- ✅ Nonce-Validation
- ✅ Error Handling

---

## 🔧 FEHLENDE / ZU ERWEITERNDE FEATURES

### 1. **REST API Endpoints** (`includes/rest-api.php`)
**Status:** Teilweise vorhanden, muss erweitert werden

**Neu hinzuzufügen:**
```php
// FAQ Intelligence Endpoints
POST   /chatbot/v1/faq/analyze-document    - Dokument analysieren
GET    /chatbot/v1/faq/suggestions         - FAQ-Vorschläge
POST   /chatbot/v1/faq/feedback            - User-Feedback speichern
GET    /dual-chatbot/v1/faq/stats          - Admin FAQ-Statistiken
POST   /dual-chatbot/v1/faq/retrain        - Embeddings neu trainieren
GET    /dual-chatbot/v1/faq/content-health - Health-Score

// Legal Links Endpoints
GET    /dual-chatbot/v1/legal-links        - Legal Links auslesen
POST   /dual-chatbot/v1/legal-links        - Legal Links speichern
GET    /dual-chatbot/v1/pages              - WordPress-Seiten laden

// Compliance Endpoints
GET    /dual-chatbot/v1/retention/report   - Compliance-Bericht
POST   /dual-chatbot/v1/retention/legal-hold - Legal Hold anwenden/entfernen
GET    /dual-chatbot/v1/retention/stats    - Retention-Statistiken

// DSGVO Endpoints
POST   /dual-chatbot/v1/dsgvo/user-search  - User suchen
GET    /dual-chatbot/v1/dsgvo/export       - User-Daten exportieren
DELETE /dual-chatbot/v1/dsgvo/delete       - User-Daten löschen
```

### 2. **Admin UI Tabs** (`assets/js/admin.js`)

#### **Tab: Rechtliche Links** (NEU)
- [ ] Radio: Externe URL vs. WordPress-Seite
- [ ] WordPress-Seiten Dropdown (via REST API)
- [ ] Live-Preview Button
- [ ] Datenschutzerklärung (Pflicht)
- [ ] Impressum (Optional mit Toggle)
- [ ] AGB (Optional mit Toggle)
- [ ] Automatische Permalink-Auflösung

#### **Tab: FAQ Intelligence** (NEU)
- [ ] 3 Metriken-Boxen
  - FAQs indexiert
  - Durchschn. Match Rate
  - Verwendungen (30 Tage)
- [ ] Top 10 FAQs Tabelle
  - Frage
  - Verwendungen
  - Erfolgsrate (Farbcodiert: Grün ≥80%, Gelb 60-79%, Rot <60%)
- [ ] Aktionen
  - Embeddings neu trainieren
  - WordPress-Content synchronisieren
  - FAQ-Datenbank exportieren (JSON)

#### **Tab: Aufbewahrung & Compliance** (NEU)
- [ ] 5 Metriken-Boxen
  - Datensätze gesamt
  - Aktive Policies
  - Legal Holds
  - Geplante Löschungen (7 Tage)
  - Durchgeführt (Monat)
- [ ] Compliance-Bericht Generator
  - Date Range Picker (Von/Bis)
  - Generate Report Button
  - Anzeige: Summary, Breakdown, Upcoming, Legal Holds
- [ ] Aufbewahrungsfristen-Tabelle (6 Kategorien)
  - Gesamt / Aktiv / Abgelaufen pro Kategorie
- [ ] Legal Hold Verwaltung (Modal)
  - Record auswählen
  - Grund eingeben
  - Ablaufdatum setzen
- [ ] Audit-Log Anzeige (letzte 100 Einträge)

#### **Tab: Datenschutz** (ERWEITERN)
**Bestehend:** Privacy Notice, Analytics, Retention Days

**Neu hinzufügen:**
- [ ] Privacy Notice Status-Check
  - Angezeigt: Ja/Nein
  - Letztes Update
  - Warnung bei fehlender Notice
- [ ] Manuelle DSGVO-Aktionen
  - User-Suche (E-Mail / ID)
  - Export User Data (JSON Download)
  - Delete User Data (mit Bestätigung)
- [ ] Automatische Löschung Toggle
  - Aktivieren/Deaktivieren
  - Nächster Cleanup-Run anzeigen
  - Letzter Cleanup Status

#### **Tab: Wissensbasis** (ERWEITERN)
**Bestehend:** Dokument-Upload, Embedding-Generierung

**Neu hinzufügen:**
- [ ] FAQ-Extraktion Toggle
  - Checkbox: "Automatisch FAQs extrahieren"
- [ ] Erkannte FAQs Vorschau (nach Upload)
  - Liste: Frage / Antwort / Confidence-Score
  - Edit-Button pro FAQ
  - Delete-Button pro FAQ
- [ ] Category-Assignment
  - Dropdown: Kategorien
  - Bulk-Action: Mehrere FAQs kategorisieren
- [ ] Sync-Status Widget
  - Letzte Synchronisation
  - FAQs aus WordPress-Inhalten
  - Sync Coverage %

### 3. **Cron-Jobs** (`includes/cron.php`)
**Status:** Basis vorhanden, erweitern

**Neu hinzuzufügen:**
```php
// Täglich 02:00 Uhr - Retention-Check
wp_schedule_event('dcb_daily_retention_check')
- schedule_deletions()
- execute_deletions() (Batch 100)

// Täglich 03:00 Uhr - Content-Sync
wp_schedule_event('dcb_daily_content_sync')
- sync_all_posts('changed')

// Wöchentlich Sonntag 04:00 Uhr - Full Sync
wp_schedule_event('dcb_weekly_full_sync')
- sync_all_posts('full')

// Wöchentlich Sonntag 03:00 Uhr - E-Mail-Report
wp_schedule_event('dcb_weekly_compliance_report')
- generate_compliance_report()
- send_email_to_admin()

// Monatlich 1. Tag 04:00 Uhr - Compliance-Audit
wp_schedule_event('dcb_monthly_audit')
- full_compliance_check()
- log_audit_report()
```

### 4. **Frontend: Chatbot UI** (`assets/js/chatbot.js`, `assets/css/chatbot.css`)

**Neu hinzuzufügen:**
```javascript
// FAQ-Badge für matched answers
<div class="dcb-faq-badge">
  <span class="dcb-badge-icon">⚡</span>
  <span class="dcb-badge-text">FAQ Match (95%)</span>
  <span class="dcb-confidence-indicator" data-level="5"></span>
</div>

// 5-stufiger Confidence-Indicator
Stufe 5: 100% (Grün) - Exact Match
Stufe 4: 80-99% (Hellgrün) - Semantic Match
Stufe 3: 55-79% (Gelb) - Fuzzy Match
Stufe 2: 50-54% (Orange) - Context Match
Stufe 1: 40-49% (Rot) - RAG Fallback

// Feedback-Buttons
<div class="dcb-feedback-buttons">
  <button class="dcb-feedback-positive" aria-label="Helpful">👍</button>
  <button class="dcb-feedback-negative" aria-label="Not helpful">👎</button>
</div>
```

**CSS hinzufügen:**
```css
/* FAQ Badge Styling */
.dcb-faq-badge { /* Modern badge design */ }
.dcb-confidence-indicator { /* 5-level color coding */ }
.dcb-feedback-buttons { /* Hover effects */ }

/* Dark Theme Support */
.dark-theme .dcb-faq-badge { /* Dark mode colors */ }
```

### 5. **Plugin-Hauptdatei** (`dual-chatbot-plugin.php`)

**Neue Konstanten hinzufügen:**
```php
const OPTION_LEGAL_PRIVACY_URL = 'dcb_legal_privacy_url';
const OPTION_LEGAL_PRIVACY_PAGE_ID = 'dcb_legal_privacy_page_id';
const OPTION_LEGAL_IMPRINT_URL = 'dcb_legal_imprint_url';
const OPTION_LEGAL_IMPRINT_PAGE_ID = 'dcb_legal_imprint_page_id';
const OPTION_LEGAL_IMPRINT_ENABLED = 'dcb_legal_imprint_enabled';
const OPTION_LEGAL_TOS_URL = 'dcb_legal_tos_url';
const OPTION_LEGAL_TOS_PAGE_ID = 'dcb_legal_tos_page_id';
const OPTION_LEGAL_TOS_ENABLED = 'dcb_legal_tos_enabled';
const OPTION_FAQ_CONTENT_SYNC_ENABLED = 'dcb_faq_content_sync_enabled';
const OPTION_FAQ_EXTRACTION_ENABLED = 'dcb_faq_extraction_enabled';
const OPTION_AUTO_DELETION_ENABLED = 'dcb_auto_deletion_enabled';
const OPTION_OPENAI_KEY = 'dcb_openai_key'; // Falls noch nicht vorhanden
```

**Helper-Function hinzufügen:**
```php
/**
 * Resolve legal link (page ID or external URL)
 *
 * @param string $type 'privacy', 'imprint', 'tos'
 * @return string URL or empty string
 */
function dcb_resolve_legal_link($type) {
    $page_id = get_option("dcb_legal_{$type}_page_id");
    if ($page_id) {
        $permalink = get_permalink($page_id);
        if ($permalink) return $permalink;
    }
    return get_option("dcb_legal_{$type}_url", '');
}
```

**Activation Hook erweitern:**
```php
register_activation_hook(__FILE__, function() {
    // Initialize database schema
    require_once plugin_dir_path(__FILE__) . 'includes/db-schema.php';
    DCB_Database_Schema::init();
    
    // Set default options
    add_option('dcb_faq_content_sync_enabled', 1);
    add_option('dcb_faq_extraction_enabled', 1);
    add_option('dcb_auto_deletion_enabled', 1);
    add_option('dcb_legal_privacy_url', '');
    // ... etc
    
    // Schedule cron jobs
    if (!wp_next_scheduled('dcb_daily_retention_check')) {
        wp_schedule_event(strtotime('tomorrow 02:00'), 'daily', 'dcb_daily_retention_check');
    }
    // ... etc
});
```

---

## 📊 PRIORITÄTEN-MATRIX

### 🔴 **P0 - Kritisch** (Sofort umsetzen)
1. ✅ **Datenbank-Schema** - FERTIG
2. ✅ **FAQ Matcher** - FERTIG
3. ✅ **Retention Engine** - FERTIG
4. ⏳ **REST API Endpoints** - IN ARBEIT
5. ⏳ **Cron-Jobs** - IN ARBEIT

### 🟡 **P1 - Wichtig** (Nächste Sprint)
6. ⏳ **Admin UI: FAQ Intelligence Tab**
7. ⏳ **Admin UI: Compliance Tab**
8. ⏳ **Admin UI: Legal Links Tab**
9. ⏳ **Admin UI: Datenschutz erweitern**
10. ⏳ **Admin UI: Wissensbasis erweitern**

### 🟢 **P2 - Nice-to-Have** (Später)
11. ⏳ **Frontend: FAQ-Badge & Confidence-Indicator**
12. ⏳ **E-Mail-Reports für Compliance**
13. ⏳ **PDF-Export für Audit-Berichte**
14. ⏳ **WPML/Polylang Multi-Language Support**

---

## 🎯 NÄCHSTE SCHRITTE

### **Phase 1: Backend-Fundament** ✅ (ABGESCHLOSSEN)
- [x] Datenbank-Schema
- [x] FAQ Matcher
- [x] Retention Engine
- [x] Content Sync

### **Phase 2: API & Integration** 🚧 (IN ARBEIT)
- [ ] REST API Endpoints erweitern
- [ ] Cron-Jobs implementieren
- [ ] Plugin-Hauptdatei erweitern
- [ ] Settings-Registrierung

### **Phase 3: Admin UI** ⏳ (GEPLANT)
- [ ] Legal Links Tab
- [ ] FAQ Intelligence Dashboard
- [ ] Compliance Dashboard
- [ ] Datenschutz-Tab erweitern
- [ ] Wissensbasis-Tab erweitern

### **Phase 4: Frontend Polish** ⏳ (GEPLANT)
- [ ] FAQ-Badge UI
- [ ] Confidence-Indicator
- [ ] Feedback-Buttons
- [ ] Dark Theme Support

### **Phase 5: Testing & Launch** ⏳ (GEPLANT)
- [ ] Encoding-Check (UTF-8, Mojibake-Fix)
- [ ] PHP-Syntax-Validation
- [ ] REST API Tests (Postman)
- [ ] Browser-Tests (Chrome, Firefox, Safari)
- [ ] Performance-Tests (1000+ FAQs)
- [ ] Security-Audit (SQL Injection, XSS)

---

## 📈 FORTSCHRITT

**Gesamt-Fortschritt:** 40% ████████░░░░░░░░░░░░

**Phase 1 (Backend):** 100% ██████████████████████  
**Phase 2 (API):** 30% ██████░░░░░░░░░░░░░░░░  
**Phase 3 (Admin UI):** 20% ████░░░░░░░░░░░░░░░░  
**Phase 4 (Frontend):** 0% ░░░░░░░░░░░░░░░░░░░░  
**Phase 5 (Testing):** 0% ░░░░░░░░░░░░░░░░░░░░  

---

## 🛠️ TECHNISCHE SCHULDEN

1. **Stored Procedures:** Funktionieren nicht auf allen Shared-Hosting-Umgebungen
   - **Lösung:** Fallback auf reine PHP-Implementierung

2. **Encoding-Probleme:** Mojibake in `dual-chatbot-plugin.php` Zeile 3
   - **Lösung:** Datei in UTF-8 ohne BOM re-speichern

3. **OpenAI API Key:** Wird an mehreren Stellen unterschiedlich referenziert
   - `Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY`
   - `dcb_openai_key`
   - `dcb_provider_key`
   - **Lösung:** Auf einheitliche Konstante standardisieren

4. **FAQ Matcher OpenAI Key:** Hardcoded Property `$this->openai_key`
   - **Lösung:** Über zentrale Konstante laden

---

## 📝 DOKUMENTATION

**Verfügbare Dokumentation:**
- ✅ `RAG_IMPLEMENTATION.md` - RAG-Architektur
- ✅ `RAG_SUMMARY.md` - RAG-Feature-Zusammenfassung
- ✅ `IMPLEMENTATION_SUMMARY_KB_TABS.md` - Knowledge Base Tabs
- ✅ `IMPLEMENTATION_SUMMARY_RETENTION.md` - Retention System
- ✅ `CONSOLIDATION-SUMMARY.md` - RAG-Konsolidierung
- ✅ `SECURITY_UI_AUDIT_REPORT.md` - Security-Audit
- ✅ `QA_CHECKLIST_DISCLAIMER.md` - QA-Checkliste

**Fehlende Dokumentation:**
- ⏳ `ENTERPRISE_FEATURES_COMPLETE.md` - Finale Implementierung
- ⏳ `API_DOCUMENTATION.md` - REST API Reference
- ⏳ `ADMIN_UI_USER_GUIDE.md` - Admin-UI Handbuch
- ⏳ `COMPLIANCE_HANDBOOK.md` - DSGVO & Österr. Recht
- ⏳ `DEPLOYMENT_GUIDE.md` - Production-Deployment

---

**Letzte Aktualisierung:** 7. Oktober 2025, 15:30 Uhr  
**Bearbeitet von:** GitHub Copilot + KI-Kraft Team
