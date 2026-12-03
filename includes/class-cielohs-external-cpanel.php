<?php
/**
 * External cPanel accounts: clients link a cPanel hosted elsewhere with a
 * cPanel API token, then find its WordPress sites and log into them.
 *
 * Kept in their own post type so SkyHS billing, crons and provisioning never
 * treat them as hosting plans.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_External_CPanel {

	const POST_TYPE = 'cielohs_ext_cpanel';

	/** Connections one user may keep. */
	const MAX_PER_USER = 20;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		if ( ! Cielo_HS_Settings::get( 'external_cpanel' ) ) {
			return; // Records stay; panels and actions are off.
		}
		add_action( 'skyhshoso_hosting_tab_before_list', array( __CLASS__, 'render_panel' ) );

		foreach ( array( 'add', 'update', 'remove', 'sites', 'login' ) as $action ) {
			add_action( 'wp_ajax_cielohs_ext_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'           => __( 'External cPanel accounts', 'cielo-hosting-solution' ),
				'public'          => false,
				'show_ui'         => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title', 'author' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                            */
	/* ------------------------------------------------------------------ */

	public static function encrypt( $value ) {
		return class_exists( 'SkyHSHOSO_Crypto' ) ? SkyHSHOSO_Crypto::encrypt( $value ) : $value;
	}

	private static function decrypt( $value ) {
		return class_exists( 'SkyHSHOSO_Crypto' ) ? SkyHSHOSO_Crypto::decrypt( $value ) : $value;
	}

	/** @return Cielo_HS_CPanel_Direct */
	public static function session( $ext_id ) {
		return new Cielo_HS_CPanel_Direct(
			(string) get_post_meta( $ext_id, '_cielohs_host', true ),
			(string) get_post_meta( $ext_id, '_cielohs_user', true ),
			(string) self::decrypt( (string) get_post_meta( $ext_id, '_cielohs_token', true ) )
		);
	}

	/** @return WP_Post[] */
	private static function accounts_for_current_user() {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_PER_USER * 5,
				'author__in'     => Cielo_HS_Access::visible_owner_ids(),
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Read and check the posted connection fields.
	 *
	 * @return array|WP_Error { host, user, token }
	 */
	private static function posted_credentials( $token_required ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify the nonce first.
		$host  = isset( $_POST['host'] ) ? Cielo_HS_Access::clean_domain( wp_unslash( $_POST['host'] ) ) : false;
		$user  = isset( $_POST['username'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_POST['username'] ) ) ) ) : '';
		$token = isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! $host ) {
			return new WP_Error( 'cielohs_host', __( 'Enter the cPanel server name or your domain, like example.com.', 'cielo-hosting-solution' ) );
		}
		if ( ! preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $user ) ) {
			return new WP_Error( 'cielohs_user', __( 'Enter your cPanel username.', 'cielo-hosting-solution' ) );
		}
		if ( $token_required && ! preg_match( '/^[A-Za-z0-9]{20,64}$/', $token ) ) {
			return new WP_Error( 'cielohs_token', __( 'Paste the API token from cPanel > Security > Manage API Tokens.', 'cielo-hosting-solution' ) );
		}
		if ( '' !== $token && ! preg_match( '/^[A-Za-z0-9]{20,64}$/', $token ) ) {
			return new WP_Error( 'cielohs_token', __( 'That API token does not look right.', 'cielo-hosting-solution' ) );
		}
		return array(
			'host'  => $host,
			'user'  => $user,
			'token' => $token,
		);
	}

	private static function require_owner( $ext_id ) {
		if ( (int) get_post_field( 'post_author', $ext_id ) !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only the person who connected this account can change it.', 'cielo-hosting-solution' ) ), 403 );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                          */
	/* ------------------------------------------------------------------ */

	public static function render_panel() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		// With the WordPress tab on, external accounts live there, next to the client's plans.
		if ( doing_action( 'skyhshoso_hosting_tab_before_list' ) && Cielo_HS_Settings::get( 'client_tab' ) ) {
			return;
		}
		$accounts = self::accounts_for_current_user();
		?>
		<div class="cielohs-panel cielohs-external">
			<div class="cielohs-card">
				<div class="cielohs-card-head">
					<h3><?php esc_html_e( 'cPanel accounts hosted elsewhere', 'cielo-hosting-solution' ); ?></h3>
					<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-toggle" data-target="#cielohs-ext-add"><?php esc_html_e( 'Connect a cPanel account', 'cielo-hosting-solution' ); ?></button>
				</div>

				<form id="cielohs-ext-add" class="cielohs-form cielohs-ext-add" hidden>
					<p class="cielohs-muted"><?php esc_html_e( 'In that cPanel, open Security > Manage API Tokens, create a token, and paste it here. The token is stored encrypted.', 'cielo-hosting-solution' ); ?></p>
					<div class="cielohs-grid">
						<label class="cielohs-field"><?php esc_html_e( 'Server or domain', 'cielo-hosting-solution' ); ?><input type="text" name="host" placeholder="example.com" required autocomplete="off"></label>
						<label class="cielohs-field"><?php esc_html_e( 'cPanel username', 'cielo-hosting-solution' ); ?><input type="text" name="username" required autocomplete="off"></label>
						<label class="cielohs-field"><?php esc_html_e( 'API token', 'cielo-hosting-solution' ); ?><input type="password" name="token" required autocomplete="off"></label>
					</div>
					<div class="cielohs-actions"><button type="submit" class="skyhshoso-button skyhshoso-button-primary"><?php esc_html_e( 'Connect', 'cielo-hosting-solution' ); ?></button></div>
					<div class="cielohs-result" aria-live="polite"></div>
				</form>

				<?php if ( empty( $accounts ) ) : ?>
					<p class="cielohs-muted"><?php esc_html_e( 'None connected yet.', 'cielo-hosting-solution' ); ?></p>
				<?php endif; ?>

				<?php foreach ( $accounts as $acct ) : ?>
					<?php
					$host     = (string) get_post_meta( $acct->ID, '_cielohs_host', true );
					$user     = (string) get_post_meta( $acct->ID, '_cielohs_user', true );
					$is_owner = (int) $acct->post_author === get_current_user_id() || current_user_can( 'manage_options' );
					?>
					<div class="cielohs-ext" data-ext-id="<?php echo esc_attr( $acct->ID ); ?>">
						<div class="cielohs-card-head">
							<div>
								<strong><?php echo esc_html( $host ); ?></strong>
								<span class="cielohs-muted"><?php echo esc_html( $user ); ?></span>
							</div>
							<div class="cielohs-actions">
								<a class="skyhshoso-button skyhshoso-button-secondary" href="<?php echo esc_url( 'https://' . $host . ':2083/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open cPanel', 'cielo-hosting-solution' ); ?></a>
								<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-ext-scan"><?php esc_html_e( 'Find WordPress sites', 'cielo-hosting-solution' ); ?></button>
								<?php if ( $is_owner ) : ?>
									<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-toggle" data-target="#cielohs-ext-edit-<?php echo esc_attr( $acct->ID ); ?>"><?php esc_html_e( 'Edit access', 'cielo-hosting-solution' ); ?></button>
									<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-ext-remove"><?php esc_html_e( 'Remove', 'cielo-hosting-solution' ); ?></button>
								<?php endif; ?>
							</div>
						</div>
						<div class="cielohs-sites" aria-live="polite"></div>
						<?php if ( $is_owner ) : ?>
							<form id="cielohs-ext-edit-<?php echo esc_attr( $acct->ID ); ?>" class="cielohs-form cielohs-ext-edit" hidden>
								<div class="cielohs-grid">
									<label class="cielohs-field"><?php esc_html_e( 'Server or domain', 'cielo-hosting-solution' ); ?><input type="text" name="host" value="<?php echo esc_attr( $host ); ?>" required></label>
									<label class="cielohs-field"><?php esc_html_e( 'cPanel username', 'cielo-hosting-solution' ); ?><input type="text" name="username" value="<?php echo esc_attr( $user ); ?>" required></label>
									<label class="cielohs-field"><?php esc_html_e( 'New API token', 'cielo-hosting-solution' ); ?><input type="password" name="token" placeholder="<?php esc_attr_e( 'Leave empty to keep the current one', 'cielo-hosting-solution' ); ?>" autocomplete="off"></label>
								</div>
								<div class="cielohs-actions"><button type="submit" class="skyhshoso-button skyhshoso-button-primary"><?php esc_html_e( 'Save', 'cielo-hosting-solution' ); ?></button></div>
							</form>
						<?php endif; ?>
						<div class="cielohs-result" aria-live="polite"></div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                               */
	/* ------------------------------------------------------------------ */

	public static function ajax_add() {
		check_ajax_referer( Cielo_HS_Access::CLIENT_NONCE, 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in again.', 'cielo-hosting-solution' ) ), 401 );
		}
		$owned = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'author'         => get_current_user_id(),
				'posts_per_page' => self::MAX_PER_USER,
				'fields'         => 'ids',
			)
		);
		if ( count( $owned ) >= self::MAX_PER_USER ) {
			wp_send_json_error( array( 'message' => __( 'You have reached the limit of connected accounts.', 'cielo-hosting-solution' ) ) );
		}

		$creds = self::posted_credentials( true );
		if ( is_wp_error( $creds ) ) {
			wp_send_json_error( array( 'message' => $creds->get_error_message() ) );
		}
		$test = ( new Cielo_HS_CPanel_Direct( $creds['host'], $creds['user'], $creds['token'] ) )->test();
		if ( is_wp_error( $test ) ) {
			/* translators: %s: error detail. */
			wp_send_json_error( array( 'message' => sprintf( __( 'Could not connect: %s', 'cielo-hosting-solution' ), $test->get_error_message() ) ) );
		}

		$ext_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $creds['user'] . '@' . $creds['host'],
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $ext_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not save the connection.', 'cielo-hosting-solution' ) ) );
		}
		update_post_meta( $ext_id, '_cielohs_host', $creds['host'] );
		update_post_meta( $ext_id, '_cielohs_user', $creds['user'] );
		update_post_meta( $ext_id, '_cielohs_token', self::encrypt( $creds['token'] ) );

		wp_send_json_success(
			array(
				'message' => __( 'cPanel account connected.', 'cielo-hosting-solution' ),
				'reload'  => true,
			)
		);
	}

	public static function ajax_update() {
		$ext_id = Cielo_HS_Access::verify_client_request( 'ext_id' );
		self::require_owner( $ext_id );
		$creds = self::posted_credentials( false );
		if ( is_wp_error( $creds ) ) {
			wp_send_json_error( array( 'message' => $creds->get_error_message() ) );
		}
		if ( '' === $creds['token'] ) {
			$creds['token'] = (string) self::decrypt( (string) get_post_meta( $ext_id, '_cielohs_token', true ) );
		}
		$test = ( new Cielo_HS_CPanel_Direct( $creds['host'], $creds['user'], $creds['token'] ) )->test();
		if ( is_wp_error( $test ) ) {
			/* translators: %s: error detail. */
			wp_send_json_error( array( 'message' => sprintf( __( 'Could not connect: %s', 'cielo-hosting-solution' ), $test->get_error_message() ) ) );
		}
		wp_update_post(
			array(
				'ID'         => $ext_id,
				'post_title' => $creds['user'] . '@' . $creds['host'],
			)
		);
		update_post_meta( $ext_id, '_cielohs_host', $creds['host'] );
		update_post_meta( $ext_id, '_cielohs_user', $creds['user'] );
		update_post_meta( $ext_id, '_cielohs_token', self::encrypt( $creds['token'] ) );
		wp_send_json_success(
			array(
				'message' => __( 'Saved.', 'cielo-hosting-solution' ),
				'reload'  => true,
			)
		);
	}

	public static function ajax_remove() {
		$ext_id = Cielo_HS_Access::verify_client_request( 'ext_id' );
		self::require_owner( $ext_id );
		wp_delete_post( $ext_id, true );
		wp_send_json_success(
			array(
				'message' => __( 'Connection removed.', 'cielo-hosting-solution' ),
				'reload'  => true,
			)
		);
	}

	public static function ajax_sites() {
		$ext_id = Cielo_HS_Access::verify_client_request( 'ext_id' );
		$sites  = self::session( $ext_id )->find_wordpress();
		if ( is_wp_error( $sites ) ) {
			wp_send_json_error( array( 'message' => $sites->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'sites' => array_map(
					function ( $s ) {
						return array( 'url' => untrailingslashit( $s['url'] ) );
					},
					$sites
				),
			)
		);
	}

	public static function ajax_login() {
		$ext_id = Cielo_HS_Access::verify_client_request( 'ext_id' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_client_request().
		$site_url = isset( $_POST['site_url'] ) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : '';
		$url      = self::session( $ext_id )->wp_login_url( $site_url );
		if ( is_wp_error( $url ) ) {
			wp_send_json_error( array( 'message' => $url->get_error_message() ) );
		}
		wp_send_json_success( array( 'url' => $url ) );
	}
}
