# Privacy & GDPR Compliance

This document describes the privacy features and GDPR compliance mechanisms of the Dual Chatbot Plugin.

## Overview

The Dual Chatbot Plugin is designed with privacy and GDPR compliance in mind. It provides tools for administrators to manage user data, comply with data subject access requests (DSAR), and maintain data retention policies.

## Data Collection

### What Data is Collected

The plugin collects the following data:

1. **Chat History**
   - User messages and bot responses
   - Session IDs
   - User IDs (for logged-in users)
   - Timestamps
   - Context (FAQ vs Advisor)

2. **Analytics Data** (Optional, Opt-in)
   - Session start/end events
   - Message latency metrics
   - Performance metrics
   - Anonymized client identifiers (hashed with private salt)

3. **Session Metadata**
   - Session titles
   - Creation and update timestamps
   - User associations

### Legal Basis for Processing

- **Legitimate Interest**: Chat functionality is necessary for the operation of the service
- **Consent**: Analytics collection requires explicit opt-in
- **Contract**: Member advisory services require data processing for service delivery

## Privacy Features

### 1. Analytics Opt-In

Analytics collection is **disabled by default** and requires explicit administrator opt-in:

- Navigate to **Settings → Dual Chatbot → Data & Privacy**
- Enable "Allow anonymized usage analytics"
- When disabled, no analytics data is written to the database

### 2. Data Retention

Administrators can configure automatic data retention:

- **Default**: 180 days
- **Range**: 7-730 days
- **Automatic Cleanup**: Daily cron job removes expired records
- **Safe Mode**: Option to delete in small batches instead of TRUNCATE

Configuration:
1. Navigate to **Settings → Dual Chatbot → Data & Privacy**
2. Set "Retention (days)" to desired value
3. Save settings

### 3. Data Export (DSAR)

Administrators can export all data for a specific user:

**To Export User Data:**
1. Navigate to **Settings → Dual Chatbot → Data & Privacy**
2. Scroll to "Data Subject Access Requests"
3. Enter user email or user ID
4. Click "Export User Data"
5. A JSON file will be downloaded containing:
   - User information
   - All chat history
   - All analytics records
   - Timestamps in ISO 8601 format

**Export Format:**
```json
{
  "exported_at": "2024-01-15T10:30:00+00:00",
  "user_id": 123,
  "user_login": "username",
  "user_email": "user@example.com",
  "records": {
    "history": [...],
    "analytics": [...]
  }
}
```

### 4. Data Deletion (Right to be Forgotten)

Administrators can delete all data for a specific user:

**To Delete User Data:**
1. Navigate to **Settings → Dual Chatbot → Data & Privacy**
2. Scroll to "Data Subject Access Requests"
3. Enter user email or user ID
4. Click "Delete User Data"
5. Confirm the deletion
6. All chat history and analytics for the user will be permanently deleted

**What is Deleted:**
- All messages (user and bot) from all sessions
- All analytics events associated with the user
- Session metadata

**Important Notes:**
- This action is **irreversible**
- Knowledge base content is NOT deleted (it's shared across all users)
- User account itself is NOT deleted (only chatbot data)

### 5. Anonymization

The plugin implements privacy-preserving techniques:

- **Client IDs**: Hashed with a private salt before storage
- **IP Addresses**: Not stored directly in analytics
- **PII Minimization**: Only essential data is collected

### 6. Uninstall Data Purge

When uninstalling the plugin:

1. Navigate to **Settings → Dual Chatbot → Data & Privacy**
2. Enable "Purge all data on uninstall"
3. Save settings
4. When the plugin is uninstalled, all data will be removed:
   - Chat history table
   - Sessions table
   - Knowledge base table
   - Analytics table
   - All plugin options

## Security Measures

### Nonce Verification

All admin actions and API requests are protected with WordPress nonces:
- Export and delete operations require valid nonces
- REST API endpoints verify `X-WP-Nonce` header
- Prevents CSRF attacks

### Capability Checks

DSAR operations require `manage_options` capability:
- Only administrators can export user data
- Only administrators can delete user data
- Role-based access control for all sensitive operations

### Prepared Statements

All database queries use prepared statements:
- Prevents SQL injection attacks
- Parameters are properly escaped
- Complies with WordPress coding standards

### Rate Limiting

API endpoints implement rate limiting:
- Prevents abuse and DoS attacks
- Configurable limits per user/IP
- Returns `429 Too Many Requests` with `Retry-After` header

## Multisite Considerations

In WordPress multisite installations:

1. **Site-Specific Data**: Each site has its own database tables
2. **Network Activation**: Plugin can be network-activated
3. **Per-Site Settings**: Privacy settings are per-site
4. **DSAR Per Site**: Export/delete must be performed on each site separately

## Developer Hooks

### Filters

```php
// Customize retention period programmatically
add_filter('dual_chatbot_retention_days', function($days) {
    return 90; // Override to 90 days
});

// Disable analytics completely
add_filter('dual_chatbot_analytics_enabled', '__return_false');

// Customize rate limits
add_filter('dual_chatbot_rl_max', function($max) {
    return 50; // Allow 50 requests per window
});
```

### Actions

```php
// Run custom code after data export
add_action('dual_chatbot_after_export', function($user_id, $data) {
    // Log export event
    error_log("User {$user_id} data exported");
}, 10, 2);

// Run custom code after data deletion
add_action('dual_chatbot_after_delete', function($user_id, $deleted_count) {
    // Log deletion event
    error_log("Deleted {$deleted_count} records for user {$user_id}");
}, 10, 2);
```

## Compliance Checklist

- ✅ Data minimization: Only collect necessary data
- ✅ Purpose limitation: Data used only for stated purposes
- ✅ Storage limitation: Automatic retention/deletion
- ✅ Right to access: Export functionality
- ✅ Right to erasure: Delete functionality
- ✅ Security measures: Encryption, access control, rate limiting
- ✅ Transparency: This documentation
- ✅ Consent: Analytics opt-in

## Support

For privacy-related questions or GDPR compliance assistance:
- Review this documentation
- Check the [main README](README.md)
- Consult the [developers guide](DEVELOPERS.md)
- Contact your legal advisor for specific compliance requirements

## Updates

This document is maintained alongside the plugin. Check the [CHANGELOG](CHANGELOG.md) for privacy-related updates.

Last Updated: 2024-01-15
