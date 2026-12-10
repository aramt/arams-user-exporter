<?php
/**
 * The fields that can be exported, grouped, and how to read each one for a user.
 */
if (!defined('ABSPATH')) exit;

class AUE_Fields {

    const META_PREFIX = 'meta:';

    /** @return array<string, array{label: string, fields: array<string, string>}> */
    public static function groups(): array {
        $groups = [
            'account' => ['label' => __('Account', 'arams-user-exporter'), 'fields' => [
                'ID'              => __('User ID', 'arams-user-exporter'),
                'user_login'      => __('Username', 'arams-user-exporter'),
                'user_email'      => __('Email', 'arams-user-exporter'),
                'first_name'      => __('First name', 'arams-user-exporter'),
                'last_name'       => __('Last name', 'arams-user-exporter'),
                'display_name'    => __('Display name', 'arams-user-exporter'),
                'nickname'        => __('Nickname', 'arams-user-exporter'),
                'roles'           => __('Roles', 'arams-user-exporter'),
                'user_registered' => __('Registered', 'arams-user-exporter'),
                'user_url'        => __('Website', 'arams-user-exporter'),
            ]],
        ];

        if (self::has_woocommerce()) {
            $address = [
                'first_name' => __('first name', 'arams-user-exporter'),
                'last_name'  => __('last name', 'arams-user-exporter'),
                'company'    => __('company', 'arams-user-exporter'),
                'address_1'  => __('address 1', 'arams-user-exporter'),
                'address_2'  => __('address 2', 'arams-user-exporter'),
                'city'       => __('city', 'arams-user-exporter'),
                'state'      => __('state', 'arams-user-exporter'),
                'postcode'   => __('postcode', 'arams-user-exporter'),
                'country'    => __('country', 'arams-user-exporter'),
                'phone'      => __('phone', 'arams-user-exporter'),
            ];
            foreach (['billing' => __('Billing', 'arams-user-exporter'), 'shipping' => __('Shipping', 'arams-user-exporter')] as $type => $label) {
                $fields = [];
                foreach ($address as $key => $part) $fields[$type . '_' . $key] = $label . ' ' . $part;
                if ($type === 'billing') $fields['billing_email'] = $label . ' ' . __('email', 'arams-user-exporter');
                $groups[$type] = ['label' => $label, 'fields' => $fields];
            }
            $groups['orders'] = ['label' => __('Orders', 'arams-user-exporter'), 'fields' => [
                'order_count'     => __('Order count', 'arams-user-exporter'),
                'total_spent'     => __('Total spent', 'arams-user-exporter'),
                'last_order_date' => __('Last order date', 'arams-user-exporter'),
            ]];
        }

        $meta = [];
        foreach (self::other_meta_keys() as $key) $meta[self::META_PREFIX . $key] = $key;
        if ($meta) $groups['meta'] = ['label' => __('Other user fields', 'arams-user-exporter'), 'fields' => $meta];

        return apply_filters('aue_field_groups', $groups);
    }

    /** Every exportable field key => column heading. */
    public static function all(): array {
        $all = [];
        foreach (self::groups() as $group) $all += $group['fields'];
        return $all;
    }

    public static function defaults(): array {
        $defaults = ['user_email', 'first_name', 'last_name', 'roles', 'user_registered'];
        if (self::has_woocommerce()) {
            $defaults = array_merge($defaults, ['billing_company', 'billing_phone', 'billing_address_1', 'billing_address_2',
                'billing_city', 'billing_state', 'billing_postcode', 'billing_country', 'order_count', 'total_spent']);
        }
        return $defaults;
    }

    public static function has_woocommerce(): bool {
        return class_exists('WooCommerce');
    }

    /**
     * User meta keys not covered by the groups above, minus WordPress/plugin internals and anything that
     * looks like a secret (passwords, tokens, keys, sessions, carts, screen settings).
     */
    public static function other_meta_keys(): array {
        global $wpdb;
        $keys = $wpdb->get_col("SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key NOT LIKE '\\_%' ORDER BY meta_key LIMIT 1000");
        $covered = ['first_name', 'last_name', 'nickname', 'description'];
        $hidden = '/(^' . preg_quote($wpdb->base_prefix, '/') . '|^billing_|^shipping_|capabilities|user_level|session|token|secret|pass(word|wd)?\b|api_?key|private|nonce|'
            . 'persistent_cart|user-settings|dashboard_|closedpostboxes|metaboxhidden|meta-box-order|manageedit|screen_layout|_per_page$|'
            . 'rich_editing|syntax_highlighting|comment_shortcuts|admin_color|use_ssl|show_admin_bar|^locale$|dismissed|community-events|'
            . 'nav_menu|default_password_nag|enable_custom_fields|wc_last_active|^aue_|'
            . 'notice|_panel$|^manage|dash_widget|feedback|_tour|user_settings|_state$|infinite_scrolling|_analysis_disable|'
            . '^ac_|^ast-|^fl_|^frm_|^tlwp_|^wpforms_|^awdr_|elementor)/i';
        $keys = array_filter($keys, function ($key) use ($covered, $hidden) {
            return !in_array($key, $covered, true) && !preg_match($hidden, $key);
        });
        return array_values(apply_filters('aue_other_meta_keys', $keys));
    }

    /** The value of one field for one user, as a string for the CSV. */
    public static function value(WP_User $user, string $field): string {
        return (string) apply_filters('aue_field_value', self::raw_value($user, $field), $user, $field);
    }

    private static function raw_value(WP_User $user, string $field): string {
        switch ($field) {
            case 'ID':
                return (string) $user->ID;
            case 'user_login':
            case 'user_email':
            case 'display_name':
            case 'user_url':
                return (string) $user->$field;
            case 'user_registered':
                return $user->user_registered ? get_date_from_gmt($user->user_registered, 'Y-m-d H:i:s') : '';
            case 'roles':
                $names = wp_roles()->get_names();
                return implode(', ', array_map(function ($role) use ($names) {
                    return isset($names[$role]) ? translate_user_role($names[$role]) : $role;
                }, (array) $user->roles));
            case 'order_count':
                return self::has_woocommerce() ? (string) wc_get_customer_order_count($user->ID) : '';
            case 'total_spent':
                return self::has_woocommerce() ? wc_format_decimal(wc_get_customer_total_spent($user->ID), wc_get_price_decimals()) : '';
            case 'last_order_date':
                $order = self::has_woocommerce() ? wc_get_customer_last_order($user->ID) : null;
                return $order && $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : '';
        }

        $key = strpos($field, self::META_PREFIX) === 0 ? substr($field, strlen(self::META_PREFIX)) : $field;
        $value = get_user_meta($user->ID, $key, true);
        return is_array($value) || is_object($value) ? (string) wp_json_encode($value) : (string) $value;
    }
}
