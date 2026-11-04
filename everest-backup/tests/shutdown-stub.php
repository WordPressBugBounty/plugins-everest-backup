<?php
/**
 * Shutdown function stub for unit and integration testing.
 * Captures registered shutdown functions into $GLOBALS['eb_test_shutdown_callbacks'].
 *
 * @package Everest_Backup\Tests
 */

namespace Everest_Backup;

if ( ! function_exists( 'Everest_Backup\register_shutdown_function' ) ) {
	function register_shutdown_function( $callback, ...$args ) {
		$GLOBALS['eb_test_shutdown_callbacks'][] = array(
			'callback' => $callback,
			'args'     => $args,
		);
		\register_shutdown_function( $callback, ...$args );
	}
}
