<?php
/**
 * One-time move of data from Cielo 1.x (a fork of SkyHS) into the 2.x
 * add-on's own settings and records. Runs on the first admin page load
 * after 2.x is active. Nothing is deleted: replaced records go to the trash,
 * and the old settings stay in the SkyHS option.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Migration {

	const VERSION_OPTION = 'cielohs_migration';
	const REPORT_OPTION  = 'cielohs_migration_report';
	const CURRENT        = 1;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function maybe_run() {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::CURRENT || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::VERSION_OPTION, self::CURRENT, false );
		$report = array(
			'settings' => self::settings(),
			'external' => self::external_accounts(),
			'sites'    => self::client_sites(),
			'scanned'  => self::discovered_sites(),
		);
		if ( array_filter( $report ) ) {
			update_option( self::REPORT_OPTION, $report, false );
		}
	}

	/**
	 * Old settings lived in SkyHS's skyhshoso_settings_group option.
	 *
	 * @return bool Whether anything was carried over.
	 */
	private static function settings() {
		$current = get_option( Cielo_HS_Settings::OPTION, false );
		if ( is_array( $current ) && ! empty( $current['base_domains'] ) ) {
			return false; // 2.x settings already filled in; leave them.
		}
		$old = (array) get_option( 'skyhshoso_settings_group', array() );
		$has = array_intersect( array_keys( $old ), array( 'wp_base_domains', 'system_subdomain', 'wp_installer_engines', 'wp_default_installer_engine', 'wpt_frontend_sets', 'wpt_sets_cache' ) );
		$paypal = get_option( 'cielo_enable_paypal_strict_mode', null );
		$system = self::has_meta( 'skyhshoso_hosting', '_skyhshoso_system_domain' );
		if ( ! $has && null === $paypal && ! $system ) {
			return false;
		}

		$new     = Cielo_HS_Settings::defaults();
		$domains = preg_split( '/[\s,]+/', isset( $old['wp_base_domains'] ) ? (string) $old['wp_base_domains'] : '' );
		if ( ! empty( $old['system_subdomain'] ) ) {
			$domains[] = (string) $old['system_subdomain'];
		} elseif ( $system ) {
			$domains[] = 'cielocloud.xyz'; // 1.x default for free system domains.
		}
		$new['base_domains'] = implode( "\n", array_filter( array_map( 'trim', $domains ) ) );

		if ( ! empty( $old['wp_installer_engines'] ) ) {
			$new['engines'] = array_values( array_intersect( (array) $old['wp_installer_engines'], Cielo_HS_Settings::ENGINES ) );
		}
		if ( ! empty( $old['wp_default_installer_engine'] ) ) {
			$new['default_engine'] = (string) $old['wp_default_installer_engine'];
		}
		if ( ! empty( $old['wpt_frontend_sets'] ) ) {
			$new['wpt_sets_allowed'] = (array) $old['wpt_frontend_sets'];
		}
		if ( null !== $paypal ) {
			$new['paypal_strict'] = 'yes' === $paypal ? 1 : 0;
		}
		// 1.x named every new account cielo + 6 characters.
		$new['username_prefix'] = 'cielo';
		// 1.x replaced the billed WP Sites client tab with its all-sites view.
		$new['wp_model'] = 'hosting';

		update_option( Cielo_HS_Settings::OPTION, Cielo_HS_Settings::sanitize( $new ) );

		if ( ! empty( $old['wpt_sets_cache'] ) ) {
			$sets = json_decode( (string) $old['wpt_sets_cache'], true );
			$out  = array();
			foreach ( (array) $sets as $set ) {
				if ( isset( $set['id'], $set['name'] ) ) {
					$out[] = array(
						'id'   => (int) $set['id'],
						'name' => sanitize_text_field( $set['name'] ),
					);
				}
			}
			if ( $out ) {
				update_option( Cielo_HS_Settings::SETS_OPTION, $out, false );
			}
		}
		return true;
	}

	/**
	 * 1.x stored linked external cPanel accounts as hosting records with
	 * _is_external_cpanel, which stock SkyHS shows as broken hosting plans.
	 *
	 * @return int Accounts moved.
	 */
	private static function external_accounts() {
		$moved = 0;
		foreach ( self::posts_with_meta( 'skyhshoso_hosting', '_is_external_cpanel', '1' ) as $post ) {
			$host  = Cielo_HS_Access::clean_domain( get_post_meta( $post->ID, '_external_cpanel_domain', true ) );
			$user  = sanitize_user( (string) get_post_meta( $post->ID, '_external_cpanel_username', true ), true );
			$token = (string) get_post_meta( $post->ID, '_external_cpanel_api_token', true );
			if ( ! $host || '' === $user || '' === $token ) {
				continue;
			}
			$ext_id = wp_insert_post(
				array(
					'post_type'   => Cielo_HS_External_CPanel::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $user . '@' . $host,
					'post_author' => (int) $post->post_author,
				),
				true
			);
			if ( is_wp_error( $ext_id ) ) {
				continue;
			}
			update_post_meta( $ext_id, '_cielohs_host', $host );
			update_post_meta( $ext_id, '_cielohs_user', $user );
			update_post_meta( $ext_id, '_cielohs_token', Cielo_HS_External_CPanel::encrypt( $token ) );
			update_post_meta( $post->ID, '_cielohs_migrated_to', $ext_id );
			wp_trash_post( $post->ID );
			++$moved;
		}
		return $moved;
	}

	/**
	 * 1.x recorded sites clients installed as skyhshoso_wp_site posts whose
	 * skyhshoso_server_id held the hosting record ID. Stock SkyHS reads them
	 * as billed site plans on a server that doesn't exist.
	 *
	 * @return int Records moved.
	 */
	private static function client_sites() {
		$moved = 0;
		foreach ( self::posts_with_meta( 'skyhshoso_wp_site', '_skyhshoso_wp_site_url' ) as $post ) {
			$hosting_id = (int) get_post_meta( $post->ID, 'skyhshoso_server_id', true );
			if ( ! $hosting_id || 'skyhshoso_hosting' !== get_post_type( $hosting_id ) || get_post_meta( $post->ID, 'skyhshoso_subscription_id', true ) ) {
				continue;
			}
			$url     = esc_url_raw( (string) get_post_meta( $post->ID, '_skyhshoso_wp_site_url', true ) );
			$site_id = wp_insert_post(
				array(
					'post_type'   => Cielo_HS_Client_Sites::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => (string) wp_parse_url( $url, PHP_URL_HOST ),
					'post_author' => (int) $post->post_author,
				),
				true
			);
			if ( is_wp_error( $site_id ) ) {
				continue;
			}
			update_post_meta( $site_id, '_cielohs_hosting_id', $hosting_id );
			update_post_meta( $site_id, '_cielohs_site_url', $url );
			update_post_meta( $post->ID, '_cielohs_migrated_to', $site_id );
			wp_trash_post( $post->ID );
			++$moved;
		}
		return $moved;
	}

	/**
	 * Sites the 1.x admin "sync" imported. 2.x shows them live on the
	 * WordPress Fleet page instead, so the copies only clutter SkyHS's
	 * billed WP Sites list.
	 *
	 * @return int Records trashed.
	 */
	private static function discovered_sites() {
		$moved = 0;
		foreach ( self::posts_with_meta( 'skyhshoso_wp_site', '_skyhshoso_is_discovered', 'yes' ) as $post ) {
			if ( get_post_meta( $post->ID, 'skyhshoso_subscription_id', true ) ) {
				continue;
			}
			wp_trash_post( $post->ID );
			++$moved;
		}
		return $moved;
	}

	public static function notice() {
		$report = get_option( self::REPORT_OPTION );
		if ( ! $report || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_option( self::REPORT_OPTION );
		$lines = array();
		if ( ! empty( $report['settings'] ) ) {
			$lines[] = __( 'Your Cielo 1.x settings (base domains, installers, WP Toolkit sets, PayPal mode) were copied to SkyHS > Settings > Cielo.', 'cielo-hosting-solution' );
		}
		if ( ! empty( $report['external'] ) ) {
			/* translators: %d: number of accounts. */
			$lines[] = sprintf( _n( '%d external cPanel account was moved to the new external accounts list; its old hosting record is in the trash.', '%d external cPanel accounts were moved to the new external accounts list; their old hosting records are in the trash.', $report['external'], 'cielo-hosting-solution' ), $report['external'] );
		}
		if ( ! empty( $report['sites'] ) ) {
			/* translators: %d: number of sites. */
			$lines[] = sprintf( _n( '%d client-installed WordPress site record was moved; the old WP Sites entry is in the trash.', '%d client-installed WordPress site records were moved; the old WP Sites entries are in the trash.', $report['sites'], 'cielo-hosting-solution' ), $report['sites'] );
		}
		if ( ! empty( $report['scanned'] ) ) {
			/* translators: %d: number of sites. */
			$lines[] = sprintf( _n( '%d site imported by the old fleet sync was moved to the trash; the WordPress Fleet page now lists sites live.', '%d sites imported by the old fleet sync were moved to the trash; the WordPress Fleet page now lists sites live.', $report['scanned'], 'cielo-hosting-solution' ), $report['scanned'] );
		}
		echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Cielo Hosting Solution: upgraded from 1.x.', 'cielo-hosting-solution' ) . '</strong></p><ul style="list-style:disc;margin-left:20px;">';
		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul></div>';
	}

	/* ------------------------------------------------------------------ */

	private static function posts_with_meta( $post_type, $key, $value = null ) {
		$clause = array( 'key' => $key );
		if ( null !== $value ) {
			$clause['value'] = $value;
		}
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
				'posts_per_page' => -1,
				'meta_query'     => array( $clause ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-time migration.
			)
		);
	}

	private static function has_meta( $post_type, $key ) {
		return (bool) get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time migration.
			)
		);
	}
}
