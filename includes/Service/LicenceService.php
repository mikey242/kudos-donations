<?php
/**
 * Plugin Update Service.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Service;

use IseardMedia\Kudos\Container\AbstractRegistrable;
use IseardMedia\Kudos\Container\HasSettingsInterface;
use IseardMedia\Kudos\Container\PluginUninstallAware;
use IseardMedia\Kudos\Enum\FieldType;
use IseardMedia\Kudos\Helper\Localization;
use stdClass;
use WP_Error;

class LicenceService extends AbstractRegistrable implements HasSettingsInterface, PluginUninstallAware {

	public const SETTING_KUDOS_LICENCE_KEY = '_kudos_licence_key';
	public const SETTING_LICENCE_STATUS    = '_kudos_licence_status';
	public const STATUS_ACTIVE             = 'active';
	public const STATUS_EXPIRED            = 'expired';
	public const STATUS_NOT_SET            = 'not-set';
	public const CRON_HOOK                 = 'kudos_refresh_licence_status';
	private const REVOKED_STATUSES         = [ 'not_found', 'inactive', 'not_activated' ];

	private string $base_domain;
	private string $base_path;
	private string $base_url;

	/**
	 * Plugin licence constructor. Sets licence server URL based on presence of ENV_VAR.
	 */
	public function __construct() {
		$this->base_domain = $_ENV['KUDOS_API_SERVER_URL'] ?? 'https://kudosdonations.com';
		$this->base_path   = '/wp-json/kudos-licence/v1';
		$this->base_url    = $this->base_domain . $this->base_path;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		Localization::add_global( 'isAddonInstalled', apply_filters( 'kudos_is_addon_installed', false ) );
		add_filter( 'pre_update_option_' . self::SETTING_KUDOS_LICENCE_KEY, [ $this, 'handle_key_update' ], 10, 2 );
		add_action(
			self::CRON_HOOK,
			function (): void {
				$this->refresh_status();
			}
		);

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Updates the stored licence status from the licence server, so renewals, expiry
	 * changes and revocations made on the server reach the site.
	 *
	 * @return bool True if the stored status changed.
	 */
	public function refresh_status(): bool {
		$licence_key = (string) get_option( self::SETTING_KUDOS_LICENCE_KEY, '' );
		if ( '' === $licence_key ) {
			return false;
		}

		$remote = $this->fetch_info( $licence_key );
		if ( null === $remote ) {
			return false;
		}

		$licence_status = (string) ( $remote->licence_status ?? '' );
		$stored         = (array) get_option( self::SETTING_LICENCE_STATUS, [] );

		if ( \in_array( $licence_status, self::REVOKED_STATUSES, true ) ) {
			$new = [];
		} elseif ( \in_array( $licence_status, [ 'active', 'expired' ], true ) ) {
			$new = [
				'valid'      => true,
				// Null means the licence doesn't expire.
				'expires_at' => (string) ( $remote->expires_at ?? '' ),
			];
		} else {
			$this->logger->warning( 'Licence status check gave no usable answer.', [ 'licence_status' => $licence_status ] );
			return false;
		}

		if ( $new === $stored ) {
			return false;
		}

		update_option( self::SETTING_LICENCE_STATUS, $new );
		$this->logger->info(
			'Licence status updated from the licence server.',
			[
				'licence_status' => $licence_status,
				'expires_at'     => $new['expires_at'] ?? '',
			]
		);

		return true;
	}

	/**
	 * Validates the licence key before saving. Rejects the new value if invalid.
	 *
	 * Hooked into pre_update_option so an invalid key is never persisted.
	 *
	 * @param string $new_value New licence key value.
	 * @param string $old_value Previous licence key value.
	 * @return string The value to save.
	 */
	public function handle_key_update( string $new_value, string $old_value ): string {
		if ( empty( $new_value ) ) {
			if ( ! empty( $old_value ) ) {
				$this->deactivate_licence( $old_value );
			}
			update_option( self::SETTING_LICENCE_STATUS, [] );
			return $new_value;
		}

		$response = $this->activate_licence( $new_value );
		$valid    = $response && isset( $response->success ) && $response->success;

		if ( ! $valid ) {
			return $old_value;
		}

		update_option(
			self::SETTING_LICENCE_STATUS,
			[
				'valid'      => true,
				'expires_at' => $response->expires_at ?? '',
			]
		);

		/**
		 * Fires after a licence key has been successfully activated.
		 *
		 * @param string $licence_key The activated licence key.
		 */
		do_action( 'kudos_licence_activated', $new_value );

		return $new_value;
	}

	/**
	 * Attempts to install the premium add-on if it is not already present.
	 *
	 * Fetches plugin info from the licence server and, if a download URL is
	 * returned and the add-on is not yet installed, uses WP_Upgrader to install
	 * and activate it.
	 *
	 * @param string $licence_key The active licence key.
	 * @return true|WP_Error True when the add-on is installed and active, or an error saying why not.
	 */
	public function maybe_install_addon( string $licence_key ) {
		$this->logger->info( 'Licence valid, attempting to install add-on' );
		$remote = $this->fetch_info( $licence_key );

		if ( null === $remote ) {
			return new WP_Error( 'kudos_addon_info', __( 'Could not reach the licence server. Please try again later.', 'kudos-donations' ) );
		}

		if ( empty( $remote->download_url ) || empty( $remote->slug ) ) {
			$licence_status = (string) ( $remote->licence_status ?? '' );
			$this->logger->error(
				'The licence server returned no download for the add-on.',
				[
					'licence_status' => $licence_status,
					'remote'         => $remote,
				]
			);
			return new WP_Error( 'kudos_addon_no_download', self::get_licence_status_message( $licence_status ) );
		}

		$plugin_file = $remote->slug . '/' . $remote->slug . '.php';

		if ( is_plugin_active( $plugin_file ) ) {
			$this->logger->info( 'Add-on already active.', [ 'plugin_file' => $plugin_file ] );
			return true;
		}

		if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			activate_plugin( $plugin_file );
			$this->logger->info( 'Add-on installed but inactive, activating.', [ 'plugin_file' => $plugin_file ] );
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $remote->download_url );

		if ( true === $result ) {
			$this->logger->info( 'Add-on successfully downloaded', [ 'plugin_file' => $plugin_file ] );
			activate_plugin( $plugin_file );
			return true;
		}

		$this->logger->error(
			'Something went wrong downloading the add-on',
			[
				'result'      => $result,
				'skin_errors' => $skin->get_errors()->get_error_messages(),
				'plugin_file' => $plugin_file,
			]
		);
		return new WP_Error( 'kudos_addon_install', __( 'Failed to install add-on. Please check the logs for details.', 'kudos-donations' ) );
	}

	/**
	 * Fetches /info from the licence server for this site. Failures are logged.
	 *
	 * @param string $licence_key The licence key.
	 * @return stdClass|null The decoded response, or null on failure.
	 */
	private function fetch_info( string $licence_key ): ?stdClass {
		$url = add_query_arg(
			[
				'licence_key' => $licence_key,
				'domain'      => self::get_site_domain(),
			],
			rtrim( $this->base_url, '/' ) . '/info'
		);

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 10,
				'headers' => [ 'Accept' => 'application/json' ],
			]
		);

		$remote = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ) );

		if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! $remote instanceof stdClass ) {
			$this->logger->error( 'Error fetching info from the licence server.', [ 'response' => $response ] );
			return null;
		}

		return $remote;
	}

	/**
	 * Explains why the licence server gave no download link, from the licence status it returned.
	 * Kudos Donations Plus also uses this when it can't be updated.
	 *
	 * @param string $licence_status The licence_status from the server's /info response; empty
	 *                               when the site sent no licence key.
	 */
	public static function get_licence_status_message( string $licence_status ): string {
		if ( '' === $licence_status && '' === (string) get_option( self::SETTING_KUDOS_LICENCE_KEY, '' ) ) {
			return __( 'No licence key is set. Please enter your licence key in the Kudos Donations settings.', 'kudos-donations' );
		}

		switch ( $licence_status ) {
			case 'not_found':
				return __( 'Your licence key was not recognised by the licence server. Please check the key, or contact support.', 'kudos-donations' );
			case 'inactive':
				return __( 'Your licence is no longer active. Please contact support.', 'kudos-donations' );
			case 'expired':
				return __( 'Your licence has expired. Please renew it to install or update the add-on.', 'kudos-donations' );
			case 'not_activated':
				return __( 'Your licence is not activated for this site. Please save your licence key again to activate it.', 'kudos-donations' );
			default:
				return __( 'The licence server did not provide a download for the add-on. Please check the logs for details.', 'kudos-donations' );
		}
	}

	/**
	 * Activates the licence key against the update server.
	 *
	 * @param string $licence_key The licence key to activate.
	 * @return stdClass|false Decoded response object on success, false on failure.
	 */
	private function activate_licence( string $licence_key ) {
		$url = rtrim( $this->base_url, '/' ) . '/licences/activate';

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 10,
				'headers' => [
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				],
				'body'    => wp_json_encode(
					[
						'licence_key' => $licence_key,
						'domain'      => self::get_site_domain(),
					]
				),
			]
		);

		if ( is_wp_error( $response ) || empty( wp_remote_retrieve_body( $response ) ) ) {
			return false;
		}

		return json_decode( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Deactivates the licence key against the update server.
	 *
	 * @param string $licence_key The licence key to deactivate.
	 * @return void True if the server accepted the deactivation, false otherwise.
	 */
	private function deactivate_licence( string $licence_key ): void {
		$url = rtrim( $this->base_url, '/' ) . '/licences/deactivate';

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 10,
				'headers' => [
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				],
				'body'    => wp_json_encode(
					[
						'licence_key' => $licence_key,
						'domain'      => self::get_site_domain(),
					]
				),
			]
		);

		! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response );
	}

	/**
	 * The site's domain as sent to the licence server: the host of home_url().
	 *
	 * Unlike $_SERVER['SERVER_NAME'], this is the same in web requests, cron and WP-CLI,
	 * and does not depend on the web server's configuration. The licence server
	 * normalises it further (lowercase, without "www.").
	 *
	 * Also used by Kudos Donations Plus for its update checks.
	 */
	public static function get_site_domain(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Returns the licence status: active, expired, or not-set.
	 */
	public static function get_status(): string {
		$status = get_option( self::SETTING_LICENCE_STATUS, [] );
		if ( empty( $status['valid'] ) ) {
			return self::STATUS_NOT_SET;
		}
		if ( ! empty( $status['expires_at'] ) && strtotime( $status['expires_at'] ) <= time() ) {
			return self::STATUS_EXPIRED;
		}
		return self::STATUS_ACTIVE;
	}

	/**
	 * Returns true if the licence is active.
	 */
	public static function is_active(): bool {
		return self::STATUS_ACTIVE === self::get_status();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_plugin_uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_settings(): array {
		return [
			self::SETTING_KUDOS_LICENCE_KEY => [
				'type'              => FieldType::STRING,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
			],
			self::SETTING_LICENCE_STATUS    => [
				'type'         => FieldType::OBJECT,
				'show_in_rest' => [
					'schema' => [
						'properties' => [
							'valid'      => [ 'type' => FieldType::BOOLEAN ],
							'expires_at' => [ 'type' => FieldType::STRING ],
						],
					],
				],
				'default'      => [],
			],
		];
	}
}
