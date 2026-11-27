<?php
/**
 * Plugin Name:       Form Submissions Transfer for Bricks
 * Description:       Export and import saved Bricks form entries between WordPress sites, with form mapping and import options.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Olive Studio
 * Author URI:        https://www.olivestudio.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       form-submissions-transfer-for-bricks
 * Domain Path:       /languages
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

define( 'OBFST_VERSION', '1.0.0' );
define( 'OBFST_PLUGIN_FILE', __FILE__ );
define( 'OBFST_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OBFST_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OBFST_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'OBFST_TABLE_NAME', 'bricks_form_submissions' );
define( 'OBFST_MIN_BRICKS_VERSION', '1.9.2' );
define( 'OBFST_MAX_PACKAGE_BYTES', 10485760 ); // 10 MB soft cap.

require_once OBFST_PLUGIN_DIR . 'includes/class-obfst-autoloader.php';

OBFST_Autoloader::register();

/**
 * Returns the main plugin instance.
 *
 * @return OBFST_Plugin
 */
function obfst() {
	return OBFST_Plugin::instance();
}

obfst();
