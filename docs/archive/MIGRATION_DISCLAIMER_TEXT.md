# Migration Guide: Removal of Disclaimer Text Field

## Summary

This migration removes the orphaned "Disclaimer Text" field from the Dual Chatbot Plugin's privacy settings. The field was non-functional as changes to it did not appear anywhere in the frontend.

**Version:** 1.3.1  
**Date:** 2024  
**Type:** Breaking change for REST API consumers (field removed)

## What Changed

### Removed
- **Admin UI:** "Vollständiger Haftungsausschluss" textarea field
- **Admin UI:** Preview box showing current disclaimer text
- **REST API:** `disclaimerText` field in GET/POST responses
- **Database Option:** `dual_chatbot_disclaimer_text` (automatically deleted on upgrade)
- **PHP Constant:** `Dual_Chatbot_Plugin::OPTION_DISCLAIMER_TEXT` (removed from active use)

### Kept
- **Admin UI:** "Frontend-Hinweis anzeigen" checkbox (Show Disclaimer toggle)
- **Admin UI:** "Disclaimer-Hinweis" textarea field (for chat footer notice)
- **REST API:** `showDisclaimer` boolean field
- **REST API:** `disclaimerNotice` text field
- **Database Option:** `dual_chatbot_show_disclaimer`
- **Database Option:** `dual_chatbot_disclaimer_notice`

### Updated
- **PHP Method:** `get_disclaimer_text()` marked as `@deprecated` (kept for backwards compatibility)
- **Frontend Logic:** Now checks both `showDisclaimer = true` AND `disclaimerNotice` is not empty before displaying

## Migration Steps

### Automatic Migration
The plugin automatically performs the following on upgrade to v1.3.1:
1. Deletes the `dual_chatbot_disclaimer_text` database option
2. No action required from site administrators

### For Plugin Administrators
1. Update to plugin version 1.3.1 or later
2. Visit the admin settings page to verify the UI is correct
3. The "Disclaimer-Hinweis" field now contains the text shown in the chat footer
4. Toggle "Frontend-Hinweis anzeigen" to show/hide the disclaimer in the chat

### For API Consumers
If you're consuming the REST API (`/wp-json/dual-chatbot/v1/settings`):

**Before (v1.3.0 and earlier):**
```json
{
  "showDisclaimer": "1",
  "disclaimerText": "Full disclaimer text...",
  "disclaimerNotice": "Brief notice..."
}
```

**After (v1.3.1+):**
```json
{
  "showDisclaimer": "1",
  "disclaimerNotice": "Brief notice..."
}
```

**Action Required:**
- Remove any code that reads or writes the `disclaimerText` field
- Use `disclaimerNotice` for the chat footer text
- The field simply won't be present in responses (no errors will occur)

### For Theme/Plugin Developers
If your custom code references `OPTION_DISCLAIMER_TEXT`:

```php
// OLD (will no longer work)
$text = get_option(Dual_Chatbot_Plugin::OPTION_DISCLAIMER_TEXT, '');

// NEW (use this instead)
$notice = get_option(Dual_Chatbot_Plugin::OPTION_DISCLAIMER_NOTICE, '');
```

Or use the provided method:
```php
// This still works and returns the notice text
$notice = Dual_Chatbot_Plugin::get_frontend_disclaimer_notice();
```

## Frontend Behavior

### Before
Disclaimer was shown if `showDisclaimer = true`, regardless of whether text was empty.

### After
Disclaimer is shown only if:
1. `showDisclaimer = true` **AND**
2. `disclaimerNotice` is not empty (has actual text)

This prevents showing an empty disclaimer box when no notice text is configured.

## Multisite Considerations

The migration runs on each site in a multisite network when the site's admin area is accessed. The database version check ensures the migration runs exactly once per site.

## Rollback

If you need to rollback to a version before 1.3.1:
1. The `disclaimerText` field will reappear in the admin UI
2. The database option will be recreated as empty if you save settings
3. No data loss occurs (the field was unused anyway)

## Testing Checklist

After upgrading, verify:
- [ ] Admin settings page loads without errors
- [ ] Privacy & Disclaimers section shows only toggle + notice field
- [ ] Saving settings works correctly
- [ ] Frontend chat displays disclaimer when toggle is ON and text is not empty
- [ ] Frontend chat hides disclaimer when toggle is OFF
- [ ] Frontend chat hides disclaimer when toggle is ON but text is empty
- [ ] REST API GET returns settings without `disclaimerText` field
- [ ] REST API POST updates `disclaimerNotice` correctly

## Support

If you encounter issues after this migration:
1. Check that you're using plugin version 1.3.1 or later
2. Clear any REST API caches
3. Verify browser cache is cleared for admin interface
4. Check browser console for JavaScript errors

## Technical Details

### Files Modified
- `includes/admin/privacy-settings.php` - Admin UI
- `assets/js/admin.js` - Admin JavaScript
- `includes/rest-api.php` - REST API endpoints
- `dual-chatbot-plugin.php` - Core plugin, constants, migration
- `assets/js/chatbot.js` - Frontend display logic
- `docs/REST_API_SETTINGS.md` - API documentation
- `tests/Unit/DisclaimerTest.php` - Unit tests

### Database Changes
```sql
-- Automatically executed on upgrade to 1.3.1
DELETE FROM wp_options WHERE option_name = 'dual_chatbot_disclaimer_text';
```

### Migration Code
```php
// In dual-chatbot-plugin.php, maybe_upgrade_schema() method
if (version_compare($installed, '1.3.1', '<')) {
    delete_option('dual_chatbot_disclaimer_text');
}
```
