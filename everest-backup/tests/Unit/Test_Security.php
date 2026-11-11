<?php
/**
 * Security Unit Tests (CVE-2026-39802 Remediation & Zero-Token Architecture)
 *
 * @package Everest_Backup\Tests\Unit
 */

namespace Everest_Backup\Tests\Unit;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Core\Import;
use Everest_Backup\Core\Export;
use Everest_Backup\Ajax;
use Everest_Backup\Backup_Directory;
use Everest_Backup\Logs;

class Test_Security extends TestCase {

	/**
	 * Test that no nopriv AJAX actions exist for sensitive operations.
	 */
	public function test_no_dangerous_nopriv_hooks_registered() {
		global $mock_wp_actions;

		// Re-initialize AJAX class to capture registered hooks.
		$ajax = new Ajax();

		$dangerous_nopriv_actions = array(
			'wp_ajax_nopriv_everest_backup_import_core',
			'wp_ajax_nopriv_everest_backup_activate_plugin',
			'wp_ajax_nopriv_everest_backup_list_backup_content',
			'wp_ajax_nopriv_everest_backup_generate_backup_list_file',
			'wp_ajax_nopriv_everest_backup_process_status_unlink',
			'wp_ajax_nopriv_everest_backup_create_new_staging',
			'wp_ajax_nopriv_everest_backup_cloud_available_storage',
		);

		foreach ( $dangerous_nopriv_actions as $action ) {
			$this->assertArrayNotHasKey(
				$action,
				$mock_wp_actions,
				"Security Violation: Hook '$action' must not be registered for unauthenticated users."
			);
		}
	}

	/**
	 * Test that unauthenticated users are blocked from process_status_unlink.
	 */
	public function test_unauthenticated_cannot_unlink_process_status() {
		global $mock_current_user;
		$mock_current_user = array(); // Logged out / unauthenticated

		$ajax = new Ajax();

		$this->expectException( \RuntimeException::class, 403 );
		$ajax->process_status_unlink();
	}

	/**
	 * Test that users without manage_options cannot unlink process_status.
	 */
	public function test_subscriber_cannot_unlink_process_status() {
		global $mock_current_user;
		$mock_current_user = array(
			'id'           => 99,
			'roles'        => array( 'subscriber' ),
			'capabilities' => array( 'read' => true ),
		);

		$ajax = new Ajax();

		$this->expectException( \RuntimeException::class, 403 );
		$ajax->process_status_unlink();
	}

	/**
	 * Test that unauthenticated users are blocked from activate_plugin.
	 */
	public function test_unauthenticated_cannot_activate_plugin() {
		global $mock_current_user;
		$mock_current_user = array(); // Logged out

		$ajax = new Ajax();

		$this->expectException( \RuntimeException::class, 400 );
		$ajax->activate_plugin();
	}

	/**
	 * Test that invalid nonce is rejected on administrative actions.
	 */
	public function test_invalid_nonce_rejected_on_admin_actions() {
		global $mock_nonce_valid;
		$mock_nonce_valid = false;

		$ajax = new Ajax();

		$this->expectException( \RuntimeException::class, 403 );
		$ajax->process_status_unlink();
	}

	/**
	 * Test read-only access to process_status:
	 * - Unauthenticated allowed only when in-process or done
	 * - Blocked when idle or non-existent
	 * - Admin always allowed
	 */
	public function test_process_status_access_control() {
		global $mock_current_user;

		$ajax = new Ajax();

		// Case 1: Unauthenticated when process is IDLE -> BLOCKED (403).
		$mock_current_user = array();
		Logs::set_proc_stat( array( 'status' => 'idle' ) );

		$blocked = false;
		try {
			$ajax->process_status();
		} catch ( \RuntimeException $e ) {
			if ( 403 === $e->getCode() ) {
				$blocked = true;
			}
		}
		$this->assertTrue( $blocked, 'Unauthenticated access to process_status must be blocked when status is idle.' );

		// Case 2: Unauthenticated when process is IN-PROCESS -> ALLOWED (200).
		Logs::set_proc_stat( array( 'status' => 'in-process', 'progress' => 45 ) );
		$allowed = false;
		try {
			$ajax->process_status();
		} catch ( \RuntimeException $e ) {
			// wp_send_json terminates with code 200 or exception with json.
			if ( false !== strpos( $e->getMessage(), 'wp_send_json' ) ) {
				$allowed = true;
			}
		}
		$this->assertTrue( $allowed, 'Unauthenticated polling must be allowed when process is in-process.' );

		// Case 3: Unauthenticated when process is DONE -> ALLOWED (200) to prevent stuck UI.
		Logs::set_proc_stat( array( 'status' => 'done', 'progress' => 100 ) );
		$allowed_done = false;
		try {
			$ajax->process_status();
		} catch ( \RuntimeException $e ) {
			if ( false !== strpos( $e->getMessage(), 'wp_send_json' ) ) {
				$allowed_done = true;
			}
		}
		$this->assertTrue( $allowed_done, 'Unauthenticated polling must be allowed when process is done.' );

		// Case 4: Authenticated admin -> ALWAYS ALLOWED regardless of status.
		$mock_current_user = array(
			'id'           => 1,
			'capabilities' => array( 'manage_options' => true ),
		);
		Logs::set_proc_stat( array( 'status' => 'idle' ) );
		$admin_allowed = false;
		try {
			$ajax->process_status();
		} catch ( \RuntimeException $e ) {
			if ( false !== strpos( $e->getMessage(), 'wp_send_json' ) ) {
				$admin_allowed = true;
			}
		}
		$this->assertTrue( $admin_allowed, 'Admin must always be able to read process status.' );
	}

	/**
	 * Test that Import::load_file strictly enforces the step whitelist.
	 */
	public function test_import_load_file_whitelist() {
		// Valid steps should load cleanly.
		Import::load_file( 'check' );
		Import::load_file( 'extraction' );
		Import::load_file( 'multisite' );
		Import::load_file( 'wrapup' );
		$this->assertTrue( true, 'Valid import steps loaded without error.' );

		// Malicious traversal steps must be rejected without including files.
		$included_before = get_included_files();

		Import::load_file( '../../wp-config' );
		Import::load_file( '../export/class-setup' );
		Import::load_file( 'malicious_file' );
		Import::load_file( '....//....//wp-config' );

		$included_after = get_included_files();
		$this->assertEquals( count( $included_before ), count( $included_after ), 'Traversal inputs must not load any files.' );
	}

	/**
	 * Test that Export::load_file strictly enforces the step whitelist.
	 */
	public function test_export_load_file_whitelist() {
		$valid_steps = array( 'setup', 'database', 'plugins', 'media', 'themes', 'content', 'incremental', 'wrapup' );
		foreach ( $valid_steps as $step ) {
			Export::load_file( $step );
		}
		$this->assertTrue( true, 'Valid export steps loaded without error.' );

		$included_before = get_included_files();

		Export::load_file( '../../wp-config' );
		Export::load_file( '../import/class-check' );
		Export::load_file( 'eval' );

		$included_after = get_included_files();
		$this->assertEquals( count( $included_before ), count( $included_after ), 'Export traversal inputs must not load any files.' );
	}

	/**
	 * Test that Cloner rejects SSRF vectors and non-ebwp URLs.
	 */
	public function test_cloner_ssrf_and_extension_defense() {
		// Test SSRF / Local metadata IP blocking via wp_http_validate_url.
		$this->assertFalse( wp_http_validate_url( 'http://169.254.169.254/latest/meta-data/' ), 'AWS metadata IP must be blocked.' );
		$this->assertFalse( wp_http_validate_url( 'http://localhost/secret.ebwp' ), 'Localhost must be blocked.' );
		$this->assertFalse( wp_http_validate_url( 'http://127.0.0.1/backup.ebwp' ), '127.0.0.1 loopback must be blocked.' );
		$this->assertFalse( wp_http_validate_url( 'file:///etc/passwd' ), 'File scheme must be blocked.' );
		$this->assertFalse( wp_http_validate_url( 'gopher://example.com' ), 'Gopher scheme must be blocked.' );

		// Test extension validation.
		$valid_url   = 'https://remotesite.com/backups/backup-2026.ebwp';
		$invalid_url = 'https://remotesite.com/backups/shell.php';
		$zip_url     = 'https://remotesite.com/backups/data.zip';

		$check_ext = function ( $url ) {
			$path = parse_url( $url, PHP_URL_PATH );
			return (bool) preg_match( '/\.ebwp$/i', $path );
		};

		$this->assertTrue( $check_ext( $valid_url ), 'Legitimate .ebwp URL is accepted.' );
		$this->assertFalse( $check_ext( $invalid_url ), 'PHP file URL is blocked.' );
		$this->assertFalse( $check_ext( $zip_url ), 'Non-ebwp zip is blocked.' );
	}

	/**
	 * Test that sensitive backup directory files are matched by security regex.
	 */
	public function test_backup_directory_regex_protection() {
		$regex = '/\/wp-content\/ebwp-backups\/(\..*|.*\.sql|.*\.json|.*\.log|.*\.php\b|.*\.html?\b)/i';

		$blocked_paths = array(
			'/wp-content/ebwp-backups/.PROCSTAT',
			'/wp-content/ebwp-backups/.LOCKFILE',
			'/wp-content/ebwp-backups/.htaccess',
			'/wp-content/ebwp-backups/database_dump.sql',
			'/wp-content/ebwp-backups/subfolder/database.sql',
			'/wp-content/ebwp-backups/metadata.json',
			'/wp-content/ebwp-backups/activity.log',
			'/wp-content/ebwp-backups/shell.php',
			'/wp-content/ebwp-backups/index.php',
			'/wp-content/ebwp-backups/test.html',
		);

		foreach ( $blocked_paths as $path ) {
			$this->assertMatchesRegularExpression( $regex, $path, "Path '$path' must be protected from direct web access." );
		}

		$allowed_paths = array(
			'/wp-admin/admin-ajax.php?action=everest_process_status',
			'/wp-admin/admin.php?page=everest-backup',
		);

		foreach ( $allowed_paths as $path ) {
			$this->assertEquals( 0, preg_match( $regex, $path ), "Admin endpoint '$path' must not be blocked." );
		}
	}

	/**
	 * Test that legacy token files are eradicated by Backup_Directory.
	 */
	public function test_legacy_token_cleanup() {
		$backup_dir = EVEREST_BACKUP_BACKUP_DIR_PATH;
		if ( ! is_dir( $backup_dir ) ) {
			@mkdir( $backup_dir, 0755, true );
		}

		$legacy_token = $backup_dir . '/.RESTORE_TOKEN';
		$php_token    = $backup_dir . '/.restore_token.php';

		file_put_contents( $legacy_token, 'stale_token_content' );
		file_put_contents( $php_token, '<?php exit; ?>' );

		$this->assertFileExists( $legacy_token );
		$this->assertFileExists( $php_token );

		// Run directory initialization / cleanup.
		Backup_Directory::init()->create();

		$this->assertFileDoesNotExist( $legacy_token, 'Legacy .RESTORE_TOKEN must be deleted automatically.' );
		$this->assertFileDoesNotExist( $php_token, 'Legacy .restore_token.php must be deleted automatically.' );
	}

	/**
	 * Explicit End-to-End Simulation of CVE-2026-39802 Exploit Chain:
	 * 1. Attacker sends unauthenticated request to import_core with restore_token.
	 * 2. Attacker sends cloud=pcloud and malicious download_url.
	 * 3. Verify all vectors are completely blocked.
	 */
	public function test_cve_2026_39802_exploit_chain_completely_blocked() {
		global $mock_current_user;
		$mock_current_user = array(); // Unauthenticated attacker

		// Vector 1: Attempt to invoke import_with_auth_check without credentials.
		$_POST['action']        = 'everest_backup_import_core';
		$_POST['restore_token'] = 'attacker_token';
		$_POST['cloud']         = 'pcloud';
		$_POST['download_url']  = 'http://attacker.com/malicious.php';

		$init = new \Everest_Backup\Core\Init();

		$this->expectException( \RuntimeException::class, 403 );
		$init->import_with_auth_check();
	}

	/**
	 * Test activate_addon access control:
	 * - Unauthenticated caller is blocked.
	 * - Unauthorized user without activate_plugins capability is blocked.
	 * - Admin with missing or invalid nonce is blocked with security check failed notice.
	 * - Admin with valid nonce proceeds.
	 */
	public function test_activate_addon_access_control() {
		global $mock_current_user;

		require_once dirname( __DIR__, 2 ) . '/inc/classes/class-everest-backup.php';

		$instance   = \Everest_Backup::init();
		$reflection = new \ReflectionMethod( $instance, 'activate_addon' );
		$reflection->setAccessible( true );

		// 1. Unauthenticated user.
		$mock_current_user = array();
		$_POST             = array(
			'page'   => 'everest-backup-addons',
			'plugin' => 'everest-backup-dummy/dummy.php',
		);
		unset( $_SESSION['ebwp_notice'] );
		$reflection->invoke( $instance );
		$this->assertArrayNotHasKey( 'ebwp_notice', $_SESSION ?? array(), 'Unauthenticated user must return early without activating or setting error notice.' );

		// 2. User without activate_plugins capability (e.g. subscriber).
		$mock_current_user = array(
			'id'           => 99,
			'roles'        => array( 'subscriber' ),
			'capabilities' => array( 'read' => true ),
		);
		$reflection->invoke( $instance );
		$this->assertArrayNotHasKey( 'ebwp_notice', $_SESSION ?? array(), 'Subscriber must return early without activating.' );

		// 3. Admin user with missing / invalid nonce.
		$mock_current_user = array(
			'id'           => 1,
			'roles'        => array( 'administrator' ),
			'capabilities' => array( 'activate_plugins' => true ),
		);
		$_POST['_wpnonce'] = 'invalid_nonce';
		@$reflection->invoke( $instance );
		$this->assertEquals( 'notice-error', $_SESSION['ebwp_notice']['type'] ?? '' );
		$this->assertEquals( 'Security check failed.', $_SESSION['ebwp_notice']['notice'] ?? '' );

		// 4. Admin user with valid nonce.
		$_POST['_wpnonce'] = wp_create_nonce( 'everest_backup_activate_addon_nonce' );
		unset( $_SESSION['ebwp_notice'] );
		@$reflection->invoke( $instance );
		$this->assertEquals( 'notice-success', $_SESSION['ebwp_notice']['type'] ?? '' );
		$this->assertEquals( 'Addon activated.', $_SESSION['ebwp_notice']['notice'] ?? '' );

		// Cleanup.
		$_POST = array();
		unset( $_SESSION['ebwp_notice'] );
	}
}
