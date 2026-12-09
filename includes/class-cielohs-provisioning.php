<?php
/**
 * New cPanel accounts: owner's contact email, optional username prefix, and
 * a free subdomain for clients who buy hosting without a domain.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Provisioning {

	public static function init() {
		add_filter( 'skyhshoso_new_account_args', array( __CLASS__, 'filter_account_args' ), 10, 2 );
		add_action( 'wp_ajax_cielohs_free_subdomain', array( __CLASS__, 'ajax_free_subdomain' ) );
		add_action( 'wp_ajax_cielohs_create_account', array( __CLASS__, 'ajax_create_account' ) );

		// Cielo 1.x behaviour: hosting bought without a domain is set up at
		// once on a random address. SkyHS creates the hosting record at
		// priority 10; the account is made in the background after that.
		add_action( 'skyhshoso_subscription_created', array( __CLASS__, 'queue_auto_setup_for_subscription' ), 20, 1 );
		add_action( 'skyhshoso_subscription_status_updated', array( __CLASS__, 'on_status_updated' ), 20, 2 );
		add_action( self::AUTO_HOOK, array( __CLASS__, 'run_auto_setup' ) );
	}

	const AUTO_HOOK = 'cielohs_auto_setup';

	public static function on_status_updated( $subscription, $new_status ) {
		if ( 'active' === $new_status ) {
			self::queue_auto_setup_for_subscription( $subscription );
		}
	}

	/**
	 * Queue setup for the subscription's hosting records that still have no
	 * account and no domain.
	 */
	public static function queue_auto_setup_for_subscription( $subscription ) {
		if ( ! Cielo_HS_Settings::get( 'auto_setup' ) || ! is_object( $subscription ) || ! method_exists( $subscription, 'get_id' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'skyhshoso_hosting',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'meta_key'       => 'skyhshoso_subscription_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one subscription.
				'meta_value'     => $subscription->get_id(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one subscription.
			)
		);
		foreach ( $ids as $hosting_id ) {
			if ( self::needs_setup( $hosting_id ) ) {
				self::queue_auto_setup( $hosting_id );
			}
		}
	}

	private static function needs_setup( $hosting_id ) {
		return '' === (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true )
			&& '' === (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true )
			&& (int) get_post_meta( $hosting_id, 'skyhshoso_server_id', true ) > 0;
	}

	private static function queue_auto_setup( $hosting_id ) {
		$args = array( (int) $hosting_id );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( self::AUTO_HOOK, $args ) ) {
				as_enqueue_async_action( self::AUTO_HOOK, $args );
			}
		} elseif ( ! wp_next_scheduled( self::AUTO_HOOK, $args ) ) {
			wp_schedule_single_event( time(), self::AUTO_HOOK, $args );
		}
	}

	/**
	 * Background job: create the cPanel account on a random address.
	 * Waits for the subscription to be active; re-queued on activation.
	 */
	public static function run_auto_setup( $hosting_id ) {
		$hosting_id = (int) $hosting_id;
		if ( 'skyhshoso_hosting' !== get_post_type( $hosting_id ) || ! Cielo_HS_Settings::get( 'auto_setup' ) || ! self::needs_setup( $hosting_id ) ) {
			return;
		}
		if ( ! self::subscription_allows_setup( $hosting_id ) ) {
			return;
		}
		$base = Cielo_HS_Settings::system_domain();
		if ( '' === $base ) {
			self::log( 'Hosting #' . $hosting_id . ' was not set up automatically: no base domain in the Cielo settings.' );
			return;
		}
		// One run at a time per plan; a lock left by a crashed run expires.
		$lock = (int) get_post_meta( $hosting_id, '_cielohs_auto_setup_lock', true );
		if ( $lock && time() - $lock > 10 * MINUTE_IN_SECONDS ) {
			delete_post_meta( $hosting_id, '_cielohs_auto_setup_lock' );
		}
		if ( ! add_post_meta( $hosting_id, '_cielohs_auto_setup_lock', time(), true ) ) {
			return;
		}
		$result = self::setup_on_address( $hosting_id, strtolower( wp_generate_password( 6, false, false ) ) . '.' . $base );
		delete_post_meta( $hosting_id, '_cielohs_auto_setup_lock' );
		if ( is_wp_error( $result ) ) {
			self::log( 'Automatic setup failed for hosting #' . $hosting_id . ': ' . $result->get_error_message() );
			return;
		}
		update_post_meta( $hosting_id, '_skyhshoso_system_domain', $result );
	}

	/**
	 * Admin button for a plan that names a cPanel account the server does
	 * not have (Cielo 1.x saved the name before creating the account):
	 * create the account on the plan's own address and email the login.
	 */
	public static function ajax_create_account() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only an administrator can create cPanel accounts.', 'cielo-hosting-solution' ) ), 403 );
		}
		$server_id = (int) get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
		$domain    = Cielo_HS_Access::clean_domain( (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true ) );
		if ( ! $server_id || ! $domain ) {
			wp_send_json_error( array( 'message' => __( 'This plan needs a server and a domain before its account can be created.', 'cielo-hosting-solution' ) ) );
		}
		$api = Cielo_HS_WHM::api_for_server( $server_id );
		if ( is_wp_error( $api ) ) {
			wp_send_json_error( array( 'message' => $api->get_error_message() ) );
		}
		// Only when the named account really is missing, so a working plan is never re-provisioned.
		$username = (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
		if ( '' !== $username ) {
			$res = $api->call(
				'accountsummary',
				array(
					'api.version' => 1,
					'user'        => $username,
				)
			);
			if ( ! is_array( $res ) ) {
				wp_send_json_error( array( 'message' => __( 'Could not reach the server.', 'cielo-hosting-solution' ) ) );
			}
			if ( ! empty( $res['metadata']['result'] ) ) {
				wp_send_json_error( array( 'message' => __( 'This plan\'s cPanel account already exists.', 'cielo-hosting-solution' ) ) );
			}
		}
		if ( ! add_post_meta( $hosting_id, '_cielohs_auto_setup_lock', time(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'The account is already being created. Try again in a minute.', 'cielo-hosting-solution' ) ) );
		}
		$result = self::setup_on_address( $hosting_id, $domain );
		delete_post_meta( $hosting_id, '_cielohs_auto_setup_lock' );
		if ( is_wp_error( $result ) ) {
			self::log( 'Creating the missing cPanel account for hosting #' . $hosting_id . ' failed: ' . $result->get_error_message() );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( '' !== $username ) {
			update_post_meta( $hosting_id, '_cielohs_previous_username', $username );
		}
		wp_send_json_success(
			array(
				/* translators: 1: domain, 2: cPanel username. */
				'message' => sprintf( __( 'Created the cPanel account %2$s on %1$s and emailed the login to the plan owner.', 'cielo-hosting-solution' ), $domain, (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true ) ),
			)
		);
	}

	/**
	 * Create the plan's cPanel account on $domain, as SkyHS's own "add
	 * domain" step does, and send the provisioning email.
	 *
	 * @return string|WP_Error The domain.
	 */
	private static function setup_on_address( $hosting_id, $domain ) {
		$server_id = (int) get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
		$api       = Cielo_HS_WHM::api_for_server( $server_id );
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$result = $api->create_whm_account( $hosting_id, $domain );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( true !== $result ) {
			return new WP_Error( 'cielohs_create_account', __( 'The server could not create the account.', 'cielo-hosting-solution' ) );
		}
		update_post_meta( $hosting_id, 'skyhshoso_hosting_domain', $domain );
		update_post_meta( $hosting_id, 'skyhshoso_server_id', $server_id );
		$username = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
		if ( $username && class_exists( 'SkyHSHOSO_Emails' ) && method_exists( 'SkyHSHOSO_Emails', 'send_provisioning' ) ) {
			SkyHSHOSO_Emails::send_provisioning( $hosting_id, $username );
		}
		return $domain;
	}

	private static function log( $message ) {
		if ( class_exists( 'SkyHSHOSO_Logger' ) ) {
			SkyHSHOSO_Logger::error( $message, array( 'source' => 'cielo_hosting_solution' ) );
		}
	}

	/**
	 * SkyHS uses the logged-in user's email as the cPanel contact, which is
	 * the admin's when an admin provisions for a client. Use the owner's.
	 */
	public static function filter_account_args( $params, $hosting_id ) {
		$owner = get_userdata( (int) get_post_field( 'post_author', (int) $hosting_id ) );
		if ( $owner && is_email( $owner->user_email ) ) {
			$params['contactemail'] = $owner->user_email;
		}
		$prefix = (string) Cielo_HS_Settings::get( 'username_prefix' );
		if ( '' !== $prefix ) {
			$params['username'] = substr( $prefix . strtolower( wp_generate_password( 6, false, false ) ), 0, 16 );
		}
		return $params;
	}

	/**
	 * Client picks "use a free address" on a hosting plan that has no
	 * cPanel account yet: create the account on label.base-domain.
	 */
	public static function ajax_free_subdomain() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		if ( ! Cielo_HS_Settings::get( 'free_subdomain' ) ) {
			wp_send_json_error( array( 'message' => __( 'Free subdomains are turned off.', 'cielo-hosting-solution' ) ), 403 );
		}

		if ( '' !== (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true ) ) {
			wp_send_json_error( array( 'message' => __( 'This hosting account is already set up.', 'cielo-hosting-solution' ) ) );
		}
		if ( ! self::subscription_allows_setup( $hosting_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This plan is not active, so it cannot be set up.', 'cielo-hosting-solution' ) ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_client_request().
		$base  = isset( $_POST['base'] ) ? Cielo_HS_Access::clean_domain( wp_unslash( $_POST['base'] ) ) : false;
		$label = isset( $_POST['label'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_POST['label'] ) ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$bases = Cielo_HS_Settings::base_domains();
		if ( ! $base || ! in_array( $base, $bases, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Pick one of the offered base domains.', 'cielo-hosting-solution' ) ) );
		}
		if ( '' === $label ) {
			$label = 'site' . strtolower( wp_generate_password( 6, false, false ) );
		}
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{1,30}[a-z0-9])$/', $label ) ) {
			wp_send_json_error( array( 'message' => __( 'Use 3 to 32 letters, numbers or hyphens for the name.', 'cielo-hosting-solution' ) ) );
		}
		$domain = $label . '.' . $base;

		$result = self::setup_on_address( $hosting_id, $domain );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				/* translators: %s: new domain. */
				'message' => sprintf( __( 'Your hosting is ready at %s.', 'cielo-hosting-solution' ), $domain ),
				'domain'  => $domain,
				'reload'  => true,
			)
		);
	}

	/**
	 * Plans without a subscription (added by an admin) are allowed; billed
	 * plans must be active or pending cancellation, as in SkyHS.
	 */
	public static function subscription_allows_setup( $hosting_id ) {
		$sub_id = (int) get_post_meta( $hosting_id, 'skyhshoso_subscription_id', true );
		if ( ! $sub_id || ! function_exists( 'skyhshoso_get_subscription' ) ) {
			return true;
		}
		$sub = skyhshoso_get_subscription( $sub_id );
		return $sub && in_array( $sub->get_status(), array( 'active', 'pending-cancel' ), true );
	}
}
