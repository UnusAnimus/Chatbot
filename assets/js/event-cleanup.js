/**
 * Event Cleanup and Memory Leak Prevention for Dual Chatbot
 * Uses AbortController for easy cleanup
 */

(function() {
    'use strict';
    
    /**
     * Global event controller registry
     */
    const eventControllers = new Map();
    
    /**
     * Register an event listener with AbortController for cleanup
     * 
     * @param {string} id - Unique identifier for this listener group
     * @param {Element} element - DOM element to attach listener to
     * @param {string} eventType - Event type (e.g., 'click')
     * @param {Function} handler - Event handler function
     * @param {Object} options - Event listener options
     */
    function registerEventListener(id, element, eventType, handler, options = {}) {
        // Create or get existing AbortController for this ID
        if (!eventControllers.has(id)) {
            eventControllers.set(id, new AbortController());
        }
        
        const controller = eventControllers.get(id);
        
        // Add signal to options
        const listenerOptions = {
            ...options,
            signal: controller.signal
        };
        
        // Attach listener
        element.addEventListener(eventType, handler, listenerOptions);
    }
    
    /**
     * Remove all event listeners for a given ID
     * 
     * @param {string} id - Identifier to cleanup
     */
    function cleanupEventListeners(id) {
        const controller = eventControllers.get(id);
        if (controller) {
            controller.abort();
            eventControllers.delete(id);
        }
    }
    
    /**
     * Cleanup all event listeners
     */
    function cleanupAllEventListeners() {
        for (const [id, controller] of eventControllers) {
            controller.abort();
        }
        eventControllers.clear();
    }
    
    /**
     * Monitor and cleanup when chatbot is removed from DOM
     */
    function monitorChatbotLifecycle() {
        const observer = new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                for (const node of mutation.removedNodes) {
                    if (node.nodeType === Node.ELEMENT_NODE) {
                        // Check if removed node is chatbot or contains it
                        if (node.matches && node.matches('#dual-chatbot-widget, .dual-chatbot-fullscreen')) {
                            cleanupAllEventListeners();
                            console.log('[DCB] Chatbot removed - cleaned up all event listeners');
                        } else if (node.querySelector) {
                            const chatbot = node.querySelector('#dual-chatbot-widget, .dual-chatbot-fullscreen');
                            if (chatbot) {
                                cleanupAllEventListeners();
                                console.log('[DCB] Chatbot removed - cleaned up all event listeners');
                            }
                        }
                    }
                }
            }
        });
        
        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }
    
    /**
     * Cleanup on page unload
     */
    function setupPageUnloadCleanup() {
        window.addEventListener('beforeunload', () => {
            cleanupAllEventListeners();
        }, { once: true });
    }
    
    /**
     * Initialize event cleanup system
     */
    function init() {
        monitorChatbotLifecycle();
        setupPageUnloadCleanup();
        
        console.log('[DCB] Event cleanup system initialized');
    }
    
    // Run on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
    // Expose API globally
    window.DCBEventCleanup = {
        register: registerEventListener,
        cleanup: cleanupEventListeners,
        cleanupAll: cleanupAllEventListeners
    };
    
})();
