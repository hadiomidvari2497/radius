<?php
// Operational widgets are refreshed independently from the account summary.
?>
<section class="dash-live-section" id="dash-live-section" aria-live="polite">
    <div class="dash-live-heading">
        <div>
            <div class="dash-eyebrow"><?php echo isAdmin() ? 'NETWORK OPERATIONS' : 'MY NETWORK'; ?></div>
            <h2><?php echo isAdmin() ? 'مرکز عملیات شبکه' : 'وضعیت سرویس‌های من'; ?></h2>
            <p>نمای زنده نشست‌های فعال و ترافیک ثبت‌شده در RADIUS</p>
        </div>
        <div class="dash-live-meta">
            <span class="dash-live-indicator"><i></i><span id="dash-live-state">در حال اتصال...</span></span>
            <span class="dash-last-update" id="dash-live-updated">—</span>
        </div>
    </div>

    <div class="dash-live-kpis">
        <article class="dash-live-kpi dash-live-kpi-primary">
            <div class="dash-live-kpi-icon"><?php echo icon('users'); ?></div>
            <div><span>نشست‌های آنلاین</span><strong id="dash-live-online">—</strong><small>بر اساس Accounting فعال</small></div>
        </article>
        <article class="dash-live-kpi">
            <div class="dash-live-kpi-icon"><?php echo icon('router'); ?></div>
            <div><span>NAS دارای نشست</span><strong id="dash-live-nas">—</strong><small>دارای حداقل یک نشست فعال</small></div>
        </article>
        <article class="dash-live-kpi">
            <div class="dash-live-kpi-icon"><?php echo icon('arrow-up'); ?></div>
            <div><span>آپلود نشست‌های فعال</span><strong id="dash-live-upload">—</strong><small>مجموع شمارنده‌های جاری</small></div>
        </article>
        <article class="dash-live-kpi">
            <div class="dash-live-kpi-icon"><?php echo icon('arrow-down'); ?></div>
            <div><span>دانلود نشست‌های فعال</span><strong id="dash-live-download">—</strong><small>مجموع شمارنده‌های جاری</small></div>
        </article>
    </div>

    <div class="dash-live-grid">
        <article class="chart-card dash-live-panel">
            <div class="dash-live-panel-heading">
                <div><h3>توزیع نشست بین NASها</h3><p>بر اساس IP ثبت‌شده در RADIUS Accounting</p></div>
                <a class="btn btn-secondary btn-sm" href="<?php echo APP_BASE_URL; ?>/pages/nas.php">مدیریت NASها</a>
            </div>
            <div id="dash-live-nas-list" class="dash-live-nas-list"><div class="dash-live-empty">در حال دریافت اطلاعات...</div></div>
        </article>
        <article class="chart-card dash-live-panel">
            <div class="dash-live-panel-heading">
                <div><h3>آخرین نشست‌های فعال</h3><p>۸ نشست اخیر ثبت‌شده در RADIUS</p></div>
                <a class="btn btn-secondary btn-sm" href="<?php echo APP_BASE_URL; ?>/pages/online.php">مشاهده همه</a>
            </div>
            <div id="dash-live-session-list" class="dash-live-session-list"><div class="dash-live-empty">در حال دریافت اطلاعات...</div></div>
        </article>
    </div>
    <div class="dash-live-footnote" id="dash-live-footnote">اطلاعات از دیتابیس Accounting خوانده می‌شود؛ تعداد نشست‌ها به‌تنهایی وضعیت روشن بودن روتر را تأیید نمی‌کند.</div>
</section>

<script>
(function () {
    var endpoint = <?php echo json_encode(APP_BASE_URL . '/api/dashboard_live.php'); ?>;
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
            root.appendChild(make('div', 'dash-live-empty', 'در حال حاضر نشست فعالی ثبت نشده است.'));
            return;
        }
        rows.forEach(function (item) {
            var row = make('div', 'dash-live-nas-row');
            var identity = make('div', 'dash-live-nas-identity');
            identity.appendChild(make('strong', '', item.ip));
            identity.appendChild(make('small', '', item.upload + ' آپلود · ' + item.download + ' دانلود'));
            var count = make('span', 'dash-live-count', String(item.sessions) + ' نشست');
            row.append(identity, count);
            root.appendChild(row);
        });
    }
    function renderSessions(rows) {
        var root = node('dash-live-session-list');
        if (!root) return;
        root.replaceChildren();
        if (!rows || !rows.length) {
            root.appendChild(make('div', 'dash-live-empty', 'کاربر آنلاینی برای نمایش وجود ندارد.'));
            return;
        }
        rows.forEach(function (item) {
            var row = make('div', 'dash-live-session-row');
            var user = make('div', 'dash-live-session-user');
            user.appendChild(make('strong', '', item.username));
            if (item.full_name) user.appendChild(make('small', '', item.full_name));
            var details = make('div', 'dash-live-session-details');
            details.appendChild(make('span', '', item.nas_ip || '—'));
            details.appendChild(make('span', '', 'مدت ' + item.duration));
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
                setText('dash-live-state', 'اتصال برقرار است');
                setText('dash-live-online', Number(data.online_count || 0).toLocaleString());
                setText('dash-live-nas', Number(data.active_nas_count || 0).toLocaleString());
                setText('dash-live-upload', data.active_upload || '0 MB');
                setText('dash-live-download', data.active_download || '0 MB');
                setText('dash-live-updated', 'به‌روزرسانی ' + new Date(data.checked_at).toLocaleTimeString());
                var indicator = document.querySelector('.dash-live-indicator');
                if (indicator) indicator.classList.add('is-connected');
                renderNas(data.nas);
                renderSessions(data.sessions);
            })
            .catch(function () {
                setText('dash-live-state', 'داده زنده در دسترس نیست');
                var indicator = document.querySelector('.dash-live-indicator');
                if (indicator) indicator.classList.remove('is-connected');
                setText('dash-live-updated', 'خطا در دریافت اطلاعات');
            })
            .finally(function () { busy = false; });
    }
    refresh();
    window.setInterval(refresh, 15000);
})();
</script>
