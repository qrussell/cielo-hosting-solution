<?php
use PHPUnit\Framework\TestCase;

/**
 * Cielo_HS_Access decides which client may act on which hosting account.
 * Every client AJAX action goes through verify_client_request().
 */
final class AccessTest extends TestCase {

	const OWNER   = 10;
	const INVITED = 11;
	const OTHER   = 12;
	const ADMIN   = 1;

	protected function setUp(): void {
		WP_Stub::reset();
		WP_Stub::$caps[ self::ADMIN ] = array( 'manage_options' );
		WP_Stub::add_post( 100, 'skyhshoso_hosting', self::OWNER );
		WP_Stub::add_post( 101, 'skyhshoso_hosting', self::OWNER, 'trash' );
		WP_Stub::add_post( 102, 'cielohs_ext_cpanel', self::OWNER );
		WP_Stub::add_post( 103, 'post', self::OWNER );
		WP_Stub::add_post( 200, 'skyhshoso_hosting', self::OTHER );
		WP_Stub::$user_meta[ self::INVITED ]['skyhshoso_invited_by'] = array( (string) self::OWNER );
	}

	/** @dataProvider can_manage_cases */
	public function test_can_manage( int $post, int $user, bool $expected ): void {
		$this->assertSame( $expected, Cielo_HS_Access::can_manage( $post, $user ) );
	}

	public function can_manage_cases(): array {
		return array(
			'owner'                       => array( 100, self::OWNER, true ),
			'owner, external cPanel'      => array( 102, self::OWNER, true ),
			'invited by owner'            => array( 100, self::INVITED, true ),
			'invited, external cPanel'    => array( 102, self::INVITED, true ),
			'another client'              => array( 100, self::OTHER, false ),
			'invited user, other owner'   => array( 200, self::INVITED, false ),
			'admin'                       => array( 200, self::ADMIN, true ),
			'logged out'                  => array( 100, 0, false ),
			'trashed, owner'              => array( 101, self::OWNER, false ),
			'trashed, admin'              => array( 101, self::ADMIN, false ),
			'wrong post type, owner'      => array( 103, self::OWNER, false ),
			'wrong post type, admin'      => array( 103, self::ADMIN, false ),
			'missing post'                => array( 999, self::ADMIN, false ),
		);
	}

	public function test_invited_by_as_a_string_grants_nothing(): void {
		WP_Stub::$user_meta[ self::OTHER ]['skyhshoso_invited_by'] = (string) self::OWNER;
		$this->assertFalse( Cielo_HS_Access::can_manage( 100, self::OTHER ) );
	}

	public function test_can_manage_defaults_to_the_current_user(): void {
		WP_Stub::$current_user = self::OWNER;
		$this->assertTrue( Cielo_HS_Access::can_manage( 100 ) );
		WP_Stub::$current_user = self::OTHER;
		$this->assertFalse( Cielo_HS_Access::can_manage( 100 ) );
	}

	public function test_visible_owner_ids(): void {
		$this->assertSame( array( self::INVITED, self::OWNER ), Cielo_HS_Access::visible_owner_ids( self::INVITED ) );
		$this->assertSame( array( self::OTHER ), Cielo_HS_Access::visible_owner_ids( self::OTHER ) );
	}

	public function test_client_request_returns_the_id_for_the_owner(): void {
		WP_Stub::$current_user = self::OWNER;
		$_POST['hosting_id']   = '100';
		$this->assertSame( 100, Cielo_HS_Access::verify_client_request() );
	}

	public function test_client_request_checks_the_external_cpanel_type(): void {
		WP_Stub::$current_user = self::OWNER;
		$_POST['ext_id']       = '102';
		$this->assertSame( 102, Cielo_HS_Access::verify_client_request( 'ext_id' ) );

		// A hosting ID passed as ext_id, and the other way round, is refused.
		$_POST['ext_id'] = '100';
		$this->assertHalts( 403, function () {
			Cielo_HS_Access::verify_client_request( 'ext_id' );
		} );
		$_POST['hosting_id'] = '102';
		$this->assertHalts( 403, function () {
			Cielo_HS_Access::verify_client_request();
		} );
	}

	public function test_client_request_refuses_another_clients_account(): void {
		WP_Stub::$current_user = self::OTHER;
		$_POST['hosting_id']   = '100';
		$this->assertHalts( 403, function () {
			Cielo_HS_Access::verify_client_request();
		} );
	}

	public function test_client_request_refuses_a_missing_or_odd_id(): void {
		WP_Stub::$current_user = self::OWNER;
		foreach ( array( null, '', '0', 'abc', '999' ) as $id ) {
			$_POST = null === $id ? array() : array( 'hosting_id' => $id );
			$this->assertHalts( 403, function () {
				Cielo_HS_Access::verify_client_request();
			} );
		}
	}

	public function test_client_request_refuses_logged_out_users(): void {
		$_POST['hosting_id'] = '100';
		$this->assertHalts( 401, function () {
			Cielo_HS_Access::verify_client_request();
		} );
	}

	public function test_client_request_checks_the_nonce_first(): void {
		WP_Stub::$current_user = self::OWNER;
		WP_Stub::$nonce_ok     = false;
		$_POST['hosting_id']   = '100';
		$this->assertHalts( 403, function () {
			Cielo_HS_Access::verify_client_request();
		} );
	}

	public function test_admin_request(): void {
		WP_Stub::$current_user = self::ADMIN;
		Cielo_HS_Access::verify_admin_request();
		$this->addToAssertionCount( 1 );

		WP_Stub::$current_user = self::OWNER;
		$this->assertHalts( 403, function () {
			Cielo_HS_Access::verify_admin_request();
		} );

		WP_Stub::$current_user = self::ADMIN;
		WP_Stub::$nonce_ok     = false;
		$this->assertHalts( 403, function () {
			Cielo_HS_Access::verify_admin_request();
		} );
	}

	/** @dataProvider domains */
	public function test_clean_domain( $raw, $expected ): void {
		$this->assertSame( $expected, Cielo_HS_Access::clean_domain( $raw ) );
	}

	public function domains(): array {
		return array(
			array( 'example.com', 'example.com' ),
			array( '  Example.COM ', 'example.com' ),
			array( 'https://www.example.com/path?x=1', 'example.com' ),
			array( 'http://shop.example.co.uk:8080/', 'shop.example.co.uk' ),
			array( 'example.com.', 'example.com' ),
			array( 'xn--bcher-kva.example', 'xn--bcher-kva.example' ),
			array( 'a-b.example.com', 'a-b.example.com' ),
			array( 'localhost', false ),
			array( '127.0.0.1', false ),
			array( '-bad.example.com', false ),
			array( 'bad-.example.com', false ),
			array( 'exa mple.com', false ),
			array( 'example.com;rm -rf', false ),
			array( '../../etc/passwd', false ),
			array( 'example..com', false ),
			array( 'user@example.com', false ),
			array( "example.com\nx", false ),
			array( '', false ),
			array( str_repeat( 'a', 63 ) . '.com', str_repeat( 'a', 63 ) . '.com' ),
			array( str_repeat( 'a', 64 ) . '.com', false ),
			array( str_repeat( str_repeat( 'a', 60 ) . '.', 5 ) . 'com', false ),
		);
	}

	/** @dataProvider paths */
	public function test_clean_relative_path( $raw, $expected ): void {
		$this->assertSame( $expected, Cielo_HS_Access::clean_relative_path( $raw ) );
	}

	public function paths(): array {
		return array(
			array( 'public_html', 'public_html' ),
			array( '/public_html/blog/', 'public_html/blog' ),
			array( 'public_html\\blog', 'public_html/blog' ),
			array( 'site.example.com', 'site.example.com' ),
			array( '..', false ),
			array( 'public_html/../../etc', false ),
			array( './public_html', false ),
			array( 'public_html//blog', false ),
			array( 'public html', false ),
			array( 'public_html/$(id)', false ),
			array( 'public_html/a;b', false ),
			array( "public_html/a\0b", false ),
			array( '', false ),
			array( '/', false ),
		);
	}

	private function assertHalts( int $status, callable $fn ): void {
		try {
			$fn();
		} catch ( WP_Stub_Halt $halt ) {
			$this->assertFalse( $halt->success );
			$this->assertSame( $status, $halt->status );
			return;
		}
		$this->fail( 'Expected the request to be refused with ' . $status );
	}
}
