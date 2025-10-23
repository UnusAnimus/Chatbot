<?php
/**
 * Dual Chatbot - Color Themes
 * Predefined color themes for the chatbot interface
 *
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get all available color themes
 *
 * @return array Array of theme definitions
 */
function dcb_get_color_themes(): array {
    return [
        'default' => [
            'id'          => 'default',
            'name'        => __('Standard (ChatGPT)', 'dual-chatbot'),
            'description' => __('Klassisches ChatGPT-inspiriertes Design', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#10a37f',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#e5e7eb',
                'popupHeaderBgColor'    => '#10a37f',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#ffffff',
            ],
            'preview' => [
                'bg'      => '#ffffff',
                'accent'  => '#10a37f',
                'sidebar' => '#202123',
            ],
        ],
        'ocean-blue' => [
            'id'          => 'ocean-blue',
            'name'        => __('Ocean Blue', 'dual-chatbot'),
            'description' => __('Beruhigendes Blau für professionelle Websites', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#0ea5e9',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#bae6fd',
                'popupHeaderBgColor'    => '#0ea5e9',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#f0f9ff',
            ],
            'preview' => [
                'bg'      => '#f0f9ff',
                'accent'  => '#0ea5e9',
                'sidebar' => '#0c4a6e',
            ],
        ],
        'sunset-orange' => [
            'id'          => 'sunset-orange',
            'name'        => __('Sunset Orange', 'dual-chatbot'),
            'description' => __('Warmes und einladendes Orange', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#f97316',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#fed7aa',
                'popupHeaderBgColor'    => '#f97316',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#fff7ed',
            ],
            'preview' => [
                'bg'      => '#fff7ed',
                'accent'  => '#f97316',
                'sidebar' => '#7c2d12',
            ],
        ],
        'purple-dream' => [
            'id'          => 'purple-dream',
            'name'        => __('Purple Dream', 'dual-chatbot'),
            'description' => __('Modernes Lila für kreative Marken', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#a855f7',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#e9d5ff',
                'popupHeaderBgColor'    => '#a855f7',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#faf5ff',
            ],
            'preview' => [
                'bg'      => '#faf5ff',
                'accent'  => '#a855f7',
                'sidebar' => '#581c87',
            ],
        ],
        'forest-green' => [
            'id'          => 'forest-green',
            'name'        => __('Forest Green', 'dual-chatbot'),
            'description' => __('Natürliches Grün für nachhaltige Themen', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#22c55e',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#bbf7d0',
                'popupHeaderBgColor'    => '#22c55e',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#f0fdf4',
            ],
            'preview' => [
                'bg'      => '#f0fdf4',
                'accent'  => '#22c55e',
                'sidebar' => '#14532d',
            ],
        ],
        'midnight-dark' => [
            'id'          => 'midnight-dark',
            'name'        => __('Midnight Dark', 'dual-chatbot'),
            'description' => __('Dunkles Premium-Theme', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#fbbf24',
                'headerTextColor'       => '#000000',
                'popupBorderColor'      => '#334155',
                'popupHeaderBgColor'    => '#fbbf24',
                'popupHeaderTextColor'  => '#000000',
                'popupBodyBgColor'      => '#1e293b',
            ],
            'preview' => [
                'bg'      => '#1e293b',
                'accent'  => '#fbbf24',
                'sidebar' => '#0f172a',
            ],
        ],
        'rose-gold' => [
            'id'          => 'rose-gold',
            'name'        => __('Rose Gold', 'dual-chatbot'),
            'description' => __('Premium Rosa-Gold für elegante Marken', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#f43f5e',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#fecdd3',
                'popupHeaderBgColor'    => '#f43f5e',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#fff1f2',
            ],
            'preview' => [
                'bg'      => '#fff1f2',
                'accent'  => '#f43f5e',
                'sidebar' => '#881337',
            ],
        ],
        'corporate-blue' => [
            'id'          => 'corporate-blue',
            'name'        => __('Corporate Blue', 'dual-chatbot'),
            'description' => __('Professionelles Business-Blau', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#2563eb',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#bfdbfe',
                'popupHeaderBgColor'    => '#2563eb',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#eff6ff',
            ],
            'preview' => [
                'bg'      => '#eff6ff',
                'accent'  => '#2563eb',
                'sidebar' => '#1e3a8a',
            ],
        ],
        'mint-fresh' => [
            'id'          => 'mint-fresh',
            'name'        => __('Mint Fresh', 'dual-chatbot'),
            'description' => __('Frisches Mint für moderne Designs', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#14b8a6',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#99f6e4',
                'popupHeaderBgColor'    => '#14b8a6',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#f0fdfa',
            ],
            'preview' => [
                'bg'      => '#f0fdfa',
                'accent'  => '#14b8a6',
                'sidebar' => '#115e59',
            ],
        ],
        'high-contrast' => [
            'id'          => 'high-contrast',
            'name'        => __('High Contrast', 'dual-chatbot'),
            'description' => __('Maximaler Kontrast für Barrierefreiheit (WCAG AAA)', 'dual-chatbot'),
            'colors'      => [
                'primaryColor'          => '#000000',
                'headerTextColor'       => '#ffffff',
                'popupBorderColor'      => '#000000',
                'popupHeaderBgColor'    => '#000000',
                'popupHeaderTextColor'  => '#ffffff',
                'popupBodyBgColor'      => '#ffffff',
            ],
            'preview' => [
                'bg'      => '#ffffff',
                'accent'  => '#000000',
                'sidebar' => '#000000',
            ],
        ],
    ];
}

/**
 * Get a specific theme by ID
 *
 * @param string $theme_id Theme ID
 * @return array|null Theme definition or null if not found
 */
function dcb_get_theme(string $theme_id): ?array {
    $themes = dcb_get_color_themes();
    return $themes[$theme_id] ?? null;
}

/**
 * Get the current active theme
 *
 * @return array Theme definition
 */
function dcb_get_active_theme(): array {
    $theme_id = get_option('dual_chatbot_color_theme', 'default');
    $theme = dcb_get_theme($theme_id);
    
    // Fallback to default if theme not found
    if (!$theme) {
        $themes = dcb_get_color_themes();
        $theme = $themes['default'];
    }
    
    return $theme;
}

/**
 * Apply theme colors to CSS variables
 *
 * @param array $theme Theme definition
 * @return string CSS with custom properties
 */
function dcb_generate_theme_css(array $theme): string {
    if (empty($theme['colors'])) {
        return '';
    }
    
    $colors = $theme['colors'];
    $css = ":root {\n";
    
    $css .= "  --dual-chatbot-primary: " . esc_attr($colors['primary']) . ";\n";
    $css .= "  --dual-chatbot-surface: " . esc_attr($colors['surface']) . ";\n";
    $css .= "  --dual-chatbot-surface-alt: " . esc_attr($colors['surfaceAlt']) . ";\n";
    $css .= "  --dual-chatbot-text: " . esc_attr($colors['text']) . ";\n";
    $css .= "  --dual-chatbot-muted: " . esc_attr($colors['muted']) . ";\n";
    $css .= "  --dual-chatbot-sidebar-bg: " . esc_attr($colors['sidebarBg']) . ";\n";
    $css .= "  --dual-chatbot-sidebar-text: " . esc_attr($colors['sidebarText']) . ";\n";
    $css .= "  --dual-chatbot-main-bg: " . esc_attr($colors['surface']) . ";\n";
    $css .= "  --dual-chatbot-secondary: " . esc_attr($colors['surfaceAlt']) . ";\n";
    $css .= "  --dual-chatbot-user-bubble-bg: " . esc_attr($colors['primary']) . ";\n";
    
    $css .= "}\n";
    
    return $css;
}
