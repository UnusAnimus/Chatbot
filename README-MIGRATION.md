# RAG Consolidation Migration Guide

## Overview

This document describes the consolidation of the Dual Chatbot Plugin's RAG (Retrieval-Augmented Generation) implementation from a dual-stack architecture to a unified single-pipeline system.

## What Changed

### 1. Single RAG Pipeline

**Before:**
- Two parallel RAG systems existed:
  - Primary: `chatbot_knowledge` table with `includes/knowledge-indexer.php`
  - Secondary (RAG-v2): `dcb_docs`, `dcb_chunks`, `dcb_embeddings`, `dcb_queue` tables with `includes/rag-*.php`

**After:**
- Only the primary system is used: `chatbot_knowledge`, `chatbot_history`, `chatbot_sessions`, `dual_chatbot_analytics`
- RAG-v2 stack is deprecated and disabled by default
- Feature flag `dcb_feature_rag_v2` controls visibility of legacy RAG-v2 admin pages (default: disabled)

### 2. Unified Admin UI

**Before:**
- Multiple admin interfaces:
  - Settings page (SPA)
  - Classic RAG admin pages (`rag-admin.php`)
  - Separate FAQ/Members knowledge pages

**After:**
- Single SPA-based admin interface
- Deep-link submenus route to specific SPA tabs:
  - **Wissensbasisverwaltung** → SPA with `initialTab="knowledge-base"`
  - **RAG / Embeddings** → SPA with `initialTab="knowledge"`
- Classic admin pages hidden behind feature flag

### 3. Standardized REST API

**Before:**
- Two REST namespaces:
  - `dual-chatbot/v1` (primary, with dash)
  - `dualchatbot/v1` (RAG-v2, without dash)

**After:**
- Single namespace: `dual-chatbot/v1` (with dash)
- Legacy `dualchatbot/v1` endpoints disabled by default
- Controlled by `dcb_feature_rag_v2` feature flag

### 4. Capability Management

**Before:**
- Capabilities assigned only on activation

**After:**
- Idempotent capability assignment on `admin_init`
- Ensures capabilities are present even if activation was missed
- Capabilities granted:
  - `administrator`: `dcb_manage_faq`, `dcb_manage_members`, `dcb_members_access`
  - `editor`: `dcb_manage_faq`

### 5. Settings Keys

**Before:**
- Mixed option keys:
  - `dual_chatbot_*` (primary)
  - `dcb_*` (RAG-v2)

**After:**
- Canonical keys use `dual_chatbot_*` prefix
- Backward compatibility mapping for `dcb_*` keys
- Migration upgrader copies values from deprecated keys

## Migration Path

### For Existing Installations

1. **Automatic Migration on Update:**
   - Capabilities will be assigned automatically on first admin page load
   - Settings will be migrated from `dcb_*` to `dual_chatbot_*` keys automatically
   - No manual intervention required for most installations

2. **If Using RAG-v2 Tables:**
   - Data in `dcb_docs`, `dcb_chunks`, `dcb_embeddings` remains but is unused
   - **Recommended**: Run WP-CLI command to migrate data:
     ```bash
     wp dcb migrate-rag
     ```
   - Optional: Enable feature flag `dcb_feature_rag_v2=1` to access legacy admin pages
   - View migration statistics:
     ```bash
     wp dcb rag-stats
     ```

3. **Settings Migration:**
   - Existing settings are preserved
   - New canonical key mapping ensures backward compatibility
   - No action required

### For New Installations

- Only the unified RAG pipeline is active
- No legacy tables or admin pages
- Clean, streamlined configuration

## WP-CLI Commands

The plugin includes WP-CLI commands to help with migration and maintenance:

### Migrate RAG Data

Migrate documents and chunks from RAG-v2 tables to primary knowledge base:

```bash
# Perform migration
wp dcb migrate-rag

# Dry run (see what would be migrated without making changes)
wp dcb migrate-rag --dry-run
```

**Features:**
- Idempotent: Safe to run multiple times
- Skips duplicates automatically
- Migrates documents and chunks
- Preserves bot type and subscope
- Note: Embeddings need to be regenerated after migration

### View Statistics

View statistics about both RAG implementations:

```bash
wp dcb rag-stats
```

Shows:
- Number of chunks in primary system (chatbot_knowledge)
- Number of documents and chunks in RAG-v2 system (dcb_*)
- Feature flag status

## Feature Flag

The `dcb_feature_rag_v2` option controls legacy features:

```php
// Enable legacy RAG-v2 features (not recommended)
update_option('dcb_feature_rag_v2', 1);

// Disable legacy features (default)
update_option('dcb_feature_rag_v2', 0);
```

When enabled (`1`):
- Classic RAG admin pages are visible
- `dualchatbot/v1` REST endpoints are available

When disabled (`0`, default):
- Only SPA admin interface is available
- Only `dual-chatbot/v1` REST endpoints are active

## Database Tables

### Active Tables (Primary System)

| Table | Purpose |
|-------|---------|
| `{prefix}chatbot_knowledge` | Stores document chunks and embeddings |
| `{prefix}chatbot_history` | Chat conversation history |
| `{prefix}chatbot_sessions` | Chat session metadata |
| `{prefix}dual_chatbot_analytics` | Privacy-friendly usage metrics |

### Deprecated Tables (RAG-v2)

| Table | Status |
|-------|--------|
| `{prefix}dcb_docs` | Deprecated, not used |
| `{prefix}dcb_chunks` | Deprecated, not used |
| `{prefix}dcb_embeddings` | Deprecated, not used |
| `{prefix}dcb_queue` | Deprecated, not used |

These tables are not automatically deleted but are no longer used. They will be cleaned up on uninstall if data deletion is enabled.

## Admin Menu Structure

New consolidated menu structure:

```
Dual Chatbot
├── Dashboard
├── Einstellungen (Settings SPA)
├── Wissensbasisverwaltung (Knowledge Base - SPA deep-link)
└── RAG / Embeddings (RAG - SPA deep-link)
```

## REST API Endpoints

### Active Endpoints (`dual-chatbot/v1`)

- `POST /dual-chatbot/v1/submit_message` - Submit chat message with RAG context
- `GET /dual-chatbot/v1/suggestions` - Get FAQ suggestions
- `POST /dual-chatbot/v1/transcribe` - Audio transcription
- All settings API endpoints

### Deprecated Endpoints (`dualchatbot/v1`)

- Disabled by default (feature flag controls visibility)
- Legacy endpoints from RAG-v2 implementation

## Security Improvements

1. **Nonce Verification:** All endpoints verify WordPress nonces
2. **Capability Checks:** Proper capability checks on all admin operations
3. **Rate Limiting:** FAQ endpoints are rate-limited per IP/session
4. **No File Path Exposure:** Source information returns safe labels only
5. **Protected Uploads:** All uploads stored in protected directory with `.htaccess`

## Rollback Procedure

If issues arise after upgrade:

1. **Enable Legacy Features:**
   ```php
   update_option('dcb_feature_rag_v2', 1);
   ```

2. **Access Classic Admin:**
   - Navigate to the now-visible classic admin pages
   - Legacy functionality will be available

3. **Report Issues:**
   - Document the specific problem
   - Include PHP and WordPress versions
   - Check error logs for details

## Support

For questions or issues:
- Check [main README](README.md)
- Review [RAG_IMPLEMENTATION.md](RAG_IMPLEMENTATION.md) for technical details
- Open an issue on GitHub

## Timeline

- **Version 1.0.0:** Initial RAG-v2 implementation
- **Current Version:** Consolidated to single RAG pipeline
- **Future:** RAG-v2 tables and code will be removed entirely

Last Updated: 2024-01-15
