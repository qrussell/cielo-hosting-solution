<?php
/**
 * Client dashboard "All WordPress Sites" tab: every WordPress site the
 * client can reach, across their hosting accounts, connected external cPanel
 * accounts and SkyHS billed site plans. Also decides whether SkyHS's own
 * billed "WP Sites" menu item shows.
 *
 * Needs SkyHS hooks version 2 (skyhshoso_dashboard_tabs and
 * skyhshoso_dashboard_nav_items).
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Client_Tab {

	const TAB = 'cielo_sites';

	public static function init() {
		add_filter( 'skyhshoso_dashboard_tabs', array( __CLASS__, 'register_tab' ) );
		add_filter( 'skyhshoso_dashboard_nav_items', array( __CLASS__, 'nav_items' ) );
		add_action( 'skyhshoso_dashboard_tab_' . self::TAB, array( __CLASS__, 'render' ) );
	}

	private static function enabled() {
		return (bool) Cielo_HS_Settings::get( 'client_tab' );
	}

	public static function register_tab( $tabs ) {
		if ( self::enabled() ) {
			$tabs[ self::TAB ] = array(
				'title'    => __( 'All WordPress Sites', 'cielo-hosting-solution' ),
				'subtitle' => __( 'Every WordPress site across your hosting accounts, in one place.', 'cielo-hosting-solution' ),
			);
		}
		return $tabs;
	}

	/**
	 * Adds the tab after Hosting and hides SkyHS's billed WP Sites item when
	 * the settings say so.
	 */
	public static function nav_items( $items ) {
		$out = array();
		foreach ( (array) $items as $item ) {
			$id = isset( $item['id'] ) ? (string) $item['id'] : '';
			if ( 'wp_sites' === $id && Cielo_HS_Settings::get( 'hide_skyhs_tab' ) ) {
				continue;
			}
			$out[] = $item;
		}
		if ( ! self::enabled() || ! is_user_logged_in() ) {
			return $out;
		}
		$ours = array(
			'id'         => self::TAB,
			'type'       => 'builtin',
			'tab'        => self::TAB,
			'title'      => __( 'WordPress', 'cielo-hosting-solution' ),
			'enabled'    => 1,
			'visibility' => 'logged_in',
		);
		$at = count( $out );
		foreach ( $out as $i => $item ) {
			if ( isset( $item['id'] ) && 'skyhshoso_hosting' === $item['id'] ) {
				$at = $i + 1;
				break;
			}
		}
		array_splice( $out, $at, 0, array( $ours ) );
		return $out;
	}

	public static function render() {
		if ( ! is_user_logged_in() || ! self::enabled() ) {
			return;
		}
		$base = remove_query_arg( array( 'hosting_id', 'wp_site_id', 'new_wp_site' ), add_query_arg( array() ) );

		$hosting = get_posts(
			array(
				'post_type'      => 'skyhshoso_hosting',
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => 100,
				'author__in'     => Cielo_HS_Access::visible_owner_ids(),
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);

		$plans   = array();
		$waiting = array();
		foreach ( $hosting as $hosting_id ) {
			$plan = Cielo_HS_Client_Sites::plan_summary( $hosting_id );
			if ( ! $plan ) {
				continue;
			}
			if ( $plan['ready'] ) {
				$plans[ $hosting_id ] = $plan;
			} else {
				$waiting[ $hosting_id ] = $plan;
			}
		}
		$manage  = function ( $hosting_id ) use ( $base ) {
			return add_query_arg(
				array(
					'tab'        => 'skyhshoso_hosting',
					'hosting_id' => $hosting_id,
				),
				$base
			);
		};
		$buy_url = add_query_arg(
			array(
				'tab'         => 'skyhshoso_hosting',
				'new_hosting' => 1,
			),
			$base
		);
		$install = $plans && Cielo_HS_Settings::get( 'client_install' );
		$view    = 'all' === Cielo_HS_Settings::get( 'default_view' ) ? 'all' : 'plan';
		?>
		<div class="cielohs-all-sites" data-default-view="<?php echo esc_attr( $view ); ?>">
			<div class="cielohs-toolbar">
			<?php if ( $plans ) : ?>
				<div class="cielohs-view-switch" role="group" aria-label="<?php esc_attr_e( 'Show sites', 'cielo-hosting-solution' ); ?>">
					<button type="button" class="cielohs-view-btn" data-view="plan" aria-pressed="<?php echo 'plan' === $view ? 'true' : 'false'; ?>"><?php esc_html_e( 'By plan', 'cielo-hosting-solution' ); ?></button>
					<button type="button" class="cielohs-view-btn" data-view="all" aria-pressed="<?php echo 'all' === $view ? 'true' : 'false'; ?>"><?php esc_html_e( 'All sites', 'cielo-hosting-solution' ); ?></button>
				</div>
			<?php endif; ?>
			<div class="cielohs-actions">
				<?php if ( $install ) : ?>
					<button type="button" class="skyhshoso-button skyhshoso-button-primary cielohs-toggle" data-target="#cielohs-install-all"><?php esc_html_e( 'Add WordPress site', 'cielo-hosting-solution' ); ?></button>
				<?php endif; ?>
				<a class="skyhshoso-button skyhshoso-button-secondary" href="<?php echo esc_url( $buy_url ); ?>"><?php esc_html_e( 'Buy hosting', 'cielo-hosting-solution' ); ?></a>
			</div>
			</div>
			<?php
			Cielo_HS_Client_Sites::render_shared_install_form( $plans );

			if ( $plans ) {
				self::render_flat_table( 'all' !== $view );
				echo '<div class="cielohs-by-plan"' . ( 'all' === $view ? ' hidden' : '' ) . '>';
				foreach ( $plans as $hosting_id => $plan ) {
					Cielo_HS_Client_Sites::render_overview_panel( $hosting_id, $plan['label'], $manage( $hosting_id ) );
				}
				echo '</div>';
			}

			foreach ( $waiting as $hosting_id => $plan ) {
				?>
				<div class="cielohs-panel"><div class="cielohs-card cielohs-row">
					<span><strong><?php echo esc_html( $plan['label'] ); ?></strong> <span class="cielohs-muted"><?php esc_html_e( 'Not set up yet, or not active.', 'cielo-hosting-solution' ); ?></span></span>
					<a class="skyhshoso-button skyhshoso-button-secondary" href="<?php echo esc_url( $manage( $hosting_id ) ); ?>"><?php esc_html_e( 'Manage plan', 'cielo-hosting-solution' ); ?></a>
				</div></div>
				<?php
			}

			if ( ! $plans && ! $waiting ) {
				echo '<p class="cielohs-muted">' . esc_html__( 'You have no hosting plan yet. Buy one to start adding WordPress sites.', 'cielo-hosting-solution' ) . '</p>';
			}

			self::render_billed_sites( $base );

			if ( Cielo_HS_Settings::get( 'external_cpanel' ) ) {
				Cielo_HS_External_CPanel::render_panel();
			}
			?>
		</div>
		<?php
	}

	/**
	 * The "All sites" view: one table of every site on the client's active
	 * plans. The script fills it from the same per-plan lists the "By plan"
	 * view loads, so switching views does not scan again.
	 */
	private static function render_flat_table( $hidden ) {
		?>
		<div class="cielohs-panel cielohs-flat"<?php echo $hidden ? ' hidden' : ''; ?>>
			<div class="cielohs-card">
				<div class="cielohs-card-head">
					<h3><?php esc_html_e( 'All WordPress sites', 'cielo-hosting-solution' ); ?></h3>
					<div class="cielohs-actions">
						<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-refresh-all"><?php esc_html_e( 'Refresh', 'cielo-hosting-solution' ); ?></button>
					</div>
				</div>
				<table class="cielohs-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Site', 'cielo-hosting-solution' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Hosting plan', 'cielo-hosting-solution' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'cielo-hosting-solution' ); ?></span></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
				<div class="cielohs-flat-status" aria-live="polite"><p class="cielohs-muted"><?php esc_html_e( 'Looking for WordPress sites…', 'cielo-hosting-solution' ); ?></p></div>
				<div class="cielohs-result" aria-live="polite"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * SkyHS billed site plans owned by the client, linking to SkyHS's own
	 * detail screen.
	 */
	private static function render_billed_sites( $base ) {
		if ( ! Cielo_HS_Settings::skyhs_wp_sites_on() || ! post_type_exists( 'skyhshoso_wp_site' ) ) {
			return;
		}
		$sites = get_posts(
			array(
				'post_type'      => 'skyhshoso_wp_site',
				'post_status'    => array( 'publish', 'private', 'pending', 'draft' ),
				'posts_per_page' => 100,
				'author__in'     => Cielo_HS_Access::visible_owner_ids(),
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		if ( ! $sites ) {
			return;
		}
		?>
		<div class="cielohs-panel">
			<div class="cielohs-card">
				<div class="cielohs-card-head"><h3><?php esc_html_e( 'WordPress site plans', 'cielo-hosting-solution' ); ?></h3></div>
				<ul class="cielohs-sites">
					<?php foreach ( $sites as $site ) : ?>
						<?php
						$domain = (string) get_post_meta( $site->ID, 'skyhshoso_wp_domain', true );
						$link   = add_query_arg(
							array(
								'tab'        => 'wp_sites',
								'wp_site_id' => $site->ID,
							),
							$base
						);
						?>
						<li class="cielohs-row cielohs-site">
							<span><?php echo esc_html( $site->post_title ); ?><?php echo $domain ? ' · ' . esc_html( $domain ) : ''; ?></span>
							<span class="cielohs-actions"><a class="skyhshoso-button skyhshoso-button-secondary" href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Manage', 'cielo-hosting-solution' ); ?></a></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}
}
