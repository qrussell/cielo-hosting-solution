<?php
defined( 'ABSPATH' ) || exit;

class SkyHSHOSO_Deactivation_Feedback {

    private $api_url = 'https://app.siteskyline.com/wp-json/plugin-feedback/v1/submit';

    public function __construct() {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( SKYHSHOSO_PLUGIN_DIR . 'skyhs-hosting-solution.php' ), array( $this, 'intercept_deactivate_link' ) );
    }

    public function enqueue_assets( $hook ) {
        if ( 'plugins.php' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'skyhshoso-deactivation-feedback',
            SKYHSHOSO_PLUGIN_URL . 'assets/css/deactivation-feedback.css',
            array(),
            SKYHSHOSO_VERSION
        );

        wp_enqueue_script(
            'skyhshoso-deactivation-feedback',
            SKYHSHOSO_PLUGIN_URL . 'assets/js/deactivation-feedback.js',
            array( 'jquery' ),
            SKYHSHOSO_VERSION,
            true
        );

        wp_localize_script( 'skyhshoso-deactivation-feedback', 'skyhshosoFeedback', array(
            'apiUrl'      => $this->api_url,
            'version'     => SKYHSHOSO_VERSION,
            'adminEmail'  => get_option( 'admin_email' ),
            'siteUrl'     => get_site_url(),
        ) );

        add_action( 'admin_footer', array( $this, 'render_modal' ) );
    }

    public function intercept_deactivate_link( $links ) {
        if ( isset( $links['deactivate'] ) ) {
            $links['deactivate'] = preg_replace(
                '/href="([^"]+)"/',
                'href="#" class="skyhshoso-deactivate-trigger" data-href="$1"',
                $links['deactivate']
            );
        }
        return $links;
    }

    public function render_modal() {
        $reasons = array(
            'temporary'       => 'Temporary deactivation',
            'had_errors'      => 'The plugin had errors or issues',
            'missing_feature' => 'Missing a needed feature',
            'migration_done'  => 'Migration complete — no longer needed',
            'other'           => 'Other reason',
        );
        ?>
        <div id="skyhshoso-deactivation-overlay" class="skyhshoso-modal-overlay">
            <div class="skyhshoso-modal-wrapper">
                <div class="skyhshoso-modal-content">
                    <a href="#" class="skyhshoso-modal-close" aria-label="Close">&times;</a>
                    <h3>Quick Feedback</h3>
                    <form id="skyhshoso-deactivation-form">
                        <div class="skyhshoso-modal-body">
                            <p style="margin-bottom: 14px; font-size: 13px; color: #50575e;">
                                <?php esc_html_e( 'If you have a moment, please let us know why you are deactivating:', 'skyhs-hosting-solution' ); ?>
                            </p>
                            <div class="skyhshoso-reason-wrapper">
                                <?php foreach ( $reasons as $value => $label ) : ?>
                                    <label>
                                        <input type="radio" name="reason" value="<?php echo esc_attr( $value ); ?>">
                                        <?php echo esc_html( $label ); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="skyhshoso-details-wrapper">
                                <textarea id="skyhshoso-deactivation-details" placeholder="<?php esc_attr_e( 'Additional details (optional)...', 'skyhs-hosting-solution' ); ?>"></textarea>
                            </div>
                            <div class="skyhshoso-consent-wrapper">
                                <p><?php esc_html_e( 'Data Collection Consent', 'skyhs-hosting-solution' ); ?></p>
                                <label>
                                    <input type="checkbox" id="skyhshoso-consent-email">
                                    <?php esc_html_e( 'Allow us to collect my admin email address for support follow-up.', 'skyhs-hosting-solution' ); ?>
                                </label>
                                <label>
                                    <input type="checkbox" id="skyhshoso-consent-siteurl">
                                    <?php esc_html_e( 'Allow us to collect my site URL for diagnostic purposes.', 'skyhs-hosting-solution' ); ?>
                                </label>
                            </div>
                        </div>
                        <div class="skyhshoso-modal-footer">
                            <span>
                                <button type="submit" id="skyhshoso-deactivation-submit" class="button button-primary">
                                    <?php esc_html_e( 'Submit & Deactivate', 'skyhs-hosting-solution' ); ?>
                                </button>
                                <a href="#" class="skyhshoso-modal-cancel button button-secondary" style="margin-left: 6px;">
                                    <?php esc_html_e( 'Cancel', 'skyhs-hosting-solution' ); ?>
                                </a>
                            </span>
                            <a href="#" class="skyhshoso-modal-skip">
                                <?php esc_html_e( 'Skip & Deactivate', 'skyhs-hosting-solution' ); ?>
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}
