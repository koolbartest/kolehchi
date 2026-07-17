import axios from 'axios';
window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * ثبت Service Worker پایه (PWA Phase 1). طبق طراحی sw.js، هیچ صفحه Auth،
 * Profile یا Admin توسط این Service Worker Cache یا Intercept نمی‌شود —
 * فقط Offline Fallback برای صفحات عمومی فراهم می‌شود.
 */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((error) => {
            console.warn('Service worker registration failed:', error);
        });
    });
}
