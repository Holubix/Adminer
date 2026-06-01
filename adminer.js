/**
 * Companion script for adminer-terminal.css
 * Enables random "glitch" animations on various text elements in Adminer with adminer-terminal.css.
 * 
 * @autor Antonín Holub
 */

(function () {
    var CANDIDATE_TAGS = ['td', 'th', 'a', 'h2', 'h3', 'legend', 'label', 'p', 'li', 'span', 'b', 'code'];
    var GLITCH_CLASS = 'js-terminal-glitch';
    var MIN_MS = 7000;
    var MAX_MS = 22000;

    function rand(min, max) {
        return Math.floor(Math.random() * (max - min + 1)) + min;
    }

    function pickCandidate() {
        var pool = [];
        for (var t = 0; t < CANDIDATE_TAGS.length; t++) {
            var els = document.querySelectorAll(CANDIDATE_TAGS[t]);
            for (var i = 0; i < els.length; i++) {
                var el = els[i];
                var text = el.textContent.trim();
                if (text.length > 1 && text.length < 80 && el.offsetParent !== null) {
                    pool.push(el);
                }
            }
        }
        return pool.length ? pool[Math.floor(Math.random() * pool.length)] : null;
    }

    function glitch() {
        var el = pickCandidate();
        if (el) {
            el.classList.add(GLITCH_CLASS);
            el.addEventListener('animationend', function () {
                el.classList.remove(GLITCH_CLASS);
            }, { once: true });
        }
        setTimeout(glitch, rand(MIN_MS, MAX_MS));
    }

    window.addEventListener('DOMContentLoaded', function () {
        setTimeout(glitch, rand(3000, 9000));
    });
})();
