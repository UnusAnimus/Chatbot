/**
 * UX Improvements for Dual Chatbot
 * - Offline Detection
 * - Loading States
 * - Optimistic Updates
 * - Toast Notifications
 */

(function() {
    'use strict';
    
    /**
     * Show toast notification
     */
    function showToast(message, type = 'info', duration = 3000) {
        const existingToast = document.querySelector('.dcb-toast');
        if (existingToast) {
            existingToast.remove();
        }
        
        const toast = document.createElement('div');
        toast.className = `dcb-toast dcb-toast-${type}`;
        toast.textContent = message;
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');
        
        // Add toast styles if not already present
        if (!document.getElementById('dcb-toast-styles')) {
            const style = document.createElement('style');
            style.id = 'dcb-toast-styles';
            style.textContent = `
                .dcb-toast {
                    position: fixed;
                    bottom: 80px;
                    right: 20px;
                    padding: 14px 20px;
                    border-radius: 8px;
                    font-size: 14px;
                    font-weight: 600;
                    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.2);
                    z-index: 999997;
                    animation: dcb-toast-slide-in 0.3s ease-out;
                    max-width: 300px;
                }
                
                @keyframes dcb-toast-slide-in {
                    from {
                        transform: translateX(400px);
                        opacity: 0;
                    }
                    to {
                        transform: translateX(0);
                        opacity: 1;
                    }
                }
                
                .dcb-toast-info {
                    background: #3b82f6;
                    color: #ffffff;
                }
                
                .dcb-toast-success {
                    background: #10a37f;
                    color: #ffffff;
                }
                
                .dcb-toast-warning {
                    background: #f59e0b;
                    color: #ffffff;
                }
                
                .dcb-toast-error {
                    background: #ef4444;
                    color: #ffffff;
                }
                
                @media (max-width: 480px) {
                    .dcb-toast {
                        right: 10px;
                        left: 10px;
                        max-width: none;
                    }
                }
            `;
            document.head.appendChild(style);
        }
        
        document.body.appendChild(toast);
        
        // Auto-remove after duration
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(400px)';
            toast.style.transition = 'all 0.3s ease-out';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    }
    
    /**
     * Create loading indicator
     */
    function createLoadingIndicator(container) {
        const loader = document.createElement('div');
        loader.className = 'dcb-loading';
        loader.innerHTML = `
            <div class="dcb-spinner"></div>
            <span class="dcb-loading-text">Lädt...</span>
        `;
        
        // Add loading styles if not already present
        if (!document.getElementById('dcb-loading-styles')) {
            const style = document.createElement('style');
            style.id = 'dcb-loading-styles';
            style.textContent = `
                .dcb-loading {
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    padding: 40px 20px;
                    gap: 12px;
                }
                
                .dcb-spinner {
                    width: 40px;
                    height: 40px;
                    border: 4px solid #f3f4f6;
                    border-top-color: #10a37f;
                    border-radius: 50%;
                    animation: dcb-spin 0.8s linear infinite;
                }
                
                @keyframes dcb-spin {
                    to {
                        transform: rotate(360deg);
                    }
                }
                
                .dcb-loading-text {
                    font-size: 14px;
                    color: #6b7280;
                }
            `;
            document.head.appendChild(style);
        }
        
        if (container) {
            container.appendChild(loader);
        }
        
        return loader;
    }
    
    /**
     * Detect and handle offline state
     */
    function setupOfflineDetection() {
        let wasOnline = navigator.onLine;
        
        window.addEventListener('online', () => {
            if (!wasOnline) {
                showToast('✓ Verbindung wiederhergestellt', 'success');
                wasOnline = true;
            }
        });
        
        window.addEventListener('offline', () => {
            showToast('⚠ Keine Internetverbindung – Nachrichten werden lokal gespeichert', 'warning', 5000);
            wasOnline = false;
        });
        
        // Check on load
        if (!navigator.onLine) {
            showToast('⚠ Offline-Modus', 'warning', 5000);
        }
    }
    
    /**
     * Optimistic update helper
     */
    function optimisticUpdate(element, newContent, rollback = null) {
        const originalContent = element.innerHTML;
        
        // Apply update immediately
        element.innerHTML = newContent;
        
        return {
            commit: () => {
                // Update successful - nothing to do
            },
            rollback: () => {
                // Revert to original content
                element.innerHTML = rollback || originalContent;
                showToast('⚠ Änderung fehlgeschlagen', 'error');
            }
        };
    }
    
    /**
     * Initialize UX improvements
     */
    function init() {
        setupOfflineDetection();
        
        console.log('[DCB] UX improvements initialized');
    }
    
    // Run on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
    // Expose API globally
    window.DCB = window.DCB || {};
    window.DCB.showToast = showToast;
    window.DCB.createLoadingIndicator = createLoadingIndicator;
    window.DCB.optimisticUpdate = optimisticUpdate;
    
})();
