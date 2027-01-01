// A614 · Рисунки линиями — фактура знака TA: ровные полосы, которые толстеют там, где предмет. Плоско: без градиентов, бликов и объёма.
// Разметка: <canvas data-lines="five"> (силуэт из line-masks.js) или data-lines="t:19,5%" (любой короткий текст гравируется так же).
// data-s — шаг полос в px, data-z — размер рисунка относительно меньшей стороны, data-x / data-y — центр (0…1). Цвет — currentColor.
// Сменили data-lines — рисунок перетекает в новый (слежение через MutationObserver), новые холсты подхватываются сами.
// Свой чанк: грузится только на страницах, где есть [data-lines] (см. app.js). prefers-reduced-motion — без перетекания.
import MASKS from './line-masks';

const N = 64;
const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const empty = new Float32Array(N * N);
const cache = new Map([['none', empty]]);

// Серии «число, байт» → 4096 уровней 0…1
function unpack(src) {
    const raw = atob(src[0] === '!' ? src.slice(1) : src);
    const out = new Float32Array(N * N);
    let p = 0;
    const put = (b) => { out[p++] = (b >> 4) / 15; out[p++] = (b & 15) / 15; };
    if (src[0] === '!') for (let i = 0; i < raw.length; i++) put(raw.charCodeAt(i));
    else for (let i = 0; i < raw.length; i += 2) for (let n = raw.charCodeAt(i); n > 0; n--) put(raw.charCodeAt(i + 1));
    return out;
}

// Силуэт из текста: рисуем шрифтом сайта и снимаем уровни 4×4. ratio — во сколько раз рисунок шире квадрата (длинные числа).
function engrave(text) {
    const out = new Float32Array(N * N);
    const c = document.createElement('canvas');
    c.width = c.height = N * 4;
    const x = c.getContext('2d', { willReadFrequently: true });
    if (!x) return out;
    const font = (px) => `800 ${px}px Onest, ui-sans-serif, system-ui, sans-serif`;
    x.textAlign = 'center';
    x.textBaseline = 'middle';
    x.font = font(200);
    x.font = font(Math.min(200, (200 * 244) / Math.max(1, x.measureText(text).width)));
    x.fillText(text, N * 2, N * 2 + 8);
    const d = x.getImageData(0, 0, N * 4, N * 4).data;
    for (let j = 0; j < N; j++) for (let i = 0; i < N; i++) {
        let s = 0;
        for (let v = 0; v < 4; v++) for (let u = 0; u < 4; u++) s += d[((j * 4 + v) * N * 4 + i * 4 + u) * 4 + 3];
        out[j * N + i] = s / 4080;
    }
    return out;
}

function mask(key) {
    if (!cache.has(key)) cache.set(key, key.startsWith('t:') ? engrave(key.slice(2)) : MASKS[key] ? unpack(MASKS[key]) : empty);
    return cache.get(key);
}

const at = (a, i, j) => (i < 0 || j < 0 || i >= N || j >= N ? 0 : a[j * N + i]);
function sample(a, u, v) {
    const i = Math.floor(u), j = Math.floor(v), f = u - i, g = v - j;
    return (at(a, i, j) * (1 - f) + at(a, i + 1, j) * f) * (1 - g) + (at(a, i, j + 1) * (1 - f) + at(a, i + 1, j + 1) * f) * g;
}

class Lines {
    constructor(cv) {
        this.cv = cv;
        this.x = cv.getContext('2d');
        this.key = cv.dataset.lines || 'none';
        this.from = empty;
        this.to = mask(this.key);
        this.p = 1;
        this.w = this.h = 0;
        this.ready = false;
        this.ro = new ResizeObserver(() => this.size());
        this.ro.observe(cv);
    }

    opt(k, def) { const v = parseFloat(this.cv.dataset[k]); return Number.isFinite(v) ? v : def; }

    // Первый заход на экран: предмет проступает из ровных полос
    enter() {
        if (this.ready) return;
        this.ready = true;
        this.from = empty;
        this.run(1000);
    }

    set(key) {
        if (key === this.key) return;
        if (this.p < 1) { // перебили на полпути — начинаем с того, что видно
            const e = this.p, mid = new Float32Array(N * N);
            for (let k = 0; k < mid.length; k++) mid[k] = this.from[k] * (1 - e) + this.to[k] * e;
            this.from = mid;
        } else this.from = this.to;
        this.key = key;
        this.to = mask(key);
        if (this.ready) this.run(750);
        else this.draw();
    }

    run(ms) {
        cancelAnimationFrame(this.raf);
        if (calm || !this.w) { this.p = 1; this.draw(); return; }
        this.p = 0;
        const t0 = performance.now();
        const step = (t) => {
            this.p = Math.min(1, Math.max(0, (t - t0) / ms));
            this.draw();
            if (this.p < 1) this.raf = requestAnimationFrame(step);
        };
        this.raf = requestAnimationFrame(step);
    }

    size() {
        const w = this.cv.clientWidth, h = this.cv.clientHeight;
        if (!w || !h) return;
        const d = Math.min(2, window.devicePixelRatio || 1);
        if (w === this.w && h === this.h && this.cv.width === Math.round(w * d)) return;
        this.w = w; this.h = h; this.d = d;
        this.cv.width = Math.round(w * d);
        this.cv.height = Math.round(h * d);
        this.draw();
    }

    draw() {
        const { x, w, h } = this;
        if (!x || !w) return;
        const s = Math.min(this.opt('s', 9), Math.max(2.5, h / 13)), q = Math.min(w, h) * this.opt('z', 0.86), cx = w * this.opt('x', 0.5), cy = h * this.opt('y', 0.5), base = this.opt('b', 0.07);
        const done = this.p >= 1, a = this.from, b = this.to, blank = !this.ready && !calm;
        const level = (px, py) => {
            const u = ((px - cx) / q + 0.5) * N - 0.5, v = ((py - cy) / q + 0.5) * N - 0.5;
            if (blank || u <= -1 || v <= -1 || u >= N || v >= N) return base;
            if (done) return base + (1 - base) * sample(b, u, v);
            let e = Math.max(0, Math.min(1, this.p * 1.7 - 0.7 * ((px / w) * 0.7 + (py / h) * 0.3))); // волна слева направо
            e = e * e * (3 - 2 * e);
            return base + (1 - base) * (sample(a, u, v) * (1 - e) + sample(b, u, v) * e);
        };
        x.setTransform(this.d, 0, 0, this.d, 0, 0);
        x.clearRect(0, 0, w, h);
        x.fillStyle = getComputedStyle(this.cv).color;
        x.beginPath();
        const step = w > 700 ? 5 : w < 120 ? 2 : 4;
        for (let y = s / 2; y < h + s / 2; y += s) {
            const row = [];
            for (let px = 0; px <= w + step; px += step) row.push(level(px, y) * s * 0.46);
            x.moveTo(0, y - row[0]);
            for (let k = 1; k < row.length; k++) x.lineTo(k * step, y - row[k]);
            for (let k = row.length - 1; k >= 0; k--) x.lineTo(k * step, y + row[k]);
            x.closePath();
        }
        x.fill();
    }

    stop() { cancelAnimationFrame(this.raf); this.ro.disconnect(); }
}

export default function start() {
    const live = new Map();
    const io = new IntersectionObserver((list) => list.forEach((e) => {
        if (!e.isIntersecting) return;
        live.get(e.target)?.enter();
        io.unobserve(e.target);
    }), { rootMargin: '0px 0px -6% 0px' });
    const add = (cv) => {
        if (live.has(cv)) return;
        const l = new Lines(cv);
        live.set(cv, l);
        io.observe(cv);
    };
    const scan = (root) => {
        if (root.matches?.('canvas[data-lines]')) add(root);
        root.querySelectorAll?.('canvas[data-lines]').forEach(add);
    };
    const begin = () => {
        scan(document);
        new MutationObserver((list) => {
            let gone = false;
            for (const m of list) {
                if (m.type === 'attributes') {
                    const l = live.get(m.target);
                    if (l) { m.attributeName === 'data-lines' ? l.set(m.target.dataset.lines || 'none') : l.draw(); } else scan(m.target);
                } else {
                    m.addedNodes.forEach((n) => n.nodeType === 1 && scan(n));
                    gone ||= m.removedNodes.length > 0;
                }
            }
            if (gone) for (const [cv, l] of live) if (!cv.isConnected) { l.stop(); io.unobserve(cv); live.delete(cv); }
        }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-lines'] });
        // тема сменилась — у рисунка в цвете текста другой цвет
        new MutationObserver(() => live.forEach((l) => l.draw())).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    };
    // Гравировка текста меряется шрифтом сайта: ждём его (но не дольше секунды), иначе цифры снимутся с системного
    const font = document.fonts?.load ? document.fonts.load('800 100px Onest', '0%₸A').catch(() => {}) : Promise.resolve();
    Promise.race([font, new Promise((r) => setTimeout(r, 1000))]).then(begin);
}
