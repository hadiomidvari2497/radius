<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

requirePermission('activity_log.view');

$pageTitle = 'Audit Log';
$db = getPanelDB();
$page = max(1, min(100000, (int) ($_GET['p'] ?? 1)));
$perPage = 50;
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'action' => trim((string) ($_GET['action'] ?? '')),
    'result' => trim((string) ($_GET['result'] ?? '')),
    'source' => trim((string) ($_GET['source'] ?? '')),
    'ip' => trim((string) ($_GET['ip'] ?? '')),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
];
$where = [];
$params = [];
if ($filters['q'] !== '') {
    $where[] = '(actor_username LIKE :q_user OR action LIKE :q_action OR target_type LIKE :q_type OR target_id LIKE :q_target OR details LIKE :q_details)';
    $searchValue = '%' . mb_substr($filters['q'], 0, 100) . '%';
    $params['q_user'] = $searchValue;
    $params['q_action'] = $searchValue;
    $params['q_type'] = $searchValue;
    $params['q_target'] = $searchValue;
    $params['q_details'] = $searchValue;
}
foreach (['action','result','source'] as $field) {
    if ($filters[$field] !== '') {
        $where[] = $field . ' = :' . $field;
        $params[$field] = mb_substr($filters[$field], 0, 100);
    }
}
if ($filters['ip'] !== '') {
    $where[] = 'ip_address = :ip';
    $params['ip'] = mb_substr($filters['ip'], 0, 45);
}
if ($filters['from'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from'])) {
    $where[] = 'created_at >= :date_from';
    $params['date_from'] = $filters['from'] . ' 00:00:00';
}
if ($filters['to'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to'])) {
    $where[] = 'created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)';
    $params['date_to'] = $filters['to'] . ' 00:00:00';
}
$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$count = $db->prepare('SELECT COUNT(*) FROM audit_events' . $sqlWhere);
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$stmt = $db->prepare('SELECT * FROM audit_events' . $sqlWhere . ' ORDER BY id DESC LIMIT :lim OFFSET :off');
foreach ($params as $key => $value) $stmt->bindValue(':' . $key, $value);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$events = $stmt->fetchAll();

$stats = $db->query("SELECT COUNT(*) total, SUM(result='failure') failures, SUM(result='denied') denied FROM audit_events")->fetch();
$apiCount = (int) $db->query('SELECT COUNT(*) FROM api_access_log')->fetchColumn();
$telegramCount = (int) $db->query("SELECT COUNT(*) FROM audit_events WHERE source = 'telegram'")->fetchColumn();
$activityCount = (int) $db->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();

require_once __DIR__ . '/../includes/layout_header.php';
?>
<div class="grid grid-3 gap-16" style="margin-bottom:18px;">
    <div class="card"><div class="card-subtitle">کل رویدادهای Audit</div><div class="card-title"><?php echo number_format((int)$stats['total']); ?></div></div>
    <div class="card"><div class="card-subtitle">رویدادهای ناموفق</div><div class="card-title"><?php echo number_format((int)$stats['failures']); ?></div></div>
    <div class="card"><div class="card-subtitle">رویدادهای تلگرام</div><div class="card-title"><?php echo number_format($telegramCount); ?></div><div class="card-subtitle"><a href="?source=telegram">مشاهده گزارش تلگرام ←</a></div></div>
</div>
<div class="card">
    <div class="card-header"><div><h2 class="card-title">گزارش جامع Audit Log</h2><div class="card-subtitle">سوابق جدید زنجیره‌ای و غیرقابل‌ویرایش از طریق برنامه؛ سوابق قدیمی در بخش فعالیت‌ها باقی مانده‌اند.</div></div></div>
    <form method="get" class="form-grid" style="margin-bottom:18px;">
        <div class="form-group"><label>جست‌وجو</label><input class="form-control" name="q" value="<?php echo e($filters['q']); ?>" placeholder="کاربر، عملیات، هدف یا جزئیات"></div>
        <div class="form-group"><label>عملیات</label><input class="form-control" name="action" value="<?php echo e($filters['action']); ?>"></div>
        <div class="form-group"><label>نتیجه</label><select class="form-control" name="result"><option value="">همه</option><?php foreach(['success'=>'موفق','failure'=>'ناموفق','denied'=>'ردشده'] as $v=>$label): ?><option value="<?php echo e($v); ?>" <?php echo $filters['result']===$v?'selected':''; ?>><?php echo e($label); ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>منبع</label><select class="form-control" name="source"><option value="">همه</option><?php foreach(['panel'=>'پنل','telegram'=>'تلگرام','api'=>'API','system'=>'سیستم','cron'=>'Cron'] as $v=>$label): ?><option value="<?php echo e($v); ?>" <?php echo $filters['source']===$v?'selected':''; ?>><?php echo e($label); ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>IP</label><input class="form-control" name="ip" value="<?php echo e($filters['ip']); ?>"></div>
        <div class="form-group"><label>از تاریخ (میلادی)</label><input class="form-control" type="date" name="from" value="<?php echo e($filters['from']); ?>"></div>
        <div class="form-group"><label>تا تاریخ (میلادی)</label><input class="form-control" type="date" name="to" value="<?php echo e($filters['to']); ?>"></div>
        <div class="form-group" style="align-self:end;"><button class="btn btn-primary" type="submit">اعمال فیلتر</button> <a class="btn btn-secondary" href="audit_log.php">پاک‌کردن</a> <a class="btn btn-secondary" href="?source=telegram">فقط تلگرام</a></div>
    </form>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>زمان</th><th>عامل</th><th>عملیات</th><th>هدف</th><th>نتیجه</th><th>منبع</th><th>IP</th><th>جزئیات</th><th>هش</th></tr></thead>
        <tbody>
        <?php foreach($events as $event): ?>
            <tr>
                <td class="mono"><?php echo e(formatDate($event['created_at'])); ?></td>
                <td><?php echo e($event['actor_username'] ?: 'سیستم'); ?><small class="text-muted"><?php echo e($event['actor_role'] ?? ''); ?></small></td>
                <td><?php echo e($event['action']); ?></td>
                <td><?php echo e($event['target_type'] ?? '-'); ?> <?php echo e($event['target_id'] ?? ''); ?></td>
                <td><?php echo e(['success'=>'موفق','failure'=>'ناموفق','denied'=>'ردشده'][$event['result']] ?? $event['result']); ?></td><td><?php echo e(['panel'=>'پنل','telegram'=>'تلگرام','api'=>'API','system'=>'سیستم','cron'=>'Cron'][$event['source']] ?? $event['source']); ?></td>
                <td class="mono"><?php echo e($event['ip_address'] ?? '-'); ?></td>
                <td><details><summary>مشاهده</summary><pre style="white-space:pre-wrap;max-width:420px;"><?php echo e($event['details'] ?? ''); ?><?php if($event['before_data']): ?>\nقبل: <?php echo e($event['before_data']); ?><?php endif; ?><?php if($event['after_data']): ?>\nبعد: <?php echo e($event['after_data']); ?><?php endif; ?></pre></details></td>
                <td class="mono" title="<?php echo e($event['event_hash']); ?>"><?php echo e(substr($event['event_hash'],0,12)); ?>…</td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$events): ?><tr><td colspan="9" class="text-muted">رویدادی برای این فیلترها پیدا نشد.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <div class="flex gap-8" style="justify-content:center;margin-top:18px;">
        <?php if($page>1): ?><a class="btn btn-secondary btn-sm" href="?<?php echo e(http_build_query(array_merge($filters,['p'=>$page-1]))); ?>">قبلی</a><?php endif; ?>
        <span class="text-muted">صفحه <?php echo $page; ?> از <?php echo $pages; ?> — <?php echo number_format($total); ?> رویداد</span>
        <?php if($page<$pages): ?><a class="btn btn-secondary btn-sm" href="?<?php echo e(http_build_query(array_merge($filters,['p'=>$page+1]))); ?>">بعدی</a><?php endif; ?>
    </div>
    <div class="text-muted" style="margin-top:12px;">سوابق legacy: <?php echo number_format($activityCount); ?> فعالیت و <?php echo number_format($apiCount); ?> درخواست API. این اطلاعات حذف یا بازنویسی نشده‌اند.</div>
</div>
<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
