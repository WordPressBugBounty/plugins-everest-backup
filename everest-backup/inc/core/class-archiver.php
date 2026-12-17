<?php
/**
 * New core archiver for version 2.0.0 and above.
 *
 * @package Everest_Backup
 */

namespace Everest_Backup\Core;

/**
 * Exit if accessed directly.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Archiver {

	private static $READ_LIMIT = KB_IN_BYTES * 512; // 512 KB

	private $zippath = null;

	private $ziphandle = null;

	public function __construct( $zippath = null ) {
		$this->set_zippath( $zippath );
	}

	protected function get_entryname( $file ) {

		$file = wp_normalize_path( $file );

		/**
		 * Special treatments for the files generated from Everest Backup.
		 * Handling these things during backup will help us during restore.
		 */
		if ( false !== strpos( $file, EVEREST_BACKUP_TEMP_DIR_PATH ) ) {
			if ( false !== strpos( $file, 'ebwp-database' ) ) {
				return str_replace( trailingslashit( dirname( $file, 2 ) ), 'ebwp-files/', $file );
			}

			return str_replace( trailingslashit( dirname( $file ) ), 'ebwp-files/', $file ); // These are probably our config files.
		}

		return str_replace( trailingslashit( wp_normalize_path( untrailingslashit( WP_CONTENT_DIR ) ) ), '', $file );
	}

	public function set_zippath( $zippath ) {
		$this->zippath = wp_normalize_path( $zippath );
	}

	public function get_ziphandle() {
		return $this->ziphandle;
	}

	public function open( $mode = 'wb' ) {
		$this->ziphandle = gzopen( $this->zippath, $mode );

		if ( ! is_resource( $this->ziphandle ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Validate that a source file is inside approved WordPress/plugin directories.
	 *
	 * @param string $file Candidate source file path.
	 * @return bool
	 */
	public function is_allowed_source_file( $file ) {
		if ( ! is_string( $file ) || '' === $file || false !== strpos( $file, "\0" ) ) {
			return false;
		}

		$real_file = realpath( $file );
		if ( false === $real_file || ! is_file( $real_file ) || ! is_readable( $real_file ) ) {
			return false;
		}

		$normalized_real_file = wp_normalize_path( $real_file );

		$candidate_bases = array();
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$candidate_bases[] = WP_CONTENT_DIR;
		}
		if ( defined( 'WP_PLUGIN_DIR' ) ) {
			$candidate_bases[] = WP_PLUGIN_DIR;
		}
		if ( function_exists( 'get_theme_root' ) ) {
			$candidate_bases[] = get_theme_root();
		}
		if ( function_exists( 'everest_backup_get_uploads_dir' ) ) {
			$candidate_bases[] = everest_backup_get_uploads_dir();
		}
		if ( defined( 'EVEREST_BACKUP_TEMP_DIR_PATH' ) ) {
			$candidate_bases[] = EVEREST_BACKUP_TEMP_DIR_PATH;
		}

		foreach ( $candidate_bases as $base ) {
			if ( ! is_string( $base ) || '' === $base ) {
				continue;
			}
			$real_base = realpath( $base );
			if ( false === $real_base ) {
				continue;
			}
			if ( 0 === strpos( $normalized_real_file, trailingslashit( wp_normalize_path( $real_base ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	public function add_file( $file, $subtask = array() ) {

		$timestart = time();

		if ( ! $this->is_allowed_source_file( $file ) ) {
			return false;
		}

		$file = wp_normalize_path( $file );

		$path = $this->get_entryname( $file );

		$handle = gzopen( $file, 'rb' );

		if ( ! empty( $subtask['c_f'] ) && ! empty( $subtask['c_ftell'] ) ) {
			if ( $file == $subtask['c_f'] ) {
				gzseek( $handle, $subtask['c_ftell'] );
			}
		}

		gzwrite( $this->ziphandle, "EBWPFILE_START:{$path}\n" );

		while ( ! feof( $handle ) ) {
			gzwrite( $this->ziphandle, fread( $handle, self::$READ_LIMIT ) );

			if ( ( time() - $timestart ) > 10 ) {
				return array(
					'current_file_ftell' => ftell( $handle ),
					'file_name'          => $file,
				);
			}
		}

		gzwrite( $this->ziphandle, "\nEBWPFILE_END:{$path}\n" );

		return gzclose( $handle );
	}

	public function close() {
		return gzclose( $this->ziphandle );
	}

	public function set_metadata( $metadata = array() ) {

		if ( ! is_resource( $this->ziphandle ) ) {
			return;
		}

		$metajson = wp_json_encode( $metadata );
		gzwrite( $this->ziphandle, "EBWPFILE_METADATA:{$metajson}\n" );
	}

	public function get_metadatas( $history_list = false ) {

		static $metadata;

		if ( ! $metadata || $history_list ) {
			if ( $this->open( 'r' ) ) {
				$metajson = ltrim( fgets( $this->ziphandle ), 'EBWPFILE_METADATA:' );
				$this->close();

				$metadata = json_decode( $metajson, true );
			}
		}

		return $metadata;
	}

	public function get_metadata( $key, $history_list = false ) {
		$metadata = $this->get_metadatas( $history_list );
		return isset( $metadata[ $key ] ) ? $metadata[ $key ] : null;
	}
}
