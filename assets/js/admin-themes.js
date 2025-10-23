/**
 * Dual Chatbot - Theme Selector Interaction
 * Handles theme card selection and optional live preview
 */

document.addEventListener('DOMContentLoaded', function() {
    const themeCards = document.querySelectorAll('.dcb-theme-card');
    
    if (!themeCards.length) {
        return;
    }
    
    // Handle theme card clicks
    themeCards.forEach(card => {
        card.addEventListener('click', function() {
            // Remove selected state from all cards
            themeCards.forEach(c => c.classList.remove('dcb-theme-selected'));
            
            // Add selected state to clicked card
            this.classList.add('dcb-theme-selected');
            
            // Check the radio button
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = true;
            }
        });
        
        // Allow keyboard navigation
        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
        
        // Make cards focusable
        if (!card.hasAttribute('tabindex')) {
            card.setAttribute('tabindex', '0');
        }
    });
    
    // Optional: Show a notice when theme is changed
    const form = document.querySelector('.dcb-theme-selector')?.closest('form');
    if (form) {
        form.addEventListener('change', function(e) {
            if (e.target.name === 'dual_chatbot_color_theme') {
                // You could show a "Don't forget to save" notice here
                showSaveReminder();
            }
        });
    }
    
    function showSaveReminder() {
        // Check if notice already exists
        if (document.querySelector('.dcb-save-reminder')) {
            return;
        }
        
        const selector = document.querySelector('.dcb-theme-selector');
        if (!selector) {
            return;
        }
        
        const notice = document.createElement('div');
        notice.className = 'notice notice-info dcb-save-reminder';
        notice.style.marginTop = '10px';
        notice.innerHTML = '<p><strong>Tipp:</strong> Vergessen Sie nicht, Ihre Änderungen zu speichern.</p>';
        
        selector.appendChild(notice);
        
        // Remove notice after 5 seconds
        setTimeout(() => {
            notice.remove();
        }, 5000);
    }
});
