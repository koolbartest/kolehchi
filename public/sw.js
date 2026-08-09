// Service Worker پایه Phase 1.
//
// قاعده مطلق: هیچ صفحه Auth، Profile یا Admin و هیچ داده حساس Cache نمی‌شود
// (طبق SECURITY_PRIVACY_BASELINE.md و UI_SCREEN_MAP.md بخش PWA). رفع اشکال
// Revision 1: این نسخه صراحتاً مسیرهای حساس را از هرگونه مداخله Fetch
// مستثنی می‌کند (نه فقط با اتکا به رفتار پیش‌فرض) و هیچ Cache API برای
// نگه‌داری پاسخ HTML به‌کار نمی‌رود؛ فقط صفحه Offline در Install Cache می‌شود.
const CACHE_NAME = 'koolbar-v1-shell';
const OFFLINE_URL = '/offline';

// مسیرهایی که Service Worker هرگز در آن‌ها مداخله نمی‌کند —
// درخواست مستقیماً و بدون واسطه به شبکه/مرورگر سپرده می‌شود.
const NEVER_INTERCEPT_PREFIXES = [
    '/admin',
    '/profile',
    '/login',
    '/register',
    '/forgot-password',
    '/reset-password',
    '/verify-email',
    '/confirm-password',
    '/dashboard',
    '/api',
    // Hardening & Launch — Phase 1's original list predates these
    // authenticated, personal-data routes added in later phases.
    // '/traveler-verifications/' (trailing slash) intentionally covers
    // both /traveler-verifications/create and the owner-only
    // /traveler-verifications/{id} detail page, while NOT matching the
    // public /traveler-verifications directory route (no trailing slash).
    '/my-advertisements',
    '/my-traveler-verifications',
    '/contact-requests',
    '/my-interactions',
    '/traveler-verifications/',
];

function isSensitivePath(pathname) {
    return NEVER_INTERCEPT_PREFIXES.some((prefix) => pathname.startsWith(prefix));
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.add(OFFLINE_URL))
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (isSensitivePath(url.pathname)) {
        // بدون مداخله: نه Cache، نه Fallback سفارشی روی این مسیرها.
        return;
    }

    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).catch(() => caches.match(OFFLINE_URL))
        );
    }
});
