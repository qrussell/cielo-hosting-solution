<?php
/**
 * PHPUnit bootstrap. The tests here need no WordPress install: they check the
 * plugin's files and metadata. Add WordPress stand-ins here as tests that load
 * plugin classes are written.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

define( 'CIELO_TEST_ROOT', dirname( __DIR__ ) );
