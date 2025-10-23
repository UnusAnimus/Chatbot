/**
 * Chat Widget JavaScript for Dual Chatbot RAG
 */

(function() {
    'use strict';

    // Initialize all chat widgets on the page
    document.addEventListener('DOMContentLoaded', function() {
        const widgets = document.querySelectorAll('.dcb-chat-widget:not(.dcb-error)');
        
        widgets.forEach(function(widget) {
            initChatWidget(widget);
        });
    });

    function initChatWidget(widget) {
        const bot = widget.dataset.bot;
        const subscope = widget.dataset.subscope || '';
        const nonce = widget.dataset.nonce;
        const widgetId = widget.id;
        
        const messagesContainer = widget.querySelector('.dcb-chat-messages');
        const input = widget.querySelector('.dcb-input-field');
        const sendButton = widget.querySelector('.dcb-send-button');
        const suggestionsList = widget.querySelector('.dcb-suggestions-list');

        // Load suggestions for FAQ bot
        if (bot === 'faq' && suggestionsList) {
            loadSuggestions(suggestionsList);
        }

        // Send message on button click
        sendButton.addEventListener('click', function() {
            sendMessage();
        });

        // Send message on Enter key
        input.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });

        function sendMessage() {
            const message = input.value.trim();
            
            if (!message) {
                return;
            }

            // Disable input
            input.disabled = true;
            sendButton.disabled = true;

            // Add user message to chat
            addMessage(message, 'user');

            // Clear input
            input.value = '';

            // Show thinking indicator
            const thinkingMsg = addMessage(dcbChatWidget.strings.thinking, 'bot', true);

            // Send to API
            queryBot(message, bot, subscope, nonce)
                .then(function(response) {
                    // Remove thinking indicator
                    thinkingMsg.remove();

                    // Add bot response
                    addBotResponse(response);
                })
                .catch(function(error) {
                    // Remove thinking indicator
                    thinkingMsg.remove();

                    // Show error
                    addMessage(
                        error.message || dcbChatWidget.strings.error,
                        'bot'
                    );
                })
                .finally(function() {
                    // Re-enable input
                    input.disabled = false;
                    sendButton.disabled = false;
                    input.focus();
                });
        }

        function addMessage(text, sender, isThinking) {
            const messageDiv = document.createElement('div');
            messageDiv.className = 'dcb-message dcb-message-' + sender;
            
            if (isThinking) {
                messageDiv.classList.add('dcb-thinking');
            }
            
            messageDiv.textContent = text;
            messagesContainer.appendChild(messageDiv);
            
            // Scroll to bottom
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
            
            return messageDiv;
        }

        function addBotResponse(response) {
            const messageDiv = document.createElement('div');
            messageDiv.className = 'dcb-message dcb-message-bot';
            messageDiv.textContent = response.answer;

            // Add sources if available
            if (response.sources && response.sources.length > 0) {
                const sourcesDiv = document.createElement('div');
                sourcesDiv.className = 'dcb-message-sources';
                
                const sourcesTitle = document.createElement('strong');
                sourcesTitle.textContent = dcbChatWidget.strings.sources;
                sourcesDiv.appendChild(sourcesTitle);
                
                response.sources.forEach(function(source) {
                    const sourceItem = document.createElement('div');
                    sourceItem.textContent = '• ' + source.doc_title;
                    if (source.section) {
                        sourceItem.textContent += ' (' + source.section + ')';
                    }
                    sourcesDiv.appendChild(sourceItem);
                });
                
                messageDiv.appendChild(sourcesDiv);
            }

            messagesContainer.appendChild(messageDiv);
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
        }

        function loadSuggestions(container) {
            fetch(dcbChatWidget.restUrl + '/suggestions', {
                headers: {
                    'X-WP-Nonce': dcbChatWidget.nonce
                }
            })
            .then(function(response) {
                return response.json();
            })
            .then(function(data) {
                if (data.suggestions && data.suggestions.length > 0) {
                    container.innerHTML = '';
                    
                    data.suggestions.forEach(function(suggestion) {
                        const item = document.createElement('span');
                        item.className = 'dcb-suggestion-item';
                        item.textContent = suggestion;
                        item.addEventListener('click', function() {
                            input.value = suggestion;
                            sendMessage();
                        });
                        container.appendChild(item);
                    });
                }
            })
            .catch(function(error) {
                console.error('Failed to load suggestions:', error);
            });
        }
    }

    function queryBot(message, bot, subscope, nonce) {
        const payload = {
            bot: bot,
            message: message
        };

        if (subscope) {
            payload.subscope = subscope;
        }

        return fetch(dcbChatWidget.restUrl + '/query', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce || dcbChatWidget.nonce
            },
            body: JSON.stringify(payload)
        })
        .then(function(response) {
            if (response.status === 429) {
                throw new Error(dcbChatWidget.strings.rateLimited);
            }
            
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            
            return response.json();
        });
    }
})();
