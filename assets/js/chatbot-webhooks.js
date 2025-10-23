/**
 * Dual Chatbot - Webhook Integration (Lead Capture & Event Registration)
 * 
 * This module handles lead capture forms and event registrations triggered
 * by the chatbot conversations.
 * 
 * @package DualChatbot
 * @since 1.1.0
 */

/* global DualChatbotConfig */

(function() {
  'use strict';

  // Check if DualChatbotConfig is available (but continue anyway)
  if (typeof DualChatbotConfig === 'undefined') {
    console.warn('[Dual Chatbot Webhooks] DualChatbotConfig not yet available - will retry');
    // Don't return - module should still initialize
  } else {
    console.log('[Dual Chatbot Webhooks] DualChatbotConfig found:', DualChatbotConfig);
  }

  /**
   * Lead Capture Keywords (trigger form)
   */
  const LEAD_KEYWORDS = [
    'kontakt',
    'beratung',
    'mitglied werden',
    'mitgliedschaft',
    'ansprechpartner',
    'rückruf',
    'anfragen',
    'informationen anfordern'
  ];

  /**
   * Event Registration Keywords (trigger form)
   */
  const EVENT_KEYWORDS = [
    'jahreshauptversammlung',
    'jhv',
    'veranstaltung',
    'event',
    'anmelden',
    'workshop',
    'seminar',
    'treffen'
  ];

  /**
   * Check if message contains lead capture keywords
   */
  function containsLeadKeyword(message) {
    const lowerMsg = message.toLowerCase();
    const found = LEAD_KEYWORDS.some(keyword => lowerMsg.includes(keyword));
    console.log('[Dual Chatbot Webhooks] Checking lead keywords:', {message: lowerMsg, found});
    return found;
  }

  /**
   * Check if message contains event registration keywords
   */
  function containsEventKeyword(message) {
    const lowerMsg = message.toLowerCase();
    return EVENT_KEYWORDS.some(keyword => lowerMsg.includes(keyword));
  }

  /**
   * Create Lead Capture Form HTML
   */
  function createLeadCaptureForm() {
    const formHtml = `
      <div class="dcb-webhook-form dcb-lead-form" data-form-type="lead">
        <div class="dcb-form-header">
          <h4>📧 Kontaktdaten für Rückruf</h4>
          <p>Gerne kontaktieren wir Sie! Bitte füllen Sie das Formular aus:</p>
        </div>
        
        <div class="dcb-form-body">
          <div class="dcb-form-group">
            <label for="dcb-lead-name">
              Ihr Name <span class="dcb-required">*</span>
            </label>
            <input 
              type="text" 
              id="dcb-lead-name" 
              name="name"
              placeholder="Max Mustermann"
              required
              autocomplete="name"
            />
          </div>
          
          <div class="dcb-form-group">
            <label for="dcb-lead-email">
              Ihre E-Mail <span class="dcb-required">*</span>
            </label>
            <input 
              type="email" 
              id="dcb-lead-email" 
              name="email"
              placeholder="max@example.com"
              required
              autocomplete="email"
            />
          </div>
          
          <div class="dcb-form-group">
            <label for="dcb-lead-interest">
              Worum geht es?
            </label>
            <select id="dcb-lead-interest" name="interest">
              <option value="">Bitte wählen...</option>
              <option value="Mitgliedschaft">Mitgliedschaft</option>
              <option value="Förderprogramme">Förderprogramme</option>
              <option value="Beratung">Allgemeine Beratung</option>
              <option value="Veranstaltungen">Veranstaltungen</option>
              <option value="Sonstiges">Sonstiges</option>
            </select>
          </div>
        </div>
        
        <div class="dcb-form-actions">
          <button type="button" class="dcb-btn dcb-btn-cancel" data-action="cancel">
            Abbrechen
          </button>
          <button type="button" class="dcb-btn dcb-btn-primary" data-action="submit">
            Absenden
          </button>
        </div>
        
        <div class="dcb-form-status" style="display:none;"></div>
      </div>
    `;
    
    return formHtml;
  }

  /**
   * Create Event Registration Form HTML
   */
  function createEventRegistrationForm(eventName = '') {
    const formHtml = `
      <div class="dcb-webhook-form dcb-event-form" data-form-type="event">
        <div class="dcb-form-header">
          <h4>📅 Anmeldung zur Veranstaltung</h4>
          <p>Bitte geben Sie Ihre Anmeldedaten ein:</p>
        </div>
        
        <div class="dcb-form-body">
          <div class="dcb-form-group">
            <label for="dcb-event-name">
              Veranstaltung <span class="dcb-required">*</span>
            </label>
            <input 
              type="text" 
              id="dcb-event-name" 
              name="event_name"
              placeholder="Jahreshauptversammlung 2025"
              value="${escapeHtml(eventName)}"
              required
            />
          </div>
          
          <div class="dcb-form-group">
            <label for="dcb-event-attendees">
              Anzahl Personen <span class="dcb-required">*</span>
            </label>
            <input 
              type="number" 
              id="dcb-event-attendees" 
              name="attendee_count"
              min="1"
              max="10"
              value="1"
              required
            />
            <small class="dcb-form-help">Maximal 10 Personen</small>
          </div>
          
          <div class="dcb-form-group">
            <label for="dcb-event-message">
              Nachricht (optional)
            </label>
            <textarea 
              id="dcb-event-message" 
              name="message"
              rows="3"
              placeholder="Haben Sie besondere Wünsche oder Fragen?"
            ></textarea>
          </div>
        </div>
        
        <div class="dcb-form-actions">
          <button type="button" class="dcb-btn dcb-btn-cancel" data-action="cancel">
            Abbrechen
          </button>
          <button type="button" class="dcb-btn dcb-btn-primary" data-action="submit">
            Jetzt anmelden
          </button>
        </div>
        
        <div class="dcb-form-status" style="display:none;"></div>
      </div>
    `;
    
    return formHtml;
  }

  /**
   * Escape HTML to prevent XSS
   */
  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  /**
   * Submit Lead Capture to REST API
   */
  async function submitLeadCapture(formData) {
    if (typeof DualChatbotConfig === 'undefined' || !DualChatbotConfig.restUrl) {
      console.error('[Dual Chatbot] DualChatbotConfig not available');
      return { success: false, message: 'Konfigurationsfehler. Bitte laden Sie die Seite neu.' };
    }
    
    const url = DualChatbotConfig.restUrl + '/capture_lead';
    
    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': DualChatbotConfig.nonce
        },
        credentials: 'same-origin', // Important for cookie-based auth
        body: JSON.stringify({
          name: formData.name,
          email: formData.email,
          interest: formData.interest || ''
        })
      });
      
      const data = await response.json();
      
      if (response.ok && data.success) {
        return { success: true, message: data.message };
      } else {
        return { 
          success: false, 
          message: data.message || 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.'
        };
      }
    } catch (error) {
      console.error('[Dual Chatbot] Lead capture error:', error);
      return { 
        success: false, 
        message: 'Netzwerkfehler. Bitte überprüfen Sie Ihre Internetverbindung.'
      };
    }
  }

  /**
   * Submit Event Registration to REST API
   */
  async function submitEventRegistration(formData) {
    if (typeof DualChatbotConfig === 'undefined' || !DualChatbotConfig.restUrl) {
      console.error('[Dual Chatbot] DualChatbotConfig not available');
      return { success: false, message: 'Konfigurationsfehler. Bitte laden Sie die Seite neu.' };
    }
    
    const url = DualChatbotConfig.restUrl + '/register_event';
    
    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': DualChatbotConfig.nonce
        },
        credentials: 'same-origin', // Important for cookie-based auth
        body: JSON.stringify({
          event_name: formData.event_name,
          attendee_count: parseInt(formData.attendee_count, 10) || 1,
          message: formData.message || ''
        })
      });
      
      const data = await response.json();
      
      if (response.ok && data.success) {
        return { success: true, message: data.message };
      } else {
        return { 
          success: false, 
          message: data.message || 'Anmeldung fehlgeschlagen. Bitte versuchen Sie es später erneut.'
        };
      }
    } catch (error) {
      console.error('[Dual Chatbot] Event registration error:', error);
      return { 
        success: false, 
        message: 'Netzwerkfehler. Bitte überprüfen Sie Ihre Internetverbindung.'
      };
    }
  }

  /**
   * Show form in chat
   */
  function showFormInChat(formHtml, chatArea) {
    if (!chatArea) {
      console.error('[Dual Chatbot] Chat area not found');
      return;
    }
    
    // Create bot message container
    const msgDiv = document.createElement('div');
    msgDiv.className = 'dual-chatbot-message bot';
    msgDiv.innerHTML = `
      <div class="dual-chatbot-message-content">
        ${formHtml}
      </div>
    `;
    
    chatArea.appendChild(msgDiv);
    
    // Scroll to form
    setTimeout(() => {
      msgDiv.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, 100);
    
    // Attach event listeners
    attachFormListeners(msgDiv);
  }

  /**
   * Attach event listeners to form buttons
   */
  function attachFormListeners(formContainer) {
    const form = formContainer.querySelector('.dcb-webhook-form');
    if (!form) return;
    
    const formType = form.dataset.formType;
    const submitBtn = form.querySelector('[data-action="submit"]');
    const cancelBtn = form.querySelector('[data-action="cancel"]');
    const statusDiv = form.querySelector('.dcb-form-status');
    
    // Cancel button
    if (cancelBtn) {
      cancelBtn.addEventListener('click', () => {
        formContainer.remove();
        addBotMessage('Kein Problem! Sie können mich jederzeit wieder kontaktieren.');
      });
    }
    
    // Submit button
    if (submitBtn) {
      submitBtn.addEventListener('click', async () => {
        // Validate and collect form data
        const formData = {};
        let isValid = true;
        
        form.querySelectorAll('input, select, textarea').forEach(field => {
          if (field.required && !field.value.trim()) {
            isValid = false;
            field.classList.add('dcb-field-error');
          } else {
            field.classList.remove('dcb-field-error');
            formData[field.name] = field.value.trim();
          }
        });
        
        if (!isValid) {
          showFormStatus(statusDiv, 'error', 'Bitte füllen Sie alle Pflichtfelder aus.');
          return;
        }
        
        // Email validation for lead capture
        if (formType === 'lead' && formData.email) {
          const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
          if (!emailRegex.test(formData.email)) {
            showFormStatus(statusDiv, 'error', 'Bitte geben Sie eine gültige E-Mail-Adresse ein.');
            return;
          }
        }
        
        // Disable submit button
        submitBtn.disabled = true;
        submitBtn.textContent = 'Sende...';
        
        // Submit to API
        let result;
        if (formType === 'lead') {
          result = await submitLeadCapture(formData);
        } else if (formType === 'event') {
          result = await submitEventRegistration(formData);
        }
        
        // Show result
        if (result.success) {
          showFormStatus(statusDiv, 'success', result.message);
          setTimeout(() => {
            formContainer.remove();
            addBotMessage(result.message);
          }, 2000);
        } else {
          showFormStatus(statusDiv, 'error', result.message);
          submitBtn.disabled = false;
          submitBtn.textContent = formType === 'lead' ? 'Absenden' : 'Jetzt anmelden';
        }
      });
    }
  }

  /**
   * Show form status message
   */
  function showFormStatus(statusDiv, type, message) {
    if (!statusDiv) return;
    
    statusDiv.className = 'dcb-form-status dcb-status-' + type;
    statusDiv.textContent = message;
    statusDiv.style.display = 'block';
    
    // Auto-hide success messages
    if (type === 'success') {
      setTimeout(() => {
        statusDiv.style.display = 'none';
      }, 5000);
    }
  }

  /**
   * Add bot message to chat
   */
  function addBotMessage(text) {
    const chatArea = document.querySelector('.dual-chatbot-chat-area');
    if (!chatArea) return;
    
    const msgDiv = document.createElement('div');
    msgDiv.className = 'dual-chatbot-message bot';
    msgDiv.innerHTML = `
      <div class="dual-chatbot-message-content">
        <p>${escapeHtml(text)}</p>
      </div>
    `;
    
    chatArea.appendChild(msgDiv);
    msgDiv.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }

  /**
   * Intercept messages and check for keywords
   */
  function interceptMessage(message, botType) {
    console.log('[Dual Chatbot Webhooks] interceptMessage called:', {message, botType});
    
    const chatArea = document.querySelector('.dual-chatbot-chat-area');
    if (!chatArea) {
      console.warn('[Dual Chatbot Webhooks] Chat area not found');
      return false;
    }
    
    // FAQ Bot: Lead Capture
    if (botType === 'faq' && containsLeadKeyword(message)) {
      console.log('[Dual Chatbot Webhooks] Lead keyword detected!');
      // Show confirmation message first
      addBotMessage('Möchten Sie, dass wir Sie kontaktieren?');
      
      // Add quick reply buttons
      setTimeout(() => {
        const quickReplyDiv = document.createElement('div');
        quickReplyDiv.className = 'dual-chatbot-message bot';
        quickReplyDiv.innerHTML = `
          <div class="dual-chatbot-message-content">
            <div class="dcb-quick-replies">
              <button class="dcb-quick-reply-btn" data-action="show-lead-form">✓ Ja, bitte</button>
              <button class="dcb-quick-reply-btn" data-action="cancel">✗ Nein, danke</button>
            </div>
          </div>
        `;
        
        chatArea.appendChild(quickReplyDiv);
        quickReplyDiv.scrollIntoView({ behavior: 'smooth', block: 'end' });
        
        // Attach listeners
        quickReplyDiv.querySelector('[data-action="show-lead-form"]').addEventListener('click', () => {
          quickReplyDiv.remove();
          showFormInChat(createLeadCaptureForm(), chatArea);
        });
        
        quickReplyDiv.querySelector('[data-action="cancel"]').addEventListener('click', () => {
          quickReplyDiv.remove();
          addBotMessage('Kein Problem! Wenn Sie später Unterstützung benötigen, bin ich hier.');
        });
      }, 500);
      
      return true; // Prevent normal message flow
    }
    
    // Advisor Bot: Event Registration (only for logged-in users)
    if (botType === 'advisor' && containsEventKeyword(message)) {
      // Check if DualChatbotConfig is available
      if (typeof DualChatbotConfig === 'undefined') {
        console.error('[Dual Chatbot Webhooks] DualChatbotConfig not available for event check');
        addBotMessage('Ein Fehler ist aufgetreten. Bitte laden Sie die Seite neu.');
        return true;
      }
      
      // Check if user is logged in
      if (!DualChatbotConfig.userId || DualChatbotConfig.userId === '0') {
        addBotMessage('Bitte melden Sie sich an, um sich zu Veranstaltungen anzumelden.');
        return true;
      }
      
      // Extract potential event name from message
      let eventName = '';
      const jhvMatch = message.match(/jahreshauptversammlung\s*(\d{4})?/i);
      if (jhvMatch) {
        eventName = 'Jahreshauptversammlung ' + (jhvMatch[1] || new Date().getFullYear());
      }
      
      // Show form directly
      addBotMessage('Gerne! Ich erfasse Ihre Anmeldung:');
      setTimeout(() => {
        showFormInChat(createEventRegistrationForm(eventName), chatArea);
      }, 500);
      
      return true; // Prevent normal message flow
    }
    
    return false; // Allow normal message flow
  }

  /**
   * Initialize webhook integration
   */
  function init() {
    // Store reference for external access
    window.DualChatbotWebhooks = {
      interceptMessage: interceptMessage,
      showLeadForm: () => {
        const chatArea = document.querySelector('.dual-chatbot-chat-area');
        if (chatArea) {
          showFormInChat(createLeadCaptureForm(), chatArea);
        }
      },
      showEventForm: (eventName = '') => {
        const chatArea = document.querySelector('.dual-chatbot-chat-area');
        if (chatArea) {
          showFormInChat(createEventRegistrationForm(eventName), chatArea);
        }
      }
    };
    
    console.log('[Dual Chatbot Webhooks] Initialized');
  }

  // Initialize on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

})();
