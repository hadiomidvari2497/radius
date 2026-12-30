<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/telegram_alerts.php';
requirePermission('settings.manage');

$db = getPanelDB();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(APP_BASE_URL . '/pages/telegram_settings.php', 'درخواست نامعتبر است.', 'error');
    }
    if (($_POST['section'] ?? '') === 'delivery') {
        $back = APP_BASE_URL . '/pages/telegram_settings.php';
        $template = null;
        if (($_FILES['ovpn']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $ok = $_FILES['ovpn']['error'] === UPLOAD_ERR_OK && $_FILES['ovpn']['size'] <= 60000;
            $template = $ok ? (string)file_get_contents($_FILES['ovpn']['tmp_name']) : '';
            if (!$ok || !mb_check_encoding($template, 'UTF-8') || !preg_match('/^\s*remote\s+\S+/m', $template)) {
                redirectWithMessage($back, 'فایل OVPN معتبر نیست (حداکثر ۶۰ کیلوبایت و دارای خط remote).', 'error');
            }
        }
        if ($template !== null) setSetting('telegram_ovpn_template', $template);
        elseif (isset($_POST['remove_ovpn'])) setSetting('telegram_ovpn_template', '');
        setSetting('telegram_delivery_note', mb_substr(trim((string)($_POST['delivery_note'] ?? '')), 0, 1000));
        foreach (['android', 'ios', 'windows'] as $platform) {
            setSetting('telegram_guide_' . $platform, mb_substr(trim((string)($_POST['guide_' . $platform] ?? '')), 0, 2000));
        }
        setSetting('telegram_secret_ttl_minutes', (string)max(1, min(1440, (int)($_POST['secret_ttl'] ?? 10))));
        setSetting('telegram_user_alerts_enabled', isset($_POST['user_alerts']) ? '1' : '0');
        setSetting('telegram_expiry_alert_days', (string)max(1, min(30, (int)($_POST['expiry_days'] ?? 3))));
        setSetting('telegram_usage_alert_percent', (string)max(50, min(99, (int)($_POST['usage_percent'] ?? 80))));
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'telegram_settings_updated', 'settings', null, 'Telegram delivery settings updated');
        $shared = $template !== null && str_contains($template, '<key>');
        redirectWithMessage($back, 'تنظیمات ذخیره شد.' . ($shared ? ' توجه: کلید خصوصی داخل قالب برای همه کاربران ارسال می‌شود.' : ''), 'success');
    }
    $enabled = isset($_POST['telegram_enabled']) ? '1' : '0';
    $chatId = trim((string)($_POST['chat_id'] ?? ''));
    $token = trim((string)($_POST['bot_token'] ?? ''));
    $cpu = max(50, min(99, (int)($_POST['cpu_threshold'] ?? 85)));
    $ram = max(50, min(99, (int)($_POST['ram_threshold'] ?? 90)));
    $cooldown = max(5, min(1440, (int)($_POST['cooldown_minutes'] ?? 15)));
    try {
        if ($token !== '') setSetting('telegram_bot_token_enc', encryptMikrotikPassword($token));
        setSetting('telegram_enabled', $enabled);
        setSetting('telegram_chat_id', $chatId);
        setSetting('telegram_cpu_threshold', (string)$cpu);
        setSetting('telegram_ram_threshold', (string)$ram);
        setSetting('telegram_cooldown_minutes', (string)$cooldown);
        if (isset($_POST['test_message'])) {
            $result = telegramSendMessage("✅ پیام آزمایشی HD Radius\nاتصال ربات تلگرام با موفقیت برقرار شد.");
            if (!$result['ok']) throw new RuntimeException($result['error']);
            redirectWithMessage(APP_BASE_URL . '/pages/telegram_settings.php', 'پیام آزمایشی با موفقیت ارسال شد.', 'success');
        }
        logActivity($_SESSION['user_id'], $_SESSION['username'], 'telegram_settings_updated', 'settings', null, 'Telegram alert settings updated');
        redirectWithMessage(APP_BASE_URL . '/pages/telegram_settings.php', 'تنظیمات تلگرام ذخیره شد.', 'success');
    } catch (Throwable $e) {
        redirectWithMessage(APP_BASE_URL . '/pages/telegram_settings.php', 'عملیات ناموفق بود: ' . $e->getMessage(), 'error');
    }
}
$cfg = telegramBotConfig();
$pageTitle = 'اعلان تلگرام';
require_once __DIR__ . '/../includes/layout_header.php';
?>
<div class="card">
    <div class="card-header"><div><h2 class="card-title">اتصال ربات تلگرام</h2><div class="card-subtitle">ارسال هشدارهای سلامت MikroTik به گفت‌وگوی تلگرام شما</div></div></div>
    <form method="POST">
        <?php echo csrfField(); ?>
        <div class="form-group">
            <label class="form-label"><input type="checkbox" name="telegram_enabled" value="1" <?php echo $cfg['enabled'] ? 'checked' : ''; ?>> فعال‌سازی اعلان‌های تلگرام</label>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Bot Token</label>
                <input class="form-control" type="password" name="bot_token" autocomplete="new-password" placeholder="<?php echo $cfg['token'] !== '' ? 'توکن ذخیره شده؛ برای جایگزینی وارد کنید' : 'توکن دریافتی از BotFather'; ?>">
                <div class="form-hint"><?php echo $cfg['token'] !== '' ? 'توکن ذخیره شده و رمزنگاری‌شده است؛ برای حفظ آن این فیلد را خالی بگذارید.' : 'توکن فقط هنگام ذخیره رمزنگاری می‌شود.'; ?></div>
            </div>
            <div class="form-group">
                <label class="form-label">Chat ID</label>
                <input class="form-control" type="text" name="chat_id" value="<?php echo e($cfg['chat_id']); ?>" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">آستانه هشدار CPU (%)</label><input class="form-control" type="number" name="cpu_threshold" min="50" max="99" value="<?php echo (int)$cfg['cpu_threshold']; ?>"></div>
            <div class="form-group"><label class="form-label">آستانه هشدار RAM (%)</label><input class="form-control" type="number" name="ram_threshold" min="50" max="99" value="<?php echo (int)$cfg['ram_threshold']; ?>"></div>
            <div class="form-group"><label class="form-label">فاصله تکرار هشدار (دقیقه)</label><input class="form-control" type="number" name="cooldown_minutes" min="5" max="1440" value="<?php echo (int)$cfg['cooldown']; ?>"></div>
        </div>
        <div class="form-hint" style="margin:12px 0;">انواع اعلان: قطع و وصل روتر، CPU بالا، RAM بالا و خطای SNMP. برای دریافت پیام، ابتدا ربات را Start کنید و Chat ID صحیح را وارد کنید.</div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary">ذخیره تنظیمات</button>
            <button type="submit" name="test_message" value="1" class="btn btn-secondary">ذخیره و ارسال پیام آزمایشی</button>
        </div>
    </form>
</div>
<div class="card">
    <div class="card-header"><div><h2 class="card-title">تحویل مشخصات و هشدار کاربران</h2><div class="card-subtitle">پیام رمزدار خودکار پاک می‌شود و به cron هر دقیقه نیاز دارد</div></div></div>
    <form method="POST" enctype="multipart/form-data">
        <?php echo csrfField(); ?>
        <input type="hidden" name="section" value="delivery">
        <div class="form-group">
            <label class="form-label">قالب پروفایل OpenVPN (.ovpn)</label>
            <input class="form-control" type="file" name="ovpn" accept=".ovpn,.conf">
            <?php if ((getSetting('telegram_ovpn_template', '') ?? '') !== ''): ?>
                <label class="form-hint"><input type="checkbox" name="remove_ovpn" value="1"> قالب ثبت شده است؛ برای حذف انتخاب کنید</label>
            <?php endif; ?>
        </div>
        <div class="form-group"><label class="form-label">راهنمای اتصال (در پیام مشخصات)</label><textarea class="form-control" name="delivery_note" rows="4" maxlength="1000"><?php echo e(getSetting('telegram_delivery_note', '') ?? ''); ?></textarea></div>
        <?php foreach (['android' => 'اندروید', 'ios' => 'آیفون', 'windows' => 'ویندوز'] as $platform => $label): ?>
            <div class="form-group"><label class="form-label">راهنمای اتصال <?php echo e($label); ?> (خالی = متن پیش‌فرض)</label><textarea class="form-control" name="guide_<?php echo e($platform); ?>" rows="3" maxlength="2000"><?php echo e(getSetting('telegram_guide_' . $platform, '') ?? ''); ?></textarea></div>
        <?php endforeach; ?>
        <div class="form-group"><label class="form-label"><input type="checkbox" name="user_alerts" value="1" <?php echo getSetting('telegram_user_alerts_enabled', '1') === '1' ? 'checked' : ''; ?>> هشدار انقضا و مصرف به مدیر، ریسلر و مشترک</label></div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">پاک‌شدن پیام رمز (دقیقه)</label><input class="form-control" type="number" name="secret_ttl" min="1" max="1440" value="<?php echo (int)(getSetting('telegram_secret_ttl_minutes', '10') ?: 10); ?>"></div>
            <div class="form-group"><label class="form-label">هشدار چند روز قبل از انقضا</label><input class="form-control" type="number" name="expiry_days" min="1" max="30" value="<?php echo (int)(getSetting('telegram_expiry_alert_days', '3') ?: 3); ?>"></div>
            <div class="form-group"><label class="form-label">هشدار مصرف حجم (٪)</label><input class="form-control" type="number" name="usage_percent" min="50" max="99" value="<?php echo (int)(getSetting('telegram_usage_alert_percent', '80') ?: 80); ?>"></div>
        </div>
        <button type="submit" class="btn btn-primary">ذخیره</button>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/layout_footer.php'; ?>
