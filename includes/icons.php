<?php
/**
 * Icon Management System
 * Handles SVG icon loading and rendering using Lucide Icons
 *
 * @package DualChatbot
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Icon Manager Class
 */
class DCB_Icons {
    
    /**
     * Icon cache
     * @var array
     */
    private static $cache = [];
    
    /**
     * Available icon mappings (plugin name => Lucide icon name)
     * @var array
     */
    private static $icon_map = [
        'send' => 'send',
        'mic' => 'mic',
        'close' => 'x',
        'minimize' => 'minus',
        'search' => 'search',
        'chatbot' => null, // Custom icon, not from Lucide
    ];
    
    /**
     * Get icon SVG content
     *
     * @param string $name Icon name
     * @param array $attrs Additional SVG attributes
     * @return string SVG markup or empty string
     */
    public static function get($name, $attrs = []) {
        // Return from cache if available
        if (isset(self::$cache[$name])) {
            return self::apply_attributes(self::$cache[$name], $attrs);
        }
        
        // Special handling for custom chatbot icon
        if ($name === 'chatbot') {
            $custom_icon = self::get_custom_icon('chatbot-icon.svg');
            if ($custom_icon) {
                self::$cache[$name] = $custom_icon;
                return self::apply_attributes($custom_icon, $attrs);
            }
        }
        
        // Get Lucide icon
        $lucide_name = self::$icon_map[$name] ?? null;
        if ($lucide_name) {
            $icon = self::get_lucide_icon($lucide_name);
            if ($icon) {
                self::$cache[$name] = $icon;
                return self::apply_attributes($icon, $attrs);
            }
        }
        
        return '';
    }
    
    /**
     * Get Lucide icon from node_modules
     *
     * @param string $name Lucide icon name
     * @return string|false SVG content or false
     */
    private static function get_lucide_icon($name) {
        $icon_path = dirname(dirname(__FILE__)) . "/node_modules/lucide-static/icons/{$name}.svg";
        
        if (!file_exists($icon_path)) {
            error_log("DCB Icons: Lucide icon not found: {$name}");
            return false;
        }
        
        $svg = file_get_contents($icon_path);
        
        // Optimize: Replace stroke with currentColor for theming
        $svg = str_replace('stroke="#000"', 'stroke="currentColor"', $svg);
        $svg = str_replace('stroke="#000000"', 'stroke="currentColor"', $svg);
        $svg = str_replace('stroke="black"', 'stroke="currentColor"', $svg);
        
        // Set default size to 24x24 if not specified
        if (strpos($svg, 'width=') === false) {
            $svg = str_replace('<svg', '<svg width="24" height="24"', $svg);
        }
        
        return $svg;
    }
    
    /**
     * Get custom icon from assets/img
     *
     * @param string $filename Icon filename
     * @return string|false SVG content or false
     */
    private static function get_custom_icon($filename) {
        $icon_path = dirname(dirname(__FILE__)) . "/assets/img/{$filename}";
        
        if (!file_exists($icon_path)) {
            return false;
        }
        
        return file_get_contents($icon_path);
    }
    
    /**
     * Apply custom attributes to SVG
     *
     * @param string $svg SVG markup
     * @param array $attrs Attributes to apply
     * @return string Modified SVG
     */
    private static function apply_attributes($svg, $attrs) {
        if (empty($attrs)) {
            return $svg;
        }
        
        // Parse existing SVG tag
        if (preg_match('/<svg([^>]*)>/', $svg, $matches)) {
            $existing_attrs = $matches[1];
            
            // Build new attributes string
            $new_attrs = [];
            foreach ($attrs as $key => $value) {
                // Handle class attribute specially (append instead of replace)
                if ($key === 'class') {
                    if (preg_match('/class=["\']([^"\']*)["\']/', $existing_attrs, $class_match)) {
                        $existing_classes = $class_match[1];
                        $value = trim($existing_classes . ' ' . $value);
                    }
                }
                $new_attrs[] = sprintf('%s="%s"', esc_attr($key), esc_attr($value));
            }
            
            // Merge with existing attributes
            $all_attrs = $existing_attrs . ' ' . implode(' ', $new_attrs);
            $svg = str_replace('<svg' . $existing_attrs . '>', '<svg' . $all_attrs . '>', $svg);
        }
        
        return $svg;
    }
    
    /**
     * Get icon as data URI
     *
     * @param string $name Icon name
     * @return string Data URI or empty string
     */
    public static function get_data_uri($name) {
        $svg = self::get($name);
        if (empty($svg)) {
            return '';
        }
        
        // Encode SVG for data URI
        $encoded = rawurlencode($svg);
        return "data:image/svg+xml,{$encoded}";
    }
    
    /**
     * Render icon directly
     *
     * @param string $name Icon name
     * @param array $attrs Additional attributes
     * @return void
     */
    public static function render($name, $attrs = []) {
        echo self::get($name, $attrs);
    }
    
    /**
     * Get all icon names
     *
     * @return array Icon names
     */
    public static function get_available_icons() {
        return array_keys(self::$icon_map);
    }
    
    /**
     * Preload all icons (useful for admin pages)
     *
     * @return void
     */
    public static function preload_all() {
        foreach (self::$icon_map as $name => $lucide_name) {
            self::get($name);
        }
    }
    
    /**
     * Get all icons as array for JavaScript
     *
     * @return array Icon name => SVG content
     */
    public static function get_all_for_js() {
        $icons = [];
        foreach (self::$icon_map as $name => $lucide_name) {
            $icons[$name] = self::get($name);
        }
        return $icons;
    }
}
