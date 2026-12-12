<?php
/**
 * Automated WordPress + SQLite installer, plugin/theme activator, page creator,
 * editorial SVG studio artwork generator, and clothing catalog seeder.
 *
 * Usage: php scripts/bootstrap-wp.php [path-to-wp-root]
 */

declare(strict_types=1);

$wp_root = $argv[1] ?? (dirname(__DIR__) . '/.local-wp/wordpress');
if (!is_file($wp_root . '/wp-load.php')) {
    fwrite(STDERR, "ERROR: WordPress not found at {$wp_root}\n");
    exit(1);
}

$site_url = getenv('SITE_URL') ?: 'http://127.0.0.1:8080';
$parsed   = parse_url($site_url);
$_SERVER['HTTP_HOST']       = ($parsed['host'] ?? '127.0.0.1') . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['SERVER_NAME']     = $parsed['host'] ?? '127.0.0.1';
$_SERVER['SERVER_PORT']     = (string) ($parsed['port'] ?? 8080);
$_SERVER['REMOTE_ADDR']     = '127.0.0.1';

define('WP_INSTALLING', !is_file($wp_root . '/wp-content/database/.ht.sqlite'));

require_once $wp_root . '/wp-load.php';
require_once $wp_root . '/wp-admin/includes/upgrade.php';
require_once $wp_root . '/wp-admin/includes/plugin.php';

// 1. Install WordPress core tables if not installed yet
if (!is_blog_installed()) {
    echo "==> Installing WordPress core into SQLite...\n";
    $admin_pass = getenv('WP_ADMIN_PASSWORD') ?: 'atelier-local-admin-2026';
    wp_install(
        'ATELIER',
        'admin',
        'admin@atelier.local',
        true,
        '',
        $admin_pass,
        'en_US'
    );
    echo "    WordPress installed (admin / {$admin_pass}).\n";
} else {
    echo "==> WordPress already installed in SQLite.\n";
}

// Keep siteurl/home synced with SITE_URL
update_option('siteurl', rtrim($site_url, '/'));
update_option('home', rtrim($site_url, '/'));
update_option('blogname', 'ATELIER');
update_option('blogdescription', 'Minimalist Editorial Clothing & Objects');
update_option('permalink_structure', '/%postname%/');

// 2. Activate our modular plugins
$plugins_to_activate = [
    'webstore-core/webstore-core.php',
    'webstore-tochka-pay/webstore-tochka-pay.php',
];

foreach ($plugins_to_activate as $plugin_file) {
    if (is_file(WP_PLUGIN_DIR . '/' . $plugin_file)) {
        if (!is_plugin_active($plugin_file)) {
            $res = activate_plugin($plugin_file);
            if (is_wp_error($res)) {
                fwrite(STDERR, "WARNING: Could not activate {$plugin_file}: " . $res->get_error_message() . "\n");
            } else {
                echo "    Activated plugin: {$plugin_file}\n";
            }
        }
    }
}

// Ensure SQLite pragmas & schema migrations are applied
if (function_exists('webstore_apply_sqlite_pragmas')) {
    webstore_apply_sqlite_pragmas();
}
if (class_exists('WS_Schema')) {
    WS_Schema::migrate();
}
if (class_exists('WS_Catalog')) {
    WS_Catalog::register_post_type_and_taxonomies();
}

// 3. Activate webstore-atelier theme if present
$theme_dir = get_theme_root() . '/webstore-atelier';
if (is_dir($theme_dir) && is_file($theme_dir . '/style.css')) {
    if (get_stylesheet() !== 'webstore-atelier') {
        switch_theme('webstore-atelier');
        echo "    Activated theme: webstore-atelier\n";
    }
} else {
    echo "    Note: webstore-atelier theme not found yet; keeping current theme (" . get_stylesheet() . ").\n";
}

// 4. Create required storefront pages idempotently
$required_pages = [
    'shop'               => ['title' => 'Shop', 'content' => ''],
    'checkout'           => ['title' => 'Checkout', 'content' => ''],
    'order-confirmation' => ['title' => 'Order Confirmation', 'content' => ''],
    'lookbook'           => ['title' => 'Lookbook', 'content' => 'Seasonal quiet-luxury silhouettes photographed in natural studio daylight.'],
    'about'              => ['title' => 'About', 'content' => 'Atelier is a minimalist clothing house dedicated to natural fibers, calm proportion, and enduring everyday garments crafted in small runs.'],
];

foreach ($required_pages as $slug => $meta) {
    $existing = get_page_by_path($slug);
    if (!$existing) {
        wp_insert_post([
            'post_title'   => $meta['title'],
            'post_name'    => $slug,
            'post_content' => $meta['content'],
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ]);
        echo "    Created page: /{$slug}/\n";
    }
}

// 5. Generate tasteful local editorial SVG product & hero artwork (offline-safe, zero broken images)
$upload_dir = wp_upload_dir();
$seed_dir   = rtrim($upload_dir['basedir'], '/') . '/webstore-seed';
$seed_url   = rtrim($upload_dir['baseurl'], '/') . '/webstore-seed';
if (!is_dir($seed_dir)) {
    wp_mkdir_p($seed_dir);
}

/**
 * Render a minimalist 2:3 editorial garment studio plate SVG.
 */
function ws_render_garment_svg(string $silhouette, string $fill_hex, string $accent_hex, string $view = 'front'): string
{
    $bg = '#F4F4F1';
    $stroke = '#4D4D4D';
    $shadow = 'rgba(77,77,77,0.06)';

    $shapes = [
        'coat' => '<path d="M240 165 L300 145 L360 165 L435 235 L408 268 L368 238 L385 730 L215 730 L232 238 L192 268 L165 235 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<path d="M270 155 L300 265 L330 155" fill="none" stroke="' . $stroke . '" stroke-width="1.2"/>'
            . '<line x1="300" y1="265" x2="300" y2="730" stroke="' . $stroke . '" stroke-width="1.1"/>'
            . '<rect x="225" y="425" width="150" height="16" fill="' . $accent_hex . '" stroke="' . $stroke . '" stroke-width="1.1"/>'
            . '<circle cx="282" cy="325" r="4" fill="' . $stroke . '"/><circle cx="282" cy="380" r="4" fill="' . $stroke . '"/>',

        'shirt' => '<path d="M248 185 L300 165 L352 185 L438 250 L410 295 L368 265 L368 670 L232 670 L232 265 L190 295 L162 250 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<path d="M268 178 L300 225 L332 178" fill="none" stroke="' . $stroke . '" stroke-width="1.2"/>'
            . '<line x1="300" y1="225" x2="300" y2="670" stroke="' . $stroke . '" stroke-width="1"/>'
            . '<rect x="322" y="305" width="32" height="38" fill="none" stroke="' . $stroke . '" stroke-width="1"/>',

        'knit' => '<path d="M250 190 Q300 218 350 190 L442 260 L414 315 L368 282 L364 660 L236 660 L232 282 L186 315 L158 260 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<path d="M242 630 L358 630" stroke="' . $stroke . '" stroke-width="1" stroke-dasharray="3 4"/>'
            . '<path d="M255 202 Q300 232 345 202" fill="none" stroke="' . $stroke . '" stroke-width="1.2"/>',

        'trousers' => '<path d="M225 180 L375 180 L398 730 L322 730 L300 390 L278 730 L202 730 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<line x1="225" y1="212" x2="375" y2="212" stroke="' . $stroke . '" stroke-width="1.1"/>'
            . '<line x1="262" y1="212" x2="255" y2="330" stroke="' . $stroke . '" stroke-width="0.9"/>'
            . '<line x1="338" y1="212" x2="345" y2="330" stroke="' . $stroke . '" stroke-width="0.9"/>',

        'dress' => '<path d="M258 175 Q300 205 342 175 L390 235 L362 270 L348 250 L405 735 L195 735 L252 250 L238 270 L210 235 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<line x1="242" y1="365" x2="358" y2="365" stroke="' . $stroke . '" stroke-width="1" stroke-dasharray="4 4"/>',

        'jacket' => '<path d="M242 185 L300 168 L358 185 L438 255 L412 310 L368 275 L372 645 L228 645 L232 275 L188 310 L162 255 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<path d="M266 178 L300 320 L334 178" fill="none" stroke="' . $stroke . '" stroke-width="1.2"/>'
            . '<rect x="242" y="470" width="44" height="54" fill="none" stroke="' . $stroke . '" stroke-width="1"/>'
            . '<rect x="314" y="470" width="44" height="54" fill="none" stroke="' . $stroke . '" stroke-width="1"/>',

        'bag' => '<path d="M235 320 C235 205 365 205 365 320" fill="none" stroke="' . $stroke . '" stroke-width="2.2"/>'
            . '<path d="M195 320 L405 320 L385 695 L215 695 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4" stroke-linejoin="round"/>'
            . '<line x1="205" y1="360" x2="395" y2="360" stroke="' . $stroke . '" stroke-width="1"/>',

        'scarf' => '<path d="M225 180 L375 180 L375 680 L225 680 Z" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4"/>'
            . '<line x1="225" y1="220" x2="375" y2="220" stroke="' . $accent_hex . '" stroke-width="2"/>'
            . '<line x1="225" y1="640" x2="375" y2="640" stroke="' . $accent_hex . '" stroke-width="2"/>'
            . '<path d="M235 680 L235 725 M260 680 L260 725 M285 680 L285 725 M315 680 L315 725 M340 680 L340 725 M365 680 L365 725" stroke="' . $stroke . '" stroke-width="1.1"/>',

        'blanket' => '<rect x="175" y="235" width="250" height="430" fill="' . $fill_hex . '" stroke="' . $stroke . '" stroke-width="1.4"/>'
            . '<rect x="195" y="255" width="210" height="390" fill="none" stroke="' . $accent_hex . '" stroke-width="1.2"/>'
            . '<line x1="175" y1="450" x2="425" y2="450" stroke="' . $stroke . '" stroke-width="0.9" stroke-dasharray="6 6"/>',
    ];

    $garment = $shapes[$silhouette] ?? $shapes['coat'];
    $detail_transform = ($view === 'detail') ? ' transform="translate(-145, -170) scale(1.48)"' : '';

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 900" width="600" height="900" role="img" aria-label="Atelier garment study">
  <defs>
    <pattern id="weave" width="8" height="8" patternUnits="userSpaceOnUse">
      <path d="M0 4 H8 M4 0 V8" stroke="rgba(77,77,77,0.03)" stroke-width="0.6"/>
    </pattern>
  </defs>
  <rect width="600" height="900" fill="{$bg}"/>
  <rect width="600" height="900" fill="url(#weave)"/>
  <ellipse cx="300" cy="762" rx="125" ry="12" fill="{$shadow}"/>
  <g{$detail_transform}>
    {$garment}
  </g>
</svg>
SVG;
}

// Generate panoramic editorial hero SVG (2.1:1)
$hero_svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1400 660" width="1400" height="660" role="img" aria-label="Atelier Autumn Winter Collection">
  <defs>
    <linearGradient id="studioLight" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#F6F5F1"/>
      <stop offset="55%" stop-color="#EFECE4"/>
      <stop offset="100%" stop-color="#E7E2D8"/>
    </linearGradient>
    <pattern id="linenGrain" width="12" height="12" patternUnits="userSpaceOnUse">
      <path d="M0 6 H12 M6 0 V12" stroke="rgba(77,77,77,0.025)" stroke-width="0.7"/>
    </pattern>
  </defs>
  <rect width="1400" height="660" fill="url(#studioLight)"/>
  <rect width="1400" height="660" fill="url(#linenGrain)"/>
  <!-- Architectural sunlit window shadow -->
  <polygon points="0,0 540,0 410,660 0,660" fill="rgba(255,255,255,0.34)"/>
  <!-- Minimalist garment rack & draped silhouettes on right half -->
  <line x1="760" y1="110" x2="1270" y2="110" stroke="#4D4D4D" stroke-width="1.6"/>
  <line x1="790" y1="110" x2="790" y2="575" stroke="#4D4D4D" stroke-width="1.4"/>
  <line x1="1240" y1="110" x2="1240" y2="575" stroke="#4D4D4D" stroke-width="1.4"/>
  <path d="M845 145 L910 125 L975 145 L1000 545 L820 545 Z" fill="#DDD3C4" stroke="#4D4D4D" stroke-width="1.2"/>
  <path d="M995 145 L1055 128 L1115 145 L1132 515 L978 515 Z" fill="#ECE7DD" stroke="#4D4D4D" stroke-width="1.2"/>
  <path d="M1115 150 L1168 135 L1220 150 L1232 535 L1102 535 Z" fill="#5A5855" stroke="#4D4D4D" stroke-width="1.2"/>
  <ellipse cx="1015" cy="580" rx="230" ry="12" fill="rgba(77,77,77,0.07)"/>
</svg>
SVG;
file_put_contents($seed_dir . '/hero-editorial.svg', $hero_svg);

// 6. Seed Taxonomies & Editorial Clothing Catalog
$categories = ['women' => 'Women', 'men' => 'Men', 'kids' => 'Kids', 'home' => 'Home', 'accessories' => 'Accessories'];
foreach ($categories as $slug => $name) {
    if (!term_exists($slug, 'ws_category')) {
        wp_insert_term($name, 'ws_category', ['slug' => $slug]);
    }
}

$seasons = ['fw26' => 'FW26', 'ss27' => 'SS27'];
foreach ($seasons as $slug => $name) {
    if (!term_exists($slug, 'ws_season')) {
        wp_insert_term($name, 'ws_season', ['slug' => $slug]);
    }
}

$materials = [
    'linen'          => 'Linen',
    'cashmere'       => 'Cashmere',
    'merino-wool'    => 'Merino Wool',
    'organic-cotton' => 'Organic Cotton',
    'raw-silk'       => 'Raw Silk',
];
foreach ($materials as $slug => $name) {
    if (!term_exists($slug, 'ws_material')) {
        wp_insert_term($name, 'ws_material', ['slug' => $slug]);
    }
}

$seed_products = [
    [
        'slug'        => 'oat-linen-trench-coat',
        'title'       => 'Oat Linen Trench Coat',
        'excerpt'     => 'Unlined double-breasted trench cut from heavyweight Belgian flax linen with a fluid drape.',
        'description' => 'Tailored for transitional weather, our signature trench coat is cut with dropped shoulders, horn buttons, and a detachable waist tie. Garment-washed for a matte, architectural finish that softens with every wear.',
        'category'    => 'women',
        'season'      => 'fw26',
        'material'    => 'linen',
        'composition' => '100% Heavyweight Belgian Linen (310 gsm)',
        'fit_notes'   => 'Relaxed, slightly oversized silhouette. Take your usual size for layering over knitwear.',
        'care'        => 'Dry clean or gentle cold hand wash. Steam lightly while damp.',
        'silhouette'  => 'coat',
        'fill'        => '#DDD3C4',
        'accent'      => '#C5B8A5',
        'variants'    => [
            ['sku' => 'WS-TRENCH-OAT-XS', 'size' => 'XS', 'color_name' => 'Oat', 'color_hex' => '#DDD3C4', 'price' => 2490000, 'stock' => 6],
            ['sku' => 'WS-TRENCH-OAT-S',  'size' => 'S',  'color_name' => 'Oat', 'color_hex' => '#DDD3C4', 'price' => 2490000, 'stock' => 10],
            ['sku' => 'WS-TRENCH-OAT-M',  'size' => 'M',  'color_name' => 'Oat', 'color_hex' => '#DDD3C4', 'price' => 2490000, 'stock' => 8],
            ['sku' => 'WS-TRENCH-OAT-L',  'size' => 'L',  'color_name' => 'Oat', 'color_hex' => '#DDD3C4', 'price' => 2490000, 'stock' => 5],
        ],
    ],
    [
        'slug'        => 'cashmere-crewneck-sweater',
        'title'       => 'Cashmere Crewneck Sweater',
        'excerpt'     => 'Seven-gauge Mongolian cashmere knit with fine saddle shoulders and clean tubular rib trims.',
        'description' => 'Spun from Grade-A long-staple cashmere in a serene oatmeal heather. Designed with an effortless boxy proportion that pairs cleanly with tailored wool trousers or raw denim.',
        'category'    => 'women',
        'season'      => 'fw26',
        'material'    => 'cashmere',
        'composition' => '100% Grade-A Mongolian Cashmere',
        'fit_notes'   => 'True to size with a gentle ease through the torso.',
        'care'        => 'Hand wash cold with wool detergent. Reshape and dry flat.',
        'silhouette'  => 'knit',
        'fill'        => '#E5DDD0',
        'accent'      => '#CFC4B2',
        'variants'    => [
            ['sku' => 'WS-KNIT-ECRU-S', 'size' => 'S', 'color_name' => 'Ecru',     'color_hex' => '#E5DDD0', 'price' => 1980000, 'stock' => 9],
            ['sku' => 'WS-KNIT-ECRU-M', 'size' => 'M', 'color_name' => 'Ecru',     'color_hex' => '#E5DDD0', 'price' => 1980000, 'stock' => 12],
            ['sku' => 'WS-KNIT-CHAR-M', 'size' => 'M', 'color_name' => 'Charcoal', 'color_hex' => '#4D4D4D', 'price' => 1980000, 'stock' => 7],
            ['sku' => 'WS-KNIT-CHAR-L', 'size' => 'L', 'color_name' => 'Charcoal', 'color_hex' => '#4D4D4D', 'price' => 1980000, 'stock' => 6],
        ],
    ],
    [
        'slug'        => 'pleated-merino-trousers',
        'title'       => 'Pleated Merino Trousers',
        'excerpt'     => 'High-waisted double-pleated wide trousers woven from dry-hand Italian merino twill.',
        'description' => 'Precision tailoring meets quiet movement. Features deep front pleats, corozo nut waist closure, French seam pocket bags, and a full-length straight drape.',
        'category'    => 'women',
        'season'      => 'fw26',
        'material'    => 'merino-wool',
        'composition' => '100% Virgin Merino Wool (260 gsm)',
        'fit_notes'   => 'High-rise waist, relaxed wide leg.',
        'care'        => 'Dry clean only. Press with a damp cloth.',
        'silhouette'  => 'trousers',
        'fill'        => '#585653',
        'accent'      => '#3F3E3C',
        'variants'    => [
            ['sku' => 'WS-TROU-CHAR-XS', 'size' => 'XS', 'color_name' => 'Charcoal', 'color_hex' => '#585653', 'price' => 1590000, 'stock' => 7],
            ['sku' => 'WS-TROU-CHAR-S',  'size' => 'S',  'color_name' => 'Charcoal', 'color_hex' => '#585653', 'price' => 1590000, 'stock' => 11],
            ['sku' => 'WS-TROU-CHAR-M',  'size' => 'M',  'color_name' => 'Charcoal', 'color_hex' => '#585653', 'price' => 1590000, 'stock' => 9],
            ['sku' => 'WS-TROU-CHAR-L',  'size' => 'L',  'color_name' => 'Charcoal', 'color_hex' => '#585653', 'price' => 1590000, 'stock' => 4],
        ],
    ],
    [
        'slug'        => 'raw-silk-slip-dress',
        'title'       => 'Raw Silk Slip Dress',
        'excerpt'     => 'Bias-cut midi dress in slubbed mulberry raw silk with delicate French seams.',
        'description' => 'Cut on the true bias so the fabric skims the body without clinging. Finished in matte bone-white raw silk that works layered over fine merino or worn alone.',
        'category'    => 'women',
        'season'      => 'ss27',
        'material'    => 'raw-silk',
        'composition' => '100% Unbleached Mulberry Raw Silk',
        'fit_notes'   => 'Fluid bias fit. Midi length hits mid-calf.',
        'care'        => 'Delicate dry clean or cold hand wash.',
        'silhouette'  => 'dress',
        'fill'        => '#ECE7DD',
        'accent'      => '#D6CEBF',
        'variants'    => [
            ['sku' => 'WS-DRESS-BONE-S', 'size' => 'S', 'color_name' => 'Bone', 'color_hex' => '#ECE7DD', 'price' => 1740000, 'stock' => 8],
            ['sku' => 'WS-DRESS-BONE-M', 'size' => 'M', 'color_name' => 'Bone', 'color_hex' => '#ECE7DD', 'price' => 1740000, 'stock' => 6],
            ['sku' => 'WS-DRESS-SAGE-M', 'size' => 'M', 'color_name' => 'Sage', 'color_hex' => '#A7AF9E', 'price' => 1740000, 'stock' => 5],
        ],
    ],
    [
        'slug'        => 'atelier-chore-jacket',
        'title'       => 'Atelier Chore Jacket',
        'excerpt'     => 'Japanese organic cotton canvas work jacket with patch pockets and natural corozo buttons.',
        'description' => 'Inspired by mid-century studio uniforms. Sewn in dense brushed cotton twill that develops subtle patina along the seams.',
        'category'    => 'men',
        'season'      => 'fw26',
        'material'    => 'organic-cotton',
        'composition' => '100% Organic Cotton Canvas (340 gsm)',
        'fit_notes'   => 'Boxy studio cut. Room for mid-weight knitwear underneath.',
        'care'        => 'Machine wash cold gentle cycle. Hang dry.',
        'silhouette'  => 'jacket',
        'fill'        => '#6B5B4E',
        'accent'      => '#52443A',
        'variants'    => [
            ['sku' => 'WS-CHORE-ESPR-S', 'size' => 'S', 'color_name' => 'Espresso', 'color_hex' => '#6B5B4E', 'price' => 1680000, 'stock' => 7],
            ['sku' => 'WS-CHORE-ESPR-M', 'size' => 'M', 'color_name' => 'Espresso', 'color_hex' => '#6B5B4E', 'price' => 1680000, 'stock' => 10],
            ['sku' => 'WS-CHORE-ESPR-L', 'size' => 'L', 'color_name' => 'Espresso', 'color_hex' => '#6B5B4E', 'price' => 1680000, 'stock' => 8],
        ],
    ],
    [
        'slug'        => 'poplin-atelier-shirt',
        'title'       => 'Poplin Atelier Shirt',
        'excerpt'     => 'Crisp long-staple organic cotton poplin shirt with mother-of-pearl buttons and single chest pocket.',
        'description' => 'Woven in a tightly balanced 100/2 poplin that stays breathable all day. Finished with single-needle side seams and a softly curved hem.',
        'category'    => 'men',
        'season'      => 'ss27',
        'material'    => 'organic-cotton',
        'composition' => '100% Organic Cotton Poplin',
        'fit_notes'   => 'Relaxed tailored fit.',
        'care'        => 'Machine wash 30°C. Iron while slightly damp.',
        'silhouette'  => 'shirt',
        'fill'        => '#F0ECE4',
        'accent'      => '#DDD7CA',
        'variants'    => [
            ['sku' => 'WS-SHIRT-CHALK-S', 'size' => 'S', 'color_name' => 'Chalk', 'color_hex' => '#F0ECE4', 'price' => 1120000, 'stock' => 12],
            ['sku' => 'WS-SHIRT-CHALK-M', 'size' => 'M', 'color_name' => 'Chalk', 'color_hex' => '#F0ECE4', 'price' => 1120000, 'stock' => 14],
            ['sku' => 'WS-SHIRT-CHALK-L', 'size' => 'L', 'color_name' => 'Chalk', 'color_hex' => '#F0ECE4', 'price' => 1120000, 'stock' => 9],
        ],
    ],
    [
        'slug'        => 'kids-linen-smock-shirt',
        'title'       => 'Kids Linen Smock Shirt',
        'excerpt'     => 'Soft stone-washed linen pullover smock for effortless everyday play and layering.',
        'description' => 'Cut generously for freedom of movement with a collarless neckline, wooden button placket, and pre-softened breathable flax.',
        'category'    => 'kids',
        'season'      => 'ss27',
        'material'    => 'linen',
        'composition' => '100% Washed European Linen',
        'fit_notes'   => 'Generous relaxed fit designed to last two seasons.',
        'care'        => 'Machine wash cold gentle cycle.',
        'silhouette'  => 'shirt',
        'fill'        => '#B5BDAE',
        'accent'      => '#98A28F',
        'variants'    => [
            ['sku' => 'WS-KIDS-SMOCK-4Y', 'size' => '4Y', 'color_name' => 'Sage', 'color_hex' => '#B5BDAE', 'price' => 690000, 'stock' => 10],
            ['sku' => 'WS-KIDS-SMOCK-6Y', 'size' => '6Y', 'color_name' => 'Sage', 'color_hex' => '#B5BDAE', 'price' => 690000, 'stock' => 8],
            ['sku' => 'WS-KIDS-SMOCK-8Y', 'size' => '8Y', 'color_name' => 'Sage', 'color_hex' => '#B5BDAE', 'price' => 690000, 'stock' => 7],
        ],
    ],
    [
        'slug'        => 'merino-herringbone-throw',
        'title'       => 'Merino Herringbone Throw',
        'excerpt'     => 'Lofty undyed merino wool blanket woven on shuttle looms with hand-twisted fringe.',
        'description' => 'Generously proportioned for sofa or bed layering. Woven exclusively from natural undyed fleece shades for a serene tonal herringbone.',
        'category'    => 'home',
        'season'      => 'fw26',
        'material'    => 'merino-wool',
        'composition' => '100% Undyed Merino Wool (140 × 200 cm)',
        'fit_notes'   => 'One Size — 140 × 200 cm.',
        'care'        => 'Air outdoors regularly. Dry clean when needed.',
        'silhouette'  => 'blanket',
        'fill'        => '#D9D0C1',
        'accent'      => '#BEB29F',
        'variants'    => [
            ['sku' => 'WS-HOME-THROW-OS', 'size' => 'One Size', 'color_name' => 'Stone', 'color_hex' => '#D9D0C1', 'price' => 1450000, 'stock' => 9],
        ],
    ],
    [
        'slug'        => 'canvas-market-tote',
        'title'       => 'Canvas Market Tote',
        'excerpt'     => 'Structured 18oz unbleached cotton duck tote with reinforced gusset and interior pocket.',
        'description' => 'Built to carry studio books, market produce, or a 16-inch laptop without losing its clean architectural silhouette.',
        'category'    => 'accessories',
        'season'      => 'ss27',
        'material'    => 'organic-cotton',
        'composition' => '100% Unbleached Organic Cotton Duck (18 oz)',
        'fit_notes'   => 'One Size — 42 × 38 × 14 cm.',
        'care'        => 'Spot clean with mild soap and cold water.',
        'silhouette'  => 'bag',
        'fill'        => '#E7DFD2',
        'accent'      => '#CFC5B4',
        'variants'    => [
            ['sku' => 'WS-ACC-TOTE-OS', 'size' => 'One Size', 'color_name' => 'Natural', 'color_hex' => '#E7DFD2', 'price' => 540000, 'stock' => 15],
        ],
    ],
    [
        'slug'        => 'brushed-cashmere-scarf',
        'title'       => 'Brushed Cashmere Scarf',
        'excerpt'     => 'Featherweight brushed cashmere stole with raw eyelash fringe in deep charcoal.',
        'description' => 'Generously wide to wear draped as a shawl or wrapped close against winter air.',
        'category'    => 'accessories',
        'season'      => 'fw26',
        'material'    => 'cashmere',
        'composition' => '100% Brushed Cashmere (70 × 200 cm)',
        'fit_notes'   => 'One Size — 70 × 200 cm.',
        'care'        => 'Dry clean or gentle cold hand wash.',
        'silhouette'  => 'scarf',
        'fill'        => '#555350',
        'accent'      => '#7B7772',
        'variants'    => [
            ['sku' => 'WS-ACC-SCARF-CHAR', 'size' => 'One Size', 'color_name' => 'Charcoal', 'color_hex' => '#555350', 'price' => 890000, 'stock' => 11],
            ['sku' => 'WS-ACC-SCARF-OAT',  'size' => 'One Size', 'color_name' => 'Oat',      'color_hex' => '#DDD3C4', 'price' => 890000, 'stock' => 9],
        ],
    ],
];

$seeded_count = 0;
foreach ($seed_products as $p) {
    $front_file  = $p['slug'] . '-front.svg';
    $detail_file = $p['slug'] . '-detail.svg';
    file_put_contents($seed_dir . '/' . $front_file, ws_render_garment_svg($p['silhouette'], $p['fill'], $p['accent'], 'front'));
    file_put_contents($seed_dir . '/' . $detail_file, ws_render_garment_svg($p['silhouette'], $p['fill'], $p['accent'], 'detail'));

    $front_url  = $seed_url . '/' . $front_file;
    $detail_url = $seed_url . '/' . $detail_file;

    $existing_posts = get_posts([
        'name'           => $p['slug'],
        'post_type'      => 'ws_product',
        'post_status'    => 'any',
        'posts_per_page' => 1,
    ]);

    if (!empty($existing_posts)) {
        $post_id = (int) $existing_posts[0]->ID;
    } else {
        $post_id = (int) wp_insert_post([
            'post_title'   => $p['title'],
            'post_name'    => $p['slug'],
            'post_excerpt' => $p['excerpt'],
            'post_content' => $p['description'],
            'post_status'  => 'publish',
            'post_type'    => 'ws_product',
        ]);
        $seeded_count++;
    }

    wp_set_object_terms($post_id, [$p['category']], 'ws_category');
    wp_set_object_terms($post_id, [$p['season']], 'ws_season');
    wp_set_object_terms($post_id, [$p['material']], 'ws_material');

    update_post_meta($post_id, '_ws_image_url', $front_url);
    update_post_meta($post_id, '_ws_gallery_urls', [$front_url, $detail_url]);
    update_post_meta($post_id, '_ws_composition', $p['composition']);
    update_post_meta($post_id, '_ws_fit_notes', $p['fit_notes']);
    update_post_meta($post_id, '_ws_care_instructions', $p['care']);

    if (class_exists('WS_Catalog')) {
        $sort = 0;
        foreach ($p['variants'] as $v) {
            WS_Catalog::upsert_variant([
                'product_id'    => $post_id,
                'sku'           => $v['sku'],
                'size'          => $v['size'],
                'color_name'    => $v['color_name'],
                'color_hex'     => $v['color_hex'],
                'price_kopecks' => $v['price'],
                'stock_qty'     => $v['stock'],
                'is_active'     => 1,
                'sort_order'    => $sort++,
            ]);
        }
    }
}

// Store hero image URL in option so theme can use it seamlessly
update_option('webstore_hero_image_url', $seed_url . '/hero-editorial.svg', true);

// Flush rewrite rules so /product/{slug}/, /shop/, /wp-json/* work immediately
flush_rewrite_rules(true);

echo "==> Catalog ready ({$seeded_count} newly seeded, " . count($seed_products) . " total products with variants & editorial SVG studio artwork).\n";
