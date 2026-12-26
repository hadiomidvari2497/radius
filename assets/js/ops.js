(() => {
    'use strict';

    const t = window.__t || ((key) => key);
    const $ = (id) => document.getElementById(id);
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const ask = (message, go) => {
        if (window.appConfirm) window.appConfirm(message, go);
        else if (window.confirm(message)) go();
    };

    // Client-side search over [data-text] items.
    const search = document.querySelector('[data-search]');
    search?.addEventListener('input', () => {
        const term = search.value.trim().toLowerCase();
        document.querySelectorAll('.ox [data-text]').forEach((item) => {
            if (item.tagName === 'LI') item.hidden = !item.dataset.text.includes(term);
        });
    });

    // ---- source selector ----
    $('ox-source')?.addEventListener('change', (event) => event.target.form.submit());

    // ---- transfer ----
    const transfer = $('ox-transfer');
    if (transfer) {
        const boxes = [...transfer.querySelectorAll('input[name="account_ids[]"]')];
        const all = $('ox-all');
        const target = $('ox-target');
        const update = () => {
            const count = boxes.filter((box) => box.checked).length;
            const option = target.selectedOptions[0];
            $('ox-selected').textContent = count;
            $('ox-target-name').textContent = option.dataset.name || '—';
            const quota = option.dataset.quota;
            $('ox-quota').textContent = quota && Number(option.dataset.count) + count > Number(quota) ? $('ox-quota').dataset.text : '';
            $('ox-go').disabled = count === 0 || !target.value;
            const shown = boxes.filter((box) => !box.closest('li').hidden);
            all.checked = shown.length > 0 && shown.every((box) => box.checked);
        };
        // Only rows that are currently visible are (un)selected.
        all.addEventListener('change', () => {
            boxes.filter((box) => !box.closest('li').hidden).forEach((box) => { box.checked = all.checked; });
            update();
        });
        transfer.addEventListener('change', update);
        search?.addEventListener('input', update);
        transfer.addEventListener('submit', (event) => {
            event.preventDefault();
            const message = transfer.dataset.ask
                .replace(':n', boxes.filter((box) => box.checked).length)
                .replace(':name', target.selectedOptions[0].dataset.name);
            ask(message, () => HTMLFormElement.prototype.submit.call(transfer));
        });
        update();
    }

    // ---- groups ----
    const groupForm = $('ox-group-form');
    if (groupForm) {
        const set = (name, value) => { groupForm.elements.namedItem(name).value = value; };
        const title = document.querySelector('[data-title-new]');
        const open = (data) => {
            const editing = Boolean(data.group);
            set('action', editing ? 'update' : 'create');
            set('group_id', data.group || '');
            set('name', data.name || '');
            set('color', data.color || '#6366f1');
            set('description', data.desc || '');
            title.textContent = editing ? title.dataset.titleEdit : title.dataset.titleNew;
            $('ox-group-submit').textContent = editing ? groupForm.dataset.save : groupForm.dataset.create;
        };
        document.querySelectorAll('[data-group], [data-group-new]').forEach((button) => button.addEventListener('click', () => open(button.dataset)));
        groupForm.querySelectorAll('[data-swatch]').forEach((button) => button.addEventListener('click', () => set('color', button.dataset.swatch)));
    }

    // ---- online sessions ----
    const online = $('ox-online');
    if (!online) return;
    const base = online.dataset.base;
    let rows = null;
    let paused = false;
    let busy = false;
    const size = (bytes) => {
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        const i = Math.min(units.length - 1, Math.floor(Math.log(Math.max(bytes, 1)) / Math.log(1024)));
        return `${(bytes / 1024 ** i).toFixed(i ? 2 : 0)} ${units[i]}`;
    };

    const disconnect = (row) => ask(t('ox_disconnect_ask', { u: row.username }), () => {
        const form = $('ox-disconnect');
        ['username', 'session_id', 'nas_ip'].forEach((name) => { form.elements.namedItem(name).value = row[name]; });
        HTMLFormElement.prototype.submit.call(form);
    });

    const draw = () => {
        const perUser = new Map();
        rows.forEach((r) => perUser.set(r.username, (perUser.get(r.username) || 0) + 1));
        const nasList = [...new Set(rows.map((r) => r.nas_ip))].sort();
        const select = $('ox-nas');
        const chosen = select.value;
        // Keep the chosen NAS selectable even after its last session ends.
        const options = chosen && !nasList.includes(chosen) ? [...nasList, chosen] : nasList;
        select.replaceChildren(select.options[0], ...options.map((ip) => new Option(ip, ip)));
        select.value = chosen;

        $('ox-sessions').textContent = rows.length;
        $('ox-users').textContent = perUser.size;
        $('ox-nas-count').textContent = nasList.length;
        $('ox-traffic').textContent = size(rows.reduce((sum, r) => sum + r.bytes, 0));

        const term = $('ox-q').value.trim().toLowerCase();
        const sort = $('ox-sort').value;
        const shown = rows.filter((r) => (!chosen || r.nas_ip === chosen)
            && [r.username, r.full_name, r.nas_ip, r.calling_station].join(' ').toLowerCase().includes(term));
        if (sort) shown.sort((a, b) => b[sort] - a[sort]);

        $('ox-list').replaceChildren(...(shown.length ? shown.map((r) => {
            const li = el('li');
            const who = el('div', 'ox-who');
            const link = el('a', '', r.username);
            link.href = `${base}/pages/account_detail.php?id=${r.account_id}`;
            who.append(link);
            if (perUser.get(r.username) > 1) who.append(el('span', 'ox-multi', t('ox_multi', { n: perUser.get(r.username) })));
            who.append(el('small', '', r.full_name || '—'));
            const cell = (label, value, sub) => {
                const box = el('div');
                box.append(el('small', '', label), el('b', '', value));
                if (sub) box.append(el('small', '', sub));
                return box;
            };
            const traffic = cell('↑ / ↓', `${r.upload_label} / ${r.download_label}`);
            const button = el('button', 'btn btn-secondary btn-sm ox-danger', t('disconnect'));
            button.type = 'button';
            button.addEventListener('click', () => disconnect(r));
            li.append(who, cell(t('duration'), r.duration_label, r.acct_start_label), traffic, cell('NAS', r.nas_ip, r.calling_station), button);
            return li;
        }) : [el('li', 'ox-empty', t('no_online_users'))]));
    };

    const load = async () => {
        if (busy || paused || document.visibilityState !== 'visible') return;
        busy = true;
        try {
            const response = await fetch(`${base}/api/online_list.php`);
            if (response.status === 401) { window.location.reload(); return; }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            rows = (await response.json()).rows;
            $('ox-error').textContent = '';
            draw();
        } catch (error) {
            console.error(error);
            $('ox-error').textContent = t('ox_error');
        } finally {
            busy = false;
        }
    };

    ['ox-q', 'ox-nas', 'ox-sort'].forEach((id) => $(id).addEventListener('input', () => rows && draw()));
    $('ox-pause').addEventListener('click', (event) => {
        paused = !paused;
        event.target.textContent = paused ? event.target.dataset.resume : event.target.dataset.pause;
        event.target.setAttribute('aria-pressed', String(paused));
        load();
    });
    load();
    setInterval(load, 5000);
    document.addEventListener('visibilitychange', load);
})();
