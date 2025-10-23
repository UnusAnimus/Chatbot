# Changelog

All notable changes to this project will be documented in this file.

The format is based on Keep a Changelog and adheres to Semantic Versioning.

## [1.1.0] - 2025-10-22

### Added - Webhook System (PRIORITY 0)
- **Lead Capture Webhook**: Automatische Benachrichtigung bei Interessenten-Anfragen über FAQ-Bot
- **Event Registration Webhook**: Automatische Benachrichtigung bei Event-Anmeldungen über Advisor-Bot
- **REST API Endpunkte**: 
  - `POST /wp-json/chatbot/v1/capture_lead` - Lead-Erfassung
  - `POST /wp-json/chatbot/v1/register_event` - Event-Anmeldung
- **Admin Interface**: Webhook-Konfiguration unter "Dual Chatbot → Webhooks"
  - Webhook-URL-Verwaltung für beide Event-Typen
  - E-Mail-Fallback-Konfiguration
  - Test-Funktion mit AJAX
  - HMAC-Secret-Management
  - Payload-Dokumentation direkt im Admin
- **Webhook Manager Class**: Singleton-Pattern für zentrale Event-Verwaltung
- **HMAC-SHA256-Signatur**: Sichere Verifizierung für externe Webhooks
- **E-Mail-Fallback**: Automatischer E-Mail-Versand wenn kein Webhook konfiguriert
- **Database Table**: `wp_chatbot_webhook_log` für DSGVO-konformes Logging (nur Hashes, keine PII)
- **Rate Limiting**: 
  - Lead Capture: 2 Anfragen/5min pro E-Mail
  - Event Registration: 5 Anfragen/5min pro User
- **Helper Functions**: 
  - `dcb_capture_lead($name, $email, $interest)` - Programmatischer Lead-Capture
  - `dcb_register_event($event_name, $attendee_count, $message)` - Programmatische Event-Anmeldung
- **WordPress Hooks**: Filter und Actions für Webhook-Erweiterungen
- **Documentation**: Vollständige Webhook-Dokumentation in `docs/WEBHOOKS.md`

### Security
- CSRF-Schutz via WordPress REST Nonce
- Input-Sanitization für alle Webhook-Parameter
- DSGVO-konform: Nur SHA-256-Hashes in Logs, keine personenbezogenen Daten
- IP-Adressen werden als SHA-256-Hash gespeichert
- Origin-Check für alle REST-API-Anfragen

### Integration
- Zapier-kompatibel
- Make.com-kompatibel
- Custom Webhook-Empfänger via HMAC-Signatur-Verifizierung

## Unreleased
- Add Rollup bundling + packaging pipeline
- Add PostCSS + cssnano CSS minification
- Add GitHub Action to build and verify ZIP on tags
- Harden REST routes and client parsing
- Fix: Remove gap above dual-chatbot-main-header on mobile by moving safe-area padding from header to parent container

## x.y.z — Security & Compliance
- Enforced prepared statements (WPCS + CI gate).
- Added analytics opt-in gate; no writes when disabled.
- Retention cleanup now transactional with error logging.
- Added safe helpers for LIKE/ORDER BY/IN.
- A11y: focus-visible rings across all interactive elements.
- i18n: lazy translations with context for settings tabs; German PO/MO included.
