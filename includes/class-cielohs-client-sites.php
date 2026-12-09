<?php
/**
 * Client dashboard: WordPress sites on a hosting account (list, one-click
 * admin login, install, change domain) and account access (cPanel
 * password, SSH). Rendered below SkyHS's hosting detail screen.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_Client_Sites {

	const POST_TYPE = 'cielohs_site';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'skyhshoso_hosting_detail_after', array( __CLASS__, 'render_panel' ) );

		foreach ( array( 'list_sites', 'wp_login', 'cpanel_login', 'install_wp', 'change_domain', 'reset_password', 'ssh' ) as $action ) {
			add_action( 'wp_ajax_cielohs_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * Sites installed from the dashboard, so admins can see who made what.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'           => __( 'Cielo WordPress sites', 'cielo-hosting-solution' ),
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
	/* Rendering                                                          */
	/* ------------------------------------------------------------------ */

	public static function render_panel( $hosting_id ) {
		$hosting_id = (int) $hosting_id;
		if ( ! Cielo_HS_Access::can_manage( $hosting_id ) || 'skyhshoso_hosting' !== get_post_type( $hosting_id ) ) {
			return;
		}
		if ( ! Cielo_HS_Provisioning::subscription_allows_setup( $hosting_id ) ) {
			return; // SkyHS already shows the suspended message.
		}

		$username = (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
		if ( '' === $username ) {
			if ( Cielo_HS_Settings::get( 'free_subdomain' ) ) {
				self::render_free_subdomain( $hosting_id );
			}
			return;
		}

		$is_owner    = (int) get_post_field( 'post_author', $hosting_id ) === get_current_user_id() || current_user_can( 'manage_options' );
		$show_sites  = (bool) Cielo_HS_Settings::get( 'hosting_panel' );
		$show_access = $is_owner && ( Cielo_HS_Settings::get( 'account_access' ) || Cielo_HS_Settings::get( 'allow_ssh' ) );
		if ( ! $show_sites && ! $show_access ) {
			return;
		}
		?>
		<div class="cielohs-panel" data-hosting-id="<?php echo esc_attr( $hosting_id ); ?>">
			<?php
			if ( $show_sites ) {
				$all_url = Cielo_HS_Settings::get( 'client_tab' ) ? add_query_arg( 'tab', Cielo_HS_Client_Tab::TAB, remove_query_arg( 'hosting_id' ) ) : '';
				self::render_sites_card( $hosting_id, __( 'WordPress sites on this plan', 'cielo-hosting-solution' ), '', 'inline', $all_url );
			}
			if ( $show_access ) {
				self::render_access_card();
			}
			?>
		</div>
		<?php
	}

	/**
	 * A plan as the WordPress tab shows it, or null when it has no cPanel
	 * account yet or is not active.
	 *
	 * @return array|null { label, primary, ready }
	 */
	public static function plan_summary( $hosting_id ) {
		$hosting_id = (int) $hosting_id;
		if ( ! Cielo_HS_Access::can_manage( $hosting_id ) || 'skyhshoso_hosting' !== get_post_type( $hosting_id ) ) {
			return null;
		}
		$domain = (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true );
		return array(
			'label'   => get_post_field( 'post_title', $hosting_id ) . ( $domain ? ' · ' . $domain : '' ),
			'primary' => $domain,
			'ready'   => '' !== (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true ) && Cielo_HS_Provisioning::subscription_allows_setup( $hosting_id ),
		);
	}

	/**
	 * One plan on the WordPress tab: the same sites card as the plan's own
	 * page, with "Add a site to this plan" opening the tab's shared form.
	 */
	public static function render_overview_panel( $hosting_id, $label, $manage_url = '' ) {
		?>
		<div class="cielohs-panel cielohs-plan" data-hosting-id="<?php echo esc_attr( (int) $hosting_id ); ?>" data-plan-label="<?php echo esc_attr( $label ); ?>" data-manage-url="<?php echo esc_url( $manage_url ); ?>">
			<?php self::render_sites_card( (int) $hosting_id, $label, $manage_url, 'shared' ); ?>
		</div>
		<?php
	}

	/**
	 * Sites list plus the install form (when clients may add sites).
	 */
	private static function render_sites_card( $hosting_id, $heading, $manage_url = '', $form = 'inline', $all_url = '' ) {
		$primary = (string) get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true );
		$install = (bool) Cielo_HS_Settings::get( 'client_install' );
		?>
			<div class="cielohs-card">
				<div class="cielohs-card-head">
					<h3><?php echo esc_html( $heading ); ?></h3>
					<div class="cielohs-actions">
						<?php if ( $manage_url ) : ?>
							<a class="skyhshoso-button skyhshoso-button-secondary" href="<?php echo esc_url( $manage_url ); ?>"><?php esc_html_e( 'Manage plan', 'cielo-hosting-solution' ); ?></a>
						<?php endif; ?>
						<?php if ( $all_url ) : ?>
							<a class="skyhshoso-button skyhshoso-button-secondary" href="<?php echo esc_url( $all_url ); ?>"><?php esc_html_e( 'All my WordPress sites', 'cielo-hosting-solution' ); ?></a>
						<?php endif; ?>
						<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-refresh-sites"><?php esc_html_e( 'Refresh', 'cielo-hosting-solution' ); ?></button>
						<?php if ( $install && 'inline' === $form ) : ?>
							<button type="button" class="skyhshoso-button skyhshoso-button-primary cielohs-toggle" data-target="#cielohs-install-<?php echo esc_attr( $hosting_id ); ?>"><?php esc_html_e( 'Add WordPress site', 'cielo-hosting-solution' ); ?></button>
						<?php elseif ( $install ) : ?>
							<button type="button" class="skyhshoso-button skyhshoso-button-primary cielohs-add-to-plan" data-plan="<?php echo esc_attr( $hosting_id ); ?>"><?php esc_html_e( 'Add a site to this plan', 'cielo-hosting-solution' ); ?></button>
						<?php endif; ?>
					</div>
				</div>

				<div class="cielohs-sites" aria-live="polite"><p class="cielohs-muted"><?php esc_html_e( 'Looking for WordPress sites…', 'cielo-hosting-solution' ); ?></p></div>

				<?php
				if ( $install && 'inline' === $form ) {
					self::render_install_form(
						'cielohs-install-' . $hosting_id,
						array(
							$hosting_id => array(
								'label'   => $heading,
								'primary' => $primary,
							),
						)
					);
				}
				?>
			</div>
		<?php
	}

	/**
	 * The install form. One plan: the plan is fixed. Several plans (the
	 * WordPress tab): the client picks the plan in the form.
	 *
	 * @param string  $form_id Element ID.
	 * @param array[] $plans   hosting_id => { label, primary }.
	 */
	private static function render_install_form( $form_id, array $plans ) {
		$first   = reset( $plans );
		$primary = 1 === count( $plans ) ? (string) $first['primary'] : '';
		$bases   = Cielo_HS_Settings::base_domains();
		if ( $primary && ! in_array( $primary, $bases, true ) ) {
			array_unshift( $bases, $primary );
		}
		$engines = Cielo_HS_Settings::engines();
		$default = (string) Cielo_HS_Settings::get( 'default_engine' );
		$labels  = Cielo_HS_Settings::engine_labels();
		$sets    = Cielo_HS_Settings::allowed_wpt_sets();
		?>
				<form class="cielohs-install" id="<?php echo esc_attr( $form_id ); ?>" hidden>
					<h4 class="cielohs-install-title"><?php esc_html_e( 'Install WordPress', 'cielo-hosting-solution' ); ?></h4>

					<?php if ( 1 === count( $plans ) ) : ?>
						<input type="hidden" name="hosting_id" value="<?php echo esc_attr( key( $plans ) ); ?>">
					<?php else : ?>
						<div class="cielohs-step">
							<h5><?php esc_html_e( 'Hosting plan', 'cielo-hosting-solution' ); ?></h5>
							<label class="cielohs-field">
								<span class="screen-reader-text"><?php esc_html_e( 'Hosting plan', 'cielo-hosting-solution' ); ?></span>
								<select name="hosting_id">
									<?php foreach ( $plans as $plan_id => $plan ) : ?>
										<option value="<?php echo esc_attr( $plan_id ); ?>"><?php echo esc_html( $plan['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						</div>
					<?php endif; ?>

					<fieldset class="cielohs-step">
						<legend><h5><?php esc_html_e( 'Web address', 'cielo-hosting-solution' ); ?></h5></legend>
						<div class="cielohs-choices">
							<label class="cielohs-choice">
								<input type="radio" name="address_mode" value="sub" checked>
								<span><strong><?php esc_html_e( 'Free address', 'cielo-hosting-solution' ); ?></strong><small><?php esc_html_e( 'A name on one of our domains', 'cielo-hosting-solution' ); ?></small></span>
							</label>
							<label class="cielohs-choice">
								<input type="radio" name="address_mode" value="own">
								<span><strong><?php esc_html_e( 'My own domain', 'cielo-hosting-solution' ); ?></strong><small><?php esc_html_e( 'A domain you already own', 'cielo-hosting-solution' ); ?></small></span>
							</label>
							<?php if ( 1 === count( $plans ) && $primary ) : ?>
								<label class="cielohs-choice">
									<input type="radio" name="address_mode" value="primary">
									<span><strong><?php esc_html_e( 'Main domain', 'cielo-hosting-solution' ); ?></strong><small><?php echo esc_html( $primary ); ?></small></span>
								</label>
							<?php elseif ( count( $plans ) > 1 ) : ?>
								<label class="cielohs-choice">
									<input type="radio" name="address_mode" value="primary">
									<span><strong><?php esc_html_e( 'Main domain', 'cielo-hosting-solution' ); ?></strong><small><?php esc_html_e( 'The plan\'s own domain', 'cielo-hosting-solution' ); ?></small></span>
								</label>
							<?php endif; ?>
						</div>
						<div class="cielohs-mode-sub">
							<label class="cielohs-field"><?php esc_html_e( 'Site name', 'cielo-hosting-solution' ); ?>
								<span class="cielohs-domain-input">
									<input type="text" name="label" placeholder="<?php esc_attr_e( 'mysite', 'cielo-hosting-solution' ); ?>" pattern="[a-z0-9-]{1,32}" autocomplete="off">
									<span class="cielohs-dot">.</span>
									<select name="base" aria-label="<?php esc_attr_e( 'Domain', 'cielo-hosting-solution' ); ?>">
										<?php foreach ( $bases as $base ) : ?>
											<option value="<?php echo esc_attr( $base ); ?>"><?php echo esc_html( $base ); ?></option>
										<?php endforeach; ?>
									</select>
								</span>
							</label>
							<p class="cielohs-hint"><?php esc_html_e( 'Lowercase letters, numbers and hyphens. Leave empty to get a random name.', 'cielo-hosting-solution' ); ?></p>
						</div>
						<div class="cielohs-mode-own" hidden>
							<label class="cielohs-field"><?php esc_html_e( 'Domain', 'cielo-hosting-solution' ); ?>
								<input type="text" name="own_domain" placeholder="example.com" autocomplete="off">
							</label>
							<p class="cielohs-hint"><?php esc_html_e( 'Point the domain at this server (A record or nameservers) so the site works and gets an SSL certificate.', 'cielo-hosting-solution' ); ?></p>
						</div>
					</fieldset>

					<div class="cielohs-step">
						<h5><?php esc_html_e( 'Site details', 'cielo-hosting-solution' ); ?></h5>
						<div class="cielohs-grid">
							<label class="cielohs-field"><?php esc_html_e( 'Site title', 'cielo-hosting-solution' ); ?>
								<input type="text" name="title" value="<?php esc_attr_e( 'My WordPress Site', 'cielo-hosting-solution' ); ?>">
							</label>
							<label class="cielohs-field"><?php esc_html_e( 'Admin email', 'cielo-hosting-solution' ); ?>
								<input type="email" name="admin_email" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>">
							</label>
							<label class="cielohs-field"><?php esc_html_e( 'Admin username', 'cielo-hosting-solution' ); ?>
								<input type="text" name="admin_user" value="" placeholder="<?php esc_attr_e( 'Leave empty to generate', 'cielo-hosting-solution' ); ?>" autocomplete="off">
							</label>
							<label class="cielohs-field"><?php esc_html_e( 'Admin password', 'cielo-hosting-solution' ); ?>
								<input type="password" name="admin_pass" placeholder="<?php esc_attr_e( 'Leave empty to generate', 'cielo-hosting-solution' ); ?>" autocomplete="new-password">
							</label>
						</div>
						<p class="cielohs-hint"><?php esc_html_e( 'A generated password is shown once when the install starts, so you can save it.', 'cielo-hosting-solution' ); ?></p>
					</div>

					<?php if ( count( $engines ) > 1 || $sets ) : ?>
						<div class="cielohs-step">
							<h5><?php esc_html_e( 'Options', 'cielo-hosting-solution' ); ?></h5>
							<div class="cielohs-grid">
					<?php endif; ?>
								<label class="cielohs-field" <?php echo count( $engines ) < 2 ? 'hidden' : ''; ?>><?php esc_html_e( 'Installer', 'cielo-hosting-solution' ); ?>
									<select name="engine">
										<?php foreach ( $engines as $engine ) : ?>
											<option value="<?php echo esc_attr( $engine ); ?>" <?php selected( $default, $engine ); ?>><?php echo esc_html( $labels[ $engine ] ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<?php if ( $sets ) : ?>
									<label class="cielohs-field"><?php esc_html_e( 'Starter plugins', 'cielo-hosting-solution' ); ?>
										<select name="set_id">
											<option value="0"><?php esc_html_e( 'None (clean install)', 'cielo-hosting-solution' ); ?></option>
											<?php foreach ( $sets as $set_id => $set_name ) : ?>
												<option value="<?php echo esc_attr( $set_id ); ?>"><?php echo esc_html( $set_name ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
								<?php endif; ?>
					<?php if ( count( $engines ) > 1 || $sets ) : ?>
							</div>
						</div>
					<?php endif; ?>

					<div class="cielohs-actions cielohs-install-actions">
						<button type="submit" class="skyhshoso-button skyhshoso-button-primary"><?php esc_html_e( 'Install WordPress', 'cielo-hosting-solution' ); ?></button>
						<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-toggle" data-target="#<?php echo esc_attr( $form_id ); ?>"><?php esc_html_e( 'Cancel', 'cielo-hosting-solution' ); ?></button>
					</div>
					<div class="cielohs-result" aria-live="polite"></div>
				</form>
		<?php
	}

	/**
	 * The WordPress tab's single install form, for every active plan.
	 *
	 * @param array[] $plans hosting_id => { label, primary }.
	 */
	public static function render_shared_install_form( array $plans ) {
		if ( ! $plans || ! Cielo_HS_Settings::get( 'client_install' ) ) {
			return;
		}
		echo '<div class="cielohs-panel cielohs-shared-install"><div class="cielohs-card">';
		self::render_install_form( 'cielohs-install-all', $plans );
		echo '</div></div>';
	}

	/**
	 * cPanel password and SSH, for the hosting owner.
	 */
	private static function render_access_card() {
		?>
				<div class="cielohs-card">
					<div class="cielohs-card-head"><h3><?php esc_html_e( 'Account access', 'cielo-hosting-solution' ); ?></h3></div>
					<?php if ( Cielo_HS_Settings::get( 'account_access' ) ) : ?>
					<form class="cielohs-form cielohs-password-form">
						<label class="cielohs-field"><?php esc_html_e( 'New cPanel password', 'cielo-hosting-solution' ); ?>
							<input type="password" name="password" minlength="10" autocomplete="new-password" required>
						</label>
						<div class="cielohs-actions"><button type="submit" class="skyhshoso-button skyhshoso-button-secondary"><?php esc_html_e( 'Change password', 'cielo-hosting-solution' ); ?></button></div>
						<div class="cielohs-result" aria-live="polite"></div>
					</form>
					<?php endif; ?>
					<?php if ( Cielo_HS_Settings::get( 'allow_ssh' ) ) : ?>
						<form class="cielohs-form cielohs-ssh-form">
							<p class="cielohs-muted"><?php esc_html_e( 'SSH lets you connect to the account from a terminal.', 'cielo-hosting-solution' ); ?></p>
							<div class="cielohs-actions">
								<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-ssh" data-enable="1"><?php esc_html_e( 'Turn SSH on', 'cielo-hosting-solution' ); ?></button>
								<button type="button" class="skyhshoso-button skyhshoso-button-secondary cielohs-ssh" data-enable="0"><?php esc_html_e( 'Turn SSH off', 'cielo-hosting-solution' ); ?></button>
							</div>
							<div class="cielohs-result" aria-live="polite"></div>
						</form>
					<?php endif; ?>
				</div>
		<?php
	}

	private static function render_free_subdomain( $hosting_id ) {
		$bases = Cielo_HS_Settings::base_domains();
		if ( empty( $bases ) || ! (int) get_post_meta( $hosting_id, 'skyhshoso_server_id', true ) ) {
			return;
		}
		?>
		<div class="cielohs-panel" data-hosting-id="<?php echo esc_attr( $hosting_id ); ?>">
			<div class="cielohs-card">
				<div class="cielohs-card-head"><h3><?php esc_html_e( 'No domain yet?', 'cielo-hosting-solution' ); ?></h3></div>
				<p class="cielohs-muted"><?php esc_html_e( 'Start on a free address now. You can add your own domain to a site later.', 'cielo-hosting-solution' ); ?></p>
				<form class="cielohs-form cielohs-free-subdomain">
					<div class="cielohs-row">
						<input type="text" name="label" placeholder="<?php esc_attr_e( 'mysite', 'cielo-hosting-solution' ); ?>" pattern="[a-z0-9-]{3,32}" autocomplete="off">
						<span>.</span>
						<select name="base">
							<?php foreach ( $bases as $base ) : ?>
								<option value="<?php echo esc_attr( $base ); ?>"><?php echo esc_html( $base ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="cielohs-actions"><button type="submit" class="skyhshoso-button skyhshoso-button-primary"><?php esc_html_e( 'Use this address', 'cielo-hosting-solution' ); ?></button></div>
					<div class="cielohs-result" aria-live="polite"></div>
				</form>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                               */
	/* ------------------------------------------------------------------ */

	/** @return array The for_hosting() bundle; sends a JSON error when unavailable. */
	private static function account_or_fail( $hosting_id ) {
		if ( ! Cielo_HS_Provisioning::subscription_allows_setup( $hosting_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This plan is not active.', 'cielo-hosting-solution' ) ) );
		}
		$account = Cielo_HS_WHM::for_hosting( $hosting_id );
		if ( is_wp_error( $account ) ) {
			$out = array( 'message' => $account->get_error_message() );
			if ( 'cielohs_no_account' === $account->get_error_code() && current_user_can( 'manage_options' ) ) {
				$out['can_create'] = true; // Admins get a "Create the cPanel account" button.
			}
			wp_send_json_error( $out );
		}
		return $account;
	}

	public static function ajax_list_sites() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		$account    = self::account_or_fail( $hosting_id );
		$notes      = array();
		$sites      = self::collect_sites( $account, $hosting_id, $notes );
		$out        = array();
		if ( current_user_can( 'manage_options' ) ) {
			// Admins see what the scan did, to tell "no sites" from "could not look".
			array_unshift( $notes, 'cPanel account: ' . $account['username'] );
			$out['notes'] = $notes;
		}
		if ( is_wp_error( $sites ) ) {
			$out['message'] = $sites->get_error_message();
			wp_send_json_error( $out );
		}
		$out['sites'] = $sites;
		wp_send_json_success( $out );
	}

	/**
	 * WordPress sites on an account: sites added from this plan, WP
	 * Toolkit's list, and a file scan of every domain.
	 *
	 * @param array    $account    From Cielo_HS_WHM::for_hosting().
	 * @param int      $hosting_id Plan, for the sites added from it.
	 * @param string[] $notes      Filled with what each source found.
	 * @return array[]|WP_Error Each with a url.
	 */
	private static function collect_sites( $account, $hosting_id = 0, &$notes = array() ) {
		$sites = array();
		$add   = function ( $url ) use ( &$sites ) {
			$url = untrailingslashit( (string) $url );
			$key = strtolower( preg_replace( '#^https?://(www\.)?#i', '', $url ) );
			if ( '' !== $key && ! isset( $sites[ $key ] ) ) {
				$sites[ $key ] = array( 'url' => $url );
			}
		};

		$recorded = $hosting_id ? self::recorded_sites( $hosting_id ) : array();
		foreach ( $recorded as $url ) {
			$add( $url );
		}
		$notes[] = sprintf( 'Sites added from this plan: %d', count( $recorded ) );

		$wpt = Cielo_HS_WHM::wpt_installations( $account['server_id'], $account['username'] );
		if ( is_wp_error( $wpt ) ) {
			$notes[] = 'WP Toolkit: ' . $wpt->get_error_message();
		} else {
			foreach ( $wpt as $inst ) {
				$add( $inst['url'] );
			}
			$notes[] = sprintf( 'WP Toolkit: %d', count( $wpt ) );
		}

		// WP Toolkit misses sites installed by hand or by other installers.
		$found = $account['session']->find_wordpress();
		$notes = array_merge( $notes, $account['session']->scan_notes() );
		if ( ! is_wp_error( $found ) ) {
			foreach ( $found as $site ) {
				$add( $site['url'] );
			}
		} elseif ( ! $sites ) {
			return $found;
		}
		ksort( $sites );
		return array_values( $sites );
	}

	/** @return string[] Site URLs recorded for the plan (installed from the dashboard, or moved from 1.x). */
	private static function recorded_sites( $hosting_id ) {
		$ids  = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'meta_key'       => '_cielohs_hosting_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one plan.
				'meta_value'     => (int) $hosting_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one plan.
			)
		);
		$urls = array();
		foreach ( $ids as $id ) {
			$url = (string) get_post_meta( $id, '_cielohs_site_url', true );
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}
		return $urls;
	}

	public static function ajax_wp_login() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		$account    = self::account_or_fail( $hosting_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_client_request().
		$site_url = isset( $_POST['site_url'] ) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : '';
		$url      = $account['session']->wp_login_url( $site_url );
		if ( is_wp_error( $url ) ) {
			wp_send_json_error( array( 'message' => $url->get_error_message() ) );
		}
		wp_send_json_success( array( 'url' => $url ) );
	}

	/**
	 * One-click cPanel login for the plan's account, through WHM's
	 * create_user_session. Anyone who may manage the plan may use it, as in
	 * SkyHS's own cPanel button.
	 */
	public static function ajax_cpanel_login() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		if ( ! Cielo_HS_Settings::get( 'cpanel_login' ) ) {
			wp_send_json_error( array( 'message' => __( 'cPanel login is turned off on this site.', 'cielo-hosting-solution' ) ), 403 );
		}
		$account = self::account_or_fail( $hosting_id );
		$res     = $account['api']->call(
			'create_user_session',
			array(
				'api.version' => 1,
				'user'        => $account['username'],
				'service'     => 'cpaneld',
			)
		);
		if ( empty( $res['data']['url'] ) ) {
			$reason = isset( $res['metadata']['reason'] ) ? $res['metadata']['reason'] : __( 'no answer from the server', 'cielo-hosting-solution' );
			self::log( 'cPanel login failed for hosting ' . $hosting_id . ': ' . $reason );
			/* translators: %s: error from WHM. */
			wp_send_json_error( array( 'message' => sprintf( __( 'Could not open cPanel: %s', 'cielo-hosting-solution' ), wp_strip_all_tags( (string) $reason ) ) ) );
		}
		wp_send_json_success( array( 'url' => esc_url_raw( $res['data']['url'] ) ) );
	}

	public static function ajax_install_wp() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		if ( ! Cielo_HS_Settings::get( 'client_install' ) ) {
			wp_send_json_error( array( 'message' => __( 'Adding WordPress sites is turned off.', 'cielo-hosting-solution' ) ), 403 );
		}
		$account = self::account_or_fail( $hosting_id );
		$max     = (int) Cielo_HS_Settings::get( 'max_sites' );
		if ( $max > 0 ) {
			$existing = self::collect_sites( $account, $hosting_id );
			if ( ! is_wp_error( $existing ) && count( $existing ) >= $max ) {
				wp_send_json_error(
					array(
						/* translators: %d: site limit. */
						'message' => sprintf( _n( 'This hosting plan allows %d WordPress site.', 'This hosting plan allows %d WordPress sites.', $max, 'cielo-hosting-solution' ), $max ),
					)
				);
			}
		}
		$session    = $account['session'];
		$primary    = Cielo_HS_Access::clean_domain( $account['domain'] );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_client_request().
		$mode   = isset( $_POST['address_mode'] ) ? sanitize_key( wp_unslash( $_POST['address_mode'] ) ) : 'sub';
		$engine = isset( $_POST['engine'] ) ? sanitize_key( wp_unslash( $_POST['engine'] ) ) : (string) Cielo_HS_Settings::get( 'default_engine' );
		$set_id = isset( $_POST['set_id'] ) ? absint( wp_unslash( $_POST['set_id'] ) ) : 0;
		$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$a_user = isset( $_POST['admin_user'] ) ? sanitize_user( wp_unslash( $_POST['admin_user'] ), true ) : '';
		$a_mail = isset( $_POST['admin_email'] ) ? sanitize_email( wp_unslash( $_POST['admin_email'] ) ) : '';
		$a_pass = isset( $_POST['admin_pass'] ) ? (string) wp_unslash( $_POST['admin_pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are used verbatim.
		$label  = isset( $_POST['label'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_POST['label'] ) ) ) ) : '';
		$base   = isset( $_POST['base'] ) ? Cielo_HS_Access::clean_domain( wp_unslash( $_POST['base'] ) ) : false;
		$own    = isset( $_POST['own_domain'] ) ? Cielo_HS_Access::clean_domain( wp_unslash( $_POST['own_domain'] ) ) : false;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! in_array( $engine, Cielo_HS_Settings::engines(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'That installer is not available.', 'cielo-hosting-solution' ) ) );
		}
		if ( $set_id && ! array_key_exists( $set_id, Cielo_HS_Settings::allowed_wpt_sets() ) ) {
			$set_id = 0;
		}

		// 1. Work out the address.
		if ( 'primary' === $mode ) {
			if ( ! $primary ) {
				wp_send_json_error( array( 'message' => __( 'This account has no main domain.', 'cielo-hosting-solution' ) ) );
			}
			$domain = $primary;
		} elseif ( 'own' === $mode ) {
			if ( ! $own ) {
				wp_send_json_error( array( 'message' => __( 'Enter a valid domain, like example.com.', 'cielo-hosting-solution' ) ) );
			}
			$domain = $own;
		} else {
			$allowed_bases = Cielo_HS_Settings::base_domains();
			if ( $primary ) {
				$allowed_bases[] = $primary;
			}
			if ( ! $base || ! in_array( $base, $allowed_bases, true ) ) {
				wp_send_json_error( array( 'message' => __( 'Pick one of the offered domains.', 'cielo-hosting-solution' ) ) );
			}
			if ( '' === $label ) {
				$label = 'wp' . strtolower( wp_generate_password( 5, false, false ) );
			}
			if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,30}[a-z0-9])?$/', $label ) ) {
				wp_send_json_error( array( 'message' => __( 'Use letters, numbers and hyphens for the name.', 'cielo-hosting-solution' ) ) );
			}
			$domain = $label . '.' . $base;
		}

		// 2. Make sure the domain exists on the account and find its folder.
		$path = self::ensure_domain( $account, $domain, $primary );
		if ( is_wp_error( $path ) ) {
			wp_send_json_error( array( 'message' => $path->get_error_message() ) );
		}
		if ( 'none' !== $engine && $session->file_exists( $path . '/wp-config.php' ) ) {
			wp_send_json_error( array( 'message' => __( 'WordPress is already installed at that address.', 'cielo-hosting-solution' ) ) );
		}

		// 3. Install.
		$generated_pass = '' === $a_pass;
		if ( $generated_pass ) {
			$a_pass = wp_generate_password( 20, true, false );
		} elseif ( strlen( $a_pass ) < 10 ) {
			wp_send_json_error( array( 'message' => __( 'Use at least 10 characters for the admin password.', 'cielo-hosting-solution' ) ) );
		}
		if ( '' === $a_user || ! validate_username( $a_user ) ) {
			$a_user = 'admin_' . strtolower( wp_generate_password( 5, false, false ) );
		}
		if ( ! is_email( $a_mail ) ) {
			$a_mail = wp_get_current_user()->user_email;
		}
		if ( '' === $title ) {
			$title = $domain;
		}

		if ( 'wptoolkit' === $engine ) {
			$payload = array(
				'domain'           => $domain,
				'installationPath' => '',
				'title'            => $title,
				'language'         => 'en_US',
				'protocol'         => 'https',
				'admin'            => array(
					'login'    => $a_user,
					'password' => $a_pass,
					'email'    => $a_mail,
				),
			);
			if ( $set_id ) {
				$payload['set'] = $set_id;
			}
			$res = Cielo_HS_WHM::wpt_request( $account['server_id'], 'POST', 'installations', $payload );
			if ( is_wp_error( $res ) ) {
				self::log( 'WP Toolkit install failed for ' . $domain . ': ' . $res->get_error_message() );
				wp_send_json_error( array( 'message' => $res->get_error_message() ) );
			}
		} elseif ( 'installatron' === $engine ) {
			$res = self::installatron_install( $account, $domain, $title, $a_user, $a_pass, $a_mail );
			if ( is_wp_error( $res ) ) {
				self::log( 'Installatron install failed for ' . $domain . ': ' . $res->get_error_message() );
				wp_send_json_error( array( 'message' => $res->get_error_message() ) );
			}
		}

		// 4. Remember it and ask cPanel for a certificate.
		$session->uapi( 'SSL', 'start_autossl_check' );
		self::record_site( $hosting_id, 'https://' . $domain, $path );
		if ( class_exists( 'SkyHSHOSO_WHM_API' ) && method_exists( 'SkyHSHOSO_WHM_API', 'clear_stats_cache' ) ) {
			SkyHSHOSO_WHM_API::clear_stats_cache( $hosting_id );
		}

		if ( 'none' === $engine ) {
			/* translators: 1: domain, 2: folder. */
			$message = sprintf( __( '%1$s is ready in the folder %2$s. Install WordPress there from cPanel.', 'cielo-hosting-solution' ), $domain, $path );
		} else {
			/* translators: %s: domain. */
			$message = sprintf( __( 'WordPress is installing on %s. It can take a minute before the site answers; then use "WP Admin" to log in.', 'cielo-hosting-solution' ), $domain );
		}
		$credentials = array( 'user' => $a_user );
		if ( $generated_pass && 'none' !== $engine ) {
			// Shown once, so the client can save it. Never stored.
			$credentials['password'] = $a_pass;
		}
		wp_send_json_success(
			array(
				'message'     => $message,
				'credentials' => 'none' === $engine ? null : $credentials,
				'url'         => 'https://' . $domain,
			)
		);
	}

	/**
	 * Add the domain to the cPanel account if it is not there yet.
	 *
	 * @return string|WP_Error Its document root relative to home.
	 */
	private static function ensure_domain( array $account, $domain, $primary ) {
		$session = $account['session'];
		$domains = $session->domains();
		if ( is_wp_error( $domains ) ) {
			return $domains;
		}
		foreach ( $domains as $d ) {
			if ( $d['domain'] === $domain ) {
				return $d['docroot'];
			}
		}

		$dir = 'sites/' . $domain;
		if ( $primary && substr( $domain, -strlen( '.' . $primary ) ) === '.' . $primary ) {
			// A subdomain of the account's own domain.
			$res = $session->api2(
				'SubDomain',
				'addsubdomain',
				array(
					'domain'     => substr( $domain, 0, -strlen( '.' . $primary ) ),
					'rootdomain' => $primary,
					'dir'        => $dir,
				)
			);
		} else {
			$alias = substr( preg_replace( '/[^a-z0-9]/', '', $domain ), 0, 10 ) . wp_rand( 100, 999 );
			$res   = $session->api2(
				'AddonDomain',
				'addaddondomain',
				array(
					'newdomain' => $domain,
					'subdomain' => $alias,
					'dir'       => $dir,
				)
			);
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$row = isset( $res['data'][0] ) ? $res['data'][0] : array();
		if ( isset( $res['error'] ) || ( isset( $row['result'] ) && ! (int) $row['result'] ) ) {
			$reason = isset( $row['reason'] ) ? $row['reason'] : ( isset( $res['error'] ) ? $res['error'] : '' );
			/* translators: %s: error from cPanel. */
			return new WP_Error( 'cielohs_add_domain', sprintf( __( 'cPanel could not add the domain: %s', 'cielo-hosting-solution' ), wp_strip_all_tags( (string) $reason ) ) );
		}
		$session->forget_domains();
		return $dir;
	}

	private static function installatron_install( array $account, $domain, $title, $user, $pass, $email ) {
		$creds = Cielo_HS_WHM::server_credentials( $account['server_id'] );
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}
		$response = wp_remote_post(
			'https://' . $creds['host'] . ':2087/cgi/installatron/api.cgi?api=json',
			array(
				'timeout'   => 120,
				'sslverify' => Cielo_HS_WHM::ssl_verify(),
				'headers'   => array( 'Authorization' => 'whm ' . $creds['user'] . ':' . $creds['token'] ),
				'body'      => array(
					'cmd'         => 'install',
					'user'        => $account['username'],
					'application' => 'wordpress',
					'url'         => 'https://' . $domain . '/',
					'login'       => $user,
					'passwd'      => $pass,
					'email'       => $email,
					'sitetitle'   => $title,
					'background'  => 1,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['result'] ) ) {
			return new WP_Error( 'cielohs_installatron', ! empty( $data['message'] ) ? sanitize_text_field( $data['message'] ) : __( 'Installatron did not accept the install.', 'cielo-hosting-solution' ) );
		}
		return true;
	}

	public static function ajax_change_domain() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		$account    = self::account_or_fail( $hosting_id );
		$session    = $account['session'];
		$primary    = Cielo_HS_Access::clean_domain( $account['domain'] );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_client_request().
		$site_url   = isset( $_POST['site_url'] ) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : '';
		$new_domain = isset( $_POST['new_domain'] ) ? Cielo_HS_Access::clean_domain( wp_unslash( $_POST['new_domain'] ) ) : false;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! $new_domain ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid domain, like example.com.', 'cielo-hosting-solution' ) ) );
		}
		$site = $session->resolve_site( $site_url );
		if ( is_wp_error( $site ) ) {
			wp_send_json_error( array( 'message' => $site->get_error_message() ) );
		}
		if ( '' !== $site['sub'] ) {
			wp_send_json_error( array( 'message' => __( 'Only sites at the top of a domain can move to a new domain.', 'cielo-hosting-solution' ) ) );
		}
		if ( $site['host'] === $new_domain ) {
			wp_send_json_error( array( 'message' => __( 'The site already uses that domain.', 'cielo-hosting-solution' ) ) );
		}
		if ( ! $session->file_exists( $site['path'] . '/wp-config.php' ) ) {
			wp_send_json_error( array( 'message' => __( 'WordPress is not installed at that address yet.', 'cielo-hosting-solution' ) ) );
		}

		$is_main = $primary && $site['host'] === $primary;
		if ( $is_main ) {
			// The account's main domain: rename it in WHM.
			$res = $account['api']->call(
				'modifyacct',
				array(
					'api.version' => 1,
					'user'        => $account['username'],
					'DNS'         => $new_domain,
				)
			);
			if ( empty( $res['metadata']['result'] ) ) {
				$reason = isset( $res['metadata']['reason'] ) ? $res['metadata']['reason'] : __( 'unknown error', 'cielo-hosting-solution' );
				/* translators: %s: error from WHM. */
				wp_send_json_error( array( 'message' => sprintf( __( 'WHM could not change the domain: %s', 'cielo-hosting-solution' ), wp_strip_all_tags( (string) $reason ) ) ) );
			}
			update_post_meta( $hosting_id, 'skyhshoso_hosting_domain', $new_domain );
			$session->forget_domains();
		} else {
			// Point the new domain at the same folder. The old address keeps
			// working and WordPress redirects it to the new one.
			$alias = substr( preg_replace( '/[^a-z0-9]/', '', $new_domain ), 0, 10 ) . wp_rand( 100, 999 );
			$res   = $session->api2(
				'AddonDomain',
				'addaddondomain',
				array(
					'newdomain' => $new_domain,
					'subdomain' => $alias,
					'dir'       => $site['path'],
				)
			);
			$row = is_array( $res ) && isset( $res['data'][0] ) ? $res['data'][0] : array();
			if ( is_wp_error( $res ) || isset( $res['error'] ) || ( isset( $row['result'] ) && ! (int) $row['result'] ) ) {
				$reason = is_wp_error( $res ) ? $res->get_error_message() : ( isset( $row['reason'] ) ? $row['reason'] : ( isset( $res['error'] ) ? $res['error'] : '' ) );
				/* translators: %s: error from cPanel. */
				wp_send_json_error( array( 'message' => sprintf( __( 'cPanel could not add the domain: %s', 'cielo-hosting-solution' ), wp_strip_all_tags( (string) $reason ) ) ) );
			}
		}

		// Update the WordPress URLs inside the site.
		$old_https = 'https://' . $site['host'];
		$old_http  = 'http://' . $site['host'];
		$new_url   = 'https://' . $new_domain;
		$body      = 'update_option( \'siteurl\', ' . var_export( $new_url, true ) . " );\n"
			. 'update_option( \'home\', ' . var_export( $new_url, true ) . " );\n"
			. "global \$wpdb;\n"
			. 'foreach ( array( ' . var_export( $old_https, true ) . ', ' . var_export( $old_http, true ) . " ) as \$cielohs_old ) {\n"
			. "\t\$wpdb->query( \$wpdb->prepare( \"UPDATE {\$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s )\", \$cielohs_old, " . var_export( $new_url, true ) . " ) );\n"
			. "}\n"
			. "wp_cache_flush();\n";
		$ran = $session->run_wp_script( $site['path'], $new_domain, $body );

		$session->uapi( 'SSL', 'start_autossl_check' );
		self::record_site( $hosting_id, $new_url, $site['path'], 'https://' . $site['host'] );
		if ( method_exists( 'SkyHSHOSO_WHM_API', 'clear_stats_cache' ) ) {
			SkyHSHOSO_WHM_API::clear_stats_cache( $hosting_id );
		}

		if ( is_wp_error( $ran ) ) {
			self::log( 'URL update after domain change failed for ' . $new_domain . ': ' . $ran->get_error_message() );
			wp_send_json_success(
				array(
					/* translators: 1: new domain, 2: new URL. */
					'message' => sprintf( __( '%1$s now points at the site, but its WordPress address could not be updated automatically. In WP Admin, go to Settings > General and set both addresses to %2$s.', 'cielo-hosting-solution' ), $new_domain, $new_url ),
				)
			);
		}
		wp_send_json_success(
			array(
				/* translators: %s: new domain. */
				'message' => sprintf( __( 'The site now uses %s. The SSL certificate can take a few minutes.', 'cielo-hosting-solution' ), $new_domain ),
			)
		);
	}

	public static function ajax_reset_password() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		self::require_owner( $hosting_id );
		if ( ! Cielo_HS_Settings::get( 'account_access' ) ) {
			wp_send_json_error( array( 'message' => __( 'Password changes are turned off on this site.', 'cielo-hosting-solution' ) ) );
		}
		$account = self::account_or_fail( $hosting_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified; passwords are used verbatim.
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		if ( strlen( $password ) < 10 ) {
			wp_send_json_error( array( 'message' => __( 'Use at least 10 characters.', 'cielo-hosting-solution' ) ) );
		}
		$res = $account['api']->call(
			'passwd',
			array(
				'api.version' => 1,
				'user'        => $account['username'],
				'password'    => $password,
			)
		);
		if ( empty( $res['metadata']['result'] ) ) {
			$reason = isset( $res['metadata']['reason'] ) ? $res['metadata']['reason'] : __( 'unknown error', 'cielo-hosting-solution' );
			/* translators: %s: error from WHM. */
			wp_send_json_error( array( 'message' => sprintf( __( 'The password was not changed: %s', 'cielo-hosting-solution' ), wp_strip_all_tags( (string) $reason ) ) ) );
		}
		// The provisioning email's temporary password is no longer valid.
		delete_post_meta( $hosting_id, '_skyhshoso_hosting_temp_password' );
		wp_send_json_success( array( 'message' => __( 'cPanel password changed.', 'cielo-hosting-solution' ) ) );
	}

	public static function ajax_ssh() {
		$hosting_id = Cielo_HS_Access::verify_client_request();
		self::require_owner( $hosting_id );
		if ( ! Cielo_HS_Settings::get( 'allow_ssh' ) ) {
			wp_send_json_error( array( 'message' => __( 'SSH changes are turned off on this site.', 'cielo-hosting-solution' ) ) );
		}
		$account = self::account_or_fail( $hosting_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_client_request().
		$enable = ! empty( $_POST['enable'] ) && '0' !== $_POST['enable'];
		$res    = $account['api']->call(
			'modifyacct',
			array(
				'api.version' => 1,
				'user'        => $account['username'],
				'HASSHELL'    => $enable ? 1 : 0,
			)
		);
		if ( empty( $res['metadata']['result'] ) ) {
			$reason = isset( $res['metadata']['reason'] ) ? $res['metadata']['reason'] : __( 'unknown error', 'cielo-hosting-solution' );
			/* translators: %s: error from WHM. */
			wp_send_json_error( array( 'message' => sprintf( __( 'SSH was not changed: %s', 'cielo-hosting-solution' ), wp_strip_all_tags( (string) $reason ) ) ) );
		}
		wp_send_json_success( array( 'message' => $enable ? __( 'SSH is on.', 'cielo-hosting-solution' ) : __( 'SSH is off.', 'cielo-hosting-solution' ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	/** Password and SSH changes are for the owner (or an admin), not collaborators. */
	private static function require_owner( $hosting_id ) {
		$owner = (int) get_post_field( 'post_author', $hosting_id );
		if ( get_current_user_id() !== $owner && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only the account owner can change this.', 'cielo-hosting-solution' ) ), 403 );
		}
	}

	private static function record_site( $hosting_id, $url, $path, $old_url = '' ) {
		$existing = array();
		if ( $old_url ) {
			$existing = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small table, one lookup.
						array(
							'key'   => '_cielohs_hosting_id',
							'value' => $hosting_id,
						),
						array(
							'key'   => '_cielohs_site_url',
							'value' => $old_url,
						),
					),
				)
			);
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$data = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $host ? $host : $url,
			'post_author' => (int) get_post_field( 'post_author', $hosting_id ),
		);
		if ( $existing ) {
			$data['ID'] = (int) $existing[0];
			$post_id    = wp_update_post( $data );
		} else {
			$post_id = wp_insert_post( $data );
		}
		if ( $post_id && ! is_wp_error( $post_id ) ) {
			update_post_meta( $post_id, '_cielohs_hosting_id', (int) $hosting_id );
			update_post_meta( $post_id, '_cielohs_site_url', $url );
			update_post_meta( $post_id, '_cielohs_path', $path );
		}
	}

	private static function log( $message ) {
		if ( class_exists( 'SkyHSHOSO_Logger' ) ) {
			SkyHSHOSO_Logger::error( $message, array( 'source' => 'cielo_hosting_solution' ) );
		}
	}
}
