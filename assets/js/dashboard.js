(() => {
    'use strict';

    const root = document.getElementById('dx');
    if (!root) return;

    const t = window.__t || ((key) => key);
    const { base, lang } = root.dataset;
    const linkAccounts = root.dataset.accounts === '1';
    const nf = new Intl.NumberFormat(lang);
    const num = (value) => nf.format(Number(value || 0));
    const $ = (id) => document.getElementById(id);
    const samples = [];

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const meter = (percent, tone) => {
        const bar = el('div', 'dx-meter ' + (tone || ''));
        const fill = el('i');
        fill.style.width = Math.min(100, Math.max(0, percent)) + '%';
        bar.append(fill);
        return bar;
    };

    const account = (item) => {
        if (!linkAccounts || !item.id) return el('strong', 'dx-user', item.username);
        const a = el('a', 'dx-user', item.username);
        a.href = base + 'pages/account_detail.php?id=' + encodeURIComponent(item.id);
        return a;
    };

    const list = (id, rows, render) => {
        const box = $(id);
        if (!box) return;
        box.replaceChildren(...(rows && rows.length
            ? rows.map((row) => { const li = el('li'); li.append(...render(row)); return li; })
            : [el('li', 'dx-empty', box.dataset.empty)]));
    };

    const spark = (value) => {
        samples.push(value);
        if (samples.length > 60) samples.shift();
        if (samples.length < 2) return;
        const max = Math.max(1, ...samples) * 1.15;
        const points = samples.map((v, i) => `${(i / (samples.length - 1)) * 300},${78 - (v / max) * 72}`).join(' ');
        $('dx-line').setAttribute('points', points);
        $('dx-area').setAttribute('d', `M0,80 L${points} L300,80 Z`);
        $('dx-spark-note').textContent = $('dx-spark-note').dataset.ready;
    };

    const render = (data) => {
        const pick = (path) => path.split('.').reduce((value, key) => value?.[key], data);
        root.querySelectorAll('[data-num]').forEach((n) => { n.textContent = num(pick(n.dataset.num)); });
        root.querySelectorAll('[data-text]').forEach((n) => { n.textContent = pick(n.dataset.text) ?? '—'; });
        spark(Number(data.online_count || 0));

        $('dx-stack').replaceChildren(...['active', 'suspended', 'expired', 'disabled'].map((key) => {
            const part = el('i', 'is-' + key);
            part.style.flexGrow = data[key + '_count'] || 0;
            return part;
        }));

        const alerts = data.near_limit_accounts || [];
        list('dx-alerts', alerts, (item) => {
            const tags = el('span', 'dx-tags');
            if (item.percent !== null) tags.append(el('b', item.percent >= 100 ? 'is-bad' : 'is-warn', t('dx_used', { n: num(item.percent) })));
            if (item.days_left !== null && item.days_left <= 3) {
                tags.append(el('b', item.days_left <= 1 ? 'is-bad' : 'is-warn',
                    item.days_left === 0 ? t('dx_today') : t('dx_days', { n: num(item.days_left) })));
            }
            const out = [account(item), tags];
            if (item.percent !== null) out.push(meter(item.percent, item.percent >= 100 ? 'is-bad' : 'is-warn'));
            return out;
        });
        const hidden = (data.near_limit_count || 0) - alerts.length;
        if (hidden > 0) $('dx-alerts').append(el('li', 'dx-empty', t('dx_and_more', { n: num(hidden) })));

        const live = data.live || {};
        list('dx-sessions', live.sessions, (s) => {
            const traffic = el('span', 'dx-traffic', `↑ ${s.upload}   ↓ ${s.download}`);
            traffic.dir = 'ltr';
            return [account(s), el('span', 'dx-mono', s.nas_ip || '—'), el('span', 'dx-mono', s.duration), traffic];
        });

        const busiest = Math.max(1, ...(live.nas || []).map((n) => n.sessions));
        list('dx-nas', live.nas, (n) => [
            el('span', 'dx-mono', n.ip),
            el('b', '', num(n.sessions) + ' ' + t('dash_sessions_suffix')),
            meter((n.sessions / busiest) * 100),
        ]);

        const growth = $('dx-growth');
        if (growth && data.growth) {
            growth.replaceChildren(...data.growth.map((g) => {
                const day = new Date(g.day + 'T12:00:00');
                const col = el('div');
                const bar = el('i');
                bar.style.height = Math.max(3, (g.count / data.growth_max) * 100) + '%';
                const track = el('span');
                track.append(bar);
                col.append(el('b', '', num(g.count)), track, el('small', '', day.toLocaleDateString(lang, { weekday: 'narrow' })));
                col.title = day.toLocaleDateString(lang);
                return col;
            }));
        }

        const quota = $('dx-quota-text');
        if (quota) {
            const unlimited = data.quota_total === null;
            quota.textContent = unlimited ? quota.dataset.unlimited : `${num(data.quota_used)} / ${num(data.quota_total)}`;
            const bar = $('dx-quota-meter');
            bar.hidden = unlimited;
            bar.firstElementChild.style.width = data.quota_percent + '%';
            bar.classList.toggle('is-bad', !unlimited && data.quota_used >= data.quota_total);
        }

        list('dx-activity', data.recent_activity, (a) => [el('span', '', a.text), el('small', '', `${a.actor} · ${a.time}`)]);
        list('dx-resellers', data.top_resellers, (r) => {
            const out = [el('span', 'dx-user', r.username), el('b', '', `${num(r.accounts)} / ${r.quota === null ? '∞' : num(r.quota)}`)];
            if (r.quota) out.push(meter((r.accounts / r.quota) * 100));
            return out;
        });
    };

    const status = (ok) => {
        $('dx-live').classList.toggle('is-down', !ok);
        $('dx-state').textContent = t(ok ? 'dash_connected' : 'dash_live_unavailable');
        if (ok) $('dx-updated').textContent = new Date().toLocaleTimeString(lang);
    };

    let busy = false;
    const refresh = async () => {
        if (busy || document.visibilityState !== 'visible') return;
        busy = true;
        try {
            const response = await fetch(base + 'api/dashboard_charts.php', { headers: { Accept: 'application/json' } });
            if (response.status === 401) { window.location.reload(); return; }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            render(await response.json());
            status(true);
        } catch (error) {
            console.error('Dashboard refresh error:', error);
            status(false);
        } finally {
            busy = false;
        }
    };

    render(JSON.parse($('dx-data').textContent));
    status(true);
    setInterval(refresh, 15000);
    document.addEventListener('visibilitychange', refresh);
})();
