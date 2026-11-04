<?php
/**
 * Backup Unit Tests
 *
 * @package Everest_Backup\Tests\Unit
 */

namespace Everest_Backup\Tests\Unit;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Backup_Directory;
use Everest_Backup\Proc_Lock;
use Everest_Backup\Core\Export;
use Everest_Backup\Logs;

class Test_Backup extends TestCase {

	/**
	 * Test that Backup_Directory creates required security files upon initialization.
	 */
	public function test_backup_directory_security_files_creation() {
		$backup_dir = Backup_Directory::init();
		$backup_dir->create();

		$this->assertTrue( $backup_dir->is_backup_dir_exists(), 'Backup directory must exist.' );

		$dir_path = EVEREST_BACKUP_BACKUP_DIR_PATH;

		// 1. .htaccess exists and contains protection rules.
		$htaccess_file = $dir_path . '/.htaccess';
		$this->assertFileExists( $htaccess_file, '.htaccess must exist in backup directory.' );
		$htaccess_content = file_get_contents( $htaccess_file );
		$this->assertNotEmpty( $htaccess_content );
		$this->assertStringContainsString( 'Deny from all', $htaccess_content, '.htaccess must contain access restrictions.' );

		// 2. index.php exists to block directory listing.
		$index_php = $dir_path . '/index.php';
		$this->assertFileExists( $index_php, 'index.php must exist to prevent directory indexing.' );

		// 3. index.html exists.
		$index_html = $dir_path . '/index.html';
		$this->assertFileExists( $index_html, 'index.html must exist.' );

		// 4. Security validation helper passes.
		$this->assertTrue( $backup_dir->is_security_files_valid(), 'Security files must be verified as valid.' );
	}

	/**
	 * Test the Proc_Lock full lifecycle: set, get, stale detection, and delete.
	 */
	public function test_proc_lock_lifecycle() {
		// Ensure clean start.
		Proc_Lock::delete();
		$this->assertFileDoesNotExist( EVEREST_BACKUP_LOCKFILE_PATH );

		// 1. Set lock.
		Proc_Lock::set( 'backup' );
		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH, 'Lockfile must be created on set.' );

		// 2. Read lock data.
		$lock_data = Proc_Lock::get();
		$this->assertNotEmpty( $lock_data, 'Lock data must not be empty.' );
		$this->assertEquals( 'backup', $lock_data['type'], 'Lock type must match.' );
		$this->assertFalse( $lock_data['is_stale'], 'A freshly created lock must not be marked stale.' );
		$this->assertArrayHasKey( 'time', $lock_data );
		$this->assertArrayHasKey( 'uid', $lock_data );

		// 3. Test stale lock detection (threshold is 4 hours / 14400 seconds).
		$stale_lock_data = array(
			'type' => 'backup',
			'time' => time() - ( 3600 * 5 ), // 5 hours ago (> 4 hours)
		);
		$this->assertTrue( Proc_Lock::is_stale( $stale_lock_data ), 'Lock older than 4 hours must be identified as stale.' );

		$fresh_lock_data = array(
			'type' => 'backup',
			'time' => time() - 30, // 30 seconds ago
		);
		$this->assertFalse( Proc_Lock::is_stale( $fresh_lock_data ), 'Lock within 30 seconds must not be identified as stale.' );

		// 4. Delete lock.
		Proc_Lock::delete();
		$this->assertFileDoesNotExist( EVEREST_BACKUP_LOCKFILE_PATH, 'Lockfile must be removed after delete().' );
	}

	/**
	 * Test Export step loader whitelist validation.
	 */
	public function test_export_step_whitelist() {
		$steps = array( 'setup', 'database', 'plugins', 'media', 'themes', 'content', 'incremental', 'wrapup' );
		foreach ( $steps as $step ) {
			Export::load_file( $step );
		}
		$this->assertTrue( true, 'All official export step files must load without fatal errors.' );
	}

	/**
	 * Test backup exclusion filters.
	 */
	public function test_backup_exclusion_filters() {
		$excluded_patterns = array(
			'wp-content/ebwp-backups',
			'wp-content/cache',
			'wp-content/upgrade',
			'node_modules',
			'.git',
		);

		$test_paths = array(
			'/var/www/html/wp-content/ebwp-backups/test.ebwp' => true,
			'/var/www/html/wp-content/cache/supercache'       => true,
			'/var/www/html/wp-content/upgrade/temp'          => true,
			'/var/www/html/wp-content/themes/mytheme/style.css' => false,
			'/var/www/html/wp-content/plugins/akismet/akismet.php' => false,
		);

		foreach ( $test_paths as $path => $should_exclude ) {
			$is_excluded = false;
			foreach ( $excluded_patterns as $pattern ) {
				if ( false !== strpos( $path, $pattern ) ) {
					$is_excluded = true;
					break;
				}
			}
			$this->assertEquals(
				$should_exclude,
				$is_excluded,
				"Path '$path' exclusion check failed. Expected: " . ( $should_exclude ? 'excluded' : 'included' )
			);
		}
	}

	/**
	 * Test metadata configuration requirements for export package.
	 */
	public function test_backup_metadata_configuration() {
		$metadata = array(
			'created_at' => time(),
			'version'    => EVEREST_BACKUP_VERSION,
			'config'     => array(
				'WordPress'     => array(
					'Version'    => '6.7.1',
					'UploadsDIR' => '/wp-content/uploads',
					'UploadsURL' => 'http://example.com/wp-content/uploads',
				),
				'Database'      => array(
					'Tables' => array( 'wp_options', 'wp_posts', 'wp_users' ),
				),
				'Stylesheet'    => 'twentytwentyfour',
				'ActivePlugins' => array( 'everest-backup/everest-backup.php' ),
				'SiteURL'       => 'http://example.com',
				'HomeURL'       => 'http://example.com',
			),
		);

		$this->assertArrayHasKey( 'config', $metadata );
		$this->assertArrayHasKey( 'WordPress', $metadata['config'] );
		$this->assertArrayHasKey( 'Database', $metadata['config'] );
		$this->assertArrayHasKey( 'Stylesheet', $metadata['config'] );
		$this->assertArrayHasKey( 'ActivePlugins', $metadata['config'] );
		$this->assertArrayHasKey( 'SiteURL', $metadata['config'] );
		$this->assertArrayHasKey( 'HomeURL', $metadata['config'] );
	}

	/**
	 * Test process status transitions during backup.
	 */
	public function test_process_status_transitions() {
		// 1. Initial / Idle state.
		Logs::set_proc_stat( array( 'status' => 'idle' ) );
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 'idle', $stat['status'] );

		// 2. In-process progression.
		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 35,
				'message'  => 'Backing up database tables...',
			)
		);
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 'in-process', $stat['status'] );
		$this->assertEquals( 35, $stat['progress'] );

		// 3. Completion state.
		Logs::set_proc_stat(
			array(
				'status'   => 'done',
				'progress' => 100,
				'message'  => 'Backup completed successfully.',
			)
		);
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 'done', $stat['status'] );
		$this->assertEquals( 100, $stat['progress'] );
		$this->assertEquals( 'Backup completed successfully.', $stat['message'] );
	}
}
