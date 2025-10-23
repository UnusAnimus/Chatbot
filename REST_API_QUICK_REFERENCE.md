# 🔌 REST API ENDPOINTS - Quick Reference

**Plugin:** Dual Chatbot Enterprise Edition v1.1.0  
**Base URL:** `/wp-json`  
**Authentication:** WordPress Nonce in Header `X-WP-Nonce`

---

## 📋 ENDPOINT ÜBERSICHT

### Legal Links Management
| Methode | Endpoint | Beschreibung |
|---------|----------|--------------|
| GET | `/dual-chatbot/v1/legal-links` | Settings abrufen |
| POST | `/dual-chatbot/v1/legal-links` | Settings speichern |
| GET | `/dual-chatbot/v1/pages` | WordPress-Seiten Liste |

### FAQ Intelligence
| Methode | Endpoint | Beschreibung |
|---------|----------|--------------|
| GET | `/dual-chatbot/v1/faq/stats` | Dashboard-Metriken |
| POST | `/dual-chatbot/v1/faq/retrain` | Embeddings neu trainieren |
| GET | `/dual-chatbot/v1/faq/export` | JSON-Export aller FAQs |
| POST | `/dual-chatbot/v1/content/sync` | Content-Sync manuell triggern |
| POST | `/chatbot/v1/faq/feedback` | Feedback absenden (öffentlich) |

### Compliance & Retention
| Methode | Endpoint | Beschreibung |
|---------|----------|--------------|
| GET | `/dual-chatbot/v1/compliance/overview` | Compliance-Metriken |
| GET | `/dual-chatbot/v1/retention/report` | Compliance-Report (DateRange) |
| POST | `/dual-chatbot/v1/retention/legal-hold` | Legal Hold anwenden |
| DELETE | `/dual-chatbot/v1/retention/legal-hold/{id}` | Legal Hold aufheben |

### DSGVO User Data
| Methode | Endpoint | Beschreibung |
|---------|----------|--------------|
| GET | `/dual-chatbot/v1/user-data` | Benutzersuche (E-Mail/ID) |
| POST | `/dual-chatbot/v1/user-data/export` | DSGVO Art. 15 Export |
| DELETE | `/dual-chatbot/v1/user-data` | DSGVO Art. 17 Löschen |

---

## 🔐 AUTHENTICATION

Alle Admin-Endpoints (Namespace `dual-chatbot/v1`) erfordern:
- **Permission:** `manage_options` (Administrator)
- **Nonce:** WordPress REST API Nonce im Header

**Nonce generieren (JavaScript):**
```javascript
const nonce = window.dualChatbotAdmin.nonce; // Im Admin-Bereich
// Oder via wp_create_nonce('wp_rest')
```

**Request-Beispiel:**
```javascript
fetch('/wp-json/dual-chatbot/v1/legal-links', {
    method: 'GET',
    headers: {
        'X-WP-Nonce': nonce
    }
})
```

---

## 📖 ENDPOINT-DETAILS

### 1. GET /dual-chatbot/v1/legal-links

**Beschreibung:** Abrufen aller Legal Links Settings

**Permission:** `manage_options`

**Response (200 OK):**
```json
{
    "privacy_type": "external",
    "privacy_url": "https://example.com/datenschutz",
    "privacy_page_id": "",
    "imprint_enabled": true,
    "imprint_type": "page",
    "imprint_url": "",
    "imprint_page_id": "42",
    "tos_enabled": false,
    "tos_type": "external",
    "tos_url": "",
    "tos_page_id": ""
}
```

**Felder:**
- `privacy_*`: Datenschutzerklärung (Pflicht)
- `imprint_*`: Impressum (Optional)
- `tos_*`: AGB (Optional)
- `*_type`: `external` (URL) oder `page` (WordPress-Seite)

---

### 2. POST /dual-chatbot/v1/legal-links

**Beschreibung:** Speichern von Legal Links Settings

**Permission:** `manage_options`

**Request Body:**
```json
{
    "privacy_type": "page",
    "privacy_page_id": "123",
    "imprint_enabled": true,
    "imprint_type": "external",
    "imprint_url": "https://example.com/impressum"
}
```

**Response (200 OK):**
```json
{
    "success": true,
    "message": "Legal links updated successfully"
}
```

**Validation:**
- `privacy_*` Felder sind Pflicht
- URLs werden via `esc_url_raw()` sanitized
- Boolean-Werte werden zu `'1'` oder `'0'` konvertiert

---

### 3. GET /dual-chatbot/v1/pages

**Beschreibung:** Liste aller publizierten WordPress-Seiten

**Permission:** `manage_options`

**Response (200 OK):**
```json
{
    "pages": [
        {
            "id": 42,
            "title": "Datenschutzerklärung",
            "link": "https://example.com/datenschutz"
        },
        {
            "id": 43,
            "title": "Impressum",
            "link": "https://example.com/impressum"
        }
    ]
}
```

**Limit:** Maximal 500 Seiten (Performance-Optimierung)

---

### 4. GET /dual-chatbot/v1/faq/stats

**Beschreibung:** FAQ Intelligence Dashboard-Metriken

**Permission:** `manage_options`

**Response (200 OK):**
```json
{
    "stats": {
        "total_faqs": 245,
        "avg_match_rate": 87,
        "usage_30d": 1523
    },
    "top_faqs": [
        {
            "id": 123,
            "question": "Was kostet das?",
            "answer": "Unsere Preise beginnen bei...",
            "usage_count": 342,
            "success_rate": 92,
            "positive_feedback": 310,
            "negative_feedback": 32,
            "best_strategy": "exact",
            "last_used": "2024-01-15 14:30:00"
        }
    ]
}
```

**Metrics:**
- `total_faqs`: Anzahl indexierter FAQs
- `avg_match_rate`: Durchschnittliche Success-Rate (0-100%)
- `usage_30d`: Anzahl FAQ-Matches in letzten 30 Tagen
- `top_faqs`: Top 10 nach `usage_count` sortiert

---

### 5. POST /dual-chatbot/v1/faq/retrain

**Beschreibung:** Alle FAQ-Embeddings neu trainieren

**Permission:** `manage_options`

**Request Body:** `{}` (leer)

**Response (200 OK):**
```json
{
    "success": true,
    "processed": 245,
    "duration_seconds": 67.5,
    "message": "Embeddings successfully retrained for 245 FAQs"
}
```

**Hinweise:**
- Dauert ~0.3s pro FAQ (OpenAI API Latency)
- 1000 FAQs = ~5 Minuten
- Alte Embeddings werden überschrieben

---

### 6. GET /dual-chatbot/v1/faq/export

**Beschreibung:** JSON-Export aller FAQs

**Permission:** `manage_options`

**Response (200 OK):**
```json
{
    "export_date": "2024-01-15T14:30:00Z",
    "total_faqs": 245,
    "faqs": [
        {
            "id": 123,
            "question": "Was kostet das?",
            "answer": "Unsere Preise...",
            "language": "de_DE",
            "source_type": "manual",
            "source_id": null,
            "confidence": 95,
            "created_at": "2024-01-01 10:00:00"
        }
    ]
}
```

**Verwendung:** Backup, Migration, Analytics

---

### 7. POST /dual-chatbot/v1/content/sync

**Beschreibung:** Content-Sync manuell triggern

**Permission:** `manage_options`

**Request Body:**
```json
{
    "mode": "changed"
}
```

**Modes:**
- `changed`: Nur Posts mit Änderungen in letzten 24h
- `full`: Alle publizierten Posts/Pages

**Response (200 OK):**
```json
{
    "success": true,
    "processed": 42,
    "faqs_extracted": 15,
    "errors": 0,
    "duration_seconds": 8.3
}
```

---

### 8. POST /chatbot/v1/faq/feedback

**Beschreibung:** Feedback für FAQ absenden (öffentlich, logged-in User)

**Permission:** `read` (authentifiziert)

**Request Body:**
```json
{
    "faq_id": 123,
    "feedback_type": "positive"
}
```

**Feedback Types:**
- `positive`: Daumen hoch 👍
- `negative`: Daumen runter 👎

**Response (200 OK):**
```json
{
    "success": true,
    "message": "Feedback recorded"
}
```

**Rate Limiting:** Max. 10 Requests pro Minute pro User

---

### 9. GET /dual-chatbot/v1/compliance/overview

**Beschreibung:** Compliance Dashboard-Metriken

**Permission:** `manage_options`

**Response (200 OK):**
```json
{
    "metrics": {
        "total_records": 15234,
        "active_policies": 14890,
        "legal_holds": 3,
        "scheduled_deletions": 156,
        "executed_monthly": 423
    },
    "retention_categories": [
        {
            "category": "accounting",
            "retention_days": 2555,
            "total": 8456,
            "active": 8234,
            "expired": 222
        }
    ],
    "audit_log": [
        {
            "id": 1523,
            "action_type": "policy_created",
            "resource_type": "chat_log",
            "resource_id": 42,
            "performed_by": 1,
            "ip_address": "192.168.1.1",
            "created_at": "2024-01-15 14:30:00"
        }
    ]
}
```

---

### 10. GET /dual-chatbot/v1/retention/report

**Beschreibung:** Compliance-Report für DateRange generieren

**Permission:** `manage_options`

**Query Parameters:**
- `start_date` (required): YYYY-MM-DD
- `end_date` (required): YYYY-MM-DD

**Request:**
```
GET /dual-chatbot/v1/retention/report?start_date=2024-01-01&end_date=2024-01-31
```

**Response (200 OK):**
```json
{
    "date_range": {
        "start": "2024-01-01",
        "end": "2024-01-31"
    },
    "compliance_score": 92,
    "summary": {
        "total_records": 5234,
        "active_records": 4890,
        "legal_holds": 2,
        "scheduled_deletions": 56,
        "executed_deletions": 123
    },
    "breakdown": [
        {
            "retention_category": "accounting",
            "count": 2345,
            "active": 2234,
            "expired": 111
        }
    ],
    "issues": [
        "12 records exceed retention period without deletion"
    ]
}
```

**Compliance Score:**
- 90-100%: Grün (Excellent)
- 70-89%: Gelb (Warning)
- 0-69%: Rot (Critical)

---

### 11. POST /dual-chatbot/v1/retention/legal-hold

**Beschreibung:** Legal Hold auf Ressource anwenden

**Permission:** `manage_options`

**Request Body:**
```json
{
    "resource_type": "chat_log",
    "resource_id": 42,
    "reason": "Rechtsstreit XY-2024-001"
}
```

**Response (200 OK):**
```json
{
    "success": true,
    "policy_id": 567,
    "message": "Legal hold applied successfully"
}
```

**Effekt:** Ressource wird von automatischer Löschung ausgenommen

---

### 12. DELETE /dual-chatbot/v1/retention/legal-hold/{id}

**Beschreibung:** Legal Hold aufheben

**Permission:** `manage_options`

**Request:**
```
DELETE /dual-chatbot/v1/retention/legal-hold/567
```

**Response (200 OK):**
```json
{
    "success": true,
    "message": "Legal hold released"
}
```

**Effekt:** Normale Retention-Policy wird wieder angewendet

---

### 13. GET /dual-chatbot/v1/user-data

**Beschreibung:** DSGVO Benutzersuche (Art. 15)

**Permission:** `manage_options`

**Query Parameters:**
- `email` (required): E-Mail-Adresse oder User-ID

**Request:**
```
GET /dual-chatbot/v1/user-data?email=test@example.com
```

**Response (200 OK):**
```json
{
    "user_email": "test@example.com",
    "user_id": 42,
    "total_records": 156,
    "chat_logs": 87,
    "analytics": 45,
    "sessions": 12,
    "retention_policies": 12
}
```

---

### 14. POST /dual-chatbot/v1/user-data/export

**Beschreibung:** DSGVO Art. 15 User Data Export

**Permission:** `manage_options`

**Request Body:**
```json
{
    "email": "test@example.com"
}
```

**Response (200 OK):**
```json
{
    "export_date": "2024-01-15T14:30:00Z",
    "user_email": "test@example.com",
    "user_id": 42,
    "data": {
        "chat_logs": [
            {
                "id": 123,
                "message": "Hallo!",
                "response": "Guten Tag!",
                "created_at": "2024-01-10 10:00:00"
            }
        ],
        "analytics_events": [...],
        "sessions": [...],
        "retention_policies": [...]
    }
}
```

**Verwendung:** DSGVO Art. 15 Auskunftsrecht, Download als JSON

---

### 15. DELETE /dual-chatbot/v1/user-data

**Beschreibung:** DSGVO Art. 17 Right to be forgotten

**Permission:** `manage_options`

**Request Body:**
```json
{
    "email": "test@example.com"
}
```

**Response (200 OK):**
```json
{
    "success": true,
    "deleted": 156,
    "breakdown": {
        "chat_logs": 87,
        "analytics_events": 45,
        "sessions": 12,
        "retention_policies": 12
    },
    "message": "All user data deleted successfully"
}
```

**Hinweis:** Unwiderruflich! Alle Daten werden permanent gelöscht.

---

## 🚨 ERROR RESPONSES

### 400 Bad Request
```json
{
    "code": "invalid_param",
    "message": "Invalid parameter: start_date must be in YYYY-MM-DD format",
    "data": {
        "status": 400
    }
}
```

### 401 Unauthorized
```json
{
    "code": "rest_cookie_invalid_nonce",
    "message": "Cookie nonce is invalid",
    "data": {
        "status": 401
    }
}
```

### 403 Forbidden
```json
{
    "code": "rest_forbidden",
    "message": "Sorry, you are not allowed to do that.",
    "data": {
        "status": 403
    }
}
```

### 500 Internal Server Error
```json
{
    "code": "internal_error",
    "message": "An unexpected error occurred",
    "data": {
        "status": 500
    }
}
```

---

## 📝 POSTMAN COLLECTION

**Import-URL:** `docs/postman-collection.json` (siehe QUICK_START_GUIDE.md)

**Enthält:**
- Alle 15 Endpoints mit Beispiel-Requests
- Environment-Variablen: `{{base_url}}`, `{{nonce}}`
- Test-Scripts für Response-Validierung

**Verwendung:**
1. Postman öffnen
2. Collection importieren
3. Environment erstellen:
   - `base_url`: `http://localhost/wordpress/wp-json`
   - `nonce`: `abc123...` (aus Browser-Console kopieren)
4. Requests ausführen

---

## 🔍 DEBUGGING

### Browser Console
```javascript
// Nonce abrufen
console.log(window.dualChatbotAdmin.nonce);

// REST API Request testen
fetch('/wp-json/dual-chatbot/v1/legal-links', {
    headers: { 'X-WP-Nonce': window.dualChatbotAdmin.nonce }
})
.then(r => r.json())
.then(console.log)
.catch(console.error);
```

### WordPress Debug Log
```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);

// Error-Log prüfen
tail -f wp-content/debug.log
```

### REST API Console
WordPress Admin > Tools > REST API Console (wenn Plugin installiert)

---

## 📚 WEITERE RESSOURCEN

- **Vollständige API-Docs:** `docs/REST_API_SETTINGS.md`
- **Quick Start Guide:** `QUICK_START_GUIDE.md`
- **Implementation Details:** `IMPLEMENTATION_COMPLETE.md`
- **Code-Beispiele:** `assets/js/admin-enterprise-components.js`

---

**🎯 QUICK TIPS**

1. **Nonce-Refresh:** Nonce ist 12h gültig, danach neu generieren
2. **Rate Limiting:** Max. 100 Requests pro Minute pro User (Admin-Endpoints)
3. **Caching:** GET-Responses sind 5 Minuten gecacht (Browser)
4. **Performance:** Batch-Requests wenn möglich (z.B. Bulk-Operations)
5. **Security:** Immer HTTPS in Production verwenden

---

**Version:** 1.1.0  
**Letzte Aktualisierung:** <?php echo date('Y-m-d'); ?>  
**Maintainer:** Dual Chatbot Development Team
