<?php
/**
 * Concurrency & Lock Engine Logic Tests
 *
 * Tests the system against race conditions, simultaneous process collisions,
 * stale lock auto-healing (deadlock prevention), and failure cleanup.
 *
 * @package Everest_Backup\Tests\Logic
 */

namespace Everest_Backup\Tests\Logic;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Proc_Lock;
use Everest_Backup\Logs;

class Test_Concurrency_Locking extends TestCase {

	/**
	 * Test that an active lock prevents a concurrent process from running.
	 */
	public function test_active_lock_prevents_concurrent_execution() {
		// Clean start.
		Proc_Lock::delete();

		// Simulate process A setting lock.
		Proc_Lock::set( 'backup' );
		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 25,
				'message'  => 'Process A backing up files...',
			)
		);

		// Process B checks if a process is already running.
		$is_running = function() {
			if ( file_exists( EVEREST_BACKUP_PROC_STAT_PATH ) && file_exists( EVEREST_BACKUP_LOCKFILE_PATH ) ) {
				$lock = Proc_Lock::get();
				if ( ! empty( $lock ) && empty( $lock['is_stale'] ) ) {
					$procstat = Logs::get_proc_stat();
					if ( ! empty( $procstat['status'] ) && 'in-process' === $procstat['status'] ) {
						return true;
					}
				}
			}
			return false;
		};

		$this->assertTrue( $is_running(), 'Active lock and in-process status must report process is running.' );

		// Clean up.
		Proc_Lock::delete();
	}

	/**
	 * Test stale lock auto-healing to prevent permanent site lockouts after crashes.
	 */
	public function test_stale_lock_auto_healing_after_crash() {
		Proc_Lock::delete();

		// Simulate crashed process from 5 hours ago (> 4-hour stale threshold).
		$five_hours_ago = time() - ( 3600 * 5 );
		Proc_Lock::set( 'backup', $five_hours_ago );

		// Verify lock is recognized as stale.
		$lock = Proc_Lock::get();
		$this->assertTrue( $lock['is_stale'], 'Lock older than 4 hours must be marked as stale.' );

		// Simulated auto-healing logic: if stale, break lock.
		if ( ! empty( $lock['is_stale'] ) ) {
			Proc_Lock::delete();
		}

		$this->assertFileDoesNotExist( EVEREST_BACKUP_LOCKFILE_PATH, 'Stale lockfile must be broken and deleted.' );

		// New process should now be able to start cleanly.
		Proc_Lock::set( 'restore' );
		$new_lock = Proc_Lock::get();
		$this->assertFalse( $new_lock['is_stale'], 'New process lock must be fresh.' );
		$this->assertEquals( 'restore', $new_lock['type'], 'New process lock type must be restore.' );

		Proc_Lock::delete();
	}

	/**
	 * Test that error dispatching via everest_backup_send_error guarantees lock deletion.
	 */
	public function test_error_dispatching_guarantees_lock_release() {
		Proc_Lock::set( 'restore' );
		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH );

		// Seed a log entry so everest_backup_send_error does not exit early.
		Logs::info( 'Simulated critical error during restore.' );

		// Hook into error flow to avoid CLI termination.
		add_filter( 'everest_backup_disable_send_json', '__return_true' );

		try {
			everest_backup_send_error( 'Simulated critical error during restore.' );
		} catch ( \Throwable $e ) {
			// Catch any mock exceptions.
		}

		$this->assertFileDoesNotExist(
			EVEREST_BACKUP_LOCKFILE_PATH,
			'Lockfile MUST be deleted when everest_backup_send_error() is invoked.'
		);

		// Verify .PROCSTAT status is updated to error.
		$procstat = Logs::get_proc_stat();
		$this->assertEquals( 'error', $procstat['status'], 'Status must be set to error on failure.' );
	}

	/**
	 * Test lockfile encoding, hexadecimal obfuscation, and data retrieval.
	 */
	public function test_lockfile_hex_encoding_and_integrity() {
		$time = time();
		Proc_Lock::set( 'backup', $time, 12345 );

		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH );

		// Read raw content from disk.
		$raw_content = file_get_contents( EVEREST_BACKUP_LOCKFILE_PATH );
		// Raw file must be hexadecimal encoded (not plain JSON).
		$this->assertMatchesRegularExpression( '/^[0-9a-f]+$/i', $raw_content, 'Lockfile must be hex-encoded.' );

		// Get parsed lock data.
		$lock = Proc_Lock::get();
		$this->assertEquals( 'backup', $lock['type'] );
		$this->assertEquals( $time, $lock['time'] );
		$this->assertEquals( 12345, $lock['request_id'] );
		$this->assertArrayHasKey( 'uid', $lock );

		Proc_Lock::delete();
	}
}
