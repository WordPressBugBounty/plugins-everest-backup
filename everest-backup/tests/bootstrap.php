<?php
/**
 * Test Bootstrap & WordPress Mock Environment for Everest Backup
 *
 * @package Everest_Backup\Tests
 */

// Define test environment flag.
define( 'EVEREST_BACKUP_TEST_ENV', true );

// Define WordPress core constants if not already defined.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/wordpress/' );
}
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
}
if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
	define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
}
if ( ! defined( 'WP_LANG_DIR' ) ) {
	define( 'WP_LANG_DIR', WP_CONTENT_DIR . '/languages' );
}
if ( ! defined( 'WP_TEMP_DIR' ) ) {
	define( 'WP_TEMP_DIR', sys_get_temp_dir() . '/wp-temp/' );
}
if ( ! defined( 'WP_CONTENT_URL' ) ) {
	define( 'WP_CONTENT_URL', 'http://example.com/wp-content' );
}
if ( ! defined( 'WP_PLUGIN_URL' ) ) {
	define( 'WP_PLUGIN_URL', 'http://example.com/wp-content/plugins' );
}
if ( ! defined( 'WPINC' ) ) {
	define( 'WPINC', 'wp-includes' );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 604800 );
}
if ( ! defined( 'MONTH_IN_SECONDS' ) ) {
	define( 'MONTH_IN_SECONDS', 2592000 );
}
if ( ! defined( 'YEAR_IN_SECONDS' ) ) {
	define( 'YEAR_IN_SECONDS', 31536000 );
}

if ( ! defined( 'KB_IN_BYTES' ) ) {
	define( 'KB_IN_BYTES', 1024 );
}
if ( ! defined( 'MB_IN_BYTES' ) ) {
	define( 'MB_IN_BYTES', 1024 * KB_IN_BYTES );
}
if ( ! defined( 'GB_IN_BYTES' ) ) {
	define( 'GB_IN_BYTES', 1024 * MB_IN_BYTES );
}
if ( ! defined( 'TB_IN_BYTES' ) ) {
	define( 'TB_IN_BYTES', 1024 * GB_IN_BYTES );
}

if ( ! defined( 'FS_METHOD' ) ) {
	define( 'FS_METHOD', 'direct' );
}
if ( ! defined( 'FS_CHMOD_DIR' ) ) {
	define( 'FS_CHMOD_DIR', 0755 );
}
if ( ! defined( 'FS_CHMOD_FILE' ) ) {
	define( 'FS_CHMOD_FILE', 0644 );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! defined( 'EVEREST_BACKUP_FILE' ) ) {
	define( 'EVEREST_BACKUP_FILE', dirname( __DIR__ ) . '/everest-backup.php' );
}
if ( ! defined( 'EVEREST_BACKUP_PATH' ) ) {
	define( 'EVEREST_BACKUP_PATH', rtrim( dirname( __DIR__ ), '/\\' ) . '/' );
}

// Global in-memory storage for test mocks.
global $mock_wp_options, $mock_wp_transients, $mock_wp_actions, $mock_wp_filters, $mock_current_user, $mock_wp_die_handler;
$mock_wp_options      = array();
$mock_wp_transients   = array();
$mock_wp_actions      = array();
$mock_wp_filters      = array();
$mock_current_user    = array(
	'id'           => 1,
	'roles'        => array( 'administrator' ),
	'capabilities' => array( 'manage_options' => true ),
);
$mock_wp_die_handler = null;

// Mock WordPress functions.
if ( ! function_exists( 'set_url_scheme' ) ) {
	function set_url_scheme( $url, $scheme = null ) {
		if ( ! $scheme ) {
			$scheme = 'https';
		}
		return preg_replace( '#^https?://#', $scheme . '://', $url );
	}
}

if ( ! function_exists( 'get_file_data' ) ) {
	function get_file_data( $file, $headers = array() ) {
		$data = array();
		$content = file_exists( $file ) ? file_get_contents( $file, false, null, 0, 8192 ) : '';
		foreach ( $headers as $field => $regex ) {
			if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $regex, '/' ) . ':(.*)$/mi', $content, $match ) ) {
				$data[ $field ] = trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
			} else {
				$data[ $field ] = '';
			}
		}
		return $data;
	}
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( $file ) {
		return trailingslashit( dirname( $file ) );
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( $file ) {
		return 'http://example.com/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
	}
}

if ( ! function_exists( 'plugin_basename' ) ) {
	function plugin_basename( $file ) {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}
}

if ( ! function_exists( 'plugins_url' ) ) {
	function plugins_url( $path = '', $plugin = '' ) {
		return 'http://example.com/wp-content/plugins/' . ltrim( $path, '/' );
	}
}
if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $path ) {
		$path = str_replace( '\\', '/', (string) $path );
		$path = preg_replace( '|(?<=.)/+|', '/', $path );
		if ( ':' === substr( $path, 1, 1 ) ) {
			$path = ucfirst( $path );
		}
		return $path;
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $string ) {
		return rtrim( $string, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $string ) {
		return rtrim( $string, '/\\' );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) {
		return abs( intval( $maybeint ) );
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		if ( is_object( $args ) ) {
			$r = get_object_vars( $args );
		} elseif ( is_array( $args ) ) {
			$r = &$args;
		} else {
			parse_str( (string) $args, $r );
		}
		if ( is_array( $defaults ) && $defaults ) {
			return array_merge( $defaults, $r );
		}
		return $r;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( $text );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( '_e' ) ) {
	function _e( $text, $domain = 'default' ) {
		echo $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = 'default' ) {
		return 1 === $number ? $single : $plural;
	}
}

if ( ! function_exists( '_x' ) ) {
	function _x( $text, $context, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		global $mock_wp_actions;
		$mock_wp_actions[ $tag ][] = array(
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
		return true;
	}
}

if ( ! function_exists( 'register_activation_hook' ) ) {
	function register_activation_hook( $file, $callback ) {
		return true;
	}
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
	function register_deactivation_hook( $file, $callback ) {
		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $tag, ...$args ) {
		global $mock_wp_actions;
		if ( isset( $mock_wp_actions[ $tag ] ) ) {
			foreach ( $mock_wp_actions[ $tag ] as $action ) {
				call_user_func_array( $action['callback'], $args );
			}
		}
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		global $mock_wp_filters;
		$mock_wp_filters[ $tag ][] = array(
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value, ...$args ) {
		global $mock_wp_filters;
		if ( isset( $mock_wp_filters[ $tag ] ) ) {
			foreach ( $mock_wp_filters[ $tag ] as $filter ) {
				$all_args = array_merge( array( $value ), $args );
				$value    = call_user_func_array( $filter['callback'], $all_args );
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default = false ) {
		global $mock_wp_options;
		return array_key_exists( $option, $mock_wp_options ) ? $mock_wp_options[ $option ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $option, $value, $autoload = null ) {
		global $mock_wp_options;
		$mock_wp_options[ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $option ) {
		global $mock_wp_options;
		unset( $mock_wp_options[ $option ] );
		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $transient ) {
		global $mock_wp_transients;
		return array_key_exists( $transient, $mock_wp_transients ) ? $mock_wp_transients[ $transient ] : false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $transient, $value, $expiration = 0 ) {
		global $mock_wp_transients;
		$mock_wp_transients[ $transient ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $transient ) {
		global $mock_wp_transients;
		unset( $mock_wp_transients[ $transient ] );
		return true;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		global $mock_current_user;
		if ( empty( $mock_current_user ) || empty( $mock_current_user['capabilities'] ) ) {
			return false;
		}
		return ! empty( $mock_current_user['capabilities'][ $capability ] );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		global $mock_current_user;
		return $mock_current_user['id'] ?? 0;
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user() {
		global $mock_current_user;
		$user     = new \stdClass();
		$user->ID = $mock_current_user['id'] ?? 0;
		return $user;
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		global $mock_current_user;
		return ! empty( $mock_current_user ) && ! empty( $mock_current_user['id'] );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		protected $code;
		protected $message;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_message( $code = '' ) {
			return $this->message;
		}
		public function get_error_code() {
			return $this->code;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof \WP_Error;
	}
}

if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action = -1, $query_arg = false, $die = true ) {
		global $mock_nonce_valid;
		if ( false === $mock_nonce_valid ) {
			if ( $die ) {
				wp_die( '-1', 403 );
			}
			return false;
		}
		return 1;
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) {
		return substr( md5( 'nonce_' . $action ), 0, 10 );
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return $nonce === wp_create_nonce( $action );
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $status_code = 500, $args = array() ) {
		global $mock_wp_die_handler;
		if ( is_callable( $mock_wp_die_handler ) ) {
			return call_user_func( $mock_wp_die_handler, $message, $status_code, $args );
		}
		throw new \RuntimeException( "wp_die: $message", (int) $status_code );
	}
}

if ( ! function_exists( 'wp_send_json' ) ) {
	function wp_send_json( $response, $status_code = null, $flags = 0 ) {
		throw new \RuntimeException( 'wp_send_json: ' . wp_json_encode( $response ), $status_code ? (int) $status_code : 200 );
	}
}

if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null, $status_code = null, $flags = 0 ) {
		$response = array( 'success' => true );
		if ( isset( $data ) ) {
			$response['data'] = $data;
		}
		throw new \RuntimeException( 'wp_send_json_success: ' . wp_json_encode( $response ), $status_code ? (int) $status_code : 200 );
	}
}

if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null, $status_code = null, $flags = 0 ) {
		$response = array( 'success' => false );
		if ( isset( $data ) ) {
			$response['data'] = $data;
		}
		throw new \RuntimeException( 'wp_send_json_error: ' . wp_json_encode( $response ), $status_code ? (int) $status_code : 400 );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return false;
	}
}

if ( ! function_exists( 'is_plugin_active' ) ) {
	function is_plugin_active( $plugin ) {
		$active = get_option( 'active_plugins', array() );
		return in_array( $plugin, (array) $active, true );
	}
}

if ( ! function_exists( 'activate_plugin' ) ) {
	function activate_plugin( $plugin ) {
		$active = (array) get_option( 'active_plugins', array() );
		if ( ! in_array( $plugin, $active, true ) ) {
			$active[] = $plugin;
			sort( $active );
			update_option( 'active_plugins', $active );
		}
		return null;
	}
}

if ( ! function_exists( 'activate_plugins' ) ) {
	function activate_plugins( $plugins ) {
		foreach ( (array) $plugins as $plugin ) {
			activate_plugin( $plugin );
		}
	}
}

if ( ! function_exists( 'switch_theme' ) ) {
	function switch_theme( $stylesheet ) {
		update_option( 'template', $stylesheet );
		update_option( 'stylesheet', $stylesheet );
	}
}

if ( ! function_exists( 'wp_clean_themes_cache' ) ) {
	function wp_clean_themes_cache() {}
}

if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
	function wp_clean_plugins_cache() {}
}

if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	function flush_rewrite_rules() {
		update_option( 'rewrite_rules_flushed', time() );
	}
}

if ( ! function_exists( 'set_theme_mod' ) ) {
	function set_theme_mod( $name, $value ) {
		$theme_mods = get_option( 'theme_mods', array() );
		$theme_mods[ $name ] = $value;
		update_option( 'theme_mods', $theme_mods );
	}
}

if ( ! function_exists( 'wp_clear_auth_cookie' ) ) {
	function wp_clear_auth_cookie() {
		global $mock_auth_cookie_cleared;
		$mock_auth_cookie_cleared = true;
	}
}

if ( ! function_exists( 'maybe_serialize' ) ) {
	function maybe_serialize( $data ) {
		if ( is_array( $data ) || is_object( $data ) ) {
			return serialize( $data );
		}
		return $data;
	}
}

if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $data ) {
		return is_string( $data ) ? @unserialize( $data ) : $data;
	}
}

if ( ! function_exists( 'wp_http_validate_url' ) ) {
	function wp_http_validate_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) < 9 ) {
			return false;
		}
		$parsed_url = @parse_url( $url );
		if ( ! $parsed_url || empty( $parsed_url['host'] ) || empty( $parsed_url['scheme'] ) ) {
			return false;
		}
		if ( ! in_array( strtolower( $parsed_url['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		$host = trim( strtolower( $parsed_url['host'] ), '[]' );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1', '169.254.169.254', 'metadata.google.internal' ), true ) ) {
			return false;
		}
		return $url;
	}
}

if ( ! function_exists( '__return_true' ) ) {
	function __return_true() {
		return true;
	}
}

if ( ! function_exists( '__return_false' ) ) {
	function __return_false() {
		return false;
	}
}

if ( ! function_exists( '__return_empty_array' ) ) {
	function __return_empty_array() {
		return array();
	}
}

if ( ! function_exists( 'wp_upload_dir' ) ) {
	function wp_upload_dir() {
		$dir = WP_CONTENT_DIR . '/uploads';
		return array(
			'path'    => $dir,
			'url'     => 'http://example.com/wp-content/uploads',
			'subdir'  => '',
			'basedir' => $dir,
			'baseurl' => 'http://example.com/wp-content/uploads',
			'error'   => false,
		);
	}
}

if ( ! function_exists( 'get_temp_dir' ) ) {
	function get_temp_dir() {
		return rtrim( sys_get_temp_dir(), '/\\' ) . '/';
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return is_scalar( $str ) ? trim( strip_tags( (string) $str ) ) : '';
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $target ) {
		$target = str_replace( '//', '/', $target );
		if ( file_exists( $target ) ) {
			return is_dir( $target );
		}
		return @mkdir( $target, 0755, true );
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null, $timezone = null ) {
		if ( null === $timestamp ) {
			$timestamp = time();
		}
		return date( $format, $timestamp );
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $file ) {
		return file_exists( $file ) ? @unlink( $file ) : false;
	}
}

if ( ! defined( 'EVEREST_BACKUP_CORE_DIR_PATH' ) ) {
	define( 'EVEREST_BACKUP_CORE_DIR_PATH', wp_normalize_path( EVEREST_BACKUP_PATH . 'inc/core/' ) );
}

// Mock WordPress filesystem.
class Mock_WP_Filesystem {
	public function is_dir( $path ) {
		return is_dir( $path );
	}
	public function is_file( $path ) {
		return is_file( $path );
	}
	public function exists( $path ) {
		return file_exists( $path );
	}
	public function mkdir( $path, $chmod = 0755, $chown = false, $chgrp = false ) {
		return is_dir( $path ) || @mkdir( $path, $chmod, true );
	}
	public function get_contents( $file ) {
		return file_exists( $file ) ? file_get_contents( $file ) : false;
	}
	public function put_contents( $file, $contents, $mode = false ) {
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0755, true );
		}
		return (bool) file_put_contents( $file, $contents );
	}
	public function delete( $file, $recursive = false, $type = false ) {
		if ( empty( $file ) ) {
			return false;
		}
		if ( is_dir( $file ) && $recursive ) {
			$files = array_diff( scandir( $file ), array( '.', '..' ) );
			foreach ( $files as $sub_file ) {
				$this->delete( "$file/$sub_file", true );
			}
			return @rmdir( $file );
		}
		return file_exists( $file ) ? @unlink( $file ) : false;
	}
	public function chmod( $file, $mode = false, $recursive = false ) {
		return true;
	}
}

global $wp_filesystem;
$wp_filesystem = new Mock_WP_Filesystem();

if ( ! function_exists( 'WP_Filesystem' ) ) {
	function WP_Filesystem() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			$wp_filesystem = new Mock_WP_Filesystem();
		}
		return true;
	}
}

// Setup base test directory in /tmp
$test_tmp_dir = sys_get_temp_dir() . '/everest_backup_tests_' . getmypid();
if ( ! is_dir( $test_tmp_dir ) ) {
	@mkdir( $test_tmp_dir, 0777, true );
}

// Load Everest Backup constants.
require_once dirname( __DIR__ ) . '/inc/constants.php';

// Autoload classes under Everest_Backup\ namespace.
spl_autoload_register(
	function ( $class ) {
		$prefix = 'Everest_Backup\\';
		$base_dir = dirname( __DIR__ ) . '/inc/';

		$len = strlen( $prefix );
		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class, $len );
		$parts          = explode( '\\', $relative_class );
		$class_name     = array_pop( $parts );

		$filename = 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		$sub_path = '';

		if ( ! empty( $parts ) ) {
			$sub_path = strtolower( implode( '/', $parts ) ) . '/';
		}

		$file = $base_dir . $sub_path . $filename;
		if ( file_exists( $file ) ) {
			require_once $file;
			return;
		}

		// Check traits directory.
		$trait_file = $base_dir . 'traits/trait-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( file_exists( $trait_file ) ) {
			require_once $trait_file;
			return;
		}

		// Check classes directory.
		$class_file = $base_dir . 'classes/' . $filename;
		if ( file_exists( $class_file ) ) {
			require_once $class_file;
			return;
		}

		// Check core directory.
		$core_file = $base_dir . 'core/' . $filename;
		if ( file_exists( $core_file ) ) {
			require_once $core_file;
			return;
		}
	}
);

// Load helper functions.
require_once dirname( __DIR__ ) . '/inc/functions.php';

// Require shutdown stub for testing shutdown callbacks.
require_once __DIR__ . '/shutdown-stub.php';

// Require TestCase base class.
require_once __DIR__ . '/TestCase.php';
