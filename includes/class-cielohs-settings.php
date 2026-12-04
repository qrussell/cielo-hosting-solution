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
			'system_domain'    => '',
			'engines'          => array( 'wptoolkit' ),
			'default_engine'   => 'wptoolkit',
			'wpt_sets_allowed' => array(),
			'paypal_strict'    => 1,
			'allow_ssh'        => 0,
			'wp_model'         => 'both',
			'client_tab'       => 1,
			'hide_skyhs_tab'   => 0,
			'hosting_panel'    => 1,
			'default_view'     => 'plan',
			'cpanel_login'     => 1,
			'client_install'   => 1,
			'max_sites'        => 0,
			'free_subdomain'   => 1,
			'auto_setup'       => 1,
			'external_cpanel'  => 1,
			'account_access'   => 1,
			'fleet_billing'    => 1,
			'fleet_live'       => 1,
			'fleet_wp_sites'   => 1,
			'auto_patch'       => 1,
		);
	}

	/** Switches set by each WordPress sites model; "custom" leaves them alone. */
	const MODELS = array(
		'hosting' => array(
			'client_tab'     => 1,
			'client_install' => 1,
			'hide_skyhs_tab' => 1,
			'fleet_wp_sites' => 0,
		),
		'billed'  => array(
			'client_tab'     => 0,
			'client_install' => 0,
			'hide_skyhs_tab' => 0,
			'fleet_wp_sites' => 1,
		),
		'both'    => array(
			'client_tab'     => 1,
			'client_install' => 1,
			'hide_skyhs_tab' => 0,
			'fleet_wp_sites' => 1,
		),
	);

	/** On/off switches, in the order the settings form shows them. */
	const SWITCHES = array( 'client_tab', 'hide_skyhs_tab', 'hosting_panel', 'cpanel_login', 'client_install', 'free_subdomain', 'auto_setup', 'external_cpanel', 'account_access', 'allow_ssh', 'fleet_billing', 'fleet_live', 'fleet_wp_sites', 'paypal_strict', 'auto_patch' );

	/** Whether SkyHS has its billed WP Sites module turned on. */
	public static function skyhs_wp_sites_on() {
		return class_exists( 'SkyHSHOSO_Settings' )
			&& ( ! method_exists( 'SkyHSHOSO_Settings', 'is_wp_sites_module_enabled' ) || SkyHSHOSO_Settings::is_wp_sites_module_enabled() );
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

	/**
	 * The base domain new hosting gets its random address on: the chosen
	 * one, else Cielo 1.x's "system subdomain" when it is still a base
	 * domain, else the first base domain. Empty when there are none.
	 */
	public static function system_domain() {
		$bases  = self::base_domains();
		$chosen = (string) self::get( 'system_domain' );
		if ( '' !== $chosen && in_array( $chosen, $bases, true ) ) {
			return $chosen;
		}
		$old    = (array) get_option( 'skyhshoso_settings_group', array() );
		$legacy = ! empty( $old['system_subdomain'] ) ? Cielo_HS_Access::clean_domain( $old['system_subdomain'] ) : false;
		if ( $legacy && in_array( $legacy, $bases, true ) ) {
			return $legacy;
		}
		return $bases ? $bases[0] : '';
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

		foreach ( self::SWITCHES as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$model           = isset( $input['wp_model'] ) ? sanitize_key( $input['wp_model'] ) : 'custom';
		$out['wp_model'] = isset( self::MODELS[ $model ] ) ? $model : 'custom';
		if ( 'custom' !== $out['wp_model'] ) {
			$out = array_merge( $out, self::MODELS[ $out['wp_model'] ] );
		}
		$system               = isset( $input['system_domain'] ) ? Cielo_HS_Access::clean_domain( $input['system_domain'] ) : false;
		$out['system_domain'] = $system && in_array( $system, preg_split( '/\n/', $out['base_domains'] ), true ) ? $system : '';
		$view                = isset( $input['default_view'] ) ? sanitize_key( $input['default_view'] ) : 'plan';
		$out['default_view'] = in_array( $view, array( 'plan', 'all' ), true ) ? $view : 'plan';
		$out['max_sites'] = isset( $input['max_sites'] ) ? min( 999, absint( $input['max_sites'] ) ) : 0;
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
				<label for="cielohs-system-domain"><?php esc_html_e( 'Address for new hosting', 'cielo-hosting-solution' ); ?></label>
				<select id="cielohs-system-domain" name="<?php echo esc_attr( self::OPTION ); ?>[system_domain]">
					<option value=""><?php esc_html_e( 'Automatic', 'cielo-hosting-solution' ); ?></option>
					<?php foreach ( self::base_domains() as $base ) : ?>
						<option value="<?php echo esc_attr( $base ); ?>" <?php selected( self::system_domain(), $base ); ?>><?php echo esc_html( $base ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Hosting bought without a domain is set up right away on a random address under this base domain (for example k2x9ab.cielocloud.xyz), as Cielo 1.x did. Automatic uses the 1.x system subdomain if it is in the list above, otherwise the first base domain.', 'cielo-hosting-solution' ); ?></p>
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

			<h3><?php esc_html_e( 'How clients get WordPress sites', 'cielo-hosting-solution' ); ?></h3>
			<div class="skyhshoso-wizard-form-group">
				<label for="cielohs-wp-model"><?php esc_html_e( 'WordPress sites model', 'cielo-hosting-solution' ); ?></label>
				<select id="cielohs-wp-model" name="<?php echo esc_attr( self::OPTION ); ?>[wp_model]">
					<option value="hosting" <?php selected( $o['wp_model'], 'hosting' ); ?>><?php esc_html_e( 'Included with hosting: clients add sites to their hosting accounts, no per-site billing', 'cielo-hosting-solution' ); ?></option>
					<option value="billed" <?php selected( $o['wp_model'], 'billed' ); ?>><?php esc_html_e( 'Billed per site: each WordPress site is its own SkyHS plan', 'cielo-hosting-solution' ); ?></option>
					<option value="both" <?php selected( $o['wp_model'], 'both' ); ?>><?php esc_html_e( 'Both: sites on hosting accounts and billed site plans', 'cielo-hosting-solution' ); ?></option>
					<option value="custom" <?php selected( $o['wp_model'], 'custom' ); ?>><?php esc_html_e( 'Custom: use the switches below', 'cielo-hosting-solution' ); ?></option>
				</select>
				<p class="description">
					<?php esc_html_e( 'Picking a model sets the switches marked with * below. Changing one of those switches by hand switches the model to Custom.', 'cielo-hosting-solution' ); ?>
					<?php if ( ! self::skyhs_wp_sites_on() ) : ?>
						<br><strong><?php esc_html_e( 'The SkyHS WP Sites module is off, so billed site plans, their dashboard tab and the Billed WP Sites admin tab are not available. Turn it on in the SkyHS settings to sell sites per plan.', 'cielo-hosting-solution' ); ?></strong>
					<?php endif; ?>
				</p>
			</div>

			<h3><?php esc_html_e( 'Client dashboard', 'cielo-hosting-solution' ); ?></h3>
			<?php
			self::switch_row( 'client_tab', __( 'WordPress tab', 'cielo-hosting-solution' ), __( 'Adds an "All WordPress Sites" tab listing every site across the client\'s hosting accounts, connected external cPanel accounts and billed site plans, with one-click login. Needs SkyHS hooks version 2.', 'cielo-hosting-solution' ), true );
			?>
			<div class="skyhshoso-wizard-form-group">
				<label for="cielohs-default-view"><?php esc_html_e( 'WordPress tab opens on', 'cielo-hosting-solution' ); ?></label>
				<select id="cielohs-default-view" name="<?php echo esc_attr( self::OPTION ); ?>[default_view]">
					<option value="plan" <?php selected( $o['default_view'], 'plan' ); ?>><?php esc_html_e( 'By plan: sites grouped under each hosting plan', 'cielo-hosting-solution' ); ?></option>
					<option value="all" <?php selected( $o['default_view'], 'all' ); ?>><?php esc_html_e( 'All sites: one table of every site', 'cielo-hosting-solution' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'Clients can switch between the two views on the tab. Their browser remembers the last one they picked.', 'cielo-hosting-solution' ); ?></p>
			</div>
			<?php
			self::switch_row( 'hide_skyhs_tab', __( 'Hide the SkyHS WP Sites tab', 'cielo-hosting-solution' ), __( 'Hides the SkyHS tab where clients buy and manage billed site plans. Existing billed sites still show in the WordPress tab.', 'cielo-hosting-solution' ), true );
			self::switch_row( 'hosting_panel', __( 'WordPress panel on each hosting account', 'cielo-hosting-solution' ), __( 'Lists the WordPress sites on a hosting account below its details, with login and domain change.', 'cielo-hosting-solution' ) );
			self::switch_row( 'cpanel_login', __( 'One-click cPanel login', 'cielo-hosting-solution' ), __( 'Adds a cPanel button to each WordPress site that opens the hosting account\'s cPanel without a password.', 'cielo-hosting-solution' ) );
			self::switch_row( 'client_install', __( 'Clients can add WordPress sites to hosting', 'cielo-hosting-solution' ), __( 'Shows the Install WordPress form. Sites added this way are covered by the hosting plan, not billed per site.', 'cielo-hosting-solution' ), true );
			?>
			<div class="skyhshoso-wizard-form-group">
				<label for="cielohs-max-sites"><?php esc_html_e( 'Most WordPress sites per hosting account', 'cielo-hosting-solution' ); ?></label>
				<input type="number" id="cielohs-max-sites" min="0" max="999" name="<?php echo esc_attr( self::OPTION ); ?>[max_sites]" value="<?php echo esc_attr( $o['max_sites'] ); ?>" style="width:90px;" />
				<p class="description"><?php esc_html_e( 'Clients cannot install more once an account has this many WordPress sites. 0 means no limit.', 'cielo-hosting-solution' ); ?></p>
			</div>
			<?php
			self::switch_row( 'free_subdomain', __( 'Free subdomain setup', 'cielo-hosting-solution' ), __( 'Hosting bought without a domain can be set up on one of the base domains above.', 'cielo-hosting-solution' ) );
			self::switch_row( 'auto_setup', __( 'Set up new hosting automatically', 'cielo-hosting-solution' ), __( 'When a client buys hosting, create the cPanel account at once on a random address under "Address for new hosting", and email the login. Clients can add their own domain later. When off, clients pick an address themselves (Free subdomain setup).', 'cielo-hosting-solution' ) );
			self::switch_row( 'external_cpanel', __( 'External cPanel accounts', 'cielo-hosting-solution' ), __( 'Clients can connect cPanel accounts hosted elsewhere and manage their WordPress sites.', 'cielo-hosting-solution' ) );
			self::switch_row( 'account_access', __( 'cPanel password change', 'cielo-hosting-solution' ), __( 'Hosting owners can set a new cPanel password from the dashboard.', 'cielo-hosting-solution' ) );
			self::switch_row( 'allow_ssh', __( 'Client SSH switch', 'cielo-hosting-solution' ), __( 'Hosting owners can turn SSH access on and off from their dashboard.', 'cielo-hosting-solution' ) );
			?>

			<h3><?php esc_html_e( 'Admin WordPress Fleet page', 'cielo-hosting-solution' ); ?></h3>
			<?php
			self::switch_row( 'fleet_billing', __( 'Database & Billing tab', 'cielo-hosting-solution' ), __( 'Sites on accounts that have a hosting record, with the subscription that pays for them.', 'cielo-hosting-solution' ) );
			self::switch_row( 'fleet_live', __( 'Live Fleet tab', 'cielo-hosting-solution' ), __( 'Every WordPress site on every server, grouped by cPanel account.', 'cielo-hosting-solution' ) );
			self::switch_row( 'fleet_wp_sites', __( 'Billed WP Sites tab', 'cielo-hosting-solution' ), __( 'The SkyHS WordPress Sites manager, for adding, suspending and deleting billed site plans. Needs the SkyHS WP Sites module.', 'cielo-hosting-solution' ), true );
			?>

			<h3><?php esc_html_e( 'Checkout', 'cielo-hosting-solution' ); ?></h3>
			<?php self::switch_row( 'paypal_strict', __( 'PayPal Standard checkout', 'cielo-hosting-solution' ), __( 'One hosting subscription per order: adding a hosting plan empties the cart, other products cannot join it, and the customer goes straight to checkout. Use this when your PayPal account has no Reference Transactions.', 'cielo-hosting-solution' ) ); ?>

			<h3><?php esc_html_e( 'SkyHS hooks', 'cielo-hosting-solution' ); ?></h3>
			<?php self::switch_row( 'auto_patch', __( 'Re-apply after SkyHS updates', 'cielo-hosting-solution' ), __( 'When SkyHS updates itself, put the Cielo hooks back into the new version automatically, if it can be patched.', 'cielo-hosting-solution' ) ); ?>

			<div class="skyhshoso-wizard-actions">
				<div></div>
				<div><button type="submit" class="skyhshoso-wizard-btn skyhshoso-wizard-btn-primary"><?php esc_html_e( 'Save Settings', 'cielo-hosting-solution' ); ?></button></div>
			</div>
		</form>
		<div class="skyhshoso-wizard-form-group" style="margin-top:24px;">
			<label><?php esc_html_e( 'Patch the installed SkyHS', 'cielo-hosting-solution' ); ?></label>
			<p class="description"><?php esc_html_e( 'Cielo needs a few small hooks in SkyHS. It can add them to the SkyHS installed here (the original files are backed up to uploads/cielohs-skyhs-backup), or you can install the patched SkyHS build from the Cielo releases instead.', 'cielo-hosting-solution' ); ?></p>
			<?php Cielo_HS_SkyHS_Patcher::render_box(); ?>
		</div>
		<script>
		jQuery( function ( $ ) {
			var models = <?php echo wp_json_encode( self::MODELS ); ?>;
			var opt = <?php echo wp_json_encode( self::OPTION ); ?>;
			$( '#cielohs-wp-model' ).on( 'change', function () {
				var m = models[ $( this ).val() ];
				if ( ! m ) { return; }
				$.each( m, function ( key, on ) {
					$( 'input[name="' + opt + '[' + key + ']"]' ).prop( 'checked', !! on );
				} );
			} );
			$( '.cielohs-model-switch' ).on( 'change', function () {
				$( '#cielohs-wp-model' ).val( 'custom' );
			} );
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

	/**
	 * One checkbox row. $model marks switches the WordPress sites model sets.
	 */
	private static function switch_row( $key, $label, $help, $model = false ) {
		$on = ! empty( self::get( $key ) );
		?>
		<div class="skyhshoso-wizard-form-group">
			<label><?php echo esc_html( $label . ( $model ? ' *' : '' ) ); ?></label>
			<label style="font-weight:400;">
				<input type="checkbox" class="<?php echo $model ? 'cielohs-model-switch' : ''; ?>" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( $on ); ?> />
				<?php echo esc_html( $help ); ?>
			</label>
		</div>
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
