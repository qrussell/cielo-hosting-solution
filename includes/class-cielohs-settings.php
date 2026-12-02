<?php
/**
 * "Cielo" tab on the SkyHS settings page.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Settings {

	const OPTION = 'cielohs_settings';

	/** WP Toolkit sets last loaded from WHM (written by the sync button only). */
	const SETS_OPTION = 'cielohs_wpt_sets';

	/** Installers the client "Install WordPress" form can use. */
	const ENGINES = array( 'wptoolkit', 'installatron', 'none' );

	public static function init() {
		add_filter( 'skyhshoso_settings_tabs', array( __CLASS__, 'add_tab' ), 50 );
		add_action( 'skyhshoso_settings_tab_cielo', array( __CLASS__, 'render_tab' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'wp_ajax_cielohs_sync_wpt_sets', array( __CLASS__, 'ajax_sync_wpt_sets' ) );
	}

	public static function defaults() {
		return array(
			'base_domains'     => '',
			'username_prefix'  => '',
			'engines'          => array( 'wptoolkit' ),
			'default_engine'   => 'wptoolkit',
			'wpt_sets_allowed' => array(),
			'paypal_strict'    => 1,
			'allow_ssh'        => 0,
			'fleet_wp_sites'   => 1,
		);
	}

	public static function get( $key = null ) {
		$options = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return null === $key ? $options : ( isset( $options[ $key ] ) ? $options[ $key ] : null );
	}

	/**
	 * Base domains clients can put new sites under, cleaned and de-duplicated.
	 *
	 * @return string[]
	 */
	public static function base_domains() {
		$list = preg_split( '/[\s,]+/', (string) self::get( 'base_domains' ) );
		$out  = array();
		foreach ( $list as $item ) {
			$clean = Cielo_HS_Access::clean_domain( $item );
			if ( $clean ) {
				$out[ $clean ] = $clean;
			}
		}
		return array_values( $out );
	}

	/** @return array[] Each with int id and string name. */
	public static function wpt_sets() {
		$sets = get_option( self::SETS_OPTION, array() );
		return is_array( $sets ) ? $sets : array();
	}

	/** Sets the admin allowed, as id => name. */
	public static function allowed_wpt_sets() {
		$allowed = array_map( 'intval', (array) self::get( 'wpt_sets_allowed' ) );
		$out     = array();
		foreach ( self::wpt_sets() as $set ) {
			if ( in_array( (int) $set['id'], $allowed, true ) ) {
				$out[ (int) $set['id'] ] = $set['name'];
			}
		}
		return $out;
	}

	/** @return string[] */
	public static function engines() {
		$engines = array_values( array_intersect( (array) self::get( 'engines' ), self::ENGINES ) );
		return $engines ? $engines : array( 'wptoolkit' );
	}

	public static function add_tab( $tabs ) {
		$tabs['cielo'] = __( 'Cielo', 'cielo-hosting-solution' );
		return $tabs;
	}

	public static function register() {
		register_setting(
			self::OPTION,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$domains = array();
		foreach ( preg_split( '/[\s,]+/', isset( $input['base_domains'] ) ? (string) $input['base_domains'] : '' ) as $d ) {
			$clean = Cielo_HS_Access::clean_domain( $d );
			if ( $clean ) {
				$domains[] = $clean;
			}
		}
		$out['base_domains'] = implode( "\n", array_unique( $domains ) );

		$prefix                 = isset( $input['username_prefix'] ) ? strtolower( (string) $input['username_prefix'] ) : '';
		$prefix                 = preg_replace( '/[^a-z0-9]/', '', $prefix );
		$out['username_prefix'] = preg_match( '/^[a-z]/', $prefix ) ? substr( $prefix, 0, 8 ) : '';

		$engines        = isset( $input['engines'] ) ? array_map( 'sanitize_key', (array) $input['engines'] ) : array();
		$out['engines'] = array_values( array_intersect( $engines, self::ENGINES ) );
		if ( empty( $out['engines'] ) ) {
			$out['engines'] = array( 'wptoolkit' );
		}
		$default               = isset( $input['default_engine'] ) ? sanitize_key( $input['default_engine'] ) : 'wptoolkit';
		$out['default_engine'] = in_array( $default, $out['engines'], true ) ? $default : $out['engines'][0];

		$out['wpt_sets_allowed'] = isset( $input['wpt_sets_allowed'] ) ? array_values( array_filter( array_map( 'absint', (array) $input['wpt_sets_allowed'] ) ) ) : array();

		$out['paypal_strict'] = empty( $input['paypal_strict'] ) ? 0 : 1;
		$out['allow_ssh']     = empty( $input['allow_ssh'] ) ? 0 : 1;
		$out['fleet_wp_sites'] = empty( $input['fleet_wp_sites'] ) ? 0 : 1;
		return $out;
	}

	public static function render_tab() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o       = self::get();
		$labels  = self::engine_labels();
		$sets    = self::wpt_sets();
		$allowed = array_map( 'intval', (array) $o['wpt_sets_allowed'] );
		?>
		<form method="post" action="options.php">
			<?php settings_fields( self::OPTION ); ?>

			<div class="skyhshoso-wizard-form-group">
				<label for="cielohs-base-domains"><?php esc_html_e( 'Base domains for new sites', 'cielo-hosting-solution' ); ?></label>
				<textarea id="cielohs-base-domains" name="<?php echo esc_attr( self::OPTION ); ?>[base_domains]" rows="3" style="width:100%;max-width:480px;"><?php echo esc_textarea( $o['base_domains'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line. Clients can create sites as prefix.base-domain (for example shop.sites.example.com), and get a free subdomain when they buy hosting without a domain. Each base domain needs a wildcard DNS record pointing at your servers.', 'cielo-hosting-solution' ); ?></p>
			</div>

			<div class="skyhshoso-wizard-form-group">
				<label for="cielohs-prefix"><?php esc_html_e( 'cPanel username prefix', 'cielo-hosting-solution' ); ?></label>
				<input type="text" id="cielohs-prefix" name="<?php echo esc_attr( self::OPTION ); ?>[username_prefix]" value="<?php echo esc_attr( $o['username_prefix'] ); ?>" maxlength="8" />
				<p class="description"><?php esc_html_e( 'Optional. New cPanel accounts are named prefix plus 6 random characters (for example cielo4k2x9a). Leave empty to keep the SkyHS naming.', 'cielo-hosting-solution' ); ?></p>
			</div>

			<div class="skyhshoso-wizard-form-group">
				<label><?php esc_html_e( 'WordPress installers clients can use', 'cielo-hosting-solution' ); ?></label>
				<?php foreach ( self::ENGINES as $engine ) : ?>
					<label style="font-weight:400;display:block;">
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[engines][]" value="<?php echo esc_attr( $engine ); ?>" <?php checked( in_array( $engine, (array) $o['engines'], true ) ); ?> />
						<?php echo esc_html( $labels[ $engine ] ); ?>
					</label>
				<?php endforeach; ?>
				<label for="cielohs-default-engine" style="margin-top:8px;display:block;"><?php esc_html_e( 'Default', 'cielo-hosting-solution' ); ?></label>
				<select id="cielohs-default-engine" name="<?php echo esc_attr( self::OPTION ); ?>[default_engine]">
					<?php foreach ( self::ENGINES as $engine ) : ?>
						<option value="<?php echo esc_attr( $engine ); ?>" <?php selected( $o['default_engine'], $engine ); ?>><?php echo esc_html( $labels[ $engine ] ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="skyhshoso-wizard-form-group">
				<label><?php esc_html_e( 'WP Toolkit plugin sets offered to clients', 'cielo-hosting-solution' ); ?></label>
				<div id="cielohs-wpt-sets">
					<?php if ( empty( $sets ) ) : ?>
						<p class="description"><?php esc_html_e( 'No sets loaded yet. Use "Load sets from WHM".', 'cielo-hosting-solution' ); ?></p>
					<?php else : ?>
						<?php foreach ( $sets as $set ) : ?>
							<label style="font-weight:400;display:block;">
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[wpt_sets_allowed][]" value="<?php echo esc_attr( (int) $set['id'] ); ?>" <?php checked( in_array( (int) $set['id'], $allowed, true ) ); ?> />
								<?php echo esc_html( $set['name'] ); ?>
							</label>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<p>
					<button type="button" class="button" id="cielohs-sync-sets" data-nonce="<?php echo esc_attr( wp_create_nonce( Cielo_HS_Access::ADMIN_NONCE ) ); ?>"><?php esc_html_e( 'Load sets from WHM', 'cielo-hosting-solution' ); ?></button>
					<span id="cielohs-sync-sets-result"></span>
				</p>
			</div>

			<div class="skyhshoso-wizard-form-group">
				<label><?php esc_html_e( 'Client SSH switch', 'cielo-hosting-solution' ); ?></label>
				<label style="font-weight:400;">
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[allow_ssh]" value="1" <?php checked( ! empty( $o['allow_ssh'] ) ); ?> />
					<?php esc_html_e( 'Let hosting owners turn SSH access on and off from their dashboard.', 'cielo-hosting-solution' ); ?>
				</label>
			</div>

			<div class="skyhshoso-wizard-form-group">
				<label><?php esc_html_e( 'Billed WordPress sites tab', 'cielo-hosting-solution' ); ?></label>
				<label style="font-weight:400;">
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[fleet_wp_sites]" value="1" <?php checked( ! empty( $o['fleet_wp_sites'] ) ); ?> />
					<?php esc_html_e( 'Show the SkyHS WordPress Sites manager as a tab on the WordPress Fleet page, so admins can add, suspend and delete billed WordPress site records there. Needs the SkyHS WP Sites module turned on.', 'cielo-hosting-solution' ); ?>
				</label>
			</div>

			<div class="skyhshoso-wizard-form-group">
				<label><?php esc_html_e( 'PayPal Standard checkout', 'cielo-hosting-solution' ); ?></label>
				<label style="font-weight:400;">
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[paypal_strict]" value="1" <?php checked( ! empty( $o['paypal_strict'] ) ); ?> />
					<?php esc_html_e( 'One hosting subscription per order: adding a hosting plan empties the cart, other products cannot join it, and the customer goes straight to checkout. Use this when your PayPal account has no Reference Transactions.', 'cielo-hosting-solution' ); ?>
				</label>
			</div>

			<div class="skyhshoso-wizard-actions">
				<div></div>
				<div><button type="submit" class="skyhshoso-wizard-btn skyhshoso-wizard-btn-primary"><?php esc_html_e( 'Save Settings', 'cielo-hosting-solution' ); ?></button></div>
			</div>
		</form>
		<script>
		jQuery( function ( $ ) {
			$( '#cielohs-sync-sets' ).on( 'click', function () {
				var $btn = $( this ), $out = $( '#cielohs-sync-sets-result' );
				$btn.prop( 'disabled', true );
				$out.text( '<?php echo esc_js( __( 'Loading…', 'cielo-hosting-solution' ) ); ?>' );
				$.post( ajaxurl, { action: 'cielohs_sync_wpt_sets', nonce: $btn.data( 'nonce' ) } ).done( function ( res ) {
					$out.text( res && res.data && res.data.message ? res.data.message : '' );
					if ( res && res.success ) { window.location.reload(); }
				} ).fail( function () {
					$out.text( '<?php echo esc_js( __( 'Request failed.', 'cielo-hosting-solution' ) ); ?>' );
				} ).always( function () { $btn.prop( 'disabled', false ); } );
			} );
		} );
		</script>
		<?php
	}

	public static function engine_labels() {
		return array(
			'wptoolkit'    => __( 'WP Toolkit (recommended)', 'cielo-hosting-solution' ),
			'installatron' => __( 'Installatron', 'cielo-hosting-solution' ),
			'none'         => __( 'Create the domain only (client installs WordPress)', 'cielo-hosting-solution' ),
		);
	}

	/**
	 * Load WP Toolkit plugin/theme sets from the first server that answers.
	 */
	public static function ajax_sync_wpt_sets() {
		Cielo_HS_Access::verify_admin_request();

		$servers = get_posts(
			array(
				'post_type'      => 'skyhshoso_server',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		if ( empty( $servers ) ) {
			wp_send_json_error( array( 'message' => __( 'Add a server first.', 'cielo-hosting-solution' ) ) );
		}

		$last_error = '';
		foreach ( $servers as $server_id ) {
			$res = Cielo_HS_WHM::wpt_request( $server_id, 'GET', 'sets' );
			if ( is_wp_error( $res ) ) {
				$last_error = $res->get_error_message();
				continue;
			}
			$sets = array();
			foreach ( (array) $res as $set ) {
				if ( isset( $set['id'], $set['name'] ) ) {
					$sets[] = array(
						'id'   => (int) $set['id'],
						'name' => sanitize_text_field( $set['name'] ),
					);
				}
			}
			update_option( self::SETS_OPTION, $sets, false );
			wp_send_json_success(
				array(
					/* translators: %d: number of sets. */
					'message' => sprintf( _n( '%d set loaded.', '%d sets loaded.', count( $sets ), 'cielo-hosting-solution' ), count( $sets ) ),
				)
			);
		}
		wp_send_json_error( array( 'message' => $last_error ? $last_error : __( 'No server answered.', 'cielo-hosting-solution' ) ) );
	}
}
