<?php
/**
 * Controller class for schedule backup.
 *
 * @package Everest_Backup
 */

namespace Everest_Backup\Core\Controllers\V1;

use Everest_Backup\Core\Controllers\Base;
use Everest_Backup\Core\Export;
use Everest_Backup\Logs;

/**
 * Exit if accessed directly.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule backup controller.
 */
class Schedule_Backup_Controller extends Base {

	/**
	 * Option name storing the server-side loopback secret.
	 */
	const LOOPBACK_TOKEN_OPTION = 'everest_backup_schedule_loopback_token';

	/**
	 * HTTP header name used to pass the loopback secret.
	 */
	const LOOPBACK_HEADER = 'X-Everest-Backup-Loopback-Token';

	/**
	 * Generate and persist a random server-side loopback token.
	 *
	 * @return string
	 */
	public function generate_loopback_token() {
		$token = bin2hex( random_bytes( 32 ) );
		update_option( self::LOOPBACK_TOKEN_OPTION, $token, false );
		return $token;
	}

	/**
	 * Clear the persisted server-side loopback token.
	 *
	 * @return void
	 */
	public function clear_loopback_token() {
		delete_option( self::LOOPBACK_TOKEN_OPTION );
	}

	/**
	 * Verify a server-side loopback token from the REST request header.
	 *
	 * @param object $request Request.
	 * @return bool
	 */
	public function verify_loopback_token( $request ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_header' ) ) {
			return false;
		}

		$provided = (string) $request->get_header( self::LOOPBACK_HEADER );
		$stored   = (string) get_option( self::LOOPBACK_TOKEN_OPTION, '' );

		if ( '' === $provided || '' === $stored ) {
			return false;
		}

		return hash_equals( $stored, $provided );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes() {
		$this->register_rest_route(
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'stepper' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $request Request.
	 */
	public function create_item_permissions_check( $request ) {
		if ( $this->verify_loopback_token( $request ) ) {
			return true;
		}

		return everest_backup_current_user_can_manage()
			&& (bool) wp_verify_nonce(
				sanitize_text_field( wp_unslash( (string) $request->get_param( 'everest_backup_ajax_nonce' ) ) ),
				'everest_backup_ajax_nonce'
			);
	}

	/**
	 * Step function for backup create.
	 */
	public function stepper() {

		if ( class_exists( '\LiteSpeed\Purge' ) ) {
			do_action(
				'litespeed_control_set_nocache',
				'Running schedule backup.'
			);
		}

		$params = json_decode( @file_get_contents( EVEREST_BACKUP_PROC_STAT_PATH ), true ); // @phpcs:ignore

		if ( ! is_array( $params ) ) {
			$params = array();
		}

		if ( ( isset( $params['status'] ) && in_array( $params['status'], array( 'done', 'error' ), true ) )
			|| ( isset( $params['task'] ) && 'cloud' === $params['task'] ) ) {
			$this->clear_loopback_token();
			return;
		}

		unset( $params['everest_backup_ajax_nonce'] );

		$loopback_token = $this->generate_loopback_token();

		wp_remote_post(
			rest_url( '/everest-backup/v1/schedule-backup' ),
			array(
				'body'      => $params,
				'timeout'   => 2,
				'blocking'  => false,
				'sslverify' => false,
				'headers'   => array(
					'Connection'          => 'close',
					self::LOOPBACK_HEADER => $loopback_token,
				),
			)
		);

		wp_send_json(
			array(
				't' => microtime( true ) . wp_rand( 1000000000, 9999999999 ),
			)
		);

		die;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $request Request.
	 */
	public function create_item( $request ) {

		$params = $request->get_params();

		if ( isset( $params['task'] ) && 'cloud' === $params['task'] ) {
			$this->clear_loopback_token();
			return;
		}

		add_filter( 'everest_backup_disable_send_json', '__return_true' );

		Export::init( $params );

		$procstat = Logs::get_proc_stat();
		if ( ( isset( $procstat['status'] ) && in_array( $procstat['status'], array( 'done', 'error' ), true ) )
			|| ( isset( $procstat['task'] ) && 'cloud' === $procstat['task'] ) ) {
			$this->clear_loopback_token();
			die;
		}

		$loopback_token = $this->generate_loopback_token();

		wp_remote_get(
			rest_url( '/everest-backup/v1/schedule-backup' ),
			array(
				'headers' => array(
					self::LOOPBACK_HEADER => $loopback_token,
				),
			)
		);

		die;
	}
}
