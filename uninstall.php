<?php
/**
 * Removes Cielo's own options. Hosting records, subscriptions and anything
 * else owned by SkyHS are left alone. Cielo site and external cPanel records
 * are deleted only when CIELOHS_REMOVE_ALL_DATA is true in wp-config.php.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cielohs_settings' );
delete_option( 'cielohs_wpt_sets' );
delete_option( 'cielohs_skyhs_patch_log' );

if ( defined( 'CIELOHS_REMOVE_ALL_DATA' ) && CIELOHS_REMOVE_ALL_DATA ) {
	$cielohs_ids = get_posts(
		array(
			'post_type'      => array( 'cielohs_site', 'cielohs_ext_cpanel' ),
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $cielohs_ids as $cielohs_id ) {
		wp_delete_post( $cielohs_id, true );
	}
}
