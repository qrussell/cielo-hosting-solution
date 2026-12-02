<?php
/**
 * Who may act on which hosting record, and the request checks every AJAX
 * handler in the add-on runs first.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Access {

	const CLIENT_NONCE = 'cielohs_client';
	const ADMIN_NONCE  = 'cielohs_admin';

	/**
	 * The hosting owner, a collaborator the owner invited (SkyHS's
	 * skyhshoso_invited_by user meta), or a site administrator.
	 *
	 * @param int      $post_id Post of type skyhshoso_hosting or cielohs_ext_cpanel.
	 * @param int|null $user_id Defaults to the current user.
	 * @return bool
	 */
	public static function can_manage( $post_id, $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! $user_id ) {
			return false;
		}
		$post = get_post( (int) $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'skyhshoso_hosting', Cielo_HS_External_CPanel::POST_TYPE ), true ) ) {
			return false;
		}
		if ( 'trash' === $post->post_status ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$owner_id = (int) $post->post_author;
		if ( $owner_id === $user_id ) {
			return true;
		}
		$invited_by = get_user_meta( $user_id, 'skyhshoso_invited_by', true );
		$invited_by = is_array( $invited_by ) ? array_map( 'intval', $invited_by ) : array();
		return in_array( $owner_id, $invited_by, true );
	}

	/**
	 * User IDs whose records the current user may see (self plus inviters).
	 *
	 * @return int[]
	 */
	public static function visible_owner_ids( $user_id = null ) {
		$user_id    = null === $user_id ? get_current_user_id() : (int) $user_id;
		$invited_by = get_user_meta( $user_id, 'skyhshoso_invited_by', true );
		$invited_by = is_array( $invited_by ) ? array_map( 'intval', $invited_by ) : array();
		return array_values( array_unique( array_filter( array_merge( array( $user_id ), $invited_by ) ) ) );
	}

	/**
	 * Logged-in client request: valid nonce, logged in, and allowed on the
	 * posted record. Sends a JSON error and stops otherwise.
	 *
	 * @param string $field     POST field that carries the record ID.
	 * @param string $post_type Required post type; defaults by field name.
	 * @return int The record ID.
	 */
	public static function verify_client_request( $field = 'hosting_id', $post_type = '' ) {
		if ( '' === $post_type ) {
			$post_type = 'ext_id' === $field ? Cielo_HS_External_CPanel::POST_TYPE : 'skyhshoso_hosting';
		}
		check_ajax_referer( self::CLIENT_NONCE, 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in again.', 'cielo-hosting-solution' ) ), 401 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$id = isset( $_POST[ $field ] ) ? absint( wp_unslash( $_POST[ $field ] ) ) : 0;
		if ( ! $id || get_post_type( $id ) !== $post_type || ! self::can_manage( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have access to this account.', 'cielo-hosting-solution' ) ), 403 );
		}
		return $id;
	}

	/**
	 * Admin request: valid admin nonce and manage_options.
	 */
	public static function verify_admin_request() {
		check_ajax_referer( self::ADMIN_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'cielo-hosting-solution' ) ), 403 );
		}
	}

	/**
	 * Strict host name check for anything a client types (domains, external
	 * cPanel hosts). Lowercases and strips scheme, www., path and port.
	 *
	 * @return string|false Clean host name, or false when invalid.
	 */
	public static function clean_domain( $raw ) {
		$host = strtolower( trim( (string) $raw ) );
		$host = preg_replace( '#^[a-z]+://#', '', $host );
		$host = preg_replace( '#[/?\#].*$#', '', $host );
		$host = preg_replace( '#:\d+$#', '', $host );
		$host = preg_replace( '#^www\.#', '', $host );
		$host = rtrim( $host, '.' );
		if ( strlen( $host ) > 253 ) {
			return false;
		}
		if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host ) ) {
			return false;
		}
		return $host;
	}

	/**
	 * Path inside a cPanel home directory: no "..", no absolute paths, only
	 * safe characters.
	 *
	 * @return string|false
	 */
	public static function clean_relative_path( $raw ) {
		$path = trim( str_replace( '\\', '/', (string) $raw ), '/' );
		if ( '' === $path ) {
			return false;
		}
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment || ! preg_match( '/^[A-Za-z0-9._-]+$/', $segment ) ) {
				return false;
			}
		}
		return $path;
	}
}
