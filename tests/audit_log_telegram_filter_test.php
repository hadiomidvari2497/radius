<?php
declare(strict_types=1);

$page = file_get_contents(__DIR__ . '/../pages/audit_log.php');
if (!is_string($page)) {
    fwrite(STDERR, "Unable to read audit_log.php\n");
    exit(1);
}

$checks = [
    "Telegram event count" => "SELECT COUNT(*) FROM audit_events WHERE source = 'telegram'",
    "Telegram source filter" => "'telegram'=>'تلگرام'",
    "Telegram quick filter" => 'href="?source=telegram"',
    "Telegram source label" => "'telegram'=>'تلگرام'",
];

foreach ($checks as $label => $needle) {
    if (!str_contains($page, $needle)) {
        fwrite(STDERR, "Missing {$label}\n");
        exit(1);
    }
}

echo "Telegram audit panel checks passed.\n";
