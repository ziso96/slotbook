<?php
declare(strict_types=1);
/*
 * Logo fonts. Every font in the list draws the Azerbaijani letters (Ə ə Ğ ğ Ş ş İ ı Ö ö Ü ü Ç ç)
 * itself (checked in the browser). Do not add fonts without the letter Ə here:
 * that letter would fall back to another font and the logo would look "broken".
 * [name, CSS font-family, Google Fonts parameter, extra CSS, size factor]
 */
const LOGO_FONTS = [
    'kaushan'   => ['Kaushan Script: brush script',       '"Kaushan Script", cursive',        'Kaushan+Script',            ''],
    'dancing'   => ['Dancing Script: soft handwriting',   '"Dancing Script", cursive',        'Dancing+Script:wght@700',   'font-weight:700'],
    'pacifico'  => ['Pacifico — retro',                    'Pacifico, cursive',                'Pacifico',                  ''],
    'lobster'   => ['Lobster: classic signboard',             'Lobster, cursive',                 'Lobster',                   ''],
    'greatvibes'=> ['Great Vibes: elegant',                 '"Great Vibes", cursive',           'Great+Vibes',               '', 1.3],
    'alexbrush' => ['Alex Brush: elegant brush',            '"Alex Brush", cursive',            'Alex+Brush',                '', 1.25],
    'playfair'  => ['Playfair Display — klassik italik',   '"Playfair Display", serif',        'Playfair+Display:ital,wght@1,800', 'font-style:italic;font-weight:800'],
    'oswald'    => ['Oswald: vintage signboard (CAPS)',       'Oswald, sans-serif',               'Oswald:wght@600',           'font-weight:600;text-transform:uppercase;letter-spacing:.08em'],
    'shoulders' => ['Big Shoulders: vintage (CAPS)',      '"Big Shoulders Display", sans-serif', 'Big+Shoulders+Display:wght@800', 'font-weight:800;text-transform:uppercase;letter-spacing:.06em'],
    'merienda'  => ['Merienda: modern handwriting',         'Merienda, cursive',                'Merienda:wght@700',         'font-weight:700'],
];
const LOGO_FONT_DEFAULT = 'kaushan';

function logo_font(): array
{
    $k = setting('logo_font');
    return LOGO_FONTS[$k] ?? LOGO_FONTS[LOGO_FONT_DEFAULT];
}

/** <head> : font links and colour/font variables */
function head_assets(): string
{
    $f = logo_font();
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', setting('accent')) ? setting('accent') : '#b3322a';
    return '<link rel="icon" type="image/svg+xml" href="' . e(url('assets/favicon.svg')) . '">' . "\n"
        . '<meta name="theme-color" content="#1f3550">' . "\n"
        . '<meta name="app-base" content="' . e(url('')) . '"><meta name="csrf" content="' . e(csrf_token()) . '">'
        . '<meta name="app-user" content="' . e(($cu = current_user()) ? $cu['role'] : '') . '">' . "\n"
        . '<script src="' . e(url('assets/ui.js')) . '?v=' . filemtime(ROOT . '/assets/ui.js') . '"></script>' . "\n"
        . '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n"
        . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n"
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=' . ($f[2] === 'Playfair+Display:ital,wght@1,800' ? 'Playfair+Display:ital,wght@0,700;1,800' : $f[2] . '&family=Playfair+Display:wght@700') . '&display=swap">' . "\n"
        . '<link rel="stylesheet" href="' . e(url('assets/style.css')) . '?v=' . filemtime(ROOT . '/assets/style.css') . '">' . "\n"
        . '<style>:root{--accent:' . e($accent) . ';--logo:' . $f[1] . ';--logo-scale:' . ($f[4] ?? 1) . '}.brand,.intro h1{' . $f[3] . '}</style>';
}
