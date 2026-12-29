/**
 * Live updates: ask the API again every few seconds, but only while the
 * tab is visible. Returns a stop() function the page calls when it closes.
 */
export function every(ms, task) {
    let stopped = false;
    const tick = () => { if (!stopped && !document.hidden) task(); };
    const id = setInterval(tick, ms);
    const onVisible = () => { if (!document.hidden) tick(); };
    document.addEventListener('visibilitychange', onVisible);
    return () => { stopped = true; clearInterval(id); document.removeEventListener('visibilitychange', onVisible); };
}

/** The data-hl keys inside an element (used to spot rows that are new). */
export const keysIn = (el) => [...el.querySelectorAll('[data-hl]')].map((n) => n.dataset.hl);

/** Rows whose data-hl was not there before: they light up; returns them. */
export function markNew(el, before) {
    const added = [];
    el.querySelectorAll('[data-hl]').forEach((n) => {
        if (!before.includes(n.dataset.hl)) {
            n.classList.remove('cc-highlight'); void n.offsetWidth; n.classList.add('cc-highlight');
            added.push(n);
        }
    });
    return added;
}

// A soft two-note chime made in code (no sound file). Browsers allow sound only after one click.
let audio = null;
document.addEventListener('click', function unlock() {
    try { audio ||= new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) { /* no sound */ }
    document.removeEventListener('click', unlock);
});
export function chime() {
    try {
        audio ||= new (window.AudioContext || window.webkitAudioContext)();
        if (audio.state === 'suspended') audio.resume();
        [[659.25, 0], [880, 0.16]].forEach(([f, d]) => {
            const o = audio.createOscillator(), g = audio.createGain(), t0 = audio.currentTime + d;
            o.type = 'sine'; o.frequency.value = f;
            g.gain.setValueAtTime(0.0001, t0);
            g.gain.exponentialRampToValueAtTime(0.18, t0 + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.6);
            o.connect(g); g.connect(audio.destination); o.start(t0); o.stop(t0 + 0.65);
        });
    } catch (e) { /* sound is a bonus; never break the page */ }
}
