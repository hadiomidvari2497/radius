(() => {
    'use strict';

    const t = window.__t || ((key) => key);
    const $ = (selector) => document.querySelector(selector);
    const form = $('#bx-form');
    const field = (name) => form.elements.namedItem(name);
    const item = (text, className) => {
        const li = document.createElement('li');
        li.textContent = text;
        if (className) li.className = className;
        return li;
    };
    const copy = (text) => {
        const area = document.createElement('textarea');
        area.value = text;
        document.body.append(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        return ok;
    };

    const random = (chars, length) => Array.from(window.crypto.getRandomValues(new Uint32Array(length)), (n) => chars[n % chars.length]).join('');
    const sets = {
        letters: 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
        numbers: '0123456789',
    };
    sets.mixed = sets.letters + sets.numbers + '!@#$%^&*';

    let total = 0;
    const update = () => {
        const mode = field('mode').value;
        const sample = [];
        const problems = [];
        let warning = '';

        if (mode === 'generate') {
            const numbered = field('use_number').checked;
            const wanted = Math.max(0, Math.min(5000, Number(field('count').value) || 0));
            const digits = Math.max(1, Math.min(6, Number(field('digits').value) || 4));
            const start = Math.max(0, Number(field('start').value) || 0);
            const name = (i) => field('prefix').value + (numbered ? String(start + i).padStart(digits, '0') : '');
            total = numbered ? wanted : Math.min(1, wanted);
            if (!numbered && wanted > 1) warning = $('#bx-warning').dataset.number;
            if (total > 0) sample.push(`${name(0)}  ${random(sets[field('pass_type').value], Math.max(6, Math.min(32, Number(field('pass_len').value) || 10)))}`);
            if (total > 1) sample.push(name(1));
            if (total > 2) sample.push('…', name(total - 1));
            field('digits').disabled = field('start').disabled = !numbered;
        } else {
            const seen = new Set();
            total = 0;
            field('accounts_list').value.split('\n').forEach((raw, index) => {
                const line = raw.trim();
                if (!line) return;
                const [user = '', pass = ''] = line.split(',').map((part) => part.trim().replace(/^"|"$/g, ''));
                const bad = !/^[a-zA-Z0-9_.\-]{3,64}$/.test(user) || !pass;
                if (bad || seen.has(user)) {
                    problems.push(t(bad ? 'bx_bad_line' : 'bx_dup_line', { n: index + 1 }));
                    return;
                }
                seen.add(user);
                total += 1;
                if (sample.length < 4) sample.push(user);
            });
            $('#bx-problems').replaceChildren(...problems.slice(0, 8).map((p) => item(p)));
        }

        const remaining = form.dataset.remaining;
        if (remaining !== '' && total > Number(remaining)) warning = $('#bx-warning').dataset.quota;
        $('#bx-total').textContent = total.toLocaleString(document.documentElement.lang === 'fa' ? 'fa-IR' : 'en-US');
        $('#bx-sample').replaceChildren(...sample.map((s) => item(s)));
        $('#bx-warning').textContent = warning;
        $('#bx-submit').disabled = total === 0;
    };

    form.querySelectorAll('[data-mode]').forEach((tab) => tab.addEventListener('click', () => {
        field('mode').value = tab.dataset.mode;
        form.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-selected', String(b === tab)));
        form.querySelectorAll('[data-panel]').forEach((panel) => {
            const on = panel.dataset.panel === tab.dataset.mode;
            panel.hidden = !on;
            panel.disabled = !on;
        });
        update();
    }));
    form.querySelectorAll('[data-count]').forEach((button) => button.addEventListener('click', () => {
        field('count').value = button.dataset.count;
        update();
    }));
    form.addEventListener('input', update);
    form.addEventListener('change', update);

    const readFile = async (file) => {
        if (!file) return;
        field('accounts_list').value = (await file.text()).replace(/^\uFEFF/, '').replace(/^username,password.*\r?\n/i, '');
        update();
    };
    $('#bx-file').addEventListener('change', (event) => readFile(event.target.files[0]));
    const drop = $('.bx-drop');
    drop.addEventListener('dragover', (event) => event.preventDefault());
    drop.addEventListener('drop', (event) => { event.preventDefault(); readFile(event.dataTransfer.files[0]); });

    // Confirm, then lock the button: a double submit would try to create everything twice.
    let sending = false;
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (sending) return;
        const go = () => {
            sending = true;
            $('#bx-submit').disabled = true;
            $('#bx-submit').textContent = t('loading');
            HTMLFormElement.prototype.submit.call(form);
        };
        const message = form.dataset.ask.replace(':n', total);
        if (window.appConfirm) window.appConfirm(message, go);
        else if (window.confirm(message)) go();
    });
    update();

    // Results.
    const cards = [...document.querySelectorAll('.bx-cards li')];
    if (!cards.length) return;
    cards.forEach((card) => card.querySelector('.bx-copy').addEventListener('click', (event) => {
        if (copy(`${card.dataset.user}\t${card.dataset.pass}`)) event.target.textContent = '✓';
    }));
    $('#bx-copy-all').addEventListener('click', (event) => {
        const rows = cards.map((card) => `${card.dataset.user}\t${card.dataset.pass}`);
        if (copy(['Username\tPassword', ...rows].join('\n'))) event.target.textContent = event.target.dataset.done;
    });
    $('#bx-search').addEventListener('input', (event) => {
        const term = event.target.value.trim().toLowerCase();
        cards.forEach((card) => { card.hidden = !card.dataset.search.includes(term); });
    });
    $('#bx-print').addEventListener('click', () => window.print());
})();
