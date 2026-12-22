<?php
/**
 * Picks the users for an export (from the form's "Which users" choices) and streams the CSV.
 */
if (!defined('ABSPATH')) exit;

class AUE_Exporter {

    const BATCH = 500;

    /** Users ticked on the Users screen and sent here with the "Export to CSV" bulk action. */
    public static function selection_key(): string {
        return 'aue_selection_' . get_current_user_id();
    }

    public static function selection(): array {
        $ids = get_transient(self::selection_key());
        return is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
    }

    /**
     * @param array $request scope (all|filtered|selected), roles[], registered_from, registered_to, search, has_orders
     */
    private static function query_args(array $request): array {
        $args  = ['orderby' => 'ID', 'order' => 'ASC', 'number' => self::BATCH, 'count_total' => false];
        $scope = $request['scope'] ?? 'all';

        if ($scope === 'selected') {
            $args['include'] = self::selection() ?: [0];
        } elseif ($scope === 'filtered') {
            $roles = array_intersect(array_map('sanitize_key', (array) ($request['roles'] ?? [])), array_keys(wp_roles()->get_names()));
            if ($roles) $args['role__in'] = array_values($roles);

            $range = ['column' => 'user_registered', 'inclusive' => true];
            foreach (['after' => 'registered_from', 'before' => 'registered_to'] as $edge => $field) {
                $date = sanitize_text_field($request[$field] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $range[$edge] = $edge === 'before' ? $date . ' 23:59:59' : $date;
            }
            if (count($range) > 2) $args['date_query'] = [$range];

            $search = trim(sanitize_text_field($request['search'] ?? ''));
            if ($search !== '') {
                $args['search']         = '*' . $search . '*';
                $args['search_columns'] = ['user_login', 'user_email', 'user_nicename', 'display_name'];
            }
        }
        return apply_filters('aue_user_query_args', $args, $request);
    }

    /** Every matching user, fetched in batches so large sites don't run out of memory. */
    public static function users(array $request): Generator {
        $args       = self::query_args($request);
        $has_orders = ($request['scope'] ?? '') === 'filtered' && !empty($request['has_orders']) && AUE_Fields::has_woocommerce();
        $page       = 1;
        $batch = (int) ($args['number'] ?? 0);
        do {
            $args['paged'] = $page++;
            $users = (new WP_User_Query($args))->get_results();
            if (!$users) break;
            update_meta_cache('user', wp_list_pluck($users, 'ID'));
            foreach ($users as $user) {
                if ($has_orders && wc_get_customer_order_count($user->ID) < 1) continue;
                yield $user;
            }
        } while ($batch > 0 && empty($args['offset']) && count($users) === $batch);
    }

    /** Field keys from the form, kept only if they're real fields, in the order shown on screen. */
    public static function clean_fields($fields): array {
        $fields = array_map('sanitize_text_field', (array) $fields);
        return array_values(array_intersect(array_keys(AUE_Fields::all()), $fields));
    }

    public static function stream_csv(array $request, array $fields): void {
        $labels = AUE_Fields::all();
        $rows   = (function () use ($request, $fields) {
            foreach (self::users($request) as $user) {
                $row = [];
                foreach ($fields as $field) $row[] = AUE_Fields::value($user, $field);
                yield $row;
            }
        })();
        self::send_csv(
            apply_filters('aue_filename', 'users-' . wp_date('Y-m-d-His') . '.csv'),
            array_map(function ($field) use ($labels) { return $labels[$field]; }, $fields),
            $rows
        );
    }

    /** Sends a CSV download: Excel-friendly UTF-8, every cell escaped against formulas. */
    public static function send_csv(string $filename, array $headings, iterable $rows): void {
        if (function_exists('set_time_limit')) @set_time_limit(0);
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 byte order mark, so Excel shows accents correctly
        fputcsv($out, $headings, ",", "\"", "");
        foreach ($rows as $row) fputcsv($out, array_map([__CLASS__, 'cell'], $row), ",", "\"", "");
        fclose($out);
    }

    /**
     * Stops spreadsheet apps from running a cell as a formula (CSV injection). Numbers and phone numbers
     * ("+1 828 555 0100", "-12.50") can't hold a formula, so they pass through unchanged.
     */
    public static function cell(string $value): string {
        if ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false && !preg_match('/^[+-]?[\d\s().-]+$/', $value)) {
            return "'" . $value;
        }
        return $value;
    }
}
