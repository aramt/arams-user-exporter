<?php
/**
 * WooCommerce → Export orders: one CSV row per order, with the products, amounts, sales tax (in total and
 * per tax rate) and addresses. Picks orders by date, status and customer type.
 */
if (!defined('ABSPATH')) exit;

class AUE_Orders {

    const PAGE       = 'aue-orders';
    const BATCH      = 200;
    const TAX_PREFIX = 'tax:';
    const GUEST      = '_guest';

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'menu'], 60);
        add_action('admin_post_aue_export_orders', [__CLASS__, 'export']);
        add_action('wp_ajax_aue_preview_orders', [__CLASS__, 'preview']);
    }

    public static function capability(): string {
        return apply_filters('aue_orders_capability', 'edit_shop_orders');
    }

    public static function url(array $args = []): string {
        return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url('admin.php'));
    }

    public static function menu(): void {
        if (!AUE_Fields::has_woocommerce()) return;
        add_submenu_page('woocommerce', __('Export orders', 'arams-user-exporter'), __('Export orders', 'arams-user-exporter'), self::capability(), self::PAGE, [__CLASS__, 'page']);
    }

    /* ---------- Fields ---------- */

    /** @return array<string, array{label: string, fields: array<string, string>, note?: string}> */
    public static function groups(): array {
        $groups = [
            'order' => ['label' => __('Order', 'arams-user-exporter'), 'fields' => [
                'order_number'   => __('Order number', 'arams-user-exporter'),
                'date_created'   => __('Order date', 'arams-user-exporter'),
                'date_paid'      => __('Paid date', 'arams-user-exporter'),
                'status'         => __('Status', 'arams-user-exporter'),
                'payment_method' => __('Payment method', 'arams-user-exporter'),
                'coupons'        => __('Coupons', 'arams-user-exporter'),
            ]],
            'customer' => ['label' => __('Customer', 'arams-user-exporter'), 'fields' => [
                'customer_name'    => __('Customer name', 'arams-user-exporter'),
                'customer_company' => __('Company', 'arams-user-exporter'),
                'customer_email'   => __('Email', 'arams-user-exporter'),
                'customer_phone'   => __('Phone', 'arams-user-exporter'),
                'customer_type'    => __('Customer type', 'arams-user-exporter'),
                'customer_id'      => __('Customer user ID', 'arams-user-exporter'),
            ], 'note' => __('Customer type = the account\'s roles today (not when the order was placed), or Guest.', 'arams-user-exporter')],
            'items' => ['label' => __('Products', 'arams-user-exporter'), 'fields' => [
                'skus'       => __('SKUs', 'arams-user-exporter'),
                'products'   => __('Products', 'arams-user-exporter'),
                'item_count' => __('Item count', 'arams-user-exporter'),
            ], 'note' => __('All of an order\'s products go in one cell, e.g. "ABC-60 × 2, ABC-300 × 1", so each order stays one row and totals add up.', 'arams-user-exporter')],
            'amounts' => ['label' => __('Amounts', 'arams-user-exporter'), 'fields' => [
                'subtotal'     => __('Product subtotal', 'arams-user-exporter'),
                'discount'     => __('Discount', 'arams-user-exporter'),
                'shipping'     => __('Shipping', 'arams-user-exporter'),
                'cart_tax'     => __('Tax on products', 'arams-user-exporter'),
                'shipping_tax' => __('Tax on shipping', 'arams-user-exporter'),
                'total_tax'    => __('Sales tax', 'arams-user-exporter'),
                'total'        => __('Order total', 'arams-user-exporter'),
                'refunded'     => __('Refunded', 'arams-user-exporter'),
            ], 'note' => __('Product subtotal is before discounts. Sales tax = tax on products + tax on shipping.', 'arams-user-exporter')],
        ];

        $rates = [];
        foreach (self::tax_rate_codes() as $code) $rates[self::TAX_PREFIX . $code] = sprintf(__('Tax: %s', 'arams-user-exporter'), $code);
        if ($rates) $groups['tax_rates'] = ['label' => __('Sales tax by rate', 'arams-user-exporter'), 'fields' => $rates,
            'note' => __('One column per tax rate the shop has charged, e.g. state and county.', 'arams-user-exporter')];

        $address = [
            'name'      => __('name', 'arams-user-exporter'),
            'address_1' => __('address 1', 'arams-user-exporter'),
            'address_2' => __('address 2', 'arams-user-exporter'),
            'city'      => __('city', 'arams-user-exporter'),
            'state'     => __('state', 'arams-user-exporter'),
            'postcode'  => __('ZIP / postcode', 'arams-user-exporter'),
            'country'   => __('country', 'arams-user-exporter'),
        ];
        foreach (['shipping' => __('Shipping', 'arams-user-exporter'), 'billing' => __('Billing', 'arams-user-exporter')] as $type => $label) {
            $fields = [];
            foreach ($address as $key => $part) $fields[$type . '_' . $key] = $label . ' ' . $part;
            $groups[$type] = ['label' => sprintf(__('%s address', 'arams-user-exporter'), $label), 'fields' => $fields];
        }
        $groups['shipping']['note'] = __('Orders with no shipping address (e.g. pickup) show the billing address here, as WooCommerce does for tax.', 'arams-user-exporter');

        return apply_filters('aue_order_field_groups', $groups);
    }

    public static function all(): array {
        $all = [];
        foreach (self::groups() as $group) $all += $group['fields'];
        return $all;
    }

    public static function defaults(): array {
        return ['order_number', 'date_created', 'status', 'customer_name', 'customer_type', 'skus', 'subtotal', 'discount',
            'shipping', 'total_tax', 'total', 'refunded', 'shipping_state', 'shipping_postcode'];
    }

    /** Tax rate codes that appear on any order (e.g. "US-NC-STATE TAX-4.75"), from the order items table. */
    private static function tax_rate_codes(): array {
        global $wpdb;
        $codes = $wpdb->get_col("SELECT DISTINCT order_item_name FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type = 'tax' ORDER BY order_item_name LIMIT 300");
        return array_values(array_filter(array_map('strval', $codes)));
    }

    public static function clean_fields($fields): array {
        $fields = array_map('sanitize_text_field', (array) $fields);
        return array_values(array_intersect(array_keys(self::all()), $fields));
    }

    public static function value(WC_Order $order, string $field): string {
        return (string) apply_filters('aue_order_field_value', self::raw_value($order, $field), $order, $field);
    }

    private static function money($amount): string {
        return number_format((float) $amount, wc_get_price_decimals(), '.', '');
    }

    /** Titles can hold HTML entities ("Debit &amp; Credit"); a CSV wants the plain characters. */
    private static function plain($text): string {
        return html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
    }

    private static function raw_value(WC_Order $order, string $field): string {
        if (strpos($field, self::TAX_PREFIX) === 0) {
            $code = substr($field, strlen(self::TAX_PREFIX));
            $sum  = null;
            foreach ($order->get_items('tax') as $tax) {
                if ($tax->get_rate_code() === $code) $sum = (float) $sum + (float) $tax->get_tax_total() + (float) $tax->get_shipping_tax_total();
            }
            return $sum === null ? '' : self::money($sum);
        }
        if (preg_match('/^(shipping|billing)_(name|address_1|address_2|city|state|postcode|country)$/', $field, $m)) {
            $type = $m[1] === 'shipping' && !$order->has_shipping_address() ? 'billing' : $m[1];
            if ($m[2] === 'name') return trim($order->{"get_{$type}_first_name"}() . ' ' . $order->{"get_{$type}_last_name"}());
            return (string) $order->{"get_{$type}_{$m[2]}"}();
        }

        switch ($field) {
            case 'order_number':   return (string) $order->get_order_number();
            case 'date_created':   return $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : '';
            case 'date_paid':      return $order->get_date_paid() ? $order->get_date_paid()->date('Y-m-d H:i:s') : '';
            case 'status':         return wc_get_order_status_name($order->get_status());
            case 'payment_method': return self::plain($order->get_payment_method_title());
            case 'coupons':        return implode(', ', $order->get_coupon_codes());

            case 'customer_name':    return trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            case 'customer_company': return (string) $order->get_billing_company();
            case 'customer_email':   return (string) $order->get_billing_email();
            case 'customer_phone':   return (string) $order->get_billing_phone();
            case 'customer_id':      return $order->get_customer_id() ? (string) $order->get_customer_id() : '';
            case 'customer_type':
                $user = $order->get_user();
                if (!$user) return $order->get_customer_id() ? __('Deleted account', 'arams-user-exporter') : __('Guest', 'arams-user-exporter');
                return AUE_Fields::value($user, 'roles');

            case 'skus':
            case 'products':
                $parts = [];
                foreach ($order->get_items() as $item) {
                    $product = $item->get_product();
                    $name    = self::plain($item->get_name());
                    $label   = $field === 'skus' ? ($product && $product->get_sku() !== '' ? $product->get_sku() : '(' . $name . ')') : $name;
                    $parts[] = $label . ' × ' . $item->get_quantity();
                }
                return implode(', ', $parts);
            case 'item_count': return (string) $order->get_item_count();

            case 'subtotal':     return self::money($order->get_subtotal());
            case 'discount':     return self::money($order->get_total_discount());
            case 'shipping':     return self::money($order->get_shipping_total());
            case 'cart_tax':     return self::money($order->get_cart_tax());
            case 'shipping_tax': return self::money($order->get_shipping_tax());
            case 'total_tax':    return self::money($order->get_total_tax());
            case 'total':        return self::money($order->get_total());
            case 'refunded':     return self::money($order->get_total_refunded());
        }
        return '';
    }

    /* ---------- Which orders ---------- */

    /** Default ticked statuses: the paid ones. */
    private static function paid_statuses(): array {
        return ['wc-processing', 'wc-completed'];
    }

    /**
     * @param array $request statuses[], date_from, date_to, types[] (role keys or self::GUEST)
     */
    public static function orders(array $request): Generator {
        $all      = array_keys(wc_get_order_statuses());
        $statuses = array_values(array_intersect($all, array_map('sanitize_key', (array) ($request['statuses'] ?? []))));
        $args     = ['type' => 'shop_order', 'limit' => self::BATCH, 'orderby' => 'date', 'order' => 'ASC', 'status' => $statuses ?: $all];

        $from = sanitize_text_field($request['date_from'] ?? '');
        $to   = sanitize_text_field($request['date_to'] ?? '');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : '';
        $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : '';
        if ($from && $to) $args['date_created'] = $from . '...' . $to;
        elseif ($from)    $args['date_created'] = '>=' . $from;
        elseif ($to)      $args['date_created'] = '<=' . $to;

        $types = array_map('sanitize_key', (array) ($request['types'] ?? []));
        $types = array_values(array_intersect(array_merge([self::GUEST], array_keys(wp_roles()->get_names())), $types));

        $args = apply_filters('aue_order_query_args', $args, $request);
        $page = 1;
        $batch = (int) ($args['limit'] ?? 0);
        do {
            $args['paged'] = $page++;
            $orders = wc_get_orders($args);
            foreach ($orders as $order) {
                if (!$order instanceof WC_Order) continue;
                if ($types) {
                    $user  = $order->get_user();
                    $roles = $user ? (array) $user->roles : [self::GUEST];
                    if (!array_intersect($roles, $types)) continue;
                }
                yield $order;
            }
        } while ($batch > 0 && empty($args['offset']) && count($orders) === $batch);
    }

    /* ---------- Screen ---------- */

    public static function page(): void {
        if (!current_user_can(self::capability())) wp_die(esc_html__('Sorry, you are not allowed to export orders.', 'arams-user-exporter'));

        $saved  = get_user_meta(get_current_user_id(), 'aue_order_fields', true);
        $chosen = is_array($saved) && $saved ? $saved : self::defaults();
        $roles  = array_map('translate_user_role', wp_roles()->get_names());
        asort($roles, SORT_NATURAL | SORT_FLAG_CASE);
        $types  = [self::GUEST => __('Guest (no account)', 'arams-user-exporter')] + $roles;
        $year   = wp_date('Y');
        ?>
        <div class="wrap aue">
            <h1><?php esc_html_e('Export orders to CSV', 'arams-user-exporter'); ?></h1>

            <?php if (isset($_GET['error']) && $_GET['error'] === 'fields') : ?>
                <div class="notice notice-error"><p><?php esc_html_e('Tick at least one field to export.', 'arams-user-exporter'); ?></p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="aue-form">
                <input type="hidden" name="action" value="aue_export_orders">
                <?php wp_nonce_field('aue_export_orders'); ?>

                <div class="aue-card">
                    <h2><?php esc_html_e('1. Which orders', 'arams-user-exporter'); ?></h2>
                    <div class="aue-filters">
                        <div class="aue-filter aue-inline">
                            <label><strong><?php esc_html_e('Ordered from', 'arams-user-exporter'); ?></strong> <input type="date" name="date_from" value="<?php echo esc_attr($year . '-01-01'); ?>"></label>
                            <label><strong><?php esc_html_e('to', 'arams-user-exporter'); ?></strong> <input type="date" name="date_to" value="<?php echo esc_attr($year . '-12-31'); ?>"></label>
                            <span class="description"><?php esc_html_e('Leave empty for all dates.', 'arams-user-exporter'); ?></span>
                        </div>
                        <div class="aue-filter">
                            <strong><?php esc_html_e('Statuses', 'arams-user-exporter'); ?></strong>
                            <span class="description"><?php esc_html_e('Processing and Completed are the paid orders. None ticked = every status.', 'arams-user-exporter'); ?></span>
                            <div class="aue-roles">
                                <?php foreach (wc_get_order_statuses() as $status => $name) : $n = (int) wc_orders_count(substr($status, 3)); ?>
                                    <label class="<?php echo $n ? '' : 'aue-empty'; ?>"><input type="checkbox" name="statuses[]" value="<?php echo esc_attr($status); ?>" <?php checked(in_array($status, self::paid_statuses(), true)); ?>>
                                        <?php echo esc_html($name); ?> <span class="count">(<?php echo $n; ?>)</span></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="aue-filter">
                            <strong><?php esc_html_e('Customer types', 'arams-user-exporter'); ?></strong>
                            <span class="description"><?php esc_html_e('By the account\'s roles today. None ticked = all customers.', 'arams-user-exporter'); ?></span>
                            <div class="aue-roles">
                                <?php foreach ($types as $type => $name) : ?>
                                    <label><input type="checkbox" name="types[]" value="<?php echo esc_attr($type); ?>"> <?php echo esc_html($name); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <p><button type="button" class="button" id="aue-preview"><?php esc_html_e('Preview', 'arams-user-exporter'); ?></button>
                        <span id="aue-preview-count" class="aue-count"></span></p>
                    <div id="aue-preview-table"></div>
                </div>

                <div class="aue-card">
                    <h2><?php esc_html_e('2. Which fields', 'arams-user-exporter'); ?></h2>
                    <p class="description"><?php esc_html_e('One row per order. Columns appear in the order shown. Your choice is remembered for next time.', 'arams-user-exporter'); ?></p>
                    <?php AUE_Admin::field_groups(self::groups(), $chosen, ['tax_rates']); ?>
                </div>

                <p class="aue-submit">
                    <?php submit_button(__('Download CSV', 'arams-user-exporter'), 'primary', 'submit', false); ?>
                    <span class="description"><?php esc_html_e('The file holds personal data: store and share it carefully.', 'arams-user-exporter'); ?></span>
                </p>
            </form>
        </div>
        <?php
    }

    public static function preview(): void {
        check_ajax_referer('aue_preview', 'nonce');
        if (!current_user_can(self::capability())) wp_send_json_error(null, 403);

        $count = 0;
        $rows  = [];
        foreach (self::orders(wp_unslash($_POST)) as $order) {
            if (++$count <= 20) {
                $rows[] = ['link' => $order->get_edit_order_url(), 'cells' => [
                    '#' . $order->get_order_number(),
                    self::value($order, 'date_created'),
                    self::value($order, 'customer_name'),
                    self::value($order, 'status'),
                    html_entity_decode(wp_strip_all_tags(wc_price($order->get_total(), ['currency' => $order->get_currency()]))),
                ]];
            }
        }
        wp_send_json_success(['count' => $count, 'rows' => $rows]);
    }

    public static function export(): void {
        if (!current_user_can(self::capability())) wp_die(esc_html__('Sorry, you are not allowed to export orders.', 'arams-user-exporter'), 403);
        check_admin_referer('aue_export_orders');

        $request = wp_unslash($_POST);
        $fields  = self::clean_fields($request['fields'] ?? []);
        if (!$fields) {
            wp_safe_redirect(self::url(['error' => 'fields']));
            exit;
        }
        update_user_meta(get_current_user_id(), 'aue_order_fields', $fields);

        $labels = self::all();
        $rows   = (function () use ($request, $fields) {
            foreach (self::orders($request) as $order) {
                $row = [];
                foreach ($fields as $field) $row[] = self::value($order, $field);
                yield $row;
            }
        })();
        AUE_Exporter::send_csv(
            apply_filters('aue_orders_filename', 'orders-' . wp_date('Y-m-d-His') . '.csv'),
            array_map(function ($field) use ($labels) { return $labels[$field]; }, $fields),
            $rows
        );
        exit;
    }
}
