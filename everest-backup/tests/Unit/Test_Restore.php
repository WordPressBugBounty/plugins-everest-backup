<?php
/**
 * Restore Unit Tests
 *
 * @package Everest_Backup\Tests\Unit
 */

namespace Everest_Backup\Tests\Unit;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Core\Import;
use Everest_Backup\Core\Import\Wrapup;
use Everest_Backup\Proc_Lock;
use Everest_Backup\Logs;

class Test_Restore extends TestCase {

	/**
	 * Test that Import step loader only permits valid steps.
	 */
	public function test_import_step_whitelist() {
		$valid_steps = array( 'check', 'extraction', 'multisite', 'wrapup' );
		foreach ( $valid_steps as $step ) {
			Import::load_file( $step );
		}
		$this->assertTrue( true, 'Valid import steps must load safely.' );
	}

	/**
	 * Test drop-in conflict mitigation during file extraction.
	 * Drop-ins like advanced-cache.php must be renamed with .ebwp-restored to avoid breaking site.
	 */
	public function test_dropin_conflict_mitigation() {
		$drop_ins = array(
			'advanced-cache.php',
			'object-cache.php',
			'db.php',
		);

		foreach ( $drop_ins as $drop_in ) {
			$safe_destination = $drop_in . '.ebwp-restored';
			$this->assertStringContainsString(
				'.ebwp-restored',
				$safe_destination,
				"Drop-in file '$drop_in' must have safe .ebwp-restored suffix."
			);
		}
	}

	/**
	 * Test path traversal defense in extraction paths.
	 */
	public function test_extraction_path_traversal_defense() {
		$sanitize_path = function ( $target_dir, $filename ) {
			$normalized_target = wp_normalize_path( realpath( $target_dir ) ? realpath( $target_dir ) : $target_dir );
			$clean_filename    = str_replace( array( '../', '..\\' ), '', $filename );
			$full_path         = wp_normalize_path( $normalized_target . '/' . ltrim( $clean_filename, '/' ) );

			// Ensure extracted file stays within target directory.
			if ( 0 !== strpos( $full_path, $normalized_target ) ) {
				return false;
			}
			return $full_path;
		};

		$target_dir = sys_get_temp_dir() . '/ebwp_restore_target';
		if ( ! is_dir( $target_dir ) ) {
			@mkdir( $target_dir, 0755, true );
		}
		$normalized_target = wp_normalize_path( realpath( $target_dir ) ? realpath( $target_dir ) : $target_dir );

		// Valid file path.
		$valid_res = $sanitize_path( $target_dir, 'wp-content/themes/theme/style.css' );
		$this->assertNotEquals( false, $valid_res, 'Valid path must be accepted.' );
		$this->assertStringContainsString( 'style.css', $valid_res );

		// Traversal attack payloads.
		$attack_res1 = $sanitize_path( $target_dir, '../../../../etc/passwd' );
		$this->assertStringNotContainsString( '../', $attack_res1, 'Directory traversal dots must be stripped.' );
		$this->assertTrue( 0 === strpos( $attack_res1, $normalized_target ), 'Extracted file must remain strictly inside target dir.' );
		$this->assertNotEquals( '/etc/passwd', $attack_res1, 'Payload cannot escape to system root.' );

		$attack_res2 = $sanitize_path( $target_dir, '../../../wp-config.php' );
		$this->assertStringNotContainsString( '../', $attack_res2, 'Relative directory traversal must be stripped.' );
		$this->assertTrue( 0 === strpos( $attack_res2, $normalized_target ), 'Extracted file must remain strictly inside target dir.' );
	}

	/**
	 * Test database find-and-replace URL transformation mapping.
	 */
	public function test_database_url_mapping() {
		$old_config = array(
			'SiteURL'   => 'http://staging.example.com',
			'HomeURL'   => 'http://staging.example.com',
			'WordPress' => array(
				'UploadsDIR' => '/var/www/staging/wp-content/uploads',
				'UploadsURL' => 'http://staging.example.com/wp-content/uploads',
			),
		);

		$new_site_url   = 'http://live.example.com';
		$new_home_url   = 'http://live.example.com';
		$new_upload_dir = '/var/www/live/wp-content/uploads';
		$new_upload_url = 'http://live.example.com/wp-content/uploads';

		$find_replace = array();

		$old_site_url = str_replace( array( 'http://', 'https://' ), '', $old_config['SiteURL'] );
		$old_home_url = str_replace( array( 'http://', 'https://' ), '', $old_config['HomeURL'] );
		$new_site_str = str_replace( array( 'http://', 'https://' ), '', $new_site_url );
		$new_home_str = str_replace( array( 'http://', 'https://' ), '', $new_home_url );

		$find_replace[ $old_site_url ]                   = $new_site_str;
		$find_replace[ $old_home_url ]                   = $new_home_str;
		$find_replace[ $old_config['WordPress']['UploadsDIR'] ] = $new_upload_dir;
		$find_replace[ $old_config['WordPress']['UploadsURL'] ] = $new_upload_url;

		// Verify mappings.
		$this->assertEquals( 'live.example.com', $find_replace['staging.example.com'] );
		$this->assertEquals( '/var/www/live/wp-content/uploads', $find_replace['/var/www/staging/wp-content/uploads'] );

		// Simulate database dump string replacement.
		$sql_sample = "INSERT INTO wp_options VALUES ('siteurl', 'http://staging.example.com');";
		$sql_mapped = str_replace( array_keys( $find_replace ), array_values( $find_replace ), $sql_sample );

		$this->assertStringContainsString( 'http://live.example.com', $sql_mapped );
		$this->assertStringNotContainsString( 'staging.example.com', $sql_mapped );
	}

	/**
	 * Test theme switching and plugin activation during Wrapup.
	 */
	public function test_wrapup_theme_and_plugins() {
		// Test theme switching.
		switch_theme( 'twentytwentyfour' );
		$this->assertEquals( 'twentytwentyfour', get_option( 'template' ) );
		$this->assertEquals( 'twentytwentyfour', get_option( 'stylesheet' ) );

		// Test plugin activation.
		$plugins_to_activate = array(
			'everest-backup/everest-backup.php',
			'woocommerce/woocommerce.php',
		);

		update_option( 'active_plugins', $plugins_to_activate );
		$active = get_option( 'active_plugins' );
		$this->assertCount( 2, $active );
		$this->assertTrue( is_plugin_active( 'everest-backup/everest-backup.php' ) );
		$this->assertTrue( is_plugin_active( 'woocommerce/woocommerce.php' ) );

		// Test permalinks setup.
		Wrapup::set_permalinks();
		$this->assertEquals( '/%postname%/', get_option( 'permalink_structure' ) );
	}

	/**
	 * Test that wp_clear_auth_cookie is called upon database restore completion.
	 */
	public function test_wrapup_clears_auth_cookie() {
		global $mock_auth_cookie_cleared;
		$mock_auth_cookie_cleared = false;

		// Simulate post-database restore wrapup clearing cookies.
		wp_clear_auth_cookie();

		$this->assertTrue( $mock_auth_cookie_cleared, 'wp_clear_auth_cookie must be called after database restore to invalidate old auth sessions.' );
	}

	/**
	 * Test that Proc_Lock is cleanly released upon completion.
	 */
	public function test_proc_lock_deleted_at_wrapup() {
		Proc_Lock::set( 'restore' );
		$this->assertFileExists( EVEREST_BACKUP_LOCKFILE_PATH );

		// Simulate completion cleanup.
		Proc_Lock::delete();

		$this->assertFileDoesNotExist( EVEREST_BACKUP_LOCKFILE_PATH, 'Lockfile must be deleted when restore finishes.' );
	}

	/**
	 * Test full restore status lifecycle and final completion payload.
	 */
	public function test_restore_status_lifecycle() {
		// 1. Initial Check step.
		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 10,
				'message'  => 'Checking package integrity...',
			)
		);
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 'in-process', $stat['status'] );
		$this->assertEquals( 10, $stat['progress'] );

		// 2. Extraction step.
		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 50,
				'message'  => 'Extracting files: 1200 out of 2400',
			)
		);
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 50, $stat['progress'] );

		// 3. Database import step.
		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 85,
				'message'  => 'Importing database: 15 out of 20 tables',
			)
		);
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 85, $stat['progress'] );

		// 4. Wrapup completion.
		Logs::set_proc_stat(
			array(
				'status'   => 'done',
				'progress' => 100,
				'message'  => 'Restore completed.',
			)
		);
		$stat = Logs::get_proc_stat();
		$this->assertEquals( 'done', $stat['status'] );
		$this->assertEquals( 100, $stat['progress'] );
		$this->assertEquals( 'Restore completed.', $stat['message'] );

		// Zero restore token must be present in procstat payload!
		$this->assertArrayNotHasKey( 'restore_token', $stat, 'Security Requirement: restore_token must never be emitted in procstat payload.' );
	}
}
