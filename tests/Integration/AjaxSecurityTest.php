<?php
/**
 * Every Cielo AJAX action, called through WordPress's real admin-ajax
 * handling: none is open to logged-out visitors, none runs without the right
 * nonce, and none acts on another client's hosting plan or cPanel account.
 *
 * @package Cielo_Hosting_Solution
 */

/**
 * AJAX access checks.
 *
 * @group ajax
 */
class AjaxSecurityTest extends WP_Ajax_UnitTestCase {

	/** Actions that need an admin and the admin nonce. */
	const ADMIN_ACTIONS = array( 'cielohs_admin_scan_server', 'cielohs_sync_wpt_sets' );

	/**
	 * Every wp_ajax_cielohs_* action registered.
	 *
	 * @return string[]
	 */
	private function actions() {
		global $wp_filter;
		$out = array();
		foreach ( array_keys( $wp_filter ) as $hook ) {
			if ( 0 === strpos( $hook, 'wp_ajax_cielohs_' ) ) {
				$out[] = substr( $hook, strlen( 'wp_ajax_' ) );
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * Run an action; returns [ 'stop' => die message ] or [ 'json' => decoded response ].
	 *
	 * @param string $action Action name.
	 * @return array
	 */
	private function call( $action ) {
		$this->_last_response = '';
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieStopException $e ) {
			return array( 'stop' => $e->getMessage() );
		} catch ( WPAjaxDieContinueException $e ) {
			return array( 'json' => json_decode( $this->_last_response, true ) );
		}
		return array( 'json' => json_decode( $this->_last_response, true ) );
	}

	private function assertRefused( array $result, $why ) {
		if ( isset( $result['stop'] ) ) {
			$this->assertSame( '-1', $result['stop'], $why );
			return;
		}
		$this->assertIsArray( $result['json'], $why . ': no JSON answer' );
		$this->assertFalse( $result['json']['success'], $why );
	}

	public function test_all_actions_are_found() {
		$this->assertGreaterThanOrEqual( 16, count( $this->actions() ), implode( ', ', $this->actions() ) );
	}

	public function test_no_action_is_open_to_logged_out_visitors() {
		global $wp_filter;
		$open = array_filter(
			array_keys( $wp_filter ),
			static function ( $hook ) {
				return 0 === strpos( $hook, 'wp_ajax_nopriv_cielohs' );
			}
		);
		$this->assertSame( array(), array_values( $open ) );
	}

	public function test_every_action_needs_a_valid_nonce() {
		$client = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $client );
		foreach ( $this->actions() as $action ) {
			$_POST = array(
				'nonce'      => 'not-a-nonce',
				'hosting_id' => '1',
				'ext_id'     => '1',
			);
			$_REQUEST = $_POST;
			$this->assertSame( array( 'stop' => '-1' ), $this->call( $action ), "$action ran without a valid nonce" );
		}
	}

	public function test_client_actions_refuse_another_clients_records() {
		$owner = self::factory()->user->create( array( 'role' => 'customer' ) );
		$plan  = self::factory()->post->create(
			array(
				'post_type'   => 'skyhshoso_hosting',
				'post_status' => 'publish',
				'post_author' => $owner,
			)
		);
		update_post_meta( $plan, 'skyhshoso_hosting_username', 'owner1' );
		$ext = self::factory()->post->create(
			array(
				'post_type'   => Cielo_HS_External_CPanel::POST_TYPE,
				'post_status' => 'publish',
				'post_author' => $owner,
			)
		);

		$intruder = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $intruder );
		$nonce = wp_create_nonce( Cielo_HS_Access::CLIENT_NONCE );

		foreach ( array_diff( $this->actions(), self::ADMIN_ACTIONS, array( 'cielohs_ext_add' ) ) as $action ) {
			$_POST    = array(
				'nonce'      => $nonce,
				'hosting_id' => (string) $plan,
				'ext_id'     => (string) $ext,
				'site_url'   => 'https://owner1.example',
				'domain'     => 'owner1.example',
				'new_domain' => 'evil.example',
			);
			$_REQUEST = $_POST;
			$result   = $this->call( $action );
			$this->assertRefused( $result, "$action acted on another client's record" );
			if ( isset( $result['json']['data']['message'] ) ) {
				$this->assertStringContainsString( 'do not have access', $result['json']['data']['message'], $action );
			}
		}
		$this->assertSame( 'publish', get_post_status( $ext ), 'cielohs_ext_remove must not remove another client\'s account' );
	}

	public function test_admin_actions_refuse_clients_even_with_the_admin_nonce() {
		$client = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $client );
		foreach ( self::ADMIN_ACTIONS as $action ) {
			$_POST    = array( 'nonce' => wp_create_nonce( Cielo_HS_Access::ADMIN_NONCE ) );
			$_REQUEST = $_POST;
			$this->assertRefused( $this->call( $action ), "$action ran for a client" );
		}
	}
}
