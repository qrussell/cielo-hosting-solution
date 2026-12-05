<?php
/**
 * WHM helpers on top of SkyHS's SkyHSHOSO_WHM_API: server credentials, the
 * hosting record's cPanel session, and the WP Toolkit REST API.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_WHM {

	/**
	 * TLS checks follow SkyHS: on, unless SkyHS test mode is on.
	 */
	public static function ssl_verify() {
		return ! ( class_exists( 'SkyHSHOSO_Settings' ) && SkyHSHOSO_Settings::is_test_mode() );
	}

	public static function clean_host( $host ) {
		$host = preg_replace( '#^https?://#i', '', trim( (string) $host ) );
		$host = preg_replace( '#[/?\#].*$#', '', $host );
		return preg_replace( '#:\d+$#', '', $host );
	}

	/**
	 * @return array|WP_Error { host, user, token }
	 */
	public static function server_credentials( $server_id ) {
		$server_id = (int) $server_id;
		if ( ! $server_id || 'skyhshoso_server' !== get_post_type( $server_id ) ) {
			return new WP_Error( 'cielohs_no_server', __( 'This account has no server assigned yet.', 'cielo-hosting-solution' ) );
		}
		// SkyHS decrypts _skyhshoso_whm_token transparently (SkyHSHOSO_Crypto).
		$creds = array(
			'host'  => self::clean_host( get_post_meta( $server_id, '_skyhshoso_whm_host', true ) ),
			'user'  => (string) get_post_meta( $server_id, '_skyhshoso_whm_user_id', true ),
			'token' => (string) get_post_meta( $server_id, '_skyhshoso_whm_token', true ),
		);
		if ( '' === $creds['host'] || '' === $creds['user'] || '' === $creds['token'] ) {
			return new WP_Error( 'cielohs_server_creds', __( 'The server is missing its WHM host, user or API token.', 'cielo-hosting-solution' ) );
		}
		return $creds;
	}

	/**
	 * @return SkyHSHOSO_WHM_API|WP_Error
	 */
	public static function api_for_server( $server_id ) {
		$creds = self::server_credentials( $server_id );
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}
		return new SkyHSHOSO_WHM_API( $creds['user'], $creds['token'], $creds['host'] );
	}

	/**
	 * The provisioned cPanel account behind a SkyHS hosting record.
	 *
	 * @return array|WP_Error { api, server_id, username, domain, session }
	 */
	public static function for_hosting( $hosting_id ) {
		$hosting_id = (int) $hosting_id;
		$username   = (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
		$server_id  = (int) get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
		if ( '' === $username ) {
			return new WP_Error( 'cielohs_not_provisioned', __( 'This hosting account is not set up on a server yet.', 'cielo-hosting-solution' ) );
		}
		$api = self::api_for_server( $server_id );
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$username = self::check_account( $hosting_id, $api, $username );
		if ( is_wp_error( $username ) ) {
			return $username;
		}
		return array(
			'api'       => $api,
			'server_id' => $server_id,
			'username'  => $username,
			'domain'    => (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true ),
			'session'   => new Cielo_HS_CPanel_Via_WHM( $api, $username, self::server_ip( $server_id ) ),
		);
	}

	/**
	 * Make sure the plan's cPanel account exists on the server. Cielo 1.x
	 * saved a username before the account was made, so plans can name an
	 * account that was never created or was made under another name. When
	 * the plan's domain belongs to exactly one other account, the plan is
	 * re-linked to it.
	 *
	 * @return string|WP_Error The username to use.
	 */
	private static function check_account( $hosting_id, $api, $username ) {
		$key = 'cielohs_acct_' . $hosting_id . '_' . md5( $username );
		if ( get_transient( $key ) ) {
			return $username;
		}
		$res = $api->call(
			'accountsummary',
			array(
				'api.version' => 1,
				'user'        => $username,
			)
		);
		if ( ! empty( $res['metadata']['result'] ) && ! empty( $res['data']['acct'][0]['user'] ) ) {
			set_transient( $key, 1, HOUR_IN_SECONDS );
			return $username;
		}
		if ( ! is_array( $res ) ) {
			return $username; // Server unreachable: let the real call report it.
		}
		$domain = Cielo_HS_Access::clean_domain( (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true ) );
		if ( $domain ) {
			$by_domain = $api->call(
				'accountsummary',
				array(
					'api.version' => 1,
					'domain'      => $domain,
				)
			);
			$found = ! empty( $by_domain['metadata']['result'] ) && isset( $by_domain['data']['acct'] ) ? (array) $by_domain['data']['acct'] : array();
			if ( 1 === count( $found ) && ! empty( $found[0]['user'] ) ) {
				$real = (string) $found[0]['user'];
				update_post_meta( $hosting_id, 'skyhshoso_hosting_username', $real );
				update_post_meta( $hosting_id, '_cielohs_previous_username', $username );
				if ( class_exists( 'SkyHSHOSO_Logger' ) ) {
					SkyHSHOSO_Logger::error( 'Hosting #' . $hosting_id . ' named cPanel account ' . $username . ', which does not exist; re-linked to ' . $real . ', which owns ' . $domain . '.', array( 'source' => 'cielo_hosting_solution' ) );
				}
				set_transient( 'cielohs_acct_' . $hosting_id . '_' . md5( $real ), 1, HOUR_IN_SECONDS );
				return $real;
			}
		}
		return new WP_Error(
			'cielohs_no_account',
			sprintf(
				/* translators: 1: cPanel username, 2: domain. */
				__( 'The cPanel account "%1$s" for this plan does not exist on the server%2$s. An administrator needs to create it, or link the plan to the right account in the hosting settings.', 'cielo-hosting-solution' ),
				$username,
				$domain ? sprintf( /* translators: %s: domain. */ __( ', and no account there uses %s', 'cielo-hosting-solution' ), $domain ) : ''
			)
		);
	}

	/**
	 * The server's public IP, used to reach a site before its DNS points here.
	 */
	public static function server_ip( $server_id ) {
		$ip = (string) get_post_meta( (int) $server_id, '_skyhshoso_server_ip', true );
		if ( $ip && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
		$creds = self::server_credentials( $server_id );
		if ( is_wp_error( $creds ) ) {
			return '';
		}
		if ( filter_var( $creds['host'], FILTER_VALIDATE_IP ) ) {
			return $creds['host'];
		}
		$resolved = gethostbyname( $creds['host'] );
		return filter_var( $resolved, FILTER_VALIDATE_IP ) ? $resolved : '';
	}

	/**
	 * Call the WP Toolkit REST API on a WHM server.
	 *
	 * @param int        $server_id Server post ID.
	 * @param string     $method    GET or POST.
	 * @param string     $path      Path after /v1/, e.g. "installations".
	 * @param array|null $body      JSON body for POST.
	 * @return array|WP_Error Decoded response.
	 */
	public static function wpt_request( $server_id, $method, $path, $body = null ) {
		$creds = self::server_credentials( $server_id );
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}
		$args = array(
			'method'    => $method,
			'timeout'   => 'POST' === $method ? 120 : 45,
			'sslverify' => self::ssl_verify(),
			'headers'   => array(
				'Authorization' => 'whm ' . $creds['user'] . ':' . $creds['token'],
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$url      = 'https://' . $creds['host'] . ':2087/cgi/wpt/index.php/v1/' . ltrim( $path, '/' );
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $data ) && ! empty( $data['meta']['message'] ) ? $data['meta']['message'] : ( is_array( $data ) && ! empty( $data['message'] ) ? $data['message'] : '' );
			return new WP_Error(
				'cielohs_wpt_http',
				/* translators: 1: HTTP status, 2: error text. */
				sprintf( __( 'WP Toolkit answered %1$d. %2$s', 'cielo-hosting-solution' ), $code, $message )
			);
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * WP Toolkit installations on a server, optionally only one cPanel user's.
	 *
	 * @return array[]|WP_Error Each { id, url, path, owner }.
	 */
	public static function wpt_installations( $server_id, $owner = '' ) {
		$res = self::wpt_request( $server_id, 'GET', 'installations' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$list = isset( $res['installations'] ) && is_array( $res['installations'] ) ? $res['installations'] : $res;
		$out  = array();
		foreach ( (array) $list as $inst ) {
			if ( ! is_array( $inst ) ) {
				continue;
			}
			$inst_owner = isset( $inst['ownerName'] ) ? (string) $inst['ownerName'] : ( isset( $inst['owner']['login'] ) ? (string) $inst['owner']['login'] : '' );
			if ( '' !== $owner && $inst_owner !== $owner ) {
				continue;
			}
			$url = isset( $inst['websiteUrl'] ) ? (string) $inst['websiteUrl'] : ( isset( $inst['url'] ) ? (string) $inst['url'] : '' );
			if ( '' === $url ) {
				continue;
			}
			$out[] = array(
				'id'    => isset( $inst['id'] ) ? (int) $inst['id'] : 0,
				'url'   => untrailingslashit( esc_url_raw( $url ) ),
				'path'  => isset( $inst['path'] ) ? (string) $inst['path'] : '',
				'owner' => $inst_owner,
			);
		}
		return $out;
	}
}
