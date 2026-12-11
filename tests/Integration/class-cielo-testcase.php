<?php
/**
 * Shared helpers for the integration tests.
 *
 * @package Cielo_Hosting_Solution
 */

/**
 * Base test case.
 */
abstract class Cielo_TestCase extends WP_UnitTestCase {

	/**
	 * A client (WooCommerce customer) account.
	 *
	 * @return int
	 */
	protected function client() {
		return self::factory()->user->create( array( 'role' => 'customer' ) );
	}

	/**
	 * A SkyHS hosting plan owned by $owner, set up on a server that is not
	 * reachable (no WHM calls succeed in tests).
	 *
	 * @param int $owner User ID.
	 * @return int
	 */
	protected function hosting( $owner ) {
		$server = self::factory()->post->create(
			array(
				'post_type'   => 'skyhshoso_server',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $server, '_skyhshoso_whm_host', 'whm.invalid' );
		update_post_meta( $server, '_skyhshoso_whm_user_id', 'root' );
		update_post_meta( $server, '_skyhshoso_whm_token', 'token' );

		$id = self::factory()->post->create(
			array(
				'post_type'   => 'skyhshoso_hosting',
				'post_status' => 'publish',
				'post_author' => $owner,
				'post_title'  => 'Plan of ' . $owner,
			)
		);
		update_post_meta( $id, 'skyhshoso_hosting_username', 'user' . $owner );
		update_post_meta( $id, 'skyhshoso_server_id', $server );
		update_post_meta( $id, 'skyhshoso_hosting_domain', 'client' . $owner . '.example' );
		return $id;
	}

	/**
	 * The SkyHS client dashboard for the current user, on one tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Other query arguments.
	 * @return string
	 */
	protected function dashboard( $tab, array $args = array() ) {
		$_GET = array_merge( array( 'tab' => $tab ), $args );
		$html = do_shortcode( '[skyhshoso_dashboard]' );
		$_GET = array();
		return $html;
	}
}
