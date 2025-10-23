# Data Flow Diagram: Admin Settings

```
┌─────────────────────────────────────────────────────────────────────────┐
│                         WordPress Admin Page                             │
│                     (admin.php?page=dual-chatbot-settings)              │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    │ PHP enqueues
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                        assets/js/admin.js                                │
│  ┌───────────────────────────────────────────────────────────────────┐  │
│  │                     Settings Component                            │  │
│  │                                                                   │  │
│  │  [State]                                                          │  │
│  │  • settings: {}          ← Current settings from API             │  │
│  │  • saving: false         ← Save in progress flag                 │  │
│  │  • notice: null          ← Success/error message                 │  │
│  │  • loading: true         ← Initial load flag                     │  │
│  │                                                                   │  │
│  │  ┌─────────────────────────────────────────────────────────┐    │  │
│  │  │              useEffect (on mount)                        │    │  │
│  │  │  ┌──────────────────────────────────────────────────┐   │    │  │
│  │  │  │ wp.apiFetch({                                    │   │    │  │
│  │  │  │   path: '/dual-chatbot/v1/settings',            │   │    │  │
│  │  │  │   method: 'GET',                                 │   │    │  │
│  │  │  │   headers: { 'X-WP-Nonce': config.nonce }       │   │    │  │
│  │  │  │ })                                               │   │    │  │
│  │  │  └──────────────────────────────────────────────────┘   │    │  │
│  │  └─────────────────────────────────────────────────────────┘    │  │
│  │                          │                                        │  │
│  │                          ▼                                        │  │
│  │              setSettings(data) ─── Update state                  │  │
│  │              setLoading(false)                                   │  │
│  │                                                                   │  │
│  └───────────────────────────────────────────────────────────────────┘  │
│                                                                          │
│  ┌───────────────────────────────────────────────────────────────────┐  │
│  │               Section Renderers (9 total)                         │  │
│  │                                                                   │  │
│  │  renderGeneralSettings(settings, saveSettings, saving)           │  │
│  │  renderBrandingSettings(settings, saveSettings, saving)          │  │
│  │  renderIntegrationsSettings(settings, saveSettings, saving)      │  │
│  │  renderAccountsSettings(settings, saveSettings, saving)          │  │
│  │  renderPrivacySettings(settings, saveSettings, saving)           │  │
│  │  renderKnowledgeDefaults(settings, saveSettings, saving)         │  │
│  │  renderAnalyticsSettings(settings, saveSettings, saving)         │  │
│  │  renderAnalyticsDashboard(settings)                              │  │
│  │  renderDeveloperTools(settings, saveSettings, saving)            │  │
│  │                                                                   │  │
│  │  Each section:                                                   │  │
│  │  • Has local formData state                                      │  │
│  │  • Initializes from settings prop                                │  │
│  │  • Updates formData on field changes                             │  │
│  │  • Calls saveSettings(formData) on submit                        │  │
│  └───────────────────────────────────────────────────────────────────┘  │
│                                                                          │
│  ┌───────────────────────────────────────────────────────────────────┐  │
│  │                    saveSettings(patch)                            │  │
│  │                                                                   │  │
│  │  1. setSaving(true)                                              │  │
│  │  2. setNotice(null)                                              │  │
│  │  3. wp.apiFetch({                                                │  │
│  │       path: '/dual-chatbot/v1/settings',                         │  │
│  │       method: 'POST',                                            │  │
│  │       headers: { 'X-WP-Nonce': config.nonce },                  │  │
│  │       data: patch                                                │  │
│  │     })                                                           │  │
│  │  4. On success:                                                  │  │
│  │     • setSettings(response) ─── Update with fresh data          │  │
│  │     • setSaving(false)                                           │  │
│  │     • setNotice({ type: 'success', message: '...' })            │  │
│  │     • setTimeout(() => setNotice(null), 3000)                   │  │
│  │  5. On error:                                                    │  │
│  │     • setSaving(false)                                           │  │
│  │     • setNotice({ type: 'error', message: '...' })              │  │
│  └───────────────────────────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    │ HTTP Request
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                 WordPress REST API                                       │
│                /wp-json/dual-chatbot/v1/settings                        │
│                                                                          │
│  GET Handler (handle_get_settings)                                      │
│  ┌────────────────────────────────────────────────────────────────┐    │
│  │ 1. Check nonce (X-WP-Nonce)                                    │    │
│  │ 2. Check capability (manage_options)                           │    │
│  │ 3. Load all settings from wp_options                           │    │
│  │ 4. Mask secrets (return only *_set flags)                      │    │
│  │ 5. Return JSON response                                        │    │
│  └────────────────────────────────────────────────────────────────┘    │
│                                                                          │
│  POST Handler (handle_update_settings)                                  │
│  ┌────────────────────────────────────────────────────────────────┐    │
│  │ 1. Check nonce (X-WP-Nonce)                                    │    │
│  │ 2. Check capability (manage_options)                           │    │
│  │ 3. Validate & sanitize each field                              │    │
│  │ 4. Update only submitted fields                                │    │
│  │ 5. Call handle_get_settings() to return fresh data             │    │
│  └────────────────────────────────────────────────────────────────┘    │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    │ Database
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                          wp_options table                                │
│                                                                          │
│  • dual_chatbot_enabled                                                 │
│  • dual_chatbot_primary_color                                           │
│  • dual_chatbot_openai_api_key (encrypted/hashed)                      │
│  • ... (48 total settings)                                              │
└─────────────────────────────────────────────────────────────────────────┘

═══════════════════════════════════════════════════════════════════════════
                              Security Layer
═══════════════════════════════════════════════════════════════════════════

1. Nonce Validation
   • Every request includes X-WP-Nonce header
   • Backend validates nonce via dcb_require_nonce()
   
2. Capability Check
   • Requires manage_options permission
   • Only admins can access settings
   
3. Secret Masking
   • API keys never sent in GET response
   • Only *_set boolean flags returned
   • POST accepts new keys but never echoes them back
   
4. Input Sanitization
   • All fields sanitized via WordPress functions
   • Custom sanitizers for specific field types
   • Validation prevents malicious input
   
5. Partial Updates
   • Only submitted fields are updated
   • Prevents accidental data loss
   • Reduces attack surface

═══════════════════════════════════════════════════════════════════════════
                              User Experience
═══════════════════════════════════════════════════════════════════════════

Loading State:
  ┌──────────────────────────────┐
  │  Loading settings...         │
  │  (shown during initial GET)  │
  └──────────────────────────────┘

Active State:
  ┌──────────────────────────────┐
  │  [Section Content]           │
  │  • Fields editable           │
  │  • Save button enabled       │
  └──────────────────────────────┘

Saving State:
  ┌──────────────────────────────┐
  │  [Section Content]           │
  │  • Fields editable           │
  │  • Save button: "Saving..."  │
  │  • Button disabled           │
  └──────────────────────────────┘

Success State:
  ┌──────────────────────────────┐
  │  ✓ Settings saved!           │ ← Auto-hides after 3s
  │  [Section Content]           │
  │  • Updated with fresh data   │
  │  • Save button enabled again │
  └──────────────────────────────┘

Error State:
  ┌──────────────────────────────┐
  │  ✗ Error: [message]          │ ← Stays visible
  │  [Section Content]           │
  │  • Old data preserved        │
  │  • Save button enabled       │
  └──────────────────────────────┘
```

## Field Types by Section

### General Settings
- Checkboxes: enabled, faqEnabled, advisorEnabled
- Number: maxMessageLength

### Branding (21 fields)
- Color inputs: primaryColor, iconColor, headerTextColor, etc.
- Selects: bubbleShape, bubbleSize, bubblePosition, theme
- Numbers: popupWidth, popupHeight
- Text: minimizedLabel, faqHeaderTitle, advisorHeaderTitle
- Textareas: greetingFaq, greetingMembers, popupGreeting
- URL: bubbleIconUrl

### Integrations (8 fields)
- Passwords: openaiKey, whisperKey, ragKey, webSearchKey
- URLs: myaplefyEndpoint, webSearchApiEndpoint
- Checkbox: webSearchEnabled
- Number: webSearchResults

### Accounts (3 fields)
- URLs: profileUrlOverride, profileUrl
- Number: accountPageId

### Privacy (4 fields)
- Checkboxes: showDisclaimer, analyticsOptout
- Textareas: disclaimerText, disclaimerNotice

### Knowledge Defaults (3 fields)
- Text: inputPlaceholder
- Selects: faqModel, advisorModel

### Analytics Settings (2 fields)
- Checkbox: analyticsOptout
- Password: analyticsSalt

### Developer Tools (4 fields)
- Checkboxes: simulateMembership, prechatEnabled, prechatRequireName, prechatRequireEmail
