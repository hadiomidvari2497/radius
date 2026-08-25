<?php
/**
 * includes/jdf.php
 * توابع تبدیل تاریخ میلادی به شمسی (هجری شمسی)
 * نسخه سبک — فقط توابع ضروری
 */

function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    if ($gy > 1600) {
        $jy = 979;
        $gy -= 1600;
    } else {
        $jy = 0;
        $gy -= 621;
    }
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + (int)(($gy2 + 3) / 4) - (int)(($gy2 + 99) / 100) + (int)(($gy2 + 399) / 400) - 80 + $gd + $g_d_m[$gm - 1];
    $jy += 33 * (int)($days / 12053);
    $days %= 12053;
    $jy += 4 * (int)($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));
    return [$jy, $jm, $jd];
}

function jalali_date(string $format, ?int $timestamp = null): string
{
    if ($timestamp === null) $timestamp = time();
    $g = explode('-', date('Y-n-j', $timestamp));
    [$jy, $jm, $jd] = gregorian_to_jalali((int)$g[0], (int)$g[1], (int)$g[2]);

    $map = [
        'Y' => (string)$jy,
        'y' => substr((string)$jy, 2),
        'm' => str_pad((string)$jm, 2, '0', STR_PAD_LEFT),
        'n' => (string)$jm,
        'd' => str_pad((string)$jd, 2, '0', STR_PAD_LEFT),
        'j' => (string)$jd,
        'H' => date('H', $timestamp),
        'i' => date('i', $timestamp),
        's' => date('s', $timestamp),
    ];

    $result = $format;
    foreach ($map as $k => $v) {
        $result = str_replace($k, $v, $result);
    }
    return $result;
}

/** نام ماه شمسی */
function jalali_month_name(int $month): string
{
    $names = ['', __('month_farvardin'), __('month_ordibehesht'), __('month_khordad'), __('month_tir'), __('month_mordad'), __('month_shahrivar'),
              __('month_mehr'), __('month_aban'), __('month_azar'), __('month_dey'), __('month_bahman'), __('month_esfand')];
    return $names[$month] ?? '';
}
