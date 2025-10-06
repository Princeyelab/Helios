// Chat initialization wrapper to prevent await errors
(function() {
    'use strict';

    // Ensure we're in a browser environment
    if (typeof window === 'undefined' || !window.document) {
        return;
    }

    // Safe initialization function
    function initializeChat() {
        try {
            // Check if chat functions exist
            if (typeof initWebSocket === 'function') {
                initWebSocket();
            }

            if (typeof loadConversations === 'function') {
                // loadConversations is async but we don't await it
                loadConversations().catch(function(error) {
                    console.error('Error loading conversations:', error);
                });
            }

            if (typeof updateOnlineCount === 'function') {
                updateOnlineCount();
            }

            // Initialize notifications if available
            if (typeof chatNotifications !== 'undefined' && chatNotifications && typeof chatNotifications.init === 'function') {
                // Call init without await
                Promise.resolve(chatNotifications.init()).catch(function(error) {
                    console.warn('Notification init failed (non-critical):', error);
                });
            }

            // Setup UI elements
            const chatPanel = document.getElementById('chatPanel');
            const chatInput = document.getElementById('chatInput');

            if (!currentChatId) {
                if (chatPanel) {
                    chatPanel.classList.add('disabled');
                }
                if (chatInput) {
                    chatInput.disabled = true;
                    chatInput.placeholder = 'Sélectionnez une conversation pour commencer...';
                }
            }

            // Add event listeners
            const newChatBtn = document.getElementById('newChatBtn');
            if (newChatBtn && typeof startNewChat === 'function') {
                newChatBtn.addEventListener('click', startNewChat);
            }

            const onlineUsersBtn = document.getElementById('onlineUsersBtn');
            const onlineUsersPopover = document.getElementById('onlineUsersPopover');

            if (onlineUsersBtn && onlineUsersPopover && typeof toggleOnlineUsersPopover === 'function') {
                onlineUsersBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggleOnlineUsersPopover();
                });

                // Close popover when clicking outside
                document.addEventListener('click', function(e) {
                    if (!onlineUsersBtn.contains(e.target) && !onlineUsersPopover.contains(e.target)) {
                        onlineUsersPopover.classList.remove('show');
                    }
                });
            }
        } catch (error) {
            console.error('Error during chat initialization:', error);
        }
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeChat);
    } else {
        // DOM already loaded
        initializeChat();
    }
})();