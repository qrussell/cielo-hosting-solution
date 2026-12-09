<?php
/**
 * Bootstrap: checks that SkyHS is present, then loads the add-on modules.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Plugin {

	/** @var string[] Problems that stop the add-on from loading. */
	private static $blockers = array();

	/** @var bool Whether the patched SkyHS hooks are available. */
	private static $has_hooks = false;

	public static function boot() {
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );

		if ( ! defined( 'SKYHSHOSO_VERSION' ) || ! class_exists( 'SkyHSHOSO_WHM_API' ) ) {
			self::$blockers[] = __( 'Cielo Hosting Solution needs the SkyHS plugin (skyhs-hosting-solution) to be installed and active.', 'cielo-hosting-solution' );
			return;
		}
		if ( version_compare( SKYHSHOSO_VERSION, CIELOHS_MIN_SKYHS, '<' ) ) {
			self::$blockers[] = sprintf(
				/* translators: 1: required SkyHS version, 2: installed SkyHS version. */
				__( 'Cielo Hosting Solution needs SkyHS %1$s or later; this site has %2$s.', 'cielo-hosting-solution' ),
				CIELOHS_MIN_SKYHS,
				SKYHSHOSO_VERSION
			);
			return;
		}

		self::$has_hooks = defined( 'SKYHSHOSO_CIELO_HOOKS' ) && (int) SKYHSHOSO_CIELO_HOOKS >= CIELOHS_SKYHS_HOOKS;

		$dir = CIELOHS_DIR . 'includes/';
		require_once $dir . 'class-cielohs-skyhs-patcher.php';
		Cielo_HS_SkyHS_Patcher::init();
		require_once $dir . 'class-cielohs-access.php';
		require_once $dir . 'class-cielohs-settings.php';
		require_once $dir . 'class-cielohs-whm.php';
		require_once $dir . 'class-cielohs-cpanel-client.php';
		require_once $dir . 'class-cielohs-provisioning.php';
		require_once $dir . 'class-cielohs-client-sites.php';
		require_once $dir . 'class-cielohs-external-cpanel.php';
		require_once $dir . 'class-cielohs-client-tab.php';
		require_once $dir . 'class-cielohs-paypal-cart.php';
		require_once $dir . 'admin/class-cielohs-admin-fleet.php';
		require_once $dir . 'class-cielohs-migration.php';

		Cielo_HS_Settings::init();
		Cielo_HS_Provisioning::init();
		Cielo_HS_Client_Sites::init();
		Cielo_HS_External_CPanel::init();
		Cielo_HS_Client_Tab::init();
		Cielo_HS_PayPal_Cart::init();
		Cielo_HS_Admin_Fleet::init();
		Cielo_HS_Migration::init();

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend' ), 20 );
	}

	public static function has_skyhs_hooks() {
		return self::$has_hooks;
	}

	public static function admin_notices() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		foreach ( self::$blockers as $message ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
		}
		if ( empty( self::$blockers ) && ! self::$has_hooks ) {
			echo '<div class="notice notice-warning"><p>';
			esc_html_e( 'Cielo Hosting Solution: this SkyHS copy does not have the current Cielo hooks, so the client dashboard panels and the All WordPress Sites tab will not appear.', 'cielo-hosting-solution' );
			echo '</p>';
			Cielo_HS_SkyHS_Patcher::render_box();
			echo '<p></p></div>';
		}
	}

	/**
	 * Load the client dashboard script on the SkyHS dashboard page only.
	 */
	public static function enqueue_frontend() {
		if ( ! is_user_logged_in() || ! self::is_dashboard_page() ) {
			return;
		}
		wp_enqueue_style( 'cielohs-dashboard', CIELOHS_URL . 'assets/css/cielohs-dashboard.css', array(), CIELOHS_VERSION );
		wp_enqueue_script( 'cielohs-dashboard', CIELOHS_URL . 'assets/js/cielohs-dashboard.js', array( 'jquery' ), CIELOHS_VERSION, true );
		wp_localize_script(
			'cielohs-dashboard',
			'cielohsDashboard',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( Cielo_HS_Access::CLIENT_NONCE ),
				'cpanelLogin' => (bool) Cielo_HS_Settings::get( 'cpanel_login' ),
				'i18n'        => array(
					'wpAdmin'      => __( 'WP Admin', 'cielo-hosting-solution' ),
					'cpanel'       => __( 'cPanel', 'cielo-hosting-solution' ),
					'changeDomain' => __( 'Change domain', 'cielo-hosting-solution' ),
					'site'         => __( 'Site', 'cielo-hosting-solution' ),
					'plan'         => __( 'Hosting plan', 'cielo-hosting-solution' ),
					'createAccount' => __( 'Create the cPanel account', 'cielo-hosting-solution' ),
					'confirmCreate' => __( 'Create the cPanel account for this plan now? The plan owner gets the login by email.', 'cielo-hosting-solution' ),
					'scanDetails'  => __( 'Scan details (admins only)', 'cielo-hosting-solution' ),
					'noSitesAny'   => __( 'No WordPress sites on your hosting plans yet.', 'cielo-hosting-solution' ),
					'working'      => __( 'Working…', 'cielo-hosting-solution' ),
					'scanning'     => __( 'Looking for WordPress sites…', 'cielo-hosting-solution' ),
					'noSites'      => __( 'No WordPress sites found on this account yet.', 'cielo-hosting-solution' ),
					'error'        => __( 'Something went wrong. Please try again.', 'cielo-hosting-solution' ),
					'confirmRemove' => __( 'Remove this cPanel connection? Nothing is deleted on the cPanel server.', 'cielo-hosting-solution' ),
					'newDomain'    => __( 'New domain for this site (for example example.com):', 'cielo-hosting-solution' ),
					'popupBlocked' => __( 'Your browser blocked the new tab. Allow pop-ups for this site and try again.', 'cielo-hosting-solution' ),
				),
			)
		);
	}

	/**
	 * Same test SkyHS uses: the configured dashboard page, or a page with the shortcode.
	 */
	private static function is_dashboard_page() {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_post();
		if ( ! $post ) {
			return false;
		}
		$options = get_option( 'skyhshoso_settings_group', array() );
		if ( ! empty( $options['dashboard_page'] ) && (int) $options['dashboard_page'] === (int) $post->ID ) {
			return true;
		}
		return has_shortcode( (string) $post->post_content, 'skyhshoso_dashboard' );
	}
}
