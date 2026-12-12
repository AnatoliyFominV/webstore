<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers CPT ws_product, taxonomies, and handles catalog + variant reads/writes.
 */
final class WS_Catalog
{
    public static function register(): void
    {
        add_action('init', [self::class, 'register_post_type_and_taxonomies'], 5);
    }

    public static function register_post_type_and_taxonomies(): void
    {
        register_post_type('ws_product', [
            'labels' => [
                'name'          => 'Products',
                'singular_name' => 'Product',
                'add_new_item'  => 'Add New Product',
                'edit_item'     => 'Edit Product',
                'view_item'     => 'View Product',
                'search_items'  => 'Search Products',
            ],
            'public'             => true,
            'has_archive'        => false,
            'show_in_rest'       => true,
            'menu_icon'          => 'dashicons-products',
            'supports'           => ['title', 'editor', 'excerpt', 'thumbnail', 'custom-fields'],
            'rewrite'            => ['slug' => 'product', 'with_front' => false],
            'publicly_queryable' => true,
        ]);

        register_taxonomy('ws_category', ['ws_product'], [
            'labels' => [
                'name'          => 'Categories',
                'singular_name' => 'Category',
            ],
            'hierarchical' => true,
            'public'       => true,
            'show_in_rest' => true,
            'rewrite'      => ['slug' => 'collection', 'with_front' => false],
        ]);

        register_taxonomy('ws_season', ['ws_product'], [
            'labels' => [
                'name'          => 'Seasons',
                'singular_name' => 'Season',
            ],
            'hierarchical' => false,
            'public'       => true,
            'show_in_rest' => true,
            'rewrite'      => ['slug' => 'season', 'with_front' => false],
        ]);

        register_taxonomy('ws_material', ['ws_product'], [
            'labels' => [
                'name'          => 'Materials',
                'singular_name' => 'Material',
            ],
            'hierarchical' => false,
            'public'       => true,
            'show_in_rest' => true,
            'rewrite'      => ['slug' => 'material', 'with_front' => false],
        ]);
    }

    /**
     * Format kopecks into human-readable RUB price string (e.g. "18 900 ₽").
     */
    public static function format_price(int $kopecks, string $currency = 'RUB'): string
    {
        $rubles = $kopecks / 100;
        $has_kopecks = ($kopecks % 100) !== 0;
        $formatted = number_format($rubles, $has_kopecks ? 2 : 0, '.', ' ');
        if ($currency === 'RUB') {
            return $formatted . ' ₽';
        }
        return $formatted . ' ' . $currency;
    }

    /**
     * Fetch variants for one or more product IDs.
     *
     * @param int[] $product_ids
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function get_variants_for_products(array $product_ids, bool $only_active = true): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));
        if (empty($ids)) {
            return [];
        }

        $table = WS_Schema::table('variants');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $where_active = $only_active ? ' AND is_active = 1' : '';

        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE product_id IN ({$placeholders}){$where_active} ORDER BY sort_order ASC, id ASC",
            ...$ids
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        $grouped = [];
        foreach ($rows as $row) {
            $pid = (int) $row['product_id'];
            $grouped[$pid][] = self::normalize_variant($row);
        }

        return $grouped;
    }

    /**
     * Fetch a single variant by ID.
     */
    public static function get_variant_by_id(int $variant_id): ?array
    {
        global $wpdb;
        $table = WS_Schema::table('variants');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $variant_id),
            ARRAY_A
        );

        return is_array($row) ? self::normalize_variant($row) : null;
    }

    /**
     * Normalize a database variant row into API/template shape.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function normalize_variant(array $row): array
    {
        $stock    = (int) ($row['stock_qty'] ?? 0);
        $reserved = (int) ($row['reserved_qty'] ?? 0);
        $avail    = max(0, $stock - $reserved);

        return [
            'id'                 => (int) $row['id'],
            'product_id'         => (int) $row['product_id'],
            'sku'                => (string) $row['sku'],
            'size'               => (string) $row['size'],
            'color_name'         => (string) $row['color_name'],
            'color_hex'          => (string) $row['color_hex'],
            'price_kopecks'      => (int) $row['price_kopecks'],
            'compare_at_kopecks' => isset($row['compare_at_kopecks']) && $row['compare_at_kopecks'] !== null
                ? (int) $row['compare_at_kopecks']
                : null,
            'stock_qty'          => $stock,
            'reserved_qty'       => $reserved,
            'available_qty'      => $avail,
            'is_active'          => ((int) ($row['is_active'] ?? 1)) === 1,
            'sort_order'         => (int) ($row['sort_order'] ?? 0),
        ];
    }

    /**
     * Serialize a WP_Post (ws_product) with variants, imagery, and taxonomies.
     *
     * @param array<int, array<string, mixed>> $variants
     * @return array<string, mixed>
     */
    public static function serialize_product(WP_Post $post, array $variants, bool $include_full = false): array
    {
        $post_id = (int) $post->ID;

        // Primary image: featured thumbnail or meta fallback _ws_image_url
        $image = get_the_post_thumbnail_url($post_id, 'large');
        if (!$image) {
            $image = (string) get_post_meta($post_id, '_ws_image_url', true);
        }
        $gallery_meta = get_post_meta($post_id, '_ws_gallery_urls', true);
        $gallery = [];
        if (is_array($gallery_meta)) {
            $gallery = array_values(array_filter(array_map('strval', $gallery_meta)));
        } elseif (is_string($gallery_meta) && $gallery_meta !== '') {
            $decoded = json_decode($gallery_meta, true);
            if (is_array($decoded)) {
                $gallery = array_values(array_filter(array_map('strval', $decoded)));
            }
        }
        if ($image && !in_array($image, $gallery, true)) {
            array_unshift($gallery, $image);
        }

        // Per-colorway studio plate map (color_name => url) & 3-plate galleries (color_name => [front, detail, tailoring])
        $color_images_meta = get_post_meta($post_id, '_ws_color_images', true);
        $color_images = [];
        if (is_array($color_images_meta)) {
            foreach ($color_images_meta as $cname => $curl) {
                if (is_string($cname) && is_string($curl) && $curl !== '') {
                    $color_images[$cname] = $curl;
                }
            }
        }

        $color_galleries_meta = get_post_meta($post_id, '_ws_color_galleries', true);
        $color_galleries = [];
        if (is_array($color_galleries_meta)) {
            foreach ($color_galleries_meta as $cname => $cg) {
                if (is_string($cname) && is_array($cg)) {
                    $clean_cg = array_values(array_filter(array_map('strval', $cg)));
                    if (!empty($clean_cg)) {
                        $color_galleries[$cname] = $clean_cg;
                    }
                }
            }
        }

        $categories = self::get_terms_simple($post_id, 'ws_category');
        $seasons    = self::get_terms_simple($post_id, 'ws_season');
        $materials  = self::get_terms_simple($post_id, 'ws_material');

        $prices = array_column($variants, 'price_kopecks');
        $min_price = !empty($prices) ? (int) min($prices) : 0;
        $max_price = !empty($prices) ? (int) max($prices) : 0;

        $in_stock = false;
        $colors_map = [];
        $sizes_list = [];

        foreach ($variants as $idx => $v) {
            $color_img = $color_images[$v['color_name']] ?? ($image ?: '');
            $color_gal = $color_galleries[$v['color_name']] ?? $gallery;
            $variants[$idx]['image']   = $color_img;
            $variants[$idx]['gallery'] = $color_gal;

            if ($v['available_qty'] > 0 && $v['is_active']) {
                $in_stock = true;
            }
            if ($v['color_name'] !== '' && !isset($colors_map[$v['color_name']])) {
                $colors_map[$v['color_name']] = [
                    'name'    => $v['color_name'],
                    'hex'     => $v['color_hex'] ?: '#D9D2C5',
                    'image'   => $color_img,
                    'gallery' => $color_gal,
                ];
            }
            if ($v['size'] !== '' && !in_array($v['size'], $sizes_list, true)) {
                $sizes_list[] = $v['size'];
            }
        }

        $data = [
            'id'                => $post_id,
            'slug'              => (string) $post->post_name,
            'title'             => (string) $post->post_title,
            'excerpt'           => (string) $post->post_excerpt,
            'permalink'         => (string) get_permalink($post_id),
            'image'             => $image ?: '',
            'gallery'           => $gallery,
            'categories'        => $categories,
            'seasons'           => $seasons,
            'materials'         => $materials,
            'min_price_kopecks' => $min_price,
            'max_price_kopecks' => $max_price,
            'currency'          => 'RUB',
            'in_stock'          => $in_stock,
            'colors'            => array_values($colors_map),
            'sizes'             => $sizes_list,
            'variants'          => $variants,
        ];

        if ($include_full) {
            $data['description']       = apply_filters('the_content', (string) $post->post_content);
            $data['care_instructions'] = (string) get_post_meta($post_id, '_ws_care_instructions', true);
            $data['fit_notes']         = (string) get_post_meta($post_id, '_ws_fit_notes', true);
            $data['composition']       = (string) get_post_meta($post_id, '_ws_composition', true);
        }

        return $data;
    }

    /**
     * Query products with optional filters (category, season, material, size, color, search, sort, pagination).
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function query_products(array $args = []): array
    {
        $category = isset($args['category']) ? sanitize_title((string) $args['category']) : '';
        $season   = isset($args['season']) ? sanitize_title((string) $args['season']) : '';
        $material = isset($args['material']) ? sanitize_title((string) $args['material']) : '';
        $size     = isset($args['size']) ? trim((string) $args['size']) : '';
        $color    = isset($args['color']) ? trim((string) $args['color']) : '';
        $search   = isset($args['search']) ? trim((string) $args['search']) : '';
        $sort     = isset($args['sort']) ? (string) $args['sort'] : 'newest';
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(100, max(1, (int) ($args['per_page'] ?? 24)));

        $tax_query = [];
        if ($category !== '') {
            $tax_query[] = [
                'taxonomy' => 'ws_category',
                'field'    => 'slug',
                'terms'    => [$category],
            ];
        }
        if ($season !== '') {
            $tax_query[] = [
                'taxonomy' => 'ws_season',
                'field'    => 'slug',
                'terms'    => [$season],
            ];
        }
        if ($material !== '') {
            $tax_query[] = [
                'taxonomy' => 'ws_material',
                'field'    => 'slug',
                'terms'    => [$material],
            ];
        }

        $query_args = [
            'post_type'      => 'ws_product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => ['menu_order' => 'ASC', 'ID' => 'ASC'],
        ];
        if (!empty($tax_query)) {
            $query_args['tax_query'] = $tax_query;
        }
        if ($search !== '') {
            $query_args['s'] = $search;
        }

        $posts = get_posts($query_args);
        $post_ids = array_map(static fn($p) => (int) $p->ID, $posts);
        $variants_by_product = self::get_variants_for_products($post_ids, true);

        $all_items = [];
        $facet_sizes = [];
        $facet_colors = [];

        foreach ($posts as $post) {
            $variants = $variants_by_product[(int) $post->ID] ?? [];
            $item = self::serialize_product($post, $variants, false);

            foreach ($item['sizes'] as $sz) {
                $facet_sizes[$sz] = true;
            }
            foreach ($item['colors'] as $cl) {
                $facet_colors[$cl['name']] = $cl;
            }

            if ($size !== '') {
                $matched_size = false;
                foreach ($variants as $v) {
                    if (strcasecmp($v['size'], $size) === 0 && $v['available_qty'] > 0) {
                        $matched_size = true;
                        break;
                    }
                }
                if (!$matched_size) {
                    continue;
                }
            }

            if ($color !== '') {
                $matched_color = false;
                foreach ($variants as $v) {
                    if (stripos($v['color_name'], $color) !== false) {
                        $matched_color = true;
                        break;
                    }
                }
                if (!$matched_color) {
                    continue;
                }
            }

            $all_items[] = $item;
        }

        if ($sort === 'price_asc') {
            usort($all_items, static fn($a, $b) => $a['min_price_kopecks'] <=> $b['min_price_kopecks']);
        } elseif ($sort === 'price_desc') {
            usort($all_items, static fn($a, $b) => $b['min_price_kopecks'] <=> $a['min_price_kopecks']);
        } elseif ($sort === 'title_asc') {
            usort($all_items, static fn($a, $b) => strcmp($a['title'], $b['title']));
        }

        $total = count($all_items);
        $total_pages = max(1, (int) ceil($total / $per_page));
        $offset = ($page - 1) * $per_page;
        $paged_items = array_slice($all_items, $offset, $per_page);

        $cat_terms = get_terms([
            'taxonomy'   => 'ws_category',
            'hide_empty' => false,
        ]);
        $facet_categories = [];
        if (is_array($cat_terms)) {
            foreach ($cat_terms as $term) {
                $facet_categories[] = [
                    'slug'  => (string) $term->slug,
                    'name'  => (string) $term->name,
                    'count' => (int) $term->count,
                ];
            }
        }

        return [
            'items'       => $paged_items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => $total_pages,
            'facets'      => [
                'categories' => $facet_categories,
                'sizes'      => array_keys($facet_sizes),
                'colors'     => array_values($facet_colors),
            ],
        ];
    }

    /**
     * Get single product by slug.
     */
    public static function get_product_by_slug(string $slug): ?array
    {
        $slug = sanitize_title($slug);
        if ($slug === '') {
            return null;
        }

        $posts = get_posts([
            'name'           => $slug,
            'post_type'      => 'ws_product',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
        ]);

        if (empty($posts)) {
            return null;
        }

        $post = $posts[0];
        $variants = self::get_variants_for_products([(int) $post->ID], true)[(int) $post->ID] ?? [];

        return self::serialize_product($post, $variants, true);
    }

    /**
     * Get single product by post ID.
     */
    public static function get_product_by_id(int $post_id): ?array
    {
        $post = get_post($post_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'ws_product') {
            return null;
        }

        $variants = self::get_variants_for_products([(int) $post->ID], true)[(int) $post->ID] ?? [];

        return self::serialize_product($post, $variants, true);
    }

    /**
     * Upsert a variant row (used by admin metabox and seeder).
     *
     * @param array<string, mixed> $data
     */
    public static function upsert_variant(array $data): int
    {
        global $wpdb;
        $table = WS_Schema::table('variants');

        $sku = sanitize_text_field((string) ($data['sku'] ?? ''));
        $existing_id = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE sku = %s LIMIT 1", $sku)
        );

        $fields = [
            'product_id'         => (int) ($data['product_id'] ?? 0),
            'sku'                => $sku,
            'size'               => sanitize_text_field((string) ($data['size'] ?? '')),
            'color_name'         => sanitize_text_field((string) ($data['color_name'] ?? '')),
            'color_hex'          => sanitize_text_field((string) ($data['color_hex'] ?? '')),
            'price_kopecks'      => max(0, (int) ($data['price_kopecks'] ?? 0)),
            'compare_at_kopecks' => isset($data['compare_at_kopecks']) && $data['compare_at_kopecks'] !== '' && $data['compare_at_kopecks'] !== null
                ? max(0, (int) $data['compare_at_kopecks'])
                : null,
            'stock_qty'          => max(0, (int) ($data['stock_qty'] ?? 0)),
            'is_active'          => !empty($data['is_active']) ? 1 : 0,
            'sort_order'         => (int) ($data['sort_order'] ?? 0),
            'updated_at'         => gmdate('Y-m-d H:i:s'),
        ];

        if ($existing_id) {
            $wpdb->update($table, $fields, ['id' => (int) $existing_id]);
            return (int) $existing_id;
        }

        $fields['reserved_qty'] = max(0, (int) ($data['reserved_qty'] ?? 0));
        $fields['created_at']   = gmdate('Y-m-d H:i:s');
        $wpdb->insert($table, $fields);
        return (int) $wpdb->insert_id;
    }

    /**
     * Subscribe an email address for a back-in-stock alert on a specific variant (idempotent).
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function subscribe_restock_alert(int $variant_id, string $email)
    {
        $clean_email = sanitize_email(strtolower(trim($email)));
        if ($variant_id <= 0 || !is_email($clean_email)) {
            return new WP_Error('invalid_restock_request', 'Please enter a valid email address.', ['status' => 400]);
        }

        $variant = self::get_variant_by_id($variant_id);
        if ($variant === null) {
            return new WP_Error('variant_not_found', 'Product variant not found.', ['status' => 404]);
        }

        global $wpdb;
        $table = WS_Schema::table('restock_alerts');

        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE variant_id = %d AND email = %s LIMIT 1",
                $variant_id,
                $clean_email
            )
        );

        if ($existing) {
            return [
                'ok'                 => true,
                'variant_id'         => $variant_id,
                'email'              => $clean_email,
                'already_subscribed' => true,
                'message'            => 'You are already on the restock notification list for this piece.',
            ];
        }

        $wpdb->insert($table, [
            'variant_id'  => $variant_id,
            'email'       => $clean_email,
            'created_at'  => gmdate('Y-m-d H:i:s'),
            'notified_at' => null,
        ]);

        return [
            'ok'                 => true,
            'variant_id'         => $variant_id,
            'email'              => $clean_email,
            'already_subscribed' => false,
            'message'            => 'We will notify you quietly by email as soon as this size returns.',
        ];
    }

    /**
     * Subscribe an email address to the Atelier mailing list (persisted idempotently in wp_ws_subscribers).
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function subscribe_newsletter(string $email, string $locale = 'en')
    {
        $clean_email = sanitize_email(strtolower(trim($email)));
        if (!is_email($clean_email)) {
            return new WP_Error('invalid_email', 'Please enter a valid email address.', ['status' => 400]);
        }

        $clean_locale = strtolower(trim($locale)) === 'ru' ? 'ru' : 'en';

        global $wpdb;
        $table = WS_Schema::table('subscribers');

        $existing = $wpdb->get_row(
            $wpdb->prepare("SELECT id, locale FROM {$table} WHERE email = %s LIMIT 1", $clean_email),
            ARRAY_A
        );

        if (is_array($existing)) {
            if ((string) ($existing['locale'] ?? '') !== $clean_locale) {
                $wpdb->update($table, ['locale' => $clean_locale], ['id' => (int) $existing['id']]);
            }
            return [
                'ok'                 => true,
                'email'              => $clean_email,
                'locale'             => $clean_locale,
                'already_subscribed' => true,
                'message'            => $clean_locale === 'ru'
                    ? 'Этот адрес уже подписан на рассылку ATELIER.'
                    : 'You are already subscribed to the ATELIER mailing list.',
            ];
        }

        $wpdb->insert($table, [
            'email'      => $clean_email,
            'locale'     => $clean_locale,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return [
            'ok'                 => true,
            'email'              => $clean_email,
            'locale'             => $clean_locale,
            'already_subscribed' => false,
            'message'            => $clean_locale === 'ru'
                ? 'Благодарим за подписку. Мы будем писать редко и по делу.'
                : 'Thank you for joining. Seasonal dispatches only.',
        ];
    }

    /**
     * @return array<int, array{slug: string, name: string}>
     */
    private static function get_terms_simple(int $post_id, string $taxonomy): array
    {
        $terms = get_the_terms($post_id, $taxonomy);
        if (!is_array($terms)) {
            return [];
        }

        $out = [];
        foreach ($terms as $term) {
            $out[] = [
                'slug' => (string) $term->slug,
                'name' => (string) $term->name,
            ];
        }

        return $out;
    }
}
