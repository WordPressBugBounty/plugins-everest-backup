<?php

/**
 * =============================================================================
 *
 * Initialize our all the functionalities from the core folder.
 * Since Everest Backup version 2.0.0, we have changed our core architecture.
 * All the new codes and architecture will be inside core folder.
 *
 * =============================================================================
 *
 * @since 2.0.0
 * @package Everest_Backup
 */

namespace Everest_Backup\Core;

use Everest_Backup\Traits\Singleton;

/**
 * Exit if accessed directly.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core directory initializer.
 *
 * @since 2.0.0
 */
class Init {


	use Singleton;

	/**
	 * Core path.
	 *
	 * @var $core_path
	 */
	protected $core_path;

	/**
	 * Init class.
	 */
	public function __construct() {
		$this->core_path = plugin_dir_path( __FILE__ );

		$this->constants();
		$this->includes();
		$this->hooks();
	}

	/**
	 * Define constants for core directory.
	 *
	 * @return void
	 */
	protected function constants() {

		if ( ! defined( 'EVEREST_BACKUP_CORE_DIR_PATH' ) ) {

			/**
			 * Core directory path.
			 */
			define( 'EVEREST_BACKUP_CORE_DIR_PATH', $this->core_path );
		}
	}

	/**
	 * Include core directory files.
	 *
	 * @return void
	 */
	protected function includes() {
		$files = array(
			'class-archiver.php',
			'class-archiver-v2.php',
			'class-export.php',
			'class-import.php',
			'class-api.php',
		);

		if ( is_array( $files ) && ! empty( $files ) ) {
			foreach ( $files as $file ) {
				require_once EVEREST_BACKUP_CORE_DIR_PATH . $file;
			}
		}
	}

	/**
	 * Initialize required hooks.
	 *
	 * @return void
	 */
	protected function hooks() {
		add_action( 'wp_ajax_' . EVEREST_BACKUP_EXPORT_ACTION, '\Everest_Backup\Core\Export::init' );

		// Import handler - strictly restricted to authenticated administrators.
		add_action( 'wp_ajax_' . EVEREST_BACKUP_IMPORT_ACTION, array( $this, 'import_with_auth_check' ) );
		add_action( 'rest_api_init', '\Everest_Backup\Core\API::init' );

		add_action(
			'wp_ajax_' . EVEREST_BACKUP_PROCESS_RUNNING,
			function () {
				// Fallback: If a previous process completed ("done") and no lock exists, clean up.
				if ( file_exists( EVEREST_BACKUP_PROC_STAT_PATH ) && ! file_exists( EVEREST_BACKUP_LOCKFILE_PATH ) ) {
					$stat = \Everest_Backup\Logs::get_proc_stat();
					if ( ! empty( $stat['status'] ) && 'done' === $stat['status'] ) {
						@unlink( EVEREST_BACKUP_PROC_STAT_PATH ); // @phpcs:ignore
					}
				}
				echo wp_json_encode( array( 'process_already_running' => everest_backup_process_running_currently() ) );
				die;
			}
		);
	}

	/**
	 * Import with authentication check.
	 * Strictly requires administrator capabilities and valid WordPress AJAX nonce.
	 *
	 * @return void
	 * @since 2.0.0
	 * @since 2.3.14 Enforced strict administrator capability check and nonce verification.
	 */
	public function import_with_auth_check() {
		$is_admin = current_user_can( 'manage_options' ) &&
			check_ajax_referer( 'everest_backup_ajax_nonce', 'everest_backup_ajax_nonce', false );

		if ( ! $is_admin ) {
			\Everest_Backup\Logs::error( 'Unauthorized import attempt - administrator capabilities required' );
			wp_send_json_error(
				array(
					'message' => __( 'Unauthorized. You must be logged in as an administrator to perform this action.', 'everest-backup' ),
					'code'    => 'unauthorized',
				),
				403
			);
			die;
		}

		\Everest_Backup\Logs::info( 'Import authenticated via admin credentials' );

		// Proceed with import.
		\Everest_Backup\Core\Import::init();
	}
}
