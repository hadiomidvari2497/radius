<?php
/**
 * includes/icons.php
 * رندر آیکون‌های SVG به‌صورت inline (بدون وابستگی به فونت/CDN خارجی).
 *
 * چرا inline SVG به‌جای فونت آیکون (مثل Tabler Webfont از CDN)؟
 * روی برخی شبکه‌های موبایل، دسترسی به CDN های خارجی (cdnjs, jsdelivr و...) فیلتر یا ناپایدار است.
 * با inline SVG، آیکون مستقیماً در HTML تعبیه می‌شود و هیچ درخواست شبکه‌ی اضافه‌ای لازم ندارد،
 * پس همیشه و در هر شرایط شبکه‌ای درست نمایش داده می‌شود.
 *
 * منبع طرح آیکون‌ها: Tabler Icons (MIT License) - https://tabler.io/icons
 */

function icon(string $name, string $class = ''): string
{
    $paths = [
        'layout-dashboard' => '<path d="M4 4h6v8h-6z"/><path d="M4 16h6v4h-6z"/><path d="M14 12h6v8h-6z"/><path d="M14 4h6v4h-6z"/>',
        'users'            => '<path d="M9 7a4 4 0 1 0 0 8a4 4 0 0 0 0 -8"/><path d="M3 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/><path d="M21 21v-2a4 4 0 0 0 -3 -3.85"/>',
        'folders'          => '<path d="M9 4h3l2 2h5a2 2 0 0 1 2 2v7a2 2 0 0 1 -2 2h-10a2 2 0 0 1 -2 -2v-9a2 2 0 0 1 2 -2"/><path d="M17 17v2a2 2 0 0 1 -2 2h-10a2 2 0 0 1 -2 -2v-9a2 2 0 0 1 2 -2h2"/>',
        'broadcast'        => '<path d="M7.5 16.5c-2 -2 -2 -7 0 -9"/><path d="M16.5 7.5c2 2 2 7 0 9"/><path d="M4.5 19.5c-3.5 -4 -3.5 -11 0 -15"/><path d="M19.5 4.5c3.5 4 3.5 11 0 15"/><circle cx="12" cy="12" r="1.5"/>',
        'package'          => '<path d="M12 3l8 4.5v9l-8 4.5l-8 -4.5v-9z"/><path d="M12 12l8 -4.5"/><path d="M12 12v9"/><path d="M12 12l-8 -4.5"/><path d="M16 5.25l-8 4.5"/>',
        'chart-bar'        => '<path d="M3 21h18"/><path d="M6 21v-6"/><rect x="9" y="9" width="3" height="12"/><rect x="15" y="5" width="3" height="16"/>',
        'user-star'        => '<path d="M9 10a3 3 0 1 0 0 -6a3 3 0 0 0 0 6"/><path d="M5.5 21v-2a4 4 0 0 1 4 -4h.5"/><path d="M17.8 20.8l-2.227 1.302l.42 -2.50l-1.797 -1.792l2.479 -.336l1.125 -2.474l1.125 2.474l2.479 .336l-1.797 1.792l.42 2.5z"/>',
        'router'           => '<rect x="3" y="11" width="18" height="7" rx="1"/><path d="M7 15h.01"/><path d="M11 15h.01"/><path d="M12 11v-2a2 2 0 0 1 2 -2h2a2 2 0 0 0 2 -2"/><path d="M7 6l1.5 1.5"/>',
        'history'          => '<path d="M12 8l0 4l3 2"/><path d="M3.05 11a9 9 0 1 1 .5 4"/><path d="M3 16v-5h5"/>',
        'logout'           => '<path d="M14 8v-2a2 2 0 0 0 -2 -2h-7a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h7a2 2 0 0 0 2 -2v-2"/><path d="M9 12h12l-3 -3"/><path d="M18 15l3 -3"/>',
        'menu-2'           => '<path d="M4 6l16 0"/><path d="M4 12l16 0"/><path d="M4 18l16 0"/>',
        'moon'             => '<path d="M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454z"/>',
        'circle-check'     => '<circle cx="12" cy="12" r="9"/><path d="M9 12l2 2l4 -4"/>',
        'alert-triangle'   => '<path d="M12 9v4"/><path d="M10.363 3.591l-8.106 13.534a1.914 1.914 0 0 0 1.636 2.871h16.214a1.914 1.914 0 0 0 1.636 -2.871l-8.106 -13.534a1.914 1.914 0 0 0 -3.274 0z"/><path d="M12 16h.01"/>',
        'arrow-up'         => '<path d="M12 5l0 14"/><path d="M18 11l-6 -6"/><path d="M6 11l6 -6"/>',
        'arrow-down'       => '<path d="M12 5l0 14"/><path d="M18 13l-6 6"/><path d="M6 13l6 6"/>',
        'trophy'           => '<path d="M8 21l8 0"/><path d="M12 17l0 4"/><path d="M7 4l10 0"/><path d="M17 4v8a5 5 0 0 1 -10 0v-8"/><path d="M5 9a2 2 0 0 1 -2 -2v-1a2 2 0 0 1 2 -2h2"/><path d="M19 9a2 2 0 0 0 2 -2v-1a2 2 0 0 0 -2 -2h-2"/>',
        'sun'              => '<circle cx="12" cy="12" r="4"/><path d="M3 12h1m8 -9v1m8 8h1m-9 8v1m-6.4 -15.4l.7 .7m12.1 -.7l-.7 .7m0 11.4l.7 .7m-12.1 -.7l-.7 .7"/>',
        'bell'             => '<path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3h-16a4 4 0 0 0 2 -3v-3a7 7 0 0 1 4 -6"/><path d="M9 17v1a3 3 0 0 0 6 0v-1"/>',
        'bell-ringing'     => '<path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3h-16a4 4 0 0 0 2 -3v-3a7 7 0 0 1 4 -6"/><path d="M9 17v1a3 3 0 0 0 6 0v-1"/><path d="M21 6.727a11.05 11.05 0 0 0 -2.794 -3.727"/><path d="M3 6.727a11.05 11.05 0 0 1 2.792 -3.727"/>',
        'settings'         => '<path d="M10.325 4.317c.426 -1.756 2.924 -1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543 -.94 3.31 .826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756 .426 1.756 2.924 0 3.35a1.724 1.724 0 0 0 -1.066 2.573c.94 1.543 -.826 3.31 -2.37 2.37a1.724 1.724 0 0 0 -2.573 1.066c-.426 1.756 -2.924 1.756 -3.35 0a1.724 1.724 0 0 0 -2.573 -1.066c-1.543 .94 -3.31 -.826 -2.37 -2.37a1.724 1.724 0 0 0 -1.066 -2.573c-1.756 -.426 -1.756 -2.924 0 -3.35a1.724 1.724 0 0 0 1.066 -2.573c-.94 -1.543 .826 -3.31 2.37 -2.37c1 .608 2.296 .07 2.573 -1.066z"/><circle cx="12" cy="12" r="3"/>',
        'server'           => '<rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><path d="M6 6h.01"/><path d="M6 18h.01"/>',
        'shield'           => '<path d="M12 3l8 3v6c0 5 -3.5 8 -8 9c-4.5 -1 -8 -4 -8 -9v-6z"/><path d="M9 12l2 2l4 -4"/>',
        'smartphone'       => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>',
        'send'             => '<path d="M10 14l11 -11"/><path d="M21 3l-6.5 18a.55 .55 0 0 1 -1 0l-3.500 -7l-7 -3.500a.55 .55 0 0 1 0 -1z"/>',
        'key'              => '<path d="M16.555 3.843l3.602 3.602a2.877 2.877 0 0 1 0 4.069l-2.643 2.643a2.877 2.877 0 0 1 -4.069 0l-.301 -.301l-6.558 6.558a2 2 0 0 1 -1.239 .578l-2.735 .17l.17 -2.734a2 2 0 0 1 .579 -1.24l6.558 -6.558l-.3 -.3a2.877 2.877 0 0 1 0 -4.069l2.643 -2.643a2.877 2.877 0 0 1 4.069 0z"/><path d="M9 19l-6 -6"/><circle cx="7.5" cy="16.5" r="1.5"/>',
        'wifi'             => '<path d="M12 18h.01"/><path d="M9.172 15.172a4 4 0 0 1 5.656 0"/><path d="M6.343 12.343a8 8 0 0 1 11.314 0"/><path d="M3.515 9.515c4.686 -4.687 12.284 -4.687 17 0"/>',
        'user-check'       => '<path d="M9 10a3 3 0 1 0 0 -6a3 3 0 0 0 0 6"/><path d="M5.5 21v-2a4 4 0 0 1 4 -4h.5"/><path d="M17 15l2 2l4 -4"/>',
        'chart-line'       => '<path d="M4 20h16"/><path d="M4 20l4 -8l4 4l4 -8l4 6"/>',
        'refresh'          => '<path d="M20 11a8.1 8.1 0 0 0 -15.5 -2m-.5 -4v4h4"/><path d="M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-4h-4"/>',
        'search'           => '<circle cx="10" cy="10" r="7"/><path d="M21 21l-6 -6"/>',
        'filter'           => '<path d="M4 4h16v2.172a2 2 0 0 1 -.586 1.414l-4.414 4.414v7l-6 2v-8.5l-4.48 -4.928a2 2 0 0 1 -.52 -1.345v-2.227z"/>',
        'database'         => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.657 3.582 3 8 3s8 -1.343 8 -3v-6"/><path d="M4 12v6c0 1.657 3.582 3 8 3s8 -1.343 8 -3v-6"/>',

    ];

    $path = $paths[$name] ?? '<circle cx="12" cy="12" r="9"/>';

    return '<svg xmlns="http://www.w3.org/2000/svg" class="icon-svg ' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" '
        . 'width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}
