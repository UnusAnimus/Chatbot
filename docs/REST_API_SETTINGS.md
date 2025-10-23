# REST API Settings Endpoints - Testing Guide

## Overview

This document describes how to manually test the new REST API settings endpoints:
- `GET /wp-json/dual-chatbot/v1/settings`
- `POST /wp-json/dual-chatbot/v1/settings`

## Prerequisites

1. WordPress admin user with `manage_options` capability
2. Plugin activated
3. Valid WP nonce from frontend

## Getting a Nonce

You can get a nonce from any WordPress admin page by running this in the browser console:
```javascript
wpApiSettings.nonce
```

Or programmatically:
```php
wp_create_nonce('wp_rest')
```

## Testing GET Endpoint

### Using curl

```bash
# Replace YOUR_NONCE and YOUR_DOMAIN
curl -X GET 'https://YOUR_DOMAIN/wp-json/dual-chatbot/v1/settings' \
  -H 'X-WP-Nonce: YOUR_NONCE' \
  -H 'Content-Type: application/json'
```

### Expected Response

```json
{
  "primaryColor": "#10a37f",
  "iconColor": "",
  "headerTextColor": "",
  "bubbleShape": "",
  "bubbleSize": "",
  "bubblePosition": "",
  "popupWidth": 0,
  "popupHeight": 0,
  "popupBorderRadius": "",
  "popupBorderColor": "",
  "popupHeaderBgColor": "",
  "popupHeaderTextColor": "",
  "popupBodyBgColor": "",
  "bubbleIconUrl": "",
  "minimizedLabel": "",
  "faqHeaderTitle": "FAQ",
  "advisorHeaderTitle": "Berater-Chat",
  "greetingFaq": "Hallo! Ich bin der FAQ-Bot. Wobei kann ich helfen?",
  "greetingMembers": "Willkommen! Ich bin der Mitglieder-Bot. Wie darf ich unterstützen?",
  "popupGreeting": "Hallo! Wie können wir Ihnen heute helfen?",
  "theme": "light",
  "openaiKey_set": false,
  "whisperKey_set": false,
  "ragKey_set": false,
  "myaplefyEndpoint": "",
  "webSearchEnabled": "0",
  "webSearchResults": 0,
  "webSearchApiEndpoint": "",
  "webSearchKey_set": false,
  "profileUrlOverride": "",
  "profileUrl": "/profil",
  "accountPageId": 0,
  "showDisclaimer": "0",
  "disclaimerNotice": "",
  "analyticsOptout": "0",
  "inputPlaceholder": "",
  "faqModel": "",
  "advisorModel": "",
  "analyticsSalt_set": false,
  "enabled": "1",
  "faqEnabled": "1",
  "advisorEnabled": "1",
  "maxMessageLength": 2000,
  "simulateMembership": "0",
  "prechatEnabled": "0",
  "prechatRequireName": "0",
  "prechatRequireEmail": "0"
}
```

### Key Security Features

1. **API Keys Masked**: Note that `openaiKey_set`, `whisperKey_set`, `ragKey_set`, `webSearchKey_set`, and `analyticsSalt_set` return boolean flags instead of actual keys
2. **Nonce Required**: Requests without valid nonce return 403
3. **Capability Check**: Only users with `manage_options` can access

## Testing POST Endpoint

### Partial Update Example

Update only the fields you want to change:

```bash
curl -X POST 'https://YOUR_DOMAIN/wp-json/dual-chatbot/v1/settings' \
  -H 'X-WP-Nonce: YOUR_NONCE' \
  -H 'Content-Type: application/json' \
  -d '{
    "primaryColor": "#ff0000",
    "enabled": "1",
    "faqEnabled": "1"
  }'
```

### Update API Key Example

```bash
curl -X POST 'https://YOUR_DOMAIN/wp-json/dual-chatbot/v1/settings' \
  -H 'X-WP-Nonce: YOUR_NONCE' \
  -H 'Content-Type: application/json' \
  -d '{
    "openaiKey": "sk-proj-abc123..."
  }'
```

After this, GET will show:
```json
{
  "openaiKey_set": true,
  ...
}
```

### Response

POST returns the full settings object (same as GET) with updated values.

## Error Handling

### 403 Forbidden - Missing Nonce
```json
{
  "code": "dcb_rest_forbidden",
  "message": "Invalid or missing REST nonce.",
  "data": {
    "status": 403
  }
}
```

### 403 Forbidden - Insufficient Permissions
```json
{
  "code": "dcb_rest_cap",
  "message": "Insufficient permissions.",
  "data": {
    "status": 403
  }
}
```

### 400 Bad Request - Invalid JSON
```json
{
  "code": "invalid_json",
  "message": "Invalid JSON payload.",
  "data": {
    "status": 400
  }
}
```

## Field Mapping Reference

### Branding / Design
- `primaryColor`, `iconColor`, `headerTextColor` - Hex colors
- `bubbleShape`, `bubbleSize`, `bubblePosition` - Text fields
- `popupWidth`, `popupHeight` - Integers
- `popupBorderRadius`, `popupBorderColor` - Text/Hex
- `popupHeaderBgColor`, `popupHeaderTextColor`, `popupBodyBgColor` - Hex colors
- `bubbleIconUrl` - URL
- `minimizedLabel` - Text
- `faqHeaderTitle`, `advisorHeaderTitle` - Text
- `greetingFaq`, `greetingMembers`, `popupGreeting` - HTML text
- `theme` - Enum: 'light' or 'dark'

### Integrations (API Keys as Secrets)
- `openaiKey` → `openaiKey_set` (write/read)
- `whisperKey` → `whisperKey_set` (write/read)
- `ragKey` → `ragKey_set` (write/read)
- `myaplefyEndpoint` - URL
- `webSearchEnabled` - Boolean string '0' or '1'
- `webSearchResults` - Integer
- `webSearchApiEndpoint` - URL
- `webSearchKey` → `webSearchKey_set` (write/read)

### Accounts
- `profileUrlOverride` - URL
- `profileUrl` - URL
- `accountPageId` - Integer (page ID)

### Privacy
- `showDisclaimer` - Boolean string '0' or '1'
- `disclaimerNotice` - HTML text (brief notice shown in chatbot footer when toggle is enabled)
- `analyticsOptout` - Boolean string '0' or '1'

### Knowledge Defaults
- `inputPlaceholder` - Text
- `faqModel` - Enum: 'gpt-3.5-turbo', 'gpt-4', 'gpt-4o'
- `advisorModel` - Enum: 'gpt-3.5-turbo', 'gpt-4', 'gpt-4o'

### Analytics
- `analyticsSalt` → `analyticsSalt_set` (write/read)

### General
- `enabled`, `faqEnabled`, `advisorEnabled` - Boolean strings '0' or '1'
- `maxMessageLength` - Integer (50-8000)
- `simulateMembership` - Boolean string '0' or '1'
- `prechatEnabled`, `prechatRequireName`, `prechatRequireEmail` - Boolean strings '0' or '1'

## JavaScript Example (Frontend)

```javascript
// GET settings
async function getSettings() {
  const response = await fetch('/wp-json/dual-chatbot/v1/settings', {
    headers: {
      'X-WP-Nonce': wpApiSettings.nonce,
      'Content-Type': 'application/json'
    }
  });
  return await response.json();
}

// Update settings
async function updateSettings(changes) {
  const response = await fetch('/wp-json/dual-chatbot/v1/settings', {
    method: 'POST',
    headers: {
      'X-WP-Nonce': wpApiSettings.nonce,
      'Content-Type': 'application/json'
    },
    body: JSON.stringify(changes)
  });
  return await response.json();
}

// Example usage
(async () => {
  const settings = await getSettings();
  console.log('Current settings:', settings);
  
  const updated = await updateSettings({
    primaryColor: '#00ff00',
    enabled: '1'
  });
  console.log('Updated settings:', updated);
})();
```

## Security Considerations

1. **Secrets Never Exposed**: API keys are never returned in plain text
2. **Nonce Validation**: Every request validates X-WP-Nonce header against 'wp_rest'
3. **Capability Check**: Only users with 'manage_options' capability can access
4. **Sanitization**: All inputs are sanitized using WordPress functions or custom sanitizers
5. **Validation**: Values are validated according to their expected types and constraints
6. **Autoload Disabled**: Secrets are stored with autoload='no' for performance
7. **No Logging**: Secrets are never logged

## Implementation Details

- **Namespace**: `dual-chatbot/v1`
- **Routes**: `/settings` (both GET and POST)
- **Permission Callback**: `permission_manage_settings` (checks nonce + capability)
- **Handlers**: `handle_get_settings`, `handle_update_settings`
- **Location**: `includes/rest-api.php` in `Dual_Chatbot_Rest_API` class
