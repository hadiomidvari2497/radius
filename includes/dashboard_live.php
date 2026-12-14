<?php
// Operational widgets are refreshed independently from the account summary.
?>
<section class="dash-live-section" id="dash-live-section" aria-live="polite">
    <div class="dash-live-heading">
        <div>
            <div class="dash-eyebrow"><?php echo isAdmin() ? __('dash_network_ops') : __('dash_my_network'); ?></div>
            <h2><?php echo isAdmin() ? __('dash_network_ops') : __('dash_my_network'); ?></h2>
            <p><?php echo __('dash_live_subtitle'); ?></p>
        </div>
        <div class="dash-live-meta">
            <span class="dash-live-indicator"><i></i><span id="dash-live-state"><?php echo __('dash_connecting'); ?></span></span>
            <span class="dash-last-update" id="dash-live-updated">—</span>
        </div>
    </div>

    <div class="dash-live-kpis">
        <article class="dash-live-kpi dash-live-kpi-primary">
            <div class="dash-live-kpi-icon"><?php echo icon('users'); ?></div>
            <div><span><?php echo __('dash_online_sessions'); ?></span><strong id="dash-live-online">—</strong><small><?php echo __('dash_accounting_active'); ?></small></div>
        </article>
        <article class="dash-live-kpi">
            <div class="dash-live-kpi-icon"><?php echo icon('router'); ?></div>
            <div><span><?php echo __('dash_nas_with_sessions'); ?></span><strong id="dash-live-nas">—</strong><small><?php echo __('dash_nas_with_sessions_hint'); ?></small></div>
        </article>
        <article class="dash-live-kpi">
            <div class="dash-live-kpi-icon"><?php echo icon('arrow-up'); ?></div>
            <div><span><?php echo __('dash_active_upload'); ?></span><strong id="dash-live-upload">—</strong><small><?php echo __('dash_current_counters'); ?></small></div>
        </article>
        <article class="dash-live-kpi">
            <div class="dash-live-kpi-icon"><?php echo icon('arrow-down'); ?></div>
            <div><span><?php echo __('dash_active_download'); ?></span><strong id="dash-live-download">—</strong><small><?php echo __('dash_current_counters'); ?></small></div>
        </article>
    </div>

    <div class="dash-live-grid">
        <article class="chart-card dash-live-panel">
            <div class="dash-live-panel-heading">
                <div><h3><?php echo __('dash_nas_distribution'); ?></h3><p><?php echo __('dash_nas_distribution_subtitle'); ?></p></div>
                <?php if (hasPermission('nas.manage')): ?><a class="btn btn-secondary btn-sm" href="<?php echo APP_BASE_URL; ?>/pages/nas.php"><?php echo __('dash_manage_nas'); ?></a><?php endif; ?>
            </div>
            <div id="dash-live-nas-list" class="dash-live-nas-list"><div class="dash-live-empty"><?php echo __('dash_loading'); ?></div></div>
        </article>
        <article class="chart-card dash-live-panel">
            <div class="dash-live-panel-heading">
                <div><h3><?php echo __('dash_latest_sessions'); ?></h3><p><?php echo __('dash_latest_sessions_subtitle'); ?></p></div>
                <a class="btn btn-secondary btn-sm" href="<?php echo APP_BASE_URL; ?>/pages/online.php"><?php echo __('dash_view_all'); ?></a>
            </div>
            <div id="dash-live-session-list" class="dash-live-session-list"><div class="dash-live-empty"><?php echo __('dash_loading'); ?></div></div>
        </article>
    </div>
    <div class="dash-live-footnote" id="dash-live-footnote"><?php echo __('dash_accounting_note'); ?></div>
</section>

<script>
(function () {
    var endpoint = <?php echo json_encode(APP_BASE_URL . '/api/dashboard_live.php'); ?>;
    var t = window.__t || function (key) { return key; };
    var busy = false;

    function node(id) { return document.getElementById(id); }
    function setText(id, value) { var el = node(id); if (el) el.textContent = value; }
    function make(tag, className, value) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        if (value !== undefined) el.textContent = value;
        return el;
    }
    function renderNas(rows) {
        var root = node('dash-live-nas-list');
        if (!root) return;
        root.replaceChildren();
        if (!rows || !rows.length) {
            root.appendChild(make('div', 'dash-live-empty', t('dash_no_active_sessions')));
            return;
        }
        rows.forEach(function (item) {
            var row = make('div', 'dash-live-nas-row');
            var identity = make('div', 'dash-live-nas-identity');
            identity.appendChild(make('strong', '', item.ip));
            identity.appendChild(make('small', '', item.upload + ' ' + t('dash_upload_label') + ' · ' + item.download + ' ' + t('dash_download_label')));
            var count = make('span', 'dash-live-count', String(item.sessions) + ' ' + t('dash_sessions_suffix'));
            row.append(identity, count);
            root.appendChild(row);
        });
    }
    function renderSessions(rows) {
        var root = node('dash-live-session-list');
        if (!root) return;
        root.replaceChildren();
        if (!rows || !rows.length) {
            root.appendChild(make('div', 'dash-live-empty', t('dash_no_online_users')));
            return;
        }
        rows.forEach(function (item) {
            var row = make('div', 'dash-live-session-row');
            var user = make('div', 'dash-live-session-user');
            user.appendChild(make('strong', '', item.username));
            if (item.full_name) user.appendChild(make('small', '', item.full_name));
            var details = make('div', 'dash-live-session-details');
            details.appendChild(make('span', '', item.nas_ip || '—'));
            details.appendChild(make('span', '', t('dash_duration_prefix') + ' ' + item.duration));
            details.appendChild(make('span', '', '↑ ' + item.upload + '  ↓ ' + item.download));
            row.append(user, details);
            root.appendChild(row);
        });
    }
    function refresh() {
        if (busy || document.visibilityState !== 'visible') return;
        busy = true;
        fetch(endpoint, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            })
            .then(function (data) {
                if (!data.ok) throw new Error('Snapshot unavailable');
                setText('dash-live-state', t('dash_connected'));
                setText('dash-live-online', Number(data.online_count || 0).toLocaleString());
                setText('dash-live-nas', Number(data.active_nas_count || 0).toLocaleString());
                setText('dash-live-upload', data.active_upload || '0 MB');
                setText('dash-live-download', data.active_download || '0 MB');
                setText('dash-live-updated', t('dash_updated_at') + ' ' + new Date(data.checked_at).toLocaleTimeString());
                var indicator = document.querySelector('.dash-live-indicator');
                if (indicator) indicator.classList.add('is-connected');
                renderNas(data.nas);
                renderSessions(data.sessions);
            })
            .catch(function () {
                setText('dash-live-state', t('dash_live_unavailable'));
                var indicator = document.querySelector('.dash-live-indicator');
                if (indicator) indicator.classList.remove('is-connected');
                setText('dash-live-updated', t('dash_data_unavailable'));
            })
            .finally(function () { busy = false; });
    }
    refresh();
    window.setInterval(refresh, 15000);
})();
</script>
