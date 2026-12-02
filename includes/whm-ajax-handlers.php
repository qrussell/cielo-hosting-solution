<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_skyhshoso_generate_cpanel_login_url', 'skyhshoso_generate_cpanel_login_url');
add_action('wp_ajax_skyhshoso_get_cpanel_stats', 'skyhshoso_get_cpanel_stats');
add_action('wp_ajax_skyhshoso_refresh_cpanel_stats', 'skyhshoso_refresh_cpanel_stats');
add_action('wp_ajax_skyhshoso_get_cpanel_section_url', 'skyhshoso_get_cpanel_section_url');
add_action('wp_ajax_skyhshoso_cpanel_domain_manager_data', 'skyhshoso_cpanel_domain_manager_data');
add_action('wp_ajax_skyhshoso_cpanel_add_domain_manager', 'skyhshoso_cpanel_add_domain_manager');
add_action('wp_ajax_skyhshoso_cpanel_fetch_external_dns', 'skyhshoso_cpanel_fetch_external_dns');
add_action('wp_ajax_skyhshoso_cpanel_import_dns', 'skyhshoso_cpanel_import_dns');


function skyhshoso_generate_cpanel_login_url() {
    // Verify nonce for security
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_generate_cpanel_login_url_nonce' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Security check failed. Please refresh the page and try again.', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }
    
    // Check if user is logged in
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => esc_html__( 'You must be logged in to access this feature.', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }

    // Verify capabilities
    if ( ! current_user_can( 'read' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }

    $hosting_id = isset($_POST['hosting_id']) ? absint( $_POST['hosting_id'] ) : 0;
    $server_id = get_post_meta($hosting_id, 'skyhshoso_server_id', true);
    if (empty($hosting_id) || empty($server_id)) {
        wp_send_json_error( array( 'message' => esc_html__( 'Hosting ID and Server ID are required', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }
    
    // Check if current user is the author, admin, or invitee
    $current_user_id = get_current_user_id();
    $current_user = get_user_by('id', $current_user_id);
    $post_author_id = absint( get_post_field('post_author', $hosting_id) );
    
    // Get invitations from user meta
    $invited_by = get_user_meta($current_user_id, 'skyhshoso_invited_by', true);
    $invited_by = is_array($invited_by) ? array_map('absint', $invited_by) : array();

    if ( $current_user_id !== $post_author_id 
        && ! current_user_can( 'administrator' )
        && ! in_array( $post_author_id, $invited_by, true ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to access this cPanel.', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }

    // Get the hosting username from post meta
    $username = get_post_meta($hosting_id, 'skyhshoso_hosting_username', true);
    
    if ( empty( $username ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Username is required.', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }

    // Get WHM API credentials from server post meta
    $whm_username = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_host = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    if ( empty( $whm_username ) || empty( $whm_token ) || empty( $whm_host ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'WHM credentials are missing.', 'skyhs-hosting-solution' ) ) );
        wp_die();
    }

    // API call to create user session
    $query = http_build_query([
        'api.version' => 1,
        'user' => $username,
        'service' => 'cpaneld'
    ]);
    $url = "https://{$whm_host}:2087/json-api/create_user_session?{$query}";

    $args = array(
        'headers' => array(
            'Authorization' => "WHM {$whm_username}:{$whm_token}",
        ),
        'sslverify' => true,
        'timeout'   => 30,
    );

    $response = wp_remote_get( $url, $args );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error( $response->get_error_message() );
        wp_die();
    }

    $response_body = wp_remote_retrieve_body( $response );

    $data = json_decode($response_body, true);

    if (isset($data['data']['url'])) {
        wp_send_json_success(['login_url' => $data['data']['url']]);
    } else {
        $error_message = "Failed to generate login URL.";
        wp_send_json_error($error_message);
    }
}

function skyhshoso_get_cpanel_stats() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'You must be logged in.' ) );
        wp_die();
    }

    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    if ( ! $hosting_id ) {
        wp_send_json_error( array( 'message' => 'Invalid hosting ID.' ) );
        wp_die();
    }

    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    $invited_by      = get_user_meta( $current_user_id, 'skyhshoso_invited_by', true );
    $invited_by      = is_array( $invited_by ) ? array_map( 'absint', $invited_by ) : array();

    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) && ! in_array( $post_author_id, $invited_by, true ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id   = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $whm_user    = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
    $domain      = get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true );

    $whm_api_user  = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_api_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_api_host  = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    if ( empty( $whm_user ) || empty( $whm_api_user ) || empty( $whm_api_token ) || empty( $whm_api_host ) ) {
        wp_send_json_error( array( 'message' => 'WHM credentials missing.' ) );
        wp_die();
    }

    $cache_stats_key = 'skyhshoso_cpanel_stats_' . $hosting_id;
    $cache_usage_key = 'skyhshoso_usage_' . $hosting_id;

    $cached_stats = get_transient( $cache_stats_key );
    $cached_usage = get_transient( $cache_usage_key );

    if ( false !== $cached_stats && false !== $cached_usage ) {
        $hosting_plan = get_post_meta( $hosting_id, 'skyhshoso_hosting_plan', true );
        wp_send_json_success( array(
            'usage'         => $cached_usage,
            'stats'         => $cached_stats,
            'whm_user'      => $whm_user,
            'hosting_plan'  => $hosting_plan,
            'domain'        => $domain,
        ) );
        wp_die();
    }

    $whm_api = new SkyHSHOSO_WHM_API( $whm_api_user, $whm_api_token, $whm_api_host );

    if ( false !== $cached_usage ) {
        $usage = $cached_usage;
    } else {
        $usage = $whm_api->get_account_summary( $whm_user );
        if ( $usage ) {
            set_transient( $cache_usage_key, $usage, DAY_IN_SECONDS );
        }
    }

    if ( false !== $cached_stats ) {
        $stats = $cached_stats;
    } else {
        $stats = $whm_api->get_all_account_stats( $hosting_id, $whm_user, $domain );
    }

    $hosting_plan = get_post_meta( $hosting_id, 'skyhshoso_hosting_plan', true );

    wp_send_json_success( array(
        'usage'         => $usage,
        'stats'         => $stats,
        'whm_user'      => $whm_user,
        'hosting_plan'  => $hosting_plan,
        'domain'        => $domain,
    ) );
    wp_die();
}

function skyhshoso_refresh_cpanel_stats() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'You must be logged in.' ) );
        wp_die();
    }

    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    if ( ! $hosting_id ) {
        wp_send_json_error( array( 'message' => 'Invalid hosting ID.' ) );
        wp_die();
    }

    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    $invited_by      = get_user_meta( $current_user_id, 'skyhshoso_invited_by', true );
    $invited_by      = is_array( $invited_by ) ? array_map( 'absint', $invited_by ) : array();

    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) && ! in_array( $post_author_id, $invited_by, true ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id   = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $whm_user    = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
    $domain      = get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true );

    $whm_api_user  = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_api_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_api_host  = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    if ( empty( $whm_user ) || empty( $whm_api_user ) || empty( $whm_api_token ) || empty( $whm_api_host ) ) {
        wp_send_json_error( array( 'message' => 'WHM credentials missing.' ) );
        wp_die();
    }

    SkyHSHOSO_WHM_API::clear_stats_cache( $hosting_id );

    $whm_api = new SkyHSHOSO_WHM_API( $whm_api_user, $whm_api_token, $whm_api_host );
    $usage   = $whm_api->get_account_summary( $whm_user );
    $stats   = $whm_api->get_all_account_stats( $hosting_id, $whm_user, $domain );

    if ( $usage ) {
        set_transient( 'skyhshoso_usage_' . $hosting_id, $usage, DAY_IN_SECONDS );
    }

    wp_send_json_success( array(
        'usage' => $usage,
        'stats' => $stats,
    ) );
    wp_die();
}

function skyhshoso_get_cpanel_section_url() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'You must be logged in.' ) );
        wp_die();
    }

    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    $section    = isset( $_POST['section'] ) ? sanitize_text_field( wp_unslash( $_POST['section'] ) ) : '';
    $insid      = isset( $_POST['insid'] ) ? sanitize_text_field( wp_unslash( $_POST['insid'] ) ) : '';

    $sections = [
        'email'       => '/frontend/jupiter/email_accounts/index.html#/list',
        'wordpress'   => '/frontend/jupiter/softaculous/index.live.php?act=wp',
        'filemanager' => '/frontend/jupiter/filemanager/index.html',
        'databases'   => '/frontend/jupiter/sql/index.html',
        'ssl'         => '/frontend/jupiter/ssl/index.html',
        'domains'     => '/frontend/jupiter/domains/index.html',
        'dns'         => '/frontend/jupiter/zone_editor/index.html',
        'ftp'         => '/frontend/jupiter/ftp/accounts.html',
        'php'         => '/frontend/jupiter/php/ini/index.html',
    ];

    $path = $sections[ $section ] ?? '/';
    if ( $section === 'wordpress' && $insid ) {
        $path = '/frontend/jupiter/softaculous/index.live.php?act=wordpress&insid=' . $insid;
    }

    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    $invited_by      = get_user_meta( $current_user_id, 'skyhshoso_invited_by', true );
    $invited_by      = is_array( $invited_by ) ? array_map( 'absint', $invited_by ) : array();

    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) && ! in_array( $post_author_id, $invited_by, true ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id  = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $username   = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
    $whm_user   = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_token  = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_host   = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    $clean_host = preg_replace('#^https?://#i', '', trim($whm_host));
    $clean_host = rtrim($clean_host, '/');

    $query = http_build_query([
        'api.version' => 1,
        'user' => $username,
        'service' => 'cpaneld'
    ]);
    $url = "https://{$clean_host}:2087/json-api/create_user_session?{$query}";

    $args = array(
        'headers' => array(
            'Authorization' => "WHM {$whm_user}:{$whm_token}",
        ),
        'sslverify' => true,
        'timeout'   => 30,
    );

    $response = wp_remote_get( $url, $args );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error( array( 'message' => $response->get_error_message() ) );
        wp_die();
    }

    $data = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( isset( $data['data']['url'] ) ) {
        $base_url = $data['data']['url'];
        $url = add_query_arg( 'goto_uri', $path, $base_url );

        wp_send_json_success( array( 'url' => $url ) );
    } else {
        wp_send_json_error( array( 'message' => 'Failed to generate session.' ) );
    }
    wp_die();
}

function skyhshoso_cpanel_domain_manager_data() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }
    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    
    // Auth Check
    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id   = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $whm_user    = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
    $domain      = get_post_meta( $hosting_id, 'skyhshoso_hosting_domain', true );

    $whm_api_user  = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_api_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_api_host  = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    $whm_api = new SkyHSHOSO_WHM_API( $whm_api_user, $whm_api_token, $whm_api_host );
    
    // Fetch live data instead of cached stats for the Domain Manager
    $addon_domains = $whm_api->get_addon_domains( $whm_user );
    $parked_domains = $whm_api->get_parked_domains( $whm_user );
    $subdomains = $whm_api->get_subdomains( $whm_user );
    
    wp_send_json_success([
        'main_domain' => $domain,
        'addon_domains' => $addon_domains ?: [],
        'parked_domains' => $parked_domains ?: [],
        'subdomains' => $subdomains ?: [],
    ]);
    wp_die();
}

function skyhshoso_cpanel_add_domain_manager() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }
    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    $new_domain = isset( $_POST['domain'] ) ? sanitize_text_field( wp_unslash( $_POST['domain'] ) ) : '';
    $type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'addon';
    
    // Auth Check
    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id   = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $whm_user    = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );

    $whm_api_user  = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_api_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_api_host  = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    $whm_api = new SkyHSHOSO_WHM_API( $whm_api_user, $whm_api_token, $whm_api_host );
    
    if ( $type === 'addon' ) {
        $subdomain = current(explode('.', $new_domain));
        $result = $whm_api->add_addon_domain($whm_user, $new_domain, $subdomain, 'public_html/' . $new_domain);
    } else {
        $result = $whm_api->add_parked_domain($whm_user, $new_domain);
    }

    if ( is_wp_error($result) ) {
        wp_send_json_error([ 'message' => $result->get_error_message() ]);
    } else {
        SkyHSHOSO_WHM_API::clear_stats_cache( $hosting_id );
        wp_send_json_success([ 'message' => 'Domain added successfully.' ]);
    }
    wp_die();
}

function skyhshoso_cpanel_fetch_external_dns() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }
    
    $domain = isset( $_POST['domain'] ) ? sanitize_text_field( wp_unslash( $_POST['domain'] ) ) : '';
    if ( empty($domain) ) {
        wp_send_json_error([ 'message' => 'Domain is required.' ]);
    }
    
    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    
    // Auth Check
    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id   = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $whm_user    = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );
    $whm_api_user  = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_api_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_api_host  = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    $whm_api = new SkyHSHOSO_WHM_API( $whm_api_user, $whm_api_token, $whm_api_host );
    $existing_zone_raw = $whm_api->get_zone_records($whm_user, $domain);
    $existing_zone = is_wp_error($existing_zone_raw) ? [] : $existing_zone_raw;
    
    // Fetch DNS records via PHP's dns_get_record
    // To ensure we get public records, we use ANY but it might not be supported everywhere, so we query specific types
    $records = [];
    $types = [DNS_A, DNS_CNAME, DNS_MX, DNS_TXT];
    foreach ( $types as $type ) {
        $res = dns_get_record($domain, $type);
        if ( is_array($res) ) {
            $records = array_merge($records, $res);
        }
    }
    
    // Also fetch www CNAME
    $www_res = dns_get_record('www.' . $domain, DNS_CNAME);
    if ( is_array($www_res) ) {
        $records = array_merge($records, $www_res);
    }
    
    wp_send_json_success([ 'records' => $records, 'existing_zone' => $existing_zone ]);
    wp_die();
}

function skyhshoso_cpanel_import_dns() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'skyhshoso_dashboard_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        wp_die();
    }
    
    $hosting_id = isset( $_POST['hosting_id'] ) ? absint( $_POST['hosting_id'] ) : 0;
    $domain = isset( $_POST['domain'] ) ? sanitize_text_field( wp_unslash( $_POST['domain'] ) ) : '';
    $records_to_import = isset( $_POST['records'] ) ? json_decode( wp_unslash( $_POST['records'] ), true ) : [];
    
    // Auth Check
    $current_user_id = get_current_user_id();
    $post_author_id  = absint( get_post_field( 'post_author', $hosting_id ) );
    if ( $current_user_id !== $post_author_id && ! current_user_can( 'administrator' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        wp_die();
    }

    $server_id   = get_post_meta( $hosting_id, 'skyhshoso_server_id', true );
    $whm_user    = get_post_meta( $hosting_id, 'skyhshoso_hosting_username', true );

    $whm_api_user  = get_post_meta( $server_id, '_skyhshoso_whm_user_id', true );
    $whm_api_token = get_post_meta( $server_id, '_skyhshoso_whm_token', true );
    $whm_api_host  = get_post_meta( $server_id, '_skyhshoso_whm_host', true );

    $whm_api = new SkyHSHOSO_WHM_API( $whm_api_user, $whm_api_token, $whm_api_host );
    
    // First, get existing zone records so we can edit/remove conflicting ones
    $zone = $whm_api->get_zone_records($whm_user, $domain);
    if ( is_wp_error($zone) ) {
        wp_send_json_error([ 'message' => 'Failed to fetch existing zone records: ' . $zone->get_error_message() ]);
        wp_die();
    }
    
    $success_count = 0;
    $errors = [];
    
    foreach ( $records_to_import as $rec ) {
        $type = $rec['type'] ?? '';
        $name = $rec['host'] ?? $domain;
        
        // Ensure name ends with dot if it's the domain
        if ( substr($name, -1) !== '.' ) {
            $name .= '.';
        }
        
        // Prepare cPanel record payload
        $cp_record = [
            'name' => $name,
            'type' => $type,
        ];
        
        if ( $type === 'A' ) {
            $cp_record['address'] = $rec['ip'] ?? '';
        } elseif ( $type === 'CNAME' ) {
            $cp_record['cname'] = $rec['target'] ?? '';
            if ( substr($cp_record['cname'], -1) !== '.' ) $cp_record['cname'] .= '.';
        } elseif ( $type === 'TXT' ) {
            $cp_record['txtdata'] = $rec['txt'] ?? '';
        } elseif ( $type === 'MX' ) {
            $cp_record['preference'] = $rec['pri'] ?? 0;
            $cp_record['priority']   = $rec['pri'] ?? 0;
            $cp_record['exchange']   = $rec['target'] ?? '';
            if ( substr($cp_record['exchange'], -1) !== '.' ) $cp_record['exchange'] .= '.';
        } else {
            continue; // Unsupported type
        }
        
        // Check if a record with same name and type exists, to edit instead of add
        $existing_line = null;
        foreach ( $zone as $zrec ) {
            if ( isset($zrec['name'], $zrec['type']) && $zrec['name'] === $name && $zrec['type'] === $type ) {
                if ( $type === 'MX' && isset($zrec['preference']) && $zrec['preference'] != $cp_record['preference'] ) {
                    continue; // different priority MX
                }
                $existing_line = $zrec['line'];
                break;
            }
        }
        
        if ( $existing_line ) {
            $res = $whm_api->edit_zone_record($whm_user, $domain, $existing_line, $cp_record);
        } else {
            if ( $type === 'MX' ) {
                $res = $whm_api->add_mx_record($whm_user, $domain, $cp_record);
            } else {
                $res = $whm_api->add_zone_record($whm_user, $domain, $cp_record);
            }
        }
        
        if ( is_wp_error($res) ) {
            $errors[] = $res->get_error_message();
        } else {
            $success_count++;
        }
    }
    
    if ( count($errors) > 0 ) {
        wp_send_json_error([ 'message' => 'Imported ' . $success_count . ' records with errors: ' . implode(', ', $errors) ]);
    } else {
        wp_send_json_success([ 'message' => 'Successfully imported ' . $success_count . ' records.' ]);
    }
    wp_die();
}
