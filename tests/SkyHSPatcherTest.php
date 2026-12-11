<?php
use PHPUnit\Framework\TestCase;

/**
 * Cielo_HS_SkyHS_Patcher edits another plugin's files in place on live sites.
 * These tests run it against a stock SkyHS copy (tests/fixtures/skyhs-1.0.8,
 * or SKYHS_DIR) installed in a temporary plugins folder.
 */
final class SkyHSPatcherTest extends TestCase {

	/** @var string */
	private $dir;

	protected function setUp(): void {
		WP_Stub::reset();
		WP_Stub::$uploads = CIELO_TEST_TMP . '/uploads-' . uniqid();
		$this->dir        = WP_PLUGIN_DIR . '/skyhs-hosting-solution/';
		self::rmtree( WP_PLUGIN_DIR );
		self::copytree( CIELO_TEST_SKYHS, rtrim( $this->dir, '/' ) );
	}

	protected function tearDown(): void {
		self::rmtree( WP_PLUGIN_DIR );
		self::rmtree( WP_Stub::$uploads );
	}

	public function test_stock_skyhs_can_be_patched(): void {
		$status = Cielo_HS_SkyHS_Patcher::status();
		$this->assertSame( 'ready', $status['state'], $status['message'] );
		foreach ( $status['patches'] as $i => $state ) {
			$this->assertSame( 'ready', $state, 'Patch #' . $i . ' anchor (' . Cielo_HS_SkyHS_Patcher::patches()[ $i ]['file'] . ') is not found exactly once in stock SkyHS' );
		}
	}

	public function test_apply_adds_every_hook_and_the_files_still_parse(): void {
		$before = $this->snapshot();
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );

		$status = Cielo_HS_SkyHS_Patcher::status();
		$this->assertSame( 'patched', $status['state'], $status['message'] );
		$this->assertSame( array_fill( 0, count( Cielo_HS_SkyHS_Patcher::patches() ), 'applied' ), $status['patches'] );

		$main = file_get_contents( $this->dir . 'skyhs-hosting-solution.php' );
		$this->assertMatchesRegularExpression( "/define\( 'SKYHSHOSO_CIELO_HOOKS', " . Cielo_HS_SkyHS_Patcher::HOOKS_VERSION . ' \)/', $main );
		$this->assertSame( CIELOHS_SKYHS_HOOKS_EXPECTED, Cielo_HS_SkyHS_Patcher::HOOKS_VERSION, 'Patcher hook level must match CIELOHS_SKYHS_HOOKS in cielo-hosting-solution.php' );

		foreach ( $this->changed_files( $before ) as $file ) {
			$this->assertParses( $this->dir . $file );
		}
		// Every hook name the add-on listens for is now in SkyHS.
		$all = implode( "\n", array_map( 'file_get_contents', array_map( function ( $f ) {
			return $this->dir . $f;
		}, array_keys( $before ) ) ) );
		foreach ( array( 'skyhshoso_new_account_args', 'skyhshoso_dashboard_tabs', 'skyhshoso_dashboard_tab_', 'skyhshoso_hosting_detail_after', 'skyhshoso_hosting_tab_before_list', 'skyhshoso_dashboard_nav_items' ) as $hook ) {
			$this->assertStringContainsString( "'" . $hook . "'", $all, "Hook $hook missing after patching" );
		}
	}

	public function test_only_the_patched_files_change_and_each_insert_lands_once(): void {
		$before = $this->snapshot();
		Cielo_HS_SkyHS_Patcher::apply();
		$expected = array_values( array_unique( array_column( Cielo_HS_SkyHS_Patcher::patches(), 'file' ) ) );
		sort( $expected );
		$this->assertSame( $expected, $this->changed_files( $before ) );

		foreach ( Cielo_HS_SkyHS_Patcher::patches() as $i => $patch ) {
			$text = file_get_contents( $this->dir . $patch['file'] );
			$this->assertSame( 1, substr_count( $text, $patch['replace'] ), 'Patch #' . $i . ' inserted ' . substr_count( $text, $patch['replace'] ) . ' times' );
		}
	}

	/**
	 * The patcher and the patched SkyHS build on the skyhs-upstream branch
	 * must give the same files, apart from the build's Update URI header.
	 * tests/fixtures/skyhs-1.0.8-cielo holds that build's patched files.
	 */
	public function test_result_matches_the_patched_skyhs_build(): void {
		$build = CIELO_TEST_ROOT . '/tests/fixtures/skyhs-1.0.8-cielo/';
		if ( CIELO_TEST_SKYHS !== CIELO_TEST_ROOT . '/tests/fixtures/skyhs-1.0.8' ) {
			$this->markTestSkipped( 'Only for the SkyHS 1.0.8 fixture' );
		}
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		foreach ( $this->patched_files() as $file ) {
			$expected = preg_replace( '/^ \* Update URI: .*\n/m', '', file_get_contents( $build . $file ) );
			$this->assertSame( $expected, file_get_contents( $this->dir . $file ), "$file differs from the skyhs-upstream build" );
		}
	}

	public function test_apply_twice_changes_nothing_the_second_time(): void {
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		$once = $this->snapshot();
		$log  = get_option( Cielo_HS_SkyHS_Patcher::LOG_OPTION );
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		$this->assertSame( $once, $this->snapshot() );
		$this->assertSame( $log['backup'], get_option( Cielo_HS_SkyHS_Patcher::LOG_OPTION )['backup'], 'A second run must not replace the backup of the stock files' );
	}

	public function test_backup_holds_the_stock_files_and_undo_restores_them_byte_for_byte(): void {
		$before = $this->snapshot();
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );

		$log = get_option( Cielo_HS_SkyHS_Patcher::LOG_OPTION );
		$this->assertDirectoryExists( $log['backup'] );
		$this->assertStringStartsWith( WP_Stub::$uploads . '/cielohs-skyhs-backup/', $log['backup'] );
		$this->assertFileExists( WP_Stub::$uploads . '/cielohs-skyhs-backup/index.php' );
		foreach ( $log['files'] as $file ) {
			$this->assertSame( $before[ $file ], md5_file( $log['backup'] . $file ), "Backup of $file differs from stock" );
		}

		$this->assertTrue( Cielo_HS_SkyHS_Patcher::undo() );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );
	}

	public function test_undo_without_a_backup_is_refused(): void {
		$this->assertInstanceOf( WP_Error::class, Cielo_HS_SkyHS_Patcher::undo() );
	}

	public function test_crlf_files_keep_crlf_and_still_parse(): void {
		foreach ( $this->patched_files() as $file ) {
			$text = str_replace( "\r\n", "\n", file_get_contents( $this->dir . $file ) );
			file_put_contents( $this->dir . $file, str_replace( "\n", "\r\n", $text ) );
		}
		$before = $this->snapshot();
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		foreach ( $this->patched_files() as $file ) {
			$text = file_get_contents( $this->dir . $file );
			$this->assertSame( 0, preg_match( "/(?<!\r)\n/", $text ), "$file has bare LF line endings after patching" );
			$this->assertParses( $this->dir . $file );
		}
		$this->assertSame( 'patched', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::undo() );
		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_a_changed_anchor_blocks_every_patch_and_writes_nothing(): void {
		$patch = Cielo_HS_SkyHS_Patcher::patches()[1];
		$path  = $this->dir . $patch['file'];
		file_put_contents( $path, str_replace( $patch['find'], str_replace( '$user_email', '$email', $patch['find'] ), file_get_contents( $path ) ) );
		$before = $this->snapshot();

		$status = Cielo_HS_SkyHS_Patcher::status();
		$this->assertSame( 'partial-unknown', $status['state'] );
		$this->assertSame( 'missing', $status['patches'][1] );

		$this->assertInstanceOf( WP_Error::class, Cielo_HS_SkyHS_Patcher::apply() );
		$this->assertSame( $before, $this->snapshot(), 'No SkyHS file may change when one anchor is missing' );
		$this->assertDirectoryDoesNotExist( WP_Stub::$uploads . '/cielohs-skyhs-backup' );
	}

	public function test_an_anchor_found_twice_blocks_patching(): void {
		$patch = Cielo_HS_SkyHS_Patcher::patches()[7];
		$path  = $this->dir . $patch['file'];
		file_put_contents( $path, file_get_contents( $path ) . "\n/*\n" . $patch['find'] . "*/\n" );
		$this->assertSame( 'partial-unknown', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertInstanceOf( WP_Error::class, Cielo_HS_SkyHS_Patcher::apply() );
	}

	public function test_a_read_only_file_blocks_patching_and_writes_nothing(): void {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'root can write read-only files' );
		}
		$before = $this->snapshot();
		chmod( $this->dir . 'includes/class-skyhshoso-customize.php', 0444 );
		$this->assertInstanceOf( WP_Error::class, Cielo_HS_SkyHS_Patcher::apply() );
		chmod( $this->dir . 'includes/class-skyhshoso-customize.php', 0644 );
		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_an_older_hook_level_is_brought_up_to_date(): void {
		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		$main = $this->dir . 'skyhs-hosting-solution.php';
		file_put_contents( $main, preg_replace( "/define\( 'SKYHSHOSO_CIELO_HOOKS', \d+ \)/", "define( 'SKYHSHOSO_CIELO_HOOKS', 1 )", file_get_contents( $main ) ) );
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );

		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		$this->assertSame( 'patched', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertSame( 1, substr_count( file_get_contents( $main ), "define( 'SKYHSHOSO_CIELO_HOOKS'" ) );
	}

	public function test_no_skyhs_means_unavailable(): void {
		self::rmtree( WP_PLUGIN_DIR );
		$this->assertSame( 'unavailable', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertInstanceOf( WP_Error::class, Cielo_HS_SkyHS_Patcher::apply() );
	}

	public function test_after_upgrade_reapplies_only_for_skyhs(): void {
		WP_Stub::$options['cielohs_settings'] = array( 'auto_patch' => 1 );
		Cielo_HS_SkyHS_Patcher::after_upgrade( null, array( 'type' => 'plugin', 'plugins' => array( 'woocommerce/woocommerce.php' ) ) );
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );

		Cielo_HS_SkyHS_Patcher::after_upgrade( null, array( 'type' => 'plugin', 'plugins' => array( 'skyhs-hosting-solution/skyhs-hosting-solution.php' ) ) );
		$this->assertSame( 'patched', Cielo_HS_SkyHS_Patcher::status()['state'] );
	}

	public function test_after_upgrade_does_nothing_when_auto_patch_is_off(): void {
		WP_Stub::$options['cielohs_settings'] = array( 'auto_patch' => 0 );
		Cielo_HS_SkyHS_Patcher::after_upgrade( null, array( 'type' => 'plugin', 'plugin' => 'skyhs-hosting-solution/skyhs-hosting-solution.php' ) );
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );
	}

	public function test_admin_post_needs_the_capability(): void {
		WP_Stub::$current_user = 5;
		try {
			Cielo_HS_SkyHS_Patcher::handle_admin_post();
			$this->fail( 'Expected a refusal' );
		} catch ( WP_Stub_Halt $halt ) {
			$this->assertSame( 403, $halt->status );
		}
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );
	}

	public function test_admin_post_needs_a_valid_nonce(): void {
		WP_Stub::$current_user = 1;
		WP_Stub::$caps[1]      = array( 'activate_plugins' );
		WP_Stub::$nonce_ok     = false;
		$this->expectException( WP_Stub_Halt::class );
		Cielo_HS_SkyHS_Patcher::handle_admin_post();
	}

	/* ------------------------------------------------------------------ */

	private function patched_files(): array {
		return array_values( array_unique( array_column( Cielo_HS_SkyHS_Patcher::patches(), 'file' ) ) );
	}

	/** @return array<string,string> relative path => md5 of every file in the SkyHS copy. */
	private function snapshot(): array {
		$out = array();
		$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$out[ substr( $file->getPathname(), strlen( $this->dir ) ) ] = md5_file( $file->getPathname() );
		}
		ksort( $out );
		return $out;
	}

	private function changed_files( array $before ): array {
		$after = $this->snapshot();
		$out   = array_keys( array_diff_assoc( $after, $before ) );
		sort( $out );
		return $out;
	}

	private function assertParses( string $path ): void {
		exec( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $path ) . ' 2>&1', $output, $code );
		$this->assertSame( 0, $code, "$path does not parse after patching:\n" . implode( "\n", $output ) );
	}

	private static function copytree( string $from, string $to ): void {
		exec( 'mkdir -p ' . escapeshellarg( $to ) . ' && cp -R ' . escapeshellarg( $from ) . '/. ' . escapeshellarg( $to ), $out, $code );
		if ( 0 !== $code ) {
			throw new RuntimeException( "Could not copy $from" );
		}
	}

	private static function rmtree( string $dir ): void {
		if ( '' !== $dir && is_dir( $dir ) ) {
			exec( 'chmod -R u+w ' . escapeshellarg( $dir ) . ' 2>/dev/null; rm -rf ' . escapeshellarg( $dir ) );
		}
	}
}
