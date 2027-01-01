// A04/A13 · Клиентский слой: Alpine-острова + микроанимации.
import Alpine from 'alpinejs';
import focus from '@alpinejs/focus'; // A57 · x-trap для выезжающего меню
import registerBlog from './blog'; // A37
import registerAds from './ads'; // A51 · рекламные места

const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Тема: localStorage → настройка сайта (data-theme на <html> из Blade)
// A512 · смена темы раскрывается кругом от кнопки (View Transitions; где их нет или просили меньше движения — мгновенно),
// цвет панели браузера идёт следом за темой.
window.__banq = true; // A511 · скрипт ожил: <head> не снимет .js по таймеру
Alpine.store('theme', {
    value: document.documentElement.dataset.theme,
    toggle(ev) {
        const apply = () => {
            this.value = this.value === 'dark' ? 'light' : 'dark';
            const root = document.documentElement;
            root.dataset.theme = this.value;
            document.querySelectorAll('meta[name=theme-color]').forEach((m) => { m.content = this.value === 'dark' ? '#09090b' : '#efeff1'; });
            try { localStorage.setItem('banq.theme', this.value); } catch {}
        };
        if (reduced || !document.startViewTransition) { apply(); return; }
        const r = ev?.currentTarget?.getBoundingClientRect?.();
        const x = r ? r.left + r.width / 2 : innerWidth - 40;
        const y = r ? r.top + r.height / 2 : 40;
        const root = document.documentElement;
        root.style.setProperty('--vt-x', `${x}px`);
        root.style.setProperty('--vt-y', `${y}px`);
        root.style.setProperty('--vt-r', `${Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y))}px`);
        root.classList.add('theme-vt');
        document.startViewTransition(apply).finished.finally(() => root.classList.remove('theme-vt'));
    },
});

// A57 · Вид меню: full — полное, icons — только иконки, hidden — без меню (на ПК; хранится в localStorage banq.nav).
// На телефоне и в режиме «без меню» кнопка открывает выезжающее меню.
Alpine.plugin(focus);
const NAV_MODES = ['full', 'icons', 'hidden'];
const NAV_LABELS = { full: 'Полное меню', icons: 'Только иконки', hidden: 'Без меню' };
const desktop = window.matchMedia('(min-width: 1024px)');
Alpine.store('nav', {
    mode: NAV_MODES.includes(document.documentElement.dataset.nav) ? document.documentElement.dataset.nav : 'full',
    drawer: false,
    set(m) {
        this.mode = m;
        this.drawer = false;
        document.documentElement.dataset.nav = m;
        try { localStorage.setItem('banq.nav', m); } catch {}
    },
    // кнопка в шапке: на ПК — следующий вид по кругу, на телефоне — выезжающее меню
    toggle() {
        if (!desktop.matches) { this.drawer = !this.drawer; return; }
        this.set(NAV_MODES[(NAV_MODES.indexOf(this.mode) + 1) % NAV_MODES.length]);
    },
    label() {
        if (!desktop.matches) return this.drawer ? 'Закрыть меню' : 'Открыть меню';
        const next = NAV_MODES[(NAV_MODES.indexOf(this.mode) + 1) % NAV_MODES.length];
        return 'Меню: ' + NAV_LABELS[this.mode].toLowerCase() + ' → ' + NAV_LABELS[next].toLowerCase();
    },
});
desktop.addEventListener('change', (e) => { if (e.matches) Alpine.store('nav').drawer = false; });

// A578 · «Добавить» (как у WordPress): мышью — меню по наведению, щелчок по кнопке — сразу новая публикация;
// касанием — первое касание открывает меню (наведения на телефоне нет), второе — переход.
Alpine.data('addMenu', () => ({
    open: false, touch: false, _t: null,
    hover(on) {
        if (this.touch) return;
        clearTimeout(this._t);
        this._t = setTimeout(() => (this.open = on), on ? 80 : 220);
    },
    tap(e) {
        if (this.touch && !this.open) { e.preventDefault(); this.open = true; }
    },
    show(focus) {
        this.open = true;
        if (focus) this.$nextTick(() => this.$root.querySelector('[role=menuitem]')?.focus());
    },
    close(back) { this.open = false; if (back) this.$root.querySelector('.add-menu-btn')?.focus(); },
    leave(e) { if (!this.$root.contains(e.relatedTarget)) this.open = false; },
}));

// A62 · Hero-слайдер главной: автосмена (interval сек, 0 — вручную), пауза при наведении/фокусе и в фоновой вкладке,
// свайп, стрелки. Прогресс — CSS-переменная --p на корне (без перерисовки Alpine каждый кадр).
Alpine.data('heroSlider', (n = 1, interval = 7) => ({
    cur: 0,
    p: 0,
    held: false,
    x0: null,
    init() {
        if (n < 2 || reduced || !interval) return;
        let last = performance.now();
        const tick = (t) => {
            const dt = t - last;
            last = t;
            if (!this.held && !document.hidden) {
                this.p += dt / (interval * 1000);
                if (this.p >= 1) this.next();
                this.$el.style.setProperty('--p', this.p.toFixed(4));
            }
            requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    },
    go(i) { this.cur = (i + n) % n; this.p = 0; this.$el.style.setProperty('--p', 0); },
    next() { this.go(this.cur + 1); },
    prev() { this.go(this.cur - 1); },
    hold(v) { this.held = v; },
    touch(e) { this.x0 = e.touches[0].clientX; },
    swipe(e) {
        if (this.x0 === null) return;
        const dx = e.changedTouches[0].clientX - this.x0;
        this.x0 = null;
        if (Math.abs(dx) > 45) dx < 0 ? this.next() : this.prev();
    },
}));

// A160 · Живая карточка курса на главной: листает валюты каждые interval сек, пауза при наведении/фокусе и в фоновой
// вкладке, клик по карточке и свайп — следующая/предыдущая, точки — выбор. При reduced-motion — только вручную.
Alpine.data('fxPulse', (n = 1, interval = 4) => ({
    cur: 0,
    prev: null,
    held: false,
    x0: null,
    t: null,
    init() {
        if (n < 2 || reduced || !interval) return;
        this.t = setInterval(() => { if (!this.held && !document.hidden) this.step(1); }, interval * 1000);
    },
    destroy() { clearInterval(this.t); },
    go(i) {
        i = (i + n) % n;
        if (i === this.cur) return;
        this.prev = this.cur;
        this.cur = i;
    },
    step(d) { this.go(this.cur + d); },
    hold(v) { this.held = v; },
    tap(e) { if (n > 1 && !e.target.closest('a, button')) this.step(1); },
    touch(e) { this.x0 = e.touches[0].clientX; },
    swipe(e) {
        if (this.x0 === null) return;
        const dx = e.changedTouches[0].clientX - this.x0;
        this.x0 = null;
        if (Math.abs(dx) > 40) this.step(dx < 0 ? 1 : -1);
    },
}));

// A530 · Баннер рейтингов на главной: вкладки видов рейтинга, лидер крупно слева. Строки топа сменяют лидера сами
// каждые interval сек; наведение или фокус внутри — пауза, строка под курсором выводится в центр. При reduced-motion — только вручную.
Alpine.data('ratingBanner', (kind = null, counts = {}, interval = 4) => ({
    kind,
    i: 0,
    paused: false,
    t: null,
    init() {
        if (reduced || !interval) return;
        this.t = setInterval(() => {
            const n = counts[this.kind] || 0;
            if (!this.paused && !document.hidden && n > 1) this.i = (this.i + 1) % n;
        }, interval * 1000);
    },
    destroy() { clearInterval(this.t); },
    pick(k) { this.kind = k; this.i = 0; },
}));

// A63 · Админка → Виджеты: список зоны (перетаскивание, ↑↓, добавление из каталога). Сохраняется формой (JSON в rows).
Alpine.data('widgetEditor', (rows = [], types = {}) => ({
    rows: rows.map((r, i) => ({ ...r, country_id: r.country_id ?? '', settings: { ...(types[r.type]?.defaults || {}), ...(r.settings || {}) }, _k: 'k' + i, _open: false })),
    types,
    drag: null,
    seq: rows.length,
    initial: '',
    icons: {},
    init() {
        document.getElementById('wg-icons')?.content.querySelectorAll('span[data-k]').forEach((el) => (this.icons[el.dataset.k] = el.innerHTML));
        this.initial = this.snapshot();
        window.addEventListener('beforeunload', (e) => { if (this.dirty && !this.saving) e.preventDefault(); });
        this.$root.querySelector('form')?.addEventListener('submit', () => (this.saving = true));
    },
    snapshot() { return JSON.stringify(this.rows.map(({ _k, _open, ...r }) => r)); },
    get dirty() { return this.initial !== '' && this.snapshot() !== this.initial; },
    icon(type) { return this.icons[type] || ''; },
    placeholder(r) {
        if (r.type === 'section') { const opts = this.types.section?.fields?.[0]?.options || {}; return opts[r.settings.key] || 'Название'; }
        return this.types[r.type]?.label || 'Заголовок';
    },
    countryName(id) { const o = document.querySelector(`.wg-panel select option[value="${id}"]`); return o ? o.textContent : ''; },
    add(type) {
        this.rows.push({ type, title: '', settings: { ...(this.types[type]?.defaults || {}) }, is_active: true, country_id: '', _k: 'n' + this.seq++, _open: (this.types[type]?.fields || []).length > 0 });
        this.$nextTick(() => this.$root.querySelector('.wg-row:last-child')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    },
    move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; const r = this.rows.splice(i, 1)[0]; this.rows.splice(j, 0, r); },
    start(i, e) { if (e.target.closest('input, textarea, select, button')) { e.preventDefault(); return; } this.drag = i; e.dataTransfer.effectAllowed = 'move'; },
    over(i) { if (this.drag === null || this.drag === i) return; const r = this.rows.splice(this.drag, 1)[0]; this.rows.splice(i, 0, r); this.drag = i; },
}));

// x-count="16.35" — плавный счётчик при появлении
Alpine.directive('count', (el, { expression }) => {
    const target = parseFloat(expression);
    if (Number.isNaN(target)) return;
    const decimals = (expression.split('.')[1] || '').length;
    const fmt = (v) => v.toLocaleString('ru-RU', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    el.textContent = fmt(target); // реальное значение сразу (SEO, без JS, скриншоты)
    if (reduced) return;
    new IntersectionObserver(([e], obs) => {
        if (!e.isIntersecting) return;
        obs.disconnect();
        const start = performance.now();
        const dur = 1600;
        const tick = (t) => {
            const p = Math.min(1, (t - start) / dur);
            el.textContent = fmt(target * (1 - Math.pow(1 - p, 4)));
            if (p < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }, { threshold: 0.4 }).observe(el);
});

// A170 · Подменю бокового меню («Журнал»): раскрыто, когда посетитель внутри раздела;
// в остальных случаях — как он оставил в прошлый раз (по умолчанию свёрнуто).
Alpine.data('navTree', (key = 'tree', active = false) => {
    const k = 'banq.nav.' + key;
    let saved = null;
    try { saved = localStorage.getItem(k); } catch (e) {}
    return {
        open: active || saved === 'open',
        toggle() {
            this.open = !this.open;
            try { localStorage.setItem(k, this.open ? 'open' : 'closed'); } catch (e) {}
        },
    };
});

// A36 · Горизонтальная лента (чипы сортировки, вкладки): без системного скроллбара,
// затухание по краю, где есть что листать, стрелки на устройствах с мышью. Разметка — partials/hscroll.
Alpine.data('hscroll', () => ({
    start: false,
    end: false,
    init() {
        const t = this.$refs.track;
        this.update();
        new ResizeObserver(() => this.update()).observe(t);
        // активный чип — в видимую область
        const active = t.querySelector('.is-active');
        if (active && t.scrollWidth > t.clientWidth) t.scrollLeft = active.offsetLeft - t.clientWidth / 2 + active.offsetWidth / 2;
        // колесо мыши листает ленту по горизонтали
        t.addEventListener('wheel', (e) => {
            if (Math.abs(e.deltaY) <= Math.abs(e.deltaX) || t.scrollWidth <= t.clientWidth) return;
            const max = t.scrollWidth - t.clientWidth;
            if ((e.deltaY < 0 && t.scrollLeft <= 0) || (e.deltaY > 0 && t.scrollLeft >= max)) return;
            e.preventDefault();
            t.scrollLeft += e.deltaY;
        }, { passive: false });
    },
    update() {
        const t = this.$refs.track;
        this.start = t.scrollLeft > 2;
        this.end = t.scrollLeft + t.clientWidth < t.scrollWidth - 2;
    },
    by(dir) {
        const t = this.$refs.track;
        t.scrollBy({ left: dir * t.clientWidth * 0.7, behavior: reduced ? 'auto' : 'smooth' });
    },
}));

// A39 · Табличный редактор «как Excel» (/admin/exchange/grid/{entity})

// Калькулятор дохода по вкладу (простой/капитализация ежемесячно)
Alpine.data('calc', (rate = 16) => ({
    amount: 1_000_000,
    months: 12,
    rate,
    cap: true,
    get income() {
        const r = this.rate / 100;
        return this.cap
            ? this.amount * (Math.pow(1 + r / 12, this.months) - 1)
            : this.amount * r * (this.months / 12);
    },
    money(v) { return money(v); },
}));

// A14 · Доход по вкладу: по ГЭСВ (она уже учитывает капитализацию), иначе номинал с ежемесячной капитализацией.
// Та же формула — app/Services/Deposits/Income.php
export function depositIncome(amount, months, rate, effective = null, cap = true) {
    if (amount <= 0 || months <= 0) return 0;
    if (effective) return amount * (Math.pow(1 + effective / 100, months / 12) - 1);
    return cap ? amount * (Math.pow(1 + rate / 100 / 12, months) - 1) : amount * (rate / 100) * (months / 12);
}
// A21 · знак валюты страны — из <html data-currency>
// A36 · неразрывный пробел перед знаком валюты (как money_format() на сервере): «₸» не уезжает на новую строку
const money = (v) => Math.round(v).toLocaleString('ru-RU') + '\u00A0' + (document.documentElement.dataset.currency || '₸');
const parseMoney = (s) => +(String(s).replace(/\D/g, '')) || 0;

// A616 · Главная: срок вклада общий у «Лучшей ставки» и «Топа ставок»
Alpine.store('term', { m: null, set(m) { this.m = m; } });
Alpine.data('bestRate', (nums = {}, first = 0) => ({
    v: nums[first] || 0,
    raf: 0,
    init() {
        if (this.$store.term.m === null) this.$store.term.set(first);
        this.$watch('$store.term.m', (m) => this.roll(nums[m] || 0));
    },
    get text() { return this.v.toFixed(2).replace('.', ','); },
    roll(to) { // цифра перебегает к новой
        cancelAnimationFrame(this.raf);
        if (reduced) { this.v = to; return; }
        const from = this.v, t0 = performance.now();
        const step = (t) => {
            const k = Math.min(1, Math.max(0, (t - t0) / 600));
            this.v = from + (to - from) * (1 - (1 - k) ** 4);
            if (k < 1) this.raf = requestAnimationFrame(step);
        };
        this.raf = requestAnimationFrame(step);
    },
}));
const TERM_WORDS = { 0: 'год', 1: 'месяц', 3: '3 месяца', 6: 'полгода', 12: 'год', 24: '2 года', 36: '3 года' };
Alpine.data('topRates', (lists = {}, first = 0) => ({
    pick: 0,
    amount: 1_000_000,
    init() {
        if (this.$store.term.m === null) this.$store.term.set(first);
        this.$watch('$store.term.m', () => (this.pick = 0));
    },
    get months() { return this.$store.term.m || 12; },
    row() { const l = lists[this.$store.term.m ?? first] || []; return l[this.pick] || l[0] || { rate: 0, eff: null, bank: '', name: '', url: '#' }; },
    // Рядом стоит расчёт — щелчок по строке считает её доход, условия открывает кнопка под расчётом. На узком экране, с Ctrl/⌘ и без JS — ссылка на вклад
    choose(e, i) {
        if (!this.$root.querySelector('#calc') || window.innerWidth < 1100 || e.metaKey || e.ctrlKey || e.shiftKey) return;
        e.preventDefault();
        this.pick = i;
    },
    income() { const r = this.row(); return depositIncome(this.amount, this.months, r.rate, r.eff); },
    termWord() { return TERM_WORDS[this.$store.term.m ?? first] || this.months + ' мес.'; },
    caption() { const r = this.row(); return `${r.name}, ${r.bank}, на ${this.termWord()}`; },
    setAmount(e) { this.amount = Math.min(1e10, parseMoney(e.target.value)); e.target.value = money(this.amount); },
    fill() { return Math.max(0, Math.min(100, (this.amount - 1e5) / 99e3)); },
    money,
}));

// A14 · Список сравнения (до 4 вкладов) — в localStorage, общий для всех страниц.
// A33 · Фабрика: $store.compare — вклады, $store.cardCompare — карты (свой ключ и адрес сравнения).
const compareStore = (key, path, type = null, forms = ['вклад', 'вклада', 'вкладов']) => ({
    limit: 4,
    type,
    forms,
    items: (() => { try { return JSON.parse(localStorage.getItem(key)) || []; } catch { return []; } })(),
    has(id) { return this.items.some((i) => i.id === id); },
    toggle(item) {
        if (this.has(item.id)) this.items = this.items.filter((i) => i.id !== item.id);
        else if (this.items.length < this.limit) this.items = [...this.items, item];
        else { this.full = true; if (type) Alpine.store('compareAll')?.touch(type); setTimeout(() => (this.full = false), 2200); return; }
        this.save();
    },
    remove(id) { this.items = this.items.filter((i) => i.id !== id); this.save(); },
    clear() { this.items = []; this.save(); },
    set(items) { this.items = items.slice(0, this.limit); this.save(); },
    save() {
        try { localStorage.setItem(key, JSON.stringify(this.items)); } catch {}
        if (type && this.items.length) Alpine.store('compareAll')?.touch(type); // A53 · панель внизу показывает последний тронутый вид
    },
    url() { return path + '?ids=' + this.items.map((i) => i.id).join(','); },
    word(n) { const a = Math.abs(n) % 100, b = a % 10; return a > 10 && a < 20 ? forms[2] : b > 1 && b < 5 ? forms[1] : b === 1 ? forms[0] : forms[2]; },
    full: false,
});
// A53 · Универсальное сравнение: по хранилищу на вид продукта. Те же store/storageKey/path/forms — в App\Services\Compare\Types\*.
const COMPARE_TYPES = [
    ['deposits', 'compare', 'banq.compare', '/deposits/compare', ['вклад', 'вклада', 'вкладов']],
    ['cards', 'cardCompare', 'banq.cards.compare', '/cards/compare', ['карта', 'карты', 'карт']],
    ['packages', 'packageCompare', 'banq.packages.compare', '/compare/packages', ['пакет', 'пакета', 'пакетов']],
    ['loans', 'loanCompare', 'banq.loans.compare', '/compare/loans', ['кредит', 'кредита', 'кредитов']], // A86
    ['banks', 'bankCompare', 'banq.banks.compare', '/compare/banks', ['банк', 'банка', 'банков']],
    ['payment-systems', 'systemCompare', 'banq.systems.compare', '/compare/payment-systems', ['система', 'системы', 'систем']],
];
const LAST_KEY = 'banq.compare.last';
Alpine.store('compareAll', {
    last: (() => { try { return localStorage.getItem(LAST_KEY); } catch { return null; } })(),
    section: document.documentElement.dataset.compare || null, // вид раздела — задаёт layouts.app (<html data-compare>)
    // Сколько выбрано по всем видам — счётчик у «Сравнения» в шапке
    get count() { return COMPARE_TYPES.reduce((n, [, store]) => n + Alpine.store(store).items.length, 0); },
    of(type) { const t = COMPARE_TYPES.find(([k]) => k === type); return t ? Alpine.store(t[1]) : null; },
    touch(type) { this.last = type; try { localStorage.setItem(LAST_KEY, type); } catch {} },
    // Вид для панели внизу: последний тронутый (если в нём что-то есть) → вид раздела → первый непустой
    get current() {
        for (const t of [this.last, this.section]) { const s = t && this.of(t); if (s?.items.length) return s; }
        return COMPARE_TYPES.map(([k]) => this.of(k)).find((s) => s.items.length) || this.of(this.section || 'deposits');
    },
});
COMPARE_TYPES.forEach(([type, store, key, path, forms]) => Alpine.store(store, compareStore(key, path, type, forms)));

// A441 · «Добавить» на странице сравнения: поиск по виду продукта (/compare/{type}/pick), выбор — в список и та же страница с новым ids
// (фильтры страницы, например сумма и срок у вкладов, сохраняются). Без JS кнопка — ссылка в каталог.
Alpine.data('comparePick', (endpoint, store, ids = []) => ({
    open: false, q: '', items: [], loading: false, active: 0, ctrl: null,
    show() { this.open = true; this.load(); this.$nextTick(() => this.$refs.q?.focus()); },
    hide() { this.open = false; },
    async load() {
        this.ctrl?.abort();
        this.ctrl = new AbortController();
        this.loading = true;
        try {
            const url = endpoint + '?' + new URLSearchParams({ q: this.q.trim(), ids: ids.join(',') });
            const res = await fetch(url, { headers: { Accept: 'application/json' }, signal: this.ctrl.signal });
            this.items = (await res.json()).items || [];
            this.active = 0;
        } catch (e) { if (e.name !== 'AbortError') this.items = []; }
        this.loading = false;
    },
    move(d) { if (this.items.length) this.active = (this.active + d + this.items.length) % this.items.length; },
    choose(it = this.items[this.active]) {
        if (!it) return;
        const s = Alpine.store(store);
        if (s && !s.has(it.id)) s.toggle({ id: it.id, code: it.code, color: it.color, name: it.name });
        const url = new URL(window.location.href);
        url.searchParams.set('ids', [...ids, it.id].join(','));
        window.location.href = url.toString();
    },
}));

// A33 · x-tilt — объёмный наклон карты за курсором (+ блик через --mx/--my). Уважает reduced-motion и тач.
Alpine.directive('tilt', (el) => {
    if (reduced || !window.matchMedia('(hover: hover)').matches) return;
    const max = parseFloat(el.dataset.tilt || '10');
    el.addEventListener('pointermove', (e) => {
        const r = el.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width;
        const y = (e.clientY - r.top) / r.height;
        el.style.setProperty('--ry', `${(x - 0.5) * max}deg`);
        el.style.setProperty('--rx', `${(0.5 - y) * max}deg`);
        el.style.setProperty('--mx', `${x * 100}%`);
        el.style.setProperty('--my', `${y * 100}%`);
    });
    el.addEventListener('pointerleave', () => ['--rx', '--ry', '--mx', '--my'].forEach((p) => el.style.removeProperty(p)));
});

// A14 · Фильтры каталога: любое изменение → fetch частичного HTML (X-Partial) → подмена списка + URL.
// Без JS форма работает обычным GET-сабмитом. A33: общий для вкладов и карт — target (id списка) и skip (значения по умолчанию, их не пишем в URL).
const catalogFilters = (target, skip = {}) => ({
    loading: false,
    open: false,
    timer: null,
    ctrl: null,
    changed(delay = 0) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.load(), delay);
    },
    defaults() { return skip; },
    async load() {
        const form = this.$refs.form;
        const skip = this.defaults();
        const params = new URLSearchParams();
        for (const [k, v] of new FormData(form)) {
            const val = k === 'amount' ? String(parseMoney(v) || '') : v;
            if (val !== '' && skip[k] !== val) params.append(k, val);
        }
        const url = form.action + (params.toString() ? '?' + params : '');
        this.ctrl?.abort();
        this.ctrl = new AbortController();
        this.loading = true;
        try {
            const res = await fetch(url, { headers: { 'X-Partial': 'results' }, signal: this.ctrl.signal });
            document.getElementById(target).innerHTML = await res.text();
            history.replaceState(null, '', url);
            document.querySelectorAll(`#${target} [data-reveal]`).forEach((el) => el.classList.add('is-in'));
        } catch (e) {
            if (e.name !== 'AbortError') form.submit();
        } finally {
            this.loading = false;
        }
    },
    reset() {
        const form = this.$refs.form;
        form.querySelectorAll('input[type=checkbox]').forEach((i) => (i.checked = false));
        form.querySelectorAll('input[type=text], input[type=search]').forEach((i) => (i.value = ''));
        form.querySelectorAll('input[type=radio][data-default]').forEach((i) => (i.checked = true));
        form.querySelectorAll('select').forEach((s) => (s.selectedIndex = 0));
        this.changed();
    },
    money,
    parseMoney,
});
// A618 · Вклады: сумма и срок — крупно, у них есть значения по умолчанию (как в DepositFilters: год; миллион, а в валюте — 10 000).
Alpine.data('depositFilters', (o = {}) => {
    const sample = (cur) => (['USD', 'EUR', 'CNY', 'GBP', 'CHF'].includes(cur) ? 10_000 : 1_000_000);
    const signs = { KZT: '₸', RUB: '₽', USD: '$', EUR: '€', CNY: '¥', GBP: '£', UZS: 'сум' };
    const base = catalogFilters('deposit-results');
    return {
        ...base,
        term: String(o.term ?? '12'),
        amount: o.amount || 1_000_000,
        currency: o.base || 'KZT',
        touched: false,
        init() {
            this.currency = this.$refs.form.querySelector('[name=currency]:checked')?.value || this.currency;
            this.$refs.form.addEventListener('change', (e) => { // сменили валюту — и пример суммы другой
                if (e.target.name !== 'currency') return;
                this.currency = e.target.value;
                this.setAmount(sample(this.currency));
            }, true);
            let def = this.defaults().sort; // порядок «по умолчанию» следует за сроком: без срока доход не сравнить
            this.$watch('term', () => {
                const now = this.defaults().sort;
                if (this.$refs.sort.value === def || (now === 'effective' && this.$refs.sort.value === 'income')) this.$refs.sort.value = now;
                def = now;
            });
        },
        defaults() { return { currency: o.base, kind: 'standard', sort: this.term === 'all' || this.term === '' ? 'effective' : 'income', ...(o.preset ? { term: '12', amount: String(sample(this.currency)) } : {}) }; },
        changed(delay = 0) { this.touched = true; base.changed.call(this, delay); },
        setAmount(v) { this.amount = Math.min(1e12, parseMoney(v)); this.show(); },
        slide(v) { this.amount = v; this.show(); this.changed(220); },
        show() { const i = this.$refs.amount; i.value = this.amount ? this.amount.toLocaleString('ru-RU') : ''; i.style.width = Math.max(3, i.value.length * 0.6) + 'em'; },
        step() { return sample(this.currency) / 10; },
        fill() { return Math.max(0, Math.min(100, ((this.amount - this.step()) / (this.step() * 99)) * 100)); },
        sign() { return signs[this.currency] || this.currency; },
        termPhrase() { return 'на ' + ({ all: 'любой срок', '': 'любой срок', 3: '3 месяца', 6: 'полгода', 12: 'год', 24: '2 года' }[this.term] || this.term + ' мес.'); },
        reset() {
            base.reset.call(this);
            this.term = o.preset ? '12' : '';
            this.currency = o.base;
            this.$refs.sort.value = this.defaults().sort;
            this.setAmount(sample(this.currency));
            this.$nextTick(() => (this.touched = false));
        },
    };
});
// A33. A619 · «В карте важнее всего» — это порядок списка: от него зависит и число на картах
Alpine.data('cardFilters', (o = {}) => ({
    ...catalogFilters('card-results', { sort: 'score' }),
    sort: o.sort || 'score',
    focus(key) { this.sort = key; this.$refs.sort.value = key; this.changed(); },
}));
Alpine.data('loanFilters', () => catalogFilters('loan-results', { sort: 'score' })); // A84

// A84 · Калькулятор кредита: аннуитет / дифференцированный, переплата, график по годам.
// Формулы — те же, что App\Services\Loans\LoanMath (PHP), держать в согласии.
const loanSchedule = (amount, months, rate, method) => {
    const i = rate / 1200;
    const pay = i > 0 ? (amount * i) / (1 - (1 + i) ** -months) : amount / months;
    const body = amount / months;
    let balance = amount;
    const years = [];
    let first = 0, last = 0;
    for (let m = 1; m <= months; m++) {
        const interest = balance * i;
        const principal = Math.min(method === 'differentiated' ? body : pay - interest, balance);
        balance -= principal;
        const p = principal + interest;
        if (m === 1) first = p;
        last = p;
        const y = Math.floor((m - 1) / 12);
        years[y] ??= { year: y + 1, principal: 0, interest: 0, balance: 0 };
        years[y].principal += principal;
        years[y].interest += interest;
        years[y].balance = Math.max(0, balance);
    }
    const interest = years.reduce((s, y) => s + y.interest, 0);
    return { first, last, interest, total: amount + interest, years };
};
Alpine.data('loanCalc', (opts = {}) => ({
    amount: opts.amount || 1_000_000,
    months: opts.months || 36,
    rate: opts.rate || 0,
    method: opts.method || 'annuity',
    min: opts.min || 0,
    max: opts.max || 0,
    tmin: opts.tmin || 1,
    tmax: opts.tmax || 360,
    showAll: false,
    get calc() { return loanSchedule(Math.max(0, this.amount), Math.max(1, Math.round(this.months)), Math.max(0, +this.rate || 0), this.method); },
    get fits() { return (!this.min || this.amount >= this.min) && (!this.max || this.amount <= this.max) && this.months >= this.tmin && this.months <= this.tmax; },
    get share() { const c = this.calc; return c.total ? Math.round((c.interest / c.total) * 100) : 0; },
    years(n) { const y = Math.floor(n / 12), m = n % 12; const yw = (k) => (k % 10 === 1 && k % 100 !== 11 ? 'год' : [2, 3, 4].includes(k % 10) && ![12, 13, 14].includes(k % 100) ? 'года' : 'лет'); return (y ? y + ' ' + yw(y) : '') + (y && m ? ' ' : '') + (m ? m + ' мес.' : ''); },
    money,
    setAmount(e) { this.amount = parseMoney(e.target.value); },
}));

// A14 · Калькулятор на карточке вклада и в сравнении
Alpine.data('depositCalc', (opts = {}) => ({
    amount: opts.amount || 1_000_000,
    months: opts.months || 12,
    rate: opts.rate || 0,
    effective: opts.effective || null,
    income(rate = this.rate, effective = this.effective) { return depositIncome(this.amount, this.months, rate, effective); },
    money,
    setAmount(e) { this.amount = parseMoney(e.target.value); },
}));

// A620 · Сравнение вкладов: у каждого — ставки по срокам; на срок, которого у вклада нет, — «не открывают»
Alpine.data('depositCompare', (sets = [], o = {}) => ({
    amount: o.amount || 1_000_000,
    months: o.months || 12,
    at(k) { const s = sets[k]; return s?.terms?.[this.months] || s?.any || null; },
    sum(k) { const r = this.at(k); return r ? depositIncome(this.amount, this.months, r.rate, r.effective) : null; },
    sums() { return sets.map((_, k) => this.sum(k)).filter((v) => v !== null); },
    sumText(k) { const v = this.sum(k); return v === null ? 'не открывают' : '+' + money(v); },
    share(k) { const v = this.sum(k), max = Math.max(...this.sums(), 0); return v && max ? Math.round((v / max) * 100) : 0; },
    pct(k, key) { const v = this.at(k)?.[key]; return v == null ? '—' : v.toFixed(2).replace('.', ',') + '%'; },
    wins(k, key) {
        const val = (i) => (key === 'sum' ? this.sum(i) : this.at(i)?.[key] ?? null);
        const all = sets.map((_, i) => val(i)).filter((v) => v !== null), v = val(k);
        return v !== null && all.length > 1 && v === Math.max(...all) && Math.min(...all) < v;
    },
    gap() { const a = this.sums(); return a.length > 1 ? Math.max(...a) - Math.min(...a) : 0; },
    headline() { const n = this.sums().length; return n < 2 ? 'На этот срок сравнить нечего' : this.gap() < 1 ? 'Разницы в деньгах нет' : 'Разница ' + money(this.gap()); },
    winner() {
        if (this.sums().length < 2 || this.gap() < 1) return '';
        const k = sets.findIndex((_, i) => this.wins(i, 'sum'));
        return k < 0 ? '' : 'Больше приносит ' + sets[k].name;
    },
    money,
    setAmount(e) { this.amount = parseMoney(e.target.value); },
}));

// A24 · Админка: палитра поиска ⌘K. A70: сразу — разделы и быстрые действия (фильтр по подписи и ключевым словам
// без запроса к серверу), с 2 символов — ещё и записи всех доступных ресурсов с сервера.
const norm = (s) => (s || '').toLowerCase().replace(/ё/g, 'е');
Alpine.data('adminPalette', (endpoint, pages = [], actions = []) => ({
    open: false, q: '', found: [], active: 0, loading: false, ctrl: null, pages, actions,
    show() { this.open = true; this.$nextTick(() => this.$refs.q.focus()); },
    get local() {
        const q = norm(this.q.trim());
        const words = q.split(/\s+/).filter(Boolean);
        const hit = (it) => words.every((w) => norm(`${it.title} ${it.sub} ${it.keywords || ''}`).includes(w));
        const p = this.pages.filter(hit).map((it) => ({ ...it, type: 'Раздел' }));
        const a = this.actions.filter(hit).map((it) => ({ ...it, type: 'Действие' }));
        return q ? [...p.slice(0, 6), ...a.slice(0, 3)] : [...a, ...p.slice(0, 8)];
    },
    get items() { return [...this.local, ...this.found]; },
    async search() {
        this.active = 0;
        if (this.q.trim().length < 2) { this.found = []; return; }
        this.ctrl?.abort(); this.ctrl = new AbortController(); this.loading = true;
        try {
            const r = await fetch(`${endpoint}?q=${encodeURIComponent(this.q)}`, { headers: { Accept: 'application/json' }, signal: this.ctrl.signal });
            this.found = await r.json(); this.active = 0;
        } catch (e) { /* отменён — пришёл новый запрос */ } finally { this.loading = false; }
    },
    move(d) { const n = this.items.length; if (n) this.active = (this.active + d + n) % n; this.$nextTick(() => this.$root.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest' })); },
    go() { const it = this.items[this.active]; if (it) location.href = it.url; },
}));

// A272 · Поиск по сайту: окно из шапки (кнопка, ⌘K / Ctrl+K, «/»). Подсказки — /search/suggest,
// Enter без выбора — страница /search. Недавние запросы — в localStorage (может быть недоступен).
Alpine.data('sitePalette', (endpoint, page, icons = {}) => {
    const KEY = 'banq.search.recent';
    const read = () => { try { return JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { return []; } };
    return {
        open: false, q: '', res: null, active: -1, loading: false, ctrl: null, recent: read(), icons,
        show(q = null) {
            this.open = true; if (q !== null) { this.q = q; this.search(); }
            this.$nextTick(() => { this.$refs.q.focus(); this.$refs.q.select(); });
        },
        hide() { this.open = false; },
        hotkey(e) { // «/» — только когда фокус не в поле ввода
            const t = e.target; if (this.open || t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
            e.preventDefault(); this.show();
        },
        get flat() { return (this.res?.groups || []).flatMap((g) => g.items); },
        get pageUrl() { return `${page}?q=${encodeURIComponent(this.q.trim())}`; },
        async search() {
            const q = this.q.trim(); this.active = -1;
            if (q.length < 2) { this.res = null; this.ctrl?.abort(); this.loading = false; return; }
            this.ctrl?.abort(); this.ctrl = new AbortController(); this.loading = true;
            try {
                const r = await fetch(`${endpoint}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal: this.ctrl.signal });
                if (r.ok) { this.res = await r.json(); this.active = this.flat.length ? 0 : -1; }
                this.loading = false;
            } catch (e) { /* отменён — пришёл новый запрос */ }
        },
        idx(item) { return this.flat.indexOf(item); },
        move(d) {
            const n = this.flat.length; if (!n) return;
            this.active = (this.active + d + n) % n;
            this.$nextTick(() => this.$root.querySelector('.search-hit.is-active')?.scrollIntoView({ block: 'nearest' }));
        },
        remember(q = this.q) {
            q = q.trim(); if (q.length < 2) return;
            this.recent = [q, ...this.recent.filter((x) => x.toLowerCase() !== q.toLowerCase())].slice(0, 6);
            try { localStorage.setItem(KEY, JSON.stringify(this.recent)); } catch (e) { /* приватное окно */ }
        },
        forget() { this.recent = []; try { localStorage.removeItem(KEY); } catch (e) { /* ничего */ } },
        go(e) {
            const it = this.flat[this.active];
            const url = it ? it.url : (this.q.trim().length ? this.pageUrl : null);
            if (!url) return;
            this.remember();
            if (it?.external || e?.metaKey || e?.ctrlKey) window.open(url, '_blank', 'noopener'); else location.href = url;
        },
    };
});

// A70 · Админка: меню. A580: аккордеон — открыт один раздел (по умолчанию текущий); режим «только иконки» — одно подменю
// .admin-fly: открывается наведением с задержкой (мимолётный проход мышью не мигает), закрывается не сразу (успеть
// дойти до подменю), щелчком — закрепляется до щелчка мимо или Esc. Состояние режима — localStorage.
Alpine.data('adminNav', (current = null) => {
    const read = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } };
    const write = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* приватное окно */ } };
    const mq = window.matchMedia('(min-width: 1024px)');
    let tOpen = 0, tClose = 0;
    return {
        mobile: false,
        compact: read('banq.admin.compact', false),
        open: current,
        wide: mq.matches,
        flyKey: null,
        flyTop: 0,
        flyPinned: false,
        init() {
            mq.addEventListener('change', (e) => { this.wide = e.matches; this.mobile = false; this.closeFly(); });
            try { localStorage.removeItem('banq.admin.closed'); } catch (e) { /* старый ключ A70 */ }
            this.$watch('mobile', (v) => document.documentElement.classList.toggle('overflow-hidden', v));
        },
        get mini() { return this.compact && this.wide; },
        isOpen(g) { return this.open === g; },
        toggle(g, el) {
            if (!this.mini) { this.open = this.open === g ? null : g; return; }
            if (this.flyKey === g && this.flyPinned) { this.closeFly(); return; }
            this.show(g, el); this.flyPinned = true;
        },
        hover(g, el = null) {
            if (!this.mini) return;
            clearTimeout(tClose); clearTimeout(tOpen);
            if (this.flyKey === g) return;
            tOpen = setTimeout(() => { this.flyPinned = false; this.show(g, el); }, this.flyKey ? 60 : 90);
        },
        unhover() {
            clearTimeout(tOpen);
            if (!this.mini || this.flyPinned) return;
            clearTimeout(tClose); tClose = setTimeout(() => { this.flyKey = null; }, 220);
        },
        show(g, el) {
            this.flyKey = g;
            const head = el || document.querySelector(`.admin-group[data-group="${g}"] .admin-head`);
            if (!head) return;
            const top = head.getBoundingClientRect().top - 6;
            this.flyTop = top;
            this.$nextTick(() => { // по высоте самого подменю: не уходит за низ экрана
                const h = this.$refs.fly?.offsetHeight || 0;
                this.flyTop = Math.max(12, Math.min(top, window.innerHeight - h - 12));
            });
        },
        closeFly() { clearTimeout(tOpen); clearTimeout(tClose); this.flyKey = null; this.flyPinned = false; },
        toggleCompact() { this.compact = !this.compact; this.closeFly(); write('banq.admin.compact', this.compact); },
    };
});

// A332 · Уведомления админки: window.dispatchEvent(new CustomEvent('toast', { detail: { text } }))
Alpine.data('toaster', () => ({
    items: [],
    push(d) {
        const id = Date.now() + Math.random();
        this.items = [...this.items.slice(-3), { id, text: typeof d === 'string' ? d : d?.text ?? '' }];
        setTimeout(() => this.drop(id), 5200);
    },
    drop(id) { this.items = this.items.filter((t) => t.id !== id); },
}));

// A24 · Админка: выбор строк для массовых действий (+ «все по фильтру»)
// A334 · Карточка записи: отметка несохранённых правок, предупреждение при уходе, ⌘S/Ctrl+S, полоса разделов следит за прокруткой.
Alpine.data('recordForm', () => ({
    dirty: false, busy: false, leaving: false, cur: 0,
    init() {
        window.addEventListener('beforeunload', (e) => { if (this.dirty && !this.busy && !this.leaving) e.preventDefault(); });
        window.addEventListener('keydown', (e) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!this.busy) this.$el.requestSubmit(); }
        });
        const secs = [...this.$el.querySelectorAll('[data-sec]')];
        if (secs.length < 3 || !('IntersectionObserver' in window)) return;
        const seen = new Map();
        const io = new IntersectionObserver((list) => {
            list.forEach((en) => seen.set(+en.target.dataset.sec, en.isIntersecting));
            const first = secs.find((s) => seen.get(+s.dataset.sec));
            if (first) this.cur = +first.dataset.sec;
        }, { rootMargin: '-140px 0px -45% 0px' });
        secs.forEach((s) => io.observe(s));
    },
    touch(e) { if (e.target.name && e.target.name !== '_token') this.dirty = true; },
    go(i) {
        this.cur = i;
        document.getElementById('sec-' + i)?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    },
}));

Alpine.data('bulkSelect', (total = 0) => ({
    ids: [], all: false, total,
    get count() { return this.all ? this.total : this.ids.length; },
    toggleAll(e) {
        const boxes = [...this.$root.querySelectorAll('input[data-row]')];
        this.ids = e.target.checked ? boxes.map((b) => b.value) : [];
        if (!e.target.checked) this.all = false;
    },
    clear() { this.ids = []; this.all = false; },
    // A333 · щелчок по строке открывает запись; по флажку, ссылке, кнопке — нет. Выделенный текст — тоже нет.
    open(e) {
        if (e.target.closest('a, button, input, label, select, textarea') || String(getSelection())) return;
        const url = e.currentTarget.dataset.href;
        if (e.metaKey || e.ctrlKey) window.open(url, '_blank'); else location.href = url;
    },
    confirmRun(e) {
        const opt = e.target.querySelector('select[name=action]')?.selectedOptions[0];
        if (opt?.dataset.confirm && !window.confirm(opt.dataset.confirm)) e.preventDefault();
    },
}));

// A180 · Заполнить форму админки значениями { имя поля ввода: значение }: строка, bool — переключатель, массив — флажки name[].
// replace = false — только пустые поля. Возвращает число заполненных полей; заполненные коротко подсвечиваются.
function fillForm(form, values, replace) {
    const flash = (el) => {
        el.classList.remove('is-autofilled'); void el.offsetWidth; el.classList.add('is-autofilled');
        setTimeout(() => el.classList.remove('is-autofilled'), 2400);
    };
    let filled = 0;
    for (const [name, v] of Object.entries(values || {})) {
        if (Array.isArray(v)) {
            const boxes = form.querySelectorAll(`input[type=checkbox][name="${CSS.escape(name + '[]')}"]`);
            if (!boxes.length || (!replace && [...boxes].some((b) => b.checked))) continue;
            boxes.forEach((b) => { b.checked = v.includes(b.value); });
            filled++; flash(boxes[0].closest('.field') || boxes[0]);
            continue;
        }
        const el = [...form.querySelectorAll(`[name="${CSS.escape(name)}"]`)].find((e) => e.type !== 'hidden' && e.type !== 'file');
        if (!el) continue;
        if (el.type === 'checkbox') {
            if (!replace) continue;
            el.checked = !!v;
        } else {
            const val = v === null || v === undefined ? '' : String(v);
            if (!replace && (el.value.trim() !== '' || val === '')) continue;
            if (el.tagName === 'SELECT' && val !== '' && ![...el.options].some((o) => o.value === val)) continue;
            if (el.value === val) continue;
            el.value = val;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
        filled++; flash(el);
    }
    return filled;
}
const fieldsWord = (n) => (n % 10 === 1 && n % 100 !== 11 ? 'поле' : [2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100) ? 'поля' : 'полей');

// A180 · «Заполнить из справочника»: поиск по справочнику, выбор подставляет поля формы.
// replace = true (новая запись) — заменяет всё; иначе — только пустые поля.
Alpine.data('presetFill', (items = [], replace = true) => ({
    items, replace, q: '', open: false, active: 0, done: '', warn: false,
    get list() {
        const q = this.q.trim().toLowerCase();
        const found = q ? this.items.filter((it) => q.split(/\s+/).every((w) => it.search.includes(w))) : this.items;
        return [...found.filter((it) => !it.taken), ...found.filter((it) => it.taken)].slice(0, 60);
    },
    move(d) { this.open = true; const n = this.list.length; if (n) this.active = (this.active + d + n) % n; },
    choose(it) {
        const filled = fillForm(this.$root.closest('form'), it.values, this.replace);
        this.q = it.label; this.open = false; this.warn = it.taken;
        this.done = it.taken
            ? `«${it.label}» уже есть в базе. Подставлено ${filled} ${fieldsWord(filled)}, но сохранить вторую такую же запись не получится.`
            : filled ? `Подставлено ${filled} ${fieldsWord(filled)} из «${it.label}». Проверьте и сохраните.` : 'Все поля уже заполнены. Отметьте «заменить», чтобы перезаписать.';
    },
}));

// A182 · Кнопка под полем «заполнить по сайту / по названию / по БИН»: сервер ищет данные, заполняются только пустые поля.
Alpine.data('lookupFill', (url, inputId, id = null) => ({
    busy: false, msg: '', bad: false,
    async run() {
        const form = this.$root.closest('form');
        const value = (document.getElementById(inputId)?.value || '').trim();
        if (!value) { this.bad = true; this.msg = 'Сначала заполните поле.'; return; }
        this.busy = true; this.msg = 'Ищу…'; this.bad = false;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]')?.value || '' },
                body: JSON.stringify({ value, id, country_id: form.querySelector('[name=country_id]')?.value || null, website: form.querySelector('[name=website]')?.value || null }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || `ошибка ${res.status}`);
            // A241 · ссылку на картинку с чужого сайта заменяем скачанным к нам файлом; загруженный файл не трогаем
            for (const n of data.upgrade || []) {
                const el = form.querySelector(`[name="${CSS.escape(n)}"]:not([type=file]):not([type=hidden])`);
                if (el && data.values?.[n] && /^https?:\/\//i.test(el.value)) el.value = '';
            }
            const filled = fillForm(form, data.values, false);
            this.msg = `${data.message} ${filled ? `Заполнено пустых: ${filled} ${fieldsWord(filled)}.` : 'Пустых полей для этих данных нет — заполненные не трогал.'}`;
        } catch (e) {
            this.bad = true; this.msg = e.message.startsWith('Не получилось') ? e.message : `Не получилось: ${e.message}`;
        } finally { this.busy = false; }
    },
}));

// A188 · Предпросмотр адреса: пока поле «Адрес» пустое, подсказка в нём показывает, каким он станет из названия.
Alpine.data('slugPreview', (sources = [], map = {}) => ({
    preview: '',
    init() {
        const form = this.$el.closest('form');
        const els = sources.map((n) => form?.querySelector(`[name="${CSS.escape(n)}"]`)).filter(Boolean);
        const update = () => {
            const text = (els.map((e) => e.value.trim()).find(Boolean) || '').toLowerCase();
            const slug = [...text].map((c) => (c in map ? map[c] : c)).join('')
                .normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
            this.preview = slug ? `будет: ${slug}` : '';
        };
        els.forEach((e) => e.addEventListener('input', update));
        update();
    },
}));

// A303/A308 · Поиск предмета для таблиц админки: тот же ответ, что у связей публикаций (/admin/blog/lookup?type=)
const entityLookup = (url, type) => ({
    q: '', found: [], open: false, active: 0, busy: false,
    async search() {
        const q = this.q.trim();
        if (q.length < 2) { this.found = []; return; }
        this.busy = true;
        try {
            const u = new URL(url, location.href);
            u.searchParams.set('q', q);
            if (type) u.searchParams.set('type', type);
            const d = await (await fetch(u, { headers: { Accept: 'application/json' } })).json();
            this.found = (d.items || []).filter((i) => !this.allowed || this.allowed.includes(i.type));
            this.open = true; this.active = 0;
        } catch { this.found = []; }
        this.busy = false;
    },
    move(d) { const n = this.found.length; if (n) this.active = (this.active + d + n) % n; },
});

// A303 · Таблица баллов авторского рейтинга: итог и место считаются сразу (та же формула, что AuthorRating::score)
Alpine.data('ratingGrid', (rows = [], criteria = [], scale = 10, url = '', type = 'bank') => ({
    ...entityLookup(url, type),
    rows: rows.map((r) => ({ ...r, scores: { ...r.scores }, openNote: false })), criteria, scale, dirty: false,
    total(r) {
        let sum = 0, w = 0;
        for (const c of this.criteria) {
            const v = r.scores[c.key];
            if (v === '' || v === null || v === undefined || isNaN(parseFloat(v))) continue;
            sum += Math.min(this.scale, Math.max(0, parseFloat(v))) * c.weight; w += c.weight;
        }
        if (!w) return null;
        const d = this.scale >= 100 ? 1 : 10;
        return Math.round((sum / w) * d) / d;
    },
    place(r) {
        const t = this.total(r);
        if (t === null) return '—';
        return 1 + this.rows.filter((x) => (this.total(x) ?? -1) > t).length;
    },
    fmt(v) { return v === null ? '—' : String(v).replace('.', ','); },
    filled(r) { return this.criteria.filter((c) => r.scores[c.key] !== '' && r.scores[c.key] != null).length; },
    has(key) { return this.rows.some((r) => r.key === key); },
    add(it) {
        if (!it || this.has(it.key)) return;
        this.rows.push({ key: it.key, title: it.title, sub: it.sub || '', hidden: false, scores: {}, verdict: '', pros: '', cons: '', openNote: false });
        this.q = ''; this.found = []; this.open = false; this.dirty = true;
        this.$nextTick(() => this.$root.querySelector('tbody tr:last-of-type input[type=number]')?.focus());
    },
    remove(i) { this.rows.splice(i, 1); this.dirty = true; },
    sortByTotal() { this.rows.sort((a, b) => (this.total(b) ?? -1) - (this.total(a) ?? -1)); },
    // Стрелки ↑↓ — по колонке, как в таблице
    nav(e, i, j) {
        const next = this.$root.querySelector(`[data-cell="${i + (e.key === 'ArrowDown' ? 1 : -1)}-${j}"]`);
        if (next) { e.preventDefault(); next.focus(); next.select?.(); }
    },
}));

// A308 · Где есть плюшка: карты, пакеты, уровни, системы и банки с условиями
Alpine.data('perkLinks', (rows = [], url = '', allowed = []) => ({
    ...entityLookup(url, null), allowed,
    rows, dirty: false,
    has(key) { return this.rows.some((r) => r.key === key); },
    add(it) {
        if (!it || this.has(it.key)) return;
        this.rows.push({ key: it.key, label: it.label, title: it.title, sub: it.sub || '', terms: '', visits: '', unlimited: false });
        this.q = ''; this.found = []; this.open = false; this.dirty = true;
    },
    remove(i) { this.rows.splice(i, 1); this.dirty = true; },
}));

// A40 · Конвертер в карточке курсов: rates — курс за 1 единицу в нацвалюте
Alpine.data('fxConvert', (rates = {}, symbol = '₸') => ({
    rates, symbol, amount: 100, code: Object.keys(rates)[0] || 'USD', reverse: false,
    get result() {
        const r = this.rates[this.code] || 0;
        return this.reverse ? (r ? this.amount / r : 0) : this.amount * r;
    },
    parse(v) { return parseFloat(String(v).replace(/\s/g, '').replace(',', '.')) || 0; },
    fmt(v, d = 2) { return (+v).toLocaleString('ru-RU', { minimumFractionDigits: d, maximumFractionDigits: d }); },
}));

// A28 · Избранное: переключение без перезагрузки (FavoriteController отвечает JSON), без JS — обычная форма
Alpine.data('favorite', (on = false) => ({
    on,
    busy: false,
    async toggle(form) {
        if (this.busy) return;
        this.busy = true;
        this.on = !this.on; // оптимистично
        try {
            const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) throw new Error(res.status);
            this.on = (await res.json()).on;
        } catch {
            this.on = !this.on;
            form.submit();
        } finally {
            this.busy = false;
        }
    },
}));

window.Alpine = Alpine;
registerBlog(Alpine); // A37 · журнал
registerAds(); // A51
// A52 · лайтбокс и слайдеры галерей — отдельным чанком, только где есть картинки статьи
// A217 · видео YouTube подгружается только по нажатию на заглушку
document.addEventListener('click', (e) => {
    const b = e.target.closest('.yt-facade');
    if (!b || !/^[\w-]{6,20}$/.test(b.dataset.yt || '')) return;
    const f = document.createElement('iframe');
    f.src = `https://www.youtube-nocookie.com/embed/${b.dataset.yt}?autoplay=1`;
    f.title = 'Видео YouTube';
    f.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    f.allowFullscreen = true;
    f.referrerPolicy = 'strict-origin-when-cross-origin';
    b.parentElement.querySelector('.yt-link')?.remove();
    b.replaceWith(f);
});
// A614 · рисунки линиями (обложки, гравировка ставок) — тоже отдельным чанком
if (document.querySelector('[data-lines]')) import('./lines.js').then((m) => m.default());
if (document.querySelector('[data-lightbox]')) import('./lightbox.js').then((m) => m.default());
// A37 · Редактор публикаций (Tiptap) — отдельный чанк, грузится только на странице редактора, до запуска Alpine
// A551 · табличный редактор админки (A39) — тоже отдельный чанк: витрине не нужны его 53 КБ
const chunks = [];
if (document.querySelector('[data-post-editor]')) chunks.push(import('./editor.js').then((m) => m.default(Alpine)));
if (document.querySelector('[x-data^="sheet("]')) chunks.push(import('./sheet.js').then((m) => Alpine.data('sheet', m.sheet)));
if (chunks.length) Promise.allSettled(chunks).finally(() => Alpine.start());
else Alpine.start();

// Появление блоков
// A286: порог — заход блока в экран, а не доля его площади. С threshold 0.12 лист статьи выше 8 экранов не набирал 12%
// на телефоне и оставался прозрачным (opacity 0) — текст проявлялся с опозданием или не проявлялся вовсе.
const io = new IntersectionObserver((entries) => entries.forEach((e) => {
    if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
}), { threshold: 0, rootMargin: '0px 0px -8% 0px' });
document.querySelectorAll('[data-reveal]').forEach((el) => io.observe(el));

// Подсветка граней за курсором (v1, на карточках .glow-edge)
document.addEventListener('pointermove', (e) => {
    const card = e.target.closest?.('.glow-edge');
    if (!card) return;
    const r = card.getBoundingClientRect();
    card.style.setProperty('--mx', `${e.clientX - r.left}px`);
    card.style.setProperty('--my', `${e.clientY - r.top}px`);
});
