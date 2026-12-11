<?php
/**
 * Cielo loads on top of WooCommerce and a SkyHS it patched itself, and every
 * Cielo hook is reachable from SkyHS.
 *
 * @package Cielo_Hosting_Solution
 */

/**
 * Loading and patching.
 */
class LoadTest extends Cielo_TestCase {

	public function test_woocommerce_skyhs_and_cielo_are_loaded() {
		$this->assertTrue( class_exists( 'WooCommerce' ) );
		$this->assertTrue( defined( 'SKYHSHOSO_VERSION' ), 'SkyHS loaded' );
		$this->assertTrue( class_exists( 'SkyHSHOSO_WHM_API' ), 'SkyHS loaded its includes (it does so only with WooCommerce active)' );
		$this->assertTrue( defined( 'CIELOHS_VERSION' ) );
		$this->assertTrue( class_exists( 'Cielo_HS_Client_Tab' ), 'Cielo booted its modules' );
		$this->assertTrue( version_compare( SKYHSHOSO_VERSION, CIELOHS_MIN_SKYHS, '>=' ) );
	}

	public function test_activation_patched_stock_skyhs() {
		$this->assertTrue( $GLOBALS['cielo_test_patch_result'], is_wp_error( $GLOBALS['cielo_test_patch_result'] ) ? $GLOBALS['cielo_test_patch_result']->get_error_message() : '' );
		$this->assertSame( 'patched', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertTrue( defined( 'SKYHSHOSO_CIELO_HOOKS' ) );
		$this->assertSame( CIELOHS_SKYHS_HOOKS, (int) SKYHSHOSO_CIELO_HOOKS );
		$this->assertTrue( Cielo_HS_Plugin::has_skyhs_hooks() );
	}

	public function test_undo_and_patch_again_on_the_real_files() {
		$main  = SKYHSHOSO_PLUGIN_DIR . 'skyhs-hosting-solution.php';
		$after = md5_file( $main );

		$this->assertTrue( Cielo_HS_SkyHS_Patcher::undo() );
		$this->assertSame( 'ready', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertStringNotContainsString( 'SKYHSHOSO_CIELO_HOOKS', file_get_contents( $main ) );

		$this->assertTrue( Cielo_HS_SkyHS_Patcher::apply() );
		$this->assertSame( 'patched', Cielo_HS_SkyHS_Patcher::status()['state'] );
		$this->assertSame( $after, md5_file( $main ) );
	}

	/**
	 * Each hook Cielo listens to, and the SkyHS call that fires it.
	 */
	public function test_cielo_listens_on_every_skyhs_hook() {
		foreach ( array(
			'skyhshoso_dashboard_tabs',
			'skyhshoso_dashboard_nav_items',
			'skyhshoso_dashboard_tab_cielo_sites',
			'skyhshoso_hosting_detail_after',
			'skyhshoso_hosting_tab_before_list',
			'skyhshoso_new_account_args',
			'skyhshoso_settings_tabs',
			'skyhshoso_settings_tab_cielo',
			'skyhshoso_subscription_created',
			'skyhshoso_subscription_status_updated',
		) as $hook ) {
			$this->assertNotFalse( has_filter( $hook ), "Cielo is not hooked on $hook" );
		}
	}

	public function test_skyhs_menu_and_settings_include_cielo() {
		wp_set_current_user( $this->client() );
		$ids = wp_list_pluck( SkyHSHOSO_Customize::get_dashboard_nav_items(), 'id' );
		$this->assertContains( Cielo_HS_Client_Tab::TAB, $ids, 'SkyHS dashboard menu has the Cielo WordPress tab' );

		$tabs = apply_filters( 'skyhshoso_settings_tabs', array() );
		$this->assertArrayHasKey( 'cielo', $tabs );
	}

	public function test_cielo_post_types_are_registered() {
		$this->assertTrue( post_type_exists( Cielo_HS_Client_Sites::POST_TYPE ) );
		$this->assertTrue( post_type_exists( Cielo_HS_External_CPanel::POST_TYPE ) );
	}
}
