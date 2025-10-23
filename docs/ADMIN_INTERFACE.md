# Admin Interface Restructure

## Overview

The admin interface has been restructured to use a top-level menu instead of being nested under WordPress Settings. The new structure provides a modern, card-based dashboard and a settings page with sidebar navigation.

## Menu Structure

### Top-Level Menu
- **Title**: Dual Chatbot
- **Slug**: `dual-chatbot`
- **Icon**: `dashicons-format-chat`
- **Position**: 65
- **Capability**: `manage_options`

### Submenus
1. **Dashboard** (slug: `dual-chatbot`)
   - URL: `admin.php?page=dual-chatbot`
   
2. **Einstellungen** (slug: `dual-chatbot-settings`)
   - URL: `admin.php?page=dual-chatbot-settings`
   - Uses the `DCB_MENU_SLUG` constant

## Dashboard Page

The dashboard displays a grid of cards with key information:

### Cards Layout
- **Desktop**: 3 columns
- **Tablet**: 2 columns
- **Mobile**: 1 column

### Cards Content

#### 1. Status Card
- Plugin aktiviert (Enabled/Disabled)
- FAQ-Bot (Enabled/Disabled)
- Advisor-Bot (Enabled/Disabled)
- Max. Nachrichtenlänge (e.g., "1000 Zeichen")

#### 2. Connections Card
- OpenAI Key (Set/Not Set)
- Whisper Key (Set/Not Set)
- RAG Service (Set/Not Set)
- RAG Endpoint (Set/Not Set)

#### 3. Quick Actions Card
Buttons:
- "Zu den Settings"
- "Dokumentation"
- "Test-Chat öffnen"

#### 4. Usage / Statistics Card
- Notice: "Statistiken werden angezeigt, wenn lokale Analytics aktiv sind."
- Link: "Analytics-Einstellungen"

#### 5. Knowledge Base / Inhalte Card
- Anzahl Dokumente: (Number or —)
- Letztes Update: (Date or —)
- Button: "Wissensbasis verwalten"

#### 6. System Health Card
- WP Version
- PHP Version
- REST erreichbar: (OK/Error)

## Settings Page

The settings page uses a two-column layout:

### Search Bar
- Input field with placeholder: "Search settings…"
- Located at the top of the page

### Left Sidebar Navigation
Sections:
1. General Settings
2. Branding
3. Integrations
4. Accounts
5. Privacy
6. Knowledge Defaults
7. Analytics Settings
8. Analytics Dashboard
9. Developer / Tools

### Right Content Area

#### General Settings Section

**Site Settings**
- Enable Plugin Site-Wide (Checkbox)
- Enable FAQ Bot (Checkbox)
- Enable Advisor Bot (Checkbox)
- Max Message Length (Input: 50-4000)
- Default Language (Select: Deutsch/English)

**Caching**
- Enable Query Caching (Checkbox)
- Cache TTL (seconds) (Input, default: 86400)

## Design Guidelines

### Card Styling
- Background: White (#fff)
- Border: 1px solid #e5e7eb
- Border radius: 16px
- Padding: 24px
- Box shadow: Soft, subtle shadows
- Hover effect: Enhanced shadow

### Typography
- Clear, modern fonts
- Sufficient white space
- Consistent spacing (16-24px)

### Responsive Design
- Cards scale appropriately
- Sidebar becomes horizontal on tablet/mobile
- Form fields: 2 columns on desktop, 1 column on mobile

## Technical Implementation

### Files Created/Modified

**New Files:**
- `assets/css/admin.css` - Admin-specific CSS
- `assets/js/admin.js` - React-based admin UI

**Modified Files:**
- `dual-chatbot-plugin.php` - Menu structure and asset loading
- `includes/admin/status-page.php` - URL updates
- `includes/admin/privacy-settings.php` - URL updates

### React Components

#### Dashboard Component
Renders the card-based dashboard with live data from WordPress options.

#### Settings Component
Renders the two-column settings layout with sidebar navigation.

### Data Flow

1. PHP enqueues admin assets via `enqueue_admin_assets()`
2. WordPress localizes script with `dualChatbotAdmin` object containing:
   - `isSettingsPage` / `isDashboardPage` flags
   - Current settings values
   - WordPress/PHP version info
   - API endpoints and nonces

3. JavaScript renders appropriate React component in `#dual-chatbot-admin-root`

## Testing Checklist

- [ ] Dashboard page loads without errors
- [ ] All dashboard cards display correct information
- [ ] Settings page loads without errors
- [ ] Sidebar navigation works correctly
- [ ] Search functionality (when implemented) works
- [ ] Responsive design works on tablet/mobile
- [ ] No conflicts with existing WordPress admin
- [ ] All links and buttons work correctly
- [ ] Form submissions work (when implemented)
- [ ] Admin URLs redirect correctly

## Future Enhancements

1. Complete implementation of all settings sections
2. Add working search functionality
3. Add real-time data loading for knowledge base info
4. Add form submission handlers for all settings
5. Add loading states and error handling
6. Add toast notifications for user actions
7. Add keyboard navigation support
8. Add accessibility improvements (ARIA labels, etc.)

## Notes

- The menu icon uses WordPress Dashicons (`dashicons-format-chat`)
- All strings should be translatable via `__()` function
- The admin interface requires WordPress 5.0+ for React support
- The interface uses WordPress's built-in `wp-element` and `wp-components` packages
