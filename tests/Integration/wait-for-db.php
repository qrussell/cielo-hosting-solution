<?php
/**
 * Wait (up to a minute) until the test database accepts connections. CI starts
 * the database service alongside the job, and it may still be starting.
 *
 * @package Cielo_Hosting_Solution
 */

$cielo_host = getenv( 'WP_TESTS_DB_HOST' ) ? getenv( 'WP_TESTS_DB_HOST' ) : '127.0.0.1';
$cielo_user = getenv( 'WP_TESTS_DB_USER' ) ? getenv( 'WP_TESTS_DB_USER' ) : 'root';
$cielo_pass = getenv( 'WP_TESTS_DB_PASS' ) ? getenv( 'WP_TESTS_DB_PASS' ) : '';

mysqli_report( MYSQLI_REPORT_OFF );
for ( $cielo_i = 0; $cielo_i < 60; $cielo_i++ ) {
	$cielo_db = @mysqli_connect( $cielo_host, $cielo_user, $cielo_pass );
	if ( $cielo_db ) {
		echo "Database is ready.\n";
		exit( 0 );
	}
	sleep( 1 );
}
fwrite( STDERR, "The database at $cielo_host did not answer within a minute.\n" );
exit( 1 );
