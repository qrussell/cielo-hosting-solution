<?php
/**
 * The SkyHS client dashboard with Cielo's tab and panels, rendered by the real
 * (patched) SkyHS shortcode. Runs with the default theme and, in the
 * integration-divi CI job, under Divi 4 and Divi 5.
 *
 * @package Cielo_Hosting_Solution
 */

/**
 * Client dashboard.
 */
class DashboardTest extends Cielo_TestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function tear_down() {
		delete_option( Cielo_HS_Settings::OPTION );
		parent::tear_down();
	}

	public function test_wordpress_tab_lists_the_clients_plans() {
		$client = $this->client();
		$this->hosting( $client );
		wp_set_current_user( $client );

		$html = $this->dashboard( Cielo_HS_Client_Tab::TAB );
		$this->assertStringContainsString( 'cielohs-all-sites', $html, 'Cielo tab content rendered inside the SkyHS dashboard' );
		$this->assertStringContainsString( 'All WordPress Sites', $html, 'SkyHS shows the Cielo tab title from skyhshoso_dashboard_tabs' );
		$this->assertStringContainsString( 'Plan of ' . $client, $html );
	}

	public function test_wordpress_tab_does_not_show_another_clients_plans() {
		$other = $this->client();
		$this->hosting( $other );
		$client = $this->client();
		$this->hosting( $client );
		wp_set_current_user( $client );

		$html = $this->dashboard( Cielo_HS_Client_Tab::TAB );
		$this->assertStringContainsString( 'Plan of ' . $client, $html );
		$this->assertStringNotContainsString( 'Plan of ' . $other, $html );
	}

	public function test_invited_user_sees_the_owners_plans() {
		$owner = $this->client();
		$this->hosting( $owner );
		$invited = $this->client();
		update_user_meta( $invited, 'skyhshoso_invited_by', array( $owner ) );
		wp_set_current_user( $invited );

		$this->assertStringContainsString( 'Plan of ' . $owner, $this->dashboard( Cielo_HS_Client_Tab::TAB ) );
	}

	/**
	 * SkyHS itself sends logged-out visitors to the login page, so this
	 * calls Cielo's tab and menu hooks directly.
	 */
	public function test_logged_out_visitors_get_no_cielo_content() {
		$this->hosting( $this->client() );
		wp_set_current_user( 0 );
		ob_start();
		do_action( 'skyhshoso_dashboard_tab_' . Cielo_HS_Client_Tab::TAB );
		$this->assertSame( '', trim( ob_get_clean() ) );
		$this->assertNotContains( Cielo_HS_Client_Tab::TAB, wp_list_pluck( SkyHSHOSO_Customize::get_dashboard_nav_items(), 'id' ) );
	}

	public function test_tab_switched_off_in_settings() {
		update_option( Cielo_HS_Settings::OPTION, array( 'client_tab' => 0 ) );
		wp_set_current_user( $this->client() );
		$this->assertNotContains( Cielo_HS_Client_Tab::TAB, wp_list_pluck( SkyHSHOSO_Customize::get_dashboard_nav_items(), 'id' ) );
		$this->assertStringNotContainsString( 'cielohs-all-sites', $this->dashboard( Cielo_HS_Client_Tab::TAB ) );
	}

	public function test_hosting_detail_shows_the_cielo_panel_for_the_owner_only() {
		$owner = $this->client();
		$plan  = $this->hosting( $owner );

		wp_set_current_user( $owner );
		$this->assertStringContainsString( 'cielohs-', $this->dashboard( 'skyhshoso_hosting', array( 'hosting_id' => $plan ) ), 'skyhshoso_hosting_detail_after renders the Cielo panel' );

		wp_set_current_user( $this->client() );
		$this->assertStringNotContainsString( 'cielohs-card', $this->dashboard( 'skyhshoso_hosting', array( 'hosting_id' => $plan ) ) );
	}

	public function test_dashboard_page_loads_the_cielo_script_with_a_nonce() {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[skyhshoso_dashboard]',
			)
		);
		wp_set_current_user( $this->client() );
		$this->go_to( get_permalink( $page ) );
		do_action( 'wp_enqueue_scripts' );

		$this->assertTrue( wp_script_is( 'cielohs-dashboard', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'cielohs-dashboard', 'enqueued' ) );
		$data = wp_scripts()->get_data( 'cielohs-dashboard', 'data' );
		$this->assertStringContainsString( wp_create_nonce( Cielo_HS_Access::CLIENT_NONCE ), (string) $data );
	}

	public function test_other_pages_do_not_load_the_cielo_script() {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		wp_set_current_user( $this->client() );
		$this->go_to( get_permalink( $page ) );
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_script_is( 'cielohs-dashboard', 'enqueued' ) );
	}
}
