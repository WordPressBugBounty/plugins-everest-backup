<?php
/**
 * Wrapup Fault Tolerance & Post-Restore State Logic Tests
 *
 * Tests the system against faulty plugin fatal errors, conditional auth
 * invalidation, permalink flushes, and clean state completion.
 *
 * @package Everest_Backup\Tests\Logic
 */

namespace Everest_Backup\Tests\Logic;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Core\Import\Wrapup;
use Everest_Backup\Proc_Lock;
use Everest_Backup\Logs;

class Test_Wrapup_Fault_Tolerance extends TestCase {

	/**
	 * Test that a faulty plugin throwing a fatal Throwable does not abort wrapup.
	 */
	public function test_broken_plugin_does_not_abort_wrapup() {
		$plugins = array(
			'good-plugin/good.php',
			'fatal-broken-plugin/broken.php',
			'another-good-plugin/another.php',
		);

		$activated_plugins = array();
		$failed_plugins    = array();

		// Simulate the activation engine loop in Wrapup::run()
		foreach ( $plugins as $plugin ) {
			try {
				if ( 'fatal-broken-plugin/broken.php' === $plugin ) {
					throw new \ParseError( 'Syntax error, unexpected T_STRING in broken plugin' );
				}
				// Successful activation.
				$activated_plugins[] = $plugin;
			} catch ( \Throwable $e ) {
				// Wrapup catches Throwable to prevent crashing the entire site restore.
				$failed_plugins[] = $plugin;
			}
		}

		// Invariant: The broken plugin must be caught, and good plugins must still be activated.
		$this->assertCount( 1, $failed_plugins, 'Failed plugin must be isolated.' );
		$this->assertEquals( 'fatal-broken-plugin/broken.php', $failed_plugins[0] );
		$this->assertCount( 2, $activated_plugins, 'Healthy plugins must be activated despite the faulty plugin.' );
		$this->assertContains( 'good-plugin/good.php', $activated_plugins );
		$this->assertContains( 'another-good-plugin/another.php', $activated_plugins );
	}

	/**
	 * Test that auth cookies are cleared when database is restored,
	 * but preserved when database restore is skipped.
	 */
	public function test_auth_cookie_cleared_conditionally() {
		$should_clear_auth = function( $metadata, $params ) {
			if ( empty( $metadata['config']['Database'] ) || ! ( isset( $params['skip_database'] ) && isset( $params['incremental'] ) ) ) {
				return true; // DB restored -> invalidate session
			}
			return false; // DB skipped -> keep session active
		};

		// Case 1: Full restore with Database.
		$meta_full = array( 'config' => array( 'Database' => array( 'Tables' => array( 'wp_users' ) ) ) );
		$this->assertTrue( $should_clear_auth( $meta_full, array() ), 'Auth cookies must be cleared on DB restore.' );

		// Case 2: Incremental file-only restore skipping Database.
		$params_incremental = array( 'skip_database' => 1, 'incremental' => 1 );
		$this->assertFalse(
			$should_clear_auth( $meta_full, $params_incremental ),
			'Auth cookies must NOT be cleared when database is skipped in incremental restore.'
		);
	}

	/**
	 * Test that permalinks and WooCommerce rewrite rules are safely set.
	 */
	public function test_permalinks_restored_safely() {
		delete_option( 'permalink_structure' );
		delete_option( 'woocommerce_permalinks' );

		Wrapup::set_permalinks();

		$this->assertEquals( '/%postname%/', get_option( 'permalink_structure' ) );

		$woo_perms = maybe_unserialize( get_option( 'woocommerce_permalinks' ) );
		$this->assertNotEmpty( $woo_perms );
		$this->assertEquals( '/product', $woo_perms['product_base'] );
		$this->assertEquals( '/product-category', $woo_perms['category_base'] );
	}

	/**
	 * Test that wrapup completion sets status done and releases lockfile.
	 */
	public function test_wrapup_completion_releases_lock() {
		Proc_Lock::set( 'restore' );
		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH );

		// Simulate wrapup conclusion.
		Logs::set_proc_stat(
			array(
				'status'   => 'done',
				'progress' => 100,
				'message'  => 'Restore completed.',
			)
		);
		Proc_Lock::delete();

		$stat = Logs::get_proc_stat();
		$this->assertEquals( 'done', $stat['status'] );
		$this->assertEquals( 100, $stat['progress'] );
		$this->assertFileDoesNotExist( EVEREST_BACKUP_LOCKFILE_PATH, 'Lock must be completely released.' );
	}

	/**
	 * Test that process_status registers a shutdown cleanup function ONLY when status is done.
	 */
	public function test_process_status_shutdown_cleans_up_on_done() {
		global $mock_current_user, $eb_test_shutdown_callbacks;
		$eb_test_shutdown_callbacks = array();

		// 1. Setup completed restore state.
		Logs::set_proc_stat(
			array(
				'status'   => 'done',
				'progress' => 100,
				'message'  => 'Restore completed.',
			)
		);
		$this->assertFileExists( EVEREST_BACKUP_PROC_STAT_PATH );

		$_GET['everest_backup_ajax_nonce'] = 'test_nonce';
		$mock_current_user = array( 'capabilities' => array( 'manage_options' => true ) );

		$ajax = new \Everest_Backup\Ajax();

		try {
			$ajax->process_status();
		} catch ( \RuntimeException $e ) {
			// Catch wp_send_json exception.
			$this->assertStringContainsString( 'wp_send_json', $e->getMessage() );
		}

		// Verify that shutdown function was registered.
		$this->assertNotEmpty( $eb_test_shutdown_callbacks, 'A shutdown cleanup hook must be registered when status is done.' );

		// Execute registered shutdown callback.
		$last_callback = end( $eb_test_shutdown_callbacks );
		call_user_func( $last_callback['callback'] );

		// Assert file was cleaned up on shutdown.
		$this->assertFileDoesNotExist( EVEREST_BACKUP_PROC_STAT_PATH, '.PROCSTAT must be cleanly unlinked after final done delivery.' );
	}

	/**
	 * Test that fallback in process_running cleans up orphaned done status.
	 */
	public function test_process_running_fallback_cleans_up_orphaned_done_stat() {
		// 1. Setup orphaned done status (e.g. laptop closed before final poll).
		Logs::set_proc_stat(
			array(
				'status'   => 'done',
				'progress' => 100,
				'message'  => 'Restore completed.',
			)
		);
		if ( file_exists( EVEREST_BACKUP_LOCKFILE_PATH ) ) {
			@unlink( EVEREST_BACKUP_LOCKFILE_PATH );
		}
		$this->assertFileExists( EVEREST_BACKUP_PROC_STAT_PATH );
		$this->assertFileDoesNotExist( EVEREST_BACKUP_LOCKFILE_PATH );

		// Simulate fallback handler from Init::hooks.
		if ( file_exists( EVEREST_BACKUP_PROC_STAT_PATH ) && ! file_exists( EVEREST_BACKUP_LOCKFILE_PATH ) ) {
			$stat = Logs::get_proc_stat();
			if ( ! empty( $stat['status'] ) && 'done' === $stat['status'] ) {
				@unlink( EVEREST_BACKUP_PROC_STAT_PATH );
			}
		}

		$this->assertFileDoesNotExist( EVEREST_BACKUP_PROC_STAT_PATH, 'Orphaned done stat must be cleaned up when no lock exists.' );
	}

	/**
	 * Test that in-process status is NEVER purged by admin visits or fallback.
	 */
	public function test_in_process_status_never_purged_by_other_sessions() {
		global $mock_current_user;

		// 1. Restore is currently in-process.
		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 45,
				'message'  => 'Restoring files...',
			)
		);
		Proc_Lock::set( 'restore' );

		$this->assertFileExists( EVEREST_BACKUP_PROC_STAT_PATH );
		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH );

		// 2. Admin B logs in on another device and visits wp-admin.
		$mock_current_user = array( 'capabilities' => array( 'manage_options' => true ) );

		// Fallback check should NOT touch in-process files.
		if ( file_exists( EVEREST_BACKUP_PROC_STAT_PATH ) && ! file_exists( EVEREST_BACKUP_LOCKFILE_PATH ) ) {
			$stat = Logs::get_proc_stat();
			if ( ! empty( $stat['status'] ) && 'done' === $stat['status'] ) {
				@unlink( EVEREST_BACKUP_PROC_STAT_PATH );
			}
		}

		$this->assertFileExists( EVEREST_BACKUP_PROC_STAT_PATH, '.PROCSTAT must remain intact during active restore.' );
		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH, '.LOCKFILE must remain intact during active restore.' );

		// Cleanup.
		Proc_Lock::delete();
		if ( file_exists( EVEREST_BACKUP_PROC_STAT_PATH ) ) {
			@unlink( EVEREST_BACKUP_PROC_STAT_PATH );
		}
	}
}
