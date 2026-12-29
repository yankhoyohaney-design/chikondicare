/*
 * Waiting-room TV screen (display.html?key=...). Owner: Yankho.
 *
 * Asks GET /api/display?key=... every 4 seconds. Each call is identified by
 * "appointment id @ called time", so pressing "Call again" announces again.
 * New calls are queued and announced one at a time: the hero flashes, a
 * three-note chime plays, and the browser's speech engine reads the call.
 */
import { API_BASE } from './core/api.js';

(function () {
    'use strict';

    var key = new URLSearchParams(location.search).get('key') || '';
    var feed = API_BASE + '/display?key=' + encodeURIComponent(key);
    var seen = {};           // call keys already announced
    var queue = [];          // calls waiting to be announced
    var busy = false, started = false;
    var audio = null;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }
    function keyOf(c) { return c.id + '@' + c.at; }

    // ---------- Clock ----------
    function tick() {
        var d = new Date();
        document.getElementById('tv-time').textContent =
            String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
        document.getElementById('tv-date').textContent =
            d.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    }
    setInterval(tick, 1000); tick();

    // ---------- Sound ----------
    function chime() {
        if (!audio) return;
        [[523.25, 0], [659.25, 0.22], [783.99, 0.44]].forEach(function (n) {
            var o = audio.createOscillator(), g = audio.createGain(), t0 = audio.currentTime + n[1];
            o.type = 'sine'; o.frequency.value = n[0];
            g.gain.setValueAtTime(0.0001, t0);
            g.gain.exponentialRampToValueAtTime(0.35, t0 + 0.03);
            g.gain.exponentialRampToValueAtTime(0.0001, t0 + 1.1);
            o.connect(g); g.connect(audio.destination);
            o.start(t0); o.stop(t0 + 1.2);
        });
    }
    function speak(text, done) {
        if (!started || !('speechSynthesis' in window)) { setTimeout(done, 3500); return; }
        var u = new SpeechSynthesisUtterance(text);
        u.lang = 'en-GB'; u.rate = 0.88; u.pitch = 1;
        var finished = false, end = function () { if (!finished) { finished = true; done(); } };
        u.onend = end; u.onerror = end;
        setTimeout(end, 9000);           // never get stuck if the voice engine stalls
        window.speechSynthesis.cancel();
        window.speechSynthesis.speak(u);
    }

    // ---------- Rendering ----------
    function showHero(c, flash) {
        var hero = document.getElementById('tv-hero');
        document.getElementById('tv-hero-name').textContent = c ? c.label : ' ';
        document.getElementById('tv-hero-room').textContent = c ? 'Please go to ' + c.room + ' — ' + c.doctor : 'Patients will be called here';
        if (flash) { hero.classList.remove('is-calling'); void hero.offsetWidth; hero.classList.add('is-calling'); }
    }

    function renderCalls(calls) {
        var list = document.getElementById('tv-calls');
        list.innerHTML = '';
        calls.slice(0, 6).forEach(function (c, i) {
            var li = el('li', i === 0 ? 'is-latest' : '');
            li.appendChild(el('span', 'tv-call-name', c.label));
            li.appendChild(el('span', 'tv-call-room', c.room));
            list.appendChild(li);
        });
        if (!calls.length) list.appendChild(el('li', 'tv-empty', 'No calls yet today'));
    }

    function renderDoctors(doctors) {
        var box = document.getElementById('tv-doctors');
        box.innerHTML = '';
        doctors.forEach(function (d) {
            var card = el('article', 'tv-doc' + (d.serving ? ' is-busy' : ''));
            var head = el('div', 'tv-doc-head');
            head.appendChild(el('span', 'tv-doc-room', d.room));
            head.appendChild(el('span', 'tv-doc-name', d.name));
            card.appendChild(head);

            var now = el('div', 'tv-doc-now');
            now.appendChild(el('span', 'tv-doc-label', 'With the doctor'));
            now.appendChild(el('span', 'tv-doc-patient', d.serving || '—'));
            card.appendChild(now);

            var next = el('div', 'tv-doc-next');
            next.appendChild(el('span', 'tv-doc-label', 'Next'));
            if (d.next.length) d.next.forEach(function (n) { next.appendChild(el('span', 'tv-chip', n)); });
            else next.appendChild(el('span', 'tv-doc-muted', 'Nobody waiting'));
            card.appendChild(next);

            var foot = el('div', 'tv-doc-foot');
            foot.appendChild(el('span', '', d.waiting + ' waiting'));
            foot.appendChild(el('span', '', d.seen + ' seen today'));
            card.appendChild(foot);
            box.appendChild(card);
        });
        box.dataset.count = doctors.length;
    }

    function render(board, announce) {
        renderDoctors(board.doctors);
        renderCalls(board.calls);
        document.getElementById('tv-waiting').textContent = board.waiting;

        // Oldest new call first, so announcements play in the order doctors pressed Call.
        board.calls.slice().reverse().forEach(function (c) {
            var k = keyOf(c);
            if (seen[k]) return;
            seen[k] = true;
            if (announce) queue.push(c);
        });
        // "Now calling" shows the newest call that is still with the doctor; it clears when the consultation ends.
        if (!busy && !queue.length) {
            showHero(board.calls.filter(function (c) { return c.active; })[0] || null, false);
        }
        next();
    }

    function next() {
        if (busy || !queue.length) return;
        busy = true;
        var c = queue.shift();
        showHero(c, true);
        chime();
        setTimeout(function () {
            var first = c.label.split(' · ')[0];
            speak(first + ', please go to ' + c.room + '. ' + first + ', ' + c.room + '.', function () {
                setTimeout(function () { busy = false; next(); }, 1500);
            });
        }, 1300);
    }

    var first = true;
    function poll() {
        fetch(feed, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) {
                if (r.status === 403) { document.getElementById('tv-key-error').hidden = false; throw new Error('key'); }
                if (!r.ok) throw new Error(r.status);
                return r.json();
            })
            .then(function (b) {
                document.getElementById('tv-offline').hidden = true;
                document.getElementById('tv-key-error').hidden = true;
                document.getElementById('tv-clinic-name').textContent = b.clinic;
                // First load: calls already made are shown, not announced again.
                render(b, !first);
                first = false;
            })
            .catch(function (e) { if (e.message !== 'key') document.getElementById('tv-offline').hidden = false; });
    }

    poll();
    setInterval(poll, 4000);

    // ---------- Start overlay (browsers need one click before sound/fullscreen) ----------
    document.getElementById('tv-start-btn').addEventListener('click', function () {
        started = true;
        try { audio = new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) {}
        try { if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen(); } catch (e) {}
        if ('speechSynthesis' in window) { window.speechSynthesis.getVoices(); }
        document.getElementById('tv-start').classList.add('is-gone');
        chime();
    });

    // Keep the screen awake where supported.
    if (navigator.wakeLock) {
        var lock = function () { navigator.wakeLock.request('screen').catch(function () {}); };
        lock(); document.addEventListener('visibilitychange', function () { if (!document.hidden) lock(); });
    }
})();
