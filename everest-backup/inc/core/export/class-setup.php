<?php
/**
 * Core export setup class file.
 *
 * @package Everest_Backup
 */

namespace Everest_Backup\Core\Export;

use Everest_Backup\Backup_Directory;
use Everest_Backup\Logs;
use Everest_Backup\Traits\Export;

/**
 * Exit if accessed directly.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup class.
 */
class Setup {

	use Export;

	/**
	 * Run.
	 *
	 * @throws \Exception Required space not available.
	 */
	private static function run() {

		Backup_Directory::init()->create();

		if ( ! everest_backup_is_space_available( EVEREST_BACKUP_BACKUP_DIR_PATH, MB_IN_BYTES * 10, false ) ) {
			throw new \Exception( esc_html__( 'Required space not available, aborting process.', 'everest-backup' ) );
		}

		Logs::init( 'backup' );

		Logs::info( __( 'Backup started', 'everest-backup' ) );

		Logs::set_proc_stat(
			array(
				'status'   => 'in-process',
				'progress' => 7,
				'message'  => __( 'Backup started. Creating config file.', 'everest-backup' ),
			)
		);

		Logs::info( __( 'Creating config file', 'everest-backup' ) );

		global $table_prefix, $wp_version, $wpdb;

		$config = array();

		if ( isset( self::$params['ebwp_site_db_prefix'] ) ) {
			$prefix = self::$params['ebwp_site_db_prefix'];

			// Sanitize: WordPress table prefixes only contain alphanumeric chars and underscores.
			if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $prefix ) ) {
				Logs::error( __( 'Invalid database prefix.', 'everest-backup' ) );
				return;
			}

			$table_name = $prefix . 'options';

			// Verify the table actually exists in the database.
			$table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
			);
			if ( ! $table_exists ) {
				Logs::error( __( 'Invalid database prefix: table does not exist.', 'everest-backup' ) );
				return;
			}

			// Query to get the 'siteurl'
			$url = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT 
						(SELECT option_value FROM {$table_name} WHERE option_name = %s) as siteurl,
						(SELECT option_value FROM {$table_name} WHERE option_name = %s) as home,
						(SELECT option_value FROM {$table_name} WHERE option_name = %s) as template,
						(SELECT option_value FROM {$table_name} WHERE option_name = %s) as stylesheet,
						(SELECT option_value FROM {$table_name} WHERE option_name = %s) as active_plugins
					",
					'siteurl',
					'home',
					'template',
					'stylesheet',
					'active_plugins'
				)
			);

			// Set site URL.
			$config['SiteURL'] = $url->siteurl;

			// Set home URL.
			$config['HomeURL'] = $url->home;

			$config['Template']      = $url->template;
			$config['Stylesheet']    = $url->stylesheet;
			$config['ActivePlugins'] = maybe_unserialize( $url->active_plugins );
		} else {
			$prefix = $table_prefix;

			// Set site URL.
			$config['SiteURL'] = site_url();

			// Set home URL.
			$config['HomeURL'] = home_url();

			$config['Template']      = get_option( 'template' );
			$config['Stylesheet']    = get_option( 'stylesheet' );
			$config['ActivePlugins'] = get_option( 'active_plugins', array() );
		}

		$config['Params'] = self::$params;

		$general_setting = everest_backup_get_settings( 'general' );
		if ( ! isset( self::$params['incremental'] ) ) {
			$filename = self::get_archive_name();
		} else {
			$parent_name = substr_replace( pathinfo( self::$params['parent_backup'], PATHINFO_FILENAME ), 'ebwpinc-', 0, strlen( 'ebwpbuwa-' ) );
			$filename    = $parent_name . '-' . self::$params['children_count'] . EVEREST_BACKUP_BACKUP_FILE_EXTENSION;
		}
		$config['FileInfo'] = array(
			'uniqid'    => everest_backup_current_request_id(),
			'timestamp' => everest_backup_current_request_timestamp(),
			'filename'  => $filename,
			'encrypt'   => ( isset( $general_setting['encrypt_backup'] ) && ( $general_setting['encrypt_backup'] === 'yes' ) ),
		);
		self::create_current_backup_file_info( $config['FileInfo']['filename'] );

		$config['NavMenus'] = get_nav_menu_locations();

		$config['Widgets'] = get_option( 'sidebars_widgets', array() );

		/**
		 * Set everest backup info.
		 */
		$config['Plugin'] = array(
			'Version'         => EVEREST_BACKUP_VERSION,
			'InstalledAddons' => everest_backup_installed_addons(),
			'ActiveAddons'    => everest_backup_installed_addons( 'active' ),
		);

		// Set WordPress version and content.
		$config['WordPress'] = array(
			'Multisite'  => ( isset( self::$params['ebwp_site_db_prefix'] ) && ( $wpdb->prefix !== self::$params['ebwp_site_db_prefix'] ) ) ? false : is_multisite(),
			'Version'    => $wp_version,
			'Content'    => WP_CONTENT_DIR,
			'Plugins'    => WP_PLUGIN_DIR,
			'Themes'     => get_theme_root(),
			'UploadsDIR' => everest_backup_get_uploads_dir(),
			'UploadsURL' => everest_backup_get_uploads_url(),
		);

		$config['Database'] = array(
			'Version' => $wpdb->db_version(),
			'Charset' => defined( 'DB_CHARSET' ) ? DB_CHARSET : '',
			'Collate' => defined( 'DB_COLLATE' ) ? DB_COLLATE : '',
			'Prefix'  => $prefix,
		);

		$config['PHP'] = array(
			'Version' => PHP_VERSION,
			'System'  => PHP_OS,
			'Integer' => PHP_INT_SIZE,
		);

		$config['Server'] = array(
			'.htaccess' => everest_backup_str2hex( everest_backup_get_htaccess() ),
		);

		self::writefile( EVEREST_BACKUP_CONFIG_FILENAME, wp_json_encode( $config ) );

		Logs::info( __( 'Config file created', 'everest-backup' ) );

		self::addtolist( everest_backup_current_request_storage_path( EVEREST_BACKUP_CONFIG_FILENAME ) );

		$debug = everest_backup_get_settings( 'debug' );

		if ( ! empty( $debug['throw_error'] ) ) {
			throw new \Exception( esc_html__( 'This error is generated manually using Everest Backup debugger.', 'everest-backup' ) );
		}

		return self::set_next( 'database' );
	}
}
