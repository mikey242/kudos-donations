<?php
/**
 * LicenceService tests.
 */

namespace IseardMedia\Kudos\Tests\Service;

use IseardMedia\Kudos\Service\LicenceService;
use IseardMedia\Kudos\Tests\BaseTestCase;
use IseardMedia\Kudos\ThirdParty\Psr\Log\NullLogger;
use WP_Error;

/**
 * @covers \IseardMedia\Kudos\Service\LicenceService
 */
class LicenceServiceTest extends BaseTestCase {

	/**
	 * Original $_SERVER['SERVER_NAME'], restored after each test.
	 *
	 * @var string|null
	 */
	private ?string $server_name;

	/**
	 * Requests sent to the licence server during a test.
	 *
	 * @var array<int, array{url: string, args: array}>
	 */
	private array $requests = [];

	/**
	 * Response the fake licence server gives: a JSON body, or a WP_Error.
	 *
	 * @var array|WP_Error
	 */
	private $server_response = [ 'success' => true ];

	public function set_up(): void {
		parent::set_up();
		$this->server_name = $_SERVER['SERVER_NAME'] ?? null;
		add_filter( 'pre_http_request', [ $this, 'capture_request' ], 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', [ $this, 'capture_request' ] );
		if ( null === $this->server_name ) {
			unset( $_SERVER['SERVER_NAME'] );
		} else {
			$_SERVER['SERVER_NAME'] = $this->server_name;
		}
		parent::tear_down();
	}

	/**
	 * Records the request and answers it with $server_response.
	 *
	 * @param false|array $response Short-circuit response.
	 * @param array       $args     Request arguments.
	 * @param string      $url      Request URL.
	 * @return array|WP_Error
	 */
	public function capture_request( $response, array $args, string $url ) {
		$this->requests[] = compact( 'url', 'args' );

		if ( $this->server_response instanceof WP_Error ) {
			return $this->server_response;
		}

		return [
			'headers'  => [],
			'body'     => wp_json_encode( $this->server_response ),
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
		];
	}

	public function test_site_domain_is_home_url_host(): void {
		update_option( 'home', 'https://www.example.org/blog' );

		$this->assertSame( 'www.example.org', LicenceService::get_site_domain() );
	}

	/**
	 * SERVER_NAME is empty under WP-CLI and cron, and can be "_" or an internal name behind
	 * Nginx or a proxy: it must not affect the domain sent to the licence server.
	 */
	public function test_activation_sends_home_url_host_not_server_name(): void {
		update_option( 'home', 'https://shop.example.org' );
		$_SERVER['SERVER_NAME'] = '_';

		( new LicenceService() )->handle_key_update( 'ABCD-EF01-2345-6789', '' );

		$this->assertCount( 1, $this->requests );
		$this->assertStringEndsWith( '/licences/activate', $this->requests[0]['url'] );
		$body = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertSame( 'shop.example.org', $body['domain'] );
	}

	public function test_refresh_picks_up_a_renewal(): void {
		$this->set_stored_licence( '2026-01-01' );
		$this->server_response = [
			'licence_status' => 'active',
			'expires_at'     => '2027-01-01',
		];

		$this->assertTrue( $this->service()->refresh_status() );
		$this->assertStringEndsWith( '/info', strtok( $this->requests[0]['url'], '?' ) );
		$this->assertSame(
			[
				'valid'      => true,
				'expires_at' => '2027-01-01',
			],
			get_option( LicenceService::SETTING_LICENCE_STATUS )
		);
		$this->assertTrue( LicenceService::is_active() );
	}

	public function test_refresh_stores_no_expiry_for_a_licence_that_does_not_expire(): void {
		$this->set_stored_licence( '2026-01-01' );
		$this->server_response = [
			'licence_status' => 'active',
			'expires_at'     => null,
		];

		$this->service()->refresh_status();

		$this->assertSame( '', get_option( LicenceService::SETTING_LICENCE_STATUS )['expires_at'] );
	}

	public function test_refresh_leaves_an_unchanged_licence_alone(): void {
		$this->set_stored_licence( '2030-01-01' );
		$this->server_response = [
			'licence_status' => 'active',
			'expires_at'     => '2030-01-01',
		];

		$this->assertFalse( $this->service()->refresh_status() );
	}

	/**
	 * @dataProvider revoked_statuses
	 */
	public function test_refresh_clears_a_revoked_licence( string $licence_status ): void {
		$this->set_stored_licence( '2030-01-01' );
		$this->server_response = [ 'licence_status' => $licence_status ];

		$this->assertTrue( $this->service()->refresh_status() );
		$this->assertSame( LicenceService::STATUS_NOT_SET, LicenceService::get_status() );
		$this->assertSame( 'ABCD-EF01-2345-6789', get_option( LicenceService::SETTING_KUDOS_LICENCE_KEY ) );
	}

	public function revoked_statuses(): array {
		return [
			'not_found'     => [ 'not_found' ],
			'inactive'      => [ 'inactive' ],
			'not_activated' => [ 'not_activated' ],
		];
	}

	/**
	 * @dataProvider inconclusive_responses
	 *
	 * @param array|WP_Error $server_response Licence server response.
	 */
	public function test_refresh_keeps_status_without_a_definite_answer( $server_response ): void {
		$this->set_stored_licence( '2030-01-01' );
		$this->server_response = $server_response;

		$this->assertFalse( $this->service()->refresh_status() );
		$this->assertTrue( LicenceService::is_active() );
	}

	public function inconclusive_responses(): array {
		return [
			'network error'  => [ new WP_Error( 'http_request_failed', 'timeout' ) ],
			'invalid domain' => [ [ 'licence_status' => 'invalid_domain' ] ],
			'no status'      => [ [ 'version' => '1.0.0' ] ],
		];
	}

	public function test_refresh_without_a_key_does_not_contact_the_server(): void {
		$this->assertFalse( $this->service()->refresh_status() );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Kudos Donations Plus shows these when it can't be updated, so each status needs its own
	 * explanation, and none may talk only about installing.
	 */
	public function test_status_messages_explain_each_status(): void {
		$this->set_stored_licence( '2030-01-01' );
		$statuses = [ 'not_found', 'inactive', 'expired', 'not_activated', 'invalid_domain' ];
		$messages = array_map( [ LicenceService::class, 'get_licence_status_message' ], $statuses );

		$this->assertCount( 5, array_unique( $messages ), 'invalid_domain gets the general message.' );
		$this->assertStringContainsString( 'install or update', LicenceService::get_licence_status_message( 'expired' ) );
		$this->assertStringContainsString( 'not activated for this site', LicenceService::get_licence_status_message( 'not_activated' ) );
	}

	/**
	 * The licence server sends no status when the site sent no key.
	 */
	public function test_status_message_without_a_key_asks_for_one(): void {
		$this->assertStringContainsString( 'No licence key is set', LicenceService::get_licence_status_message( '' ) );

		$this->set_stored_licence( '2030-01-01' );
		$this->assertStringContainsString( 'did not provide a download', LicenceService::get_licence_status_message( '' ) );
	}

	private function service(): LicenceService {
		$service = new LicenceService();
		$service->setLogger( new NullLogger() );
		return $service;
	}

	/**
	 * Stores a key and a valid status directly, without the activation request.
	 */
	private function set_stored_licence( string $expires_at ): void {
		remove_all_filters( 'pre_update_option_' . LicenceService::SETTING_KUDOS_LICENCE_KEY );
		update_option( LicenceService::SETTING_KUDOS_LICENCE_KEY, 'ABCD-EF01-2345-6789' );
		update_option(
			LicenceService::SETTING_LICENCE_STATUS,
			[
				'valid'      => true,
				'expires_at' => $expires_at,
			]
		);
	}
}
