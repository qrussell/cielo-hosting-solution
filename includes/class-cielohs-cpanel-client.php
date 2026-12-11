<?php
/**
 * One cPanel account, reached either through WHM (accounts on our servers)
 * or directly with a cPanel API token (external accounts). Both expose the
 * same calls, so site discovery and WordPress login work the same way.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

abstract class Cielo_HS_CPanel_Session {

	/** Directories never worth checking for a WordPress install. */
	const SKIP_DIRS = array( 'cgi-bin', '.well-known', 'wp-admin', 'wp-includes', 'wp-content', 'css', 'js', 'images', 'img', 'assets' );

	/** Upper bound on file checks per scan, so a large account cannot stall a request. */
	const MAX_CHECKS = 150;

	/** Folders auto-installers commonly use, checked even when listing folders fails. */
	const COMMON_DIRS = array( 'wp', 'blog', 'wordpress' );

	/** @var string[] What the last find_wordpress() did, for the admin scan report. */
	protected $notes = array();

	/** @var string First server error seen while checking files. */
	protected $file_error = '';

	/** @var string Start of the last raw cPanel answer, for the admin scan report. */
	protected $last_raw = '';

	/**
	 * Domains from the server's own records, for when the cPanel account
	 * will not answer. Only accounts on our WHM servers have this.
	 *
	 * @return array[] Same shape as domains().
	 */
	protected function domains_from_server() {
		return array();
	}

	/** @var string cPanel user name. */
	protected $user;

	/** @var array|null Cached domain list. */
	private $domains = null;

	public function get_user() {
		return $this->user;
	}

	/**
	 * UAPI call.
	 *
	 * @return array|WP_Error { status: bool, data: mixed, errors: string[] }
	 */
	abstract public function uapi( $module, $function, array $params = array() );

	/**
	 * cPanel API 2 call (for functions UAPI lacks, such as AddonDomain).
	 *
	 * @return array|WP_Error The "cpanelresult" array.
	 */
	abstract public function api2( $module, $function, array $params = array() );

	/** IP to reach sites on this account over HTTP, or '' when unknown. */
	abstract public function server_ip();

	protected static function normalize_uapi( $raw ) {
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'cielohs_cpanel_response', __( 'The cPanel server sent an unexpected answer.', 'cielo-hosting-solution' ) );
		}
		if ( isset( $raw['result'] ) && is_array( $raw['result'] ) ) {
			$raw = $raw['result']; // json-api/cpanel, API version 3.
		} elseif ( isset( $raw['data']['uapi'] ) && is_array( $raw['data']['uapi'] ) ) {
			$raw = $raw['data']['uapi']; // WHM API 1 uapi_cpanel.
		} elseif ( isset( $raw['data']['result'] ) && is_array( $raw['data']['result'] ) ) {
			$raw = $raw['data']['result'];
		} elseif ( isset( $raw['metadata'] ) && ! isset( $raw['status'] ) ) {
			// A WHM envelope without a cPanel answer: WHM refused the call.
			if ( empty( $raw['metadata']['result'] ) ) {
				return new WP_Error( 'cielohs_whm', ! empty( $raw['metadata']['reason'] ) ? (string) $raw['metadata']['reason'] : __( 'The server refused the request.', 'cielo-hosting-solution' ) );
			}
		} elseif ( isset( $raw['cpanelresult']['error'] ) ) {
			return new WP_Error( 'cielohs_whm', (string) $raw['cpanelresult']['error'] );
		}
		return array(
			'status' => ! empty( $raw['status'] ),
			'data'   => isset( $raw['data'] ) ? $raw['data'] : null,
			'errors' => isset( $raw['errors'] ) && is_array( $raw['errors'] ) ? array_map( 'strval', $raw['errors'] ) : array(),
		);
	}

	/** Path relative to the account's home directory. */
	protected function relative_to_home( $absolute ) {
		$rel = preg_replace( '#^/?home[0-9]*/' . preg_quote( $this->user, '#' ) . '(?:/|$)#', '', (string) $absolute );
		$rel = trim( $rel, '/' );
		return '' === $rel ? 'public_html' : $rel;
	}

	/**
	 * Domains on the account with their document roots.
	 *
	 * @return array[]|WP_Error Each { domain, docroot, type }.
	 */
	public function domains() {
		if ( null !== $this->domains ) {
			return $this->domains;
		}
		$res = $this->uapi( 'DomainInfo', 'domains_data', array( 'format' => 'hash' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $res['status'] || ! is_array( $res['data'] ) ) {
			$this->notes[] = 'DomainInfo did not answer: ' . ( $res['errors'] ? implode( ' ', $res['errors'] ) : $this->last_raw );
			// Some cPanel feature lists block DomainInfo; the older API 2 calls still work there.
			$fallback = $this->domains_from_api2();
			if ( ! $fallback ) {
				$this->notes[] = 'API 2 domain lists did not answer: ' . $this->last_raw;
				// Last resort: WHM's own list of the account's domains.
				$fallback = $this->domains_from_server();
				$this->notes[] = sprintf( 'WHM domain list: %d domains', count( $fallback ) );
			}
			if ( $fallback ) {
				$this->domains = $fallback;
				return $this->domains;
			}
			return new WP_Error( 'cielohs_domains', $res['errors'] ? implode( ' ', $res['errors'] ) : __( 'Could not read the account domains.', 'cielo-hosting-solution' ) );
		}
		$data = $res['data'];
		$out  = array();
		$add  = function ( $entry, $type ) use ( &$out ) {
			if ( empty( $entry['domain'] ) ) {
				return;
			}
			$out[ strtolower( $entry['domain'] ) ] = array(
				'domain'  => strtolower( $entry['domain'] ),
				'docroot' => $this->relative_to_home( isset( $entry['documentroot'] ) ? $entry['documentroot'] : '' ),
				'type'    => $type,
			);
		};
		if ( ! empty( $data['main_domain'] ) ) {
			$add( $data['main_domain'], 'main' );
		}
		foreach ( array( 'addon_domains' => 'addon', 'sub_domains' => 'sub' ) as $key => $type ) {
			if ( ! empty( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				foreach ( $data[ $key ] as $entry ) {
					$add( $entry, $type );
				}
			}
		}
		if ( count( $out ) <= 1 ) {
			// Some servers only report the main domain here (as Cielo 1.x found); add the API 2 lists.
			foreach ( $this->domains_from_api2() as $entry ) {
				if ( ! isset( $out[ $entry['domain'] ] ) ) {
					$out[ $entry['domain'] ] = $entry;
				}
			}
		}
		$this->domains = array_values( $out );
		return $this->domains;
	}

	/**
	 * Main, addon and subdomains from cPanel API 2, for accounts where
	 * DomainInfo is not allowed.
	 *
	 * @return array[] Same shape as domains(); empty when nothing answered.
	 */
	private function domains_from_api2() {
		$out  = array();
		$main = $this->api2( 'DomainLookup', 'getmaindomain' );
		if ( ! is_wp_error( $main ) && ! empty( $main['data'][0]['main_domain'] ) ) {
			$domain         = strtolower( (string) $main['data'][0]['main_domain'] );
			$out[ $domain ] = array(
				'domain'  => $domain,
				'docroot' => 'public_html',
				'type'    => 'main',
			);
		}
		$lists = array(
			'addon' => array( 'AddonDomain', 'listaddondomains' ),
			'sub'   => array( 'SubDomain', 'listsubdomains' ),
		);
		foreach ( $lists as $type => $call ) {
			$res = $this->api2( $call[0], $call[1] );
			if ( is_wp_error( $res ) || empty( $res['data'] ) || ! is_array( $res['data'] ) ) {
				continue;
			}
			foreach ( $res['data'] as $entry ) {
				if ( empty( $entry['domain'] ) ) {
					continue;
				}
				$domain = strtolower( (string) $entry['domain'] );
				if ( ! isset( $out[ $domain ] ) ) {
					$out[ $domain ] = array(
						'domain'  => $domain,
						'docroot' => $this->relative_to_home( isset( $entry['dir'] ) ? $entry['dir'] : ( isset( $entry['basedir'] ) ? $entry['basedir'] : '' ) ),
						'type'    => $type,
					);
				}
			}
		}
		return array_values( $out );
	}

	public function forget_domains() {
		$this->domains = null;
	}

	public function file_exists( $relative_path ) {
		$res = $this->uapi( 'Fileman', 'get_file_information', array( 'path' => $relative_path ) );
		if ( is_wp_error( $res ) ) {
			if ( '' === $this->file_error ) {
				$this->file_error = $res->get_error_message();
			}
			return false;
		}
		// cPanel answers status 1 for a file that exists and 0 with an error when it does not.
		return (bool) $res['status'];
	}

	/** @return string[] */
	public function scan_notes() {
		return $this->notes;
	}

	/** @return string[] Sub-directory names. */
	public function list_dirs( $relative_dir ) {
		$res = $this->uapi(
			'Fileman',
			'list_files',
			array(
				'dir'          => $relative_dir,
				'types'        => 'dir',
				'include_mime' => 0,
			)
		);
		if ( is_wp_error( $res ) || ! $res['status'] || ! is_array( $res['data'] ) ) {
			return array();
		}
		$dirs = array();
		foreach ( $res['data'] as $item ) {
			if ( isset( $item['type'], $item['file'] ) && 'dir' === $item['type'] ) {
				$dirs[] = (string) $item['file'];
			}
		}
		return $dirs;
	}

	public function save_file( $relative_dir, $name, $content ) {
		$res = $this->uapi(
			'Fileman',
			'save_file_content',
			array(
				'dir'     => $relative_dir,
				'file'    => $name,
				'content' => $content,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $res['status'] ) {
			return new WP_Error( 'cielohs_save_file', $res['errors'] ? implode( ' ', $res['errors'] ) : __( 'Could not write to the account.', 'cielo-hosting-solution' ) );
		}
		return true;
	}

	public function delete_file( $relative_path ) {
		return $this->api2(
			'Fileman',
			'fileop',
			array(
				'op'          => 'unlink',
				'sourcefiles' => $relative_path,
				'doubledecode' => 0,
			)
		);
	}

	/**
	 * Find WordPress installs: each domain's document root and its first
	 * level of sub-directories.
	 *
	 * @return array[]|WP_Error Each { url, path }.
	 */
	public function find_wordpress() {
		$this->notes      = array();
		$this->file_error = '';
		$domains          = $this->domains();
		if ( is_wp_error( $domains ) ) {
			$this->notes[] = 'Domains: ' . $domains->get_error_message();
			return $domains;
		}
		$this->notes[] = 'Domains: ' . ( $domains ? implode( ', ', array_map( function ( $d ) {
			return $d['domain'] . ' (' . $d['docroot'] . ')';
		}, $domains ) ) : 'none' );

		$found  = array();
		$seen   = array();
		$checks = 0;
		$check  = function ( $domain, $docroot, $sub ) use ( &$found, &$seen, &$checks ) {
			$path = '' === $sub ? $docroot : $docroot . '/' . $sub;
			if ( isset( $seen[ $path ] ) || $checks >= self::MAX_CHECKS ) {
				return;
			}
			$seen[ $path ] = true;
			++$checks;
			if ( $this->file_exists( $path . '/wp-config.php' ) ) {
				$found[] = array(
					'url'  => 'https://' . $domain . ( '' === $sub ? '' : '/' . $sub ),
					'path' => $path,
				);
			}
		};

		// Every site root first, so a big account never misses a whole domain.
		foreach ( $domains as $d ) {
			$check( $d['domain'], $d['docroot'], '' );
		}
		// Then one level of subfolders (blog/, wp/, shop/ ...).
		foreach ( $domains as $d ) {
			if ( $checks >= self::MAX_CHECKS ) {
				break;
			}
			$dirs = array_unique( array_merge( self::COMMON_DIRS, $this->list_dirs( $d['docroot'] ) ) );
			foreach ( $dirs as $dir ) {
				if ( '' === $dir || '.' === $dir[0] || in_array( strtolower( $dir ), self::SKIP_DIRS, true ) ) {
					continue;
				}
				$check( $d['domain'], $d['docroot'], $dir );
			}
		}
		$this->notes[] = sprintf( 'Checked %d folders for wp-config.php, found %d.', $checks, count( $found ) );
		if ( '' !== $this->file_error ) {
			$this->notes[] = 'File check error: ' . $this->file_error;
			if ( ! $found ) {
				return new WP_Error( 'cielohs_scan', sprintf( /* translators: %s: error from the server. */ __( 'Could not check the account for WordPress: %s', 'cielo-hosting-solution' ), $this->file_error ) );
			}
		}
		return $found;
	}

	/**
	 * Map a site URL on this account to its directory, refusing hosts the
	 * account does not own and unsafe paths.
	 *
	 * @return array|WP_Error { host, sub, path }
	 */
	public function resolve_site( $site_url ) {
		$parts = wp_parse_url( (string) $site_url );
		$host  = isset( $parts['host'] ) ? Cielo_HS_Access::clean_domain( $parts['host'] ) : false;
		if ( ! $host ) {
			return new WP_Error( 'cielohs_bad_url', __( 'That site address is not valid.', 'cielo-hosting-solution' ) );
		}
		$sub = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		if ( '' !== $sub ) {
			$sub = Cielo_HS_Access::clean_relative_path( $sub );
			if ( false === $sub ) {
				return new WP_Error( 'cielohs_bad_url', __( 'That site address is not valid.', 'cielo-hosting-solution' ) );
			}
		}
		$domains = $this->domains();
		if ( is_wp_error( $domains ) ) {
			return $domains;
		}
		foreach ( $domains as $d ) {
			if ( $d['domain'] === $host ) {
				return array(
					'host' => $host,
					'sub'  => $sub,
					'path' => '' === $sub ? $d['docroot'] : $d['docroot'] . '/' . $sub,
				);
			}
		}
		return new WP_Error( 'cielohs_foreign_domain', __( 'That domain is not on this hosting account.', 'cielo-hosting-solution' ) );
	}

	/**
	 * One-time WordPress admin login link. Writes a small script into the
	 * site's folder that logs in the first administrator; it deletes itself
	 * on first use, needs a secret key, and refuses to run after 5 minutes.
	 *
	 * @return string|WP_Error URL to open in the browser.
	 */
	public function wp_login_url( $site_url ) {
		$site = $this->resolve_site( $site_url );
		if ( is_wp_error( $site ) ) {
			return $site;
		}
		if ( ! $this->file_exists( $site['path'] . '/wp-config.php' ) ) {
			return new WP_Error( 'cielohs_no_wp', __( 'WordPress is not installed at that address yet.', 'cielo-hosting-solution' ) );
		}

		$key  = wp_generate_password( 40, false, false );
		$file = 'cielohs-login-' . strtolower( wp_generate_password( 20, false, false ) ) . '.php';
		$code = "<?php\n"
			. '$cielohs_key = ' . var_export( $key, true ) . ";\n"
			. '$cielohs_expires = ' . var_export( time() + 5 * MINUTE_IN_SECONDS, true ) . ";\n"
			. "@unlink( __FILE__ );\n"
			. "if ( time() > \$cielohs_expires || ! isset( \$_GET['k'] ) || ! is_string( \$_GET['k'] ) || ! hash_equals( \$cielohs_key, \$_GET['k'] ) ) {\n"
			. "\thttp_response_code( 403 );\n"
			. "\texit( 'This login link has expired. Request a new one from your hosting dashboard.' );\n"
			. "}\n"
			. "define( 'WP_USE_THEMES', false );\n"
			. "require __DIR__ . '/wp-load.php';\n"
			. "\$cielohs_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC' ) );\n"
			. "if ( empty( \$cielohs_admins ) ) {\n"
			. "\texit( 'No administrator account found on this site.' );\n"
			. "}\n"
			. "wp_set_current_user( \$cielohs_admins[0]->ID );\n"
			. "wp_set_auth_cookie( \$cielohs_admins[0]->ID, false, is_ssl() );\n"
			. "do_action( 'wp_login', \$cielohs_admins[0]->user_login, \$cielohs_admins[0] );\n"
			. "wp_safe_redirect( admin_url() );\n"
			. "exit;\n";

		$saved = $this->save_file( $site['path'], $file, $code );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$base = 'https://' . $site['host'] . ( '' === $site['sub'] ? '' : '/' . $site['sub'] );
		return add_query_arg( 'k', rawurlencode( $key ), $base . '/' . $file );
	}

	/**
	 * Run a one-shot PHP script inside a site's folder over HTTP, then make
	 * sure it is gone. Used to update a site's URLs after a domain change.
	 *
	 * @param string $relative_dir Site folder.
	 * @param string $host         Domain the server answers for that folder.
	 * @param string $body         PHP code after wp-load.php is loaded.
	 * @return string|WP_Error Script output.
	 */
	public function run_wp_script( $relative_dir, $host, $body ) {
		$ip = $this->server_ip();
		if ( '' === $ip ) {
			return new WP_Error( 'cielohs_no_ip', __( 'The server IP is unknown, so the site could not be updated.', 'cielo-hosting-solution' ) );
		}
		$key  = wp_generate_password( 40, false, false );
		$file = 'cielohs-task-' . strtolower( wp_generate_password( 20, false, false ) ) . '.php';
		$code = "<?php\n"
			. '$cielohs_key = ' . var_export( $key, true ) . ";\n"
			. "@unlink( __FILE__ );\n"
			. "if ( ! isset( \$_GET['k'] ) || ! is_string( \$_GET['k'] ) || ! hash_equals( \$cielohs_key, \$_GET['k'] ) ) {\n"
			. "\thttp_response_code( 403 );\n"
			. "\texit;\n"
			. "}\n"
			. "define( 'WP_USE_THEMES', false );\n"
			. "require __DIR__ . '/wp-load.php';\n"
			. $body
			. "echo 'CIELOHS_OK';\n";

		$saved = $this->save_file( $relative_dir, $file, $code );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		// The domain may not resolve to this server yet, so go to the IP and
		// name the site in the Host header.
		$response = wp_remote_get(
			'http://' . $ip . '/' . $file . '?k=' . rawurlencode( $key ),
			array(
				'timeout'     => 60,
				'redirection' => 0,
				'headers'     => array( 'Host' => $host ),
			)
		);
		// Belt and braces: the script deletes itself, but it may never have run.
		$this->delete_file( $relative_dir . '/' . $file );

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$out = (string) wp_remote_retrieve_body( $response );
		if ( false === strpos( $out, 'CIELOHS_OK' ) ) {
			return new WP_Error( 'cielohs_script', __( 'The site did not confirm the update.', 'cielo-hosting-solution' ) );
		}
		return $out;
	}
}

/**
 * Account on one of our WHM servers, reached through WHM's cPanel proxy.
 */
final class Cielo_HS_CPanel_Via_WHM extends Cielo_HS_CPanel_Session {

	/** @var SkyHSHOSO_WHM_API */
	private $api;

	/** @var string */
	private $ip;

	public function __construct( SkyHSHOSO_WHM_API $api, $user, $ip = '' ) {
		$this->api  = $api;
		$this->user = (string) $user;
		$this->ip   = (string) $ip;
	}

	public function api() {
		return $this->api;
	}

	public function uapi( $module, $function, array $params = array() ) {
		$raw            = $this->api->cpanel_uapi_call_v3_raw( $this->user, $module, $function, $params );
		$this->last_raw = substr( (string) wp_json_encode( $raw ), 0, 300 );
		if ( false === $raw ) {
			$error = method_exists( $this->api, 'get_last_error' ) ? $this->api->get_last_error() : '';
			return new WP_Error( 'cielohs_whm', $error ? $error : __( 'Could not reach the server.', 'cielo-hosting-solution' ) );
		}
		return self::normalize_uapi( $raw );
	}

	public function api2( $module, $function, array $params = array() ) {
		$raw            = $this->api->cpanel_api_v2_raw( $this->user, $module, $function, $params );
		$this->last_raw = substr( (string) wp_json_encode( $raw ), 0, 300 );
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'cielohs_whm', __( 'Could not reach the server.', 'cielo-hosting-solution' ) );
		}
		return isset( $raw['cpanelresult'] ) ? $raw['cpanelresult'] : $raw;
	}

	public function server_ip() {
		return $this->ip;
	}

	/**
	 * WHM API 1 get_domain_info: every domain on the server with its owner
	 * and document root. Needs only the WHM token, not the cPanel account.
	 */
	protected function domains_from_server() {
		$res = $this->api->call( 'get_domain_info', array( 'api.version' => 1 ) );
		if ( ! is_array( $res ) || empty( $res['data']['domains'] ) || ! is_array( $res['data']['domains'] ) ) {
			$this->notes[] = 'WHM get_domain_info: ' . ( isset( $res['metadata']['reason'] ) ? (string) $res['metadata']['reason'] : substr( (string) wp_json_encode( $res ), 0, 300 ) );
			return array();
		}
		$order = array( 'main' => 0, 'addon' => 1, 'sub' => 2 );
		$out   = array();
		foreach ( $res['data']['domains'] as $entry ) {
			$type = isset( $entry['domain_type'] ) ? (string) $entry['domain_type'] : '';
			if ( empty( $entry['domain'] ) || ! isset( $entry['user'] ) || (string) $entry['user'] !== $this->user || ! isset( $order[ $type ] ) ) {
				continue;
			}
			$out[] = array(
				'domain'  => strtolower( (string) $entry['domain'] ),
				'docroot' => $this->relative_to_home( isset( $entry['docroot'] ) ? $entry['docroot'] : '' ),
				'type'    => $type,
			);
		}
		usort(
			$out,
			function ( $a, $b ) use ( $order ) {
				return $order[ $a['type'] ] - $order[ $b['type'] ];
			}
		);
		return $out;
	}
}

/**
 * External account, reached on port 2083 with the client's cPanel API token.
 */
final class Cielo_HS_CPanel_Direct extends Cielo_HS_CPanel_Session {

	/** @var string */
	private $host;

	/** @var string */
	private $token;

	public function __construct( $host, $user, $token ) {
		$this->host  = (string) $host;
		$this->user  = (string) $user;
		$this->token = (string) $token;
	}

	private function request( $url, ?array $body = null ) {
		$args = array(
			'timeout'            => 30,
			'redirection'        => 0,
			'sslverify'          => Cielo_HS_WHM::ssl_verify(),
			// Clients type this host: never let it point at private or local addresses.
			'reject_unsafe_urls' => true,
			'headers'            => array( 'Authorization' => 'cpanel ' . $this->user . ':' . $this->token ),
		);
		if ( null === $body ) {
			$response = wp_remote_get( $url, $args );
		} else {
			$args['body'] = $body;
			$response     = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'cielohs_cpanel_auth', __( 'cPanel refused the username or API token.', 'cielo-hosting-solution' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'cielohs_cpanel_http', sprintf( __( 'cPanel answered with HTTP %d.', 'cielo-hosting-solution' ), $code ) );
		}
		return $data;
	}

	public function uapi( $module, $function, array $params = array() ) {
		$url = 'https://' . $this->host . ':2083/execute/' . rawurlencode( $module ) . '/' . rawurlencode( $function );
		// POST keeps file contents out of URLs and server logs.
		$raw = $this->request( $url, $params );
		return is_wp_error( $raw ) ? $raw : self::normalize_uapi( $raw );
	}

	public function api2( $module, $function, array $params = array() ) {
		$params = array_merge(
			$params,
			array(
				'cpanel_jsonapi_user'       => $this->user,
				'cpanel_jsonapi_apiversion' => 2,
				'cpanel_jsonapi_module'     => $module,
				'cpanel_jsonapi_func'       => $function,
			)
		);
		$raw = $this->request( 'https://' . $this->host . ':2083/json-api/cpanel', $params );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		return isset( $raw['cpanelresult'] ) ? $raw['cpanelresult'] : $raw;
	}

	public function server_ip() {
		return '';
	}

	/** Checks the credentials with a cheap read. */
	public function test() {
		$res = $this->uapi( 'DomainInfo', 'list_domains' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $res['status'] ) {
			return new WP_Error( 'cielohs_cpanel_auth', $res['errors'] ? implode( ' ', $res['errors'] ) : __( 'cPanel refused the request.', 'cielo-hosting-solution' ) );
		}
		return true;
	}
}
