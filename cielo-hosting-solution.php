<?php
/**
 * Plugin Name: Cielo Hosting Solution
 * Plugin URI: https://github.com/qrussell/cielo-hosting-solution
 * Description: Add-on for SkyHS: manage several WordPress sites per cPanel account, connect external cPanel accounts, a WordPress fleet view for admins, and PayPal-friendly hosting checkout.
 * Version: 2.0.6
 * Author: cielocloud plugins
 * Author URI: https://cielohs.cielocloud.org
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cielo-hosting-solution
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: skyhs-hosting-solution
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

define( 'CIELOHS_VERSION', '2.0.6' );
define( 'CIELOHS_FILE', __FILE__ );
define( 'CIELOHS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CIELOHS_URL', plugin_dir_url( __FILE__ ) );

/** Oldest SkyHS release this add-on is built and tested against. */
define( 'CIELOHS_MIN_SKYHS', '1.0.8' );

/** Hook set (SKYHSHOSO_CIELO_HOOKS on the patched SkyHS) this add-on expects. */
define( 'CIELOHS_SKYHS_HOOKS', 2 );

require_once CIELOHS_DIR . 'includes/class-cielohs-plugin.php';

// Updates come from this plugin's GitHub releases (the zip asset), not wordpress.org.
if ( file_exists( CIELOHS_DIR . 'plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once CIELOHS_DIR . 'plugin-update-checker/plugin-update-checker.php';
	$cielohs_update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/qrussell/cielo-hosting-solution/',
		__FILE__,
		'cielo-hosting-solution'
	);
	$cielohs_update_checker->setBranch( 'main' );
	$cielohs_update_checker->getVcsApi()->enableReleaseAssets( '/cielo-hosting-solution\.zip$/' );
}

add_action( 'plugins_loaded', array( 'Cielo_HS_Plugin', 'boot' ), 20 );

/**
 * On activation, add the Cielo hooks to the installed SkyHS when it is a
 * version Cielo knows how to patch (see Cielo_HS_SkyHS_Patcher).
 */
function cielohs_activate() {
	if ( ! defined( 'SKYHSHOSO_VERSION' ) ) {
		return;
	}
	require_once CIELOHS_DIR . 'includes/class-cielohs-skyhs-patcher.php';
	Cielo_HS_SkyHS_Patcher::on_activate();
}
register_activation_hook( __FILE__, 'cielohs_activate' );
