(() => {
    'use strict';

    // Persian and Arabic-Indic digits -> ASCII, then drop everything else.
    const digits = (value) => value
        .replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 0x06f0)
        .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x0660)
        .replace(/\D/g, '');

    const tabs = [...document.querySelectorAll('.mfa-tab')];

    const focusActive = () => {
        const field = document.querySelector('.mfa-panel.is-active input:not([type="hidden"]):not(:disabled)');
        field?.focus({ preventScroll: true });
    };

    const select = (tab) => {
        tabs.forEach((item) => {
            const on = item === tab;
            item.setAttribute('aria-selected', String(on));
            item.tabIndex = on ? 0 : -1;
            document.getElementById(item.getAttribute('aria-controls'))?.classList.toggle('is-active', on);
        });
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => { select(tab); focusActive(); });
        tab.addEventListener('keydown', (event) => {
            // RTL: the next tab is on the left.
            const step = { ArrowLeft: 1, ArrowRight: -1 }[event.key];
            if (!step) return;
            event.preventDefault();
            const next = tabs[(index + step + tabs.length) % tabs.length];
            select(next);
            next.focus();
        });
    });

    // Six-cell one-time code. A single real input keeps paste and SMS/keychain autofill working.
    document.querySelectorAll('[data-otp]').forEach((input) => {
        const cells = [...input.parentElement.querySelectorAll('.mfa-cells i')];
        const paint = () => {
            cells.forEach((cell, i) => {
                cell.textContent = input.value[i] || '';
                cell.classList.toggle('is-filled', i < input.value.length);
                cell.classList.toggle('is-next', i === Math.min(input.value.length, cells.length - 1));
            });
        };
        let autoSent = false;
        const accept = (raw) => {
            input.value = digits(raw).slice(0, 6);
            paint();
            if (input.value.length === 6 && !autoSent) {
                autoSent = true;
                input.form.requestSubmit?.();
            }
        };
        input.addEventListener('input', () => accept(input.value));
        // maxlength would truncate "123 456" before we can clean it.
        input.addEventListener('paste', (event) => {
            event.preventDefault();
            accept(event.clipboardData.getData('text'));
        });
        const caretToEnd = () => input.setSelectionRange(input.value.length, input.value.length);
        input.addEventListener('focus', caretToEnd);
        input.addEventListener('click', caretToEnd);
        paint();
    });

    document.querySelectorAll('[data-recovery]').forEach((input) => {
        const format = (raw) => {
            input.value = digits(raw).slice(0, 16).replace(/(\d{4})(?=\d)/g, '$1-');
        };
        input.addEventListener('input', () => format(input.value));
        input.addEventListener('paste', (event) => {
            event.preventDefault();
            format(event.clipboardData.getData('text'));
        });
    });

    // Prevent double submits (each extra request would count as a failed attempt).
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.busy) { event.preventDefault(); return; }
            form.dataset.busy = '1';
            form.querySelector('.mfa-submit')?.classList.add('is-loading');
        });
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) window.location.replace(window.location.href);
    });

    const clock = (s) => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
    const countdown = (seconds, tick, done) => {
        const end = Date.now() + seconds * 1000;
        const timer = setInterval(() => {
            const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
            tick(left);
            if (left === 0) { clearInterval(timer); done(); }
        }, 250);
    };

    document.querySelectorAll('[data-countdown]').forEach((el) => {
        countdown(Number(el.dataset.countdown), (left) => { el.textContent = clock(left); }, () => {
            if ('reload' in el.dataset) window.location.replace(window.location.href);
            else el.textContent = el.dataset.expired || clock(0);
        });
    });

    document.querySelectorAll('[data-cooldown]').forEach((button) => {
        const label = button.textContent;
        countdown(Number(button.dataset.cooldown),
            (left) => { button.textContent = `${label} (${left.toLocaleString('fa-IR')})`; },
            () => { button.textContent = label; button.disabled = false; });
    });

    // Time left in the current TOTP window, based on server time.
    document.querySelectorAll('[data-totp-ring]').forEach((ring) => {
        const offset = Number(ring.dataset.now) * 1000 - Date.now();
        const bar = ring.querySelector('.mfa-ring-bar');
        const label = ring.querySelector('b');
        const update = () => {
            const left = 30 - (((Date.now() + offset) / 1000) % 30);
            bar.style.strokeDashoffset = String(100 - (left / 30) * 100);
            label.textContent = Math.ceil(left).toLocaleString('fa-IR');
            ring.classList.toggle('is-ending', left <= 7);
        };
        update();
        setInterval(update, 250);
    });

    focusActive();
})();
