<?php
// pages/bulk_create.php — ساخت دسته‌جمعی اکانت از لیست متن
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_sync.php';

if (!isAdmin() && !isReseller()) {
    http_response_code(403);
    die(__('admin_only'));
}

$pageTitle = __('bulk_create_accounts');
$panelDb = getPanelDB();
$message = ''; $messageType = 'info';

$groups = getOwnGroups();
$plans = getAssignablePlans();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $raw = trim($_POST['accounts_list'] ?? '');
    $defaultGroupId = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    $defaultPlanId = !empty($_POST['plan_id']) ? (int)$_POST['plan_id'] : null;

    $lines = array_filter(array_map('trim', explode("\n", $raw)), 'strlen');
    $success = 0; $fail = 0; $errors = [];

    foreach ($lines as $lineNum => $line) {
        $parts = str_getcsv($line, ',');
        $username = trim($parts[0] ?? '');
        $password = trim($parts[1] ?? '');
        $fullName = trim($parts[2] ?? '');
        $mobile = trim($parts[3] ?? '');
        $groupId = !empty($parts[4]) ? (int)$parts[4] : $defaultGroupId;
        $planId = !empty($parts[5]) ? (int)$parts[5] : $defaultPlanId;
        $note = trim($parts[6] ?? '');

        if ($username === '' || $password === '') {
            $fail++;
            $errors[] = "خط  " . ($lineNum + 1) . ": نام کاربری یا رمز عبور خالی است.";
            continue;
        }
        if (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) {
            $fail++;
            $errors[] = "خط  " . ($lineNum + 1) . ": نام کاربری «{$username}» فرمت نامعتبر دارد.";
            continue;
        }

        $quota = checkUserQuota();
        if (!$quota['allowed']) {
            $fail++;
            $errors[] = "خط  " . ($lineNum + 1) . ": سهمیه ساخت اکانت تکمیل شده است.";
            continue;
        }

        $check = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
        $check->execute(['u' => $username]);
        if ($check->fetch()) {
            $fail++;
            $errors[] = "خط  " . ($lineNum + 1) . ": نام کاربری «{$username}» قبلاً ثبت شده است.";
            continue;
        }

        $planExpiresAt = null;
        $plan = null;
        if ($planId) {
            $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
            $planStmt->execute(['id' => $planId]);
            $plan = $planStmt->fetch();
            if ($plan) {
                $planExpiresAt = $plan['duration_days'] > 0
                    ? date('Y-m-d H:i:s', strtotime("+{$plan['duration_days']} days"))
                    : null;
            }
        }

        try {
            $panelDb->beginTransaction();
            $insert = $panelDb->prepare(
                'INSERT INTO accounts (username, owner_id, group_id, plan_id, full_name, mobile, note, status, plan_assigned_at, plan_expires_at)
                 VALUES (:username, :owner_id, :group_id, :plan_id, :full_name, :mobile, :note, "active", :assigned_at, :expires_at)'
            );
            $insert->execute([
                'username'    => $username,
                'owner_id'    => $_SESSION['user_id'],
                'group_id'    => $groupId,
                'plan_id'     => $planId,
                'full_name'   => $fullName,
                'mobile'      => $mobile,
                'note'        => $note ?: 'ساخت دسته‌جمعی',
                'assigned_at' => date('Y-m-d H:i:s'),
                'expires_at'  => $planExpiresAt,
            ]);
            $accountId = (int) $panelDb->lastInsertId();

            if ($planId && $plan) {
                $hist = $panelDb->prepare(
                    'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                     VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl, :note)'
                );
                $hist->execute([
                    'aid' => $accountId, 'pid' => $planId, 'pname' => $plan['name'],
                    'by' => $_SESSION['user_id'], 'exp' => $planExpiresAt,
                    'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
                    'note' => 'ساخت دسته‌جمعی',
                ]);
            }

            $panelDb->commit();
            syncAccountToRadius($username, $password);
            if ($planId && $plan) {
                setSimultaneousUse($username, (int)$plan['simultaneous_use']);
                setAccountExpiration($username, $planExpiresAt);
            }
            logActivity($_SESSION['user_id'], $_SESSION['username'], 'bulk_account_created', 'account', $accountId, $username);
            $success++;
        } catch (Throwable $e) {
            if ($panelDb->inTransaction()) $panelDb->rollBack();
            $fail++;
            $errors[] = "خط  " . ($lineNum + 1) . ": خطا در ساخت «{$username}» — " . $e->getMessage();
        }
    }

    $message = "تکمیل شد: {$success} اکانت ساخته شد، {$fail} خطا.";
    $messageType = $fail > 0 ? 'warning' : 'success';
    if (!empty($errors)) {
        $message .= '<br><details style="margin-top:8px;"><summary>جزئیات خطاها</summary><ul style="max-height:200px; overflow:auto; font-size:0.82rem; margin-top:6px;">';
        foreach ($errors as $err) $message .= '<li>' . htmlspecialchars($err) . '</li>';
        $message .= '</ul></details>';
    }
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card animate-fade-in">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('bulk_create_accounts'); ?></h2>
            <div class="card-subtitle"><?php echo __('bulk_create_subtitle'); ?></div>
        </div>
    </div>
    <?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?>" style="margin:16px 20px 0;"><?php echo $message; ?></div><?php endif; ?>

    <form method="POST" style="padding: 20px;">
        <?php echo csrfField(); ?>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('group'); ?> (پیش‌فرض برای همه)</label>
                <select name="group_id" class="form-control">
                    <option value=""><?php echo __('no_group'); ?></option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo $g['id']; ?>"><?php echo e($g['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('plan'); ?> (پیش‌فرض برای همه)</label>
                <select name="plan_id" class="form-control">
                    <option value=""><?php echo __('no_plan_label'); ?></option>
                    <?php foreach ($plans as $p): ?>
                        <option value="<?php echo $p['id']; ?>"><?php echo e($p['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label"><?php echo __('accounts_list'); ?> <span class="text-muted">(<?php echo __('one_per_line'); ?>)</span></label>
            <textarea name="accounts_list" class="form-control" rows="12" required placeholder="username,password,full_name,mobile,group_id,plan_id,note&#10;user1001,Pass1234,علی محمدی,09120000000,1,2,یاددشت&#10;user1002,Pass5678,رضا کریمی,09120000001,1,3," style="font-family: var(--font-mono); font-size: 0.85rem; line-height: 1.6;"></textarea>
            <div class="form-hint">فرمت هر خط: <code>username,password,full_name,mobile,group_id,plan_id,note</code><br>
            فیلدهای group_id و plan_id اختیاری هستند — اگر خالی باشند، از مقادیر پیش‌فرض بالا استفاده می‌شود. فیلد note هم اختیاری است.</div>
        </div>
        <div class="btn-group">
            <button type="submit" class="btn btn-primary"><?php echo __('create_account_label'); ?> (<?php echo __('bulk_create_accounts'); ?>)</button>
            <button type="button" class="btn btn-secondary" onclick="document.querySelector('textarea').value='';"><?php echo __('cancel'); ?></button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
