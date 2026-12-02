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

		$server_id = (int) get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
		$api       = Cielo_HS_WHM::api_for_server( $server_id );
		if ( is_wp_error( $api ) ) {
			wp_send_json_error( array( 'message' => $api->get_error_message() ) );
		}

		$result = $api->create_whm_account( $hosting_id, $domain );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( true !== $result ) {
			wp_send_json_error( array( 'message' => __( 'The server could not create the account.', 'cielo-hosting-solution' ) ) );
		}

		// Same follow-up as SkyHS's own "add domain" step.
		update_post_meta( $hosting_id, 'skyhshoso_hosting_domain', $domain );
		update_post_meta( $hosting_id, 'skyhshoso_server_id', $server_id );
		$username = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
		if ( $username && class_exists( 'SkyHSHOSO_Emails' ) && method_exists( 'SkyHSHOSO_Emails', 'send_provisioning' ) ) {
			SkyHSHOSO_Emails::send_provisioning( $hosting_id, $username );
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
