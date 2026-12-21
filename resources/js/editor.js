// A37 · Редактор публикаций на Tiptap (ProseMirror): заголовки, списки, цитаты, код, ссылки, выделение маркером,
// картинки (кнопка, перетаскивание, вставка из буфера → /admin/blog/upload), таблицы, врезки <aside data-tone>,
// живые вставки продуктов <div data-embed data-slug> (превью — /admin/blog/embed), черновик в localStorage,
// Ctrl+S — сохранить, счётчики слов и времени чтения. HTML уходит в скрытое поле body, на сервере чистится HtmlSanitizer.
// A575 · Переработка: меню «/» и кнопка «+» на пустой строке, панель у выделения, панели таблицы и картинки над блоком,
// ссылки с поиском по сайту и якорям статьи, ширина колонок перетаскиванием, выравнивание ячеек, вставка YouTube.
import { Editor, Extension, Node, mergeAttributes } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import Placeholder from '@tiptap/extension-placeholder';
import CharacterCount from '@tiptap/extension-character-count';
import Highlight from '@tiptap/extension-highlight';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import { NodeSelection, TextSelection } from '@tiptap/pm/state';
import { CellSelection, TableMap } from '@tiptap/pm/tables';

const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;

// Врезка: <aside data-tone="info|tip|warn|money">…</aside>
const Callout = Node.create({
    name: 'callout',
    group: 'block',
    content: 'block+',
    defining: true,
    addAttributes() {
        return { tone: { default: 'info', parseHTML: (el) => el.getAttribute('data-tone') || 'info', renderHTML: (a) => ({ 'data-tone': a.tone }) } };
    },
    parseHTML() { return [{ tag: 'aside' }]; },
    renderHTML({ HTMLAttributes }) { return ['aside', mergeAttributes(HTMLAttributes), 0]; },
    addCommands() {
        return {
            setCallout: (tone) => ({ commands, editor }) => editor.isActive('callout')
                ? commands.updateAttributes('callout', { tone })
                : commands.wrapIn(this.name, { tone }),
            unsetCallout: () => ({ commands }) => commands.lift(this.name),
        };
    },
});

// Вставка продукта: атом, на сайте рисуется живой карточкой (App\Support\Blog\PostRenderer)
const Embed = (previewUrl) => Node.create({
    name: 'embed',
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,
    addAttributes() {
        return {
            type: { default: null, parseHTML: (el) => el.getAttribute('data-embed'), renderHTML: (a) => ({ 'data-embed': a.type }) },
            slug: { default: null, parseHTML: (el) => el.getAttribute('data-slug'), renderHTML: (a) => ({ 'data-slug': a.slug }) },
        };
    },
    parseHTML() { return [{ tag: 'div[data-embed]' }]; },
    renderHTML({ HTMLAttributes }) { return ['div', HTMLAttributes]; },
    addNodeView() {
        return ({ node }) => {
            const dom = document.createElement('div');
            dom.className = 'ed-embed';
            const tag = `<span class="ed-embed-tag">${node.attrs.type === 'youtube' ? 'видео' : 'живая карточка'}</span>`;
            dom.innerHTML = tag + '<div class="embed-missing">Загружаю превью…</div>';
            fetch(`${previewUrl}?type=${encodeURIComponent(node.attrs.type)}&slug=${encodeURIComponent(node.attrs.slug)}`)
                .then((r) => r.text())
                .then((html) => { dom.innerHTML = tag + html; });
            return { dom };
        };
    },
});

// A52 · Галереи и картинки с подписью ────────────────────────────────────────
const LAYOUTS = [['grid', 'Авто'], ['grid-2', '2 колонки'], ['grid-3', '3 колонки'], ['masonry', 'Мозаика'], ['slider', 'Слайдер']];
const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
const figImg = (fig) => fig.querySelector(':scope > img, :scope > a > img');
const galleryItems = (el) => [...el.querySelectorAll(':scope > figure, :scope > ul > li > figure, :scope > ol > li > figure, :scope > .gallery-track > figure')]
    .filter(figImg)
    .map((f) => ({ src: figImg(f).getAttribute('src'), alt: figImg(f).getAttribute('alt') || '', caption: f.querySelector(':scope > figcaption')?.textContent.trim() || '' }));
const isGallery = (el) => el.hasAttribute('data-gallery') || galleryItems(el).length >= 2;
// Изменить атрибуты узла из NodeView (позиция узла может смениться — берём её в момент правки)
const patchNode = (editor, getPos, attrs) => editor.chain().command(({ tr }) => {
    const pos = getPos();
    if (typeof pos !== 'number') return false;
    tr.setNodeMarkup(pos, undefined, { ...tr.doc.nodeAt(pos).attrs, ...attrs });
    return true;
}).run();
const typing = (dom) => dom.contains(document.activeElement) && document.activeElement.matches('input, textarea');

// <figure data-gallery="…"><figure><img><figcaption?></figure>…<figcaption?></figure> — атом с картинками в атрибутах
const Gallery = (upload) => Node.create({
    name: 'gallery',
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,
    addAttributes() {
        return {
            layout: { default: 'grid', parseHTML: (el) => el.getAttribute('data-gallery') || 'grid', rendered: false },
            images: { default: [], parseHTML: galleryItems, rendered: false },
            caption: { default: '', parseHTML: (el) => el.querySelector(':scope > figcaption')?.textContent.trim() || '', rendered: false },
        };
    },
    parseHTML() { return [{ tag: 'figure', priority: 70, getAttrs: (el) => (isGallery(el) ? null : false) }]; },
    renderHTML({ node }) {
        const { layout, images, caption } = node.attrs;
        return ['figure', { 'data-gallery': layout },
            ...images.map((i) => ['figure', {}, ['img', { src: i.src, alt: i.alt || '' }], ...(i.caption ? [['figcaption', {}, i.caption]] : [])]),
            ...(caption ? [['figcaption', {}, caption]] : [])];
    },
    addNodeView() {
        return ({ node, editor, getPos }) => {
            let current = node;
            const dom = document.createElement('div');
            dom.className = 'ed-gallery';
            dom.contentEditable = 'false';
            const set = (attrs) => patchNode(editor, getPos, attrs);
            const images = () => current.attrs.images.map((i) => ({ ...i }));
            const draw = () => {
                const { layout, images: list, caption } = current.attrs;
                dom.dataset.layout = layout;
                dom.innerHTML = `
                    <div class="ed-gallery-bar">
                        <span class="ed-gallery-tag">Галерея · ${list.length}</span>
                        <span class="ed-gallery-layouts" role="radiogroup" aria-label="Вид галереи">${LAYOUTS.map(([v, t]) => `<button type="button" role="radio" aria-checked="${v === layout}" class="${v === layout ? 'is-on' : ''}" data-layout="${v}">${t}</button>`).join('')}</span>
                        <label class="ed-gallery-add">+ Картинки<input type="file" accept="image/*" multiple hidden></label>
                    </div>
                    <div class="ed-gallery-grid">${list.map((i, n) => `
                        <div class="ed-gi" data-i="${n}">
                            <img src="${esc(i.src)}" alt="${esc(i.alt)}" draggable="false">
                            <span class="ed-gi-tools">
                                <button type="button" data-move="-1" title="Левее" aria-label="Левее"${n === 0 ? ' disabled' : ''}>←</button>
                                <button type="button" data-move="1" title="Правее" aria-label="Правее"${n === list.length - 1 ? ' disabled' : ''}>→</button>
                                <button type="button" data-remove title="Убрать из галереи" aria-label="Убрать">✕</button>
                            </span>
                            <input type="text" data-cap value="${esc(i.caption)}" placeholder="Подпись" maxlength="300">
                        </div>`).join('')}</div>
                    <input type="text" class="ed-gallery-cap" data-gcap value="${esc(caption)}" placeholder="Подпись ко всей галерее (необязательно)" maxlength="300">`;
            };
            dom.addEventListener('click', (e) => {
                const b = e.target.closest('button');
                if (!b) return;
                e.preventDefault();
                if (b.dataset.layout) return set({ layout: b.dataset.layout });
                const n = +b.closest('.ed-gi')?.dataset.i;
                const list = images();
                if (b.hasAttribute('data-remove')) {
                    list.splice(n, 1);
                    if (!list.length) return editor.chain().focus().setNodeSelection(getPos()).deleteSelection().run();
                    return set({ images: list });
                }
                if (b.dataset.move) {
                    const k = n + +b.dataset.move;
                    [list[n], list[k]] = [list[k], list[n]];
                    return set({ images: list });
                }
            });
            dom.addEventListener('input', (e) => {
                if (e.target.matches('[data-gcap]')) return set({ caption: e.target.value });
                if (e.target.matches('[data-cap]')) {
                    const list = images();
                    list[+e.target.closest('.ed-gi').dataset.i].caption = e.target.value;
                    set({ images: list });
                }
            });
            dom.addEventListener('change', async (e) => {
                if (e.target.type !== 'file') return;
                const files = [...e.target.files];
                e.target.value = '';
                const added = (await Promise.all(files.map(upload))).filter(Boolean);
                if (added.length) set({ images: [...images(), ...added] });
            });
            draw();
            return {
                dom,
                update(updated) {
                    if (updated.type.name !== 'gallery') return false;
                    current = updated;
                    if (!typing(dom)) draw(); // подпись набирается — не перерисовываем поле под курсором
                    else dom.querySelector('.ed-gallery-tag').textContent = `Галерея · ${updated.attrs.images.length}`;
                    return true;
                },
                stopEvent: (e) => !!e.target.closest?.('input, button, label'),
                ignoreMutation: () => true,
            };
        };
    },
});

// Одиночная картинка с подписью: <figure><img><figcaption>…</figcaption></figure>
const FigureImage = Node.create({
    name: 'figureImage',
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,
    addAttributes() {
        return {
            src: { default: null, parseHTML: (el) => figImg(el)?.getAttribute('src'), rendered: false },
            alt: { default: '', parseHTML: (el) => figImg(el)?.getAttribute('alt') || '', rendered: false },
            caption: { default: '', parseHTML: (el) => el.querySelector(':scope > figcaption')?.textContent.trim() || '', rendered: false },
        };
    },
    parseHTML() { return [{ tag: 'figure', priority: 60, getAttrs: (el) => (!isGallery(el) && figImg(el) ? null : false) }]; },
    renderHTML({ node }) {
        const { src, alt, caption } = node.attrs;
        return ['figure', {}, ['img', { src, alt: alt || '' }], ...(caption ? [['figcaption', {}, caption]] : [])];
    },
    addNodeView() {
        return ({ node, editor, getPos }) => {
            let current = node;
            const dom = document.createElement('figure');
            dom.className = 'ed-figure';
            dom.contentEditable = 'false';
            const draw = () => {
                dom.innerHTML = `<img src="${esc(current.attrs.src)}" alt="${esc(current.attrs.alt)}" draggable="false"><input type="text" value="${esc(current.attrs.caption)}" placeholder="Подпись к картинке" maxlength="300">`;
            };
            dom.addEventListener('input', (e) => patchNode(editor, getPos, { caption: e.target.value }));
            draw();
            return {
                dom,
                update(updated) {
                    if (updated.type.name !== 'figureImage') return false;
                    current = updated;
                    if (!typing(dom)) draw();
                    return true;
                },
                stopEvent: (e) => !!e.target.closest?.('input'),
                ignoreMutation: () => true,
            };
        };
    },
});


// A575 · Заголовок помнит свой id: ссылка «#раздел» из текста не сломается, если автор поправит слова заголовка
const HeadingId = Extension.create({
    name: 'headingId',
    addGlobalAttributes() {
        return [{ types: ['heading'], attributes: { id: { default: null, parseHTML: (el) => el.getAttribute('id') || null, renderHTML: (a) => (a.id ? { id: a.id } : {}) } } }];
    },
});

// A576 · Выравнивание абзаца и заголовка: style="text-align: center|right" (санитайзер оставляет только его)
const TextAlign = Extension.create({
    name: 'textAlign',
    addGlobalAttributes() {
        return [{ types: ['paragraph', 'heading'], attributes: { textAlign: {
            default: null,
            parseHTML: (el) => (['center', 'right'].includes(el.style.textAlign) ? el.style.textAlign : null),
            renderHTML: (a) => (a.textAlign ? { style: `text-align: ${a.textAlign}` } : {}),
        } } }];
    },
});

// A576 · Спойлер / вопрос-ответ: <details><summary>Вопрос</summary><p>Ответ</p></details>.
// В редакторе всегда раскрыт (div вместо details: иначе щелчок по вопросу сворачивал бы текст под курсором).
const DetailsSummary = Node.create({
    name: 'detailsSummary',
    content: 'inline*',
    defining: true,
    parseHTML() { return [{ tag: 'summary' }]; },
    renderHTML() { return ['summary', 0]; },
    addKeyboardShortcuts() {
        return {
            // Enter в вопросе — к ответу, а не второй вопрос
            Enter: ({ editor }) => {
                const $f = editor.state.selection.$from;
                if ($f.parent.type.name !== this.name) return false;
                return editor.chain().setTextSelection($f.after() + 1).run();
            },
        };
    },
});
const Details = Node.create({
    name: 'details',
    group: 'block',
    content: 'detailsSummary block+',
    defining: true,
    parseHTML() { return [{ tag: 'details' }]; },
    renderHTML() { return ['details', 0]; },
    addNodeView() {
        return () => {
            const dom = document.createElement('div');
            dom.className = 'ed-details';
            return { dom, contentDOM: dom };
        };
    },
});

// A575 · id ролика из любой ссылки YouTube (watch, youtu.be, shorts, embed) или голый id
const youtubeId = (s) => {
    s = String(s || '').trim();
    if (/^[\w-]{11}$/.test(s)) return s;
    const m = s.match(/(?:youtube\.com\/(?:watch\?(?:.*&)?v=|shorts\/|embed\/|live\/)|youtu\.be\/)([\w-]{11})/i);
    return m ? m[1] : null;
};
const isUrlish = (s) => /^(https?:|mailto:|\/|#)/i.test(s) || (/^[^\s]+\.[a-z]{2,}(\/|$)/i.test(s) && !/\s/.test(s));

export default function registerEditor(Alpine) {
    // Экземпляр Editor держим вне реактивного состояния Alpine: Proxy ломает ProseMirror
    Alpine.data('postEditor', (cfg) => { let editor = null; return {
        tick: 0,               // перерисовка тулбара после транзакций
        words: 0, chars: 0, minutes: 1,
        dirty: false, saving: false, draftFound: null,
        menu: null,            // выпадашка тулбара: block | insert | keys
        pop: null,             // A575 · выбор у курсора: { kind: table | embed | youtube, x, y }
        bubble: null,          // A575 · панель у выделения: { kind: format | link | edit, x, y, below }
        bar: null,             // A575 · панель над блоком: { kind: table | image | figureImage | embed | gallery, x, y }
        slash: null,           // A575 · меню «/»: { q, from, to, x, y, list }
        slashI: 0,
        plusY: null, plusX: 0, // A575 · кнопка «+» у пустой строки
        linkUrl: '', linkHref: '', linkResults: [], linkI: 0,
        imgAlt: '', gridR: 3, gridC: 3, ytUrl: '',
        cellAlign: null, headerOn: false,
        cm: null,              // A576 · меню правой кнопки: { x, y, groups }
        outline: [],           // A576 · структура: заголовки статьи
        uploading: false,
        title: cfg.title || '', lead: cfg.lead || '', slug: cfg.slug || '', seoTitle: cfg.seoTitle || '', seoDescription: cfg.seoDescription || '',
        cover: cfg.cover || '', coverPreview: cfg.coverUrl || '', coverDrag: false,
        links: cfg.links || [], linkItems: {}, lookupQ: '', lookupItems: [], lookupFor: 'links', lookupLoading: false,
        focus: false,

        init() {
            const self = this;
            // A575 · узлы листа держим сами: из кнопок внутри шаблонов Alpine $refs компонента бывают не видны
            this._paper = this.$refs.paper; this._toolbar = this.$refs.toolbar; this._body = this.$refs.body;
            editor = new Editor({
                element: this.$refs.body,
                content: this.$refs.input.value,
                extensions: [
                    StarterKit.configure({
                        heading: { levels: [2, 3, 4] },
                        link: { openOnClick: false, autolink: true, defaultProtocol: 'https', HTMLAttributes: { rel: null, target: null } },
                        codeBlock: { HTMLAttributes: {} },
                    }),
                    HeadingId, TextAlign, Details, DetailsSummary, // A576
                    Image.configure({ inline: false, allowBase64: false }),
                    TableKit.configure({ table: { resizable: true, cellMinWidth: 60 } }), // A575 · границы колонок тянутся мышью
                    Highlight, Subscript, Superscript,
                    Callout, Embed(cfg.embedUrl),
                    Gallery((file) => self.upload(file)), FigureImage, // A52
                    Placeholder.configure({
                        placeholder: ({ node, editor: ed }) => node.type.name === 'heading' ? 'Заголовок раздела'
                            : node.type.name === 'detailsSummary' ? 'Вопрос или заголовок спойлера'
                    : ed.isEmpty ? (matchMedia('(pointer: coarse)').matches ? 'Начните писать. «/» — вставить блок' : 'Начните писать. «/» — вставить блок, правый щелчок — инструменты') : '«/» — вставить блок',
                        showOnlyCurrent: true,
                    }),
                    CharacterCount,
                ],
                editorProps: {
                    attributes: { class: 'prose-banq !p-0', spellcheck: 'true', 'aria-label': 'Текст публикации' },
                    handleKeyDown: (view, e) => self.keydown(e),
                    handleDrop: (view, event, slice, moved) => {
                        const files = moved ? [] : [...(event.dataTransfer?.files || [])].filter((f) => f.type.startsWith('image/'));
                        const file = files[0];
                        if (!file) return false;
                        event.preventDefault();
                        const pos = view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos;
                        if (files.length > 1) { self.insertGallery(files, pos); return true; } // A52 · несколько файлов — сразу галерея
                        self.uploadImage(file, pos);
                        return true;
                    },
                    handlePaste: (view, event) => {
                        const files = [...(event.clipboardData?.files || [])].filter((f) => f.type.startsWith('image/'));
                        if (files.length) {
                            event.preventDefault();
                            files.length > 1 ? self.insertGallery(files) : self.uploadImage(files[0]);
                            return true;
                        }
                        // A575 · ссылка на YouTube в пустую строку — сразу плеер
                        const text = (event.clipboardData?.getData('text/plain') || '').trim();
                        const $f = view.state.selection.$from;
                        if (/^https?:\/\//i.test(text) && youtubeId(text) && $f.parent.type.name === 'paragraph' && !$f.parent.content.size && !self.inTable()) {
                            editor.chain().focus().insertContent({ type: 'embed', attrs: { type: 'youtube', slug: youtubeId(text) } }).run();
                            return true;
                        }
                        return false;
                    },
                },
                // меню «/» — сразу, без кадра задержки: быстрый «/табл⏎» не должен проскочить мимо меню
                onTransaction: () => { this.tick++; this.detectSlash(editor.view.hasFocus(), this._paper.getBoundingClientRect()); this.place(); },
                onFocus: () => this.place(),
                onBlur: () => this.place(),
                onUpdate: () => { this.sync(); this.markDirty(); },
                onCreate: () => this.sync(),
            });

            // черновик из localStorage новее сохранённого?
            try {
                const d = JSON.parse(localStorage.getItem(cfg.draftKey) || 'null');
                if (d && d.at > cfg.updatedAt && d.body !== this.$refs.input.value) this.draftFound = d;
            } catch {}

            this.$watch('title', () => this.markDirty());
            this.$watch('lead', () => this.markDirty());
            this.$nextTick(() => { this.grow(this.$refs.title); this.grow(this.$refs.lead); });

            // подписи для уже выбранных связей
            if (this.links.length) this.lookup('', this.links);

            window.addEventListener('keydown', (e) => {
                if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') { e.preventDefault(); this.submit(); }
                if (e.key === 'Escape') this.closeAll();
            });
            window.addEventListener('beforeunload', (e) => { if (this.dirty && !this.saving) { e.preventDefault(); e.returnValue = ''; } });
            // A575 · панели над блоками живут, пока фокус в листе; при прокрутке таблица тянет свою панель за собой
            ['scroll', 'resize'].forEach((t) => window.addEventListener(t, () => this.place(), { passive: true }));
            document.addEventListener('focusin', () => this.place());
            // A576 · правый щелчок — инструменты того, на чём щёлкнули (Shift + правый щелчок — меню браузера с орфографией)
            editor.view.dom.addEventListener('contextmenu', (e) => this.openMenu(e));
            // в режиме «только текст» лист прокручивается внутри формы, а не окна
            this.$el.addEventListener('scroll', () => { this.place(); this.cm = null; }, { passive: true });
            window.addEventListener('scroll', () => { this.cm = null; }, { passive: true });
            window.addEventListener('resize', () => { this.cm = null; });
        },

        destroy() { editor?.destroy(); },

        sync() {
            const html = editor.isEmpty ? '' : editor.getHTML();
            this.$refs.input.value = html;
            this.words = editor.storage.characterCount.words();
            this.chars = editor.storage.characterCount.characters();
            this.minutes = Math.max(1, Math.round(this.words / 180));
            return html;
        },

        markDirty() {
            this.dirty = true;
            clearTimeout(this._t);
            this._t = setTimeout(() => {
                try { localStorage.setItem(cfg.draftKey, JSON.stringify({ at: Math.floor(Date.now() / 1000), title: this.title, lead: this.lead, body: this.$refs.input.value })); } catch {}
            }, 600);
        },

        restoreDraft() {
            const d = this.draftFound;
            this.title = d.title ?? this.title; this.lead = d.lead ?? this.lead;
            editor.commands.setContent(d.body || '', { emitUpdate: true });
            this.draftFound = null;
            this.$nextTick(() => { this.grow(this.$refs.title); this.grow(this.$refs.lead); });
        },
        dropDraft() { try { localStorage.removeItem(cfg.draftKey); } catch {} this.draftFound = null; },

        submit(action = null) {
            this.sync();
            if (action) this.$refs.action.value = action;
            this.saving = true;
            try { localStorage.removeItem(cfg.draftKey); } catch {}
            this.$refs.form.requestSubmit ? this.$refs.form.requestSubmit() : this.$refs.form.submit();
        },

        grow(el) { if (!el) return; el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; },
        toast(text) { window.dispatchEvent(new CustomEvent('toast', { detail: { text } })); },
        closeAll() {
            if (this.cm) { this.cm = null; return; }
            const had = this.menu || this.pop || this.slash || this.bubble?.kind === 'edit';
            if (this.slash) this._slashOff = this.slash.from;
            this.menu = null; this.pop = null; this.slash = null;
            if (this.bubble?.kind === 'edit') { this.bubble = null; editor.commands.focus(); }
            if (!had && this.focus) this.focus = false;
        },

        // ── Тулбар ──────────────────────────────────────────
        is(name, attrs = {}) { this.tick; return editor?.isActive(name, attrs) ?? false; },
        can(fn) { this.tick; try { return fn(editor.can().chain().focus()).run(); } catch { return false; } },
        run(fn) { fn(editor.chain().focus()).run(); this.menu = null; },
        blockLabel() {
            this.tick;
            for (const l of [2, 3, 4]) if (this.is('heading', { level: l })) return 'H' + l;
            return this.is('codeBlock') ? 'Код' : 'Текст';
        },
        setBlock(kind) {
            this.run((c) => kind === 'p' ? c.setParagraph() : kind === 'code' ? c.toggleCodeBlock() : c.toggleHeading({ level: +kind }));
        },
        inTable() { return editor?.isActive('table') ?? false; },

        // ── A575 · Где показать панели ──────────────────────
        place() {
            if (!editor || this._raf) return;
            this._raf = requestAnimationFrame(() => { this._raf = 0; this.layout(); });
        },
        layout() {
            const { state, view } = editor;
            const sel = state.selection;
            const paper = this._paper.getBoundingClientRect();
            const top = this._toolbar.getBoundingClientRect().bottom + 6; // ниже липкого тулбара панели не прячутся
            const inPaper = this._paper.contains(document.activeElement);
            const editing = view.hasFocus();
            const clampX = (x, half = 0) => Math.min(Math.max(x, 8 + half), paper.width - 8 - half);
            this.detectSlash(editing, paper);

            // панель над блоком: таблица, картинка, вставка
            this.bar = null;
            if (inPaper) {
                let dom = null, kind = null;
                if (sel instanceof NodeSelection && ['image', 'figureImage', 'embed', 'gallery'].includes(sel.node.type.name)) {
                    kind = sel.node.type.name;
                    dom = view.nodeDOM(sel.from);
                    if (this._barPos !== sel.from) { this._barPos = sel.from; this.imgAlt = sel.node.attrs.alt || ''; }
                } else if (this.inTable()) {
                    kind = 'table';
                    const $f = sel.$from;
                    for (let d = $f.depth; d > 0; d--) if ($f.node(d).type.name === 'table') { dom = view.nodeDOM($f.before(d)); break; }
                    this.cellAlign = editor.getAttributes('tableCell').align || editor.getAttributes('tableHeader').align || null;
                    this.headerOn = editor.isActive('tableHeader') || this.firstRowIsHeader($f);
                }
                const r = dom?.getBoundingClientRect?.();
                if (r && r.bottom > top + 48 && r.top < window.innerHeight) {
                    // над таблицей — в её верхнем поле; на картинке и вставке — поверх, в левом верхнем углу
                    const bar = kind === 'table'
                        ? { kind, x: Math.max(r.left - paper.left, 8), y: Math.max(r.top - 48, top) - paper.top }
                        : { kind, x: Math.max(r.left - paper.left + 8, 8), y: Math.max(r.top + 8, top) - paper.top };
                    this.bar = { ...bar, mw: paper.width - bar.x - 8 }; // не шире листа
                }
            }

            // панель у выделения
            if (this.bubble?.kind === 'edit') return this.placePlus(sel, editing, paper);
            this.bubble = null;
            if (editing && !this.slash && !(sel instanceof NodeSelection)) {
                const coarse = matchMedia('(pointer: coarse)').matches; // на телефоне сверху системное меню выделения — уходим вниз
                if (!sel.empty) {
                    const a = view.coordsAtPos(sel.from), b = view.coordsAtPos(sel.to);
                    const x = a.top === b.top ? (a.left + b.right) / 2 : (a.left + Math.max(a.left, b.right)) / 2;
                    this.bubble = { kind: 'format', x: clampX(x - paper.left, 150), y: (coarse ? b.bottom + 10 : a.top - 10) - paper.top, below: coarse };
                } else if (editor.isActive('link')) {
                    const a = view.coordsAtPos(sel.from);
                    this.linkHref = editor.getAttributes('link').href || '';
                    this.bubble = { kind: 'link', x: clampX(a.left - paper.left, 150), y: a.bottom + 10 - paper.top, below: true };
                }
            }
            this.placePlus(sel, editing, paper);
        },
        placePlus(sel, editing, paper) {
            const $f = sel.$from;
            const on = editing && sel.empty && !this.slash && $f.depth === 1 && $f.parent.type.name === 'paragraph' && !$f.parent.content.size;
            const c = on ? editor.view.coordsAtPos(sel.from) : null;
            this.plusY = c ? c.top - paper.top : null;
            this.plusX = c ? Math.max(4, c.left - paper.left - 44) : 0; // A576 · у строки: в «только тексте» колонка по центру
        },
        firstRowIsHeader($f) {
            for (let d = $f.depth; d > 0; d--) {
                const n = $f.node(d);
                if (n.type.name === 'table') return n.firstChild?.firstChild?.type.name === 'tableHeader';
            }
            return false;
        },

        // ── A575 · Меню «/» и вставка блоков ────────────────
        blockList(q = '') {
            const table = this.inTable();
            return cfg.blocks.filter((b) => !(table && ['table', 'gallery', 'youtube', 'product'].includes(b.id)) && (!q || b.keys.includes(q))).map((b) => b.id);
        },
        detectSlash(editing, paper) {
            const sel = editor.state.selection;
            const $f = sel.$from;
            const text = $f.parent.type.name === 'paragraph' ? $f.parent.textContent : '';
            if (!text.startsWith('/')) this._slashOff = null;
            if (!editing || !sel.empty || !text.startsWith('/') || $f.parentOffset !== text.length || text.length > 25 || this._slashOff === $f.start()) { this.slash = null; return; }
            const q = text.slice(1).toLowerCase().trim();
            const list = this.blockList(q);
            if (!list.length) { this.slash = null; return; } // ничего не подходит — пишут обычный текст со «/»
            if (this.slash?.q !== q) this.slashI = 0;
            const c = editor.view.coordsAtPos($f.start());
            const below = c.bottom + 340 < window.innerHeight;
            this.slash = { q, from: $f.start(), to: $f.pos, list, x: Math.min(c.left - paper.left, paper.width - 290), y: (below ? c.bottom + 8 : c.top - 8) - paper.top, below };
        },
        keydown(e) {
            const mod = e.metaKey || e.ctrlKey;
            if (mod && !e.shiftKey && e.key.toLowerCase() === 'k') { e.preventDefault(); e.stopPropagation(); this.openLink(); return true; } // ⌘K в тексте — ссылка, а не поиск админки
            // A576 · блоки: Alt+Shift+↑/↓ — переставить, Ctrl+Shift+D — повторить
            if (e.altKey && e.shiftKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { this.moveBlock(e.key === 'ArrowUp' ? -1 : 1); return true; }
            if (mod && e.shiftKey && e.code === 'KeyD') { e.preventDefault(); this.dupBlock(); return true; }
            const al = { KeyL: 'left', KeyE: 'center', KeyR: 'right' }[e.code]; // Ctrl+Shift+L / E / R — выравнивание, как в Word
            if (mod && e.shiftKey && al) { e.preventDefault(); this.inTable() ? this.cellAlignSet(al) : this.alignSet(al); return true; }
            if (!this.slash) return false;
            const n = this.slash.list.length;
            if (e.key === 'ArrowDown') { this.slashI = (this.slashI + 1) % n; return true; }
            if (e.key === 'ArrowUp') { this.slashI = (this.slashI - 1 + n) % n; return true; }
            if (e.key === 'Enter' || e.key === 'Tab') { this.insertBlock(this.slash.list[this.slashI]); return true; }
            if (e.key === 'Escape') { this._slashOff = this.slash.from; this.slash = null; return true; }
            return false;
        },
        plus() { editor.chain().focus().insertContent('/').run(); },
        insertBlock(id) {
            const c = editor.chain().focus();
            if (this.slash) c.deleteRange({ from: this.slash.from, to: this.slash.to });
            this.slash = null; this.menu = null;
            const after = { table: () => this.openPop('table'), image: () => this.pickImage(), gallery: () => this.pickGallery(), product: () => this.openPop('embed'), youtube: () => this.openPop('youtube') };
            if (after[id]) { c.run(); return after[id](); }
            if (id === 'p') c.setParagraph();
            else if (/^h[234]$/.test(id)) c.setHeading({ level: +id[1] });
            else if (id === 'ul') c.toggleBulletList();
            else if (id === 'ol') c.toggleOrderedList();
            else if (id === 'quote') c.toggleBlockquote();
            else if (id === 'code') c.toggleCodeBlock();
            else if (id === 'hr') c.setHorizontalRule();
            else if (['info', 'tip', 'warn', 'money'].includes(id)) c.setCallout(id);
            else if (id === 'details') {
                c.insertContent({ type: 'details', content: [{ type: 'detailsSummary' }, { type: 'paragraph' }] }).run();
                const $f = editor.state.selection.$from; // курсор — в вопрос
                for (let d = $f.depth; d > 0; d--) if ($f.node(d).type.name === 'details') return editor.chain().setTextSelection($f.start(d) + 1).run();
                return;
            }
            c.run();
        },
        openPop(kind) {
            const paper = this._paper.getBoundingClientRect();
            const c = editor.view.coordsAtPos(editor.state.selection.from);
            this.menu = null;
            this.gridR = 3; this.gridC = 3; this.ytUrl = '';
            if (kind === 'embed') { this.lookupQ = ''; this.lookupItems = []; this.lookupFor = 'embed'; }
            this.pop = { kind, x: Math.max(8, Math.min(c.left - paper.left, paper.width - 348)), y: c.bottom + 8 - paper.top };
            this.$nextTick(() => this._paper.querySelector(`[x-ref="pop_${kind}"]`)?.focus());
        },

        // ── A575 · Таблица ──────────────────────────────────
        insertTable(rows = this.gridR, cols = this.gridC) {
            editor.chain().focus().insertTable({ rows, cols, withHeaderRow: true }).run();
            this.pop = null;
        },
        cellAlignSet(a) { editor.chain().focus().setCellAttribute('align', this.cellAlign === a ? null : a).run(); },
        selectTable() {
            const { state, view } = editor;
            const $f = state.selection.$from;
            for (let d = $f.depth; d > 0; d--) {
                const node = $f.node(d);
                if (node.type.name !== 'table') continue;
                const start = $f.start(d), map = TableMap.get(node);
                view.dispatch(state.tr.setSelection(CellSelection.create(state.doc, start + map.map[0], start + map.map[map.map.length - 1])));
                view.focus();
                return;
            }
        },

        // ── A576 · Правый щелчок ────────────────────────────
        openMenu(e) {
            if (e.shiftKey || matchMedia('(pointer: coarse)').matches || e.target.closest('input, textarea')) return; // на телефоне — системное меню выделения
            const { view, state } = editor;
            const hit = view.posAtCoords({ left: e.clientX, top: e.clientY });
            if (!hit) return;
            e.preventDefault();
            const sel = state.selection;
            const atom = hit.inside >= 0 ? state.doc.nodeAt(hit.inside) : null;
            if (atom && ['image', 'figureImage', 'gallery', 'embed'].includes(atom.type.name)) {
                if (!(sel instanceof NodeSelection && sel.from === hit.inside)) editor.commands.setNodeSelection(hit.inside);
            } else if (sel instanceof CellSelection) {
                if (!e.target.closest('.selectedCell')) editor.commands.setTextSelection(hit.pos); // щелчок мимо выделенных ячеек — курсор туда
            } else if (sel instanceof NodeSelection || sel.empty || hit.pos < sel.from || hit.pos > sel.to) {
                editor.commands.setTextSelection(hit.pos); // щелчок внутри выделения его не сбрасывает: формат ляжет на выделенное
            }
            view.focus();
            this.menu = null; this.pop = null; this.slash = null;
            if (this.bubble?.kind === 'edit') this.bubble = null;
            this.layout(); // состояние таблицы (шапка, выравнивание) — для только что поставленного курсора
            this.cm = { x: e.clientX, y: e.clientY, groups: this.menuGroups() };
            this.$nextTick(() => { // не уезжает за край окна
                const r = this._paper.querySelector('.ed-cm')?.getBoundingClientRect();
                if (!r || !this.cm) return;
                this.cm.x = Math.max(8, Math.min(this.cm.x, innerWidth - r.width - 8));
                this.cm.y = Math.max(8, Math.min(this.cm.y, innerHeight - r.height - 8));
            });
        },
        menuGroups() {
            const sel = editor.state.selection;
            const kind = sel instanceof NodeSelection ? sel.node.type.name : null;
            const table = !kind && this.inTable();
            const mac = /Mac|iP(hone|ad)/.test(navigator.platform);
            const k = (s) => s.replace('Mod+', mac ? '⌘' : 'Ctrl+').replace('Alt+', mac ? '⌥' : 'Alt+').replace('Shift+', mac ? '⇧' : 'Shift+');
            const it = (id, label, icon, extra = {}) => ({ id, label, icon, on: !!extra.on, bad: !!extra.bad, disabled: !!extra.disabled, kbd: extra.kbd ? k(extra.kbd) : '' }); // Alpine :disabled=undefined ставит disabled
            const g = [];
            const top = this.topBlock();
            const idx = top ? editor.state.doc.resolve(top.pos).index(0) : 0;
            const blockOps = it('below', 'Вставить блок ниже', 'plus', { kbd: '/' });
            const move = [
                it('up', 'Выше', 'move-up', { kbd: 'Alt+Shift+↑', disabled: !top || idx === 0 }),
                it('down', 'Ниже', 'move-down', { kbd: 'Alt+Shift+↓', disabled: !top || idx >= editor.state.doc.childCount - 1 }),
                it('dup', 'Повторить', 'copy', { kbd: 'Mod+Shift+D' }),
            ];

            if (kind === 'image' || kind === 'figureImage') {
                g.push({ title: 'Картинка', items: [
                    it('alt', 'Описание для поиска и незрячих', 'eye'),
                    it('caption', 'Подпись под картинкой', 'caption', { on: kind === 'figureImage' }),
                    it('replace', 'Заменить файл', 'upload'),
                    it('open', 'Открыть в новой вкладке', 'external'),
                ] });
            } else if (kind === 'gallery') {
                g.push({ title: 'Галерея', row: 'text', items: [['grid', 'Авто'], ['grid-2', '2'], ['grid-3', '3'], ['masonry', 'Мозаика'], ['slider', 'Слайдер']]
                    .map(([v, t]) => it('layout:' + v, t, null, { on: sel.node.attrs.layout === v })) });
                g.push({ items: [it('gadd', 'Добавить картинки', 'image')] });
            } else if (kind === 'embed') {
                g.push({ title: sel.node.attrs.type === 'youtube' ? 'Видео' : 'Живая карточка', items: [] });
            } else {
                g.push({ row: 'icon', items: [
                    it('bold', 'Жирный', 'bold', { on: this.is('bold'), kbd: 'Mod+B' }),
                    it('italic', 'Курсив', 'italic', { on: this.is('italic'), kbd: 'Mod+I' }),
                    it('underline', 'Подчёркнутый', 'underline', { on: this.is('underline'), kbd: 'Mod+U' }),
                    it('strike', 'Зачёркнутый', 'strike', { on: this.is('strike') }),
                    it('highlight', 'Маркер', 'highlight', { on: this.is('highlight') }),
                    it('code', 'Код в строке', 'code', { on: this.is('code') }),
                    it('sup', 'Верхний индекс', 'sup', { on: this.is('superscript') }),
                    it('sub', 'Нижний индекс', 'sub', { on: this.is('subscript') }),
                    it('link', 'Ссылка', 'link', { on: this.is('link'), kbd: 'Mod+K' }),
                    it('clear', 'Убрать оформление', 'eraser'),
                ] });
                const al = table ? this.cellAlign : this.textAlign();
                const align = [it('align:left', 'По левому краю', 'align-left', { on: !al || al === 'left' }), it('align:center', 'По центру', 'align-center', { on: al === 'center' }), it('align:right', 'По правому краю', 'align-right', { on: al === 'right' })];
                if (table) {
                    g.push({ title: 'Таблица', items: [
                        it('row-up', 'Строка выше', 'row-up'), it('row-down', 'Строка ниже', 'row-down'),
                        it('col-left', 'Столбец слева', 'col-left'), it('col-right', 'Столбец справа', 'col-right'),
                    ], cols: 2 });
                    g.push({ row: 'icon', items: [
                        ...align,
                        it('head-row', 'Шапка: первая строка', 'head-row', { on: this.headerOn }),
                        it('head-col', 'Шапка: первый столбец', 'col-head'),
                        it('merge', 'Объединить или разделить ячейки', 'merge', { disabled: !this.can((c) => c.mergeOrSplit()) }),
                        it('even', 'Столбцы поровну', 'cols-even'),
                        it('select-table', 'Выделить всю таблицу', 'select-all'),
                    ] });
                    g.push({ items: [
                        it('row-del', 'Удалить строку', 'row-del', { bad: true }), it('col-del', 'Удалить столбец', 'col-del', { bad: true }),
                    ], cols: 2 });
                } else {
                    const b = (id, t, on) => it('block:' + id, t, null, { on });
                    g.push({ title: 'Блок', row: 'text', items: [
                        b('p', 'Текст', this.is('paragraph') && !this.is('detailsSummary')), b('h2', 'H2', this.is('heading', { level: 2 })), b('h3', 'H3', this.is('heading', { level: 3 })), b('h4', 'H4', this.is('heading', { level: 4 })),
                        b('ul', '•', this.is('bulletList')), b('ol', '1.', this.is('orderedList')), b('quote', '“', this.is('blockquote')),
                    ] });
                    g.push({ row: 'icon', items: align });
                }
                const empty = sel.empty && !(sel instanceof CellSelection);
                g.push({ items: [
                    it('cut', 'Вырезать', 'scissors', { kbd: 'Mod+X', disabled: empty }),
                    it('copy', 'Копировать', 'copy', { kbd: 'Mod+C', disabled: empty }),
                    it('paste', 'Вставить', 'paste', { kbd: 'Mod+V' }),
                ] });
            }
            g.push({ title: table ? 'Таблица целиком' : (kind ? '' : 'Абзац'), items: [blockOps, ...move, it('del', table ? 'Удалить таблицу' : kind ? 'Удалить' : 'Удалить абзац', 'trash', { bad: true })] });
            return g.filter((x) => x.items.length);
        },
        async cmDo(item) {
            if (item.disabled) return;
            const id = item.id;
            this.cm = null;
            const run = (fn) => fn(editor.chain().focus()).run();
            const marks = { bold: 'toggleBold', italic: 'toggleItalic', underline: 'toggleUnderline', strike: 'toggleStrike', highlight: 'toggleHighlight', code: 'toggleCode', sup: 'toggleSuperscript', sub: 'toggleSubscript' };
            const table = { 'row-up': 'addRowBefore', 'row-down': 'addRowAfter', 'col-left': 'addColumnBefore', 'col-right': 'addColumnAfter', 'row-del': 'deleteRow', 'col-del': 'deleteColumn', 'head-row': 'toggleHeaderRow', 'head-col': 'toggleHeaderColumn', merge: 'mergeOrSplit' };
            if (marks[id]) return run((c) => c[marks[id]]());
            if (table[id]) return run((c) => c[table[id]]());
            if (id.startsWith('align:')) return this.inTable() ? this.cellAlignSet(id.slice(6)) : this.alignSet(id.slice(6));
            if (id.startsWith('block:')) return this.insertBlock(id.slice(6));
            if (id.startsWith('layout:')) return run((c) => c.updateAttributes('gallery', { layout: id.slice(7) }));
            switch (id) {
                case 'link': return this.openLink();
                case 'clear': return run((c) => c.unsetAllMarks());
                case 'even': return this.evenColumns();
                case 'select-table': return this.selectTable();
                case 'cut': case 'copy': editor.view.focus(); return document.execCommand(id);
                case 'paste': return this.pasteClipboard();
                case 'below': return this.insertBelow();
                case 'up': return this.moveBlock(-1);
                case 'down': return this.moveBlock(1);
                case 'dup': return this.dupBlock();
                case 'del': return this.delBlock();
                case 'alt': return this.$nextTick(() => this._paper.querySelector('.ed-alt')?.focus());
                case 'caption': return this.toggleCaption();
                case 'replace': return this.$refs.replaceFile.click();
                case 'open': return window.open(editor.state.selection.node.attrs.src, '_blank', 'noopener');
                case 'gadd': return editor.view.nodeDOM(editor.state.selection.from)?.querySelector('input[type=file]')?.click();
            }
        },
        async pasteClipboard() {
            try {
                for (const item of await navigator.clipboard.read()) {
                    if (item.types.includes('text/html')) return editor.chain().focus().insertContent(await (await item.getType('text/html')).text()).run();
                }
                const text = await navigator.clipboard.readText();
                if (text) editor.chain().focus().insertContent(text).run();
            } catch {
                this.toast(`Браузер не дал прочитать буфер. Вставьте клавишами ${/Mac/.test(navigator.platform) ? '⌘V' : 'Ctrl+V'}`);
            }
        },

        // ── A576 · Блок целиком: переставить, повторить, удалить ──
        topBlock() {
            const sel = editor.state.selection;
            if (sel instanceof NodeSelection && sel.$from.depth === 0) return { pos: sel.from, node: sel.node };
            const $f = sel.$from;
            return $f.depth < 1 ? null : { pos: $f.before(1), node: $f.node(1) };
        },
        moveBlock(dir) {
            const b = this.topBlock();
            if (!b) return;
            const { state, view } = editor;
            const sib = state.doc.maybeChild(state.doc.resolve(b.pos).index(0) + dir);
            if (!sib) return;
            const sel = state.selection;
            const at = dir < 0 ? b.pos - sib.nodeSize : b.pos + sib.nodeSize;
            const tr = state.tr.delete(b.pos, b.pos + b.node.nodeSize).insert(at, b.node);
            const d = at - b.pos;
            tr.setSelection(sel instanceof NodeSelection ? NodeSelection.create(tr.doc, sel.from + d) : TextSelection.create(tr.doc, sel.$head.pos + d));
            view.dispatch(tr.scrollIntoView());
            view.focus();
        },
        dupBlock() {
            const b = this.topBlock();
            if (!b) return;
            const { state, view } = editor;
            const copy = b.node.type.name === 'heading' ? b.node.type.create({ ...b.node.attrs, id: null }, b.node.content, b.node.marks) : b.node; // у копии заголовка — свой якорь
            view.dispatch(state.tr.insert(b.pos + b.node.nodeSize, copy).scrollIntoView());
            view.focus();
        },
        delBlock() {
            const b = this.topBlock();
            if (b) editor.chain().focus().deleteRange({ from: b.pos, to: b.pos + b.node.nodeSize }).run();
        },
        insertBelow() {
            const b = this.topBlock();
            if (!b) return;
            const at = b.pos + b.node.nodeSize;
            editor.chain().focus().insertContentAt(at, { type: 'paragraph' }).setTextSelection(at + 1).insertContent('/').run(); // сразу меню «/»
        },
        textAlign() { this.tick; return editor?.getAttributes('paragraph').textAlign || editor?.getAttributes('heading').textAlign || null; },
        alignSet(a) {
            editor.chain().focus().command(({ tr, state }) => {
                const { from, to } = state.selection;
                state.doc.nodesBetween(from, to, (n, pos) => {
                    if (['paragraph', 'heading'].includes(n.type.name)) tr.setNodeMarkup(pos, undefined, { ...n.attrs, textAlign: a === 'left' ? null : a });
                });
                return true;
            }).run();
        },
        // столбцы поровну: снять ширины, которые натянули мышью
        evenColumns() {
            const { state, view } = editor;
            const $f = state.selection.$from;
            for (let d = $f.depth; d > 0; d--) {
                if ($f.node(d).type.name !== 'table') continue;
                const tr = state.tr;
                $f.node(d).descendants((n, p) => {
                    if (n.attrs?.colwidth) tr.setNodeMarkup($f.start(d) + p, undefined, { ...n.attrs, colwidth: null });
                });
                view.dispatch(tr);
                return view.focus();
            }
        },
        // A576 · структура статьи: заголовки по порядку, щелчок — туда
        openOutline() {
            const out = [];
            editor.state.doc.descendants((n, pos) => { if (n.type.name === 'heading') out.push({ pos, level: n.attrs.level, text: n.textContent.trim() }); });
            this.outline = out;
            this.menu = this.menu === 'outline' ? null : 'outline';
        },
        goTo(pos) {
            editor.chain().focus().setTextSelection(pos + 1).scrollIntoView().run();
            this.menu = null;
        },

        // ── A575 · Ссылки: адрес, поиск по сайту, разделы статьи ──
        openLink() {
            const paper = this._paper.getBoundingClientRect();
            const c = editor.view.coordsAtPos(editor.state.selection.from);
            this.linkUrl = editor.getAttributes('link').href || '';
            this.linkResults = this.anchors(''); this.linkI = 0;
            this.menu = null; this.pop = null;
            this.bubble = { kind: 'edit', x: Math.max(8, Math.min(c.left - paper.left, paper.width - 368)), y: c.bottom + 10 - paper.top, below: true };
            this.$nextTick(() => { const i = this._paper.querySelector('[x-ref="linkInput"]'); i?.focus(); i?.select(); });
        },
        anchors(q) {
            const out = [];
            editor.state.doc.descendants((node, pos) => {
                if (node.type.name === 'heading' && node.attrs.level < 4 && node.textContent.trim() && (!q || node.textContent.toLowerCase().includes(q))) {
                    out.push({ key: 'h' + pos, label: 'Раздел', title: node.textContent.trim(), pos });
                }
            });
            return out.slice(0, 6);
        },
        async linkSearch() {
            const q = this.linkUrl.trim();
            const qq = q.replace(/^#/, '').toLowerCase();
            if (q && isUrlish(q) && !q.startsWith('#')) { this.linkResults = []; return; }
            const own = this.anchors(qq);
            this.linkResults = own; this.linkI = 0;
            if (qq.length < 2 || q.startsWith('#')) return;
            const url = new URL(cfg.lookupUrl, location.href);
            url.searchParams.set('q', q.replace(/^#/, '')); // регистр как набрали: SQLite сравнивает кириллицу с учётом регистра
            url.searchParams.set('scope', 'link');
            try {
                const d = await (await fetch(url, { headers: { Accept: 'application/json' } })).json();
                if (this.linkUrl.trim() === q) this.linkResults = [...own, ...d.items.filter((i) => i.url)].slice(0, 10);
            } catch {}
        },
        pickLink(item) {
            if (item.pos != null) { // раздел этой статьи: закрепляем за заголовком id, чтобы ссылка не зависела от его текста
                const node = editor.state.doc.nodeAt(item.pos);
                let id = node.attrs.id;
                if (!id) {
                    const used = new Set();
                    editor.state.doc.descendants((n) => { if (n.attrs?.id) used.add(n.attrs.id); });
                    const base = this.slugify(node.textContent).slice(0, 70) || 'razdel';
                    id = base;
                    for (let i = 2; used.has(id); i++) id = base + '-' + i;
                    editor.view.dispatch(editor.state.tr.setNodeMarkup(item.pos, undefined, { ...node.attrs, id }));
                }
                return this.applyLink('#' + id, item.title);
            }
            this.applyLink(item.url, item.title);
        },
        linkEnter() {
            const q = this.linkUrl.trim();
            if (!isUrlish(q) && this.linkResults.length) return this.pickLink(this.linkResults[this.linkI] || this.linkResults[0]);
            if (q && !isUrlish(q)) return this.toast('На сайте не нашлось. Для внешней ссылки вставьте адрес: https://…'); // не делаем ссылку «https://слово»
            this.applyLink();
        },
        applyLink(href = this.linkUrl.trim(), text = null) {
            const c = editor.chain().focus();
            if (!href) c.extendMarkRange('link').unsetLink().run();
            else {
                if (!/^(https?:|mailto:|\/|#)/i.test(href)) href = 'https://' + href;
                editor.state.selection.empty && !editor.isActive('link')
                    ? c.insertContent({ type: 'text', text: text || href, marks: [{ type: 'link', attrs: { href } }] }).insertContent(' ').run()
                    : c.extendMarkRange('link').setLink({ href }).run();
            }
            this.bubble = null;
            this.place();
        },
        linkMove(d) { const n = this.linkResults.length; if (n) this.linkI = (this.linkI + d + n) % n; },
        unlink() { editor.chain().focus().extendMarkRange('link').unsetLink().run(); },

        // ── Картинки ────────────────────────────────────────
        pickImage() { this.$refs.imageFile.click(); },
        // A52 · загрузка одного файла → { src, alt, caption } или null (ошибку показываем)
        async upload(file) {
            const fd = new FormData();
            fd.append('image', file);
            try {
                const r = await fetch(cfg.uploadUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' }, body: fd });
                const d = await r.json();
                if (!r.ok) throw new Error(d.message || 'Не удалось загрузить');
                return { src: d.url, alt: (file.name || '').replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' '), caption: '' };
            } catch (e) {
                this.toast(`${file.name || 'Картинка'}: ${e.message || 'не удалось загрузить'}`); // A575 · вместо alert
                return null;
            }
        },
        async uploadImage(file, pos = null) {
            if (!file) return;
            this.uploading = true;
            const img = await this.upload(file);
            if (img) {
                const chain = editor.chain().focus();
                (pos != null ? chain.insertContentAt(pos, { type: 'image', attrs: { src: img.src, alt: img.alt } }) : chain.setImage({ src: img.src, alt: img.alt })).run();
            }
            this.uploading = false;
        },
        pickGallery() { this.$refs.galleryFiles.click(); },
        async insertGallery(files, pos = null) {
            files = [...files].filter((f) => f.type.startsWith('image/'));
            if (!files.length) return;
            this.uploading = true;
            const images = (await Promise.all(files.map((f) => this.upload(f)))).filter(Boolean);
            if (images.length) {
                const node = { type: 'gallery', attrs: { layout: 'grid', images, caption: '' } };
                const chain = editor.chain().focus();
                (pos != null ? chain.insertContentAt(pos, node) : chain.insertContent(node)).run();
            }
            this.uploading = false;
        },
        // A575 · подпись включается и выключается: картинка ⇄ картинка с подписью
        toggleCaption() {
            const sel = editor.state.selection;
            if (!(sel instanceof NodeSelection)) return;
            const { src, alt } = sel.node.attrs;
            if (sel.node.type.name === 'image') {
                const pos = sel.from;
                editor.chain().focus().insertContent({ type: 'figureImage', attrs: { src, alt, caption: '' } }).setNodeSelection(pos).run();
                this.$nextTick(() => editor.view.nodeDOM(pos)?.querySelector?.('input')?.focus()); // курсор сразу в подпись
            } else editor.chain().focus().insertContent({ type: 'image', attrs: { src, alt } }).run();
        },
        setAlt() {
            const sel = editor.state.selection;
            if (sel instanceof NodeSelection) editor.chain().updateAttributes(sel.node.type.name, { alt: this.imgAlt }).run();
        },
        async replaceImage(file) {
            const sel = editor.state.selection;
            if (!file || !(sel instanceof NodeSelection)) return;
            this.uploading = true;
            const img = await this.upload(file);
            if (img) editor.chain().focus().updateAttributes(sel.node.type.name, { src: img.src }).run();
            this.uploading = false;
        },
        removeNode() { editor.chain().focus().deleteSelection().run(); },

        insertEmbed(item) {
            editor.chain().focus().insertContent({ type: 'embed', attrs: { type: item.type, slug: item.key.split(':')[1] } }).run();
            this.addLink(item);
            this.pop = null;
        },
        insertYoutube() {
            const id = youtubeId(this.ytUrl);
            if (!id) return this.toast('Не похоже на ссылку YouTube');
            editor.chain().focus().insertContent({ type: 'embed', attrs: { type: 'youtube', slug: id } }).run();
            this.pop = null;
        },

        // ── Обложка ─────────────────────────────────────────
        coverPicked(e) {
            const f = e.target.files?.[0] || e.dataTransfer?.files?.[0];
            if (!f) return;
            if (e.dataTransfer) { const dt = new DataTransfer(); dt.items.add(f); this.$refs.coverFile.files = dt.files; }
            this.coverPreview = URL.createObjectURL(f);
            this.$refs.coverRemove.value = '0';
            this.markDirty();
        },
        removeCover() { this.coverPreview = ''; this.cover = ''; this.$refs.coverFile.value = ''; this.$refs.coverRemove.value = '1'; this.markDirty(); },

        // ── Связи с банками и продуктами ────────────────────
        async lookup(q = this.lookupQ, keys = null) {
            if (!keys && q.trim().length < 2) { this.lookupItems = []; return; }
            this.lookupLoading = true;
            const url = new URL(cfg.lookupUrl, location.href);
            if (q) url.searchParams.set('q', q);
            if (keys) url.searchParams.set('keys', keys.join(','));
            try {
                const d = await (await fetch(url, { headers: { Accept: 'application/json' } })).json();
                d.items.forEach((i) => (this.linkItems[i.key] = i));
                if (!keys) this.lookupItems = d.items;
            } catch {}
            this.lookupLoading = false;
        },
        addLink(item) {
            this.linkItems[item.key] = item;
            if (!this.links.includes(item.key)) this.links = [...this.links, item.key];
            this.lookupQ = ''; this.lookupItems = [];
            this.markDirty();
        },
        removeLink(key) { this.links = this.links.filter((k) => k !== key); this.markDirty(); },
        derived() {
            const own = new Set(this.links.map((k) => this.linkItems[k]).filter(Boolean).map((i) => `${i.label}: ${i.title}`));
            return [...new Set(this.links.flatMap((k) => this.linkItems[k]?.cascade || []))].filter((x) => !own.has(x));
        },

        cfgIcon(i) { return cfg.icons?.[i] || ''; },

        slugify(s) {
            const map = { а: 'a', б: 'b', в: 'v', г: 'g', д: 'd', е: 'e', ё: 'e', ж: 'zh', з: 'z', и: 'i', й: 'y', к: 'k', л: 'l', м: 'm', н: 'n', о: 'o', п: 'p', р: 'r', с: 's', т: 't', у: 'u', ф: 'f', х: 'h', ц: 'c', ч: 'ch', ш: 'sh', щ: 'sch', ъ: '', ы: 'y', ь: '', э: 'e', ю: 'yu', я: 'ya', ә: 'a', ғ: 'g', қ: 'k', ң: 'n', ө: 'o', ұ: 'u', ү: 'u', һ: 'h', і: 'i' };
            return s.toLowerCase().split('').map((ch) => map[ch] ?? ch).join('').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120);
        },
    }; });
}
