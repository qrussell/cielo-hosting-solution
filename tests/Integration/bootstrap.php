<?php
/**
 * Bootstrap for the integration tests: a real WordPress (the official test
 * suite from wp-phpunit/wp-phpunit) with WooCommerce, SkyHS and Cielo loaded
 * as active plugins, the way a live site runs them.
 *
 * Before SkyHS loads, Cielo's patcher adds its hooks to the installed (stock)
 * SkyHS, as Cielo's activation does. bin/install-test-plugins.sh puts a fresh
 * stock copy in place before each run.
 *
 * CIELO_TEST_THEME=Divi runs everything with that theme active (the
 * integration-divi CI job installs Divi 4 or Divi 5 from the private
 * lab/wp-test-fixtures project).
 *
 * @package Cielo_Hosting_Solution
 */

$cielo_root = dirname( __DIR__, 2 );

if ( ! file_exists( $cielo_root . '/vendor/wp-phpunit/wp-phpunit/includes/functions.php' ) ) {
	fwrite( STDERR, "The WordPress test suite is missing. Run composer install first.\n" );
	exit( 1 );
}
$cielo_plugins = $cielo_root . '/vendor/johnpbloch/wordpress-core/wp-content/plugins';
foreach ( array( 'woocommerce/woocommerce.php', 'skyhs-hosting-solution/skyhs-hosting-solution.php' ) as $cielo_plugin ) {
	if ( ! file_exists( $cielo_plugins . '/' . $cielo_plugin ) ) {
		fwrite( STDERR, "$cielo_plugin is missing from the test WordPress. Run bin/install-test-plugins.sh first.\n" );
		exit( 1 );
	}
}

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $cielo_root . '/vendor/yoast/phpunit-polyfills' );

require_once $cielo_root . '/vendor/wp-phpunit/wp-phpunit/includes/functions.php';

$cielo_theme = getenv( 'CIELO_TEST_THEME' );
if ( $cielo_theme ) {
	$cielo_use_theme = static function () use ( $cielo_theme ) {
		return $cielo_theme;
	};
	tests_add_filter( 'pre_option_template', $cielo_use_theme );
	tests_add_filter( 'pre_option_stylesheet', $cielo_use_theme );
}

// SkyHS and WooCommerce look at active_plugins to see what is active.
tests_add_filter(
	'pre_option_active_plugins',
	static function () {
		return array( 'woocommerce/woocommerce.php', 'skyhs-hosting-solution/skyhs-hosting-solution.php', 'cielo-hosting-solution/cielo-hosting-solution.php' );
	}
);

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $cielo_root ) {
		require WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';

		// What Cielo's activation does on a live site: patch the stock SkyHS
		// files, so SkyHS loads with the Cielo hooks.
		require_once $cielo_root . '/includes/class-cielohs-skyhs-patcher.php';
		$GLOBALS['cielo_test_patch_result'] = Cielo_HS_SkyHS_Patcher::apply();

		require WP_PLUGIN_DIR . '/skyhs-hosting-solution/skyhs-hosting-solution.php';
		require $cielo_root . '/cielo-hosting-solution.php';
	}
);

// Database tables, roles and options, as the plugins' activation makes them.
tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_roles();
		skyhshoso_hosting_solution_activate();
		// SkyHS makes its cPanel cache table on admin_init rather than on activation.
		if ( class_exists( 'SkyHSHOSO_CPanel_Sync' ) ) {
			SkyHSHOSO_CPanel_Sync::instance()->maybe_create_table();
		}
	}
);

require $cielo_root . '/vendor/wp-phpunit/wp-phpunit/includes/bootstrap.php';

require_once __DIR__ . '/class-cielo-testcase.php';
