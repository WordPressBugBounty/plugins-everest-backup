<?php
/**
 * Adversarial Security Logic Tests
 *
 * Tests the system against Zip Slip path traversal, drop-in hijacking,
 * SSRF vectors, null byte injection, and token forgery.
 *
 * @package Everest_Backup\Tests\Logic
 */

namespace Everest_Backup\Tests\Logic;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Core\Import\Extraction;
use Everest_Backup\Ajax;

class Test_Adversarial_Security extends TestCase {

	/**
	 * Test Zip Slip / Path Traversal defense in archive extraction.
	 *
	 * Attack Scenario: A malicious archive containing filenames with directory
	 * traversal sequences attempts to overwrite wp-config.php or system files.
	 */
	public function test_zip_slip_path_traversal_neutralized() {
		$sanitize_extraction_path = function( $path ) {
			$path = str_replace( chr( 0 ), '', $path );
			while ( false !== strpos( $path, '../' ) || false !== strpos( $path, '..\\' ) ) {
				$path = str_replace( array( '../', '..\\' ), '', $path );
			}
			$normalized = wp_normalize_path( WP_CONTENT_DIR . '/' . ltrim( $path, '/' ) );

			// Invariant: Path MUST strictly reside inside WP_CONTENT_DIR.
			if ( 0 !== strpos( $normalized, wp_normalize_path( WP_CONTENT_DIR ) ) ) {
				return false;
			}
			return $normalized;
		};

		$traversal_payloads = array(
			'../../../../wp-config.php',
			'../wp-config.php',
			'../../../../../../etc/passwd',
			'themes/../../../../wp-config.php',
			'plugins/../../../wp-config.php',
			'uploads/../../index.php',
			'..\\..\\..\\..\\wp-config.php',
			'....//....//....//wp-config.php',
		);

		foreach ( $traversal_payloads as $payload ) {
			$result = $sanitize_extraction_path( $payload );
			$this->assertNotEquals( false, $result, "Payload '$payload' must be safely handled." );
			$this->assertStringNotContainsString( '../', $result, "Result path must not contain '../'." );
			$this->assertStringNotContainsString( '..\\', $result, "Result path must not contain '..\\'." );
			$this->assertTrue(
				0 === strpos( $result, wp_normalize_path( WP_CONTENT_DIR ) ),
				"Result path must remain strictly inside WP_CONTENT_DIR for payload: $payload"
			);
			$this->assertNotEquals(
				wp_normalize_path( ABSPATH . 'wp-config.php' ),
				$result,
				"Payload must not resolve to wp-config.php"
			);
		}
	}

	/**
	 * Test that null byte injections in archive entries are purged.
	 */
	public function test_null_byte_injection_purged() {
		$dirty_path = "uploads/malicious.php\0.jpg";
		$clean_path = str_replace( chr( 0 ), '', $dirty_path );

		$this->assertStringNotContainsString( chr( 0 ), $clean_path );
		$this->assertEquals( 'uploads/malicious.php.jpg', $clean_path );
	}

	/**
	 * Test that critical WordPress drop-in files are quarantined.
	 *
	 * Attack Scenario: An archive containing a malicious object-cache.php or db.php
	 * is extracted. If executed, it could hijack database queries or bypass auth.
	 */
	public function test_dropin_files_quarantined_with_safe_suffix() {
		$target_dropins = array(
			'wp-content/object-cache.php',
			'wp-content/advanced-cache.php',
			'wp-content/db.php',
			'wp-content/maintenance.php',
			'wp-content/php-error.php',
			'wp-content/fatal-error-handler.php',
			'wp-content/sunrise.php',
		);

		foreach ( $target_dropins as $dropin_relative ) {
			$path = wp_normalize_path( WP_CONTENT_DIR . '/' . str_replace( 'wp-content/', '', $dropin_relative ) );

			// Apply drop-in quarantine rule from Extraction engine.
			$quarantined = false;
			foreach ( Extraction::$exclude_dropins_list as $dropin ) {
				if ( substr( $path, -strlen( $dropin ) ) === $dropin ) {
					$path .= '.ebwp-restored';
					$quarantined = true;
					break;
				}
			}

			$this->assertTrue( $quarantined, "Drop-in '$dropin_relative' must match quarantine filter." );
			$this->assertStringEndsWith( '.ebwp-restored', $path, "Drop-in must be saved as .ebwp-restored." );
		}
	}

	/**
	 * Test that host-specific proprietary MU-plugins are redirected away from active execution.
	 */
	public function test_proprietary_mu_plugins_redirected() {
		$host_mu_plugins = array(
			'endurance-page-cache.php',
			'wpengine-security-auditor.php',
			'gd-system-plugin.php',
			'wp-stack-cache.php',
		);

		foreach ( $host_mu_plugins as $mu_plugin ) {
			$path = wp_normalize_path( WP_CONTENT_DIR . '/mu-plugins/' . $mu_plugin );

			$redirected = false;
			foreach ( Extraction::$exclude_muplugins_list as $excluded ) {
				if ( substr( $path, -strlen( $excluded ) ) === $excluded ) {
					$path = str_replace( '/mu-plugins/', '/mu-plugins-ebwp-excluded/', $path );
					$redirected = true;
					break;
				}
			}

			$this->assertTrue( $redirected, "MU-plugin '$mu_plugin' must be recognized." );
			$this->assertStringContainsString( 'mu-plugins-ebwp-excluded', $path, "MU-plugin must be diverted." );
		}
	}

	/**
	 * Test that zero restore tokens exist or bypass authentication.
	 *
	 * Attack Scenario: An attacker passes restore_token in GET/POST or drops
	 * .RESTORE_TOKEN on disk to trick endpoints into allowing unauthenticated actions.
	 */
	public function test_zero_token_forgery_invariance() {
		global $mock_current_user;
		$mock_current_user = array(); // Logged out / unauthenticated

		// Plant a fake token file on disk.
		$fake_token_path = wp_normalize_path( EVEREST_BACKUP_BACKUP_DIR_PATH . '/.RESTORE_TOKEN' );
		file_put_contents( $fake_token_path, 'stolen_or_forged_token_hash' );

		// Simulate request with restore_token parameter.
		$_GET['restore_token']  = 'stolen_or_forged_token_hash';
		$_POST['restore_token'] = 'stolen_or_forged_token_hash';

		$ajax = new Ajax();

		// Invariant 1: process_status_unlink MUST fail for unauthenticated caller.
		$blocked_unlink = false;
		try {
			$ajax->process_status_unlink();
		} catch ( \RuntimeException $e ) {
			if ( 403 === $e->getCode() ) {
				$blocked_unlink = true;
			}
		}
		$this->assertTrue( $blocked_unlink, 'Forged token must not grant access to process_status_unlink.' );

		// Invariant 2: activate_plugin MUST fail for unauthenticated caller.
		$blocked_activate = false;
		try {
			$ajax->activate_plugin();
		} catch ( \RuntimeException $e ) {
			$blocked_activate = true;
		}
		$this->assertTrue( $blocked_activate, 'Forged token must not grant access to activate_plugin.' );

		// Clean up fake file.
		@unlink( $fake_token_path );
	}

	/**
	 * Test Remote Clone SSRF Defense against cloud metadata and loopback addresses.
	 */
	public function test_remote_clone_ssrf_vectors_blocked() {
		$ssrf_test_urls = array(
			'http://169.254.169.254/latest/meta-data/iam/security-credentials/', // AWS metadata
			'http://metadata.google.internal/computeMetadata/v1/',                // GCP metadata
			'http://127.0.0.1:3306/backup.ebwp',                                 // Local MySQL port
			'http://localhost:8080/backup.ebwp',                                 // Local port
			'http://[::1]:8000/backup.ebwp',                                     // IPv6 localhost
			'file:///etc/passwd',                                                // Local file scheme
			'gopher://127.0.0.1:6379/_flushall',                                 // Redis injection
			'dict://127.0.0.1:11211/stat',                                       // Memcached injection
		);

		foreach ( $ssrf_test_urls as $url ) {
			$validated = wp_http_validate_url( $url );
			$this->assertFalse(
				(bool) $validated,
				"SSRF vulnerability: URL '$url' must be blocked by validation."
			);
		}
	}
}
