<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers REST API endpoints under /wp-json/webstore/v1/.
 */
final class WS_Rest
{
    public const NAMESPACE = 'webstore/v1';

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/products', [
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'get_products'],
        ]);

        register_rest_route(self::NAMESPACE, '/products/(?P<slug>[a-zA-Z0-9\-_]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'get_product'],
        ]);

        register_rest_route(self::NAMESPACE, '/cart', [
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'get_cart'],
        ]);

        register_rest_route(self::NAMESPACE, '/cart/items', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'add_cart_item'],
        ]);

        register_rest_route(self::NAMESPACE, '/cart/items/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'permission_callback' => '__return_true',
                'callback'            => [self::class, 'update_cart_item'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'permission_callback' => '__return_true',
                'callback'            => [self::class, 'delete_cart_item'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/cart/promo', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'permission_callback' => '__return_true',
                'callback'            => [self::class, 'apply_cart_promo'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'permission_callback' => '__return_true',
                'callback'            => [self::class, 'delete_cart_promo'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/checkout', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'checkout'],
        ]);

        register_rest_route(self::NAMESPACE, '/orders/lookup', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'lookup_order'],
        ]);

        register_rest_route(self::NAMESPACE, '/orders/(?P<order_number>[A-Za-z0-9\-]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'get_order'],
        ]);

        register_rest_route(self::NAMESPACE, '/orders/(?P<order_number>[A-Za-z0-9\-]+)/retry-payment', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'retry_order_payment'],
        ]);

        register_rest_route(self::NAMESPACE, '/orders/(?P<order_number>[A-Za-z0-9\-]+)/restore-cart', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'restore_order_cart'],
        ]);

        register_rest_route(self::NAMESPACE, '/restock-alerts', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'create_restock_alert'],
        ]);

        register_rest_route(self::NAMESPACE, '/newsletter', [
            'methods'             => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'subscribe_newsletter'],
        ]);
    }

    public static function get_products(WP_REST_Request $request): WP_REST_Response
    {
        $result = WS_Catalog::query_products([
            'category' => $request->get_param('category'),
            'season'   => $request->get_param('season'),
            'material' => $request->get_param('material'),
            'size'     => $request->get_param('size'),
            'color'    => $request->get_param('color'),
            'search'   => $request->get_param('search'),
            'sort'     => $request->get_param('sort'),
            'page'     => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
        ]);

        return new WP_REST_Response($result, 200);
    }

    public static function get_product(WP_REST_Request $request): WP_REST_Response
    {
        $slug    = (string) $request->get_param('slug');
        $product = WS_Catalog::get_product_by_slug($slug);

        if ($product === null) {
            return new WP_REST_Response(['code' => 'product_not_found', 'message' => 'Product not found.'], 404);
        }

        return new WP_REST_Response($product, 200);
    }

    public static function get_cart(WP_REST_Request $request): WP_REST_Response
    {
        $cart_id         = WS_Cart::resolve_cart_id($request, false);
        $shipping_method = (string) ($request->get_param('shipping_method') ?? 'courier');
        $data            = WS_Cart::get_cart_data($cart_id, $shipping_method);

        $response = new WP_REST_Response($data, 200);
        if (!empty($data['cart_token'])) {
            $response->header('X-WS-Cart-Token', (string) $data['cart_token']);
        }
        return $response;
    }

    public static function apply_cart_promo(WP_REST_Request $request)
    {
        $cart_id = WS_Cart::resolve_cart_id($request, false);
        if ($cart_id === null) {
            return new WP_Error('empty_cart', 'Your shopping bag is empty.', ['status' => 400]);
        }

        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $code            = (string) ($params['code'] ?? '');
        $shipping_method = (string) ($params['shipping_method'] ?? ($request->get_param('shipping_method') ?? 'courier'));

        $result = WS_Cart::apply_promo($cart_id, $code, $shipping_method);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 200);
    }

    public static function delete_cart_promo(WP_REST_Request $request)
    {
        $cart_id         = WS_Cart::resolve_cart_id($request, false);
        $shipping_method = (string) ($request->get_param('shipping_method') ?? 'courier');
        if ($cart_id === null) {
            return new WP_REST_Response(WS_Cart::get_cart_data(null, $shipping_method), 200);
        }

        return new WP_REST_Response(WS_Cart::remove_promo($cart_id, $shipping_method), 200);
    }

    public static function add_cart_item(WP_REST_Request $request)
    {
        $params     = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $variant_id = (int) ($params['variant_id'] ?? 0);
        $quantity   = (int) ($params['quantity'] ?? 1);

        $cart_id = WS_Cart::resolve_cart_id($request, true);
        if ($cart_id === null) {
            return new WP_Error('cart_error', 'Unable to initialize cart.', ['status' => 500]);
        }

        $result = WS_Cart::add_item($cart_id, $variant_id, $quantity);
        if (is_wp_error($result)) {
            return $result;
        }

        $response = new WP_REST_Response($result, 201);
        if (!empty($result['cart_token'])) {
            $response->header('X-WS-Cart-Token', (string) $result['cart_token']);
        }
        return $response;
    }

    public static function update_cart_item(WP_REST_Request $request)
    {
        $cart_id = WS_Cart::resolve_cart_id($request, false);
        if ($cart_id === null) {
            return new WP_Error('cart_not_found', 'Active cart not found.', ['status' => 404]);
        }

        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $item_id  = (int) $request->get_param('id');
        $quantity = (int) ($params['quantity'] ?? 0);

        $result = WS_Cart::update_item($cart_id, $item_id, $quantity);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 200);
    }

    public static function delete_cart_item(WP_REST_Request $request)
    {
        $cart_id = WS_Cart::resolve_cart_id($request, false);
        if ($cart_id === null) {
            return new WP_Error('cart_not_found', 'Active cart not found.', ['status' => 404]);
        }

        $item_id = (int) $request->get_param('id');
        $result  = WS_Cart::remove_item($cart_id, $item_id);

        return new WP_REST_Response($result, 200);
    }

    public static function checkout(WP_REST_Request $request)
    {
        $cart_id = WS_Cart::resolve_cart_id($request, false);
        if ($cart_id === null) {
            return new WP_Error('empty_cart', 'Your shopping bag is empty.', ['status' => 400]);
        }

        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $result = WS_Orders::create_from_cart($cart_id, $params);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 201);
    }

    public static function get_order(WP_REST_Request $request): WP_REST_Response
    {
        $order_number = sanitize_text_field((string) $request->get_param('order_number'));
        $token        = (string) $request->get_param('token');
        $is_admin     = current_user_can('manage_options');

        $order = WS_Orders::get_order_by_number($order_number, $token, $is_admin);
        if ($order === null) {
            return new WP_REST_Response(['code' => 'order_not_found', 'message' => 'Order not found or invalid access token.'], 404);
        }

        // Do not leak access_token unless caller already presented it or is admin
        $safe_order = $order;
        if (!$is_admin) {
            unset($safe_order['access_token']);
        }

        return new WP_REST_Response($safe_order, 200);
    }

    public static function retry_order_payment(WP_REST_Request $request)
    {
        $order_number = sanitize_text_field((string) $request->get_param('order_number'));
        $params       = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $token = (string) ($params['token'] ?? $request->get_param('token') ?? '');
        $raw_modes = $params['payment_modes'] ?? ($params['payment_mode'] ?? null);
        $payment_modes = null;
        if (is_string($raw_modes) && trim($raw_modes) !== '') {
            $payment_modes = array_map('trim', explode(',', $raw_modes));
        } elseif (is_array($raw_modes) && !empty($raw_modes)) {
            $payment_modes = $raw_modes;
        }

        $result = WS_Orders::retry_payment($order_number, $token, $payment_modes);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 200);
    }

    public static function restore_order_cart(WP_REST_Request $request)
    {
        $order_number = sanitize_text_field((string) $request->get_param('order_number'));
        $params       = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $token   = (string) ($params['token'] ?? $request->get_param('token') ?? '');
        $cart_id = WS_Cart::resolve_cart_id($request, false);

        $result = WS_Orders::restore_cart_from_order($order_number, $token, $cart_id);
        if (is_wp_error($result)) {
            return $result;
        }

        $response = new WP_REST_Response($result, 200);
        if (!empty($result['cart_token'])) {
            $response->header('X-WS-Cart-Token', (string) $result['cart_token']);
        }
        return $response;
    }

    public static function create_restock_alert(WP_REST_Request $request)
    {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $variant_id = (int) ($params['variant_id'] ?? 0);
        $email      = (string) ($params['email'] ?? '');

        $result = WS_Catalog::subscribe_restock_alert($variant_id, $email);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 201);
    }

    public static function lookup_order(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $order_number = (string) ($params['order_number'] ?? '');
        $email        = (string) ($params['email'] ?? '');

        $order = WS_Orders::lookup_by_number_and_email($order_number, $email);
        if ($order === null) {
            return new WP_REST_Response([
                'code'    => 'order_not_found',
                'message' => 'No order found matching that order number and email address.',
            ], 404);
        }

        return new WP_REST_Response($order, 200);
    }

    public static function subscribe_newsletter(WP_REST_Request $request)
    {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        $email  = (string) ($params['email'] ?? '');
        $locale = (string) ($params['locale'] ?? 'en');

        $result = WS_Catalog::subscribe_newsletter($email, $locale);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 201);
    }
}
