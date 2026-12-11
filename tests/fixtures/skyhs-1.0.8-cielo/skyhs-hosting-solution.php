<?php
/**
 * Plugin Name: SkyHS - #1 WHMCS free alternative
 * Description: A hosting solution plugin that requires WooCommerce. Includes a built-in subscription system.
 * Version: 1.0.8
 * Author: Siteskyline
 * Author URI: http://siteskyline.com
 * Text Domain: skyhs-hosting-solution
 * Requires at least: 7.0
 * Requires PHP: 7.2
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 3.0
 * WC tested up to: 5.0
 * Requires Plugins: woocommerce
 * WooCommerce: true
 * Update URI: https://gitlab.cielocloud.dev/lab/cielo-hosting-solution
 *
 * @package Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

// Define plugin constants
define( 'SKYHSHOSO_VERSION', '1.0.8' );
define( 'SKYHSHOSO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SKYHSHOSO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Cielo patch set: extension hooks used by the Cielo Hosting Solution add-on.
// Bump when the hook set changes. See CIELO-PATCHES.md.
define( 'SKYHSHOSO_CIELO_HOOKS', 2 );

/**
 * The main plugin class
 */
final class SkyHSHOSO {

    /**
     * Singleton instance
     *
     * @var SkyHSHOSO
     */
    protected static $instance = null;

    /**
     * Main SkyHSHOSO Instance.
     *
     * Ensures only one instance of SkyHSHOSO is loaded or can be loaded.
     *
     * @return SkyHSHOSO - Main instance.
     */
    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Enqueue plugin scripts and styles for admin pages
     */
    public function enqueue_admin_scripts_styles( $hook ) {
        $screen = get_current_screen();

        // Enqueue product fields JS on product edit pages
        if ( $screen && in_array( $screen->post_type, array( 'product' ), true ) ) {
            wp_enqueue_script(
                'skyhshoso-product-fields',
                SKYHSHOSO_PLUGIN_URL . 'assets/js/product-fields.js',
                array( 'jquery' ),
                SKYHSHOSO_VERSION,
                true
            );
        }

    }


    /**
     * Hosting_Solution Constructor.
     */
    public function __construct() {
        $this->init_hooks();
        
        // Check if WooCommerce is active before proceeding
        if ($this->is_woocommerce_active()) {
            // Include plugin files
            $this->includes();
        }
    }

    /**
     * Hook into actions and filters.
     */
    private function init_hooks() {
        add_action( 'admin_init', array( $this, 'check_dependencies' ) );
        add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
        
        // Add plugin settings link
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_plugin_action_links' ) );
        
        // Enqueue admin scripts and styles
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts_styles' ) );
        
        // Enqueue frontend styles
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );

        // Register navigation menu locations
        add_action( 'init', array( $this, 'register_nav_menus' ) );

        // Register Google Fonts for the dashboard shortcode
        add_action( 'wp_enqueue_scripts', array( $this, 'register_dashboard_fonts' ) );

        // Auto-generate UUIDs for supported post types.
        add_action( 'save_post', array( $this, 'maybe_generate_uuid' ), 10, 2 );

        // Auto-generate UUIDs for subscription-related orders.
        add_action( 'woocommerce_new_order', array( $this, 'maybe_generate_order_uuid' ), 10, 1 );

        // Auto-generate UUIDs for newly created subscriptions.
        add_action( 'skyhshoso_subscription_created', array( $this, 'maybe_generate_subscription_uuid' ), 5, 1 );

        // Force isolated dashboard page template
        add_filter( 'template_include', array( $this, 'force_dashboard_template' ), 99 );

        // Dequeue theme styles on the dashboard page template
        add_action( 'wp_enqueue_scripts', array( $this, 'isolate_dashboard_scripts' ), 9999 );
    }

    /**
     * Register navigation menus.
     */
    public function register_nav_menus() {
        register_nav_menu( 'skyhshoso_dashboard_header', __( 'SkyHS Dashboard Header Menu', 'skyhs-hosting-solution' ) );
    }



    /**
     * Include required files.
     */
    private function includes() {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-autoloader.php';
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-crypto.php';
        SkyHSHOSO_Crypto::init();

        // -----------------------------------------------------------------
        // Procedural & Helper Functions Files (must be loaded explicitly)
        // -----------------------------------------------------------------
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-subscription-functions.php';
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/early-renewal/skyhshoso-early-renewal-functions.php';
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/switching/skyhshoso-switch-functions.php';
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/auto-complete-virtual-orders.php';
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/gateways/paypal/includes/skyhshoso-paypal-functions.php';

        // -----------------------------------------------------------------
        // Global / Frontend Class Initializations
        // -----------------------------------------------------------------
        // Settings triggers email hooks and template redirects.
        class_exists( 'SkyHSHOSO_Settings' );

        // -----------------------------------------------------------------
        // Module flags — read once, used below to skip entire subsystems.
        // When the server module is disabled, hosting and WP sites are
        // also forcibly disabled so no WHM/cPanel code runs at all.
        // -----------------------------------------------------------------
        $server_module_enabled       = SkyHSHOSO_Settings::is_server_module_enabled();
        $hosting_module_enabled      = SkyHSHOSO_Settings::is_hosting_module_enabled();
        $domain_module_enabled       = SkyHSHOSO_Settings::is_domain_module_enabled();
        $wp_sites_module_enabled     = SkyHSHOSO_Settings::is_wp_sites_module_enabled();
        $collaboration_module_enabled = SkyHSHOSO_Settings::is_collaboration_module_enabled();
        $backup_module_enabled       = SkyHSHOSO_Settings::is_backup_module_enabled();
        $email_campaign_enabled      = SkyHSHOSO_Settings::is_email_campaign_module_enabled();
        $import_export_module_enabled = SkyHSHOSO_Settings::is_import_export_module_enabled();
        $activity_log_module_enabled  = SkyHSHOSO_Settings::is_activity_log_module_enabled();

        // If the server is disabled, force hosting and WP sites off too.
        if ( ! $server_module_enabled ) {
            $hosting_module_enabled  = false;
            $wp_sites_module_enabled = false;
        }

        // WHM AJAX handlers only when the server module is active.
        if ( $server_module_enabled ) {
            require_once SKYHSHOSO_PLUGIN_DIR . 'includes/whm-ajax-handlers.php';
        }

        // Collaboration file only when the module is active.
        if ( $collaboration_module_enabled ) {
            require_once SKYHSHOSO_PLUGIN_DIR . 'includes/wc-account-collaborator.php';
        }

        // Domain files only when the module is enabled.
        if ( $domain_module_enabled ) {
            require_once SKYHSHOSO_PLUGIN_DIR . 'includes/wc-account-domains.php';
            require_once SKYHSHOSO_PLUGIN_DIR . 'includes/dns-editor.php';
        }

        // Initialize custom post types
        SkyHSHOSO_Post_Types::init();

        // Initialize cart display hooks
        SkyHSHOSO_Cart_Display::init();

        // Initialize Store API endpoint extension (for block cart/checkout)
        add_action( 'woocommerce_blocks_loaded', array( 'SkyHSHOSO_Extend_Store_Endpoint', 'init' ) );

        // Initialize managers
        SkyHSHOSO_Zero_Initial_Payment_Checkout_Manager::init();
        SkyHSHOSO_Drip_Downloads_Manager::init();
        SkyHSHOSO_Manual_Renewal_Manager::init();
        SkyHSHOSO_Limited_Recurring_Coupon_Manager::init();
        if ( $backup_module_enabled ) {
            SkyHSHOSO_Backup_Manager::init();
        }

        // Initialize early renewal
        SkyHSHOSO_Early_Renewal_Manager::init();
        new SkyHSHOSO_Cart_Early_Renewal();

        // Force subscription_date_changes support for Stripe (needed for early renewal).
        add_filter( 'skyhshoso_subscription_payment_gateway_supports', function( $supports, $feature, $subscription ) {
            if ( 'subscription_date_changes' === $feature ) {
                $payment_method = $subscription->get_payment_method();
                $gateways       = WC()->payment_gateways()->get_available_payment_gateways();
                $gateway        = isset( $gateways[ $payment_method ] ) ? $gateways[ $payment_method ] : null;
                if ( $gateway && false !== strpos( strtolower( get_class( $gateway ) ), 'stripe' ) ) {
                    $supports = true;
                }
            }
            return $supports;
        }, 10, 3 );

        // Allow Stripe gateway through the subscriptions support check.
        add_filter( 'skyhshoso_available_payment_gateways', function( $supports, $gateway_id, $gateway ) {
            if ( false !== strpos( strtolower( get_class( $gateway ) ), 'stripe' ) ) {
                return true;
            }
            return $supports;
        }, 10, 3 );

        // Initialize switcher
        SkyHSHOSO_Subscriptions_Switcher::init();

        // Initialize gateway modules
        SkyHSHOSO_PayPal::init();
        SkyHSHOSO_Change_Payment_Gateway::init();
        SkyHSHOSO_Retry_Manager::init();

        // Initialize shortcodes and API filters
        if ( $domain_module_enabled ) {
            class_exists( 'SkyHSHOSO_Domain_Checker_Shortcode' );
        }
        class_exists( 'SkyHSHOSO_Dashboard_Shortcode' );
        class_exists( 'SkyHSHOSO_Product_Shortcode' );
        class_exists( 'SkyHSHOSO_REST_API_Filter' );
        class_exists( 'SkyHSHOSO_Menu_Endpoints' );
        new SkyHSHOSO_Menu_Endpoints();

        // Initialize invoice system
        SkyHSHOSO_Invoice::init();

        // Initialize email campaign system
        if ( $email_campaign_enabled ) {
            SkyHSHOSO_Email_Campaign::instance();
            add_filter( 'cron_schedules', array( 'SkyHSHOSO_Email_Campaign', 'add_cron_schedules' ) );
            SkyHSHOSO_Email_Campaign::schedule_events();
        }

        // Initialize subscription handler if processing is enabled
        if ( ! SkyHSHOSO_Settings::is_subscription_processing_disabled() ) {
            class_exists( 'SkyHSHOSO_Subscription_Handler' );
        }

        // Self-instantiating global classes
        class_exists( 'SkyHSHOSO_Payment_Gateways' );
        class_exists( 'SkyHSHOSO_Subscription_Checkout' );
        class_exists( 'SkyHSHOSO_Subscription_Cron' );
        if ( $domain_module_enabled ) {
            class_exists( 'SkyHSHOSO_Domain_Cart' );
        }

        // -----------------------------------------------------------------
        // Administrative / AJAX Partitioning (only loaded when is_admin() is true)
        // -----------------------------------------------------------------
        if ( is_admin() ) {
            // Schedule DB table installs / updates only on admin requests
            add_action( 'admin_init', array( 'SkyHSHOSO_Subscription_DB', 'maybe_install' ) );
            if ( $activity_log_module_enabled ) {
                add_action( 'admin_init', array( 'SkyHSHOSO_Activity_Log', 'maybe_install' ) );
            }
            if ( $email_campaign_enabled ) {
                add_action( 'admin_init', array( 'SkyHSHOSO_Email_Campaign_DB', 'maybe_install' ) );
            }
            add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_process_complete' ), 10, 2 );

            // Admin panel controllers
            if ( $import_export_module_enabled ) {
                SkyHSHOSO_Import_Export_Admin::instance();
            }
            SkyHSHOSO_Subscription_Switch_Ajax::init();
            if ( $email_campaign_enabled ) {
                SkyHSHOSO_Email_Campaign_Admin::instance();
            }
            new SkyHSHOSO_Admin_Reports();

            // Self-instantiating admin classes
            class_exists( 'SkyHSHOSO_Role_Manager' );
            class_exists( 'SkyHSHOSO_Menu_Organizer' );
            class_exists( 'SkyHSHOSO_Customize' );
            class_exists( 'SkyHSHOSO_Product_Manager' );
            if ( $server_module_enabled ) {
                class_exists( 'SkyHSHOSO_Server_Manager' );
            }
            if ( $hosting_module_enabled ) {
                class_exists( 'SkyHSHOSO_Hosting_Manager' );
            }
            if ( $wp_sites_module_enabled ) {
                class_exists( 'SkyHSHOSO_WP_Site_Manager' );
            }
            if ( $domain_module_enabled ) {
                class_exists( 'SkyHSHOSO_Domain_Manager' );
            }
            class_exists( 'SkyHSHOSO_Onboarding_Wizard' );
            class_exists( 'SkyHSHOSO_Subscription_Admin' );
            class_exists( 'SkyHSHOSO_Product_Fields' );
            if ( $domain_module_enabled ) {
                class_exists( 'SkyHSHOSO_Domain_Meta_Boxes' );
            }
            if ( $server_module_enabled ) {
                class_exists( 'SkyHSHOSO_CPanel_Sync' );
            }
            if ( $domain_module_enabled ) {
                class_exists( 'SkyHSHOSO_Enom_Domain_Sync' );
            }
            class_exists( 'SkyHSHOSO_Review_Collector' );
        }
    }

    /**
     * Check if dependencies are met.
     */
    public function check_dependencies() {
        // Only require WooCommerce - subscriptions is optional
        if ( ! $this->is_woocommerce_active() ) {
            deactivate_plugins( plugin_basename( __FILE__ ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Core WordPress 'activate' parameter in redirect.
            if ( isset( $_GET['activate'] ) && current_user_can( 'activate_plugins' ) ) {
                unset( $_GET['activate'] );
            }
        }
    }

    /**
     * Check if WooCommerce is active.
     *
     * @return bool
     */
    public function is_woocommerce_active() {
        // Check if WooCommerce class exists, which is the most reliable method
        if (class_exists('WooCommerce')) {
            return true;
        }
        
        // Standard location check
        if (in_array('woocommerce/woocommerce.php', apply_filters('skyhshoso_active_plugins', get_option('active_plugins')))) {
            return true;
        }
        
        // Check for multisite network activation
        if (is_multisite() && array_key_exists('woocommerce/woocommerce.php', get_site_option('active_sitewide_plugins', array()))) {
            return true;
        }
        
        return false;
    }
    
     /**
     * Display dependency notice.
     */
    public function dependency_notice() {
        // Only show notice if WooCommerce is missing (subscriptions is optional)
        if ( ! $this->is_woocommerce_active() ) {
            $message = __( 'SkyHS Hosting Solution requires WooCommerce to be installed and activated.', 'skyhs-hosting-solution' );
            echo '<div class="error"><p>' . esc_html( $message ) . '</p></div>';
        }
    }
    /**
     * Initialize the plugin.
     */
    public function init() {
        // Only require WooCommerce - subscriptions is optional
        if ( $this->is_woocommerce_active() ) {
            $this->includes();
            $this->init_hooks();
        }
    }
    
    /**
     * Add settings link to plugins page
     *
     * @param array $links Existing links.
     * @return array Modified links.
     */
    public function add_plugin_action_links( $links ) {
        $settings_link = '<a href="' . admin_url( 'admin.php?page=skyhshoso-settings' ) . '">' . __( 'Settings', 'skyhs-hosting-solution' ) . '</a>';
        $review_link   = '<a href="https://wordpress.org/support/plugin/skyhs-hosting-solution/reviews/#new-post" target="_blank">' . __( 'Rate Plugin', 'skyhs-hosting-solution' ) . '</a>';
        array_unshift( $links, $review_link );
        array_unshift( $links, $settings_link );
        return $links;
    }

    /**
     * Register Google Fonts for the dashboard shortcode — only on pages that need it.
     */
    public function register_dashboard_fonts() {
        if ( ! function_exists( 'is_account_page' ) || ( ! is_account_page() && ! $this->is_dashboard_page() ) ) {
            return;
        }
        wp_enqueue_style(
            'skyhshoso-dashboard-fonts',
            'https://fonts.googleapis.com/css2?display=swap&family=Inter:wght@400;500;700;900&family=Noto+Sans:wght@400;500;700;900',
            array(),
            SKYHSHOSO_VERSION
        );
    }

    /**
     * Enqueue frontend scripts and styles
     */
    public function enqueue_frontend_scripts() {
        // Enqueue dashboard CSS on account pages or dashboard page
        $is_dashboard = ( function_exists( 'is_account_page' ) && is_account_page() ) || $this->is_dashboard_page();
        if ( $is_dashboard ) {
            wp_enqueue_style(
                'skyhshoso-dashboard',
                SKYHSHOSO_PLUGIN_URL . 'assets/css/skyhshoso-dashboard.css',
                array(),
                SKYHSHOSO_VERSION
            );

            // Localize script data for frontend
            wp_localize_script(
                'jquery',
                'skyhshoso_dashboard_data',
                array(
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'skyhshoso_dashboard_nonce' ),
                )
            );
        }

        // Enqueue cart display JS on block cart/checkout pages.
        if ( function_exists( 'has_block' ) && ( has_block( 'woocommerce/cart' ) || has_block( 'woocommerce/checkout' ) || is_cart() || is_checkout() ) ) {
            wp_enqueue_script(
                'skyhshoso-cart-display',
                SKYHSHOSO_PLUGIN_URL . 'assets/js/cart-display.js',
                array( 'wc-blocks-checkout' ),
                SKYHSHOSO_VERSION,
                true
            );
        }
    }

    // -------------------------------------------------------------------------
    // UUID Auto-Generation Hooks
    // -------------------------------------------------------------------------

    /**
     * Auto-generate UUID for supported post types when saved.
     *
     * @param int     $post_id
     * @param WP_Post $post
     */
    public function maybe_generate_uuid( $post_id, $post ) {
        if ( ! in_array( $post->post_type, SkyHSHOSO_UUID::POST_TYPES, true ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        $uuid = get_post_meta( $post_id, SkyHSHOSO_UUID::META_KEY, true );
        if ( empty( $uuid ) ) {
            SkyHSHOSO_UUID::set_post_uuid( $post_id );
        }
    }

    /**
     * Auto-generate UUID for subscription-related orders.
     *
     * @param int $order_id
     */
    public function maybe_generate_order_uuid( $order_id ) {
        $has_renewal = get_post_meta( $order_id, '_skyhshoso_renewal_subscription_id', true );
        $has_created = get_post_meta( $order_id, '_skyhshoso_subscriptions_created', true );

        if ( empty( $has_renewal ) && empty( $has_created ) ) {
            return;
        }

        $uuid = get_post_meta( $order_id, SkyHSHOSO_UUID::META_KEY, true );
        if ( empty( $uuid ) ) {
            SkyHSHOSO_UUID::set_order_uuid( $order_id );
        }
    }

    /**
     * Auto-generate UUID for newly created subscriptions.
     *
     * @param SkyHSHOSO_Subscription $subscription
     */
    public function maybe_generate_subscription_uuid( $subscription ) {
        $uuid = SkyHSHOSO_UUID::get_subscription_uuid( $subscription->get_id() );
        if ( empty( $uuid ) ) {
            SkyHSHOSO_UUID::set_subscription_uuid( $subscription->get_id() );
        }
    }

    /**
     * Check if the current page is the SkyHS dashboard page.
     *
     * @return bool
     */
    public function is_dashboard_page() {
        static $cached_settings = null;
        static $is_dashboard = null;

        if ( $is_dashboard !== null ) {
            return $is_dashboard;
        }

        if ( $cached_settings === null ) {
            $cached_settings = get_option( 'skyhshoso_settings_group', array() );
        }
        $dashboard_page = isset( $cached_settings['dashboard_page'] ) ? absint( $cached_settings['dashboard_page'] ) : 0;

        $is_dashboard = false;
        if ( $dashboard_page > 0 && is_page( $dashboard_page ) ) {
            $is_dashboard = true;
        } else {
            global $post;
            if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'skyhshoso_dashboard' ) ) {
                $is_dashboard = true;
            }
        }

        return $is_dashboard;
    }

    /**
     * Force the isolated dashboard canvas page template for the dashboard page.
     *
     * @param string $template Current template file path.
     * @return string Modified template file path.
     */
    public function force_dashboard_template( $template ) {
        if ( ! is_page() && ! is_singular() ) {
            return $template;
        }

        if ( ! $this->is_dashboard_page() ) {
            return $template;
        }

        $plugin_template = SKYHSHOSO_PLUGIN_DIR . 'templates/skyhshoso-dashboard-template.php';
        if ( file_exists( $plugin_template ) ) {
            return $plugin_template;
        }

        return $template;
    }

    /**
     * Dequeue theme-related stylesheets on the isolated dashboard page to prevent style conflicts.
     */
    public function isolate_dashboard_scripts() {
        if ( ! $this->is_dashboard_page() ) {
            return;
        }

        global $wp_styles;

        if ( empty( $wp_styles->queue ) ) {
            return;
        }

        foreach ( $wp_styles->queue as $handle ) {
            $src = isset( $wp_styles->registered[ $handle ] ) ? $wp_styles->registered[ $handle ]->src : '';

            // If style is loaded from the themes directory, dequeue it!
            if ( $src && ( strpos( $src, '/themes/' ) !== false || strpos( $src, 'wp-includes/css/dist/block-library/' ) !== false ) ) {
                wp_dequeue_style( $handle );
            }
        }
    }

    /**
     * Run migrations/updates immediately after the plugin is upgraded.
     *
     * @param WP_Upgrader $upgrader  Upgrader instance.
     * @param array       $options   Upgrade options.
     */
    public function on_upgrader_process_complete( $upgrader, $options ) {
        if ( isset( $options['action'] ) && 'update' === $options['action'] && isset( $options['type'] ) && 'plugin' === $options['type'] ) {
            if ( isset( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
                $plugin_file = plugin_basename( __FILE__ );
                if ( in_array( $plugin_file, $options['plugins'], true ) ) {
                    if ( ! class_exists( 'SkyHSHOSO_Subscription_DB' ) ) {
                        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-subscription-db.php';
                    }
                    SkyHSHOSO_Subscription_DB::maybe_install();
                }
            }
        }
    }
}

/**
 * Main instance of SkyHSHOSO.
 *
 * Returns the main instance of SkyHSHOSO to prevent the need to use globals.
 *
 * @return SkyHSHOSO
 */
function SkyHSHOSO() {
    return SkyHSHOSO::instance();
}

// Initialize the plugin
add_action( 'plugins_loaded', 'SkyHSHOSO', 10 );

// Initialize deactivation feedback (always loaded, no WooCommerce dependency)
require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-deactivation-feedback.php';
new SkyHSHOSO_Deactivation_Feedback();

// Declare HPOS compatibility
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

// Enable COD for subscription products.
add_filter( 'woocommerce_payment_gateway_supports', function( $is_supported, $feature, $gateway ) {
    if ( 'cod' === $gateway->id && 'subscriptions' === $feature ) {
        return true;
    }
    return $is_supported;
}, 10, 3 );

// Map subscription custom capabilities to check ownership or administrative access.
add_filter( 'map_meta_cap', function( $caps, $cap, $user_id, $args ) {
    switch ( $cap ) {
        case 'switch_shop_subscription':
        case 'edit_shop_subscription_status':
            $caps = array();
            $subscription_id = isset( $args[0] ) ? (int) $args[0] : 0;
            
            $subscription = false;
            if ( $subscription_id && function_exists( 'skyhshoso_get_subscription' ) ) {
                $subscription = skyhshoso_get_subscription( $subscription_id );
            }
            
            if ( $subscription ) {
                $customer_id = (int) $subscription->get_customer_id();
                
                if ( (int) $user_id === $customer_id ) {
                    // Owner is allowed
                    $caps[] = 'read';
                } elseif ( user_can( $user_id, 'manage_woocommerce' ) ) {
                    // Admin/Shop Manager is allowed
                    $caps[] = 'manage_woocommerce';
                } else {
                    // Not allowed
                    $caps[] = 'do_not_allow';
                }
            } else {
                $caps[] = 'do_not_allow';
            }
            break;
    }
    return $caps;
}, 10, 4 );

/**
 * Activation hook — create DB tables and schedule cron jobs.
 */
function skyhshoso_hosting_solution_activate() {
    if ( ! SkyHSHOSO()->is_woocommerce_active() ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die( esc_html__( 'SkyHS Hosting Solution requires WooCommerce to be installed and activated.', 'skyhs-hosting-solution' ) );
    }

    // Load DB class if not yet loaded (activation runs before plugins_loaded).
    if ( ! class_exists( 'SkyHSHOSO_Subscription_DB' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-subscription-db.php';
    }
    SkyHSHOSO_Subscription_DB::install();

    // Ensure UUID column exists (runs ALTER TABLE if needed).
    SkyHSHOSO_Subscription_DB::maybe_install();

    // Load UUID class and backfill existing records on upgrade.
    if ( ! class_exists( 'SkyHSHOSO_UUID' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-uuid.php';
    }
    SkyHSHOSO_UUID::backfill_batch( 250 );

    // Install activity log table.
    if ( ! class_exists( 'SkyHSHOSO_Activity_Log' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-activity-log.php';
    }
    SkyHSHOSO_Activity_Log::install();

    // Schedule cron events.
    if ( ! class_exists( 'SkyHSHOSO_Subscription_Cron' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-subscription-cron.php';
    }
    SkyHSHOSO_Subscription_Cron::schedule_events();

    // Install email campaign tables.
    if ( ! class_exists( 'SkyHSHOSO_Email_Campaign_DB' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-email-campaign-db.php';
    }
    SkyHSHOSO_Email_Campaign_DB::install();

    // Schedule email campaign cron.
    if ( ! class_exists( 'SkyHSHOSO_Email_Campaign' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-email-campaign.php';
    }
    add_filter( 'cron_schedules', array( 'SkyHSHOSO_Email_Campaign', 'add_cron_schedules' ) );
    SkyHSHOSO_Email_Campaign::schedule_events();
}
register_activation_hook( __FILE__, 'skyhshoso_hosting_solution_activate' );

/**
 * Deactivation hook — unschedule cron jobs.
 */
function skyhshoso_hosting_solution_deactivate() {
    if ( ! class_exists( 'SkyHSHOSO_Subscription_Cron' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-subscription-cron.php';
    }
    SkyHSHOSO_Subscription_Cron::unschedule_events();

    if ( ! class_exists( 'SkyHSHOSO_Backup_Manager' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-backup-manager.php';
    }
    SkyHSHOSO_Backup_Manager::unschedule_backup_cron();

    if ( ! class_exists( 'SkyHSHOSO_Email_Campaign' ) ) {
        require_once SKYHSHOSO_PLUGIN_DIR . 'includes/class-skyhshoso-email-campaign.php';
    }
    SkyHSHOSO_Email_Campaign::unschedule_events();
}
register_deactivation_hook( __FILE__, 'skyhshoso_hosting_solution_deactivate' );

// Load plugin textdomain before any __() calls to avoid the
// "just in time" loading notice in WordPress 6.7+.
function skyhshoso_load_textdomain() {
    load_plugin_textdomain( 'skyhs-hosting-solution', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'after_setup_theme', 'skyhshoso_load_textdomain', 0 );
