<?php
/**
 * Licence Rest Routes.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Controller\Rest;

use IseardMedia\Kudos\Service\LicenceService;
use WP_REST_Response;
use WP_REST_Server;

class Licence extends BaseRestController {

	protected string $rest_base = 'licence';
	private LicenceService $licence_service;

	/**
	 * Licence constructor.
	 *
	 * @param LicenceService $licence_service The licence service.
	 */
	public function __construct( LicenceService $licence_service ) {
		$this->licence_service = $licence_service;
	}

	/**
	 * Licence routes.
	 */
	public function get_routes(): array {
		return [
			'/install-addon' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'install_addon' ],
				'permission_callback' => [ $this, 'is_licence_active_and_admin' ],
			],
			'/refresh'       => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'refresh_status' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
			],
		];
	}

	/**
	 * Checks the licence with the licence server and updates the stored status.
	 */
	public function refresh_status(): WP_REST_Response {
		return new WP_REST_Response( [ 'changed' => $this->licence_service->refresh_status() ], 200 );
	}

	/**
	 * Installs and activates the premium add-on.
	 */
	public function install_addon(): WP_REST_Response {
		$licence_key = get_option( LicenceService::SETTING_KUDOS_LICENCE_KEY, '' );
		$result      = $this->licence_service->maybe_install_addon( $licence_key );

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				[
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				],
				500
			);
		}

		return new WP_REST_Response(
			[ 'message' => __( 'Add-on installed and activated successfully.', 'kudos-donations' ) ],
			200
		);
	}
}
