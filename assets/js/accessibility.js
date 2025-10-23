/**
 * Accessibility Enhancements for Dual Chatbot
 * - Skip Links
 * - Lang Attributes
 * - Focus Management
 * - Screen Reader Support
 */

(function() {
    'use strict';
    
    /**
     * Create and inject skip link for keyboard navigation
     */
    function createSkipLink() {
        // Only add if chatbot widget exists
        const widget = document.querySelector('#dual-chatbot-widget, .dual-chatbot-fullscreen');
        if (!widget) return;
        
        const skipLink = document.createElement('a');
        skipLink.href = '#dual-chatbot-input';
        skipLink.className = 'dcb-skip-link';
        skipLink.textContent = 'Direkt zum Chat-Eingabefeld springen';
        skipLink.setAttribute('tabindex', '0');
        
        // Add styles
        const style = document.createElement('style');
        style.textContent = `
            .dcb-skip-link {
                position: absolute;
                top: -40px;
                left: 0;
                background: #10a37f;
                color: #ffffff;
                padding: 8px 16px;
                border-radius: 0 0 4px 0;
                font-size: 14px;
                font-weight: 600;
                text-decoration: none;
                z-index: 1000000;
                transition: top 0.2s ease;
            }
            
            .dcb-skip-link:focus {
                top: 0;
                outline: 2px solid #ffffff;
                outline-offset: 2px;
            }
        `;
        
        document.head.appendChild(style);
        
        // Insert skip link at beginning of widget
        widget.insertBefore(skipLink, widget.firstChild);
    }
    
    /**
     * Add lang attribute to chatbot widget
     */
    function setLangAttribute() {
        const widget = document.querySelector('#dual-chatbot-widget, .dual-chatbot-fullscreen');
        if (!widget) return;
        
        // Get locale from config or HTML lang
        const locale = (window.DualChatbotConfig && window.DualChatbotConfig.locale) 
            || document.documentElement.lang 
            || 'de';
        
        // Extract language code (de_DE -> de)
        const lang = locale.split('_')[0].toLowerCase();
        
        widget.setAttribute('lang', lang);
    }
    
    /**
     * Announce dynamic content changes to screen readers
     */
    function createLiveRegion() {
        const existing = document.getElementById('dcb-live-region');
        if (existing) return;
        
        const liveRegion = document.createElement('div');
        liveRegion.id = 'dcb-live-region';
        liveRegion.setAttribute('role', 'status');
        liveRegion.setAttribute('aria-live', 'polite');
        liveRegion.setAttribute('aria-atomic', 'true');
        liveRegion.style.position = 'absolute';
        liveRegion.style.left = '-10000px';
        liveRegion.style.width = '1px';
        liveRegion.style.height = '1px';
        liveRegion.style.overflow = 'hidden';
        
        document.body.appendChild(liveRegion);
        
        // Expose announce function globally
        window.DCBAccessibility = window.DCBAccessibility || {};
        window.DCBAccessibility.announce = function(message) {
            liveRegion.textContent = message;
            
            // Clear after announcement
            setTimeout(() => {
                liveRegion.textContent = '';
            }, 1000);
        };
    }
    
    /**
     * Initialize all accessibility enhancements
     */
    function init() {
        // Wait for chatbot to be rendered
        const checkInterval = setInterval(() => {
            const widget = document.querySelector('#dual-chatbot-widget, .dual-chatbot-fullscreen');
            if (widget) {
                clearInterval(checkInterval);
                
                createSkipLink();
                setLangAttribute();
                createLiveRegion();
                
                // Announce when chat is ready
                setTimeout(() => {
                    if (window.DCBAccessibility && window.DCBAccessibility.announce) {
                        window.DCBAccessibility.announce('Chatbot bereit');
                    }
                }, 500);
            }
        }, 100);
        
        // Stop checking after 10 seconds
        setTimeout(() => clearInterval(checkInterval), 10000);
    }
    
    // Run on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
})();
