<?php
/**
 * بخش مشترک صفحه‌های جزئیات اکانت و تمدید: وضعیت، مصرف دوره و اعتبار.
 */
require_once __DIR__ . '/account_helpers.php';

function accountSummary(array $account): array
{
    $used = (float) $account['used_upload_mb'] + (float) $account['used_download_mb'];
    $limit = $account['total_limit_mb'] ?? (
        ($account['upload_limit_mb'] !== null && $account['download_limit_mb'] !== null)
            ? (float) $account['upload_limit_mb'] + (float) $account['download_limit_mb'] : null
    );
    $expires = $account['plan_expires_at'] ? strtotime($account['plan_expires_at']) : null;
    $assigned = !empty($account['plan_assigned_at']) ? strtotime($account['plan_assigned_at']) : null;

    return [
        'status' => computeEffectiveStatus(array_merge($account, ['_plan' => $account['plan_id'] ? $account : null])),
        'used' => $used,
        'limit' => $limit !== null ? (float) $limit : null,
        'percent' => usagePercent($used, $limit !== null ? (float) $limit : null),
        'days_left' => $expires !== null ? (int) floor(($expires - time()) / 86400) : null,
        'elapsed' => ($expires !== null && $assigned !== null && $expires > $assigned)
            ? (int) min(100, max(0, round((time() - $assigned) / ($expires - $assigned) * 100))) : null,
    ];
}

function accountStatusBadge(string $status): string
{
    $labels = ['active' => __('active'), 'disabled' => __('inactive'), 'expired' => __('expired'), 'suspended' => __('suspended')];

    return '<span class="badge status-' . e($status) . '"><span class="dot"></span>' . e($labels[$status] ?? $status) . '</span>';
}

function renderAccountMeters(array $account, array $sum): void
{
    $days = $sum['days_left'];
    $tone = static fn(bool $bad, bool $warn): string => $bad ? 'is-bad' : ($warn ? 'is-warn' : 'is-ok');
    ?>
    <div class="mx-meters">
        <section class="mx-panel mx-usage <?php echo $tone($sum['percent'] >= 100, $sum['percent'] >= 85); ?>">
            <div class="mx-ring" style="--p: <?php echo $sum['limit'] !== null ? $sum['percent'] : 0; ?>">
                <b><?php echo $sum['limit'] !== null ? $sum['percent'] . '٪' : '∞'; ?></b>
            </div>
            <div>
                <h3><?php echo __('this_period_usage'); ?></h3>
                <p class="mx-big" dir="ltr"><?php echo formatMB($sum['used']); ?><small> / <?php echo $sum['limit'] !== null ? formatMB($sum['limit']) : '∞'; ?></small></p>
                <p dir="ltr">↑ <?php echo formatMB((float) $account['used_upload_mb']); ?> &ensp; ↓ <?php echo formatMB((float) $account['used_download_mb']); ?></p>
            </div>
        </section>
        <section class="mx-panel <?php echo $days === null ? 'is-ok' : $tone($days < 0, $days <= 3); ?>">
            <h3><?php echo __('expiry_date'); ?></h3>
            <p class="mx-big">
                <?php
                if ($days === null) {
                    echo e(__('unlimited_no_expiry'));
                } elseif ($days < 0) {
                    echo e(__('acx_ended'));
                } elseif ($days === 0) {
                    echo e(__('acx_today'));
                } else {
                    echo e(__('acx_days', ['n' => $days]));
                }
                ?>
            </p>
            <?php if ($sum['elapsed'] !== null): ?>
                <div class="mx-bar"><i style="width: <?php echo $sum['elapsed']; ?>%"></i></div>
            <?php endif; ?>
            <?php if ($account['plan_expires_at']): ?><p dir="ltr"><?php echo formatDate($account['plan_expires_at']); ?></p><?php endif; ?>
        </section>
    </div>
    <?php
}
