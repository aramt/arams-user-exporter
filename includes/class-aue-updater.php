<?php
/**
 * Updates from GitHub releases.
 *
 * The plugin header's "Update URI" points at GitHub, so WordPress asks this class (through the
 * update_plugins_github.com filter) instead of WordPress.org. When the latest release's tag
 * (e.g. v1.0.2) is newer than the installed version, Plugins shows "update available" and the
 * one-click update installs the release's arams-user-exporter.zip.
 *
 * To ship an update: bump the version in the plugin header and AUE_VERSION, push, then publish a
 * GitHub release tagged vX.Y.Z with arams-user-exporter.zip attached (folder arams-user-exporter/ inside).
 */
if (!defined('ABSPATH')) exit;

class AUE_Updater {

    const REPO  = 'aramt/arams-user-exporter';
    const SLUG  = 'arams-user-exporter';
    const ASSET = 'arams-user-exporter.zip';
    const CACHE = 'aue_github_release';

    public static function init(): void {
        add_filter('update_plugins_github.com', [__CLASS__, 'check'], 10, 3);
        add_filter('plugins_api', [__CLASS__, 'details'], 20, 3);
        add_action('upgrader_process_complete', function () { delete_site_transient(self::CACHE); });
    }

    /** The latest release (version, zip URL, notes), cached for 6 hours; "Check again" on Updates skips the cache. */
    private static function release(): ?array {
        $force  = is_admin() && isset($_GET['force-check']);
        $cached = $force ? false : get_site_transient(self::CACHE);
        if (is_array($cached)) return $cached['version'] ? $cached : null;

        $response = wp_remote_get('https://api.github.com/repos/' . self::REPO . '/releases/latest', [
            'timeout' => 10,
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => self::SLUG . '/' . AUE_VERSION],
        ]);
        $release = ['version' => ''];
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            foreach ((array) ($data['assets'] ?? []) as $asset) {
                if (($asset['name'] ?? '') === self::ASSET && empty($data['draft']) && empty($data['prerelease'])) {
                    $release = [
                        'version'   => ltrim((string) $data['tag_name'], 'vV'),
                        'package'   => (string) $asset['browser_download_url'],
                        'notes'     => (string) ($data['body'] ?? ''),
                        'published' => (string) ($data['published_at'] ?? ''),
                    ];
                    break;
                }
            }
        }
        // A failed lookup is remembered for an hour so a GitHub outage doesn't slow every admin page.
        set_site_transient(self::CACHE, $release, $release['version'] ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
        return $release['version'] ? $release : null;
    }

    /** @param array|false $update */
    public static function check($update, array $plugin_data, string $plugin_file) {
        if ($plugin_file !== plugin_basename(AUE_FILE)) return $update;
        $release = self::release();
        if (!$release) return $update;
        return [
            'id'           => 'github.com/' . self::REPO,
            'slug'         => self::SLUG,
            'version'      => $release['version'],
            'url'          => 'https://github.com/' . self::REPO,
            'package'      => $release['package'],
            'requires_php' => '7.4',
        ];
    }

    /** The "View details" popup on the Plugins screen. */
    public static function details($result, string $action, $args) {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== self::SLUG) return $result;
        $release = self::release();
        return (object) [
            'name'          => "Aram's User Exporter",
            'slug'          => self::SLUG,
            'version'       => $release['version'] ?? AUE_VERSION,
            'author'        => '<a href="https://github.com/aramt">aramt</a>',
            'homepage'      => 'https://github.com/' . self::REPO,
            'requires'      => '6.0',
            'requires_php'  => '7.4',
            'last_updated'  => $release['published'] ?? '',
            'download_link' => $release['package'] ?? '',
            'sections'      => [
                'description' => esc_html__('Export WordPress / WooCommerce users to CSV: pick which users and which fields.', 'arams-user-exporter'),
                'changelog'   => $release ? wpautop(esc_html($release['notes'])) : '',
            ],
        ];
    }
}
