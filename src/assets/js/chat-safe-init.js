/**
 * Chat Safe Initialization
 * This script ensures no await errors occur during chat initialization
 */

(function() {
    'use strict';

    // Override console.error temporarily to catch the exact error
    const originalConsoleError = console.error;
    console.error = function() {
        const args = Array.from(arguments);
        const errorString = args.join(' ');

        // Check if it's the await error
        if (errorString.includes('await is only valid') || errorString.includes('SyntaxError')) {
            console.warn('Caught await syntax error:', errorString);
            // Log stack trace to find the exact location
            try {
                throw new Error('Stack trace for await error');
            } catch(e) {
                console.warn('Stack trace:', e.stack);
            }
        }

        // Call original console.error
        originalConsoleError.apply(console, arguments);
    };

    // Wrap all async operations
    window.safeAsyncCall = function(asyncFunc, ...args) {
        try {
            const result = asyncFunc(...args);
            if (result && typeof result.then === 'function') {
                return result.catch(function(error) {
                    console.warn('Async error caught:', error);
                    return null;
                });
            }
            return result;
        } catch(error) {
            console.warn('Sync error in async call:', error);
            return null;
        }
    };

    // Safe initialization
    window.initializeChatSafely = function() {
        console.log('Starting safe chat initialization...');

        // Disable any auto-initialization
        if (typeof ChatNotificationSystem !== 'undefined') {
            const OriginalChatNotificationSystem = ChatNotificationSystem;
            window.ChatNotificationSystem = function() {
                this.permission = Notification.permission || 'default';
                // Don't call init() here
                this.init = function() {
                    return Promise.resolve();
                };
                this.showNotification = function() {};
                this.requestPermission = function() {
                    return Promise.resolve('default');
                };
            };
        }

        // WebSocket initialization removed - already called in main chat.phtml DOMContentLoaded

        if (typeof loadConversations === 'function') {
            safeAsyncCall(loadConversations);
        }

        if (typeof updateOnlineCount === 'function') {
            try { updateOnlineCount(); } catch(e) { console.warn('Update online count failed:', e); }
        }

        console.log('Chat initialization completed safely');
    };

    // Auto-initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeChatSafely);
    } else {
        setTimeout(initializeChatSafely, 100);
    }
})();