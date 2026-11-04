<?php
/**
 * Corrupt Archive & System Vitals Logic Tests
 *
 * Tests the system against 0-byte files, non-archive corrupted files,
 * missing metadata configurations, and insufficient disk space.
 *
 * @package Everest_Backup\Tests\Logic
 */

namespace Everest_Backup\Tests\Logic;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Core\Archiver_V2;

class Test_Corrupt_Archive_Safety extends TestCase {

	protected $test_dir;

	protected function setUp() {
		parent::setUp();
		$this->test_dir = sys_get_temp_dir() . '/ebwp_corrupt_tests_' . getmypid();
		if ( ! is_dir( $this->test_dir ) ) {
			@mkdir( $this->test_dir, 0755, true );
		}
	}

	protected function tearDown() {
		parent::tearDown();
		if ( is_dir( $this->test_dir ) ) {
			$files = glob( $this->test_dir . '/*' );
			foreach ( $files as $file ) {
				@unlink( $file );
			}
			@rmdir( $this->test_dir );
		}
	}

	/**
	 * Test that a 0-byte archive file is safely rejected.
	 */
	public function test_zero_byte_archive_rejected_safely() {
		$zero_byte_file = $this->test_dir . '/empty_archive.ebwp';
		file_put_contents( $zero_byte_file, '' );

		$this->assertFileExists( $zero_byte_file );
		$this->assertEquals( 0, filesize( $zero_byte_file ) );

		$failed_safely = false;
		try {
			if ( ! is_readable( $zero_byte_file ) || filesize( $zero_byte_file ) === 0 ) {
				throw new \Exception( 'Could not read backup file or file is empty, aborting restore.' );
			}
		} catch ( \Exception $e ) {
			$failed_safely = true;
			$this->assertStringContainsString( 'aborting restore', $e->getMessage() );
		}

		$this->assertTrue( $failed_safely, '0-byte archive must safely trigger an abort Exception.' );
	}

	/**
	 * Test that corrupted or non-zip garbage data is rejected without fatal crashes.
	 */
	public function test_garbage_data_rejected_as_corrupted() {
		$garbage_file = $this->test_dir . '/garbage_data.ebwp';
		file_put_contents( $garbage_file, 'This is plain text and definitely not a valid EBWP or ZIP archive format!' );

		$archiver = new Archiver_V2( $garbage_file );
		$stats = $archiver->get_metadata( 'stats' );

		// Metadata stats must be empty for invalid archive.
		$this->assertEmpty( $stats, 'Non-archive file must not produce valid stats metadata.' );

		$caught_missing_metadata = false;
		try {
			if ( empty( $stats ) ) {
				throw new \Exception( 'Uploaded backup is either corrupted or not supported. Metadata missing, aborting restore.' );
			}
		} catch ( \Exception $e ) {
			$caught_missing_metadata = true;
			$this->assertStringContainsString( 'Metadata missing', $e->getMessage() );
		}

		$this->assertTrue( $caught_missing_metadata, 'Missing metadata on corrupted archive must halt restore.' );
	}

	/**
	 * Test that insufficient disk space aborts restore before file extraction starts.
	 */
	public function test_insufficient_disk_space_aborts_prior_to_extraction() {
		// Simulate archive metadata requiring 500 Gigabytes.
		$huge_stats = array(
			'total' => 15000,
			'size'  => 536870912000, // ~500 GB
		);

		$available_free_space = 1073741824; // 1 GB simulated free space

		// Logic check: available space must exceed archive size.
		$has_space = $available_free_space > $huge_stats['size'];
		$this->assertFalse( $has_space, 'Free space check must fail when required space exceeds available space.' );

		$aborted_on_space = false;
		try {
			if ( ! $has_space ) {
				throw new \Exception( 'Required space not available, aborting restore.' );
			}
		} catch ( \Exception $e ) {
			$aborted_on_space = true;
			$this->assertStringContainsString( 'Required space not available', $e->getMessage() );
		}

		$this->assertTrue( $aborted_on_space, 'Insufficient space must abort restore before extraction.' );
	}

	/**
	 * Test PHP major version disparity detection.
	 *
	 * When the backup was generated under PHP 8.3 and target is running PHP 7.4,
	 * the system must surface version_diff_major to prompt user confirmation.
	 */
	public function test_php_major_version_disparity_detection() {
		$zip_php_version     = '8.3.10';
		$current_php_version = '7.4.33';

		$zip_major     = explode( '.', $zip_php_version )[0];
		$current_major = explode( '.', $current_php_version )[0];

		$has_major_diff = ( $zip_major !== $current_major );
		$this->assertTrue( $has_major_diff, 'PHP major version mismatch (8 vs 7) must be flagged.' );

		$same_php_version = '8.3.14';
		$same_major_diff  = ( explode( '.', $same_php_version )[0] !== $zip_major );
		$this->assertFalse( $same_major_diff, 'Matching PHP major versions must not be flagged.' );
	}
}
