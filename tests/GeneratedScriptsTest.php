<?php
use PHPUnit\Framework\TestCase;

/**
 * The one-time PHP scripts Cielo writes into client sites (admin login link
 * and site tasks) are run here for real, in a temporary folder with a fake
 * wp-load.php, to check that they parse, refuse a wrong or missing key,
 * expire, and delete themselves whatever happens.
 */
final class GeneratedScriptsTest extends TestCase {

	/** @var string */
	private $site;

	/** @var SkyHSHOSO_WHM_API */
	private $api;

	protected function setUp(): void {
		WP_Stub::reset();
		$this->site = CIELO_TEST_TMP . '/site-' . uniqid();
		mkdir( $this->site, 0777, true );
		file_put_contents( $this->site . '/wp-load.php', <<<'PHP'
<?php
function get_users( $args ) {
	echo 'QUERY:' . $args['role'] . ',' . $args['orderby'] . ',' . $args['order'] . ',' . $args['number'] . "\n";
	return getenv( 'NO_ADMIN' ) ? array() : array( (object) array( 'ID' => 7, 'user_login' => 'first-admin' ) );
}
function wp_set_current_user( $id ) { echo "CURRENT:$id\n"; }
function wp_set_auth_cookie( $id, $remember, $secure ) { echo "COOKIE:$id\n"; }
function do_action( $hook, ...$args ) { echo "ACTION:$hook\n"; }
function admin_url() { return 'https://site.example/wp-admin/'; }
function is_ssl() { return true; }
function wp_safe_redirect( $url ) { echo "REDIRECT:$url\n"; }
echo "WP_LOADED\n";
PHP
		);

		$this->api = new SkyHSHOSO_WHM_API();
		$this->api->on( 'uapi:Fileman/save_file_content', array( 'result' => array( 'status' => 1 ) ) );
		$this->api->on( 'uapi:DomainInfo/domains_data', array( 'result' => array( 'status' => 1, 'data' => array( 'main_domain' => array( 'domain' => 'site.example', 'documentroot' => '/home/alice/public_html' ) ) ) ) );
		$this->api->on( 'uapi:Fileman/get_file_information', array( 'result' => array( 'status' => 1 ) ) );
	}

	protected function tearDown(): void {
		exec( 'rm -rf ' . escapeshellarg( $this->site ) );
	}

	/** Make a login link and put its script in the temp site. @return array [file, key] */
	private function login_script(): array {
		$url   = ( new Cielo_HS_CPanel_Via_WHM( $this->api, 'alice', '203.0.113.5' ) )->wp_login_url( 'https://site.example' );
		$saved = $this->api->calls_to( 'uapi:Fileman/save_file_content' );
		$call  = end( $saved )[1];
		file_put_contents( $this->site . '/' . $call['file'], $call['content'] );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		return array( $call['file'], $q['k'] );
	}

	/** @return array [file, key] */
	private function task_script( string $body ): array {
		WP_Stub::$http[] = wp_stub_response( 200, 'CIELOHS_OK' );
		( new Cielo_HS_CPanel_Via_WHM( $this->api, 'alice', '203.0.113.5' ) )->run_wp_script( 'public_html', 'site.example', $body );
		$saved = $this->api->calls_to( 'uapi:Fileman/save_file_content' );
		$call  = end( $saved )[1];
		file_put_contents( $this->site . '/' . $call['file'], $call['content'] );
		parse_str( (string) parse_url( end( WP_Stub::$http_log )['url'], PHP_URL_QUERY ), $q );
		return array( $call['file'], $q['k'] );
	}

	/** Run a script as the web server would, with the given query string. */
	private function run_script( string $file, string $query, array $env = array() ): string {
		$prepend = $this->site . '/.prepend.php';
		file_put_contents( $prepend, '<?php parse_str( ' . var_export( $query, true ) . ', $_GET );' );
		$cmd = '';
		foreach ( $env as $k => $v ) {
			$cmd .= $k . '=' . escapeshellarg( $v ) . ' ';
		}
		$cmd .= escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d auto_prepend_file=' . escapeshellarg( $prepend ) . ' ' . escapeshellarg( $this->site . '/' . $file ) . ' 2>&1';
		exec( $cmd, $out );
		return implode( "\n", $out );
	}

	private function assertParses( string $file ): void {
		exec( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $this->site . '/' . $file ) . ' 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
	}

	/* -- Login link ------------------------------------------------------ */

	public function test_login_script_logs_in_the_first_admin_and_deletes_itself(): void {
		list( $file, $key ) = $this->login_script();
		$this->assertParses( $file );

		$out = $this->run_script( $file, 'k=' . rawurlencode( $key ) );
		$this->assertStringContainsString( 'QUERY:administrator,ID,ASC,1', $out );
		$this->assertStringContainsString( 'COOKIE:7', $out );
		$this->assertStringContainsString( 'ACTION:wp_login', $out );
		$this->assertStringContainsString( 'REDIRECT:https://site.example/wp-admin/', $out );
		$this->assertStringNotContainsString( 'Warning', $out );
		$this->assertFileDoesNotExist( $this->site . '/' . $file );
	}

	public function test_login_script_is_single_use(): void {
		list( $file, $key ) = $this->login_script();
		$this->run_script( $file, 'k=' . rawurlencode( $key ) );
		$this->assertFileDoesNotExist( $this->site . '/' . $file );
	}

	/** @dataProvider bad_queries */
	public function test_login_script_refuses_a_bad_key_and_still_deletes_itself( string $query ): void {
		list( $file ) = $this->login_script();
		$out          = $this->run_script( $file, $query );
		$this->assertStringContainsString( 'This login link has expired', $out );
		$this->assertStringNotContainsString( 'WP_LOADED', $out );
		$this->assertStringNotContainsString( 'COOKIE', $out );
		$this->assertFileDoesNotExist( $this->site . '/' . $file );
	}

	public function bad_queries(): array {
		return array(
			'no key'      => array( '' ),
			'wrong key'   => array( 'k=' . str_repeat( 'a', 40 ) ),
			'empty key'   => array( 'k=' ),
			'array key'   => array( 'k[]=x' ),
		);
	}

	public function test_login_script_expires_after_five_minutes(): void {
		list( $file, $key ) = $this->login_script();
		$code               = file_get_contents( $this->site . '/' . $file );
		$this->assertSame( 1, preg_match( '/\$cielohs_expires = (\d+);/', $code, $m ) );
		$this->assertEqualsWithDelta( time() + 300, (int) $m[1], 5 );

		file_put_contents( $this->site . '/' . $file, str_replace( $m[0], '$cielohs_expires = ' . ( time() - 1 ) . ';', $code ) );
		$out = $this->run_script( $file, 'k=' . rawurlencode( $key ) );
		$this->assertStringContainsString( 'This login link has expired', $out );
		$this->assertStringNotContainsString( 'COOKIE', $out );
		$this->assertFileDoesNotExist( $this->site . '/' . $file );
	}

	public function test_login_script_without_an_admin_logs_nobody_in(): void {
		list( $file, $key ) = $this->login_script();
		$out                = $this->run_script( $file, 'k=' . rawurlencode( $key ), array( 'NO_ADMIN' => '1' ) );
		$this->assertStringContainsString( 'No administrator account found', $out );
		$this->assertStringNotContainsString( 'COOKIE', $out );
	}

	public function test_each_login_link_has_its_own_file_and_key(): void {
		list( $file1, $key1 ) = $this->login_script();
		list( $file2, $key2 ) = $this->login_script();
		$this->assertNotSame( $file1, $file2 );
		$this->assertNotSame( $key1, $key2 );
		$out = $this->run_script( $file2, 'k=' . rawurlencode( $key1 ) );
		$this->assertStringNotContainsString( 'COOKIE', $out, 'One link\'s key must not open another' );
	}

	/* -- Site tasks ------------------------------------------------------ */

	public function test_task_script_runs_its_body_with_the_key_and_deletes_itself(): void {
		list( $file, $key ) = $this->task_script( "echo 'BODY_RAN ';\n" );
		$this->assertParses( $file );
		$out = $this->run_script( $file, 'k=' . rawurlencode( $key ) );
		$this->assertStringContainsString( 'WP_LOADED', $out );
		$this->assertStringContainsString( 'BODY_RAN CIELOHS_OK', $out );
		$this->assertFileDoesNotExist( $this->site . '/' . $file );
	}

	/** @dataProvider bad_queries */
	public function test_task_script_refuses_a_bad_key_and_still_deletes_itself( string $query ): void {
		list( $file ) = $this->task_script( "echo 'BODY_RAN';\n" );
		$out          = $this->run_script( $file, $query );
		$this->assertSame( '', trim( $out ) );
		$this->assertFileDoesNotExist( $this->site . '/' . $file );
	}
}
