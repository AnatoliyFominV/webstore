<?php
/**
 * Automated WordPress + SQLite installer, plugin/theme activator, page creator,
 * editorial SVG studio artwork generator, and clothing catalog seeder.
 *
 * Usage: php scripts/bootstrap-wp.php [path-to-wp-root]
 */

declare(strict_types=1);

$reseed  = in_array('--reseed', $argv, true);
$wp_root = dirname(__DIR__) . '/.local-wp/wordpress';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg !== '--reseed' && !str_starts_with($arg, '--')) {
        $wp_root = $arg;
        break;
    }
}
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
    'client-service'     => ['title' => 'Client Service', 'content' => 'Delivery, returns, garment care, sizing assistance, and private appointments.'],
    'track-order'        => ['title' => 'Track Order', 'content' => 'Check the status of your Atelier order using your order number and email address.'],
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
 * Render a soft, borderless Makie-inspired 2:3 wooden-hanger studio garment plate SVG.
 * Zero CAD outlines, zero graph-paper grids.
 */
function ws_render_garment_svg(string $silhouette, string $fill_hex, string $accent_hex, string $material = 'linen'): string
{
    $bg = '#F4F4F2';
    $hanger = <<<SVG
  <g opacity="0.92">
    <path d="M300 96 C300 80 315 74 318 86 C320 94 307 100 300 107 L300 132" fill="none" stroke="#9B9082" stroke-width="2.4" stroke-linecap="round"/>
    <path d="M214 166 Q300 116 386 166 Q390 171 384 175 L300 138 L216 175 Q210 171 214 166 Z" fill="#C9B39A"/>
    <path d="M218 168 Q300 122 382 168" fill="none" stroke="#B69D82" stroke-width="1.2" opacity="0.7"/>
  </g>
SVG;

    $use_hanger = in_array($silhouette, ['coat', 'shirt', 'knit', 'dress', 'jacket', 'trousers'], true);
    $hanger_markup = $use_hanger ? $hanger : '';

    $shapes = [
        'coat' => '<path d="M236 168 Q300 144 364 168 L442 252 L408 286 L370 250 L392 738 Q300 746 208 738 L230 250 L192 286 L158 252 Z" fill="url(#fabricGrad)"/>'
            . '<path d="M262 162 L300 286 L338 162 Q300 152 262 162 Z" fill="' . $accent_hex . '" opacity="0.55"/>'
            . '<path d="M300 286 L300 740" stroke="rgba(45,42,38,0.14)" stroke-width="1.5"/>'
            . '<rect x="220" y="424" width="160" height="22" rx="1" fill="' . $accent_hex . '" opacity="0.82"/>'
            . '<path d="M254 275 Q248 500 238 732" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="10"/>'
            . '<path d="M352 275 Q358 500 368 732" fill="none" stroke="rgba(45,42,38,0.08)" stroke-width="12"/>',

        'shirt' => '<path d="M244 176 Q300 158 356 176 L444 256 L412 302 L368 270 L372 676 Q300 692 228 676 L232 270 L188 302 L156 256 Z" fill="url(#fabricGrad)"/>'
            . '<path d="M268 172 L300 220 L332 172 Q300 164 268 172 Z" fill="' . $accent_hex . '" opacity="0.5"/>'
            . '<path d="M298 220 L298 682" stroke="rgba(45,42,38,0.12)" stroke-width="1.5"/>'
            . '<rect x="318" y="302" width="38" height="44" fill="' . $accent_hex . '" opacity="0.32"/>'
            . '<path d="M260 280 Q256 470 252 670" fill="none" stroke="rgba(255,255,255,0.25)" stroke-width="12"/>',

        'knit' => '<path d="M246 184 Q300 210 354 184 L446 264 L414 320 L368 286 L364 668 Q300 676 236 668 L232 286 L186 320 L154 264 Z" fill="url(#fabricGrad)"/>'
            . '<path d="M252 188 Q300 220 348 188 Q300 206 252 188 Z" fill="' . $accent_hex . '" opacity="0.65"/>'
            . '<rect x="236" y="636" width="128" height="34" fill="' . $accent_hex . '" opacity="0.45"/>'
            . '<path d="M268 270 Q262 450 258 634" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="14"/>'
            . '<path d="M338 270 Q344 450 348 634" fill="none" stroke="rgba(45,42,38,0.08)" stroke-width="14"/>',

        'trousers' => '<path d="M226 176 L374 176 L402 742 Q360 748 320 742 L300 392 L280 742 Q240 748 198 742 Z" fill="url(#fabricGrad)"/>'
            . '<rect x="226" y="176" width="148" height="28" fill="' . $accent_hex . '" opacity="0.6"/>'
            . '<path d="M258 206 L246 736" fill="none" stroke="rgba(255,255,255,0.16)" stroke-width="10"/>'
            . '<path d="M342 206 L354 736" fill="none" stroke="rgba(45,42,38,0.12)" stroke-width="10"/>',

        'dress' => '<path d="M254 174 Q300 202 346 174 L394 240 L364 276 L350 254 L414 748 Q300 760 186 748 L250 254 L236 276 L206 240 Z" fill="url(#fabricGrad)"/>'
            . '<path d="M268 290 Q252 520 226 742" fill="none" stroke="rgba(255,255,255,0.26)" stroke-width="14"/>'
            . '<path d="M332 290 Q350 520 376 742" fill="none" stroke="rgba(45,42,38,0.08)" stroke-width="16"/>',

        'jacket' => '<path d="M238 176 Q300 158 362 176 L442 258 L412 316 L368 280 L374 654 Q300 662 226 654 L232 280 L188 316 L158 258 Z" fill="url(#fabricGrad)"/>'
            . '<path d="M264 172 L300 310 L336 172 Z" fill="' . $accent_hex . '" opacity="0.58"/>'
            . '<rect x="240" y="476" width="48" height="58" fill="' . $accent_hex . '" opacity="0.42"/>'
            . '<rect x="312" y="476" width="48" height="58" fill="' . $accent_hex . '" opacity="0.42"/>'
            . '<path d="M256 260 Q250 440 246 646" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="10"/>',

        'bag' => '<path d="M238 324 C238 196 362 196 362 324" fill="none" stroke="' . $accent_hex . '" stroke-width="14" stroke-linecap="round"/>'
            . '<path d="M192 318 L408 318 L386 706 Q300 718 214 706 Z" fill="url(#fabricGrad)"/>'
            . '<rect x="196" y="318" width="208" height="36" fill="' . $accent_hex . '" opacity="0.45"/>'
            . '<path d="M232 360 L240 698" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="12"/>',

        'scarf' => '<path d="M214 196 Q300 184 386 196 L392 676 Q300 688 208 676 Z" fill="url(#fabricGrad)"/>'
            . '<rect x="212" y="226" width="176" height="14" fill="' . $accent_hex . '" opacity="0.55"/>'
            . '<rect x="210" y="636" width="180" height="14" fill="' . $accent_hex . '" opacity="0.55"/>'
            . '<path d="M220 680 L218 730 M238 682 L236 732 M256 683 L254 734 M274 684 L273 734 M292 684 L292 735 M310 684 L310 735 M328 684 L329 734 M346 683 L348 734 M364 682 L366 732 M382 680 L384 730" stroke="' . $accent_hex . '" stroke-width="2.2" opacity="0.75"/>'
            . '<path d="M262 246 Q254 440 258 632" fill="none" stroke="rgba(255,255,255,0.16)" stroke-width="18"/>',

        'blanket' => '<rect x="166" y="230" width="268" height="440" rx="2" fill="url(#fabricGrad)"/>'
            . '<rect x="190" y="254" width="220" height="392" fill="none" stroke="' . $accent_hex . '" stroke-width="14" opacity="0.38"/>'
            . '<rect x="166" y="444" width="268" height="18" fill="' . $accent_hex . '" opacity="0.42"/>'
            . '<path d="M210 260 L210 644" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="16"/>',
    ];

    $garment = $shapes[$silhouette] ?? $shapes['coat'];

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 900" width="600" height="900" role="img" aria-label="Atelier studio garment">
  <defs>
    <linearGradient id="fabricGrad" x1="15%" y1="0%" x2="88%" y2="100%">
      <stop offset="0%" stop-color="{$fill_hex}"/>
      <stop offset="68%" stop-color="{$fill_hex}"/>
      <stop offset="100%" stop-color="{$accent_hex}"/>
    </linearGradient>
    <radialGradient id="floorShadow" cx="50%" cy="50%" r="50%">
      <stop offset="0%" stop-color="rgba(60,55,48,0.14)"/>
      <stop offset="100%" stop-color="rgba(60,55,48,0)"/>
    </radialGradient>
  </defs>
  <rect width="600" height="900" fill="{$bg}"/>
  <ellipse cx="300" cy="780" rx="155" ry="18" fill="url(#floorShadow)"/>
  {$hanger_markup}
  {$garment}
</svg>
SVG;
}

/**
 * Render a distinct 2nd macro textile-weave detail plate (2:3) tailored to each garment's fiber.
 */
function ws_render_fabric_detail_svg(string $material, string $fill_hex, string $accent_hex): string
{
    $patterns = [
        'linen' => '<pattern id="tex" width="28" height="28" patternUnits="userSpaceOnUse">'
            . '<rect width="28" height="28" fill="' . $fill_hex . '"/>'
            . '<path d="M0 7 H28 M0 21 H28" stroke="' . $accent_hex . '" stroke-width="2.2" opacity="0.42"/>'
            . '<path d="M7 0 V28 M21 0 V28" stroke="rgba(255,255,255,0.28)" stroke-width="1.8"/>'
            . '<line x1="2" y1="14" x2="18" y2="14" stroke="' . $accent_hex . '" stroke-width="1.4" opacity="0.55"/>'
            . '</pattern>',

        'cashmere' => '<pattern id="tex" width="24" height="32" patternUnits="userSpaceOnUse">'
            . '<rect width="24" height="32" fill="' . $fill_hex . '"/>'
            . '<path d="M4 0 Q12 16 4 32 M16 0 Q24 16 16 32" fill="none" stroke="' . $accent_hex . '" stroke-width="3.2" opacity="0.38"/>'
            . '<path d="M10 0 Q18 16 10 32" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="2"/>'
            . '</pattern>',

        'merino-wool' => '<pattern id="tex" width="24" height="24" patternUnits="userSpaceOnUse">'
            . '<rect width="24" height="24" fill="' . $fill_hex . '"/>'
            . '<path d="M-6 24 L24 -6 M6 30 L30 6" stroke="' . $accent_hex . '" stroke-width="3.5" opacity="0.45"/>'
            . '<path d="M0 12 L12 0 M12 24 L24 12" stroke="rgba(255,255,255,0.18)" stroke-width="1.6"/>'
            . '</pattern>',

        'raw-silk' => '<pattern id="tex" width="60" height="18" patternUnits="userSpaceOnUse">'
            . '<rect width="60" height="18" fill="' . $fill_hex . '"/>'
            . '<line x1="0" y1="6" x2="60" y2="6" stroke="rgba(255,255,255,0.34)" stroke-width="2.2"/>'
            . '<line x1="8" y1="13" x2="46" y2="13" stroke="' . $accent_hex . '" stroke-width="1.8" opacity="0.48"/>'
            . '</pattern>',

        'organic-cotton' => '<pattern id="tex" width="16" height="16" patternUnits="userSpaceOnUse">'
            . '<rect width="16" height="16" fill="' . $fill_hex . '"/>'
            . '<path d="M0 8 H16 M8 0 V16" stroke="' . $accent_hex . '" stroke-width="1.6" opacity="0.35"/>'
            . '<rect x="0" y="0" width="8" height="8" fill="rgba(255,255,255,0.1)"/>'
            . '</pattern>',
    ];

    $pat = $patterns[$material] ?? $patterns['linen'];

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 900" width="600" height="900" role="img" aria-label="Atelier macro textile weave study">
  <defs>
    {$pat}
    <linearGradient id="drapeLight" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="rgba(255,255,255,0.22)"/>
      <stop offset="48%" stop-color="rgba(255,255,255,0)"/>
      <stop offset="100%" stop-color="rgba(40,36,32,0.18)"/>
    </linearGradient>
  </defs>
  <rect width="600" height="900" fill="#F4F4F2"/>
  <!-- Soft draped textile swatch inset -->
  <rect x="48" y="64" width="504" height="772" fill="url(#tex)"/>
  <rect x="48" y="64" width="504" height="772" fill="url(#drapeLight)"/>
  <!-- Subtle tonal selvedge / French seam fold -->
  <path d="M48 64 L552 64 L552 836 L48 836 Z" fill="none" stroke="rgba(77,77,77,0.08)" stroke-width="1"/>
  <line x1="92" y1="64" x2="92" y2="836" stroke="{$accent_hex}" stroke-width="1.4" stroke-dasharray="6 5" opacity="0.6"/>
  <!-- Gentle diagonal fabric fold highlight -->
  <path d="M48 620 Q300 540 552 430 L552 510 Q300 620 48 700 Z" fill="rgba(255,255,255,0.11)"/>
</svg>
SVG;
}

/**
 * Render a 3rd architectural tailoring / collar / drape close-up SVG plate (2:3)
 * so the 2-up PDP detail row is always symmetric.
 */
function ws_render_tailoring_detail_svg(string $silhouette, string $fill_hex, string $accent_hex): string
{
    $detail = <<<SVG
  <!-- Draped architectural collar / lapel & horn button close-up -->
  <path d="M48 160 L300 410 L552 160 L552 836 L48 836 Z" fill="url(#tailorGrad)"/>
  <path d="M132 64 L300 390 L214 440 L48 250 L48 64 Z" fill="{$accent_hex}" opacity="0.62"/>
  <path d="M468 64 L300 390 L386 440 L552 250 L552 64 Z" fill="{$fill_hex}" opacity="0.92"/>
  <path d="M300 390 L300 836" stroke="rgba(45,42,38,0.16)" stroke-width="1.6"/>
  <line x1="286" y1="400" x2="286" y2="836" stroke="rgba(45,42,38,0.12)" stroke-width="1" stroke-dasharray="5 5"/>
  <circle cx="342" cy="515" r="16" fill="{$accent_hex}" opacity="0.88"/>
  <circle cx="337" cy="511" r="2.2" fill="#F4F4F2"/><circle cx="347" cy="511" r="2.2" fill="#F4F4F2"/>
  <circle cx="337" cy="519" r="2.2" fill="#F4F4F2"/><circle cx="347" cy="519" r="2.2" fill="#F4F4F2"/>
  <circle cx="342" cy="655" r="16" fill="{$accent_hex}" opacity="0.88"/>
  <circle cx="337" cy="651" r="2.2" fill="#F4F4F2"/><circle cx="347" cy="651" r="2.2" fill="#F4F4F2"/>
  <circle cx="337" cy="659" r="2.2" fill="#F4F4F2"/><circle cx="347" cy="659" r="2.2" fill="#F4F4F2"/>
SVG;

    if (in_array($silhouette, ['bag', 'scarf', 'blanket'], true)) {
        $detail = <<<SVG
  <!-- Folded studio corner & hand-finished edge close-up -->
  <rect x="48" y="64" width="504" height="772" fill="url(#tailorGrad)"/>
  <polygon points="48,64 552,64 552,470 48,610" fill="{$fill_hex}"/>
  <polygon points="48,610 552,470 552,512 48,652" fill="{$accent_hex}" opacity="0.52"/>
  <line x1="48" y1="628" x2="552" y2="488" stroke="rgba(255,255,255,0.28)" stroke-width="2" stroke-dasharray="7 6"/>
SVG;
    }

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 900" width="600" height="900" role="img" aria-label="Atelier tailoring and construction detail">
  <defs>
    <linearGradient id="tailorGrad" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$fill_hex}"/>
      <stop offset="65%" stop-color="{$fill_hex}"/>
      <stop offset="100%" stop-color="{$accent_hex}"/>
    </linearGradient>
  </defs>
  <rect width="600" height="900" fill="#F4F4F2"/>
  {$detail}
</svg>
SVG;
}

/**
 * Derive a soft shadow accent hex by darkening a base hex by ~12%.
 */
function ws_darken_hex(string $hex, float $factor = 0.86): string
{
    $clean = ltrim(trim($hex), '#');
    if (strlen($clean) !== 6) {
        return '#BFB6A7';
    }
    $r = max(0, min(255, (int) round(hexdec(substr($clean, 0, 2)) * $factor)));
    $g = max(0, min(255, (int) round(hexdec(substr($clean, 2, 2)) * $factor)));
    $b = max(0, min(255, (int) round(hexdec(substr($clean, 4, 2)) * $factor)));
    return sprintf('#%02X%02X%02X', $r, $g, $b);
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
            ['sku' => 'WS-TRENCH-OAT-XS', 'size' => 'XS', 'color_name' => 'Oat', 'color_hex' => '#DDD3C4', 'price' => 2490000, 'stock' => 0],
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
            ['sku' => 'WS-KNIT-CHAR-L', 'size' => 'L', 'color_name' => 'Charcoal', 'color_hex' => '#4D4D4D', 'price' => 1980000, 'stock' => 0],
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
$menu_order   = 1;
foreach ($seed_products as $p) {
    $front_file     = $p['slug'] . '-front.svg';
    $detail_file    = $p['slug'] . '-detail.svg';
    $tailoring_file = $p['slug'] . '-tailoring.svg';
    file_put_contents($seed_dir . '/' . $front_file, ws_render_garment_svg($p['silhouette'], $p['fill'], $p['accent'], $p['material']));
    file_put_contents($seed_dir . '/' . $detail_file, ws_render_fabric_detail_svg($p['material'], $p['fill'], $p['accent']));
    file_put_contents($seed_dir . '/' . $tailoring_file, ws_render_tailoring_detail_svg($p['silhouette'], $p['fill'], $p['accent']));

    $front_url     = $seed_url . '/' . $front_file;
    $detail_url    = $seed_url . '/' . $detail_file;
    $tailoring_url = $seed_url . '/' . $tailoring_file;

    // Generate per-colorway 3-plate studio SVGs (front + macro weave + tailoring detail)
    $color_images    = [];
    $color_galleries = [];
    foreach ($p['variants'] as $v) {
        $cname = (string) ($v['color_name'] ?? '');
        $chex  = (string) ($v['color_hex'] ?? $p['fill']);
        if ($cname === '' || isset($color_images[$cname])) {
            continue;
        }
        $caccent = ws_darken_hex($chex);
        $cslug   = sanitize_title($cname);
        $cfront  = $p['slug'] . '-color-' . $cslug . '.svg';
        $cdetail = $p['slug'] . '-color-' . $cslug . '-detail.svg';
        $ctailor = $p['slug'] . '-color-' . $cslug . '-tailoring.svg';

        file_put_contents($seed_dir . '/' . $cfront, ws_render_garment_svg($p['silhouette'], $chex, $caccent, $p['material']));
        file_put_contents($seed_dir . '/' . $cdetail, ws_render_fabric_detail_svg($p['material'], $chex, $caccent));
        file_put_contents($seed_dir . '/' . $ctailor, ws_render_tailoring_detail_svg($p['silhouette'], $chex, $caccent));

        $color_images[$cname] = $seed_url . '/' . $cfront;
        $color_galleries[$cname] = [
            $seed_url . '/' . $cfront,
            $seed_url . '/' . $cdetail,
            $seed_url . '/' . $ctailor,
        ];
    }

    $existing_posts = get_posts([
        'name'           => $p['slug'],
        'post_type'      => 'ws_product',
        'post_status'    => 'any',
        'posts_per_page' => 1,
    ]);

    if (!empty($existing_posts)) {
        $post_id = (int) $existing_posts[0]->ID;
        $update_post = [
            'ID'         => $post_id,
            'menu_order' => $menu_order,
        ];
        if ($reseed) {
            $update_post['post_title']   = $p['title'];
            $update_post['post_excerpt'] = $p['excerpt'];
            $update_post['post_content'] = $p['description'];
        }
        wp_update_post($update_post);
    } else {
        $post_id = (int) wp_insert_post([
            'post_title'   => $p['title'],
            'post_name'    => $p['slug'],
            'post_excerpt' => $p['excerpt'],
            'post_content' => $p['description'],
            'post_status'  => 'publish',
            'post_type'    => 'ws_product',
            'menu_order'   => $menu_order,
        ]);
        $seeded_count++;
    }
    $menu_order++;

    wp_set_object_terms($post_id, [$p['category']], 'ws_category');
    wp_set_object_terms($post_id, [$p['season']], 'ws_season');
    wp_set_object_terms($post_id, [$p['material']], 'ws_material');

    update_post_meta($post_id, '_ws_image_url', $front_url);
    update_post_meta($post_id, '_ws_gallery_urls', [$front_url, $detail_url, $tailoring_url]);
    update_post_meta($post_id, '_ws_color_images', $color_images);
    update_post_meta($post_id, '_ws_color_galleries', $color_galleries);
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
