/**
 * Cookie Consent Banner für Dual Chatbot Plugin
 * DSGVO-konform: Opt-in für Analytics-Cookies
 */

(function() {
  'use strict';
  
  // Check if consent was already given
  function hasConsent() {
    return localStorage.getItem('dcb_cookie_consent') === 'accepted';
  }
  
  // Check if consent was declined
  function wasDeclined() {
    return localStorage.getItem('dcb_cookie_consent') === 'declined';
  }
  
  // Set consent status
  function setConsent(status) {
    localStorage.setItem('dcb_cookie_consent', status);
    if (status === 'accepted') {
      // Initialize analytics if consent given
      if (window.ensureClientId && typeof window.ensureClientId === 'function') {
        window.ensureClientId();
      }
    }
  }
  
  // Create consent banner
  function createConsentBanner() {
    const banner = document.createElement('div');
    banner.id = 'dcb-cookie-consent-banner';
    banner.className = 'dcb-consent-banner';
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-labelledby', 'dcb-consent-title');
    banner.setAttribute('aria-describedby', 'dcb-consent-desc');
    
    banner.innerHTML = `
      <div class="dcb-consent-content">
        <h3 id="dcb-consent-title">🍪 Cookie-Hinweis</h3>
        <p id="dcb-consent-desc">
          Wir verwenden Cookies, um Ihre Chat-Sitzung zu speichern und anonyme Nutzungsstatistiken zu erfassen. 
          Sie können der Verwendung von Analytics-Cookies zustimmen oder diese ablehnen.
          <a href="${window.DualChatbotConfig?.privacyUrl || '/datenschutz'}" target="_blank" rel="noopener">Datenschutzerklärung</a>
        </p>
        <div class="dcb-consent-actions">
          <button id="dcb-consent-accept" class="dcb-btn dcb-btn-primary">
            ✓ Akzeptieren
          </button>
          <button id="dcb-consent-decline" class="dcb-btn dcb-btn-secondary">
            ✗ Nur notwendige
          </button>
        </div>
      </div>
    `;
    
    // Add styles
    const style = document.createElement('style');
    style.textContent = `
      .dcb-consent-banner {
        position: fixed;
        bottom: 20px;
        right: 20px;
        max-width: 400px;
        background: #ffffff;
        border: 2px solid #e5e7eb;
        border-radius: 12px;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
        padding: 20px;
        z-index: 999998;
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        animation: dcb-slide-up 0.3s ease-out;
      }
      
      @keyframes dcb-slide-up {
        from {
          transform: translateY(100px);
          opacity: 0;
        }
        to {
          transform: translateY(0);
          opacity: 1;
        }
      }
      
      .dcb-consent-banner h3 {
        margin: 0 0 12px 0;
        font-size: 18px;
        font-weight: 600;
        color: #111827;
      }
      
      .dcb-consent-banner p {
        margin: 0 0 16px 0;
        font-size: 14px;
        line-height: 1.6;
        color: #4b5563;
      }
      
      .dcb-consent-banner a {
        color: #10a37f;
        text-decoration: underline;
      }
      
      .dcb-consent-actions {
        display: flex;
        gap: 8px;
      }
      
      .dcb-btn {
        flex: 1;
        padding: 10px 16px;
        border: none;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
      }
      
      .dcb-btn-primary {
        background: #10a37f;
        color: #ffffff;
      }
      
      .dcb-btn-primary:hover {
        background: #0d8f6f;
        transform: translateY(-1px);
      }
      
      .dcb-btn-secondary {
        background: #f3f4f6;
        color: #374151;
      }
      
      .dcb-btn-secondary:hover {
        background: #e5e7eb;
      }
      
      .dcb-btn:focus-visible {
        outline: 2px solid #10a37f;
        outline-offset: 2px;
      }
      
      @media (max-width: 480px) {
        .dcb-consent-banner {
          bottom: 10px;
          right: 10px;
          left: 10px;
          max-width: none;
        }
        
        .dcb-consent-actions {
          flex-direction: column;
        }
      }
      
      @media (prefers-reduced-motion: reduce) {
        .dcb-consent-banner {
          animation: none;
        }
      }
    `;
    
    document.head.appendChild(style);
    document.body.appendChild(banner);
    
    // Event handlers
    document.getElementById('dcb-consent-accept')?.addEventListener('click', function() {
      setConsent('accepted');
      banner.remove();
      
      // Show confirmation toast
      showConsentToast('✓ Cookie-Einstellungen gespeichert');
    });
    
    document.getElementById('dcb-consent-decline')?.addEventListener('click', function() {
      setConsent('declined');
      banner.remove();
      
      // Show confirmation toast
      showConsentToast('✓ Nur notwendige Cookies aktiv');
    });
  }
  
  // Show toast notification
  function showConsentToast(message) {
    const toast = document.createElement('div');
    toast.className = 'dcb-consent-toast';
    toast.textContent = message;
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    
    const toastStyle = document.createElement('style');
    toastStyle.textContent = `
      .dcb-consent-toast {
        position: fixed;
        bottom: 20px;
        right: 20px;
        background: #10a37f;
        color: #ffffff;
        padding: 12px 20px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 600;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        z-index: 999999;
        animation: dcb-fade-in 0.3s ease-out;
      }
      
      @keyframes dcb-fade-in {
        from {
          opacity: 0;
          transform: translateY(20px);
        }
        to {
          opacity: 1;
          transform: translateY(0);
        }
      }
    `;
    
    document.head.appendChild(toastStyle);
    document.body.appendChild(toast);
    
    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(20px)';
      toast.style.transition = 'all 0.3s ease-out';
      setTimeout(() => toast.remove(), 300);
    }, 3000);
  }
  
  // Initialize on page load
  function init() {
    // Only show banner if no decision was made yet
    if (!hasConsent() && !wasDeclined()) {
      // Wait a bit before showing banner (better UX)
      setTimeout(createConsentBanner, 1000);
    }
  }
  
  // Run on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  
  // Expose consent status globally
  window.DCBCookieConsent = {
    hasConsent: hasConsent,
    setConsent: setConsent
  };
  
})();
