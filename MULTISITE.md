# Multisite Support

This document describes how the Dual Chatbot Plugin works in WordPress Multisite installations.

## Overview

The Dual Chatbot Plugin fully supports WordPress Multisite networks. Each site in the network has its own independent chatbot data, settings, and knowledge base.

## Features

### Site Isolation

- **Independent Data**: Each site has its own database tables with site-specific prefixes
- **Separate Settings**: Each site administrator can configure their own chatbot settings
- **Private Knowledge Base**: Knowledge base files are site-specific
- **Individual Sessions**: Chat sessions and history are not shared between sites

### Network Activation

The plugin supports both:
1. **Per-Site Activation**: Activate on individual sites as needed
2. **Network Activation**: Activate across all sites at once

#### Network Activation Process

When network-activated:
1. Plugin creates database tables for each existing site
2. Each site gets its own set of tables:
   - `{prefix}chatbot_history`
   - `{prefix}chatbot_sessions`
   - `{prefix}chatbot_knowledge`
   - `{prefix}dual_chatbot_analytics`

3. When a new site is created, tables are automatically created via the `wpmu_new_blog` hook

## Installation

### Standard Installation

1. Upload plugin to `/wp-content/plugins/dual-chatbot-plugin/`
2. Choose activation method:

#### Option A: Network Activate (Recommended for network-wide deployment)
   ```
   Network Admin → Plugins → Dual Chatbot Plugin → Network Activate
   ```

#### Option B: Individual Site Activation
   ```
   Site Admin → Plugins → Dual Chatbot Plugin → Activate
   ```

### Requirements

- WordPress 6.4 or higher
- PHP 8.1 or higher
- Multisite installation configured
- Database with CREATE TABLE privileges

## Database Architecture

### Table Naming

Each site uses WordPress's table prefix pattern:

**Single Site:**
```
wp_chatbot_history
wp_chatbot_sessions
wp_chatbot_knowledge
wp_dual_chatbot_analytics
```

**Multisite (Site ID: 2):**
```
wp_2_chatbot_history
wp_2_chatbot_sessions
wp_2_chatbot_knowledge
wp_2_dual_chatbot_analytics
```

**Multisite (Main Site):**
```
wp_chatbot_history
wp_chatbot_sessions
wp_chatbot_knowledge
wp_dual_chatbot_analytics
```

### Automatic Table Creation

The plugin automatically handles table creation:

1. **On Activation**: Creates tables for all existing sites
2. **On New Site Creation**: Hooks into `wpmu_new_blog` to create tables
3. **On Schema Updates**: Automatically migrates tables when plugin is updated

## Configuration

### Per-Site Settings

Each site has independent settings:

**Settings Location:** `Site Admin → Settings → Dual Chatbot`

**Available Settings:**
- Chatbot enablement (FAQ/Advisor)
- Theme and colors
- API keys (OpenAI, Whisper, etc.)
- Knowledge base management
- Privacy and retention policies
- Analytics opt-in

**Important:** API keys and settings are NOT shared between sites.

### Network Admin Considerations

**Recommended Setup for Network Admins:**

1. **Documentation**: Provide site admins with setup instructions
2. **API Keys**: Decide if sites should use:
   - Individual API keys (better for cost tracking)
   - Shared API keys (simpler management)
3. **Privacy Policy**: Establish network-wide privacy guidelines
4. **Resource Limits**: Monitor API usage across sites

### Centralized vs Distributed Management

**Option 1: Centralized**
- Network admin configures default settings
- Site admins inherit and fine-tune
- Use WordPress filters to set defaults

**Option 2: Distributed**
- Each site admin fully independent
- Complete control over their chatbot
- Network admin provides guidelines only

## Site Switching

### Programmatic Site Switching

When working with multisite programmatically:

```php
// Switch to a specific site
switch_to_blog(2);

// Perform operations on site 2
$history = $wpdb->get_results(
    "SELECT * FROM {$wpdb->prefix}chatbot_history LIMIT 10"
);

// Restore to original site
restore_current_blog();
```

### Important Notes

- Always use `restore_current_blog()` after `switch_to_blog()`
- Use `$wpdb->prefix` for table names (automatically adjusts per site)
- Never hard-code table names

## Privacy & GDPR

### Data Subject Access Requests (DSAR)

In multisite, DSAR must be handled per-site:

**To Export/Delete User Data:**
1. Identify which sites the user has data on
2. Switch to each site
3. Perform export/delete operation
4. Aggregate results if needed

**Example: Network-Wide User Data Export**

```php
function export_user_data_network_wide($user_id) {
    $sites = get_sites();
    $all_data = [];
    
    foreach ($sites as $site) {
        switch_to_blog($site->blog_id);
        
        // Export data from this site
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $data = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$history_table} WHERE user_id = %d",
            $user_id
        ), ARRAY_A);
        
        if (!empty($data)) {
            $all_data[$site->blog_id] = [
                'site_name' => get_bloginfo('name'),
                'site_url' => get_site_url(),
                'data' => $data
            ];
        }
        
        restore_current_blog();
    }
    
    return $all_data;
}
```

### Retention Policies

Each site can have different retention periods:
- Site A: 90 days
- Site B: 180 days  
- Site C: 365 days

The daily cron job runs per-site, respecting each site's settings.

## Resource Management

### Database Storage

**Per-Site Estimates:**
- Chat History: ~1KB per message
- Sessions: ~500B per session
- Knowledge Base: Varies by content
- Analytics: ~200B per event

**Network Total:** Multiply by number of active sites

### API Usage

Monitor API usage per site:
- Each site makes independent API calls
- Rate limits are per-site
- Costs accumulate across network

**Recommendation:** Use different OpenAI API keys per site for accurate cost tracking.

## Troubleshooting

### Tables Not Created

If tables are missing after activation:

```php
// Manually trigger activation for a site
switch_to_blog(2);
Dual_Chatbot_Plugin::activate();
restore_current_blog();
```

### Mixed Table Prefixes

If you see incorrect table names:

1. Verify `$wpdb->prefix` returns correct prefix
2. Check `wp-config.php` for `$table_prefix` setting
3. Ensure no manual table name overrides in code

### Permission Issues

Ensure database user has privileges on all site tables:

```sql
GRANT ALL PRIVILEGES ON database_name.wp_* TO 'user'@'localhost';
GRANT ALL PRIVILEGES ON database_name.wp_2_* TO 'user'@'localhost';
GRANT ALL PRIVILEGES ON database_name.wp_3_* TO 'user'@'localhost';
```

## Performance Considerations

### Cron Jobs

- Maintenance cron runs once but processes all sites
- Each site's retention is checked independently
- Can be resource-intensive on large networks

**Optimization:**
```php
// Stagger maintenance across sites
add_filter('dual_chatbot_maintenance_site_limit', function() {
    return 10; // Process max 10 sites per run
});
```

### Database Queries

- Use indexes on frequently queried columns
- Monitor slow query log for multisite installations
- Consider read replicas for large networks

### Caching

The plugin supports object caching:
- Uses `wp_cache_*` functions when available
- Falls back to transients
- Per-site cache isolation

## Development

### Testing Multisite Locally

Setup local multisite for testing:

1. **Create multisite**:
   ```php
   // wp-config.php
   define('WP_ALLOW_MULTISITE', true);
   ```

2. **Run network setup wizard**

3. **Activate plugin network-wide**

4. **Test scenarios**:
   - Create new site → verify tables
   - Configure per-site settings
   - Test DSAR on multiple sites
   - Verify data isolation

### Multisite-Specific Tests

Run the multisite test suite:

```bash
vendor/bin/phpunit tests/Unit/MultisiteTest.php --testdox
```

### Hooks for Customization

```php
// Customize per-site during network activation
add_action('dual_chatbot_network_activated', function($network_id) {
    // Custom setup for network
});

// Customize new site setup
add_action('dual_chatbot_new_site', function($blog_id) {
    switch_to_blog($blog_id);
    // Set default options for new sites
    update_option('dual_chatbot_enabled', true);
    restore_current_blog();
});
```

## Security

### Site Isolation

- Sites cannot access other sites' data
- REST API respects current site context
- Nonces are site-specific

### Network Admin Privileges

Network admins can:
- View and manage all sites
- Access any site's admin panel
- Override site settings if needed

### Cross-Site Considerations

- XSS protection applies per-site
- CSRF protection via nonces
- Rate limiting is per-site

## Migration

### From Single Site to Multisite

If converting a single site to multisite:

1. **Backup everything first**
2. Convert to multisite following WordPress docs
3. Verify plugin still works on main site
4. Test on new sites
5. Data from original site remains on main site

### From Multisite to Single Site

Not officially supported, but data can be extracted:

1. Export data from desired site using DSAR tools
2. Convert network to single site
3. Re-import data if needed

## Best Practices

1. **Set Network-Wide Guidelines**
   - Document API key policy
   - Establish privacy standards
   - Define support procedures

2. **Monitor Resource Usage**
   - Track database growth
   - Monitor API costs per site
   - Set up alerts for issues

3. **Regular Maintenance**
   - Review inactive sites
   - Clean up old data
   - Update plugin across network

4. **Communication**
   - Keep site admins informed of updates
   - Provide documentation
   - Establish support channels

## Support

For multisite-specific issues:
- Check [main README](README.md)
- Review [PRIVACY.md](PRIVACY.md) for GDPR in multisite
- See [DEVELOPERS.md](DEVELOPERS.md) for technical details

## Updates

When updating the plugin:
1. Test on staging multisite first
2. Backup all site databases
3. Update via Network Admin
4. Verify on sample sites
5. Check logs for errors

Last Updated: 2024-01-15
