<?php
use PHPUnit\Framework\TestCase;

/**
 * What Cielo uses from SkyHS without a guard: classes, methods, hooks, post
 * types and meta keys. If a SkyHS release renames one, Cielo breaks on live
 * sites without any PHP error at load time, so these read the SkyHS source
 * (tests/fixtures/skyhs-1.0.8, or SKYHS_DIR) and check each one is there.
 */
final class SkyHSContractTest extends TestCase {

	/** @var array<string,array<string,array{static:bool,params:int}>>|null */
	private static $classes = null;

	/** @var string|null */
	private static $source = null;

	/** Class => method => fewest parameters Cielo passes. */
	const METHODS = array(
		'SkyHSHOSO_WHM_API'            => array(
			'__construct'             => 3,
			'call'                    => 2,
			'cpanel_uapi_call_v3_raw' => 4,
			'cpanel_api_v2_raw'       => 4,
			'get_last_error'          => 0,
			'clear_stats_cache'       => 1,
		),
		'SkyHSHOSO_Logger'             => array( 'error' => 2 ),
		'SkyHSHOSO_Settings'           => array( 'is_test_mode' => 0 ),
		'SkyHSHOSO_WP_Site_Manager'    => array(
			'instance'        => 0,
			'enqueue_scripts' => 1,
			'render_page'     => 0,
		),
		'SkyHSHOSO_Subscription_Admin' => array(
			'instance'        => 0,
			'enqueue_scripts' => 1,
		),
		'SkyHSHOSO_Crypto'             => array(
			'encrypt' => 1,
			'decrypt' => 1,
		),
	);

	const STATIC_METHODS = array( 'clear_stats_cache', 'error', 'is_test_mode', 'instance', 'encrypt', 'decrypt' );

	/** Stock SkyHS hooks Cielo listens to. */
	const HOOKS = array( 'skyhshoso_settings_tabs', 'skyhshoso_settings_tab_', 'skyhshoso_subscription_created', 'skyhshoso_subscription_status_updated' );

	/** Post types and meta keys Cielo reads. */
	const KEYS = array(
		'skyhshoso_hosting',
		'skyhshoso_server',
		'skyhshoso_hosting_username',
		'skyhshoso_hosting_domain',
		'skyhshoso_server_id',
		'skyhshoso_invited_by',
		'_skyhshoso_whm_host',
		'_skyhshoso_whm_user_id',
		'_skyhshoso_whm_token',
		'_skyhshoso_server_ip',
		'_skyhshoso_hosting_temp_password',
		'skyhshoso_settings_group',
	);

	public static function setUpBeforeClass(): void {
		self::$classes = array();
		self::$source  = '';
		$it            = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( CIELO_TEST_SKYHS, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$code          = (string) file_get_contents( $file->getPathname() );
			self::$source .= $code . "\n";
			self::index_classes( $code );
		}
	}

	public function test_skyhs_has_the_classes_and_methods_cielo_calls(): void {
		foreach ( self::METHODS as $class => $methods ) {
			$this->assertArrayHasKey( $class, self::$classes, "SkyHS has no class $class" );
			foreach ( $methods as $method => $args ) {
				$this->assertArrayHasKey( $method, self::$classes[ $class ], "SkyHS has no $class::$method()" );
				$found = self::$classes[ $class ][ $method ];
				$this->assertGreaterThanOrEqual( $args, $found['params'], "$class::$method() takes fewer parameters than Cielo passes" );
				if ( in_array( $method, self::STATIC_METHODS, true ) ) {
					$this->assertTrue( $found['static'], "$class::$method() is no longer static" );
				}
			}
		}
	}

	public function test_the_test_stand_in_matches_the_real_whm_api(): void {
		$fake = new ReflectionClass( 'SkyHSHOSO_WHM_API' );
		foreach ( self::$classes['SkyHSHOSO_WHM_API'] as $method => $info ) {
			if ( ! $fake->hasMethod( $method ) || 'clear_stats_cache' === $method ) {
				continue;
			}
			$this->assertSame( $info['params'], $fake->getMethod( $method )->getNumberOfParameters(), "tests/stubs/skyhs.php $method() should take the same parameters as SkyHS" );
		}
	}

	public function test_skyhs_still_fires_the_hooks_cielo_listens_to(): void {
		foreach ( self::HOOKS as $hook ) {
			$this->assertMatchesRegularExpression( '/(do_action|apply_filters)\(\s*[\'"]' . preg_quote( $hook, '/' ) . '/', self::$source, "SkyHS no longer fires $hook" );
		}
	}

	public function test_skyhs_still_uses_the_post_types_and_meta_keys_cielo_reads(): void {
		foreach ( self::KEYS as $key ) {
			$this->assertMatchesRegularExpression( '/[\'"]' . preg_quote( $key, '/' ) . '[\'"]/', self::$source, "SkyHS no longer uses '$key'" );
		}
	}

	public function test_skyhs_declares_its_version_constant(): void {
		$this->assertMatchesRegularExpression( "/define\(\s*'SKYHSHOSO_VERSION',\s*'[0-9.]+'\s*\)/", self::$source );
		$this->assertMatchesRegularExpression( "/define\(\s*'SKYHSHOSO_PLUGIN_DIR'/", self::$source );
	}

	/** Records class => method => {static, params} without loading the code. */
	private static function index_classes( string $code ): void {
		$tokens = token_get_all( $code );
		$class  = null;
		$depth  = 0;
		$class_depth = -1;
		$count  = count( $tokens );
		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			if ( '{' === $t || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
				++$depth;
				continue;
			}
			if ( '}' === $t ) {
				--$depth;
				if ( $depth === $class_depth ) {
					$class       = null;
					$class_depth = -1;
				}
				continue;
			}
			if ( ! is_array( $t ) ) {
				continue;
			}
			if ( T_CLASS === $t[0] && null === $class ) {
				$name = self::next_string( $tokens, $i );
				if ( null !== $name ) {
					$class                   = $name;
					$class_depth             = $depth;
					self::$classes[ $class ] = isset( self::$classes[ $class ] ) ? self::$classes[ $class ] : array();
				}
				continue;
			}
			if ( T_FUNCTION === $t[0] && null !== $class && $depth === $class_depth + 1 ) {
				$name = self::next_string( $tokens, $i );
				if ( null === $name ) {
					continue;
				}
				$static = false;
				for ( $j = $i - 1; $j >= 0 && ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_STATIC, T_PUBLIC, T_PRIVATE, T_PROTECTED, T_FINAL, T_ABSTRACT, T_WHITESPACE ), true ) ); $j-- ) {
					$static = $static || T_STATIC === $tokens[ $j ][0];
				}
				$params = 0;
				$paren  = 0;
				for ( $j = $i + 1; $j < $count; $j++ ) {
					if ( '(' === $tokens[ $j ] ) {
						++$paren;
					} elseif ( ')' === $tokens[ $j ] ) {
						if ( 0 === --$paren ) {
							break;
						}
					} elseif ( 1 === $paren && is_array( $tokens[ $j ] ) && T_VARIABLE === $tokens[ $j ][0] ) {
						++$params;
					}
				}
				self::$classes[ $class ][ $name ] = array(
					'static' => $static,
					'params' => $params,
				);
			}
		}
	}

	private static function next_string( array $tokens, int $i ): ?string {
		for ( $j = $i + 1, $n = count( $tokens ); $j < $n; $j++ ) {
			if ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				continue;
			}
			return ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) ? $tokens[ $j ][1] : null;
		}
		return null;
	}
}
