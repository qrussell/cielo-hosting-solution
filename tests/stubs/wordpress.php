<?php
/**
 * Small in-memory stand-ins for the WordPress functions the plugin classes
 * call, so unit tests can load them without a WordPress install. State lives
 * in WP_Stub and is cleared by WP_Stub::reset() before every test.
 *
 * Only what the tested code needs is here. A test that reaches a function
 * missing from this file fails with "Call to undefined function", which is
 * the cue to add it.
 */

// phpcs:ignoreFile

final class WP_Stub {
	/** @var array<int,object> */
	public static $posts = array();
	/** @var array<int,array<string,mixed>> */
	public static $post_meta = array();
	/** @var array<int,array<string,mixed>> */
	public static $user_meta = array();
	/** @var array<int,string[]> user ID => capabilities */
	public static $caps = array();
	/** @var array<string,mixed> */
	public static $options = array();
	/** @var array<string,mixed> */
	public static $transients = array();
	/** @var int */
	public static $current_user = 0;
	/** @var bool Result of check_ajax_referer / check_admin_referer. */
	public static $nonce_ok = true;
	/** @var array[] Queued wp_remote_* responses (or WP_Error), oldest first. */
	public static $http = array();
	/** @var array[] Requests made through wp_remote_*. */
	public static $http_log = array();
	/** @var string */
	public static $uploads = '';

	public static function reset() {
		self::$posts        = array();
		self::$post_meta    = array();
		self::$user_meta    = array();
		self::$caps         = array();
		self::$options      = array();
		self::$transients   = array();
		self::$current_user = 0;
		self::$nonce_ok     = true;
		self::$http         = array();
		self::$http_log     = array();
		$_POST              = array();
		$_GET               = array();
		if ( class_exists( 'SkyHSHOSO_WHM_API', false ) ) {
			SkyHSHOSO_WHM_API::reset();
		}
	}

	public static function add_post( $id, $type, $author = 0, $status = 'publish', array $meta = array() ) {
		self::$posts[ $id ]     = (object) array(
			'ID'          => $id,
			'post_type'   => $type,
			'post_author' => (string) $author,
			'post_status' => $status,
		);
		self::$post_meta[ $id ] = $meta;
	}
}

/** Thrown by wp_send_json_* and wp_die so tests can see what would have been sent. */
final class WP_Stub_Halt extends RuntimeException {
	/** @var bool */
	public $success;
	/** @var mixed */
	public $data;
	/** @var int|null */
	public $status;

	public function __construct( $success, $data, $status ) {
		parent::__construct( 'halted' );
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

// Translation and escaping: pass through.
function __( $text, $domain = '' ) {
	return $text;
}
function esc_html__( $text, $domain = '' ) {
	return $text;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url_raw( $url ) {
	return (string) $url;
}

// Hooks: recorded, not run.
function add_action( ...$args ) {
	return true;
}
function add_filter( ...$args ) {
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function do_action( ...$args ) {
}

// Formatting helpers, same behaviour as WordPress.
function trailingslashit( $value ) {
	return rtrim( $value, '/\\' ) . '/';
}
function untrailingslashit( $value ) {
	return rtrim( $value, '/\\' );
}
function absint( $value ) {
	return abs( (int) $value );
}
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function sanitize_file_name( $name ) {
	return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $name );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( (array) $defaults, (array) $args );
}
function wp_json_encode( $data, $options = 0 ) {
	return json_encode( $data, $options );
}
function add_query_arg( $key, $value, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value;
}
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
	$out   = '';
	for ( $i = 0; $i < $length; $i++ ) {
		$out .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
	}
	return $out;
}

// Posts and meta.
function get_post( $id ) {
	return isset( WP_Stub::$posts[ (int) $id ] ) ? WP_Stub::$posts[ (int) $id ] : null;
}
function get_post_type( $id ) {
	$post = get_post( $id );
	return $post ? $post->post_type : false;
}
function get_post_meta( $id, $key = '', $single = false ) {
	$value = isset( WP_Stub::$post_meta[ (int) $id ][ $key ] ) ? WP_Stub::$post_meta[ (int) $id ][ $key ] : '';
	return $single ? $value : array( $value );
}
function update_post_meta( $id, $key, $value ) {
	WP_Stub::$post_meta[ (int) $id ][ $key ] = $value;
	return true;
}

// Users.
function get_current_user_id() {
	return WP_Stub::$current_user;
}
function is_user_logged_in() {
	return WP_Stub::$current_user > 0;
}
function user_can( $user_id, $cap ) {
	return in_array( $cap, isset( WP_Stub::$caps[ (int) $user_id ] ) ? WP_Stub::$caps[ (int) $user_id ] : array(), true );
}
function current_user_can( $cap ) {
	return user_can( WP_Stub::$current_user, $cap );
}
function get_user_meta( $user_id, $key = '', $single = false ) {
	$value = isset( WP_Stub::$user_meta[ (int) $user_id ][ $key ] ) ? WP_Stub::$user_meta[ (int) $user_id ][ $key ] : '';
	return $single ? $value : array( $value );
}

// Options and transients.
function get_option( $name, $default = false ) {
	return array_key_exists( $name, WP_Stub::$options ) ? WP_Stub::$options[ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	WP_Stub::$options[ $name ] = $value;
	return true;
}
function get_transient( $name ) {
	return isset( WP_Stub::$transients[ $name ] ) ? WP_Stub::$transients[ $name ] : false;
}
function set_transient( $name, $value, $expiration = 0 ) {
	WP_Stub::$transients[ $name ] = $value;
	return true;
}

// Requests.
function check_ajax_referer( $action = -1, $query_arg = false, $stop = true ) {
	if ( ! WP_Stub::$nonce_ok ) {
		throw new WP_Stub_Halt( false, 'bad nonce', 403 );
	}
	return 1;
}
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	return check_ajax_referer( $action, $query_arg );
}
function wp_send_json_error( $data = null, $status = null ) {
	throw new WP_Stub_Halt( false, $data, $status );
}
function wp_send_json_success( $data = null, $status = null ) {
	throw new WP_Stub_Halt( true, $data, $status );
}
function wp_die( $message = '', $title = '', $args = array() ) {
	throw new WP_Stub_Halt( false, $message, is_int( $title ) ? $title : null );
}

// HTTP: answers come from WP_Stub::$http, requests go to WP_Stub::$http_log.
function wp_remote_request( $url, $args = array() ) {
	WP_Stub::$http_log[] = array( 'url' => $url, 'args' => $args );
	if ( ! WP_Stub::$http ) {
		return new WP_Error( 'http_request_failed', 'No stub response queued for ' . $url );
	}
	return array_shift( WP_Stub::$http );
}
function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args + array( 'method' => 'GET' ) );
}
function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args + array( 'method' => 'POST' ) );
}
function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) && isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}
function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '';
}
/** Build a response in the shape wp_remote_* returns. */
function wp_stub_response( $code, $body ) {
	return array(
		'response' => array( 'code' => $code ),
		'body'     => is_string( $body ) ? $body : json_encode( $body ),
	);
}

// Files.
function wp_upload_dir( $time = null, $create_dir = true ) {
	return array( 'basedir' => WP_Stub::$uploads, 'baseurl' => 'https://example.test/wp-content/uploads' );
}
function wp_mkdir_p( $target ) {
	return is_dir( $target ) || mkdir( $target, 0777, true );
}
function wp_is_writable( $path ) {
	return is_writable( $path );
}
