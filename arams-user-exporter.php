<?php
/**
 * Plugin Name:       Aram's User Exporter
 * Plugin URI:        https://github.com/aramt/arams-user-exporter
 * Description:       Export WordPress / WooCommerce users and orders to CSV. Pick which users or orders (by role, date, status) and which fields (account, addresses, products, amounts, sales tax per rate, other user fields).
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            aramt
 * Author URI:        https://github.com/aramt
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       arams-user-exporter
 * Update URI:        https://github.com/aramt/arams-user-exporter
 * WC tested up to:   10.8
 */

if (!defined('ABSPATH')) exit;

define('AUE_VERSION', '1.1.0');
define('AUE_FILE', __FILE__);
define('AUE_DIR', plugin_dir_path(__FILE__));

require_once AUE_DIR . 'includes/class-aue-fields.php';
require_once AUE_DIR . 'includes/class-aue-exporter.php';
require_once AUE_DIR . 'includes/class-aue-admin.php';
require_once AUE_DIR . 'includes/class-aue-orders.php';
require_once AUE_DIR . 'includes/class-aue-updater.php';

AUE_Admin::init();
AUE_Orders::init();
AUE_Updater::init();

// Works with WooCommerce's order tables (HPOS): order stats go through WooCommerce's own functions.
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', AUE_FILE, true);
    }
});
