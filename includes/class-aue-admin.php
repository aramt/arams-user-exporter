<?php
/**
 * Users → Export to CSV screen, the "Export to CSV" bulk action, the preview and the download.
 */
if (!defined('ABSPATH')) exit;

class AUE_Admin {

    const PAGE = 'arams-user-exporter';

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_aue_export', [__CLASS__, 'export']);
        add_action('wp_ajax_aue_preview', [__CLASS__, 'preview']);
        add_filter('bulk_actions-users', [__CLASS__, 'bulk_action']);
        add_filter('handle_bulk_actions-users', [__CLASS__, 'handle_bulk_action'], 10, 3);
        add_filter('plugin_action_links_' . plugin_basename(AUE_FILE), [__CLASS__, 'action_link']);
    }

    public static function capability(): string {
        return apply_filters('aue_capability', 'list_users');
    }

    private static function url(array $args = []): string {
        return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url('users.php'));
    }

    public static function menu(): void {
        add_users_page(__('Export users', 'arams-user-exporter'), __('Export to CSV', 'arams-user-exporter'), self::capability(), self::PAGE, [__CLASS__, 'page']);
    }

    public static function action_link(array $links): array {
        if (AUE_Fields::has_woocommerce()) array_unshift($links, '<a href="' . esc_url(AUE_Orders::url()) . '">' . esc_html__('Export orders', 'arams-user-exporter') . '</a>');
        array_unshift($links, '<a href="' . esc_url(self::url()) . '">' . esc_html__('Export users', 'arams-user-exporter') . '</a>');
        return $links;
    }

    public static function assets(string $hook): void {
        $orders = $hook === 'woocommerce_page_' . AUE_Orders::PAGE;
        if ($hook !== 'users_page_' . self::PAGE && !$orders) return;
        $url = plugin_dir_url(AUE_FILE) . 'assets/';
        wp_enqueue_style('aue-admin', $url . 'admin.css', [], AUE_VERSION);
        wp_enqueue_script('aue-admin', $url . 'admin.js', [], AUE_VERSION, true);
        wp_localize_script('aue-admin', 'aueAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('aue_preview'),
            'action'  => $orders ? 'aue_preview_orders' : 'aue_preview',
            'i18n'    => [
                'loading'  => __('Counting…', 'arams-user-exporter'),
                'matches'  => $orders ? __('%d orders match.', 'arams-user-exporter') : __('%d users match.', 'arams-user-exporter'),
                'showing'  => __('First %d shown.', 'arams-user-exporter'),
                'noFields' => __('Tick at least one field to export.', 'arams-user-exporter'),
                'failed'   => __('Preview failed. Please reload the page and try again.', 'arams-user-exporter'),
            ],
        ]);
    }

    public static function bulk_action(array $actions): array {
        if (current_user_can(self::capability())) $actions['aue_export'] = __('Export to CSV', 'arams-user-exporter');
        return $actions;
    }

    public static function handle_bulk_action(string $redirect, string $action, array $user_ids): string {
        if ($action !== 'aue_export' || !current_user_can(self::capability())) return $redirect;
        set_transient(AUE_Exporter::selection_key(), array_map('intval', $user_ids), DAY_IN_SECONDS);
        return self::url(['scope' => 'selected']);
    }

    public static function page(): void {
        if (!current_user_can(self::capability())) wp_die(esc_html__('Sorry, you are not allowed to export users.', 'arams-user-exporter'));

        if (isset($_GET['clear_selection'])) {
            check_admin_referer('aue_clear');
            delete_transient(AUE_Exporter::selection_key());
        }
        $selection = AUE_Exporter::selection();
        $scope     = $selection && sanitize_key($_GET['scope'] ?? 'selected') === 'selected' ? 'selected' : 'filtered';

        $saved  = get_user_meta(get_current_user_id(), 'aue_fields', true);
        $chosen = is_array($saved) && $saved ? $saved : AUE_Fields::defaults();
        $counts = count_users()['avail_roles'] ?? [];
        $roles  = array_map('translate_user_role', wp_roles()->get_names());
        asort($roles, SORT_NATURAL | SORT_FLAG_CASE);
        ?>
        <div class="wrap aue">
            <h1><?php esc_html_e('Export users to CSV', 'arams-user-exporter'); ?></h1>

            <?php if (isset($_GET['error']) && $_GET['error'] === 'fields') : ?>
                <div class="notice notice-error"><p><?php esc_html_e('Tick at least one field to export.', 'arams-user-exporter'); ?></p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="aue-form">
                <input type="hidden" name="action" value="aue_export">
                <?php wp_nonce_field('aue_export'); ?>

                <div class="aue-card">
                    <h2><?php esc_html_e('1. Which users', 'arams-user-exporter'); ?></h2>
                    <?php if ($selection) : ?>
                        <p class="aue-scopes">
                            <label><input type="radio" name="scope" value="filtered" <?php checked($scope, 'filtered'); ?>> <?php esc_html_e('By user type and the filters below', 'arams-user-exporter'); ?></label>
                            <label><input type="radio" name="scope" value="selected" <?php checked($scope, 'selected'); ?>>
                                <?php echo esc_html(sprintf(_n('The %d user ticked on the Users screen', 'The %d users ticked on the Users screen', count($selection), 'arams-user-exporter'), count($selection))); ?></label>
                            <a href="<?php echo esc_url(wp_nonce_url(self::url(['clear_selection' => 1]), 'aue_clear')); ?>"><?php esc_html_e('Clear', 'arams-user-exporter'); ?></a>
                        </p>
                    <?php else : ?>
                        <input type="hidden" name="scope" value="filtered">
                    <?php endif; ?>

                    <div class="aue-filters">
                        <div class="aue-filter">
                            <strong><?php esc_html_e('User types', 'arams-user-exporter'); ?></strong>
                            <span class="description"><?php esc_html_e('Tick the types to include. None ticked = all users.', 'arams-user-exporter'); ?></span>
                            <div class="aue-roles">
                                <?php foreach ($roles as $role => $name) : $n = (int) ($counts[$role] ?? 0); ?>
                                    <label class="<?php echo $n ? '' : 'aue-empty'; ?>"><input type="checkbox" name="roles[]" value="<?php echo esc_attr($role); ?>">
                                        <?php echo esc_html($name); ?> <span class="count">(<?php echo $n; ?>)</span></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="aue-filter aue-inline">
                            <label><strong><?php esc_html_e('Registered from', 'arams-user-exporter'); ?></strong> <input type="date" name="registered_from"></label>
                            <label><strong><?php esc_html_e('to', 'arams-user-exporter'); ?></strong> <input type="date" name="registered_to"></label>
                            <label><strong><?php esc_html_e('Name or email contains', 'arams-user-exporter'); ?></strong> <input type="search" name="search"></label>
                        </div>
                        <?php if (AUE_Fields::has_woocommerce()) : ?>
                            <div class="aue-filter">
                                <label><input type="checkbox" name="has_orders" value="1"> <?php esc_html_e('Only users who have placed at least one order', 'arams-user-exporter'); ?></label>
                            </div>
                        <?php endif; ?>
                        <?php if (!$selection) : ?>
                            <p class="description"><?php printf(
                                /* translators: %s: link to the Users screen */
                                esc_html__('To pick users one by one, tick them on the %s screen and choose "Export to CSV" from Bulk actions.', 'arams-user-exporter'),
                                '<a href="' . esc_url(admin_url('users.php')) . '">' . esc_html__('Users', 'arams-user-exporter') . '</a>'
                            ); ?></p>
                        <?php endif; ?>
                    </div>

                    <p><button type="button" class="button" id="aue-preview"><?php esc_html_e('Preview', 'arams-user-exporter'); ?></button>
                        <span id="aue-preview-count" class="aue-count"></span></p>
                    <div id="aue-preview-table"></div>
                </div>

                <div class="aue-card">
                    <h2><?php esc_html_e('2. Which fields', 'arams-user-exporter'); ?></h2>
                    <p class="description"><?php esc_html_e('Columns appear in the order shown. Your choice is remembered for next time.', 'arams-user-exporter'); ?></p>
                    <?php self::field_groups(AUE_Fields::groups(), $chosen, ['meta']); ?>
                </div>

                <p class="aue-submit">
                    <?php submit_button(__('Download CSV', 'arams-user-exporter'), 'primary', 'submit', false); ?>
                    <span class="description"><?php esc_html_e('The file holds personal data: store and share it carefully.', 'arams-user-exporter'); ?></span>
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * The "Which fields" tick-boxes, one fieldset per group with All / None links.
     * @param string[] $scroll groups with a long list, shown in a scrolling box
     */
    public static function field_groups(array $groups, array $chosen, array $scroll = []): void {
        foreach ($groups as $key => $group) : ?>
            <fieldset class="aue-group">
                <legend><?php echo esc_html($group['label']); ?>
                    <a href="#" data-aue-toggle="all"><?php esc_html_e('All', 'arams-user-exporter'); ?></a>
                    <a href="#" data-aue-toggle="none"><?php esc_html_e('None', 'arams-user-exporter'); ?></a></legend>
                <?php if (!empty($group['note'])) : ?><p class="description aue-note"><?php echo esc_html($group['note']); ?></p><?php endif; ?>
                <div class="aue-fields <?php echo in_array($key, $scroll, true) ? 'aue-fields--meta' : ''; ?>">
                    <?php foreach ($group['fields'] as $field => $label) : ?>
                        <label><input type="checkbox" name="fields[]" value="<?php echo esc_attr($field); ?>" <?php checked(in_array($field, $chosen, true)); ?>> <?php echo esc_html($label); ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach;
    }

    public static function preview(): void {
        check_ajax_referer('aue_preview', 'nonce');
        if (!current_user_can(self::capability())) wp_send_json_error(null, 403);

        $request = wp_unslash($_POST);
        $count = 0;
        $rows  = [];
        foreach (AUE_Exporter::users($request) as $user) {
            if (++$count <= 20) {
                $rows[] = ['link' => get_edit_user_link($user->ID), 'cells' => [
                    trim($user->first_name . ' ' . $user->last_name) ?: $user->display_name,
                    $user->user_email,
                    AUE_Fields::value($user, 'roles'),
                ]];
            }
        }
        wp_send_json_success(['count' => $count, 'rows' => $rows]);
    }

    public static function export(): void {
        if (!current_user_can(self::capability())) wp_die(esc_html__('Sorry, you are not allowed to export users.', 'arams-user-exporter'), 403);
        check_admin_referer('aue_export');

        $request = wp_unslash($_POST);
        $fields  = AUE_Exporter::clean_fields($request['fields'] ?? []);
        if (!$fields) {
            wp_safe_redirect(self::url(['error' => 'fields', 'scope' => sanitize_key($request['scope'] ?? 'all')]));
            exit;
        }
        update_user_meta(get_current_user_id(), 'aue_fields', $fields);
        AUE_Exporter::stream_csv($request, $fields);
        exit;
    }
}
