<?php
use PHPUnit\Framework\TestCase;

/**
 * Cielo_HS_CPanel_Session: reading cPanel answers, finding an account's
 * domains and WordPress installs, and mapping a site URL to a folder. The
 * WHM answers below follow the shapes cPanel's json-api returns.
 */
final class CPanelSessionTest extends TestCase {

	/** @var SkyHSHOSO_WHM_API */
	private $api;

	protected function setUp(): void {
		WP_Stub::reset();
		$this->api = new SkyHSHOSO_WHM_API();
	}

	private function session( $ip = '203.0.113.5' ): Cielo_HS_CPanel_Via_WHM {
		return new Cielo_HS_CPanel_Via_WHM( $this->api, 'alice', $ip );
	}

	/** json-api/cpanel with cpanel_jsonapi_apiversion=3 wraps UAPI in "result". */
	private static function uapi_ok( $data ): array {
		return array( 'result' => array( 'status' => 1, 'data' => $data, 'errors' => null, 'messages' => null ) );
	}

	private static function uapi_fail( string $error ): array {
		return array( 'result' => array( 'status' => 0, 'data' => null, 'errors' => array( $error ) ) );
	}

	private static function domain_info( array $addons = array(), array $subs = array() ): array {
		return self::uapi_ok(
			array(
				'main_domain'   => array( 'domain' => 'Alice.example', 'documentroot' => '/home/alice/public_html' ),
				'addon_domains' => $addons,
				'sub_domains'   => $subs,
				'parked_domains' => array( 'parked.example' ),
			)
		);
	}

	/* -- Reading answers ------------------------------------------------ */

	public function test_uapi_answer_shapes(): void {
		$s = $this->session();

		$this->api->on( 'uapi:M/f', self::uapi_ok( array( 'x' => 1 ) ) );
		$this->assertSame( array( 'status' => true, 'data' => array( 'x' => 1 ), 'errors' => array() ), $s->uapi( 'M', 'f' ) );

		$this->api->on( 'uapi:M/f', self::uapi_fail( 'Nope' ) );
		$this->assertSame( array( 'status' => false, 'data' => null, 'errors' => array( 'Nope' ) ), $s->uapi( 'M', 'f' ) );

		// WHM API 1 uapi_cpanel shape.
		$this->api->on( 'uapi:M/f', array( 'metadata' => array( 'result' => 1 ), 'data' => array( 'uapi' => array( 'status' => 1, 'data' => 'y' ) ) ) );
		$this->assertSame( 'y', $s->uapi( 'M', 'f' )['data'] );
	}

	public function test_whm_refusal_becomes_an_error_with_its_reason(): void {
		$this->api->on( 'uapi:M/f', array( 'metadata' => array( 'result' => 0, 'reason' => 'Access denied' ) ) );
		$res = $this->session()->uapi( 'M', 'f' );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'Access denied', $res->get_error_message() );

		$this->api->on( 'uapi:M/f', array( 'cpanelresult' => array( 'error' => 'Feature disabled' ) ) );
		$this->assertSame( 'Feature disabled', $this->session()->uapi( 'M', 'f' )->get_error_message() );
	}

	public function test_unreachable_server_reports_the_last_error(): void {
		$this->api->last_error = 'cURL error 28: timed out';
		$res                   = $this->session()->uapi( 'M', 'f' );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'cURL error 28: timed out', $res->get_error_message() );

		$this->assertInstanceOf( WP_Error::class, $this->session()->api2( 'M', 'f' ) );
	}

	public function test_non_array_answer_is_an_error(): void {
		$this->api->on( 'uapi:M/f', 'garbage' );
		$this->assertInstanceOf( WP_Error::class, $this->session()->uapi( 'M', 'f' ) );
	}

	/* -- Domains -------------------------------------------------------- */

	public function test_domains_from_domain_info(): void {
		$this->api->on(
			'uapi:DomainInfo/domains_data',
			self::domain_info(
				array( array( 'domain' => 'Shop.example', 'documentroot' => '/home/alice/shop.example' ) ),
				array( array( 'domain' => 'blog.alice.example', 'documentroot' => '/home2/alice/public_html/blog' ) )
			)
		);
		$this->assertSame(
			array(
				array( 'domain' => 'alice.example', 'docroot' => 'public_html', 'type' => 'main' ),
				array( 'domain' => 'shop.example', 'docroot' => 'shop.example', 'type' => 'addon' ),
				array( 'domain' => 'blog.alice.example', 'docroot' => 'public_html/blog', 'type' => 'sub' ),
			),
			$this->session()->domains()
		);
	}

	public function test_docroot_of_another_users_home_is_not_shortened(): void {
		$this->api->on(
			'uapi:DomainInfo/domains_data',
			self::domain_info( array( array( 'domain' => 'x.example', 'documentroot' => '/home/alicex/public_html' ) ) )
		);
		$domains = $this->session()->domains();
		$this->assertSame( 'home/alicex/public_html', $domains[1]['docroot'] );
	}

	public function test_domains_are_cached_until_forgotten(): void {
		$this->api->on( 'uapi:DomainInfo/domains_data', self::domain_info( array( array( 'domain' => 'a.example', 'documentroot' => '/home/alice/a' ) ) ) );
		$s = $this->session();
		$s->domains();
		$s->domains();
		$this->assertCount( 1, $this->api->calls_to( 'uapi:DomainInfo/domains_data' ) );
		$s->forget_domains();
		$s->domains();
		$this->assertCount( 2, $this->api->calls_to( 'uapi:DomainInfo/domains_data' ) );
	}

	public function test_main_domain_only_adds_the_api2_lists(): void {
		$this->api->on( 'uapi:DomainInfo/domains_data', self::domain_info() );
		$this->api->on( 'api2:DomainLookup/getmaindomain', array( 'cpanelresult' => array( 'data' => array( array( 'main_domain' => 'alice.example' ) ) ) ) );
		$this->api->on( 'api2:AddonDomain/listaddondomains', array( 'cpanelresult' => array( 'data' => array( array( 'domain' => 'shop.example', 'dir' => '/home/alice/shop' ) ) ) ) );
		$this->api->on( 'api2:SubDomain/listsubdomains', array( 'cpanelresult' => array( 'data' => array( array( 'domain' => 'dev.alice.example', 'basedir' => 'public_html/dev' ) ) ) ) );

		$this->assertSame(
			array( 'alice.example', 'shop.example', 'dev.alice.example' ),
			array_column( $this->session()->domains(), 'domain' )
		);
	}

	public function test_api2_is_used_when_domain_info_is_blocked(): void {
		$this->api->on( 'uapi:DomainInfo/domains_data', self::uapi_fail( 'The feature "domaininfo" is not enabled.' ) );
		$this->api->on( 'api2:DomainLookup/getmaindomain', array( 'cpanelresult' => array( 'data' => array( array( 'main_domain' => 'Alice.example' ) ) ) ) );
		$domains = $this->session()->domains();
		$this->assertSame( array( array( 'domain' => 'alice.example', 'docroot' => 'public_html', 'type' => 'main' ) ), $domains );
	}

	public function test_whm_domain_list_is_the_last_resort_and_only_shows_this_user(): void {
		$this->api->on( 'uapi:DomainInfo/domains_data', self::uapi_fail( 'blocked' ) );
		$this->api->on(
			'call:get_domain_info',
			array(
				'metadata' => array( 'result' => 1 ),
				'data'     => array(
					'domains' => array(
						array( 'domain' => 'sub.alice.example', 'user' => 'alice', 'domain_type' => 'sub', 'docroot' => '/home/alice/sub' ),
						array( 'domain' => 'bob.example', 'user' => 'bob', 'domain_type' => 'main', 'docroot' => '/home/bob/public_html' ),
						array( 'domain' => 'alice.example', 'user' => 'alice', 'domain_type' => 'main', 'docroot' => '/home/alice/public_html' ),
						array( 'domain' => 'parked.example', 'user' => 'alice', 'domain_type' => 'parked', 'docroot' => '/home/alice/public_html' ),
					),
				),
			)
		);
		$this->assertSame(
			array(
				array( 'domain' => 'alice.example', 'docroot' => 'public_html', 'type' => 'main' ),
				array( 'domain' => 'sub.alice.example', 'docroot' => 'sub', 'type' => 'sub' ),
			),
			$this->session()->domains()
		);
	}

	public function test_no_domain_source_answers_gives_an_error(): void {
		$this->api->on( 'uapi:DomainInfo/domains_data', self::uapi_fail( 'blocked' ) );
		$res = $this->session()->domains();
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'blocked', $res->get_error_message() );
	}

	/* -- Finding WordPress ---------------------------------------------- */

	private function account_with_files( array $wp_configs, array $dirs = array() ): void {
		$this->api->on(
			'uapi:DomainInfo/domains_data',
			self::domain_info( array( array( 'domain' => 'shop.example', 'documentroot' => '/home/alice/shop' ) ) )
		);
		$this->api->on(
			'uapi:Fileman/get_file_information',
			function ( $p ) use ( $wp_configs ) {
				return in_array( $p['path'], $wp_configs, true ) ? self::uapi_ok( array( 'type' => 'file' ) ) : self::uapi_fail( 'No such file' );
			}
		);
		$this->api->on(
			'uapi:Fileman/list_files',
			function ( $p ) use ( $dirs ) {
				$list = isset( $dirs[ $p['dir'] ] ) ? $dirs[ $p['dir'] ] : array();
				return self::uapi_ok( array_map( function ( $d ) {
					return array( 'file' => $d, 'type' => 'dir' );
				}, $list ) );
			}
		);
	}

	public function test_find_wordpress_in_roots_and_subfolders(): void {
		$this->account_with_files(
			array( 'public_html/wp-config.php', 'shop/store/wp-config.php', 'public_html/wp-admin/wp-config.php' ),
			array(
				'public_html' => array( 'wp-admin', 'wp-content', 'cgi-bin', '.well-known', '.git' ),
				'shop'        => array( 'store', 'Images' ),
			)
		);
		$this->assertSame(
			array(
				array( 'url' => 'https://alice.example', 'path' => 'public_html' ),
				array( 'url' => 'https://shop.example/store', 'path' => 'shop/store' ),
			),
			$this->session()->find_wordpress()
		);
		$checked = array_column( array_column( $this->api->calls_to( 'uapi:Fileman/get_file_information' ), 1 ), 'path' );
		$this->assertNotContains( 'public_html/wp-admin/wp-config.php', $checked, 'WordPress core folders are skipped' );
		$this->assertNotContains( 'public_html/.git/wp-config.php', $checked, 'Hidden folders are skipped' );
		$this->assertContains( 'public_html/blog/wp-config.php', $checked, 'Common install folders are checked even when not listed' );
	}

	public function test_find_wordpress_stops_at_the_check_limit(): void {
		$many = array();
		for ( $i = 0; $i < 300; $i++ ) {
			$many[] = 'd' . $i;
		}
		$this->account_with_files( array(), array( 'public_html' => $many ) );
		$this->session()->find_wordpress();
		$this->assertCount( Cielo_HS_CPanel_Session::MAX_CHECKS, $this->api->calls_to( 'uapi:Fileman/get_file_information' ) );
	}

	public function test_find_wordpress_reports_file_check_errors_when_nothing_is_found(): void {
		$this->api->on( 'uapi:DomainInfo/domains_data', self::domain_info() );
		$this->api->on( 'uapi:Fileman/get_file_information', array( 'metadata' => array( 'result' => 0, 'reason' => 'Fileman disabled' ) ) );
		$res = $this->session()->find_wordpress();
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertStringContainsString( 'Fileman disabled', $res->get_error_message() );
	}

	/* -- Mapping URLs to folders ---------------------------------------- */

	/** @dataProvider site_urls */
	public function test_resolve_site( string $url, $expected ): void {
		$this->api->on(
			'uapi:DomainInfo/domains_data',
			self::domain_info( array( array( 'domain' => 'shop.example', 'documentroot' => '/home/alice/shop' ) ) )
		);
		$res = $this->session()->resolve_site( $url );
		if ( is_string( $expected ) ) {
			$this->assertInstanceOf( WP_Error::class, $res );
			$this->assertSame( $expected, $res->get_error_code() );
		} else {
			$this->assertSame( $expected, $res );
		}
	}

	public function site_urls(): array {
		return array(
			'main'                => array( 'https://alice.example', array( 'host' => 'alice.example', 'sub' => '', 'path' => 'public_html' ) ),
			'www and case'        => array( 'https://WWW.Alice.example/', array( 'host' => 'alice.example', 'sub' => '', 'path' => 'public_html' ) ),
			'addon subfolder'     => array( 'https://shop.example/store/', array( 'host' => 'shop.example', 'sub' => 'store', 'path' => 'shop/store' ) ),
			'other account'       => array( 'https://bob.example', 'cielohs_foreign_domain' ),
			'parked not allowed'  => array( 'https://parked.example', 'cielohs_foreign_domain' ),
			'path traversal'      => array( 'https://alice.example/../bob', 'cielohs_bad_url' ),
			'encoded traversal'   => array( 'https://alice.example/%2e%2e/bob', 'cielohs_bad_url' ),
			'no host'             => array( 'alice.example/blog', 'cielohs_bad_url' ),
			'ip address'          => array( 'http://203.0.113.5/', 'cielohs_bad_url' ),
		);
	}

	/* -- Writing and running scripts ------------------------------------ */

	public function test_save_file_reports_cpanel_errors(): void {
		$this->api->on( 'uapi:Fileman/save_file_content', self::uapi_fail( 'Disk quota exceeded' ) );
		$res = $this->session()->save_file( 'public_html', 'x.php', '<?php' );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'Disk quota exceeded', $res->get_error_message() );
	}

	public function test_wp_login_url_needs_wordpress(): void {
		$this->account_with_files( array() );
		$res = $this->session()->wp_login_url( 'https://alice.example' );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'cielohs_no_wp', $res->get_error_code() );
		$this->assertEmpty( $this->api->calls_to( 'uapi:Fileman/save_file_content' ) );
	}

	public function test_wp_login_url_refuses_another_accounts_site(): void {
		$this->account_with_files( array( 'public_html/wp-config.php' ) );
		$this->assertInstanceOf( WP_Error::class, $this->session()->wp_login_url( 'https://bob.example' ) );
		$this->assertEmpty( $this->api->calls_to( 'uapi:Fileman/save_file_content' ) );
	}

	public function test_wp_login_url_writes_a_keyed_script_into_the_site_folder(): void {
		$this->account_with_files( array( 'shop/store/wp-config.php' ) );
		$this->api->on( 'uapi:Fileman/save_file_content', self::uapi_ok( null ) );
		$url = $this->session()->wp_login_url( 'https://shop.example/store' );

		$saved = $this->api->calls_to( 'uapi:Fileman/save_file_content' );
		$this->assertCount( 1, $saved );
		$this->assertSame( 'shop/store', $saved[0][1]['dir'] );
		$this->assertMatchesRegularExpression( '/^cielohs-login-[a-z0-9]{20}\.php$/', $saved[0][1]['file'] );
		$this->assertMatchesRegularExpression( '#^https://shop\.example/store/' . preg_quote( $saved[0][1]['file'], '#' ) . '\?k=[A-Za-z0-9]{40}$#', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertStringContainsString( var_export( $q['k'], true ), $saved[0][1]['content'] );
	}

	public function test_run_wp_script_goes_to_the_server_ip_with_the_host_header_and_cleans_up(): void {
		$this->api->on( 'uapi:Fileman/save_file_content', self::uapi_ok( null ) );
		WP_Stub::$http[] = wp_stub_response( 200, 'done CIELOHS_OK' );

		$out = $this->session()->run_wp_script( 'public_html', 'alice.example', "echo 'done ';\n" );
		$this->assertSame( 'done CIELOHS_OK', $out );

		$file = $this->api->calls_to( 'uapi:Fileman/save_file_content' )[0][1]['file'];
		$req  = WP_Stub::$http_log[0];
		$this->assertStringStartsWith( 'http://203.0.113.5/' . $file . '?k=', $req['url'] );
		$this->assertSame( 'alice.example', $req['args']['headers']['Host'] );
		$this->assertSame( 0, $req['args']['redirection'] );

		$deleted = $this->api->calls_to( 'api2:Fileman/fileop' );
		$this->assertCount( 1, $deleted );
		$this->assertSame( 'public_html/' . $file, $deleted[0][1]['sourcefiles'] );
		$this->assertSame( 'unlink', $deleted[0][1]['op'] );
	}

	public function test_run_wp_script_without_confirmation_is_an_error_and_still_cleans_up(): void {
		$this->api->on( 'uapi:Fileman/save_file_content', self::uapi_ok( null ) );
		WP_Stub::$http[] = new WP_Error( 'http_request_failed', 'Connection refused' );
		$this->assertInstanceOf( WP_Error::class, $this->session()->run_wp_script( 'public_html', 'alice.example', '' ) );
		$this->assertCount( 1, $this->api->calls_to( 'api2:Fileman/fileop' ) );

		WP_Stub::$http[] = wp_stub_response( 500, 'Fatal error' );
		$res             = $this->session()->run_wp_script( 'public_html', 'alice.example', '' );
		$this->assertSame( 'cielohs_script', $res->get_error_code() );
		$this->assertCount( 2, $this->api->calls_to( 'api2:Fileman/fileop' ) );
	}

	public function test_run_wp_script_needs_the_server_ip(): void {
		$res = $this->session( '' )->run_wp_script( 'public_html', 'alice.example', '' );
		$this->assertSame( 'cielohs_no_ip', $res->get_error_code() );
		$this->assertEmpty( $this->api->calls );
	}

	/* -- External cPanel accounts --------------------------------------- */

	public function test_direct_session_sends_the_token_and_blocks_private_hosts(): void {
		WP_Stub::$http[] = wp_stub_response( 200, self::uapi_ok( array() ) );
		$s               = new Cielo_HS_CPanel_Direct( 'cpanel.example', 'bob', 'TOKEN123' );
		$this->assertTrue( $s->test() );

		$req = WP_Stub::$http_log[0];
		$this->assertSame( 'https://cpanel.example:2083/execute/DomainInfo/list_domains', $req['url'] );
		$this->assertSame( 'cpanel bob:TOKEN123', $req['args']['headers']['Authorization'] );
		$this->assertTrue( $req['args']['reject_unsafe_urls'] );
		$this->assertSame( 0, $req['args']['redirection'] );
		$this->assertSame( 'POST', $req['args']['method'] );
	}

	public function test_direct_session_errors(): void {
		$s = new Cielo_HS_CPanel_Direct( 'cpanel.example', 'bob', 'bad' );

		WP_Stub::$http[] = wp_stub_response( 401, 'Access denied' );
		$this->assertSame( 'cielohs_cpanel_auth', $s->test()->get_error_code() );

		WP_Stub::$http[] = wp_stub_response( 502, '<html>Bad gateway</html>' );
		$this->assertSame( 'cielohs_cpanel_http', $s->test()->get_error_code() );

		WP_Stub::$http[] = wp_stub_response( 200, self::uapi_fail( 'Token expired' ) );
		$res             = $s->test();
		$this->assertSame( 'cielohs_cpanel_auth', $res->get_error_code() );
		$this->assertSame( 'Token expired', $res->get_error_message() );
	}

	public function test_direct_session_encodes_module_and_function(): void {
		WP_Stub::$http[] = wp_stub_response( 200, self::uapi_ok( null ) );
		( new Cielo_HS_CPanel_Direct( 'cpanel.example', 'bob', 't' ) )->uapi( '../x', 'a/b?c' );
		$this->assertSame( 'https://cpanel.example:2083/execute/..%2Fx/a%2Fb%3Fc', WP_Stub::$http_log[0]['url'] );
	}
}
