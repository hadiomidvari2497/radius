<?php
// pages/bulk_create.php — ساخت دسته‌جمعی اکانت (CSV + Generator)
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

function generateUsername($prefix, $useNumber, $digits, $start, $index): string {
    if (!$useNumber) return $prefix;
    $num = $start + $index;
    return $prefix . str_pad((string)$num, $digits, '0', STR_PAD_LEFT);
}

function generatePassword($type, $length): string {
    $chars = '';
    if ($type === 'letters' || $type === 'mixed') $chars .= 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    if ($type === 'numbers' || $type === 'mixed') $chars .= '0123456789';
    if ($type === 'mixed') $chars .= '!@#$%^&*';
    if ($chars === '') $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    $pass = '';
    for ($i = 0; $i < $length; $i++) {
        $pass .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $pass;
}

function downloadCsv($accounts) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="accounts-' . date('Y-m-d-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Username', 'Password', 'Full Name', 'Mobile', 'Group', 'Plan', 'Status']);
    foreach ($accounts as $acc) {
        fputcsv($out, [$acc['username'], $acc['password'], $acc['full_name'], $acc['mobile'], $acc['group_name'] ?? '', $acc['plan_name'] ?? '', 'active']);
    }
    fclose($out);
    exit;
}

function xlsxEscape($value): string {
    return htmlspecialchars((string) $value, ENT_XML1 | ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8');
}

function xlsxInlineCell($value, string $style = ''): string {
    $styleAttr = $style !== '' ? ' s="' . $style . '"' : '';
    return '<c' . $styleAttr . ' t="inlineStr"><is><t xml:space="preserve">' . xlsxEscape($value) . '</t></is></c>';
}

function createZip(array $files): string {
    $localHeaders = '';
    $centralDirectory = '';
    $offset = 0;

    foreach ($files as $name => $content) {
        $name = str_replace('\\', '/', $name);
        $nameBytes = strlen($name);
        $contentBytes = strlen($content);
        $crc = crc32($content);

        $localHeaders .= "PK\x03\x04"
            . pack('v', 10)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('V', $crc)
            . pack('V', $contentBytes)
            . pack('V', $contentBytes)
            . pack('v', $nameBytes)
            . pack('v', 0)
            . $name
            . $content;

        $centralDirectory .= "PK\x01\x02"
            . pack('v', 20)
            . pack('v', 20)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('V', $crc)
            . pack('V', $contentBytes)
            . pack('V', $contentBytes)
            . pack('v', $nameBytes)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', 0)
            . pack('V', 0)
            . pack('V', $offset)
            . $name;

        $offset += 30 + $nameBytes + $contentBytes;
    }

    $centralOffset = strlen($localHeaders);
    $centralSize = strlen($centralDirectory);
    $count = count($files);

    return $localHeaders
        . $centralDirectory
        . "PK\x05\x06"
        . pack('v', 0)
        . pack('v', 0)
        . pack('v', $count)
        . pack('v', $count)
        . pack('V', $centralSize)
        . pack('V', $centralOffset)
        . pack('v', 0);
}

function downloadXlsx($accounts) {
    $files = [];
    $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>';
    $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/package/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>';
    $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Accounts" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $files['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>HD Radius</dc:creator><cp:lastModifiedBy>HD Radius</cp:lastModifiedBy></cp:coreProperties>';
    $files['docProps/app.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>HD Radius</Application></Properties>';
    $files['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheetData><row>';
    foreach (['Username', 'Password', 'Full Name', 'Mobile', 'Group', 'Plan', 'Status'] as $header) {
        $xml .= xlsxInlineCell($header, '1');
    }
    $xml .= '</row>';

    foreach ($accounts as $acc) {
        $xml .= '<row>';
        foreach ([$acc['username'], $acc['password'], $acc['full_name'], $acc['mobile'], $acc['group_name'] ?? '', $acc['plan_name'] ?? '', 'active'] as $value) {
            $xml .= xlsxInlineCell($value);
        }
        $xml .= '</row>';
    }

    $xml .= '</sheetData></worksheet>';
    $files['xl/worksheets/sheet1.xml'] = $xml;

    $zip = createZip($files);
    $filename = 'accounts-' . date('Y-m-d-His') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($zip));
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $zip;
    exit;
}

function downloadXlsxLegacy($accounts) {
    if (!class_exists('ZipArchive')) {
        downloadCsv($accounts);
        return;
    }
    $filename = 'accounts-' . date('Y-m-d-His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $zip = new ZipArchive();
    $zip->open($filename, ZipArchive::CREATE);
    
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Accounts" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>HD Radius</dc:creator><cp:lastModifiedBy>HD Radius</cp:lastModifiedBy></cp:coreProperties>');
    $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>HD Radius</Application></Properties>');
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheetData><row>';
    $headers = ['Username', 'Password', 'Full Name', 'Mobile', 'Group', 'Plan', 'Status'];
    foreach ($headers as $h) {
        $xml .= '<c s="1"><v>' . htmlspecialchars($h, ENT_XML1) . '</v></c>';
    }
    $xml .= '</row>';
    foreach ($accounts as $acc) {
        $xml .= '<row>';
        foreach ([$acc['username'], $acc['password'], $acc['full_name'], $acc['mobile'], $acc['group_name'] ?? '', $acc['plan_name'] ?? '', 'active'] as $val) {
            $xml .= '<c t="inlineStr"><is><t>' . htmlspecialchars((string)$val, ENT_XML1) . '</t></is></c>';
        }
        $xml .= '</row>';
    }
    $xml .= '</sheetData></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
    $zip->close();
    
    readfile($filename);
    unlink($filename);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $createdAccounts = [];
    
    if (isset($_POST['download_format'])) {
        $createdAccounts = $_SESSION['bulk_created_accounts'] ?? [];
        if (!empty($createdAccounts)) {
            if ($_POST['download_format'] === 'xlsx') {
                downloadXlsx($createdAccounts);
            } else {
                downloadCsv($createdAccounts);
            }
        }
        exit;
    }
    
    $mode = $_POST['mode'] ?? 'generate';
    $defaultGroupId = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    $defaultPlanId = !empty($_POST['plan_id']) ? (int)$_POST['plan_id'] : null;
    if ($defaultPlanId && !canUsePlan($defaultPlanId)) redirectWithMessage(APP_BASE_URL . '/pages/bulk_create.php', __('plan_not_available'), 'error');
    $success = 0; $fail = 0; $errors = [];
    @set_time_limit(0);
    $ownGroupIds = array_map('intval', array_column($groups, 'id'));
    if ($defaultGroupId && !in_array($defaultGroupId, $ownGroupIds, true)) $defaultGroupId = null;
    $createdAccounts = [];

    if ($mode === 'generate') {
        $prefix = trim($_POST['prefix'] ?? '');
        $useNumber = isset($_POST['use_number']);
        $digits = max(1, min(6, (int)($_POST['digits'] ?? 4)));
        $start = max(0, (int)($_POST['start'] ?? 1));
        $passType = $_POST['pass_type'] ?? 'mixed';
        $passLen = max(6, min(32, (int)($_POST['pass_len'] ?? 10)));
        $count = max(1, min(5000, (int)($_POST['count'] ?? 10)));
        $fullName = trim($_POST['full_name'] ?? '');
        $mobile = trim($_POST['mobile'] ?? '');
        $note = trim($_POST['note'] ?? __('bulk_create_default_note'));

        for ($i = 0; $i < $count; $i++) {
            $username = generateUsername($prefix, $useNumber, $digits, $start, $i);
            $password = generatePassword($passType, $passLen);

            if (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) {
                $fail++;
                $errors[] = __('bulk_create_invalid_username', ['line' => $i + 1, 'username' => $username]);
                continue;
            }

            $quota = checkUserQuota();
            if (!$quota['allowed']) {
                $fail++;
                $errors[] = __('bulk_create_quota_reached', ['username' => $username]);
                break;
            }

            $check = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
            $check->execute(['u' => $username]);
            if ($check->fetch()) {
                $fail++;
                $errors[] = __('bulk_create_duplicate_username', ['username' => $username]);
                continue;
            }

            $planExpiresAt = null;
            $plan = null;
            if ($defaultPlanId) {
                $planStmt = $panelDb->prepare('SELECT * FROM plans WHERE id = :id');
                $planStmt->execute(['id' => $defaultPlanId]);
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
                    'group_id'    => $defaultGroupId,
                    'plan_id'     => $defaultPlanId,
                    'full_name'   => $fullName,
                    'mobile'      => $mobile,
                    'note'        => $note,
                    'assigned_at' => date('Y-m-d H:i:s'),
                    'expires_at'  => $planExpiresAt,
                ]);
                $accountId = (int) $panelDb->lastInsertId();

                if ($defaultPlanId && $plan) {
                    $hist = $panelDb->prepare(
                        'INSERT INTO account_plan_history (account_id, plan_id, plan_name_snapshot, assigned_by, expires_at, upload_limit_mb, download_limit_mb, total_limit_mb, note)
                         VALUES (:aid, :pid, :pname, :by, :exp, :ul, :dl, :tl, :note)'
                    );
                    $hist->execute([
                        'aid' => $accountId, 'pid' => $defaultPlanId, 'pname' => $plan['name'],
                        'by' => $_SESSION['user_id'], 'exp' => $planExpiresAt,
                        'ul' => $plan['upload_limit_mb'], 'dl' => $plan['download_limit_mb'], 'tl' => $plan['total_limit_mb'],
                        'note' => __('bulk_create_default_note'),
                    ]);
                }

                $panelDb->commit();
                syncAccountToRadius($username, $password);
                if ($defaultPlanId && $plan) {
                    setSimultaneousUse($username, (int)$plan['simultaneous_use']);
                    setAccountExpiration($username, $planExpiresAt);
                }
                logActivity($_SESSION['user_id'], $_SESSION['username'], 'bulk_account_created', 'account', $accountId, $username);
                $createdAccounts[] = [
                    'username' => $username,
                    'password' => $password,
                    'full_name' => $fullName,
                    'mobile' => $mobile,
                    'group_name' => $defaultGroupId ? ($groups[(int)array_search($defaultGroupId, array_column($groups, 'id'))]['name'] ?? '') : '',
                    'plan_name' => $defaultPlanId ? ($plans[(int)array_search($defaultPlanId, array_column($plans, 'id'))]['name'] ?? '') : '',
                ];
                $success++;
            } catch (Throwable $e) {
                if ($panelDb->inTransaction()) $panelDb->rollBack();
                $fail++;
                $errors[] = __('bulk_create_generic_error', ['username' => $username, 'error' => $e->getMessage()]);
            }
        }
    } else {
        $raw = trim($_POST['accounts_list'] ?? '');
        $lines = array_filter(array_map('trim', explode("\n", $raw)), 'strlen');

        foreach ($lines as $lineNum => $line) {
            $parts = str_getcsv($line, ',');
            $username = trim($parts[0] ?? '');
            $password = trim($parts[1] ?? '');
            $fullName = trim($parts[2] ?? '');
            $mobile = trim($parts[3] ?? '');
            $groupId = !empty($parts[4]) ? (int)$parts[4] : $defaultGroupId;
            $planId = !empty($parts[5]) ? (int)$parts[5] : $defaultPlanId;
            $note = trim($parts[6] ?? '');
            // گروه باید متعلق به خود کاربر پنل باشد
            if ($groupId && !in_array($groupId, $ownGroupIds, true)) $groupId = $defaultGroupId;

            if ($username === '' || $password === '') {
                $fail++;
                $errors[] = __('bulk_create_empty_username_password', ['line' => $lineNum + 1]);
                continue;
            }
            if (!preg_match('/^[a-zA-Z0-9_.\-]{3,64}$/', $username)) {
                $fail++;
                $errors[] = __('bulk_create_invalid_username', ['line' => $lineNum + 1, 'username' => $username]);
                continue;
            }

            $quota = checkUserQuota();
            if (!$quota['allowed']) {
                $fail++;
                $errors[] = __('bulk_create_line_quota_reached', ['line' => $lineNum + 1, 'username' => $username]);
                continue;
            }

            $check = $panelDb->prepare('SELECT id FROM accounts WHERE username = :u');
            $check->execute(['u' => $username]);
            if ($check->fetch()) {
                $fail++;
                $errors[] = __('bulk_create_line_duplicate_username', ['line' => $lineNum + 1, 'username' => $username]);
                continue;
            }

            if ($planId && !canUsePlan($planId)) { $fail++; $errors[] = __('plan_not_available'); continue; }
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
                    'note'        => $note ?: __('bulk_create_default_note_short'),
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
                        'note' => __('bulk_create_default_note_short'),
                    ]);
                }

                $panelDb->commit();
                syncAccountToRadius($username, $password);
                if ($planId && $plan) {
                    setSimultaneousUse($username, (int)$plan['simultaneous_use']);
                    setAccountExpiration($username, $planExpiresAt);
                }
                logActivity($_SESSION['user_id'], $_SESSION['username'], 'bulk_account_created', 'account', $accountId, $username);
                $createdAccounts[] = [
                    'username' => $username,
                    'password' => $password,
                    'full_name' => $fullName,
                    'mobile' => $mobile,
                    'group_name' => $groupId ? ($groups[(int)array_search($groupId, array_column($groups, 'id'))]['name'] ?? '') : '',
                    'plan_name' => $planId ? ($plans[(int)array_search($planId, array_column($plans, 'id'))]['name'] ?? '') : '',
                ];
                $success++;
            } catch (Throwable $e) {
                if ($panelDb->inTransaction()) $panelDb->rollBack();
                $fail++;
                $errors[] = __('bulk_create_line_create_error', ['line' => $lineNum + 1, 'username' => $username, 'error' => $e->getMessage()]);
            }
        }
    }

    $message = __('bulk_create_completed', ['success' => $success, 'fail' => $fail]);
    $messageType = $fail > 0 ? 'warning' : 'success';
    if (!empty($errors)) {
        $message .= '<br><details style="margin-top:8px;"><summary>' . e(__('bulk_create_error_details')) . '</summary><ul style="max-height:200px; overflow:auto; font-size:0.82rem; margin-top:6px;">';
        foreach ($errors as $err) $message .= '<li>' . htmlspecialchars($err) . '</li>';
        $message .= '</ul></details>';
    }
    $_SESSION['bulk_created_accounts'] = $createdAccounts;
}

$quota = checkUserQuota();
$remainingQuota = (!isAdmin() && $quota['quota'] !== null) ? max(0, (int) $quota['quota'] - (int) $quota['used']) : null;
$asset = static function (string $path): string {
    return e(APP_BASE_URL . '/' . $path . '?v=' . (int) @filemtime(__DIR__ . '/../' . $path));
};

require_once __DIR__ . '/../includes/layout_header.php';
?>
<link rel="stylesheet" href="<?php echo $asset('assets/css/bulk.css'); ?>">
<div class="bx">
    <?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?>"><?php echo $message; ?></div><?php endif; ?>

    <?php if (!empty($createdAccounts)): ?>
    <section class="bx-panel bx-result">
        <header>
            <div>
                <h2><?php echo __('created_accounts_credentials'); ?></h2>
                <p><?php echo __('credentials_modal_subtitle', ['count' => count($createdAccounts)]); ?></p>
            </div>
            <input type="search" id="bx-search" class="form-control" placeholder="<?php echo __e('search_placeholder'); ?>" aria-label="<?php echo __e('search_placeholder'); ?>">
        </header>
        <div class="bx-row">
            <form method="POST" class="bx-row">
                <?php echo csrfField(); ?>
                <button class="btn btn-success btn-sm" name="download_format" value="xlsx"><?php echo __('download_xlsx'); ?></button>
                <button class="btn btn-secondary btn-sm" name="download_format" value="csv"><?php echo __('download_csv'); ?></button>
            </form>
            <button type="button" class="btn btn-secondary btn-sm" id="bx-copy-all" data-done="<?php echo __e('bulk_create_copied'); ?>"><?php echo __('copy_all'); ?></button>
            <button type="button" class="btn btn-primary btn-sm" id="bx-print"><?php echo __('bx_print_cards'); ?></button>
        </div>
        <ul class="bx-cards">
            <?php foreach ($createdAccounts as $acc): ?>
            <li data-user="<?php echo e($acc['username']); ?>" data-pass="<?php echo e($acc['password']); ?>" data-search="<?php echo e(mb_strtolower($acc['username'] . ' ' . $acc['full_name'])); ?>">
                <div><small><?php echo __('username'); ?></small><b dir="ltr"><?php echo e($acc['username']); ?></b></div>
                <div><small><?php echo __('password'); ?></small><b dir="ltr"><?php echo e($acc['password']); ?></b></div>
                <?php if ($acc['plan_name']): ?><span><?php echo e($acc['plan_name']); ?></span><?php endif; ?>
                <button type="button" class="btn btn-secondary btn-sm bx-copy"><?php echo __('bulk_create_copy'); ?></button>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <form method="POST" id="bx-form" class="bx-layout"
          data-remaining="<?php echo $remainingQuota === null ? '' : $remainingQuota; ?>" data-ask="<?php echo __e('bx_confirm'); ?>">
        <?php echo csrfField(); ?>
        <input type="hidden" name="mode" id="bx-mode" value="generate">

        <div class="bx-main">
            <div class="bx-modes" role="tablist">
                <button type="button" role="tab" data-mode="generate" aria-selected="true"><strong><?php echo __('bulk_generate_mode'); ?></strong><small><?php echo __('bx_generate_hint'); ?></small></button>
                <button type="button" role="tab" data-mode="csv" aria-selected="false"><strong><?php echo __('bulk_csv_mode'); ?></strong><small><?php echo __('bx_csv_hint'); ?></small></button>
            </div>

            <section class="bx-panel">
                <h3><?php echo __('bulk_create_default_for_all'); ?></h3>
                <div class="bx-grid">
                    <label><span><?php echo __('plan'); ?></span>
                        <select name="plan_id" class="form-control">
                            <option value=""><?php echo __('no_plan_label'); ?></option>
                            <?php foreach ($plans as $p): ?><option value="<?php echo (int) $p['id']; ?>"><?php echo e($p['name']); ?></option><?php endforeach; ?>
                        </select></label>
                    <label><span><?php echo __('group'); ?></span>
                        <select name="group_id" class="form-control">
                            <option value=""><?php echo __('no_group'); ?></option>
                            <?php foreach ($groups as $g): ?><option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['name']); ?></option><?php endforeach; ?>
                        </select></label>
                </div>
            </section>

            <fieldset class="bx-mode" data-panel="generate">
                <section class="bx-panel">
                    <h3><?php echo __('username_settings'); ?></h3>
                    <div class="bx-grid">
                        <label><span><?php echo __('prefix'); ?></span><input type="text" name="prefix" class="form-control" dir="ltr" value="user" required maxlength="32" pattern="[a-zA-Z0-9_.\-]+"></label>
                        <label><span><?php echo __('number_digits'); ?></span><input type="number" name="digits" class="form-control" value="4" min="1" max="6"></label>
                        <label><span><?php echo __('start_number'); ?></span><input type="number" name="start" class="form-control" value="1" min="0" max="999999"></label>
                    </div>
                    <label class="bx-check"><input type="checkbox" name="use_number" checked> <?php echo __('append_number'); ?></label>
                </section>
                <section class="bx-panel">
                    <h3><?php echo __('password_settings'); ?></h3>
                    <div class="bx-grid">
                        <label><span><?php echo __('password_type'); ?></span>
                            <select name="pass_type" class="form-control">
                                <option value="mixed"><?php echo __('pass_mixed'); ?></option>
                                <option value="letters"><?php echo __('pass_letters'); ?></option>
                                <option value="numbers"><?php echo __('pass_numbers'); ?></option>
                            </select></label>
                        <label><span><?php echo __('password_length'); ?></span><input type="number" name="pass_len" class="form-control" value="10" min="6" max="32"></label>
                    </div>
                </section>
                <section class="bx-panel">
                    <h3><?php echo __('count'); ?></h3>
                    <div class="bx-row">
                        <input type="number" name="count" class="form-control bx-count" value="10" min="1" max="5000" required aria-label="<?php echo __e('count'); ?>">
                        <?php foreach ([10, 50, 100, 500] as $n): ?><button type="button" class="btn btn-secondary btn-sm" data-count="<?php echo $n; ?>"><?php echo $n; ?></button><?php endforeach; ?>
                    </div>
                    <details>
                        <summary><?php echo __('bx_shared_info'); ?></summary>
                        <div class="bx-grid">
                            <label><span><?php echo __('full_name'); ?></span><input type="text" name="full_name" class="form-control"></label>
                            <label><span><?php echo __('mobile'); ?></span><input type="text" name="mobile" class="form-control"></label>
                            <label><span><?php echo __('note'); ?></span><input type="text" name="note" class="form-control" value="<?php echo __e('bulk_create_default_note'); ?>"></label>
                        </div>
                    </details>
                </section>
            </fieldset>

            <fieldset class="bx-mode" data-panel="csv" hidden disabled>
                <section class="bx-panel">
                    <h3><?php echo __('accounts_list'); ?></h3>
                    <p><code dir="ltr">username,password,full_name,mobile,group_id,plan_id,note</code><br><?php echo __('bulk_create_csv_optional_fields'); ?></p>
                    <label class="bx-drop"><?php echo __('bx_drop'); ?><input type="file" id="bx-file" accept=".csv,.txt,text/csv,text/plain"></label>
                    <textarea name="accounts_list" class="form-control" dir="ltr" rows="11" required placeholder="ali,Secret123,Ali Rezaei,0912..."></textarea>
                    <ul class="bx-problems" id="bx-problems"></ul>
                </section>
            </fieldset>
        </div>

        <aside class="bx-panel bx-summary">
            <h3><?php echo __('preview'); ?></h3>
            <strong class="bx-total" id="bx-total">0</strong>
            <span><?php echo __('bx_will_create'); ?></span>
            <ul class="bx-sample" id="bx-sample" dir="ltr"></ul>
            <?php if ($remainingQuota !== null): ?><p><?php echo __('bx_quota_left', ['n' => $remainingQuota]); ?></p><?php endif; ?>
            <p class="bx-warning" id="bx-warning" role="status" data-number="<?php echo __e('bx_need_number'); ?>" data-quota="<?php echo __e('bx_over_quota'); ?>"></p>
            <button type="submit" class="btn btn-primary" id="bx-submit"><?php echo __('create_account_label'); ?></button>
        </aside>
    </form>
</div>
<script src="<?php echo $asset('assets/js/bulk.js'); ?>"></script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
