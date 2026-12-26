(() => {
    'use strict';

    const root = document.getElementById('acx');
    if (!root) return;

    const t = window.__t || ((key) => key);
    const { base, lang } = root.dataset;
    const isAdmin = root.dataset.admin === '1';
    const canDelete = root.dataset.delete === '1';
    const nf = new Intl.NumberFormat(lang);
    const $ = (id) => document.getElementById(id);
    const list = $('acx-list');
    const form = $('acx-form');
    const fields = ['search', 'group', 'expiry', 'usage', 'sort'];
    const param = (name) => (name === 'search' ? 'q' : name);
    const selected = new Set();

    const url = new URLSearchParams(window.location.search);
    let status = url.get('status') || '';
    let page = Number(url.get('page')) || 1;
    fields.forEach((name) => {
        const field = $('filter-' + name);
        const value = url.get(param(name));
        if (value && (name === 'search' || [...field.options].some((o) => o.value === value))) field.value = value;
    });

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const query = () => {
        const params = new URLSearchParams();
        fields.forEach((name) => {
            const value = $('filter-' + name).value.trim();
            if (value) params.set(param(name), value);
        });
        if (status) params.set('status', status);
        if (page > 1) params.set('page', page);
        return params.toString();
    };

    const submit = (values, message) => {
        const go = () => {
            ['action', 'account_id', 'account_ids', 'batch_status', 'batch_plan_id'].forEach((name) => {
                form.elements.namedItem(name).value = values[name] ?? '';
            });
            form.setAttribute('action', window.location.search || window.location.pathname);
            HTMLFormElement.prototype.submit.call(form);
        };
        if (window.appConfirm) window.appConfirm(message, go);
        else if (window.confirm(message)) go();
    };

    const syncSelection = () => {
        const boxes = [...list.querySelectorAll('input[type="checkbox"]')];
        boxes.forEach((box) => box.closest('li').classList.toggle('is-selected', box.checked));
        $('select-all').checked = boxes.length > 0 && boxes.every((box) => box.checked);
        $('select-all').indeterminate = !$('select-all').checked && boxes.some((box) => box.checked);
        $('batch-count').textContent = nf.format(selected.size);
        $('acx-bulk').hidden = selected.size === 0;
    };

    const copy = async (text, button) => {
        const done = () => { button.textContent = '✓'; button.title = t('acx_copied'); };
        if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(text); done(); return; }
        const area = document.createElement('textarea');
        area.value = text;
        document.body.append(area);
        area.select();
        if (document.execCommand('copy')) done();
        area.remove();
    };

    const action = (text, className, onClick) => {
        const button = el('button', 'btn btn-sm ' + className, text);
        button.type = 'button';
        button.addEventListener('click', onClick);
        return button;
    };

    const row = (acc) => {
        const li = el('li', 'is-' + acc.status);

        const box = el('input');
        box.type = 'checkbox';
        box.checked = selected.has(String(acc.id));
        box.setAttribute('aria-label', acc.username);
        box.addEventListener('change', () => {
            selected[box.checked ? 'add' : 'delete'](String(acc.id));
            syncSelection();
        });

        const who = el('div', 'acx-who');
        const name = el('div', 'acx-name');
        const link = el('a', '', acc.username);
        link.href = `${base}/pages/account_detail.php?id=${acc.id}`;
        const copyButton = el('button', 'acx-copy', '⧉');
        copyButton.type = 'button';
        copyButton.title = t('acx_copy');
        copyButton.setAttribute('aria-label', t('acx_copy'));
        copyButton.addEventListener('click', () => copy(acc.username, copyButton));
        name.append(link, copyButton, el('span', `badge status-${acc.status}`, t(acc.status === 'disabled' ? 'inactive' : acc.status)));
        const sub = el('small', '', [acc.full_name, acc.mobile, isAdmin ? acc.owner_username : null].filter(Boolean).join(' · '));
        who.append(name, sub);

        const plan = el('div', 'acx-plan');
        plan.append(el('span', '', acc.plan_name || t('no_plan_label')));
        if (acc.group_name) {
            const group = el('small', 'acx-group', acc.group_name);
            group.style.setProperty('--group', acc.group_color);
            plan.append(group);
        }

        const usage = el('div', 'acx-usage');
        const figures = el('div');
        figures.dir = 'ltr';
        figures.textContent = acc.limit_mb !== null ? `${acc.used_label} / ${acc.limit_label}` : acc.used_label;
        usage.append(figures);
        if (acc.limit_mb !== null) {
            const meter = el('div', 'acx-meter ' + (acc.percent >= 100 ? 'is-bad' : acc.percent >= 85 ? 'is-warn' : ''));
            const fill = el('i');
            fill.style.width = acc.percent + '%';
            meter.append(fill);
            usage.append(meter);
        } else {
            usage.append(el('small', '', t('acx_unlimited')));
        }

        const expiry = el('div', 'acx-expiry');
        if (acc.days_left === null) {
            expiry.append(el('span', '', '—'));
        } else {
            const tone = acc.days_left < 0 ? 'is-bad' : acc.days_left <= 3 ? 'is-warn' : '';
            const label = acc.days_left < 0 ? t('acx_ended') : acc.days_left === 0 ? t('acx_today') : t('acx_days', { n: nf.format(acc.days_left) });
            const date = el('small', '', acc.plan_expires_label);
            date.dir = 'ltr';
            expiry.append(el('span', tone, label), date);
        }

        const actions = el('div', 'acx-actions');
        const renew = el('a', 'btn btn-sm btn-success', t('renew'));
        renew.href = `${base}/pages/renew_plan.php?id=${acc.id}`;
        actions.append(renew, action(t(acc.status === 'disabled' ? 'enable_label' : 'disable_label'), 'btn-secondary',
            () => submit({ action: 'toggle_status', account_id: acc.id }, t('acx_toggle_ask', { u: acc.username }))));
        if (canDelete) {
            actions.append(action(t('acx_delete'), 'btn-secondary acx-danger',
                () => submit({ action: 'delete', account_id: acc.id }, t('acx_delete_ask', { u: acc.username }))));
        }

        li.append(box, who, plan, usage, expiry, actions);
        return li;
    };

    const message = (text, retry) => {
        const li = el('li', 'acx-empty', text);
        if (retry) li.append(action(t('acx_retry'), 'btn-secondary', () => load()));
        list.replaceChildren(li);
    };

    let request = null;
    const load = async () => {
        request?.abort();
        request = new AbortController();
        const qs = query();
        window.history.replaceState(null, '', qs ? '?' + qs : window.location.pathname);
        list.setAttribute('aria-busy', 'true');
        $('acx-reset').hidden = !status && fields.every((name) => !$('filter-' + name).value);
        root.querySelectorAll('.acx-chip').forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.status === status)));
        try {
            const response = await fetch(`${base}/api/accounts_list.php?${qs}`, { signal: request.signal });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            page = data.page;
            root.querySelectorAll('[data-count]').forEach((n) => { n.textContent = nf.format(data.counts[n.dataset.count]); });
            $('acx-found').textContent = t('acx_found', { n: nf.format(data.count) });
            if (data.accounts.length) list.replaceChildren(...data.accounts.map(row));
            else message(t('no_account_found'));
            $('acx-pager').hidden = data.pages < 2;
            $('acx-pager').querySelector('span').textContent = `${nf.format(data.page)} / ${nf.format(data.pages)}`;
            list.setAttribute('aria-busy', 'false');
            syncSelection();
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error(error);
            message(t('acx_error'), true);
            list.setAttribute('aria-busy', 'false');
        }
    };

    // A new filter starts from page one with nothing selected, so bulk actions never hit hidden rows.
    const restart = () => { page = 1; selected.clear(); syncSelection(); load(); };
    let timer;
    $('filter-search').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(restart, 350); });
    fields.slice(1).forEach((name) => $('filter-' + name).addEventListener('change', restart));
    root.querySelectorAll('.acx-chip').forEach((chip) => chip.addEventListener('click', () => { status = chip.dataset.status; restart(); }));
    $('acx-reset').addEventListener('click', () => { status = ''; fields.forEach((name) => { $('filter-' + name).value = ''; }); restart(); });
    $('acx-pager').querySelectorAll('[data-page]').forEach((button) => button.addEventListener('click', () => {
        page = Math.max(1, page + Number(button.dataset.page));
        selected.clear();
        syncSelection();
        load();
    }));

    $('select-all').addEventListener('change', (event) => {
        list.querySelectorAll('input[type="checkbox"]').forEach((box) => {
            box.checked = event.target.checked;
            box.dispatchEvent(new Event('change'));
        });
    });
    $('acx-clear').addEventListener('click', () => {
        selected.clear();
        list.querySelectorAll('input[type="checkbox"]').forEach((box) => { box.checked = false; });
        syncSelection();
    });
    root.querySelectorAll('[data-batch]').forEach((button) => button.addEventListener('click', () => {
        const plan = $('acx-plan').value;
        if (button.dataset.batch === 'batch_assign_plan' && !plan) { window.alert(t('please_select_plan')); return; }
        submit({
            action: button.dataset.batch,
            account_ids: [...selected].join(','),
            batch_status: button.dataset.status,
            batch_plan_id: plan,
        }, `${t(button.dataset.ask)} (${nf.format(selected.size)})`);
    }));

    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) {
            event.preventDefault();
            $('filter-search').focus();
        }
        if (event.key === 'Escape') document.querySelector('.modal-overlay.open')?.classList.remove('open');
    });

    const random = (chars, length) => Array.from(window.crypto.getRandomValues(new Uint32Array(length)), (n) => chars[n % chars.length]).join('');
    document.querySelectorAll('[data-random]').forEach((button) => button.addEventListener('click', () => {
        if (button.dataset.random === 'user') $('create-username').value = 'user' + random('abcdefghijklmnopqrstuvwxyz0123456789', 6);
        else $('create-password').value = random('abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%', 12);
    }));

    load();
})();
