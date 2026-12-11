<?php
use PHPUnit\Framework\TestCase;

/**
 * Cielo_HS_WHM: server credentials, the cPanel account behind a SkyHS
 * hosting record (including the 1.x re-link in check_account), and the
 * WP Toolkit REST calls.
 */
final class WHMTest extends TestCase {

	const SERVER  = 50;
	const HOSTING = 100;

	protected function setUp(): void {
		WP_Stub::reset();
		WP_Stub::add_post(
			self::SERVER,
			'skyhshoso_server',
			1,
			'publish',
			array(
				'_skyhshoso_whm_host'    => 'https://whm.example:2087/',
				'_skyhshoso_whm_user_id' => 'root',
				'_skyhshoso_whm_token'   => 'WHMTOKEN',
				'_skyhshoso_server_ip'   => '203.0.113.5',
			)
		);
		WP_Stub::add_post(
			self::HOSTING,
			'skyhshoso_hosting',
			10,
			'publish',
			array(
				'skyhshoso_hosting_username' => 'alice',
				'skyhshoso_server_id'        => (string) self::SERVER,
				'skyhshoso_hosting_domain'   => 'Alice.example',
			)
		);
	}

	private static function summary( ?string $user ): array {
		return $user
			? array( 'metadata' => array( 'result' => 1 ), 'data' => array( 'acct' => array( array( 'user' => $user ) ) ) )
			: array( 'metadata' => array( 'result' => 0, 'reason' => 'Account does not exist.' ) );
	}

	/** @dataProvider hosts */
	public function test_clean_host( string $raw, string $expected ): void {
		$this->assertSame( $expected, Cielo_HS_WHM::clean_host( $raw ) );
	}

	public function hosts(): array {
		return array(
			array( 'whm.example', 'whm.example' ),
			array( ' https://whm.example:2087/ ', 'whm.example' ),
			array( 'HTTP://whm.example/cpsess123/', 'whm.example' ),
			array( 'whm.example?x=1', 'whm.example' ),
			array( '203.0.113.5:2087', '203.0.113.5' ),
		);
	}

	public function test_server_credentials(): void {
		$this->assertSame(
			array( 'host' => 'whm.example', 'user' => 'root', 'token' => 'WHMTOKEN' ),
			Cielo_HS_WHM::server_credentials( self::SERVER )
		);
	}

	public function test_server_credentials_refuse_other_posts_and_missing_values(): void {
		$this->assertSame( 'cielohs_no_server', Cielo_HS_WHM::server_credentials( self::HOSTING )->get_error_code() );
		$this->assertSame( 'cielohs_no_server', Cielo_HS_WHM::server_credentials( 0 )->get_error_code() );
		update_post_meta( self::SERVER, '_skyhshoso_whm_token', '' );
		$this->assertSame( 'cielohs_server_creds', Cielo_HS_WHM::server_credentials( self::SERVER )->get_error_code() );
	}

	public function test_api_for_server_passes_the_credentials_to_skyhs(): void {
		$api = Cielo_HS_WHM::api_for_server( self::SERVER );
		$this->assertInstanceOf( SkyHSHOSO_WHM_API::class, $api );
		$this->assertSame( array( 'root', 'WHMTOKEN', 'whm.example' ), $api->args );
	}

	public function test_server_ip_prefers_the_saved_ip_then_an_ip_host(): void {
		$this->assertSame( '203.0.113.5', Cielo_HS_WHM::server_ip( self::SERVER ) );
		update_post_meta( self::SERVER, '_skyhshoso_server_ip', 'not-an-ip' );
		update_post_meta( self::SERVER, '_skyhshoso_whm_host', '198.51.100.7' );
		$this->assertSame( '198.51.100.7', Cielo_HS_WHM::server_ip( self::SERVER ) );
	}

	/* -- The account behind a hosting record ----------------------------- */

	public function test_for_hosting_uses_the_saved_account(): void {
		SkyHSHOSO_WHM_API::$preset = array( 'call:accountsummary' => array( self::summary( 'alice' ) ) );
		$account                   = Cielo_HS_WHM::for_hosting( self::HOSTING );
		$this->assertSame( 'alice', $account['username'] );
		$this->assertSame( self::SERVER, $account['server_id'] );
		$this->assertSame( 'Alice.example', $account['domain'] );
		$this->assertInstanceOf( Cielo_HS_CPanel_Via_WHM::class, $account['session'] );
		$this->assertSame( '203.0.113.5', $account['session']->server_ip() );

		// Checked once, then remembered for an hour.
		Cielo_HS_WHM::for_hosting( self::HOSTING );
		$this->assertCount( 1, SkyHSHOSO_WHM_API::$made[0]->calls_to( 'call:accountsummary' ) );
		$this->assertCount( 0, SkyHSHOSO_WHM_API::$made[1]->calls_to( 'call:accountsummary' ) );
	}

	public function test_for_hosting_needs_a_provisioned_account(): void {
		update_post_meta( self::HOSTING, 'skyhshoso_hosting_username', '' );
		$this->assertSame( 'cielohs_not_provisioned', Cielo_HS_WHM::for_hosting( self::HOSTING )->get_error_code() );
	}

	public function test_missing_account_is_relinked_to_the_one_owning_the_domain(): void {
		SkyHSHOSO_WHM_API::$preset = array(
			'call:accountsummary' => array(
				function ( $p ) {
					if ( isset( $p['user'] ) ) {
						return WHMTest::summary_for( 'user', $p['user'] );
					}
					return WHMTest::summary_for( 'domain', $p['domain'] );
				},
			),
		);
		$account = Cielo_HS_WHM::for_hosting( self::HOSTING );
		$this->assertSame( 'alice2', $account['username'] );
		$this->assertSame( 'alice2', get_post_meta( self::HOSTING, 'skyhshoso_hosting_username', true ) );
		$this->assertSame( 'alice', get_post_meta( self::HOSTING, '_cielohs_previous_username', true ) );
		$domain_calls = array_filter( SkyHSHOSO_WHM_API::$made[0]->calls_to( 'call:accountsummary' ), function ( $c ) {
			return isset( $c[1]['domain'] );
		} );
		$this->assertSame( 'alice.example', array_values( $domain_calls )[0][1]['domain'], 'The domain is cleaned before it is sent' );
	}

	/** Test double for accountsummary: only alice2 exists, and owns alice.example. */
	public static function summary_for( string $by, string $value ): array {
		if ( 'user' === $by ) {
			return self::summary( 'alice2' === $value ? 'alice2' : null );
		}
		return self::summary( 'alice.example' === $value ? 'alice2' : null );
	}

	public function test_missing_account_with_no_match_is_an_error_and_changes_nothing(): void {
		SkyHSHOSO_WHM_API::$preset = array( 'call:accountsummary' => array( self::summary( null ) ) );
		$res                       = Cielo_HS_WHM::for_hosting( self::HOSTING );
		$this->assertSame( 'cielohs_no_account', $res->get_error_code() );
		$this->assertSame( 'alice', get_post_meta( self::HOSTING, 'skyhshoso_hosting_username', true ) );
	}

	public function test_domain_owned_by_several_accounts_is_not_relinked(): void {
		SkyHSHOSO_WHM_API::$preset = array(
			'call:accountsummary' => array(
				function ( $p ) {
					return isset( $p['user'] )
						? WHMTest::summary_for( 'user', 'nobody' )
						: array( 'metadata' => array( 'result' => 1 ), 'data' => array( 'acct' => array( array( 'user' => 'a1' ), array( 'user' => 'a2' ) ) ) );
				},
			),
		);
		$this->assertSame( 'cielohs_no_account', Cielo_HS_WHM::for_hosting( self::HOSTING )->get_error_code() );
		$this->assertSame( 'alice', get_post_meta( self::HOSTING, 'skyhshoso_hosting_username', true ) );
	}

	public function test_unreachable_server_keeps_the_saved_account(): void {
		$account = Cielo_HS_WHM::for_hosting( self::HOSTING );
		$this->assertSame( 'alice', $account['username'] );
		$this->assertSame( array(), WP_Stub::$transients, 'An unchecked account must not be remembered as checked' );
	}

	/* -- WP Toolkit ------------------------------------------------------ */

	public function test_wpt_request_sends_whm_auth_and_json(): void {
		WP_Stub::$http[] = wp_stub_response( 200, array( 'ok' => true ) );
		$this->assertSame( array( 'ok' => true ), Cielo_HS_WHM::wpt_request( self::SERVER, 'POST', '/installations', array( 'a' => 1 ) ) );
		$req = WP_Stub::$http_log[0];
		$this->assertSame( 'https://whm.example:2087/cgi/wpt/index.php/v1/installations', $req['url'] );
		$this->assertSame( 'whm root:WHMTOKEN', $req['args']['headers']['Authorization'] );
		$this->assertSame( 'application/json', $req['args']['headers']['Content-Type'] );
		$this->assertSame( '{"a":1}', $req['args']['body'] );
		$this->assertTrue( $req['args']['sslverify'] );
	}

	public function test_wpt_request_errors_carry_the_message(): void {
		WP_Stub::$http[] = wp_stub_response( 403, array( 'meta' => array( 'message' => 'WP Toolkit is not licensed' ) ) );
		$res             = Cielo_HS_WHM::wpt_request( self::SERVER, 'GET', 'installations' );
		$this->assertSame( 'cielohs_wpt_http', $res->get_error_code() );
		$this->assertStringContainsString( '403', $res->get_error_message() );
		$this->assertStringContainsString( 'WP Toolkit is not licensed', $res->get_error_message() );
	}

	public function test_wpt_installations_filters_by_owner_and_normalises(): void {
		WP_Stub::$http[] = wp_stub_response(
			200,
			array(
				array( 'id' => '3', 'websiteUrl' => 'https://alice.example/', 'path' => '/public_html', 'ownerName' => 'alice' ),
				array( 'id' => 4, 'url' => 'https://bob.example', 'owner' => array( 'login' => 'bob' ) ),
				array( 'id' => 5, 'ownerName' => 'alice' ),
				'junk',
			)
		);
		$this->assertSame(
			array( array( 'id' => 3, 'url' => 'https://alice.example', 'path' => '/public_html', 'owner' => 'alice' ) ),
			Cielo_HS_WHM::wpt_installations( self::SERVER, 'alice' )
		);

		WP_Stub::$http[] = wp_stub_response( 200, array( 'installations' => array( array( 'id' => 4, 'url' => 'https://bob.example', 'owner' => array( 'login' => 'bob' ) ) ) ) );
		$this->assertSame( 'bob', Cielo_HS_WHM::wpt_installations( self::SERVER )[0]['owner'] );
	}
}
