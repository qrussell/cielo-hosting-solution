<?php
/**
 * Cielo's client dashboard on a site using the real Divi theme. Runs only when
 * Divi is installed and active (CIELO_TEST_THEME=Divi), which the
 * integration-divi CI job does with Divi 4 and Divi 5 from the private
 * lab/wp-test-fixtures project. The rest of the integration suite also runs
 * under Divi in that job.
 *
 * @package Cielo_Hosting_Solution
 */

/**
 * Real Divi.
 */
class DiviTest extends Cielo_TestCase {

	public function set_up() {
		parent::set_up();
		if ( 'Divi' !== get_template() ) {
			$this->markTestSkipped( 'Divi is not installed: run with CIELO_TEST_THEME=Divi (see tests/README.md).' );
		}
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * What Divi loaded, for failure messages.
	 *
	 * @return string
	 */
	private function divi_state() {
		return wp_json_encode(
			array(
				'divi_version'     => wp_get_theme( 'Divi' )->get( 'Version' ),
				'et_builder_ready' => did_action( 'et_builder_ready' ),
				'd5_enabled'       => function_exists( 'et_builder_d5_enabled' ) ? et_builder_d5_enabled() : null,
				'et_pb_text'       => shortcode_exists( 'et_pb_text' ),
			)
		);
	}

	/**
	 * A page whose content is the dashboard shortcode inside a Divi layout.
	 *
	 * @return int
	 */
	private function divi_page() {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text][skyhshoso_dashboard][/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]',
			)
		);
	}

	public function test_divi_is_active() {
		$this->assertSame( 'Divi', get_template() );
		$this->assertTrue( function_exists( 'et_setup_theme' ) || defined( 'ET_CORE_VERSION' ), 'Divi\'s code is loaded. ' . $this->divi_state() );
	}

	public function test_dashboard_in_a_divi_layout_shows_the_cielo_tab() {
		$client = $this->client();
		$this->hosting( $client );
		wp_set_current_user( $client );
		$page = $this->divi_page();
		$this->go_to( add_query_arg( 'tab', Cielo_HS_Client_Tab::TAB, get_permalink( $page ) ) );
		$_GET['tab'] = Cielo_HS_Client_Tab::TAB;

		$html = apply_filters( 'the_content', get_post_field( 'post_content', $page ) );
		$_GET = array();
		$this->assertStringContainsString( 'cielohs-all-sites', $html, $this->divi_state() );
		$this->assertStringContainsString( 'Plan of ' . $client, $html );
	}

	public function test_cielo_script_loads_on_a_divi_dashboard_page() {
		wp_set_current_user( $this->client() );
		$this->go_to( get_permalink( $this->divi_page() ) );
		do_action( 'wp_enqueue_scripts' );
		$this->assertTrue( wp_script_is( 'cielohs-dashboard', 'enqueued' ), $this->divi_state() );
		$this->assertTrue( wp_style_is( 'cielohs-dashboard', 'enqueued' ) );
	}
}
