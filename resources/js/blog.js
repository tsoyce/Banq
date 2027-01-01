// A37 · Журнал на витрине: «Показать ещё», реакции со «всплеском», поделиться/скопировать, прогресс чтения, оглавление.
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;

// A601 · гостю — окно входа TSOY ID поверх страницы (sso.js); своя форма входа или скрипт не загрузился — переход
const signIn = (url) => {
    if (window.ssoLogin && new URL(url, location.href).pathname === '/sso/login') window.ssoLogin(url);
    else location.href = url;
};

async function copyToClipboard(text) {
    try { await navigator.clipboard.writeText(text); return true; } catch {}
    const t = Object.assign(document.createElement('textarea'), { value: text });
    t.style.cssText = 'position:fixed;opacity:0';
    document.body.append(t); t.select();
    const ok = document.execCommand('copy'); t.remove();
    return ok;
}

export default function registerBlog(Alpine) {
    // A59 · Ширина текста статьи: обычная / широкая / во весь экран (выбор читателя — localStorage banq.read)
    const wrap = document.querySelector('.post-wrap[data-width]');
    Alpine.store('readWidth', {
        value: wrap?.dataset.width || 'standard',
        set(v) {
            this.value = v;
            if (!wrap) return;
            const top = wrap.getBoundingClientRect().top;
            wrap.dataset.width = v;
            document.documentElement.dataset.read = v;
            try { if (v === wrap.dataset.default) localStorage.removeItem('banq.read'); else localStorage.setItem('banq.read', v); } catch {}
            window.scrollBy(0, wrap.getBoundingClientRect().top - top); // текст не уезжает из-под глаз
            tableTools();
        },
    });
    tableTools();

    // «Показать ещё»: следующая страница ленты частичным HTML (X-Partial: posts), URL — без перезагрузки
    Alpine.data('loadMore', (next) => ({
        next, loading: false,
        async more() {
            if (!this.next || this.loading) return;
            this.loading = true;
            try {
                const r = await fetch(this.next, { headers: { 'X-Partial': 'posts', 'X-Requested-With': 'XMLHttpRequest' } });
                const html = await r.text();
                this.$refs.grid.insertAdjacentHTML('beforeend', html);
                this.$refs.grid.querySelectorAll('[data-reveal]:not(.is-in)').forEach((el) => requestAnimationFrame(() => el.classList.add('is-in')));
                const url = new URL(this.next, location.href);
                history.replaceState(null, '', url);
                if (r.headers.get('X-Has-More') === '1') {
                    url.searchParams.set('page', (+url.searchParams.get('page') || 1) + 1);
                    this.next = url.toString();
                } else this.next = null;
            } catch { location.href = this.next; }
            this.loading = false;
        },
    }));

    // Копировать произвольный текст (ссылка RSS и т.п.)
    Alpine.data('copyText', (text) => ({
        done: false,
        async copy() { if (await copyToClipboard(text)) { this.done = true; setTimeout(() => (this.done = false), 1800); } },
    }));

    // Поделиться: системное меню, если есть; копирование ссылки с подтверждением
    Alpine.data('share', (url, title) => ({
        done: false,
        native: typeof navigator.share === 'function' && matchMedia('(pointer: coarse)').matches,
        open() { navigator.share({ url, title }).catch(() => {}); },
        async copy() { if (await copyToClipboard(url)) { this.done = true; setTimeout(() => (this.done = false), 1800); } },
    }));

    // Реакции: общее состояние для всех копий блока на странице
    const post = window.banqPost;
    if (post) {
        Alpine.store('post', {
            counts: post.counts, mine: post.mine, busy: false,
            async toggle(kind, el) {
                if (!post.auth) { signIn(post.login); return; }
                if (this.busy) return;
                const on = !this.mine.includes(kind);
                // оптимистично: сразу меняем и «взрываем»
                this.mine = on ? [...this.mine, kind] : this.mine.filter((k) => k !== kind);
                this.counts = { ...this.counts, [kind]: Math.max(0, (this.counts[kind] || 0) + (on ? 1 : -1)) };
                if (on) burst(el);
                this.busy = true;
                try {
                    const r = await fetch(post.react, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ kind }) });
                    if (!r.ok) throw new Error();
                    const d = await r.json();
                    this.counts = d.counts;
                    this.mine = d.on ? [...new Set([...this.mine, kind])] : this.mine.filter((k) => k !== kind);
                } catch {
                    this.mine = on ? this.mine.filter((k) => k !== kind) : [...this.mine, kind];
                    this.counts = { ...this.counts, [kind]: Math.max(0, (this.counts[kind] || 0) + (on ? -1 : 1)) };
                }
                this.busy = false;
            },
        });
    }

    function burst(el) {
        el.classList.remove('is-pop'); void el.offsetWidth; el.classList.add('is-pop');
        if (reduced) return;
        const emoji = el.querySelector('.reaction-emoji')?.textContent || '✦';
        for (let i = 0; i < 8; i++) {
            const s = document.createElement('span');
            const a = (Math.PI * 2 * i) / 8 + Math.random() * 0.5;
            const d = 26 + Math.random() * 22;
            s.className = 'burst';
            s.textContent = i % 2 ? '✦' : emoji;
            s.style.setProperty('--x', `${Math.cos(a) * d}px`);
            s.style.setProperty('--y', `${Math.sin(a) * d - 10}px`);
            s.style.setProperty('--r', `${(Math.random() - 0.5) * 90}deg`);
            if (i % 2) s.style.color = getComputedStyle(document.documentElement).getPropertyValue('--brand-1');
            el.append(s);
            setTimeout(() => s.remove(), 800);
        }
    }

    // Прогресс чтения статьи (по телу публикации)
    Alpine.data('readProgress', () => ({
        p: 0,
        init() {
            const body = document.getElementById('post-body');
            if (!body) return;
            // A282: не чаще кадра и только при заметной разнице — раньше каждое событие прокрутки пересчитывало стили
            let queued = false;
            const update = () => {
                queued = false;
                const r = body.getBoundingClientRect();
                const total = r.height - window.innerHeight * 0.6;
                const p = Math.min(1, Math.max(0, -r.top / Math.max(1, total))).toFixed(3);
                if (p !== this.p) this.p = p;
            };
            const queue = () => { if (!queued) { queued = true; requestAnimationFrame(update); } };
            addEventListener('scroll', queue, { passive: true });
            addEventListener('resize', queue);
            update();
        },
    }));

    // Оглавление: подсветка раздела, который сейчас читают
    Alpine.data('tocSpy', () => ({
        active: null,
        n: 0, // A620 · какой заголовок верхнего уровня читают: его номер рисуется линиями над содержанием
        init() {
            const tops = [...document.querySelectorAll('#post-body h2[id]')].map((h) => h.id);
            const heads = [...document.querySelectorAll('#post-body h2[id], #post-body h3[id]')];
            if (!heads.length) return;
            let queued = false; // A282: раз в кадр
            const update = () => {
                queued = false;
                let cur = heads[0].id;
                for (const h of heads) if (h.getBoundingClientRect().top < 140) cur = h.id;
                if (cur !== this.active) {
                    this.active = cur;
                    let top = -1;
                    for (const h of heads) { if (tops.includes(h.id)) top = tops.indexOf(h.id); if (h.id === cur) break; }
                    this.n = heads[0].getBoundingClientRect().top < 140 ? top + 1 : 0;
                } else if (this.n && cur === heads[0].id && heads[0].getBoundingClientRect().top >= 140) this.n = 0;
                else if (!this.n && heads[0].getBoundingClientRect().top < 140) this.n = Math.max(1, tops.indexOf(cur) + 1);
            };
            addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(update); } }, { passive: true });
            update();
        },
    }));
}

// A59 · Широкие таблицы: кнопка «Развернуть» — таблица на весь экран в отдельном окне (клон, исходная не трогается).
function tableTools() {
    document.querySelectorAll('.prose-banq .prose-table, .prose-banq .tableWrapper').forEach((box) => {
        const table = box.querySelector('table');
        if (!table) return;
        const cols = Math.max(0, ...[...table.rows].map((r) => r.cells.length));
        const wide = cols >= 4 || table.scrollWidth > box.clientWidth + 4;
        let btn = box.previousElementSibling?.classList.contains('table-tools') ? box.previousElementSibling : null;
        if (!wide) { btn?.remove(); return; }
        if (btn) return;
        btn = document.createElement('div');
        btn.className = 'table-tools';
        btn.innerHTML = '<button type="button"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>Развернуть таблицу</button>';
        btn.querySelector('button').addEventListener('click', () => openTable(table));
        box.before(btn);
    });
}

function openTable(table) {
    const dlg = document.createElement('dialog');
    dlg.className = 'table-dialog';
    dlg.innerHTML = '<div class="table-dialog-bar"><b>Таблица</b><span class="faint text-sm">Esc — закрыть</span><button type="button" class="btn btn-ghost !p-2.5" aria-label="Закрыть"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg></button></div><div class="table-dialog-body prose-banq"><div class="prose-table"></div></div>';
    dlg.querySelector('.prose-table').append(table.cloneNode(true));
    let prev = table.closest('figure, .prose-table')?.previousElementSibling;
    while (prev && (prev.classList.contains('table-tools') || prev.tagName === 'P')) prev = prev.previousElementSibling;
    if (prev && /^H[2-4]$/.test(prev.tagName)) dlg.querySelector('b').textContent = prev.textContent.replace('#', '').trim();
    dlg.querySelector('button').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('close', () => dlg.remove());
    document.body.append(dlg);
    dlg.showModal();
}
