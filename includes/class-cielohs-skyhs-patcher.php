<?php
/**
 * Applies the Cielo hook patches to an installed copy of stock SkyHS, so the
 * add-on works without installing the patched SkyHS build.
 *
 * Every patch is an exact text insertion anchored on stock SkyHS code. A
 * patch is only written when every missing patch's anchor is found exactly
 * once, so the result matches the tested patched build. The original files
 * are copied to wp-content/uploads/cielohs-skyhs-backup/ first and can be put
 * back with Undo. The patch runs when Cielo is activated, after SkyHS is
 * updated (when "Re-apply after SkyHS updates" is on), and from the button
 * on the Cielo settings tab. SkyHS keeps its normal wordpress.org updates.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_SkyHS_Patcher {

	const HOOKS_VERSION = 2;
	const LOG_OPTION    = 'cielohs_skyhs_patch_log';
	const BACKUP_DIR    = 'cielohs-skyhs-backup';

	public static function init() {
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 20, 2 );
		add_action( 'admin_post_cielohs_patch_skyhs', array( __CLASS__, 'handle_admin_post' ) );
	}

	/** @return array[] file, marker, find, replace. Paths are relative to the SkyHS folder. */
	public static function patches() {
		return array(
			array(
				'file'    => 'skyhs-hosting-solution.php',
				'marker'  => 'SKYHSHOSO_CIELO_HOOKS',
				'find'    => 'define( \'SKYHSHOSO_PLUGIN_DIR\', plugin_dir_path( __FILE__ ) );
define( \'SKYHSHOSO_PLUGIN_URL\', plugin_dir_url( __FILE__ ) );

',
				'replace' => 'define( \'SKYHSHOSO_PLUGIN_DIR\', plugin_dir_path( __FILE__ ) );
define( \'SKYHSHOSO_PLUGIN_URL\', plugin_dir_url( __FILE__ ) );

// Cielo patch set: extension hooks used by the Cielo Hosting Solution add-on.
// Bump when the hook set changes. See CIELO-PATCHES.md.
define( \'SKYHSHOSO_CIELO_HOOKS\', 2 );

',
			),
			array(
				'file'    => 'includes/class-whm-integration.php',
				'marker'  => 'skyhshoso_new_account_args\'',
				'find'    => '        \'contactemail\' => $user_email
    );

',
				'replace' => '        \'contactemail\' => $user_email
    );

    /** Cielo patch: lets add-ons adjust createacct arguments (username, contact email, ...). */
    $params = apply_filters( \'skyhshoso_new_account_args\', $params, $hosting_id );
    $username = $params[\'username\'];
    if ( $params[\'password\'] !== $password ) {
        update_post_meta($hosting_id, \'_skyhshoso_hosting_temp_password\', $params[\'password\']);
    }

',
			),
			array(
				'file'    => 'includes/class-skyhshoso-dashboard-shortcode.php',
				'marker'  => 'skyhshoso_dashboard_tabs\'',
				'find'    => '            $active_tab = \'dashboard\';
        }
        
',
				'replace' => '            $active_tab = \'dashboard\';
        }

        // Cielo patch: dashboard tabs added by add-ons. Each entry is
        // slug => array( \'title\' => ..., \'subtitle\' => ... ); the content
        // comes from the skyhshoso_dashboard_tab_{slug} action.
        $addon_tabs = (array) apply_filters( \'skyhshoso_dashboard_tabs\', array() );
        
',
			),
			array(
				'file'    => 'includes/class-skyhshoso-dashboard-shortcode.php',
				'marker'  => 'Cielo patch: add-on tab headers',
				'find'    => '                                        $header_subtitle = __( \'Update your profile information, password, and manage your account settings.\', \'skyhs-hosting-solution\' );
                                        break;
                                }
',
				'replace' => '                                        $header_subtitle = __( \'Update your profile information, password, and manage your account settings.\', \'skyhs-hosting-solution\' );
                                        break;
                                }
                                // Cielo patch: add-on tab headers.
                                if ( isset( $addon_tabs[ $active_tab ] ) ) {
                                    $header_title    = isset( $addon_tabs[ $active_tab ][\'title\'] ) ? $addon_tabs[ $active_tab ][\'title\'] : $header_title;
                                    $header_subtitle = isset( $addon_tabs[ $active_tab ][\'subtitle\'] ) ? $addon_tabs[ $active_tab ][\'subtitle\'] : $header_subtitle;
                                }
',
			),
			array(
				'file'    => 'includes/class-skyhshoso-dashboard-shortcode.php',
				'marker'  => 'skyhshoso_dashboard_tab_\'',
				'find'    => '                            </div>
                        </div>
                        <?php elseif ($active_tab === \'skyhshoso_hosting\') : ?>
',
				'replace' => '                            </div>
                        </div>
                        <?php elseif ( $is_logged_in && isset( $addon_tabs[ $active_tab ] ) ) : ?>
                            <?php do_action( \'skyhshoso_dashboard_tab_\' . sanitize_key( $active_tab ) ); // Cielo patch: add-on tab content. ?>
                        <?php elseif ($active_tab === \'skyhshoso_hosting\') : ?>
',
			),
			array(
				'file'    => 'includes/class-skyhshoso-dashboard-shortcode.php',
				'marker'  => 'skyhshoso_hosting_detail_after\'',
				'find'    => '        if ($hosting_id) {
            self::render_hosting_detail($hosting_id);
            return;
',
				'replace' => '        if ($hosting_id) {
            self::render_hosting_detail($hosting_id);
            /** Cielo patch: lets add-ons render extra panels below the hosting detail. */
            do_action( \'skyhshoso_hosting_detail_after\', $hosting_id );
            return;
',
			),
			array(
				'file'    => 'includes/class-skyhshoso-dashboard-shortcode.php',
				'marker'  => 'skyhshoso_hosting_tab_before_list\'',
				'find'    => '                <span class="truncate"><?php esc_html_e(\'New Hosting\', \'skyhs-hosting-solution\'); ?></span>
            </a>
        </div>
        
',
				'replace' => '                <span class="truncate"><?php esc_html_e(\'New Hosting\', \'skyhs-hosting-solution\'); ?></span>
            </a>
        </div>
        <?php
        /** Cielo patch: lets add-ons add actions or panels above the hosting list. */
        do_action( \'skyhshoso_hosting_tab_before_list\', $current_user_id );
        ?>
        
',
			),
			array(
				'file'    => 'includes/class-skyhshoso-customize.php',
				'marker'  => 'skyhshoso_dashboard_nav_items\'',
				'find'    => '        }

        return $filtered;
    }
',
				'replace' => '        }

        // Cielo patch: let add-ons add, remove or reorder dashboard menu items.
        return (array) apply_filters( \'skyhshoso_dashboard_nav_items\', $filtered );
    }
',
			),
		);
	}

	/** Absolute path of the active SkyHS plugin folder, with trailing slash, or ''. */
	public static function skyhs_dir() {
		if ( defined( 'SKYHSHOSO_PLUGIN_DIR' ) ) {
			return trailingslashit( SKYHSHOSO_PLUGIN_DIR );
		}
		$dir = trailingslashit( WP_PLUGIN_DIR ) . 'skyhs-hosting-solution/';
		return is_file( $dir . 'skyhs-hosting-solution.php' ) ? $dir : '';
	}

	/**
	 * Per-patch state: applied, ready (anchor found once) or missing.
	 *
	 * @return array{state:string,patches:array,message:string}
	 *         state is "patched", "ready", "partial-unknown" or "unavailable".
	 */
	public static function status() {
		$dir = self::skyhs_dir();
		if ( '' === $dir ) {
			return array(
				'state'   => 'unavailable',
				'patches' => array(),
				'message' => __( 'SkyHS is not installed.', 'cielo-hosting-solution' ),
			);
		}
		$rows    = array();
		$missing = 0;
		$ready   = 0;
		foreach ( self::patches() as $i => $patch ) {
			$text = self::read( $dir . $patch['file'] );
			if ( null === $text ) {
				$state = 'missing';
			} elseif ( false !== strpos( $text, $patch['marker'] ) ) {
				$state = 'applied';
			} elseif ( 1 === substr_count( $text, $patch['find'] ) ) {
				$state = 'ready';
			} else {
				$state = 'missing';
			}
			$missing += 'missing' === $state ? 1 : 0;
			$ready   += 'ready' === $state ? 1 : 0;
			$rows[ $i ] = $state;
		}
		$main  = self::read( $dir . 'skyhs-hosting-solution.php' );
		$level = ( $main && preg_match( "/define\(\s*'SKYHSHOSO_CIELO_HOOKS',\s*(\d+)\s*\)/", $main, $m ) ) ? (int) $m[1] : 0;

		if ( $missing ) {
			$state   = 'partial-unknown';
			$message = __( 'This SkyHS version has changed in places Cielo patches, so it cannot be patched automatically. Install the patched SkyHS build for this version from the Cielo releases, or wait for a Cielo update.', 'cielo-hosting-solution' );
		} elseif ( $ready || $level < self::HOOKS_VERSION ) {
			$state   = 'ready';
			$message = __( 'SkyHS can be patched.', 'cielo-hosting-solution' );
		} else {
			$state   = 'patched';
			$message = __( 'SkyHS has the Cielo hooks.', 'cielo-hosting-solution' );
		}
		return array(
			'state'   => $state,
			'patches' => $rows,
			'message' => $message,
		);
	}

	/**
	 * Apply every missing patch, all or nothing.
	 *
	 * @return true|WP_Error
	 */
	public static function apply() {
		$status = self::status();
		if ( 'patched' === $status['state'] ) {
			return true;
		}
		if ( 'ready' !== $status['state'] ) {
			return new WP_Error( 'cielohs_patch', $status['message'] );
		}
		$dir = self::skyhs_dir();

		// Work out every new file body before writing anything.
		$bodies = array();
		foreach ( self::patches() as $i => $patch ) {
			if ( 'ready' !== $status['patches'][ $i ] ) {
				continue;
			}
			$file = $patch['file'];
			if ( ! isset( $bodies[ $file ] ) ) {
				$bodies[ $file ] = self::read( $dir . $file );
			}
			$bodies[ $file ] = self::replace_once( $bodies[ $file ], $patch['find'], $patch['replace'] );
			if ( null === $bodies[ $file ] ) {
				return new WP_Error( 'cielohs_patch', __( 'A SkyHS file changed while patching. Nothing was written.', 'cielo-hosting-solution' ) );
			}
		}
		$main = 'skyhs-hosting-solution.php';
		if ( ! isset( $bodies[ $main ] ) ) {
			$bodies[ $main ] = self::read( $dir . $main );
		}
		$bodies[ $main ] = preg_replace( "/define\(\s*'SKYHSHOSO_CIELO_HOOKS',\s*\d+\s*\)/", "define( 'SKYHSHOSO_CIELO_HOOKS', " . self::HOOKS_VERSION . ' )', $bodies[ $main ], 1 );

		foreach ( array_keys( $bodies ) as $file ) {
			if ( ! wp_is_writable( $dir . $file ) ) {
				return new WP_Error( 'cielohs_patch', sprintf( /* translators: %s: file path. */ __( 'WordPress cannot write to %s. Install the patched SkyHS build instead.', 'cielo-hosting-solution' ), $file ) );
			}
		}

		$backup = self::backup( $dir, array_keys( $bodies ) );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}
		foreach ( $bodies as $file => $body ) {
			if ( false === file_put_contents( $dir . $file, self::restore_eol( $body, $dir . $file ), LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- plugin file in place, direct access checked above.
				self::undo();
				return new WP_Error( 'cielohs_patch', __( 'Writing a SkyHS file failed; the originals were put back.', 'cielo-hosting-solution' ) );
			}
			self::flush_opcache( $dir . $file );
		}
		self::log( 'patched', $backup );
		return true;
	}

	/**
	 * Put back the files saved by the last patch run.
	 *
	 * @return true|WP_Error
	 */
	public static function undo() {
		$log = get_option( self::LOG_OPTION, array() );
		$dir = self::skyhs_dir();
		if ( empty( $log['backup'] ) || ! is_dir( $log['backup'] ) || '' === $dir ) {
			return new WP_Error( 'cielohs_patch', __( 'There is no SkyHS backup to restore.', 'cielo-hosting-solution' ) );
		}
		foreach ( (array) $log['files'] as $file ) {
			$saved = trailingslashit( $log['backup'] ) . $file;
			if ( is_file( $saved ) && ! copy( $saved, $dir . $file ) ) {
				return new WP_Error( 'cielohs_patch', sprintf( /* translators: %s: file path. */ __( 'Could not restore %s.', 'cielo-hosting-solution' ), $file ) );
			}
			self::flush_opcache( $dir . $file );
		}
		self::log( 'restored', $log['backup'], (array) $log['files'] );
		return true;
	}

	/** Activation: patch quietly; problems show as the usual admin notice. */
	public static function on_activate() {
		$result = self::apply();
		if ( is_wp_error( $result ) ) {
			self::log( 'failed: ' . $result->get_error_message() );
		}
	}

	/**
	 * Re-apply after SkyHS itself was updated, which replaces its files.
	 */
	public static function after_upgrade( $upgrader, $extra ) {
		if ( empty( $extra['type'] ) || 'plugin' !== $extra['type'] || ! Cielo_HS_Settings::get( 'auto_patch' ) ) {
			return;
		}
		$plugins = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
		foreach ( $plugins as $plugin ) {
			if ( 0 === strpos( (string) $plugin, 'skyhs-hosting-solution/' ) ) {
				self::on_activate();
				return;
			}
		}
	}

	public static function handle_admin_post() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'cielo-hosting-solution' ), 403 );
		}
		check_admin_referer( 'cielohs_patch_skyhs' );
		$do     = isset( $_POST['do'] ) && 'undo' === $_POST['do'] ? 'undo' : 'apply';
		$result = 'undo' === $do ? self::undo() : self::apply();
		$notice = is_wp_error( $result ) ? $result->get_error_message() : ( 'undo' === $do ? __( 'The original SkyHS files were restored.', 'cielo-hosting-solution' ) : __( 'SkyHS was patched. The Cielo panels are active from the next page load.', 'cielo-hosting-solution' ) );
		set_transient( 'cielohs_patch_notice_' . get_current_user_id(), $notice, 120 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/** Form for the Cielo settings tab. */
	public static function render_box() {
		$status = self::status();
		$log    = get_option( self::LOG_OPTION, array() );
		$notice = get_transient( 'cielohs_patch_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'cielohs_patch_notice_' . get_current_user_id() );
			echo '<div class="notice notice-info inline"><p>' . esc_html( $notice ) . '</p></div>';
		}
		?>
		<p><strong><?php echo esc_html( $status['message'] ); ?></strong></p>
		<?php if ( ! empty( $log['time'] ) ) : ?>
			<p class="description"><?php echo esc_html( sprintf( /* translators: 1: action, 2: date. */ __( 'Last run: %1$s on %2$s.', 'cielo-hosting-solution' ), $log['action'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $log['time'] ) ) ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px;">
			<?php wp_nonce_field( 'cielohs_patch_skyhs' ); ?>
			<input type="hidden" name="action" value="cielohs_patch_skyhs" />
			<input type="hidden" name="do" value="apply" />
			<button type="submit" class="button button-primary" <?php disabled( 'ready' !== $status['state'] ); ?>><?php esc_html_e( 'Patch SkyHS now', 'cielo-hosting-solution' ); ?></button>
		</form>
		<?php if ( ! empty( $log['backup'] ) && 'restored' !== ( $log['action'] ?? '' ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
				<?php wp_nonce_field( 'cielohs_patch_skyhs' ); ?>
				<input type="hidden" name="action" value="cielohs_patch_skyhs" />
				<input type="hidden" name="do" value="undo" />
				<button type="submit" class="button"><?php esc_html_e( 'Undo (restore original SkyHS files)', 'cielo-hosting-solution' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */

	/** File contents with line endings normalised to \n, or null. */
	private static function read( $path ) {
		if ( ! is_readable( $path ) ) {
			return null;
		}
		$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		return false === $text ? null : str_replace( "\r\n", "\n", $text );
	}

	/** Write back with \r\n if the file on disk uses it. */
	private static function restore_eol( $body, $path ) {
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		return ( is_string( $raw ) && false !== strpos( $raw, "\r\n" ) ) ? str_replace( "\n", "\r\n", $body ) : $body;
	}

	private static function replace_once( $text, $find, $replace ) {
		if ( null === $text || 1 !== substr_count( $text, $find ) ) {
			return null;
		}
		$at = strpos( $text, $find );
		return substr( $text, 0, $at ) . $replace . substr( $text, $at + strlen( $find ) );
	}

	/** Copy the files about to change; returns the backup folder. */
	private static function backup( $dir, array $files ) {
		$uploads = wp_upload_dir( null, false );
		$version = defined( 'SKYHSHOSO_VERSION' ) ? SKYHSHOSO_VERSION : 'unknown';
		$target  = trailingslashit( $uploads['basedir'] ) . self::BACKUP_DIR . '/' . sanitize_file_name( $version . '-' . gmdate( 'Ymd-His' ) ) . '/';
		if ( ! wp_mkdir_p( $target ) ) {
			return new WP_Error( 'cielohs_patch', __( 'Could not create the SkyHS backup folder in uploads.', 'cielo-hosting-solution' ) );
		}
		file_put_contents( trailingslashit( $uploads['basedir'] ) . self::BACKUP_DIR . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		foreach ( $files as $file ) {
			if ( ! wp_mkdir_p( dirname( $target . $file ) ) || ! copy( $dir . $file, $target . $file ) ) {
				return new WP_Error( 'cielohs_patch', __( 'Could not back up SkyHS before patching. Nothing was changed.', 'cielo-hosting-solution' ) );
			}
		}
		update_option(
			self::LOG_OPTION,
			array(
				'backup' => $target,
				'files'  => $files,
			),
			false
		);
		return $target;
	}

	private static function log( $action, $backup = '', $files = null ) {
		$log           = (array) get_option( self::LOG_OPTION, array() );
		$log['action'] = $action;
		$log['time']   = time();
		if ( $backup ) {
			$log['backup'] = $backup;
		}
		if ( null !== $files ) {
			$log['files'] = $files;
		}
		update_option( self::LOG_OPTION, $log, false );
	}

	private static function flush_opcache( $path ) {
		if ( function_exists( 'opcache_invalidate' ) ) {
			opcache_invalidate( $path, true );
		}
	}
}
