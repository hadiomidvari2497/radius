<?php
/**
 * includes/settings_helper.php
 * خواندن و نوشتن تنظیمات سیستم از جدول settings
 */

function getSetting(string $key, ?string $default = null): ?string
{
    $stmt = getPanelDB()->prepare('SELECT setting_value FROM settings WHERE setting_key = :key');
    $stmt->execute(['key' => $key]);
    $val = $stmt->fetchColumn();
    return $val !== false ? $val : $default;
}

function setSetting(string $key, string $value): void
{
    getPanelDB()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)
         ON DUPLICATE KEY UPDATE setting_value = :value2, updated_at = NOW()'
    )->execute(['key' => $key, 'value' => $value, 'value2' => $value]);
}

function getAllSettings(): array
{
    $stmt = getPanelDB()->query('SELECT setting_key, setting_value FROM settings');
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[$r['setting_key']] = $r['setting_value'];
    }
    return $out;
}
