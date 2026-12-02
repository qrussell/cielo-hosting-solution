<?php
/**
 * Admin page "WordPress Fleet" under the SkyHS menu: WordPress installs on
 * every WHM server, matched to hosting records and subscriptions, plus
 * (optional) SkyHS's own WordPress Sites manager for billed site records.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Admin_Fleet {

	const PAGE = 'cielohs-fleet';

	public static function init() {
		// SkyHS rebuilds its menu at priority 999; add ours after that.
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 1000 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_cielohs_admin_scan_server', array( __CLASS__, 'ajax_scan_server' ) );
	}

	public static function menu() {
		if ( ! self::tabs() ) {
			return;
		}
		add_submenu_page(
			'skyhshoso-dashboard',
			__( 'WordPress Fleet', 'cielo-hosting-solution' ),
			__( 'WordPress Fleet', 'cielo-hosting-solution' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The billed WordPress Sites tab: on in Cielo settings, and SkyHS has its
	 * WP Sites module loaded.
	 */
	public static function wp_sites_tab_enabled() {
		return Cielo_HS_Settings::get( 'fleet_wp_sites' )
			&& class_exists( 'SkyHSHOSO_WP_Site_Manager' )
			&& Cielo_HS_Settings::skyhs_wp_sites_on();
	}

	/** Tabs turned on in Cielo settings, as slug => label. */
	private static function tabs() {
		$tabs = array();
		if ( Cielo_HS_Settings::get( 'fleet_billing' ) ) {
			$tabs['billing'] = __( 'Database & Billing', 'cielo-hosting-solution' );
		}
		if ( Cielo_HS_Settings::get( 'fleet_live' ) ) {
			$tabs['fleet'] = __( 'Live Fleet', 'cielo-hosting-solution' );
		}
		if ( self::wp_sites_tab_enabled() ) {
			$tabs['wp-sites'] = __( 'Billed WP Sites', 'cielo-hosting-solution' );
		}
		return $tabs;
	}

	private static function current_tab() {
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( isset( $tabs[ $tab ] ) ) {
			return $tab;
		}
		$keys = array_keys( $tabs );
		return $keys ? $keys[0] : '';
	}

	public static function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		$tab = self::current_tab();
		if ( 'wp-sites' === $tab ) {
			self::enqueue_wp_sites();
			return;
		}
		if ( '' === $tab ) {
			return;
		}
		wp_enqueue_script( 'cielohs-admin-fleet', CIELOHS_URL . 'assets/js/cielohs-admin-fleet.js', array( 'jquery' ), CIELOHS_VERSION, true );
		wp_localize_script(
			'cielohs-admin-fleet',
			'cielohsFleet',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( Cielo_HS_Access::ADMIN_NONCE ),
				'servers'  => self::servers(),
				'accounts' => self::managed_accounts(),
				'i18n'     => array(
					'scanning'    => __( 'Scanning…', 'cielo-hosting-solution' ),
					'noServers'   => __( 'No servers yet. Add one under SkyHS > Servers.', 'cielo-hosting-solution' ),
					'noSites'     => __( 'No WordPress sites found on this server.', 'cielo-hosting-solution' ),
					'noManaged'   => __( 'No WordPress sites found on accounts that have a hosting record.', 'cielo-hosting-solution' ),
					'unreachable' => __( 'Server unreachable.', 'cielo-hosting-solution' ),
					'account'     => __( 'Account', 'cielo-hosting-solution' ),
					'domainsOnly' => __( 'WP Toolkit did not answer; showing domains, not checked for WordPress.', 'cielo-hosting-solution' ),
					'manage'      => __( 'Hosting record', 'cielo-hosting-solution' ),
					'noSub'       => __( 'No subscription linked', 'cielo-hosting-solution' ),
				),
			)
		);
	}

	/**
	 * SkyHS only loads its WP Sites assets on its own page, so load them here
	 * and print its subscription edit modal, which checks the page slug.
	 */
	private static function enqueue_wp_sites() {
		SkyHSHOSO_WP_Site_Manager::instance()->enqueue_scripts( 'skyhshoso-wp-sites' );
		if ( class_exists( 'SkyHSHOSO_Subscription_Admin' ) ) {
			$subs = SkyHSHOSO_Subscription_Admin::instance();
			$subs->enqueue_scripts( 'skyhshoso-wp-sites' );
			if ( method_exists( $subs, 'maybe_render_edit_modal' ) ) {
				add_action(
					'admin_footer',
					static function () use ( $subs ) {
						// phpcs:disable WordPress.Security.NonceVerification.Recommended -- page slug swap for SkyHS's own check.
						$page          = isset( $_GET['page'] ) ? $_GET['page'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
						$_GET['page'] = 'skyhshoso-wp-sites';
						$subs->maybe_render_edit_modal();
						if ( null === $page ) {
							unset( $_GET['page'] );
						} else {
							$_GET['page'] = $page;
						}
						// phpcs:enable
					}
				);
			}
		}
	}

	private static function servers() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'skyhshoso_server',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		) as $server ) {
			$out[] = array(
				'id'   => $server->ID,
				'name' => $server->post_title,
			);
		}
		return $out;
	}

	/**
	 * cPanel username => billing summary, for hosting records that have one.
	 */
	private static function managed_accounts() {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => 'skyhshoso_hosting',
				'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
				'posts_per_page' => -1,
			)
		);
		foreach ( $posts as $post ) {
			$user = (string) get_post_meta( $post->ID, 'skyhshoso_hosting_username', true );
			if ( '' === $user ) {
				continue;
			}
			$server_id = (int) get_post_meta( $post->ID, 'skyhshoso_server_id', true );
			$entry     = array(
				'hostingId' => $post->ID,
				'title'     => $post->post_title,
				'owner'     => '',
				'sub'       => '',
				'status'    => '',
				'product'   => '',
				'link'      => admin_url( 'admin.php?page=skyhshoso-hosting' ),
			);
			$owner = get_userdata( (int) $post->post_author );
			if ( $owner ) {
				$entry['owner'] = $owner->user_email;
			}
			$sub_id = (int) get_post_meta( $post->ID, 'skyhshoso_subscription_id', true );
			if ( $sub_id && function_exists( 'skyhshoso_get_subscription' ) ) {
				$sub = skyhshoso_get_subscription( $sub_id );
				if ( $sub ) {
					$entry['sub']    = '#' . $sub_id;
					$entry['status'] = $sub->get_status();
					if ( method_exists( $sub, 'get_product_id' ) && $sub->get_product_id() ) {
						$entry['product'] = get_the_title( $sub->get_product_id() );
					}
				}
			}
			$out[ $server_id . ':' . $user ] = $entry;
		}
		return $out;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = self::current_tab();
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WordPress Fleet', 'cielo-hosting-solution' ); ?></h1>
			<p><?php esc_html_e( 'WordPress installs found on your WHM servers. Data comes live from WP Toolkit on each server.', 'cielo-hosting-solution' ); ?></p>
			<h2 class="nav-tab-wrapper">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $slug, $url ) ); ?>" class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</h2>
			<?php if ( 'wp-sites' === $tab ) : ?>
				<?php SkyHSHOSO_WP_Site_Manager::instance()->render_page(); ?>
			</div>
				<?php
				return;
			endif;
			?>
			<p><button type="button" class="button button-primary" id="cielohs-fleet-refresh"><?php esc_html_e( 'Refresh', 'cielo-hosting-solution' ); ?></button></p>

			<?php if ( 'billing' === $tab ) : ?>
				<p class="description"><?php esc_html_e( 'Sites on cPanel accounts that have a hosting record, with the subscription that pays for them.', 'cielo-hosting-solution' ); ?></p>
				<table class="wp-list-table widefat fixed striped" id="cielohs-fleet-billing">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Site', 'cielo-hosting-solution' ); ?></th>
							<th><?php esc_html_e( 'cPanel account', 'cielo-hosting-solution' ); ?></th>
							<th><?php esc_html_e( 'Server', 'cielo-hosting-solution' ); ?></th>
							<th><?php esc_html_e( 'Owner', 'cielo-hosting-solution' ); ?></th>
							<th><?php esc_html_e( 'Subscription', 'cielo-hosting-solution' ); ?></th>
							<th><?php esc_html_e( 'Hosting record', 'cielo-hosting-solution' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			<?php else : ?>
				<div id="cielohs-fleet-live"></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Every WordPress install on one server.
	 */
	public static function ajax_scan_server() {
		Cielo_HS_Access::verify_admin_request();
		$server_id = isset( $_POST['server_id'] ) ? absint( wp_unslash( $_POST['server_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.

		$installs = Cielo_HS_WHM::wpt_installations( $server_id );
		if ( ! is_wp_error( $installs ) ) {
			$sites = array();
			foreach ( $installs as $inst ) {
				$sites[] = array(
					'url'     => $inst['url'],
					'account' => $inst['owner'],
				);
			}
			wp_send_json_success(
				array(
					'sites'    => $sites,
					'verified' => true,
				)
			);
		}

		// Fallback without WP Toolkit: list main and addon domains.
		$api = Cielo_HS_WHM::api_for_server( $server_id );
		if ( is_wp_error( $api ) ) {
			wp_send_json_error( array( 'message' => $api->get_error_message() ) );
		}
		$res = $api->call( 'get_domain_info', array( 'api.version' => 1 ) );
		if ( empty( $res['data']['domains'] ) || ! is_array( $res['data']['domains'] ) ) {
			wp_send_json_error( array( 'message' => $installs->get_error_message() ) );
		}
		$sites = array();
		foreach ( $res['data']['domains'] as $d ) {
			if ( isset( $d['domain_type'], $d['domain'], $d['user'] ) && in_array( $d['domain_type'], array( 'main', 'addon' ), true ) ) {
				$sites[] = array(
					'url'     => 'https://' . $d['domain'],
					'account' => $d['user'],
				);
			}
		}
		wp_send_json_success(
			array(
				'sites'    => $sites,
				'verified' => false,
			)
		);
	}
}
