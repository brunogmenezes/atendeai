/**
 * Decoração Natalina - AtendeAi
 * Pisca-pisca sutil no topo + flocos de neve leves em canvas + botão ligar/desligar.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'atendeai_natal_enabled';
    var prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var isDarkPage = document.body.classList.contains('natal-login-page');

    var lightsEl = null;
    var canvasEl = null;
    var ctx = null;
    var flakes = [];
    var rafId = null;
    var isRunning = false;
    var lastFrameTime = 0;
    var FRAME_INTERVAL = 42; // ~24 FPS (suave e ~60% menos CPU/GPU)

    function isEnabled() {
        try {
            var stored = localStorage.getItem(STORAGE_KEY);
            return stored === null ? true : stored === 'true';
        } catch (e) {
            return true;
        }
    }

    function saveEnabled(val) {
        try {
            localStorage.setItem(STORAGE_KEY, val ? 'true' : 'false');
        } catch (e) {
            // Ignora caso localStorage não esteja disponível
        }
    }

    function createLights() {
        if (lightsEl) return;
        lightsEl = document.createElement('div');
        lightsEl.className = 'natal-lights';
        lightsEl.setAttribute('aria-hidden', 'true');
        document.body.appendChild(lightsEl);
        populateBulbs();
    }

    function populateBulbs() {
        if (!lightsEl) return;
        var width = window.innerWidth || 1200;
        var spacing = width < 640 ? 38 : 48;
        var count = Math.max(8, Math.floor(width / spacing));
        var colors = ['red', 'gold', 'green', 'ice'];

        var frag = document.createDocumentFragment();
        for (var i = 0; i < count; i++) {
            var bulb = document.createElement('span');
            bulb.className = 'natal-bulb natal-bulb--' + colors[i % colors.length];
            bulb.style.animationDelay = ((i % 5) * 0.45).toFixed(2) + 's';
            frag.appendChild(bulb);
        }
        lightsEl.innerHTML = '';
        lightsEl.appendChild(frag);
    }

    function createSnowCanvas() {
        if (canvasEl || prefersReducedMotion) return;
        canvasEl = document.createElement('canvas');
        canvasEl.id = 'natal-snow-canvas';
        canvasEl.setAttribute('aria-hidden', 'true');
        document.body.appendChild(canvasEl);
        ctx = canvasEl.getContext('2d');
        resizeCanvas();
        initFlakes();
    }

    function resizeCanvas() {
        if (!canvasEl) return;
        canvasEl.width = window.innerWidth;
        canvasEl.height = window.innerHeight;
    }

    function initFlakes() {
        var count = isDarkPage ? 36 : 20;
        var w = canvasEl ? canvasEl.width : window.innerWidth;
        var h = canvasEl ? canvasEl.height : window.innerHeight;
        flakes = [];
        for (var i = 0; i < count; i++) {
            flakes.push({
                x: Math.random() * w,
                y: Math.random() * h,
                r: isDarkPage ? (1.4 + Math.random() * 2.2) : (1.5 + Math.random() * 2.0),
                vy: 0.35 + Math.random() * 0.65,
                vx: (Math.random() - 0.5) * 0.3,
                wobble: Math.random() * Math.PI * 2,
                wobbleSpeed: 0.008 + Math.random() * 0.015,
                opacity: isDarkPage ? (0.35 + Math.random() * 0.4) : (0.3 + Math.random() * 0.3)
            });
        }
    }

    function drawSnow(now) {
        if (!isRunning || !ctx || !canvasEl) return;
        if (document.hidden) {
            rafId = requestAnimationFrame(drawSnow);
            return;
        }
        if (now && lastFrameTime && (now - lastFrameTime) < FRAME_INTERVAL) {
            rafId = requestAnimationFrame(drawSnow);
            return;
        }
        lastFrameTime = now || 0;

        var w = canvasEl.width;
        var h = canvasEl.height;
        ctx.clearRect(0, 0, w, h);

        for (var i = 0; i < flakes.length; i++) {
            var f = flakes[i];
            f.wobble += f.wobbleSpeed;
            f.x += f.vx + Math.sin(f.wobble) * 0.25;
            f.y += f.vy;

            if (f.y > h + 6) {
                f.y = -6;
                f.x = Math.random() * w;
            }
            if (f.x > w + 6) f.x = -6;
            if (f.x < -6) f.x = w + 6;

            ctx.beginPath();
            ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
            if (isDarkPage) {
                ctx.fillStyle = 'rgba(255, 255, 255, ' + f.opacity.toFixed(2) + ')';
            } else {
                // Azul gelo suave para ficar visível tanto no fundo claro quanto na sidebar escura
                ctx.fillStyle = 'rgba(147, 197, 253, ' + f.opacity.toFixed(2) + ')';
            }
            ctx.fill();
        }

        rafId = requestAnimationFrame(drawSnow);
    }

    function startSnow() {
        if (prefersReducedMotion || isRunning) return;
        createSnowCanvas();
        if (!ctx) return;
        isRunning = true;
        rafId = requestAnimationFrame(drawSnow);
    }

    function stopSnow() {
        isRunning = false;
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        if (ctx && canvasEl) {
            ctx.clearRect(0, 0, canvasEl.width, canvasEl.height);
        }
    }

    function updateToggleButtons(enabled) {
        var btns = document.querySelectorAll('.natal-toggle-btn');
        for (var i = 0; i < btns.length; i++) {
            btns[i].setAttribute('aria-pressed', enabled ? 'true' : 'false');
            btns[i].innerHTML = enabled
                ? '<span aria-hidden="true">&#10052;</span> Clima de Natal: Ativo'
                : '<span aria-hidden="true">&#127876;</span> Ativar clima de Natal';
        }
    }

    function applyState(enabled) {
        if (enabled) {
            document.body.classList.remove('natal-off');
            createLights();
            startSnow();
        } else {
            document.body.classList.add('natal-off');
            stopSnow();
        }
        updateToggleButtons(enabled);
    }

    function init() {
        var enabled = isEnabled();
        applyState(enabled);

        var btns = document.querySelectorAll('.natal-toggle-btn');
        for (var i = 0; i < btns.length; i++) {
            btns[i].addEventListener('click', function () {
                var next = document.body.classList.contains('natal-off');
                saveEnabled(next);
                applyState(next);
            });
        }

        var resizeTimer = null;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                if (lightsEl) populateBulbs();
                if (canvasEl) resizeCanvas();
            }, 180);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
