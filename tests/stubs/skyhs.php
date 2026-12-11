<?php
/**
 * Stand-in for SkyHS's SkyHSHOSO_WHM_API with scripted answers. Its method
 * names and signatures follow the real class (includes/class-whm-integration.php
 * in SkyHS); SkyHSContractTest checks that SkyHS still has them.
 *
 * Answers are matched by a key the test chooses:
 *   call:<endpoint>            WHM API 1
 *   uapi:<Module>/<function>   cPanel UAPI through WHM
 *   api2:<Module>/<function>   cPanel API 2 through WHM
 * Each key holds a list of answers used in order; the last one repeats.
 * A callable answer is called with the call's parameters.
 */

// phpcs:ignoreFile

class SkyHSHOSO_WHM_API {

	/** @var array<string,array> */
	public $answers = array();

	/** @var array[] Every call made, in order: [ key, params ]. */
	public $calls = array();

	/** @var string */
	public $last_error = '';

	/** @var array Answers every new instance starts with, for code that makes its own. */
	public static $preset = array();

	/** @var SkyHSHOSO_WHM_API[] Instances made since the last reset, newest last. */
	public static $made = array();

	/** @var array Constructor arguments. */
	public $args;

	public function __construct( $username = '', $token = '', $host = '' ) {
		$this->args    = array( $username, $token, $host );
		$this->answers = self::$preset;
		self::$made[]  = $this;
	}

	public static function reset() {
		self::$preset = array();
		self::$made   = array();
	}

	public function on( $key, ...$answers ) {
		$this->answers[ $key ] = $answers;
		return $this;
	}

	private function answer( $key, $params ) {
		$this->calls[] = array( $key, $params );
		if ( empty( $this->answers[ $key ] ) ) {
			return false;
		}
		$answer = count( $this->answers[ $key ] ) > 1 ? array_shift( $this->answers[ $key ] ) : $this->answers[ $key ][0];
		return is_callable( $answer ) ? $answer( $params ) : $answer;
	}

	public function get_last_error() {
		return $this->last_error;
	}

	public function call( $endpoint, $params = array() ) {
		return $this->answer( 'call:' . $endpoint, $params );
	}

	public function cpanel_uapi_call_v3_raw( $cpanel_user, $module, $function, $params = array() ) {
		return $this->answer( 'uapi:' . $module . '/' . $function, $params );
	}

	public function cpanel_api_v2_raw( $cpanel_user, $module, $function, $params = array() ) {
		return $this->answer( 'api2:' . $module . '/' . $function, $params );
	}

	public function calls_to( $key ) {
		return array_values( array_filter( $this->calls, function ( $c ) use ( $key ) {
			return $c[0] === $key;
		} ) );
	}
}
