# QA Checklist: Disclaimer Text Field Removal

## Overview
This checklist validates the removal of the orphaned "Disclaimer Text" field from the Dual Chatbot Plugin.

**PR/Issue:** Remove orphaned "Disclaimer Text" field  
**Version:** 1.3.1  
**Test Date:** _____________  
**Tester:** _____________

---

## Pre-Upgrade Tests (Version 1.3.0)

### Admin Interface - Before
- [ ] Access Admin > Dual Chatbot > Privacy & Disclaimers
- [ ] Verify "Vollständiger Haftungsausschluss" field exists
- [ ] Verify "Frontend-Hinweis (kurz)" field exists
- [ ] Verify "Frontend-Hinweis anzeigen" checkbox exists
- [ ] Enter test text in "Vollständiger Haftungsausschluss" field
- [ ] Save settings
- [ ] Verify text is saved in database

### REST API - Before
- [ ] GET `/wp-json/dual-chatbot/v1/settings`
- [ ] Verify response includes `disclaimerText` field
- [ ] Verify response includes `disclaimerNotice` field
- [ ] Note the values for comparison after upgrade

### Frontend - Before
- [ ] Enable "Frontend-Hinweis anzeigen" toggle
- [ ] Enter text in "Frontend-Hinweis (kurz)" field
- [ ] Save and view frontend chat
- [ ] Verify disclaimer notice appears in chat footer
- [ ] Take screenshot for comparison

---

## Upgrade to Version 1.3.1

### Upgrade Process
- [ ] Deploy plugin version 1.3.1
- [ ] Access any admin page to trigger upgrade hook
- [ ] Check for PHP errors in error logs
- [ ] Verify no fatal errors during upgrade

### Database Migration
- [ ] Check database: `SELECT * FROM wp_options WHERE option_name = 'dual_chatbot_disclaimer_text'`
- [ ] Verify the option no longer exists (should return 0 rows)
- [ ] Check: `SELECT option_value FROM wp_options WHERE option_name = 'dual_chatbot_db_version'`
- [ ] Verify version is '1.3.1' or higher

---

## Post-Upgrade Tests (Version 1.3.1)

### Admin Interface - After

#### Layout & Fields
- [ ] Access Admin > Dual Chatbot > Privacy & Disclaimers
- [ ] Verify "Vollständiger Haftungsausschluss" field is REMOVED
- [ ] Verify preview box with "Aktuell verwendeter Text (Admin)" is REMOVED
- [ ] Verify "Frontend-Hinweis anzeigen" checkbox still exists
- [ ] Verify "Disclaimer-Hinweis" textarea field exists
- [ ] Verify field order: Toggle first, then textarea
- [ ] Verify no JavaScript errors in browser console

#### Functionality
- [ ] Toggle "Frontend-Hinweis anzeigen" ON
- [ ] Enter test text in "Disclaimer-Hinweis" field
- [ ] Click "Save Settings"
- [ ] Verify success message appears
- [ ] Refresh page
- [ ] Verify text is still present in "Disclaimer-Hinweis" field
- [ ] Verify toggle state is preserved

#### Edge Cases
- [ ] Clear "Disclaimer-Hinweis" field (leave empty)
- [ ] Save settings
- [ ] Verify no errors
- [ ] Enter HTML in "Disclaimer-Hinweis" field (e.g., `<strong>Test</strong>`)
- [ ] Save settings
- [ ] Verify HTML is sanitized appropriately

### REST API - After

#### GET Endpoint
- [ ] GET `/wp-json/dual-chatbot/v1/settings`
- [ ] Verify response does NOT include `disclaimerText` field
- [ ] Verify response includes `showDisclaimer` field
- [ ] Verify response includes `disclaimerNotice` field
- [ ] Verify response structure is valid JSON
- [ ] Verify no 500 errors

#### POST Endpoint
- [ ] POST to `/wp-json/dual-chatbot/v1/settings` with valid nonce
- [ ] Body: `{"showDisclaimer": "1", "disclaimerNotice": "Test notice"}`
- [ ] Verify 200 OK response
- [ ] Verify settings are updated
- [ ] Try: POST with old field `{"disclaimerText": "Old field"}`
- [ ] Verify no error (field should be ignored)

#### Error Handling
- [ ] POST without authentication
- [ ] Verify 403 Forbidden response
- [ ] POST with invalid JSON
- [ ] Verify 400 Bad Request response

### Frontend Behavior - After

#### Display Logic
- [ ] Enable toggle: `showDisclaimer = true`
- [ ] Set notice text: "Test disclaimer notice"
- [ ] Save settings
- [ ] View frontend chat widget
- [ ] Verify disclaimer appears in footer
- [ ] Verify text matches "Test disclaimer notice"
- [ ] Verify "Datenschutzerklärung" link is present
- [ ] Take screenshot

#### Empty Notice Test
- [ ] Enable toggle: `showDisclaimer = true`
- [ ] Clear notice text (leave empty)
- [ ] Save settings
- [ ] View frontend chat widget
- [ ] Verify disclaimer does NOT appear (empty box should not show)
- [ ] Take screenshot

#### Toggle Off Test
- [ ] Disable toggle: `showDisclaimer = false`
- [ ] Set notice text: "Test disclaimer notice"
- [ ] Save settings
- [ ] View frontend chat widget
- [ ] Verify disclaimer does NOT appear
- [ ] Take screenshot

#### All Conditions Test
- [ ] Enable toggle: `showDisclaimer = true`
- [ ] Set notice text: "Final test notice"
- [ ] Save settings
- [ ] Clear browser cache
- [ ] Open chat in incognito/private window
- [ ] Verify disclaimer appears correctly
- [ ] Verify styling is correct

### Backwards Compatibility

#### PHP Code
- [ ] Check that `get_disclaimer_text()` method still exists
- [ ] Verify method is marked `@deprecated` in source
- [ ] Verify method doesn't cause errors when called
- [ ] Check that `get_frontend_disclaimer_notice()` works correctly

#### Database
- [ ] Verify `dual_chatbot_show_disclaimer` option still exists
- [ ] Verify `dual_chatbot_disclaimer_notice` option still exists
- [ ] Verify old option `dual_chatbot_disclaimer_text` is deleted

---

## Multisite Tests (If Applicable)

### Network Admin
- [ ] Access Network Admin
- [ ] Verify plugin upgrade succeeded network-wide
- [ ] Check error logs for any multisite-specific issues

### Individual Sites
- [ ] Test on at least 2 different sites in network
- [ ] For each site:
  - [ ] Verify admin UI is correct
  - [ ] Verify settings save correctly
  - [ ] Verify frontend displays correctly
  - [ ] Verify migration ran (check db_version)

---

## Documentation Tests

### REST API Documentation
- [ ] Open `docs/REST_API_SETTINGS.md`
- [ ] Verify `disclaimerText` is removed from field list
- [ ] Verify `disclaimerNotice` description is updated
- [ ] Verify example JSON responses don't include `disclaimerText`

### Migration Documentation
- [ ] Open `MIGRATION_DISCLAIMER_TEXT.md`
- [ ] Verify migration steps are clear
- [ ] Verify API consumer guidance is provided
- [ ] Verify rollback instructions are present

---

## Unit Tests

### PHP Tests
- [ ] Run: `composer test` or `vendor/bin/phpunit`
- [ ] Verify all tests pass
- [ ] Check `tests/Unit/DisclaimerTest.php`
- [ ] Verify deprecated test expectations are correct

### JavaScript Tests (if applicable)
- [ ] Run: `npm test` (if tests exist)
- [ ] Verify no failures related to disclaimer changes

---

## Performance & Security

### Performance
- [ ] Measure admin page load time (before/after)
- [ ] Measure REST API response time (before/after)
- [ ] Verify no degradation

### Security
- [ ] Verify field sanitization still works (`wp_kses_post`)
- [ ] Test XSS: Enter `<script>alert('xss')</script>` in notice field
- [ ] Verify script is stripped/escaped
- [ ] Test SQL injection: Enter `' OR 1=1 --` in notice field
- [ ] Verify no database errors

---

## Browser Compatibility

Test admin interface in:
- [ ] Chrome/Edge (latest)
- [ ] Firefox (latest)
- [ ] Safari (latest, macOS/iOS)
- [ ] Mobile browsers (responsive check)

---

## Regression Tests

### Unrelated Features
- [ ] Verify FAQ mode still works
- [ ] Verify Advisor mode still works
- [ ] Verify analytics still work
- [ ] Verify other privacy settings save correctly
- [ ] Verify branding settings unchanged
- [ ] Verify API keys section unchanged

---

## Final Checks

### Code Review
- [ ] All PHP files have no syntax errors
- [ ] All JavaScript files have no syntax errors
- [ ] No debug code left in (console.log, var_dump, etc.)
- [ ] Comments are clear and accurate

### Git & Deployment
- [ ] Changes committed with clear message
- [ ] Branch pushed to repository
- [ ] Pull request created
- [ ] Code reviewed by team member
- [ ] CI/CD tests pass (if applicable)

---

## Sign-Off

### Issues Found
List any issues discovered during testing:
1. _______________________________________________
2. _______________________________________________
3. _______________________________________________

### Test Results
- [ ] All tests passed - Ready for production
- [ ] Some tests failed - Needs fixes (see issues above)
- [ ] Major issues found - Not ready for production

**Tester Signature:** _______________ **Date:** _______________

**Reviewer Signature:** _______________ **Date:** _______________
