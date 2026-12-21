// A37 · Редактор публикаций на Tiptap (ProseMirror): заголовки, списки, цитаты, код, ссылки, выделение маркером,
// картинки (кнопка, перетаскивание, вставка из буфера → /admin/blog/upload), таблицы, врезки <aside data-tone>,
// живые вставки продуктов <div data-embed data-slug> (превью — /admin/blog/embed), черновик в localStorage,
// Ctrl+S — сохранить, счётчики слов и времени чтения. HTML уходит в скрытое поле body, на сервере чистится HtmlSanitizer.
// A575 · Переработка: меню «/» и кнопка «+» на пустой строке, панель у выделения, панели таблицы и картинки над блоком,
// ссылки с поиском по сайту и якорям статьи, ширина колонок перетаскиванием, выравнивание ячеек, вставка YouTube.
import { Editor, Extension, Mark, Node, mergeAttributes } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import Placeholder from '@tiptap/extension-placeholder';
import CharacterCount from '@tiptap/extension-character-count';
import Highlight from '@tiptap/extension-highlight';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import { NodeSelection, Plugin, PluginKey, TextSelection } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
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
            view: { default: null, parseHTML: (el) => (el.getAttribute('data-view') === 'card' ? 'card' : null), renderHTML: (a) => (a.view ? { 'data-view': a.view } : {}) }, // A578 · строка или большая карточка
        };
    },
    parseHTML() { return [{ tag: 'div[data-embed]', getAttrs: (el) => (el.getAttribute('data-embed') === 'compare' ? false : null) }]; },
    renderHTML({ HTMLAttributes }) { return ['div', HTMLAttributes]; },
    addNodeView() {
        return ({ node }) => {
            const dom = document.createElement('div');
            dom.className = 'ed-embed';
            const tag = `<span class="ed-embed-tag">${node.attrs.type === 'youtube' ? 'видео' : 'живая карточка'}</span>`;
            dom.innerHTML = tag + '<div class="embed-missing">Загружаю превью…</div>';
            fetch(`${previewUrl}?type=${encodeURIComponent(node.attrs.type)}&slug=${encodeURIComponent(node.attrs.slug)}&view=${node.attrs.view || 'row'}`)
                .then((r) => r.text())
                .then((html) => { dom.innerHTML = tag + html; });
            return { dom };
        };
    },
});

// A578 · Живое сравнение 2–4 продуктов: <div data-embed="compare" data-items="deposit:a,card:b">
const Compare = (previewUrl) => Node.create({
    name: 'compare',
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,
    addAttributes() {
        return { items: { default: [], parseHTML: (el) => (el.getAttribute('data-items') || '').split(',').filter(Boolean), renderHTML: (a) => ({ 'data-items': a.items.join(',') }) } };
    },
    parseHTML() { return [{ tag: 'div[data-embed="compare"]', priority: 60 }]; },
    renderHTML({ HTMLAttributes }) { return ['div', { 'data-embed': 'compare', ...HTMLAttributes }]; },
    addNodeView() {
        return ({ node }) => {
            const dom = document.createElement('div');
            dom.className = 'ed-embed';
            const tag = `<span class="ed-embed-tag">сравнение · ${node.attrs.items.length}</span>`;
            dom.innerHTML = tag + '<div class="embed-missing">Загружаю превью…</div>';
            fetch(`${previewUrl}?type=compare&items=${encodeURIComponent(node.attrs.items.join(','))}`).then((r) => r.text()).then((html) => { dom.innerHTML = tag + html; });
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
// ── A578 · Поиск с заменой ─────────────────────────────
// Совпадения ищутся внутри абзаца целиком (текст через жирный/ссылку тоже находится), без учёта регистра.
// Подсветка — декорациями: в документ ничего не пишется.
const findKey = new PluginKey('find');
const findMatches = (doc, q) => {
    const out = [];
    if (!q) return out;
    const needle = q.toLocaleLowerCase('ru');
    doc.descendants((node, pos) => {
        if (!node.isTextblock) return true;
        let text = '';
        const at = [];
        node.forEach((child, off) => {
            const s = child.isText ? child.text : '\ufffc';
            for (let i = 0; i < s.length; i++) at.push(pos + 1 + off + i);
            text += s;
        });
        const low = text.toLocaleLowerCase('ru');
        for (let i = low.indexOf(needle); i >= 0 && out.length < 2000; i = low.indexOf(needle, i + needle.length)) {
            out.push({ from: at[i], to: at[i + needle.length - 1] + 1 });
        }
        return false;
    });
    return out;
};
const Find = Extension.create({
    name: 'find',
    addProseMirrorPlugins() {
        return [new Plugin({
            key: findKey,
            state: {
                init: () => ({ q: '', i: 0, hits: [] }),
                apply(tr, v) {
                    const m = tr.getMeta(findKey);
                    if (!m && !tr.docChanged) return v;
                    const q = m?.q ?? v.q;
                    const hits = findMatches(tr.doc, q);
                    return { q, hits, i: Math.min(Math.max(0, m?.i ?? v.i), Math.max(0, hits.length - 1)) };
                },
            },
            props: {
                decorations(state) {
                    const { hits, i } = findKey.getState(state);
                    return hits.length ? DecorationSet.create(state.doc, hits.map((h, k) => Decoration.inline(h.from, h.to, { class: k === i ? 'ed-hit is-cur' : 'ed-hit' }))) : null;
                },
            },
        })];
    },
});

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
                        <span class="ed-gallery-hint" title="Фото переставляются перетаскиванием; пальцем — удержать и вести">${list.length > 1 ? '⇄ перетащите' : ''}</span>
                        <label class="ed-gallery-add">+ Картинки<input type="file" accept="image/*" multiple hidden></label>
                    </div>
                    <div class="ed-gallery-grid">${list.map((i, n) => `
                        <div class="ed-gi" data-i="${n}">
                            <img src="${esc(i.src)}" alt="${esc(i.alt)}" draggable="false">
                            <span class="ed-gi-tools">
                                <button type="button" data-remove title="Убрать из галереи" aria-label="Убрать">✕</button>
                            </span>
                            <input type="text" data-cap value="${esc(i.caption)}" placeholder="Подпись" maxlength="300" title="Alt + ← → — переставить" aria-label="Подпись. Alt и стрелки — переставить картинку">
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
            });
            // A578 · переставить картинку — перетаскиванием (мышью сразу, пальцем — после короткого удержания,
            // чтобы обычный свайп листал страницу), вместо стрелок ← →. Порядок меняется в DOM на лету, в документ — при отпускании.
            const grid = () => dom.querySelector('.ed-gallery-grid');
            let drag = null;
            const endDrag = (commit) => {
                if (!drag) return;
                clearTimeout(drag.hold);
                const { item, ghost, on } = drag;
                drag = null;
                window.removeEventListener('pointermove', onMove);
                window.removeEventListener('pointerup', onUp);
                window.removeEventListener('pointercancel', onCancel);
                window.removeEventListener('touchmove', noScroll);
                ghost?.remove();
                item.classList.remove('is-dragging');
                dom.classList.remove('is-sorting');
                if (!on) return;
                const order = [...grid().children].map((el) => +el.dataset.i);
                if (commit && order.some((v, k) => v !== k)) { const list = images(); set({ images: order.map((k) => list[k]) }); }
                else draw();
            };
            const noScroll = (e) => { if (drag?.on) e.preventDefault(); };
            const begin = () => {
                const d = drag;
                d.on = true;
                const r = d.item.getBoundingClientRect();
                d.dx = d.x - r.left; d.dy = d.y - r.top;
                d.ghost = d.item.querySelector('img').cloneNode();
                d.ghost.className = 'ed-gi-ghost';
                Object.assign(d.ghost.style, { width: r.width + 'px', height: d.item.querySelector('img').offsetHeight + 'px', left: r.left + 'px', top: r.top + 'px' });
                document.body.append(d.ghost);
                d.item.classList.add('is-dragging');
                dom.classList.add('is-sorting');
                navigator.vibrate?.(10);
            };
            const onMove = (e) => {
                const d = drag;
                if (!d) return;
                if (!d.on) {
                    const far = Math.hypot(e.clientX - d.x, e.clientY - d.y);
                    if (d.touch) { if (far > 8) endDrag(false); return; } // палец поехал раньше удержания — это прокрутка
                    if (far < 4) return;
                    begin();
                }
                e.preventDefault();
                d.ghost.style.transform = `translate(${e.clientX - d.x}px, ${e.clientY - d.y}px) rotate(-2deg) scale(1.03)`;
                const over = document.elementFromPoint(e.clientX, e.clientY)?.closest('.ed-gi');
                if (!over || over === d.item || over.parentNode !== grid()) return;
                const kids = [...grid().children];
                grid().insertBefore(d.item, kids.indexOf(over) > kids.indexOf(d.item) ? over.nextSibling : over);
            };
            const onUp = () => endDrag(true);
            const onCancel = () => endDrag(false);
            dom.addEventListener('pointerdown', (e) => {
                const item = e.target.closest('.ed-gi');
                if (!item || e.button > 0 || e.target.closest('input, button') || current.attrs.images.length < 2) return;
                const touch = e.pointerType !== 'mouse';
                if (!touch) e.preventDefault();
                drag = { item, x: e.clientX, y: e.clientY, touch, on: false };
                if (touch) drag.hold = setTimeout(() => drag && begin(), 280);
                window.addEventListener('pointermove', onMove, { passive: false });
                window.addEventListener('pointerup', onUp);
                window.addEventListener('pointercancel', onCancel);
                window.addEventListener('touchmove', noScroll, { passive: false });
            });
            dom.addEventListener('contextmenu', (e) => { if (drag?.on) e.preventDefault(); }); // долгое касание не открывает меню картинки
            dom.addEventListener('keydown', (e) => {
                if (!e.altKey || !e.target.matches('[data-cap]') || !['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
                e.preventDefault();
                const n = +e.target.closest('.ed-gi').dataset.i, k = n + (e.key === 'ArrowLeft' ? -1 : 1), list = images();
                if (k < 0 || k >= list.length) return;
                [list[n], list[k]] = [list[k], list[n]];
                set({ images: list });
                draw();
                dom.querySelector(`.ed-gi[data-i="${k}"] [data-cap]`)?.focus();
            });
            // A578 · файлы с рабочего стола, брошенные на галерею, — в эту галерею, а не отдельными картинками рядом
            dom.addEventListener('dragover', (e) => { if (e.dataTransfer?.types.includes('Files')) { e.preventDefault(); dom.classList.add('is-drop'); } });
            dom.addEventListener('dragleave', (e) => { if (!dom.contains(e.relatedTarget)) dom.classList.remove('is-drop'); });
            dom.addEventListener('drop', async (e) => {
                const files = [...(e.dataTransfer?.files || [])].filter((f) => f.type.startsWith('image/'));
                dom.classList.remove('is-drop');
                if (!files.length) return;
                e.preventDefault();
                e.stopPropagation();
                const added = (await Promise.all(files.map(upload))).filter(Boolean);
                if (added.length) set({ images: [...images(), ...added] });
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
                stopEvent: (e) => !!e.target.closest?.('input, button, label') || (/^(pointer|mouse|touch)/.test(e.type) && !!e.target.closest?.('.ed-gi')) || (/^(drag|drop)/.test(e.type) && !!e.dataTransfer?.types.includes('Files')),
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
    renderHTML({ node, HTMLAttributes }) {
        const { src, alt, caption } = node.attrs;
        return ['figure', HTMLAttributes, ['img', { src, alt: alt || '' }], ...(caption ? [['figcaption', {}, caption]] : [])];
    },
    addNodeView() {
        return ({ node, editor, getPos }) => {
            let current = node;
            const dom = document.createElement('figure');
            dom.className = 'ed-figure';
            dom.contentEditable = 'false';
            const draw = () => {
                ['size', 'align'].forEach((k) => (current.attrs[k] ? dom.setAttribute('data-' + k, current.attrs[k]) : dom.removeAttribute('data-' + k))); // A577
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

// A577 · Картинка: размер (s — треть, m — половина; пусто — во всю колонку) и обтекание (left / right)
const ImageLayout = Extension.create({
    name: 'imageLayout',
    addGlobalAttributes() {
        const one = (name, ok) => ({ default: null, parseHTML: (el) => (ok.includes(el.getAttribute('data-' + name)) ? el.getAttribute('data-' + name) : null), renderHTML: (a) => (a[name] ? { ['data-' + name]: a[name] } : {}) });
        return [{ types: ['image', 'figureImage'], attributes: { size: one('size', ['s', 'm']), align: one('align', ['left', 'right']) } }];
    },
});

// A577 · Ссылка-кнопка: <a data-button href>…</a> — на сайте выглядит кнопкой
const LinkButton = Extension.create({
    name: 'linkButton',
    addGlobalAttributes() {
        return [{ types: ['link'], attributes: { button: { default: null, parseHTML: (el) => (el.hasAttribute('data-button') ? 'yes' : null), renderHTML: (a) => (a.button ? { 'data-button': '' } : {}) } } }];
    },
});

// A577 · Цвет текста и маркера — из палитры сайта, не произвольный: <span data-color>, <mark data-color>
const COLORS = ['brand', 'green', 'orange', 'red', 'gray'];
const TextColor = Mark.create({
    name: 'textColor',
    addAttributes() { return { color: { default: null, parseHTML: (el) => (COLORS.includes(el.getAttribute('data-color')) ? el.getAttribute('data-color') : null), renderHTML: (a) => ({ 'data-color': a.color }) } }; },
    parseHTML() { return [{ tag: 'span[data-color]', getAttrs: (el) => (COLORS.includes(el.getAttribute('data-color')) ? null : false) }]; },
    renderHTML({ HTMLAttributes }) { return ['span', HTMLAttributes, 0]; },
});
const HighlightColor = Extension.create({
    name: 'highlightColor',
    addGlobalAttributes() {
        return [{ types: ['highlight'], attributes: { color: { default: null, parseHTML: (el) => (COLORS.includes(el.getAttribute('data-color')) ? el.getAttribute('data-color') : null), renderHTML: (a) => (a.color ? { 'data-color': a.color } : {}) } } }];
    },
});

// A577 · Колонки: <div data-columns="2|3"><div data-column>…</div>…</div>; на телефоне — друг под другом
const Column = Node.create({
    name: 'column',
    content: 'block+',
    isolating: true,
    parseHTML() { return [{ tag: 'div[data-column]' }]; },
    renderHTML() { return ['div', { 'data-column': '' }, 0]; },
});
const Columns = Node.create({
    name: 'columns',
    group: 'block',
    content: 'column{2,3}',
    defining: true,
    addAttributes() { return { count: { default: 2, parseHTML: (el) => el.children.length || 2, renderHTML: (a) => ({ 'data-columns': a.count }) } }; },
    parseHTML() { return [{ tag: 'div[data-columns]' }]; },
    renderHTML({ HTMLAttributes }) { return ['div', HTMLAttributes, 0]; },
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
        find: null, findN: 0, findI: 0, // A578 · поиск с заменой: { q, r }
        grip: null, // A578 · ручка блока слева: тянуть — переставить, щелчок — меню блока
        linkUrl: '', linkHref: '', linkResults: [], linkI: 0,
        imgAlt: '', gridR: 3, gridC: 3, ytUrl: '',
        cellAlign: null, headerOn: false,
        cm: null,              // A576 · меню правой кнопки: { x, y, groups }
        outline: [],           // A576 · структура: заголовки статьи
        htmlMode: false, htmlText: '', // A577 · правка HTML-кода
        embedQ: '', embedType: '', embedView: 'row', _comparePos: null, embedPick: [], embedItems: [], embedBusy: false, // A578 · выбор живой карточки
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
                    ImageLayout, LinkButton, TextColor, HighlightColor, Columns, Column, // A577
                    Image.configure({ inline: false, allowBase64: false }),
                    TableKit.configure({ table: { resizable: true, cellMinWidth: 60 } }), // A575 · границы колонок тянутся мышью
                    Highlight, Subscript, Superscript,
                    Callout, Embed(cfg.embedUrl), Compare(cfg.embedUrl), Find, // A578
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
            // A578 · ручка блока (как у Gutenberg/Notion): наводите на абзац, таблицу, галерею — слева ⋮⋮
            editor.view.dom.addEventListener('mousemove', (e) => this.gripAt(e));
            this._paper.addEventListener('mouseleave', (e) => { if (!e.relatedTarget?.closest?.('.ed-grip')) { this.grip = null; this._gripEl = null; } });
            // в режиме «только текст» лист прокручивается внутри формы, а не окна
            this.$el.addEventListener('scroll', () => { this.place(); this.cm = null; }, { passive: true });
            window.addEventListener('scroll', () => { this.cm = null; }, { passive: true });
            window.addEventListener('resize', () => { this.cm = null; });
        },

        destroy() { editor?.destroy(); },

        sync() {
            const html = editor.isEmpty ? '' : editor.getHTML();
            this.$refs.input.value = html;
            if (this.find) { const st = findKey.getState(editor.state); this.findN = st.hits.length; this.findI = st.i; }
            if (!this._gripDrag) { this.grip = null; this._gripEl = null; } // A578 · текст сдвинул блоки — ручка встанет заново при движении мыши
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
            if (this.htmlMode) this.toggleHtml(); // A577 · правки кода — в текст до сохранения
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
            this.menu = null; this.pop = null; this.slash = null; this._comparePos = null;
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
            if (this.htmlMode) { this.bar = null; this.bubble = null; this.slash = null; this.plusY = null; return; } // A577 · в коде панели не нужны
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
                if (sel instanceof NodeSelection && ['image', 'figureImage', 'embed', 'gallery', 'compare'].includes(sel.node.type.name)) {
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
                    this.bar = { ...bar, mw: paper.width - bar.x - 8, size: sel.node?.attrs?.size || null, align: sel.node?.attrs?.align || null, view: sel.node?.attrs?.view || null, yt: sel.node?.attrs?.type === 'youtube' }; // не шире листа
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
            return cfg.blocks.filter((b) => !(table && ['table', 'gallery', 'youtube', 'product', 'columns'].includes(b.id)) && (!q || b.keys.includes(q))).map((b) => b.id);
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
            if (mod && !e.altKey && (e.code === 'KeyF' || e.code === 'KeyH') && !e.shiftKey) { e.preventDefault(); this.openFind(e.code === 'KeyH'); return true; } // A578 · Ctrl+F — поиск в тексте статьи, Ctrl+H — с заменой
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
            else if (id === 'columns') {
                const col = { type: 'column', content: [{ type: 'paragraph' }] };
                c.insertContent({ type: 'columns', attrs: { count: 2 }, content: [col, col] }).run();
                const $f = editor.state.selection.$from; // курсор — в первую колонку
                for (let d = $f.depth; d > 0; d--) if ($f.node(d).type.name === 'columns') return editor.chain().setTextSelection($f.start(d) + 2).run();
                return;
            } else if (id === 'button') {
                const from = editor.state.selection.from;
                c.insertContent({ type: 'text', text: 'Подробнее', marks: [{ type: 'link', attrs: { href: '#', button: 'yes' } }] }).setTextSelection({ from, to: from + 9 }).run();
                return this.openLink();
            } else if (id === 'details') {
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
            if (kind === 'embed') { this.embedQ = ''; this.embedItems = []; if (!this._comparePos) { this.embedPick = []; this.embedView = 'row'; } this.embedSearch(); }
            this.pop = { kind, x: Math.max(8, Math.min(c.left - paper.left, paper.width - (kind === 'embed' ? 468 : 348))), y: c.bottom + 8 - paper.top };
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
            if (atom && ['image', 'figureImage', 'gallery', 'embed', 'compare'].includes(atom.type.name)) {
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
            const it = (id, label, icon, extra = {}) => ({ id, label, icon, sw: extra.sw || '', mk: !!extra.mk, on: !!extra.on, bad: !!extra.bad, disabled: !!extra.disabled, kbd: extra.kbd ? k(extra.kbd) : '' }); // Alpine :disabled=undefined ставит disabled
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
                const { size, align } = sel.node.attrs; // A577
                g.push({ title: 'Размер', row: 'text', items: [it('size:', 'Во всю колонку', null, { on: !size }), it('size:m', 'Половина', null, { on: size === 'm' }), it('size:s', 'Треть', null, { on: size === 's' })] });
                g.push({ title: 'Обтекание текстом', row: 'text', items: [it('float:', 'Нет', null, { on: !align }), it('float:left', 'Слева', null, { on: align === 'left' }), it('float:right', 'Справа', null, { on: align === 'right' })] });
            } else if (kind === 'gallery') {
                g.push({ title: 'Галерея', row: 'text', items: [['grid', 'Авто'], ['grid-2', '2'], ['grid-3', '3'], ['masonry', 'Мозаика'], ['slider', 'Слайдер']]
                    .map(([v, t]) => it('layout:' + v, t, null, { on: sel.node.attrs.layout === v })) });
                g.push({ items: [it('gadd', 'Добавить картинки', 'image')] });
            } else if (kind === 'embed') {
                const yt = sel.node.attrs.type === 'youtube';
                g.push({ title: yt ? 'Видео' : 'Живая карточка', row: yt ? null : 'text', items: yt ? [] : [it('view:row', 'Строка', null, { on: !sel.node.attrs.view }), it('view:card', 'Карточка', null, { on: sel.node.attrs.view === 'card' })] });
            } else if (kind === 'compare') {
                g.push({ title: 'Сравнение', items: [it('compare-edit', 'Изменить состав', 'pen')] });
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
                // A577 · цвет текста и маркера — из палитры сайта
                const tc = editor.getAttributes('textColor').color, hc = this.is('highlight') ? (editor.getAttributes('highlight').color || 'yellow') : null;
                const names = { brand: 'фирменный', green: 'зелёный', orange: 'оранжевый', red: 'красный', gray: 'серый' };
                g.push({ title: 'Цвет текста', row: 'swatch', items: [it('color:', 'Обычный', null, { on: !tc, sw: 'none' }), ...COLORS.map((c) => it('color:' + c, 'Текст: ' + names[c], null, { on: tc === c, sw: c }))] });
                g.push({ title: 'Маркер', row: 'swatch', items: [it('mark:', 'Без маркера', null, { on: !hc, sw: 'none' }), it('mark:yellow', 'Маркер: обычный', null, { on: hc === 'yellow', sw: 'yellow', mk: true }), ...COLORS.map((c) => it('mark:' + c, 'Маркер: ' + names[c], null, { on: hc === c, sw: c, mk: true }))] });
                if (this.is('link')) g.push({ items: [it('button', 'Ссылка-кнопка', 'link', { on: !!editor.getAttributes('link').button })] });
                const cols = this.colsCtx();
                if (cols) g.push({ title: 'Колонки', items: [it('cc-add', 'Добавить колонку', 'col-right', { disabled: cols.node.childCount >= 3 }), it('cc-del', 'Убрать эту колонку', 'col-del', { bad: true }), it('cc-unwrap', 'Разобрать колонки', 'cols-even')] });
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
            // A577
            if (id.startsWith('color:')) return run((c) => (id.slice(6) ? c.setMark('textColor', { color: id.slice(6) }) : c.unsetMark('textColor')));
            if (id.startsWith('mark:')) return run((c) => (id.slice(5) ? c.setMark('highlight', { color: id.slice(5) === 'yellow' ? null : id.slice(5) }) : c.unsetMark('highlight')));
            if (id.startsWith('size:') || id.startsWith('float:')) return this.imgLayout(id);
            if (id.startsWith('view:')) return this.embedViewSet(id.slice(5)); // A578
            if (id === 'compare-edit') return this.editCompare();
            switch (id) {
                case 'link': return this.openLink();
                case 'button': return this.toggleButton();
                case 'cc-add': return this.colAdd();
                case 'cc-del': return this.colDel();
                case 'cc-unwrap': return this.colUnwrap();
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

        // ── A577 · Картинка: размер и обтекание ──────────────
        imgLayout(id) {
            const sel = editor.state.selection;
            if (!(sel instanceof NodeSelection)) return;
            const [k, v] = id.split(':');
            const a = { ...sel.node.attrs };
            if (k === 'size') { a.size = v || null; if (!a.size) a.align = null; } // во всю колонку обтекать нечему
            else { a.align = v || null; if (a.align && !a.size) a.size = 'm'; }
            editor.chain().focus().updateAttributes(sel.node.type.name, { size: a.size, align: a.align }).setNodeSelection(sel.from).run();
        },
        isButton() { this.tick; return !!editor?.getAttributes('link').button; },
        toggleButton() { editor.chain().focus().extendMarkRange('link').updateAttributes('link', { button: editor.getAttributes('link').button ? null : 'yes' }).run(); },

        // ── A577 · Колонки ──────────────────────────────────
        colsCtx() {
            const $f = editor?.state.selection.$from;
            if (!$f) return null;
            for (let d = $f.depth; d > 0; d--) if ($f.node(d).type.name === 'columns') return { pos: $f.before(d), node: $f.node(d), idx: $f.index(d) };
            return null;
        },
        colAdd() {
            const c = this.colsCtx();
            if (!c || c.node.childCount >= 3) return;
            const { state, view } = editor, n = state.schema.nodes;
            const tr = state.tr.insert(c.pos + c.node.nodeSize - 1, n.column.create(null, n.paragraph.create()));
            tr.setNodeMarkup(c.pos, undefined, { count: c.node.childCount + 1 });
            view.dispatch(tr); view.focus();
        },
        colDel() {
            const c = this.colsCtx();
            if (!c) return;
            if (c.node.childCount <= 2) { // из двух одна — это уже не колонки: оставшийся текст встаёт на место блока
                const rest = c.node.child(1 - c.idx).content;
                editor.view.dispatch(editor.state.tr.replaceWith(c.pos, c.pos + c.node.nodeSize, rest));
                return editor.view.focus();
            }
            let start = c.pos + 1;
            for (let i = 0; i < c.idx; i++) start += c.node.child(i).nodeSize;
            const tr = editor.state.tr.delete(start, start + c.node.child(c.idx).nodeSize);
            tr.setNodeMarkup(c.pos, undefined, { count: c.node.childCount - 1 });
            editor.view.dispatch(tr); editor.view.focus();
        },
        colUnwrap() {
            const c = this.colsCtx();
            if (!c) return;
            const blocks = [];
            c.node.forEach((col) => col.forEach((b) => blocks.push(b)));
            editor.view.dispatch(editor.state.tr.replaceWith(c.pos, c.pos + c.node.nodeSize, blocks));
            editor.view.focus();
        },

        // ── A577 · HTML-код ─────────────────────────────────
        toggleHtml() {
            if (!this.htmlMode) {
                this.htmlText = editor.getHTML().replace(/(<\/(p|h[234]|ul|ol|li|blockquote|table|thead|tbody|tr|figure|aside|details|summary|pre|div)>|<hr>|<img [^>]*>|<(table|tbody|tr|ul|ol|details|aside|div)( [^>]*)?>)/g, '$1\n').replace(/\n+/g, '\n');
                this.htmlMode = true;
                this.menu = null; this.bar = null; this.bubble = null;
                return this.$nextTick(() => { const t = this._paper.querySelector('.ed-html'); if (!t) return; this.grow(t); t.focus(); t.setSelectionRange(0, 0); }); // высота по коду, курсор в начало
            }
            editor.commands.setContent(this.htmlText.replace(/>\n</g, '><'), { emitUpdate: true });
            this.htmlMode = false;
        },

        // ── A576 · Блок целиком: переставить, повторить, удалить ──
        // ── A578 · Поиск с заменой ──────────────────────────
        openFind(replace = false) {
            const { state } = editor;
            const sel = state.selection;
            const picked = !sel.empty && !(sel instanceof NodeSelection) ? state.doc.textBetween(sel.from, sel.to, ' ').slice(0, 100) : '';
            this.find = { q: picked || this.find?.q || '', r: this.find?.r || '', replace: replace || !!this.find?.replace };
            this.findRun(0);
            this.$nextTick(() => { const el = this._toolbar.querySelector(replace && this.find.q ? '[x-ref=findR]' : '[x-ref=findQ]'); el?.focus(); el?.select(); });
        },
        findRun(i = this.findI, jump = false) {
            const { view } = editor;
            view.dispatch(view.state.tr.setMeta(findKey, { q: this.find?.q || '', i }).setMeta('addToHistory', false));
            const st = findKey.getState(view.state);
            this.findN = st.hits.length; this.findI = st.i;
            const h = st.hits[st.i];
            if (jump && h) {
                view.dispatch(view.state.tr.setSelection(TextSelection.create(view.state.doc, h.from, h.to)).setMeta('addToHistory', false));
                view.domAtPos(h.from).node?.parentElement?.scrollIntoView?.({ block: 'center', behavior: 'smooth' }); // курсор в поле поиска — лист сам к совпадению не прокрутится
            }
        },
        findStep(d) {
            if (!this.findN) return;
            this.findRun((this.findI + d + this.findN) % this.findN, true);
        },
        replaceOne() {
            const st = findKey.getState(editor.state), h = st.hits[st.i];
            if (!h) return;
            const r = this.find.r;
            editor.view.dispatch(r ? editor.state.tr.insertText(r, h.from, h.to) : editor.state.tr.delete(h.from, h.to));
            this.findRun(st.i, true); // следующее совпадение встаёт на место заменённого
        },
        replaceAll() {
            const st = findKey.getState(editor.state);
            if (!st.hits.length) return;
            const tr = editor.state.tr, r = this.find.r;
            [...st.hits].reverse().forEach((h) => (r ? tr.insertText(r, h.from, h.to) : tr.delete(h.from, h.to)));
            editor.view.dispatch(tr);
            const n = st.hits.length;
            this.findRun(0);
            this.toast(`Заменено: ${n}`);
        },
        closeFind() {
            this.find = null;
            editor.view.dispatch(editor.state.tr.setMeta(findKey, { q: '' }).setMeta('addToHistory', false));
            this.findN = 0;
            editor.commands.focus();
        },

        // ── A578 · Ручка блока ──────────────────────────────
        gripBlock(el) {
            const root = editor.view.dom;
            while (el && el.parentNode !== root) el = el.parentNode;
            return el && el.nodeType === 1 ? el : null;
        },
        gripAt(e) {
            if (this.htmlMode || matchMedia('(pointer: coarse)').matches || this._gripDrag) return;
            const el = this.gripBlock(e.target);
            if (!el || el === this._gripEl) return;
            const { view } = editor;
            let pos;
            try { pos = view.state.doc.resolve(view.posAtDOM(el, 0)); } catch { return; }
            const at = pos.depth ? pos.before(1) : pos.pos;
            const node = view.state.doc.nodeAt(at);
            if (!node || (node.type.name === 'paragraph' && !node.content.size)) { this.grip = null; this._gripEl = null; return; } // у пустой строки свой «+»
            this._gripEl = el;
            const r = el.getBoundingClientRect(), paper = this._paper.getBoundingClientRect();
            const line = parseFloat(getComputedStyle(el).lineHeight) || 28;
            this.grip = { pos: at, x: Math.max(2, r.left - paper.left - 30), y: r.top - paper.top + Math.min(line, r.height) / 2 - 12 };
        },
        gripStart(e) {
            const g = this.grip;
            if (!g) return;
            const { view, state } = editor;
            const node = state.doc.nodeAt(g.pos);
            if (!node) return;
            const sel = NodeSelection.create(state.doc, g.pos);
            view.dispatch(state.tr.setSelection(sel));
            const slice = sel.content();
            const { dom, text } = view.serializeForClipboard(slice);
            e.dataTransfer.clearData();
            e.dataTransfer.setData('text/html', dom.innerHTML);
            e.dataTransfer.setData('text/plain', text);
            e.dataTransfer.effectAllowed = 'copyMove';
            if (this._gripEl) e.dataTransfer.setDragImage(this._gripEl, 0, 0);
            view.dragging = { slice, move: true };
            this._gripDrag = true;
            this._gripEl?.classList.add('ed-dragging');
        },
        gripEnd() {
            this._gripDrag = false;
            this._gripEl?.classList.remove('ed-dragging');
            this._gripEl = null;
            this.grip = null;
        },
        gripMenu() {
            const el = this._gripEl;
            if (!this.grip || !el) return;
            const r = el.getBoundingClientRect();
            this.openMenu({ clientX: r.left + 4, clientY: r.top + 6, target: el, shiftKey: false, preventDefault() {} });
        },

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
                    : c.extendMarkRange('link').setLink({ href, button: editor.getAttributes('link').button || null }).run(); // A577 · кнопка остаётся кнопкой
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

        // ── A578 · Живые карточки: вид продукта, поиск или витрина вида, строка / карточка / сравнение ──
        async embedSearch() {
            const q = this.embedQ.trim();
            if (q.length < 2 && !this.embedType) { this.embedItems = []; return; }
            const url = new URL(cfg.lookupUrl, location.href);
            if (q) url.searchParams.set('q', q);
            if (this.embedType) { url.searchParams.set('type', this.embedType); url.searchParams.set('browse', '1'); }
            this.embedBusy = true;
            try {
                const d = await (await fetch(url, { headers: { Accept: 'application/json' } })).json();
                if (this.embedQ.trim() === q) this.embedItems = d.items.filter((i) => i.embeddable);
                d.items.forEach((i) => (this.linkItems[i.key] = i));
            } catch {}
            this.embedBusy = false;
        },
        embedTab(t) { this.embedType = this.embedType === t ? '' : t; this.embedSearch(); this._paper.querySelector('[x-ref="pop_embed"]')?.focus(); },
        pickEmbed(item) {
            if (this.embedView !== 'compare') return this.insertEmbed(item);
            const i = this.embedPick.indexOf(item.key);
            if (i >= 0) this.embedPick.splice(i, 1);
            else if (this.embedPick.length < 4) this.embedPick.push(item.key);
            else this.toast('В сравнении — до четырёх продуктов');
        },
        insertEmbed(item) {
            const [type, ...rest] = item.key.split(':');
            editor.chain().focus().insertContent({ type: 'embed', attrs: { type, slug: rest.join(':'), view: this.embedView === 'card' ? 'card' : null } }).run();
            this.addLink(item);
            this.pop = null;
        },
        insertCompare() {
            if (this.embedPick.length < 2) return this.toast('Отметьте два-четыре продукта');
            const node = { type: 'compare', attrs: { items: [...this.embedPick] } };
            const c = editor.chain().focus();
            if (this._comparePos != null) c.setNodeSelection(this._comparePos).deleteSelection();
            c.insertContent(node).run();
            this.embedPick.forEach((k) => this.linkItems[k] && this.addLink(this.linkItems[k]));
            this._comparePos = null;
            this.pop = null;
        },
        editCompare() { // состав сравнения: та же панель выбора с отмеченными продуктами
            const sel = editor.state.selection;
            if (!(sel instanceof NodeSelection) || sel.node.type.name !== 'compare') return;
            this._comparePos = sel.from;
            this.embedPick = [...sel.node.attrs.items]; this.embedView = 'compare';
            this.lookup('', this.embedPick); // подписи отмеченных
            this.openPop('embed');
        },
        embedViewSet(v) {
            const sel = editor.state.selection;
            if (sel instanceof NodeSelection && sel.node.type.name === 'embed') editor.chain().focus().updateAttributes('embed', { view: v === 'card' ? 'card' : null }).setNodeSelection(sel.from).run();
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
