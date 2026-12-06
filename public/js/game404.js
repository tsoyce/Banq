/*
 * A320 · Игра на странице 404: человечек ловит карты, монеты и плюшки, уворачивается от комиссий.
 * Свой canvas без зависимостей и без сборки (страницы ошибок живут без Vite, A67).
 * Файл грузится только после «Играть» (A321), рекорд — localStorage `banq.game404.best`.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-game]');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';

    var reduced = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var BEST_KEY = 'banq.game404.best';
    var MAX_LIVES = 3;

    // ── разметка ─────────────────────────────────────────────
    root.innerHTML =
        '<div class="g-hud" aria-live="polite">' +
        '<span>Счёт <b data-score>0</b></span>' +
        '<span class="g-lives" data-lives></span>' +
        '<span>Рекорд <b data-best>0</b></span>' +
        '</div>' +
        '<div class="g-stage">' +
        '<canvas role="img" aria-label="Игра: ловите карты, монеты и плюшки, уворачивайтесь от комиссий"></canvas>' +
        '<div class="g-over" data-over hidden><p data-over-title></p><button type="button" class="btn primary" data-again>Ещё раз</button></div>' +
        '</div>' +
        '<p class="g-help">' + (('ontouchstart' in window) ? 'Пальцем или наклоном' : '← → или мышью') + ' · комиссии не ловить · <button type="button" class="g-link" data-close>Закрыть</button></p>';

    var canvas = root.querySelector('canvas');
    var ctx = canvas.getContext('2d');
    var stage = root.querySelector('.g-stage');
    var elScore = root.querySelector('[data-score]');
    var elBest = root.querySelector('[data-best]');
    var elLives = root.querySelector('[data-lives]');
    var elOver = root.querySelector('[data-over]');
    var elOverTitle = root.querySelector('[data-over-title]');

    var best = 0;
    try { best = parseInt(localStorage.getItem(BEST_KEY), 10) || 0; } catch (e) {}
    elBest.textContent = best;

    // ── цвета темы ───────────────────────────────────────────
    var C = {};
    function readColors() {
        var s = getComputedStyle(document.documentElement);
        C.text = s.getPropertyValue('--text').trim() || '#0a0a0b';
        C.muted = s.getPropertyValue('--muted').trim() || '#6b6b75';
        C.line = s.getPropertyValue('--line').trim() || '#e4e4e8';
        // тёмная тема — по яркости фона: чёрный сюртук на тёмном фоне получает светлый контур
        var m = (s.getPropertyValue('--bg').trim() || '#fff').match(/^#(..)(..)(..)$/);
        C.dark = !!m && (parseInt(m[1], 16) + parseInt(m[2], 16) + parseInt(m[3], 16)) / 3 < 80;
    }
    readColors();
    new MutationObserver(readColors).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    if (window.matchMedia) {
        var mq = matchMedia('(prefers-color-scheme: dark)');
        if (mq.addEventListener) mq.addEventListener('change', readColors);
    }

    // ── размер ───────────────────────────────────────────────
    var W = 0, H = 0, dpr = 1;
    function resize() {
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = stage.clientWidth;
        H = stage.clientHeight;
        canvas.width = Math.round(W * dpr);
        canvas.height = Math.round(H * dpr);
        canvas.style.width = W + 'px';
        canvas.style.height = H + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        if (player) player.x = Math.max(PW / 2, Math.min(W - PW / 2, player.x));
    }

    // ── состояние ────────────────────────────────────────────
    var PW = 56;           // ширина человечка — и ширина «ловушки»
    var player, items, floats, sparks, score, lives, t, spawnIn, state, shake, hurt, catchAnim;
    var keys = { left: false, right: false };
    var pointerX = null, tilt = 0, lastTouch = 0;

    function reset() {
        player = { x: W / 2, vx: 0, face: 0 };
        items = []; floats = []; sparks = [];
        score = 0; lives = MAX_LIVES; t = 0; spawnIn = 0.6; shake = 0; hurt = 0; catchAnim = 0;
        elScore.textContent = '0';
        drawLives();
        elOver.hidden = true;
        state = 'play';
    }

    function drawLives() {
        var s = '';
        for (var i = 0; i < MAX_LIVES; i++) s += '<i class="' + (i < lives ? 'on' : '') + '"></i>';
        elLives.innerHTML = s;
        elLives.setAttribute('aria-label', 'Жизни: ' + lives);
    }

    // ── предметы ─────────────────────────────────────────────
    // good: очки; fee: −жизнь при поимке; card: −жизнь, если упала; bun: +жизнь
    var KINDS = {
        card: { pts: 10, r: 18 },
        coin: { pts: 5, r: 12 },
        bun: { pts: 25, r: 15 },
        fee: { pts: 0, r: 15 }
    };
    var CARD_COLORS = [
        ['#d45bb4', '#8f4fe8'], ['#8f4fe8', '#3f7fdc'], ['#3f7fdc', '#22b8cf'],
        ['#1f1f24', '#4b4b55'], ['#c9a227', '#f1d46b'], ['#0f9d77', '#22b8cf']
    ];

    function level() { return Math.min(12, t / 12); }

    function spawn() {
        var lv = level();
        var feeW = 16 + lv * 3.2, bunW = 4;
        var roll = Math.random() * (46 + 30 + feeW + bunW);
        var kind = roll < 46 ? 'card' : roll < 76 ? 'coin' : roll < 76 + feeW ? 'fee' : 'bun';
        var r = KINDS[kind].r;
        items.push({
            kind: kind,
            x: r + Math.random() * (W - 2 * r),
            y: -r * 2,
            vy: 110 + lv * 22 + Math.random() * 50,
            vx: kind === 'fee' && lv > 4 ? (Math.random() - .5) * 60 : 0,
            rot: (Math.random() - .5) * .6,
            vr: reduced ? 0 : (Math.random() - .5) * 2.4,
            col: CARD_COLORS[(Math.random() * CARD_COLORS.length) | 0]
        });
        spawnIn = Math.max(.32, .95 - lv * .055) * (.7 + Math.random() * .6);
    }

    function addFloat(x, y, text, color) {
        floats.push({ x: x, y: y, text: text, color: color, life: 1 });
    }

    function burst(x, y, color) {
        if (reduced) return;
        for (var i = 0; i < 10; i++) {
            var a = Math.random() * Math.PI * 2, v = 60 + Math.random() * 120;
            sparks.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v - 60, life: .6, color: color });
        }
    }

    function setScore(add) {
        score += add;
        elScore.textContent = score;
        if (score > best) {
            best = score;
            elBest.textContent = best;
            try { localStorage.setItem(BEST_KEY, String(best)); } catch (e) {}
        }
    }

    function loseLife(x, y, why) {
        lives--;
        drawLives();
        hurt = .5;
        if (!reduced) shake = .25;
        addFloat(x, y, why, '#e5484d');
        if (lives <= 0) gameOver();
    }

    function gameOver() {
        state = 'over';
        hurt = 0; shake = 0;
        elOverTitle.innerHTML = 'Счёт <b>' + score + '</b>' + (score > 0 && score >= best ? ' · рекорд' : '');
        elOver.hidden = false;
        root.querySelector('[data-again]').focus({ preventScroll: true });
    }

    // ── шаг ──────────────────────────────────────────────────
    function update(dt) {
        t += dt;
        // движение
        var dir = (keys.right ? 1 : 0) - (keys.left ? 1 : 0);
        var speed = Math.max(380, W * .9);
        var target;
        if (dir) {
            target = dir * speed;
            pointerX = null;
        } else if (pointerX !== null) {
            target = Math.max(-speed, Math.min(speed, (pointerX - player.x) * 12));
        } else if (tilt && Date.now() - lastTouch > 800) {
            target = Math.max(-1, Math.min(1, tilt / 22)) * speed;
        } else {
            target = 0;
        }
        player.vx += (target - player.vx) * Math.min(1, dt * 14);
        player.x += player.vx * dt;
        player.x = Math.max(PW / 2, Math.min(W - PW / 2, player.x));
        if (player.x <= PW / 2 || player.x >= W - PW / 2) player.vx = 0;
        player.face += (Math.max(-1, Math.min(1, player.vx / speed)) - player.face) * Math.min(1, dt * 10);

        spawnIn -= dt;
        if (spawnIn <= 0) spawn();

        var catchY = H - 74;     // руки подняты над шляпой
        for (var i = items.length - 1; i >= 0; i--) {
            var it = items[i];
            it.y += it.vy * dt;
            it.x += it.vx * dt;
            if (it.x < 14 || it.x > W - 14) it.vx = -it.vx;
            it.rot += it.vr * dt;
            var r = KINDS[it.kind].r;
            if (it.y + r * .6 >= catchY && it.y - r <= catchY + 26 && Math.abs(it.x - player.x) < PW / 2 + r * .7) {
                items.splice(i, 1);
                catchAnim = .18;
                if (it.kind === 'fee') {
                    loseLife(it.x, catchY - 20, 'комиссия');
                } else {
                    setScore(KINDS[it.kind].pts);
                    addFloat(it.x, catchY - 20, '+' + KINDS[it.kind].pts, it.kind === 'bun' ? '#d48a2a' : '#8f4fe8');
                    burst(it.x, catchY, it.kind === 'coin' ? '#e8b923' : it.col[0]);
                    if (it.kind === 'bun' && lives < MAX_LIVES) { lives++; drawLives(); }
                }
                if (state !== 'play') return;
                continue;
            }
            if (it.y - r > H) {
                items.splice(i, 1);
                if (it.kind === 'card') {
                    loseLife(it.x, H - 30, 'карта упала');
                    if (state !== 'play') return;
                }
            }
        }

        for (i = floats.length - 1; i >= 0; i--) {
            floats[i].life -= dt * 1.2;
            floats[i].y -= dt * 40;
            if (floats[i].life <= 0) floats.splice(i, 1);
        }
        for (i = sparks.length - 1; i >= 0; i--) {
            var p = sparks[i];
            p.life -= dt; p.x += p.vx * dt; p.y += p.vy * dt; p.vy += 400 * dt;
            if (p.life <= 0) sparks.splice(i, 1);
        }
        if (shake > 0) shake -= dt;
        if (hurt > 0) hurt -= dt;
        if (catchAnim > 0) catchAnim -= dt;
    }

    // ── рисование ────────────────────────────────────────────
    function rr(x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function drawCard(it) {
        var w = 36, h = 23;
        var g = ctx.createLinearGradient(-w / 2, -h / 2, w / 2, h / 2);
        g.addColorStop(0, it.col[0]); g.addColorStop(1, it.col[1]);
        ctx.fillStyle = g;
        rr(-w / 2, -h / 2, w, h, 4); ctx.fill();
        ctx.fillStyle = 'rgba(255,255,255,.85)';
        rr(-w / 2 + 5, -3, 7, 6, 1.5); ctx.fill();                   // чип
        ctx.fillStyle = 'rgba(255,255,255,.55)';
        ctx.fillRect(-w / 2 + 5, h / 2 - 6, 18, 2);                   // номер
        ctx.beginPath(); ctx.arc(w / 2 - 9, h / 2 - 6, 3.2, 0, 7); ctx.fill();
        ctx.beginPath(); ctx.arc(w / 2 - 5, h / 2 - 6, 3.2, 0, 7); ctx.fill();
    }

    function drawCoin() {
        var g = ctx.createRadialGradient(-4, -4, 2, 0, 0, 12);
        g.addColorStop(0, '#fff1a8'); g.addColorStop(.5, '#f1c232'); g.addColorStop(1, '#c48a12');
        ctx.fillStyle = g;
        ctx.beginPath(); ctx.arc(0, 0, 12, 0, 7); ctx.fill();
        ctx.strokeStyle = 'rgba(140,90,0,.5)'; ctx.lineWidth = 1.5;
        ctx.beginPath(); ctx.arc(0, 0, 8, 0, 7); ctx.stroke();
    }

    function drawBun() {
        var g = ctx.createRadialGradient(-4, -6, 2, 0, 0, 16);
        g.addColorStop(0, '#f6d08a'); g.addColorStop(1, '#c97a2b');
        ctx.fillStyle = g;
        ctx.beginPath(); ctx.ellipse(0, 0, 16, 12, 0, 0, 7); ctx.fill();
        ctx.strokeStyle = 'rgba(120,60,10,.55)'; ctx.lineWidth = 1.6; ctx.lineCap = 'round';
        ctx.beginPath(); ctx.arc(-3, 2, 7, -2.4, -0.4); ctx.stroke();  // завиток
        ctx.beginPath(); ctx.arc(3, 1, 4, 2, 4.6); ctx.stroke();
        ctx.fillStyle = 'rgba(255,255,255,.8)';
        for (var i = 0; i < 4; i++) { ctx.beginPath(); ctx.arc(-8 + i * 5, -6 + (i % 2) * 2, 1, 0, 7); ctx.fill(); } // сахар
    }

    function drawFee() {
        ctx.fillStyle = '#e5484d';
        ctx.beginPath();                                              // ценник
        ctx.moveTo(-14, -10); ctx.lineTo(8, -10); ctx.lineTo(16, 0); ctx.lineTo(8, 10); ctx.lineTo(-14, 10);
        ctx.closePath(); ctx.fill();
        ctx.fillStyle = 'rgba(255,255,255,.9)';
        ctx.beginPath(); ctx.arc(9, 0, 2, 0, 7); ctx.fill();
        ctx.fillStyle = '#fff';
        ctx.font = '700 14px Onest, system-ui, sans-serif';
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillText('%', -3, 1);
    }

    // Человечек: широкополая шляпа, пейсы, борода, чёрный сюртук, белая рубашка, цицит. Добродушный, без карикатуры.
    function drawPlayer() {
        var x = player.x, base = H - 6;
        var lean = player.face * .12;
        var step = Math.abs(player.vx) > 30 && !reduced ? Math.sin(t * 18) * 3 : 0;
        var up = catchAnim > 0 ? 3 : 0;
        var skin = '#f1c9a5', black = C.dark ? '#2c2c34' : '#16161a', coat = C.dark ? '#33333c' : '#1e1e24';
        var rim = C.dark ? 'rgba(255,255,255,.28)' : 0;

        ctx.save();
        ctx.translate(x, base);
        // тень
        ctx.fillStyle = 'rgba(0,0,0,.12)';
        ctx.beginPath(); ctx.ellipse(0, 2, 24, 4, 0, 0, 7); ctx.fill();
        ctx.rotate(lean);

        // ноги
        ctx.fillStyle = black;
        rr(-11, -18 - step, 9, 18 + step, 3); ctx.fill();
        rr(2, -18 + step, 9, 18 - step, 3); ctx.fill();
        // сюртук
        ctx.fillStyle = coat;
        rr(-17, -58, 34, 44, 9); ctx.fill();
        if (rim) { ctx.strokeStyle = rim; ctx.lineWidth = 1.2; ctx.stroke(); }
        // рубашка
        ctx.fillStyle = '#fafafa';
        ctx.beginPath(); ctx.moveTo(-6, -58); ctx.lineTo(6, -58); ctx.lineTo(0, -40); ctx.closePath(); ctx.fill();
        // цицит
        ctx.strokeStyle = '#fafafa'; ctx.lineWidth = 1.4; ctx.lineCap = 'round';
        ctx.beginPath();
        ctx.moveTo(-14, -18); ctx.lineTo(-15, -8);
        ctx.moveTo(-11, -18); ctx.lineTo(-11.5, -9);
        ctx.moveTo(14, -18); ctx.lineTo(15, -8);
        ctx.moveTo(11, -18); ctx.lineTo(11.5, -9);
        ctx.stroke();
        // руки вверх — ловят
        ctx.beginPath();
        ctx.moveTo(-14, -52); ctx.quadraticCurveTo(-26, -60, -24, -72 - up);
        ctx.moveTo(14, -52); ctx.quadraticCurveTo(26, -60, 24, -72 - up);
        if (rim) { ctx.strokeStyle = rim; ctx.lineWidth = 10.4; ctx.stroke(); }
        ctx.strokeStyle = coat; ctx.lineWidth = 8;
        ctx.stroke();
        ctx.fillStyle = skin;
        ctx.beginPath(); ctx.arc(-24, -74 - up, 4.5, 0, 7); ctx.fill();
        ctx.beginPath(); ctx.arc(24, -74 - up, 4.5, 0, 7); ctx.fill();

        // голова
        var hy = -68;
        ctx.fillStyle = skin;
        ctx.beginPath(); ctx.arc(0, hy, 11, 0, 7); ctx.fill();
        // борода
        ctx.fillStyle = '#5a3b26';
        ctx.beginPath();
        ctx.moveTo(-10, hy + 1);
        ctx.quadraticCurveTo(-10, hy + 18, 0, hy + 20);
        ctx.quadraticCurveTo(10, hy + 18, 10, hy + 1);
        ctx.quadraticCurveTo(6, hy + 7, 0, hy + 7);
        ctx.quadraticCurveTo(-6, hy + 7, -10, hy + 1);
        ctx.fill();
        // пейсы
        ctx.strokeStyle = '#5a3b26'; ctx.lineWidth = 2.2;
        ctx.beginPath();
        ctx.moveTo(-11, hy - 4); ctx.bezierCurveTo(-16, hy, -9, hy + 4, -14, hy + 9);
        ctx.moveTo(11, hy - 4); ctx.bezierCurveTo(16, hy, 9, hy + 4, 14, hy + 9);
        ctx.stroke();
        // лицо
        var blink = (t % 3.2) < .12;
        var ex = player.face * 1.5;
        ctx.fillStyle = '#2a1d14';
        if (blink) { ctx.fillRect(-5 + ex, hy - 2, 3.5, 1.2); ctx.fillRect(2 + ex, hy - 2, 3.5, 1.2); }
        else { ctx.beginPath(); ctx.arc(-3.5 + ex, hy - 1.5, 1.5, 0, 7); ctx.arc(3.5 + ex, hy - 1.5, 1.5, 0, 7); ctx.fill(); }
        ctx.strokeStyle = '#f7e3d0'; ctx.lineWidth = 1.4;
        ctx.beginPath();
        if (hurt > 0) ctx.arc(ex, hy + 6.5, 2.6, 3.4, 6.0);              // огорчился
        else ctx.arc(ex, hy + 3, 3.4, .5, 2.6);                         // улыбка
        ctx.stroke();
        // шляпа
        ctx.fillStyle = black;
        ctx.beginPath(); ctx.ellipse(0, hy - 8, 19, 4.5, 0, 0, 7); ctx.fill();
        rr(-10, hy - 22, 20, 15, 5); ctx.fill();
        if (rim) { ctx.strokeStyle = rim; ctx.lineWidth = 1.2; ctx.stroke(); ctx.beginPath(); ctx.ellipse(0, hy - 8, 19, 4.5, 0, 0, 7); ctx.stroke(); }
        ctx.fillStyle = '#2c2c33';
        ctx.fillRect(-10, hy - 11, 20, 2.5);

        ctx.restore();
    }

    function draw() {
        ctx.clearRect(0, 0, W, H);
        ctx.save();
        if (shake > 0) ctx.translate((Math.random() - .5) * 6, (Math.random() - .5) * 4);

        // земля
        ctx.strokeStyle = C.line; ctx.lineWidth = 1;
        ctx.beginPath(); ctx.moveTo(0, H - 4.5); ctx.lineTo(W, H - 4.5); ctx.stroke();

        for (var i = 0; i < items.length; i++) {
            var it = items[i];
            ctx.save();
            ctx.translate(it.x, it.y);
            ctx.rotate(it.rot);
            if (it.kind === 'card') drawCard(it);
            else if (it.kind === 'coin') drawCoin();
            else if (it.kind === 'bun') drawBun();
            else drawFee();
            ctx.restore();
        }

        drawPlayer();

        for (i = 0; i < sparks.length; i++) {
            ctx.globalAlpha = Math.max(0, sparks[i].life / .6);
            ctx.fillStyle = sparks[i].color;
            ctx.fillRect(sparks[i].x - 2, sparks[i].y - 2, 4, 4);
        }
        ctx.globalAlpha = 1;
        ctx.font = '700 15px Onest, system-ui, sans-serif';
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        for (i = 0; i < floats.length; i++) {
            ctx.globalAlpha = Math.max(0, floats[i].life);
            ctx.fillStyle = floats[i].color;
            ctx.fillText(floats[i].text, floats[i].x, floats[i].y);
        }
        ctx.globalAlpha = 1;
        ctx.restore();

        if (hurt > 0 && !reduced) {
            ctx.fillStyle = 'rgba(229,72,77,' + (hurt * .25) + ')';
            ctx.fillRect(0, 0, W, H);
        }
    }

    // ── цикл ─────────────────────────────────────────────────
    var raf = 0, last = 0;
    function frame(now) {
        raf = 0;
        if (state !== 'play') { draw(); return; }
        var dt = Math.min(.05, (now - last) / 1000 || 0);
        last = now;
        update(dt);
        draw();
        if (state === 'play') raf = requestAnimationFrame(frame);
    }
    function run() {
        if (raf) return;
        last = performance.now();
        raf = requestAnimationFrame(frame);
    }

    function pause() {
        if (state !== 'play') return;
        state = 'pause';
        elOverTitle.textContent = 'Пауза';
        root.querySelector('[data-again]').textContent = 'Дальше';
        elOver.hidden = false;
    }

    function again() {
        root.querySelector('[data-again]').textContent = 'Ещё раз';
        if (state === 'pause') { state = 'play'; elOver.hidden = true; }
        else reset();
        canvas.focus({ preventScroll: true });
        run();
    }

    // ── управление ───────────────────────────────────────────
    function key(e, down) {
        var k = e.code || e.key;
        if (k === 'ArrowLeft' || k === 'KeyA') keys.left = down;
        else if (k === 'ArrowRight' || k === 'KeyD') keys.right = down;
        else if (down && (k === 'Escape' || k === 'KeyP') && state === 'play') { pause(); return; }
        else return;
        if (state === 'play') e.preventDefault();
    }
    function onKeyDown(e) { key(e, true); }
    function onKeyUp(e) { key(e, false); }
    function pointer(e) {
        var r = canvas.getBoundingClientRect();
        pointerX = e.clientX - r.left;
        lastTouch = Date.now();
    }
    function onTilt(e) { if (e.gamma !== null) tilt = e.gamma; }
    function onHidden() { if (document.hidden) pause(); }

    canvas.tabIndex = 0;
    canvas.addEventListener('pointerdown', function (e) { pointer(e); canvas.setPointerCapture && canvas.setPointerCapture(e.pointerId); });
    canvas.addEventListener('pointermove', function (e) { if (e.pointerType === 'mouse' || e.buttons || e.pressure) pointer(e); });
    canvas.addEventListener('pointerup', function (e) { if (e.pointerType !== 'mouse') pointerX = null; });
    canvas.addEventListener('pointerleave', function () { pointerX = null; });
    document.addEventListener('keydown', onKeyDown);
    document.addEventListener('keyup', onKeyUp);
    document.addEventListener('visibilitychange', onHidden);
    window.addEventListener('blur', function () { keys.left = keys.right = false; });
    window.addEventListener('resize', function () { resize(); if (state !== 'play') draw(); });
    root.querySelector('[data-again]').addEventListener('click', again);
    root.querySelector('[data-close]').addEventListener('click', function () {
        state = 'closed';
        if (raf) cancelAnimationFrame(raf);
        document.removeEventListener('keydown', onKeyDown);
        document.removeEventListener('keyup', onKeyUp);
        document.removeEventListener('visibilitychange', onHidden);
        window.removeEventListener('deviceorientation', onTilt);
        root.innerHTML = '';
        root.hidden = true;
        delete root.dataset.ready;
        document.dispatchEvent(new CustomEvent('banq:game404-closed'));
    });

    // Наклон телефона: на iOS нужно разрешение — его спрашивает «Играть» (A321) до загрузки файла.
    if (window.DeviceOrientationEvent && ('ontouchstart' in window)) window.addEventListener('deviceorientation', onTilt);

    root.hidden = false;
    resize();
    reset();
    canvas.focus({ preventScroll: true });
    if (root.scrollIntoView) root.scrollIntoView({ block: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
    run();
})();
