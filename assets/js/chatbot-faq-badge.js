/**
 * FAQ-Badge System für Dual Chatbot
 * 
 * Zeigt Konfidenz-Indikatoren und Feedback-Buttons für FAQ-basierte Antworten
 * 
 * Features:
 * - 5 Confidence-Level: Exact (Grün), Semantic (Hellgrün), Fuzzy (Gelb), Context (Orange), RAG (Rot)
 * - Feedback Buttons: 👍 Positive / 👎 Negative
 * - REST API Integration: POST /chatbot/v1/faq/feedback
 * - Dark Theme Support
 * 
 * @package DualChatbot
 * @since 1.1.0
 */

(function() {
    'use strict';
    
    /**
     * Add FAQ Badge to bot message
     * 
     * @param {HTMLElement} messageEl - Bot message element
     * @param {Object} faqData - FAQ metadata from API response
     * @param {string} faqData.faq_id - FAQ ID
     * @param {string} faqData.confidence - Confidence level (exact, semantic, fuzzy, context, rag)
     * @param {number} faqData.confidence_score - Numeric confidence score (0-100)
     * @param {string} faqData.strategy - Matching strategy used
     */
    function addFAQBadge(messageEl, faqData) {
        if (!messageEl || !faqData || !faqData.confidence) {
            return;
        }
        
        // Check if badge already exists
        if (messageEl.querySelector('.dcb-faq-badge')) {
            return;
        }
        
        // Create badge container
        const badge = document.createElement('div');
        badge.className = 'dcb-faq-badge';
        badge.setAttribute('data-faq-id', faqData.faq_id);
        badge.setAttribute('data-confidence', faqData.confidence);
        
        // Confidence indicator
        const confidenceIndicator = document.createElement('div');
        confidenceIndicator.className = 'dcb-faq-confidence dcb-faq-confidence-' + faqData.confidence;
        
        const confidenceIcon = document.createElement('span');
        confidenceIcon.className = 'dcb-faq-confidence-icon';
        confidenceIcon.textContent = getConfidenceIcon(faqData.confidence);
        
        const confidenceLabel = document.createElement('span');
        confidenceLabel.className = 'dcb-faq-confidence-label';
        confidenceLabel.textContent = getConfidenceLabel(faqData.confidence);
        
        const confidenceScore = document.createElement('span');
        confidenceScore.className = 'dcb-faq-confidence-score';
        confidenceScore.textContent = faqData.confidence_score ? faqData.confidence_score + '%' : '';
        
        confidenceIndicator.appendChild(confidenceIcon);
        confidenceIndicator.appendChild(confidenceLabel);
        if (faqData.confidence_score) {
            confidenceIndicator.appendChild(confidenceScore);
        }
        
        // Feedback buttons
        const feedbackContainer = document.createElement('div');
        feedbackContainer.className = 'dcb-faq-feedback';
        
        const feedbackLabel = document.createElement('span');
        feedbackLabel.className = 'dcb-faq-feedback-label';
        feedbackLabel.textContent = 'War diese Antwort hilfreich?';
        
        const btnPositive = document.createElement('button');
        btnPositive.className = 'dcb-faq-feedback-btn dcb-faq-feedback-positive';
        btnPositive.type = 'button';
        btnPositive.setAttribute('aria-label', 'Positive Bewertung');
        btnPositive.textContent = '👍';
        btnPositive.addEventListener('click', function() {
            submitFeedback(faqData.faq_id, 'positive', badge);
        });
        
        const btnNegative = document.createElement('button');
        btnNegative.className = 'dcb-faq-feedback-btn dcb-faq-feedback-negative';
        btnNegative.type = 'button';
        btnNegative.setAttribute('aria-label', 'Negative Bewertung');
        btnNegative.textContent = '👎';
        btnNegative.addEventListener('click', function() {
            submitFeedback(faqData.faq_id, 'negative', badge);
        });
        
        feedbackContainer.appendChild(feedbackLabel);
        feedbackContainer.appendChild(btnPositive);
        feedbackContainer.appendChild(btnNegative);
        
        // Assemble badge
        badge.appendChild(confidenceIndicator);
        badge.appendChild(feedbackContainer);
        
        // Insert badge after message content
        const messageContent = messageEl.querySelector('.dual-chatbot-message-content') || messageEl;
        if (messageContent.nextSibling) {
            messageEl.insertBefore(badge, messageContent.nextSibling);
        } else {
            messageEl.appendChild(badge);
        }
    }
    
    /**
     * Get confidence level icon
     * 
     * @param {string} confidence - Confidence level
     * @return {string} Emoji icon
     */
    function getConfidenceIcon(confidence) {
        const icons = {
            'exact': '✅',
            'semantic': '🟢',
            'fuzzy': '🟡',
            'context': '🟠',
            'rag': '🔴'
        };
        return icons[confidence] || '⚪';
    }
    
    /**
     * Get confidence level label
     * 
     * @param {string} confidence - Confidence level
     * @return {string} Human-readable label
     */
    function getConfidenceLabel(confidence) {
        const labels = {
            'exact': 'Exakte Übereinstimmung',
            'semantic': 'Semantisches Match',
            'fuzzy': 'Fuzzy-Match',
            'context': 'Kontext-Match',
            'rag': 'RAG-Fallback'
        };
        return labels[confidence] || 'FAQ-Antwort';
    }
    
    /**
     * Submit feedback to REST API
     * 
     * @param {string} faqId - FAQ ID
     * @param {string} type - Feedback type (positive/negative)
     * @param {HTMLElement} badgeEl - Badge element
     */
    function submitFeedback(faqId, type, badgeEl) {
        // Disable buttons to prevent double-submission
        const buttons = badgeEl.querySelectorAll('.dcb-faq-feedback-btn');
        buttons.forEach(function(btn) {
            btn.disabled = true;
            btn.style.opacity = '0.5';
        });
        
        // Get API URL from WordPress
        const apiUrl = window.dualChatbotFAQ && window.dualChatbotFAQ.apiUrl 
            ? window.dualChatbotFAQ.apiUrl 
            : '/wp-json/chatbot/v1/faq/feedback';
        
        // Submit feedback
        fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': window.dualChatbotFAQ && window.dualChatbotFAQ.nonce 
                    ? window.dualChatbotFAQ.nonce 
                    : ''
            },
            body: JSON.stringify({
                faq_id: faqId,
                feedback_type: type
            })
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        })
        .then(function(data) {
            // Show success message
            const feedbackContainer = badgeEl.querySelector('.dcb-faq-feedback');
            if (feedbackContainer) {
                feedbackContainer.innerHTML = '<span class="dcb-faq-feedback-success">✅ Danke für Ihr Feedback!</span>';
                
                // Remove success message after 3 seconds
                setTimeout(function() {
                    feedbackContainer.style.opacity = '0';
                    setTimeout(function() {
                        feedbackContainer.remove();
                    }, 300);
                }, 3000);
            }
        })
        .catch(function(err) {
            console.error('FAQ feedback error:', err);
            
            // Re-enable buttons on error
            buttons.forEach(function(btn) {
                btn.disabled = false;
                btn.style.opacity = '1';
            });
            
            // Show error message
            const feedbackContainer = badgeEl.querySelector('.dcb-faq-feedback');
            if (feedbackContainer) {
                const errorMsg = document.createElement('span');
                errorMsg.className = 'dcb-faq-feedback-error';
                errorMsg.textContent = '❌ Fehler beim Senden';
                feedbackContainer.appendChild(errorMsg);
                
                setTimeout(function() {
                    errorMsg.remove();
                }, 3000);
            }
        });
    }
    
    /**
     * Process API response and add FAQ badge if applicable
     * 
     * @param {Object} response - API response
     * @param {HTMLElement} messageEl - Bot message element
     */
    function processFAQResponse(response, messageEl) {
        if (!response || !messageEl) {
            return;
        }
        
        // Check if response contains FAQ metadata
        if (response.faq_match && response.faq_data) {
            addFAQBadge(messageEl, response.faq_data);
        } else if (response.metadata && response.metadata.faq_id) {
            // Alternative metadata format
            addFAQBadge(messageEl, {
                faq_id: response.metadata.faq_id,
                confidence: response.metadata.confidence || 'rag',
                confidence_score: response.metadata.confidence_score || 0,
                strategy: response.metadata.strategy || 'unknown'
            });
        }
    }
    
    /**
     * Hook into chatbot message rendering
     * 
     * Monkey-patches the sendMessage function to add FAQ badges
     */
    function hookChatbotMessages() {
        // Store original appendMessage function
        if (typeof window.appendMessage === 'function') {
            const originalAppendMessage = window.appendMessage;
            
            window.appendMessage = function(sender, text, metadata) {
                // Call original function
                const result = originalAppendMessage.call(this, sender, text);
                
                // Add FAQ badge if metadata present
                if (sender === 'bot' && metadata && metadata.faq_data) {
                    setTimeout(function() {
                        const chatArea = document.querySelector('.dual-chatbot-chat-area');
                        if (chatArea) {
                            const lastMessage = chatArea.querySelector('.dual-chatbot-bot:last-child');
                            if (lastMessage) {
                                addFAQBadge(lastMessage, metadata.faq_data);
                            }
                        }
                    }, 100);
                }
                
                return result;
            };
        }
    }
    
    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', hookChatbotMessages);
    } else {
        hookChatbotMessages();
    }
    
    // Export functions for external use
    window.DualChatbotFAQ = window.DualChatbotFAQ || {};
    window.DualChatbotFAQ.addFAQBadge = addFAQBadge;
    window.DualChatbotFAQ.processFAQResponse = processFAQResponse;
    
})();
