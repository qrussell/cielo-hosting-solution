<?php
/**
 * PHPUnit bootstrap. No WordPress install is needed: tests/stubs/ holds small
 * stand-ins for the WordPress functions and the SkyHS WHM API class the
 * plugin uses, and the plugin's classes are loaded on top of them.
 *
 * SKYHS_DIR (environment) points the SkyHS tests at another SkyHS copy, such
 * as the latest release, instead of tests/fixtures/skyhs-1.0.8.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

define( 'CIELO_TEST_ROOT', dirname( __DIR__ ) );

$cielo_test_tmp = sys_get_temp_dir() . '/cielo-tests-' . getmypid();
define( 'CIELO_TEST_TMP', $cielo_test_tmp );
define( 'ABSPATH', $cielo_test_tmp . '/wordpress/' );
define( 'WP_PLUGIN_DIR', $cielo_test_tmp . '/plugins' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$cielo_skyhs = getenv( 'SKYHS_DIR' );
define( 'CIELO_TEST_SKYHS', $cielo_skyhs ? rtrim( $cielo_skyhs, '/' ) : CIELO_TEST_ROOT . '/tests/fixtures/skyhs-1.0.8' );

register_shutdown_function(
	function () {
		if ( is_dir( CIELO_TEST_TMP ) ) {
			exec( 'rm -rf ' . escapeshellarg( CIELO_TEST_TMP ) );
		}
	}
);

require __DIR__ . '/stubs/wordpress.php';
require __DIR__ . '/stubs/skyhs.php';

foreach ( array( 'settings', 'access', 'external-cpanel', 'whm', 'cpanel-client', 'skyhs-patcher' ) as $cielo_class ) {
	require_once CIELO_TEST_ROOT . '/includes/class-cielohs-' . $cielo_class . '.php';
}

// The hook level the add-on expects, read from the main plugin file (which
// cannot be loaded here: it boots the update checker).
preg_match( "/define\(\s*'CIELOHS_SKYHS_HOOKS',\s*(\d+)\s*\)/", (string) file_get_contents( CIELO_TEST_ROOT . '/cielo-hosting-solution.php' ), $cielo_m );
define( 'CIELOHS_SKYHS_HOOKS_EXPECTED', isset( $cielo_m[1] ) ? (int) $cielo_m[1] : -1 );
