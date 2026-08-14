import './bootstrap';
// Livewire scripts are auto-injected via @livewireScripts in the layout.
// Livewire v4 bundles Alpine.js itself and dispatches 'alpine:init' once
// it's ready — this is the documented, supported hook for registering our
// own Alpine.data() components alongside it, without adding any new
// package/dependency.

/**
 * فرم فشردهٔ مسافر — انتخاب‌گر جست‌وجوپذیر فشردهٔ کشور (Origin/Destination).
 * فقط ۲۵۰ کشور (سبک) — کل فهرست یک‌بار در همان بار اول به JS پاس داده
 * می‌شود و فیلتر Prefix (شروع‌شونده با...، نه شامل) کاملاً سمت کلاینت و
 * بی‌درنگ انجام می‌شود؛ بدون هیچ درخواست شبکه‌ای برای تایپ‌کردن.
 * انتخاب واقعی از طریق $wire.set() همان Property واقعی Livewire
 * (origin_country/destination_country) را می‌نویسد — دقیقاً همان مسیر
 * ذخیره‌سازی/Validation قبلی، بدون تغییر معماری.
 *
 * جست‌وجو یک Input متنی واقعی و همیشه‌قابل‌مشاهده داخل منوی باز است (نه
 * بافر Type-ahead روی خودِ دکمه با Timeout چندصدمیلی‌ثانیه‌ای مثل Select
 * بومی مرورگر) — متن تایپ‌شده تا زمانی که کاربر صریحاً پاکش کند، یک گزینه
 * انتخاب کند، یا کشور مبدأ/مقصد از بیرون Reset شود (رجوع به city-select
 * برای مورد Reset از بیرون) باقی می‌ماند؛ هرگز خودش پس از چند ثانیه پاک
 * نمی‌شود.
 */
function localSearchSelect({ options, wireModel, initial, placeholder }) {
    return {
        options,
        wireModel,
        selected: initial,
        placeholder,
        query: '',
        open: false,
        highlighted: 0,
        get filtered() {
            if (this.query === '') {
                return this.options;
            }
            const q = this.query.toLowerCase();
            return this.options.filter((option) => option.label.toLowerCase().startsWith(q));
        },
        get selectedLabel() {
            const match = this.options.find((option) => option.value === this.selected);
            return match ? match.label : '';
        },
        openMenu() {
            this.open = true;
            const index = this.filtered.findIndex((option) => option.value === this.selected);
            this.highlighted = index >= 0 ? index : 0;
            this.scrollHighlighted();
            this.$nextTick(() => this.$refs.search?.focus());
        },
        close() {
            this.open = false;
        },
        toggle() {
            this.open ? this.close() : this.openMenu();
        },
        choose(option) {
            this.selected = option.value;
            this.$wire.set(this.wireModel, option.value);
            this.query = '';
            this.close();
            this.$nextTick(() => this.$refs.trigger?.focus());
        },
        moveHighlight(delta) {
            if (!this.open) {
                this.openMenu();
                return;
            }
            const count = this.filtered.length;
            if (count === 0) {
                return;
            }
            this.highlighted = (this.highlighted + delta + count) % count;
            this.scrollHighlighted();
        },
        chooseHighlighted() {
            if (!this.open) {
                this.openMenu();
                return;
            }
            const option = this.filtered[this.highlighted];
            if (option) {
                this.choose(option);
            }
        },
        scrollHighlighted() {
            this.$nextTick(() => {
                this.$refs.menu?.children?.[this.highlighted]?.scrollIntoView({ block: 'nearest' });
            });
        },
        onQueryInput() {
            this.highlighted = 0;
        },
    };
}

/**
 * فرم فشردهٔ مسافر — انتخاب‌گر جست‌وجوپذیر شهر (Origin/Destination).
 * برخلاف کشور، فهرست شهرهای یک کشور می‌تواند بسیار بزرگ باشد (مثلاً
 * آمریکا ~۲۰هزار ردیف در دیتاست محلی) — بارگذاری کامل آن در مرورگر هم
 * کند و هم برخلاف «حجم رندر معقول» است. به همین دلیل فهرست گزینه‌ها
 * همیشه از سرور (Livewire، همان دیتاست محلی nnjeim/world، هرگز API
 * خارجی) و همیشه محدود/Scoped به کشور انتخاب‌شده می‌آید؛ این کامپوننت
 * فقط باز/بسته‌شدن و جابه‌جایی با صفحه‌کلید روی <li> های واقعاً رندرشده
 * توسط Blade را مدیریت می‌کند، نه یک آرایهٔ JS جداگانه.
 */
function serverSearchSelect({ wireModel, queryWireModel, initial, placeholder }) {
    return {
        wireModel,
        queryWireModel,
        selected: initial,
        placeholder,
        open: false,
        highlighted: 0,
        openMenu() {
            this.open = true;
            this.highlighted = 0;
            this.$nextTick(() => this.$refs.search?.focus());
        },
        close() {
            this.open = false;
        },
        toggle() {
            this.open ? this.close() : this.openMenu();
        },
        choose(value) {
            this.selected = value;
            this.$wire.set(this.wireModel, value);
            // انتخاب یک گزینه، Query جست‌وجوی همان فیلد را هم پاک می‌کند —
            // یکی از سه شرط مجاز برای پاک‌شدن (رجوع به توضیح localSearchSelect).
            this.$wire.set(this.queryWireModel, '');
            this.close();
            this.$nextTick(() => this.$refs.trigger?.focus());
        },
        optionEls() {
            return Array.from(this.$refs.menu?.querySelectorAll('[data-option]') ?? []);
        },
        moveHighlight(delta) {
            if (!this.open) {
                this.openMenu();
                return;
            }
            const items = this.optionEls();
            if (items.length === 0) {
                return;
            }
            this.highlighted = (this.highlighted + delta + items.length) % items.length;
            items[this.highlighted]?.scrollIntoView({ block: 'nearest' });
        },
        chooseHighlighted() {
            if (!this.open) {
                this.openMenu();
                return;
            }
            const el = this.optionEls()[this.highlighted];
            if (el) {
                this.choose(el.dataset.option);
            }
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('localSearchSelect', localSearchSelect);
    window.Alpine.data('serverSearchSelect', serverSearchSelect);
});
