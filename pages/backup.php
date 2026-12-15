<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/radius_sync.php';

$canExport = hasPermission('backup.export');
$canImport = hasPermission('backup.import');
// Full backups contain NAS shared secrets and cleartext subscriber passwords.
$canExportFull = isSuperAdmin();
$canImportFull = isSuperAdmin();

if (!$canExport && !$canImport) {
    http_response_code(403);
    die(__('forbidden'));
}

$pageTitle = __('backup_import');
$panelDb = getPanelDB();

// =====================================================================
// EXPORT
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $canExport) {
    $action = $_GET['action'];

    if ($action === 'export_full' && !$canExportFull) {
        http_response_code(403);
        die(__('forbidden'));
    }

    if ($action === 'export_accounts') {
        // Export فقط اکانت‌ها (با پلن و گروه)
        $ownerFilter = ownershipFilter('a');
        $stmt = $panelDb->prepare(
            "SELECT a.username, a.full_name, a.mobile, a.note, a.status,
                    a.used_upload_mb, a.used_download_mb,
                    a.plan_assigned_at, a.plan_expires_at,
                    p.name AS plan_name, p.duration_days,
                    p.upload_limit_mb, p.download_limit_mb, p.total_limit_mb,
                    p.simultaneous_use,
                    g.name AS group_name,
                    pu.username AS owner_username,
                    a.created_at
             FROM accounts a
             LEFT JOIN plans p ON p.id = a.plan_id
             LEFT JOIN account_groups g ON g.id = a.group_id
             LEFT JOIN panel_users pu ON pu.id = a.owner_id
             WHERE {$ownerFilter['sql']}
             ORDER BY a.created_at ASC"
        );
        $stmt->execute($ownerFilter['params']);
        $accounts = $stmt->fetchAll();

        // رمزهای عبور از radcheck
        $radiusDb = getRadiusDB();
        $passwords = [];
        if (!empty($accounts)) {
            $usernames = array_column($accounts, 'username');
            $placeholders = implode(',', array_fill(0, count($usernames), '?'));
            $passStmt = $radiusDb->prepare(
                "SELECT username, value FROM radcheck WHERE attribute = 'Cleartext-Password' AND username IN ($placeholders)"
            );
            $passStmt->execute($usernames);
            foreach ($passStmt->fetchAll() as $row) {
                $passwords[$row['username']] = $row['value'];
            }
        }

        foreach ($accounts as &$acc) {
            $acc['password'] = $passwords[$acc['username']] ?? null;
        }
        unset($acc);

        $export = [
            'type'       => 'hd_radius_accounts',
            'version'    => '1.0',
            'exported_at' => date('Y-m-d H:i:s'),
            'exported_by' => $_SESSION['username'],
            'count'      => count($accounts),
            'accounts'   => $accounts,
        ];

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'export_accounts', null, null, count($accounts) . __('account_suffix'));

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="hd-radius-accounts-' . date('Y-m-d-Hi') . '.json"');
        echo json_encode($export, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'export_full') {
        // بکاپ کامل سیستم
        $data = [
            'type'        => 'hd_radius_full_backup',
            'version'     => '1.0',
            'exported_at' => date('Y-m-d H:i:s'),
            'exported_by' => $_SESSION['username'],
        ];

        // پلن‌ها
        $data['plans'] = $panelDb->query('SELECT * FROM plans')->fetchAll();

        // گروه‌های اکانت
        $data['account_groups'] = $panelDb->query('SELECT * FROM account_groups')->fetchAll();

        // ریسلرها (بدون پسورد hash)
        $data['resellers'] = $panelDb->query(
            "SELECT pu.username, pu.full_name, pu.email, pu.user_quota,
                    pu.can_manage_plans, pu.can_delete_accounts, pu.is_active
             FROM panel_users pu
             WHERE pu.role_id = (SELECT id FROM roles WHERE name = 'reseller')"
        )->fetchAll();

        // NAS devices
        $data['nas_devices'] = $panelDb->query(
            'SELECT name, nas_ip, secret, nas_type, ports, description, is_active FROM nas_devices'
        )->fetchAll();

        // اکانت‌ها با رمز عبور از radcheck
        $allAccounts = $panelDb->query(
            "SELECT a.*, p.name AS plan_name, g.name AS group_name, pu.username AS owner_username
             FROM accounts a
             LEFT JOIN plans p ON p.id = a.plan_id
             LEFT JOIN account_groups g ON g.id = a.group_id
             LEFT JOIN panel_users pu ON pu.id = a.owner_id
             ORDER BY a.created_at ASC"
        )->fetchAll();

        $radiusDb = getRadiusDB();
        if (!empty($allAccounts)) {
            $usernames = array_column($allAccounts, 'username');
            $placeholders = implode(',', array_fill(0, count($usernames), '?'));
            $passStmt = $radiusDb->prepare(
                "SELECT username, value FROM radcheck WHERE attribute = 'Cleartext-Password' AND username IN ($placeholders)"
            );
            $passStmt->execute($usernames);
            $passwords = [];
            foreach ($passStmt->fetchAll() as $row) {
                $passwords[$row['username']] = $row['value'];
            }
            foreach ($allAccounts as &$acc) {
                $acc['password'] = $passwords[$acc['username']] ?? null;
            }
            unset($acc);
        }

        $data['accounts'] = $allAccounts;
        $data['account_count'] = count($allAccounts);

        // تنظیمات سیستم
        $data['settings'] = $panelDb->query('SELECT * FROM settings')->fetchAll();

        logActivity($_SESSION['user_id'], $_SESSION['username'], 'export_full_backup', null, null, __('full_backup'));

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="hd-radius-full-backup-' . date('Y-m-d-Hi') . '.json"');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}

// =====================================================================
// IMPORT
// =====================================================================
$importResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canImport) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/backup.php', __('invalid_request'), 'error');
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'import_full' && !$canImportFull) {
        http_response_code(403);
        die(__('forbidden'));
    }
    $onDuplicate = $_POST['on_duplicate'] ?? 'skip'; // skip | overwrite

    if (in_array($action, ['import_accounts', 'import_full'])) {
        $uploadedFile = $_FILES['backup_file'] ?? null;

        if (!$uploadedFile || $uploadedFile['error'] !== UPLOAD_ERR_OK) {
            redirectWithMessage(APP_BASE_URL . '/pages/backup.php', __('upload_error'), 'error');
        }

        $content = file_get_contents($uploadedFile['tmp_name']);
        $data = json_decode($content, true);

        if (!$data || !isset($data['type'])) {
            redirectWithMessage(APP_BASE_URL . '/pages/backup.php', __('invalid_json'), 'error');
        }

        $imported = 0;
        $skipped = 0;
        $errors = 0;
        $radiusDb = getRadiusDB();

        if ($action === 'import_accounts' && $data['type'] === 'hd_radius_accounts') {
            $accounts = $data['accounts'] ?? [];

            foreach ($accounts as $acc) {
                try {
                    $username = trim($acc['username'] ?? '');
                    if ($username === '') { $errors++; continue; }

                    // بررسی تکراری بودن
                    $existing = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
                    $existing->execute(['u' => $username]);
                    $exists = $existing->fetch();

                    if ($exists && $onDuplicate === 'skip') {
                        $skipped++;
                        continue;
                    }

                    if ($exists && $onDuplicate === 'overwrite') {
                        // به‌روزرسانی اطلاعات اکانت موجود (بدون تغییر owner)
                        $upd = $panelDb->prepare(
                            'UPDATE accounts SET full_name=:fn, mobile=:mb, note=:nt, status=:st WHERE username=:u'
                        );
                        $upd->execute([
                            'fn' => $acc['full_name'] ?? null,
                            'mb' => $acc['mobile'] ?? null,
                            'nt' => $acc['note'] ?? null,
                            'st' => $acc['status'] ?? 'active',
                            'u'  => $username,
                        ]);

                        if (!empty($acc['password'])) {
                            syncAccountToRadius($username, $acc['password']);
                        }
                        $imported++;
                        continue;
                    }

                    // درج اکانت جدید
                    $ins = $panelDb->prepare(
                        'INSERT INTO accounts (username, owner_id, full_name, mobile, note, status, created_at)
                         VALUES (:u, :owner, :fn, :mb, :nt, :st, :ca)'
                    );
                    $ins->execute([
                        'u'     => $username,
                        'owner' => $_SESSION['user_id'],
                        'fn'    => $acc['full_name'] ?? null,
                        'mb'    => $acc['mobile'] ?? null,
                        'nt'    => $acc['note'] ?? null,
                        'st'    => $acc['status'] ?? 'active',
                        'ca'    => $acc['created_at'] ?? date('Y-m-d H:i:s'),
                    ]);

                    // sync رمز عبور
                    if (!empty($acc['password'])) {
                        syncAccountToRadius($username, $acc['password']);
                    }

                    // sync تاریخ انقضا
                    if (!empty($acc['plan_expires_at'])) {
                        setAccountExpiration($username, $acc['plan_expires_at']);
                    }

                    $imported++;
                } catch (Throwable $e) {
                    error_log("Import account error ({$acc['username']}): " . $e->getMessage());
                    $errors++;
                }
            }

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'import_accounts', null, null,
                __('import_result'));

            $importResult = compact('imported', 'skipped', 'errors');

        } elseif ($action === 'import_full' && $data['type'] === 'hd_radius_full_backup') {
            // ایمپورت بکاپ کامل

            // NAS devices
            foreach ($data['nas_devices'] ?? [] as $nas) {
                try {
                    $chk = $panelDb->prepare('SELECT id FROM nas_devices WHERE nas_ip = :ip');
                    $chk->execute(['ip' => $nas['nas_ip']]);
                    if ($chk->fetch() && $onDuplicate === 'skip') { $skipped++; continue; }

                    $panelDb->prepare(
                        'INSERT INTO nas_devices (name, nas_ip, secret, nas_type, ports, description, is_active, created_by)
                         VALUES (:name, :ip, :secret, :type, :ports, :desc, :active, :by)
                         ON DUPLICATE KEY UPDATE secret=VALUES(secret), name=VALUES(name)'
                    )->execute([
                        'name'   => $nas['name'],
                        'ip'     => $nas['nas_ip'],
                        'secret' => $nas['secret'],
                        'type'   => $nas['nas_type'] ?? 'other',
                        'ports'  => $nas['ports'] ?? null,
                        'desc'   => $nas['description'] ?? null,
                        'active' => $nas['is_active'] ?? 1,
                        'by'     => $_SESSION['user_id'],
                    ]);

                    // sync به radius.nas
                    $radiusDb->prepare('DELETE FROM nas WHERE nasname = :ip')->execute(['ip' => $nas['nas_ip']]);
                    $radiusDb->prepare(
                        'INSERT INTO nas (nasname, shortname, type, secret, description) VALUES (:ip, :name, :type, :secret, :desc)'
                    )->execute([
                        'ip'     => $nas['nas_ip'],
                        'name'   => $nas['name'],
                        'type'   => $nas['nas_type'] ?? 'other',
                        'secret' => $nas['secret'],
                        'desc'   => $nas['description'] ?? null,
                    ]);
                    $imported++;
                } catch (Throwable $e) { $errors++; }
            }

            // اکانت‌ها
            foreach ($data['accounts'] ?? [] as $acc) {
                try {
                    $username = trim($acc['username'] ?? '');
                    if ($username === '') { $errors++; continue; }

                    $existing = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
                    $existing->execute(['u' => $username]);
                    $exists = $existing->fetch();

                    if ($exists && $onDuplicate === 'skip') { $skipped++; continue; }

                    if ($exists) {
                        $panelDb->prepare('UPDATE accounts SET full_name=:fn, mobile=:mb, note=:nt, status=:st WHERE username=:u')
                            ->execute([
                                'fn' => $acc['full_name'] ?? null,
                                'mb' => $acc['mobile'] ?? null,
                                'nt' => $acc['note'] ?? null,
                                'st' => $acc['status'] ?? 'active',
                                'u'  => $username,
                            ]);
                    } else {
                        $panelDb->prepare(
                            'INSERT INTO accounts (username, owner_id, full_name, mobile, note, status, created_at)
                             VALUES (:u, :owner, :fn, :mb, :nt, :st, :ca)'
                        )->execute([
                            'u'     => $username,
                            'owner' => $_SESSION['user_id'],
                            'fn'    => $acc['full_name'] ?? null,
                            'mb'    => $acc['mobile'] ?? null,
                            'nt'    => $acc['note'] ?? null,
                            'st'    => $acc['status'] ?? 'active',
                            'ca'    => $acc['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }

                    if (!empty($acc['password'])) {
                        syncAccountToRadius($username, $acc['password']);
                    }
                    if (!empty($acc['plan_expires_at'])) {
                        setAccountExpiration($username, $acc['plan_expires_at']);
                    }

                    $imported++;
                } catch (Throwable $e) { $errors++; }
            }

            logActivity($_SESSION['user_id'], $_SESSION['username'], 'import_full_backup', null, null,
                __('import_full_result'));

            $importResult = compact('imported', 'skipped', 'errors');
        } else {
            redirectWithMessage(APP_BASE_URL . '/pages/backup.php', __('file_type_mismatch'), 'error');
        }
    }
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="form-row" style="align-items:start;">

<?php if ($canExport): ?>
<div class="card mt-0">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('export_backup'); ?></h2>
            <div class="card-subtitle"><?php echo __('download_info_json'); ?></div>
        </div>
    </div>

    <div style="display:flex; flex-direction:column; gap:12px;">
        <div class="card" style="border: 1px solid var(--border-strong);">
            <h3 style="font-size:0.95rem; margin:0 0 6px;"><?php echo __('export_accounts'); ?></h3>
            <p class="text-muted" style="font-size:0.85rem; margin:0 0 14px;">
                <?php echo __e("export_accounts_desc"); ?>
            </p>
            <a href="<?php echo APP_BASE_URL; ?>/pages/backup.php?action=export_accounts" class="btn btn-primary btn-sm">
                <?php echo icon('arrow-down'); ?> <?php echo __("download_accounts_json"); ?>
            </a>
        </div>

        <?php if ($canExportFull): ?>
        <div class="card" style="border: 1px solid var(--border-strong);">
            <h3 style="font-size:0.95rem; margin:0 0 6px;"><?php echo __('full_backup_label'); ?></h3>
            <p class="text-muted" style="font-size:0.85rem; margin:0 0 14px;">
                <?php echo __e("export_full_desc"); ?>
            </p>
            <a href="<?php echo APP_BASE_URL; ?>/pages/backup.php?action=export_full" class="btn btn-secondary btn-sm">
                <?php echo icon('arrow-down'); ?> <?php echo __("download_full_backup"); ?>
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($canImport): ?>
<div class="card mt-0">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo __('import_restore'); ?></h2>
            <div class="card-subtitle"><?php echo __('upload_json_backup'); ?></div>
        </div>
    </div>

    <?php if ($importResult !== null): ?>
    <div class="alert <?php echo $importResult['errors'] > 0 && $importResult['imported'] === 0 ? 'error' : 'success'; ?>" style="margin-bottom:16px;">
        موفق: <?php echo $importResult['imported']; ?> |
        رد شده: <?php echo $importResult['skipped']; ?> |
        خطا: <?php echo $importResult['errors']; ?>
    </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <?php echo csrfField(); ?>

        <div class="form-group">
            <label class="form-label"><?php echo __('import_type'); ?></label>
            <select name="action" class="form-control" required>
                <option value="import_accounts"><?php echo __('accounts_only_from_export'); ?></option>
                <?php if ($canImportFull): ?><option value="import_full"><?php echo __('full_backup_from_full'); ?></option><?php endif; ?>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label"><?php echo __('duplicate_behavior'); ?></label>
            <select name="on_duplicate" class="form-control">
                <option value="skip"><?php echo __('skip_mode'); ?></option>
                <option value="overwrite"><?php echo __('overwrite_mode'); ?></option>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label"><?php echo __('backup_json_file'); ?></label>
            <input type="file" name="backup_file" class="form-control" accept=".json" required>
            <div class="form-hint"><?php echo __('json_export_only'); ?></div>
        </div>

        <div class="alert info" style="margin-bottom:16px; font-size:0.85rem;">
            <?php echo __e("import_full_warning"); ?>
        </div>

        <button type="submit" class="btn btn-primary" data-confirm="<?php echo __e('import_confirm'); ?>">
            <?php echo icon('arrow-up'); ?> <?php echo __("start_import"); ?>
        </button>
    </form>
</div>
<?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
