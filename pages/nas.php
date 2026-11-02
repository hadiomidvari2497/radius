<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

requirePermission('nas.manage');

$pageTitle = __('nas_devices');
$panelDb = getPanelDB();
$radiusDb = getRadiusDB();

/**
 * بررسی آنلاین بودن یک دستگاه با پینگ ICMP (یک پکت، تایم‌اوت ۱ ثانیه)
 * برای جلوگیری از کندی صفحه در صورت وجود چند NAS آفلاین، تایم‌اوت کوتاه نگه داشته شده.
 *
 * @return bool|null true=آنلاین, false=آفلاین, null=قابل‌بررسی نیست (exec غیرفعال است)
 */
function pingHost(string $ip): ?bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        return null;
    }
    $cmd = sprintf('ping -c 1 -W 1 %s > /dev/null 2>&1', escapeshellarg($ip));
    @exec($cmd, $output, $exitCode);
    return $exitCode === 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/nas.php', __('invalid_request'), 'error');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $name = trim($_POST['name'] ?? '');
        $nasIp = trim($_POST['nas_ip'] ?? '');
        $secret = trim($_POST['secret'] ?? '');
        $nasType = trim($_POST['nas_type'] ?? 'other');
        $ports = !empty($_POST['ports']) ? (int) $_POST['ports'] : null;
        $description = trim($_POST['description'] ?? '');

        if ($name === '' || $nasIp === '' || $secret === '') {
            redirectWithMessage(APP_BASE_URL . '/pages/nas.php', __('nas_required'), 'error');
        }

        try {
            $panelDb->beginTransaction();
            $radiusDb->beginTransaction();

            if ($action === 'create') {
                $stmt = $panelDb->prepare(
                    'INSERT INTO nas_devices (name, nas_ip, secret, nas_type, ports, description, created_by)
                     VALUES (:name, :ip, :secret, :type, :ports, :desc, :by)'
                );
                $stmt->execute(['name'=>$name,'ip'=>$nasIp,'secret'=>$secret,'type'=>$nasType,'ports'=>$ports,'desc'=>$description,'by'=>$_SESSION['user_id']]);
                $nasId = (int) $panelDb->lastInsertId();
            } else {
                $nasId = (int) ($_POST['nas_id'] ?? 0);
                $old = $panelDb->prepare('SELECT nas_ip FROM nas_devices WHERE id = :id');
                $old->execute(['id' => $nasId]);
                $oldIp = $old->fetchColumn();

                $stmt = $panelDb->prepare(
                    'UPDATE nas_devices SET name=:name, nas_ip=:ip, secret=:secret, nas_type=:type, ports=:ports, description=:desc
                     WHERE id=:id'
                );
                $stmt->execute(['name'=>$name,'ip'=>$nasIp,'secret'=>$secret,'type'=>$nasType,'ports'=>$ports,'desc'=>$description,'id'=>$nasId]);

                // اگر IP قبلی فرق دارد، رکورد قبلی در radius.nas را حذف کن
                if ($oldIp && $oldIp !== $nasIp) {
                    $radiusDb->prepare('DELETE FROM nas WHERE nasname = :ip')->execute(['ip' => $oldIp]);
                }
            }

            // سینک با جدول nas در دیتابیس radius (که FreeRADIUS از آن می‌خواند)
            $radiusDb->prepare('DELETE FROM nas WHERE nasname = :ip')->execute(['ip' => $nasIp]);
            $radiusDb->prepare(
                'INSERT INTO nas (nasname, shortname, type, secret, description) VALUES (:ip, :shortname, :type, :secret, :desc)'
            )->execute([
                'ip' => $nasIp, 'shortname' => $name, 'type' => $nasType, 'secret' => $secret, 'desc' => $description,
            ]);

            $panelDb->commit();
            $radiusDb->commit();

            logActivity($_SESSION['user_id'], $_SESSION['username'], $action === 'create' ? 'nas_created' : 'nas_updated', 'nas', $nasId, $name);
            redirectWithMessage(APP_BASE_URL . '/pages/nas.php', __('nas_saved'), 'success');
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            if ($radiusDb->inTransaction()) $radiusDb->rollBack();
            error_log('NAS save failed: ' . $e->getMessage());
            redirectWithMessage(APP_BASE_URL . '/pages/nas.php', __('nas_save_error'), 'error');
        }
    }

    if ($action === 'delete') {
        $nasId = (int) ($_POST['nas_id'] ?? 0);
        $stmt = $panelDb->prepare('SELECT * FROM nas_devices WHERE id = :id');
        $stmt->execute(['id' => $nasId]);
        $nas = $stmt->fetch();
        if ($nas) {
            $panelDb->prepare('DELETE FROM nas_devices WHERE id = :id')->execute(['id' => $nasId]);
            $radiusDb->prepare('DELETE FROM nas WHERE nasname = :ip')->execute(['ip' => $nas['nas_ip']]);
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'nas_deleted', 'nas', $nasId, $nas['name']);
            redirectWithMessage(APP_BASE_URL . '/pages/nas.php', __('nas_deleted'), 'success');
        }
    }
}

$devices = $panelDb->query('SELECT * FROM nas_devices ORDER BY name')->fetchAll();

// بررسی وضعیت آنلاین/آفلاین هر دستگاه (پینگ واقعی، در لحظه‌ی بار شدن صفحه)
foreach ($devices as &$d) {
    $d['is_online'] = pingHost($d['nas_ip']);
}
unset($d);

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('nas_devices_label'); ?></h2>
            <div class="card-subtitle"><?php echo __('nas_subtitle'); ?></div>
        </div>
        <button class="btn btn-primary" data-modal-open="modal-create-nas"><?php echo __('add_device'); ?></button>
    </div>

    <?php if (empty($devices)): ?>
        <div class="empty-state"><div class="icon"><?php echo icon('router'); ?></div><?php echo __('no_nas_yet'); ?></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th><?php echo __('status_label'); ?></th><th><?php echo __('name_label'); ?></th><th><?php echo __('ip'); ?></th><th><?php echo __('type'); ?></th><th><?php echo __('description'); ?></th><th><?php echo __('actions'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($devices as $d): ?>
                    <tr>
                        <td>
                            <?php if ($d['is_online'] === true): ?>
                                <span class="badge status-active"><span class="dot"></span><?php echo __('online'); ?></span>
                            <?php elseif ($d['is_online'] === false): ?>
                                <span class="badge status-expired"><span class="dot"></span><?php echo __('offline'); ?></span>
                            <?php else: ?>
                                <span class="badge status-disabled"><span class="dot"></span><?php echo __('unknown'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e($d['name']); ?></td>
                        <td class="mono"><?php echo e($d['nas_ip']); ?></td>
                        <td><?php echo e($d['nas_type']); ?></td>
                        <td class="text-muted"><?php echo e($d['description']) ?: '-'; ?></td>
                        <td>
                            <div class="btn-group">
                                <?php if ($d['nas_type'] === 'mikrotik'): ?><a class="btn btn-secondary btn-sm" href="<?php echo APP_BASE_URL; ?>/pages/nas_api.php?id=<?php echo (int)$d['id']; ?>">MikroTik API</a><?php endif; ?>
                                <button class="btn btn-secondary btn-sm" data-modal-open="edit-nas-<?php echo $d['id']; ?>"><?php echo __('edit'); ?></button>
                                <form method="POST" data-confirm="<?php echo __e('confirm_delete_device', ['name' => e($d['name'])]); ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="nas_id" value="<?php echo $d['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?php echo __('delete'); ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
function renderNasForm(string $modalId, string $title, string $action, ?array $nas = null): void {
    $isEdit = $nas !== null;
    ?>
    <div class="modal-overlay" id="<?php echo $modalId; ?>">
        <div class="modal-box">
            <div class="modal-box-header"><h3><?php echo e($title); ?></h3><button class="modal-close" data-modal-close>&times;</button></div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="<?php echo $action; ?>">
                <?php if ($isEdit): ?><input type="hidden" name="nas_id" value="<?php echo $nas['id']; ?>"><?php endif; ?>

                <div class="form-group">
                    <label class="form-label"><?php echo __('display_name_req'); ?></label>
                    <input type="text" name="name" class="form-control" required value="<?php echo $isEdit ? e($nas['name']) : ''; ?>" placeholder="مثلاً: میکروتیک شعبه مرکزی">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('nas_ip'); ?></label>
                        <input type="text" name="nas_ip" class="form-control mono" required value="<?php echo $isEdit ? e($nas['nas_ip']) : ''; ?>" placeholder="192.168.1.1">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo __('device_type'); ?></label>
                        <select name="nas_type" class="form-control">
                            <?php foreach (['mikrotik'=>__('mikrotik'),'cisco'=>__('cisco'),'other'=>__('other')] as $val=>$lbl): ?>
                                <option value="<?php echo $val; ?>" <?php echo ($isEdit && $nas['nas_type']===$val) ? 'selected':''; ?>><?php echo $lbl; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('secret_shared_key'); ?></label>
                    <input type="text" name="secret" class="form-control mono" required value="<?php echo $isEdit ? e($nas['secret']) : ''; ?>">
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('description'); ?></label>
                    <input type="text" name="description" class="form-control" value="<?php echo $isEdit ? e($nas['description']) : ''; ?>">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><?php echo $isEdit ? __('save_changes'):__('create_device'); ?></button>
            </form>
        </div>
    </div>
    <?php
}
renderNasForm('modal-create-nas', __('new_nas'), 'create');
foreach ($devices as $d) {
    renderNasForm('edit-nas-' . $d['id'], __('edit_device'), 'update', $d);
}
?>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
