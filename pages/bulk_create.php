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

    <div class="tabs" role="tablist" style="display:flex; gap:8px; border:1px solid var(--border); border-bottom:none; background:var(--bg-elevated); padding:8px 8px 0; margin:16px 20px 0; border-radius:var(--radius) var(--radius) 0 0;">
        <button role="tab" class="tablink" data-tab="csv" aria-selected="false" style="flex:1; padding:12px 16px; background:var(--bg-card); border:1px solid var(--border); border-bottom:none; border-radius:var(--radius) var(--radius) 0 0; margin-bottom:-1px; font-size:0.9rem; font-weight:600; color:var(--text-secondary); cursor:pointer; transition:all 0.2s;"><?php echo __('bulk_csv_mode'); ?></button>
        <button role="tab" class="tablink active" data-tab="generate" aria-selected="true" style="flex:1; padding:12px 16px; background:linear-gradient(135deg, rgba(99,102,241,0.22), rgba(139,92,246,0.14)); border:1px solid rgba(99,102,241,0.55); border-bottom:none; border-radius:var(--radius) var(--radius) 0 0; margin-bottom:-1px; font-size:0.9rem; font-weight:700; color:#c7d2fe; cursor:pointer; transition:all 0.2s; box-shadow:0 -8px 24px -12px rgba(99,102,241,0.55);"><?php echo __('bulk_generate_mode'); ?></button>
    </div>

    <form method="POST" id="bulkForm" style="padding: 20px;">
        <?php echo csrfField(); ?>
        <input type="hidden" name="mode" id="modeInput" value="generate">

        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?php echo __('group'); ?> (<?php echo __('bulk_create_default_for_all'); ?>)</label>
                <select name="group_id" class="form-control">
                    <option value=""><?php echo __('no_group'); ?></option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo $g['id']; ?>"><?php echo e($g['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label"><?php echo __('plan'); ?> (<?php echo __('bulk_create_default_for_all'); ?>)</label>
                <select name="plan_id" class="form-control">
                    <option value=""><?php echo __('no_plan_label'); ?></option>
                    <?php foreach ($plans as $p): ?>
                        <option value="<?php echo $p['id']; ?>"><?php echo e($p['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- CSV Mode -->
        <div id="tab-csv" class="tabpanel" role="tabpanel" style="display:none; animation:fadeIn 0.2s;">
            <div class="form-group">
                <label class="form-label"><?php echo __('accounts_list'); ?> <span class="text-muted">(<?php echo __('one_per_line'); ?>)</span></label>
                <textarea name="accounts_list" class="form-control" rows="12" placeholder="<?php echo __('bulk_create_csv_placeholder'); ?>" style="font-family: var(--font-mono); font-size: 0.85rem; line-height: 1.6;"></textarea>
                <div class="form-hint"><?php echo __('bulk_create_csv_format'); ?> <code>username,password,full_name,mobile,group_id,plan_id,note</code><br>
                <?php echo __('bulk_create_csv_optional_fields'); ?></div>
            </div>
        </div>

        <!-- Generate Mode -->
        <div id="tab-generate" class="tabpanel" role="tabpanel" style="display:block; animation:fadeIn 0.2s;">
            <fieldset style="border:1px solid var(--border); border-radius:var(--radius); padding:16px; margin-bottom:16px;">
                <legend style="font-weight:600; padding:0 8px;"><?php echo __('username_settings'); ?></legend>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('prefix'); ?></label>
                        <input type="text" name="prefix" class="form-control" value="user" required maxlength="32" placeholder="<?php echo e(__('bulk_create_prefix_placeholder')); ?>">
                        <div class="form-hint"><?php echo __('bulk_create_prefix_hint'); ?></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                            <input type="checkbox" name="use_number" id="useNumber" checked onchange="toggleNumberFields()">
                            <span><?php echo __('append_number'); ?></span>
                        </label>
                    </div>
                </div>
                <div class="form-row" id="numberFields">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('number_digits'); ?></label>
                        <input type="number" name="digits" class="form-control" value="4" min="1" max="6">
                        <div class="form-hint"><?php echo __('bulk_create_digits_hint'); ?></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo __('start_number'); ?></label>
                        <input type="number" name="start" class="form-control" value="1" min="0" max="999999">
                        <div class="form-hint"><?php echo __('bulk_create_start_hint'); ?></div>
                    </div>
                </div>
                <div class="form-group" style="margin-top:8px;">
                    <label class="form-label"><?php echo __('preview'); ?></label>
                    <div id="usernamePreview" class="form-control" style="background:var(--surface); cursor:default; font-family:var(--font-mono);"></div>
                </div>
            </fieldset>

            <fieldset style="border:1px solid var(--border); border-radius:var(--radius); padding:16px; margin-bottom:16px;">
                <legend style="font-weight:600; padding:0 8px;"><?php echo __('password_settings'); ?></legend>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label"><?php echo __('password_type'); ?></label>
                        <select name="pass_type" class="form-control" id="passType">
                            <option value="mixed"><?php echo __('pass_mixed'); ?></option>
                            <option value="letters"><?php echo __('pass_letters'); ?></option>
                            <option value="numbers"><?php echo __('pass_numbers'); ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo __('password_length'); ?></label>
                        <input type="number" name="pass_len" class="form-control" value="10" min="6" max="32">
                    </div>
                </div>
                <div class="form-group" style="margin-top:8px;">
                    <label class="form-label"><?php echo __('preview'); ?></label>
                    <div id="passwordPreview" class="form-control" style="background:var(--surface); cursor:default; font-family:var(--font-mono);"></div>
                </div>
            </fieldset>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label"><?php echo __('count'); ?></label>
                    <input type="number" name="count" class="form-control" value="10" min="1" max="5000" required>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('full_name'); ?> (<?php echo __('bulk_create_shared'); ?>)</label>
                    <input type="text" name="full_name" class="form-control" placeholder="<?php echo e(__('bulk_create_optional_for_all')); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label"><?php echo __('mobile'); ?> (<?php echo __('bulk_create_shared'); ?>)</label>
                    <input type="text" name="mobile" class="form-control" placeholder="<?php echo e(__('bulk_create_optional_for_all')); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label"><?php echo __('note'); ?></label>
                    <input type="text" name="note" class="form-control" value="<?php echo e(__('bulk_create_default_note')); ?>">
                </div>
            </div>
        </div>

        <div class="btn-group">
            <button type="submit" class="btn btn-primary"><?php echo __('create_account_label'); ?> (<?php echo __('bulk_create_accounts'); ?>)</button>
            <button type="button" class="btn btn-secondary" onclick="resetForm()"><?php echo __('cancel'); ?></button>
        </div>
    </form>
</div>

<?php if (!empty($createdAccounts)): ?>
<div class="modal-backdrop" id="credentialsModal" style="position:fixed; inset:0; background:rgba(0,0,0,0.6); backdrop-filter:blur(4px); display:flex; align-items:center; justify-content:center; z-index:3000; padding:20px;">
    <div class="modal-card" style="background:var(--bg-card); border:1px solid var(--glass-border); border-radius:var(--radius-lg); box-shadow:var(--shadow-lg); width:min(1100px, 100%); max-height:90vh; display:flex; flex-direction:column; animation:fadeIn 0.3s;">
        <div class="modal-header" style="display:flex; align-items:center; justify-content:space-between; gap:16px; padding:20px 24px; border-bottom:1px solid var(--border);">
            <div>
                <h3 style="margin:0; font-size:1.15rem;"><?php echo __('created_accounts_credentials'); ?></h3>
                <p style="margin:4px 0 0; color:var(--text-secondary); font-size:0.85rem;"><?php echo __('credentials_modal_subtitle', ['count' => count($createdAccounts)]); ?></p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeCredentialsModal()"><?php echo __('close'); ?></button>
        </div>
        <div class="modal-actions" style="display:flex; gap:10px; flex-wrap:wrap; padding:16px 24px; border-bottom:1px solid var(--border);">
            <button type="button" class="btn btn-success btn-sm" onclick="downloadCredentials('csv')"><?php echo __('download_csv'); ?></button>
            <button type="button" class="btn btn-primary btn-sm" onclick="downloadCredentials('xlsx')"><?php echo __('download_xlsx'); ?></button>
            <button type="button" class="btn btn-secondary btn-sm" onclick="copyAllCredentials()"><?php echo __('copy_all'); ?></button>
            <span style="flex:1;"></span>
            <input type="text" id="credentialsSearch" class="form-control" style="width:220px; padding:6px 10px;" placeholder="<?php echo __('search_placeholder'); ?>" oninput="filterCredentials()">
        </div>
        <div class="modal-body" style="overflow:auto; padding:0 24px 24px;">
            <table class="data-table" style="margin:0;">
                <thead>
                    <tr><th><?php echo __('username'); ?></th><th><?php echo __('password'); ?></th><th><?php echo __('full_name_label'); ?></th><th><?php echo __('mobile_label'); ?></th><th><?php echo __('group'); ?></th><th><?php echo __('plan'); ?></th></tr>
                </thead>
                <tbody id="credentialsBody">
                    <?php foreach ($createdAccounts as $acc): ?>
                    <tr class="credential-row" data-search="<?php echo e(strtolower($acc['username'] . ' ' . $acc['password'] . ' ' . $acc['full_name'])); ?>">
                        <td class="mono"><?php echo e($acc['username']); ?></td>
                        <td class="mono">
                            <span class="password-text"><?php echo e($acc['password']); ?></span>
                            <button type="button" class="btn btn-secondary btn-xs" style="margin-left:6px;" onclick="copyToClipboard('<?php echo e($acc['password']); ?>', this)"><?php echo __('bulk_create_copy'); ?></button>
                        </td>
                        <td><?php echo e($acc['full_name']); ?></td>
                        <td><?php echo e($acc['mobile']); ?></td>
                        <td><?php echo e($acc['group_name']); ?></td>
                        <td><?php echo e($acc['plan_name']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
const createdAccounts = <?php echo json_encode($createdAccounts ?? [], JSON_UNESCAPED_UNICODE); ?>;
const copiedText = <?php echo json_encode(__('bulk_create_copied'), JSON_UNESCAPED_UNICODE); ?>;
const tabs = document.querySelectorAll('.tablink');
const panels = document.querySelectorAll('.tabpanel');
const modeInput = document.getElementById('modeInput');

tabs.forEach(tab => {
    tab.addEventListener('click', () => {
        tabs.forEach(t => { t.classList.remove('active'); t.setAttribute('aria-selected', 'false'); });
        panels.forEach(p => p.style.display = 'none');
        tab.classList.add('active');
        tab.setAttribute('aria-selected', 'true');
        document.getElementById('tab-' + tab.dataset.tab).style.display = 'block';
        modeInput.value = tab.dataset.tab;
        updateTabStyles();
    });
});

function updateTabStyles() {
    tabs.forEach(tab => {
        const active = tab.classList.contains('active');
        if (active) {
            tab.style.background = 'linear-gradient(135deg, rgba(99,102,241,0.22), rgba(139,92,246,0.14))';
            tab.style.borderColor = 'rgba(99,102,241,0.55)';
            tab.style.color = '#c7d2fe';
            tab.style.boxShadow = '0 -8px 24px -12px rgba(99,102,241,0.55)';
        } else {
            tab.style.background = 'rgba(30, 41, 59, 0.7)';
            tab.style.borderColor = 'var(--border)';
            tab.style.color = 'var(--text-secondary)';
            tab.style.boxShadow = 'none';
        }
    });
}

updateTabStyles();

function toggleNumberFields() {
    const show = document.getElementById('useNumber').checked;
    document.getElementById('numberFields').style.display = show ? 'flex' : 'none';
    updatePreviews();
}

function updatePreviews() {
    const prefix = document.querySelector('input[name="prefix"]').value || '';
    const useNum = document.getElementById('useNumber').checked;
    const digits = parseInt(document.querySelector('input[name="digits"]').value) || 4;
    const start = parseInt(document.querySelector('input[name="start"]').value) || 1;
    const passType = document.getElementById('passType').value;
    const passLen = parseInt(document.querySelector('input[name="pass_len"]').value) || 10;

    // Username preview (show first 3)
    let unameHtml = '';
    for (let i = 0; i < 3; i++) {
        const num = useNum ? String(start + i).padStart(digits, '0') : '';
        unameHtml += '<div>' + prefix + num + (i < 2 ? ' ...' : '') + '</div>';
    }
    document.getElementById('usernamePreview').innerHTML = unameHtml;

    // Password preview
    const chars = {
        letters: 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
        numbers: '0123456789',
        mixed: 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*'
    }[passType];
    let pass = '';
    for (let i = 0; i < passLen; i++) pass += chars[Math.floor(Math.random() * chars.length)];
    document.getElementById('passwordPreview').textContent = pass;
}

['input[name="prefix"]', 'input[name="digits"]', 'input[name="start"]', '#passType', 'input[name="pass_len"]', '#useNumber'].forEach(sel => {
    document.querySelectorAll(sel).forEach(el => el.addEventListener('input', updatePreviews));
});

updatePreviews();

function resetForm() {
    document.getElementById('bulkForm').reset();
    // Reset to generate tab (default)
    document.querySelector('.tablink[data-tab="generate"]').click();
    updatePreviews();
}

function openCredentialsModal() {
    const modal = document.getElementById('credentialsModal');
    if (modal) modal.style.display = 'flex';
}

function closeCredentialsModal() {
    const modal = document.getElementById('credentialsModal');
    if (modal) modal.style.display = 'none';
}

function filterCredentials() {
    const q = (document.getElementById('credentialsSearch').value || '').toLowerCase();
    document.querySelectorAll('.credential-row').forEach(row => {
        row.style.display = (row.dataset.search || '').includes(q) ? '' : 'none';
    });
}

function copyToClipboard(text, btn) {
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(() => {
            if (btn) {
                const original = btn.textContent;
                btn.textContent = copiedText;
                setTimeout(() => btn.textContent = original, 1500);
            }
        }).catch(() => fallbackCopy(text));
    } else {
        fallbackCopy(text);
    }
}

function fallbackCopy(text) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
}

function copyAllCredentials() {
    let text = 'Username\tPassword\n';
    createdAccounts.forEach(acc => {
        text += acc.username + '\t' + acc.password + '\n';
    });
    copyToClipboard(text, null);
}

function downloadCredentials(format) {
    const params = new URLSearchParams();
    params.set('csrf_token', document.querySelector('input[name="csrf_token"]').value);
    params.set('download_format', format);
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = window.location.href;
    Object.entries(Object.fromEntries(params)).forEach(([k, v]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = k;
        input.value = v;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
}

// Auto-open modal after successful creation
window.addEventListener('DOMContentLoaded', () => {
    if (createdAccounts.length > 0) {
        openCredentialsModal();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>