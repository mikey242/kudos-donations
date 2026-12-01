<?php
/**
 * VendorCustomerSyncService tests.
 */

namespace IseardMedia\Kudos\Tests\Service;

use IseardMedia\Kudos\Domain\Entity\DonorEntity;
use IseardMedia\Kudos\Domain\Repository\DonorRepository;
use IseardMedia\Kudos\Provider\PaymentProvider\MolliePaymentProvider;
use IseardMedia\Kudos\Provider\PaymentProvider\PaymentProviderFactory;
use IseardMedia\Kudos\Service\VendorCustomerSyncService;
use IseardMedia\Kudos\Tests\BaseTestCase;

/**
 * @covers \IseardMedia\Kudos\Service\VendorCustomerSyncService
 */
class VendorCustomerSyncServiceTest extends BaseTestCase {

	private DonorRepository $donors;

	public function set_up(): void {
		parent::set_up();
		$this->donors = $this->get_from_container( DonorRepository::class );
	}

	public function tear_down(): void {
		wp_unschedule_hook( VendorCustomerSyncService::SYNC_ACTION );
		parent::tear_down();
	}

	/**
	 * Inserts a donor and loads it back, so every field is set as on a real donor.
	 */
	private function create_donor( array $data = [] ): DonorEntity {
		$defaults = [
			'email'              => 'old@example.com',
			'name'               => 'Jane Doe',
			'mode'               => 'test',
			'vendor'             => 'mollie',
			'vendor_customer_id' => 'cst_abc123',
		];

		return $this->donors->get( $this->donors->insert( new DonorEntity( array_merge( $defaults, $data ) ) ) );
	}

	/**
	 * The service with a factory returning the given provider, so no real API is called.
	 */
	private function service_with_provider( ?MolliePaymentProvider $provider ): VendorCustomerSyncService {
		$factory = $this->createMock( PaymentProviderFactory::class );
		$factory->method( 'get_provider' )->with( 'mollie' )->willReturn( $provider );

		return new VendorCustomerSyncService( $this->donors, $factory );
	}

	private function schedule( DonorEntity $original, array $changes ): void {
		$updated = clone $original;
		foreach ( $changes as $key => $value ) {
			$updated->$key = $value;
		}

		$this->service_with_provider( null )->schedule_sync( $updated, $original );
	}

	private function is_scheduled( DonorEntity $donor ): bool {
		return false !== wp_next_scheduled( VendorCustomerSyncService::SYNC_ACTION, [ $donor->id ] );
	}

	public function test_email_change_schedules_sync(): void {
		$donor = $this->create_donor();

		$this->schedule( $donor, [ 'email' => 'new@example.com' ] );

		$this->assertTrue( $this->is_scheduled( $donor ) );
	}

	public function test_name_change_schedules_sync(): void {
		$donor = $this->create_donor();

		$this->schedule( $donor, [ 'name' => 'Jane Smith' ] );

		$this->assertTrue( $this->is_scheduled( $donor ) );
	}

	public function test_unrelated_change_does_not_schedule_sync(): void {
		$donor = $this->create_donor();

		$this->schedule( $donor, [ 'city' => 'Amsterdam' ] );

		$this->assertFalse( $this->is_scheduled( $donor ) );
	}

	public function test_donor_without_customer_id_does_not_schedule_sync(): void {
		$donor = $this->create_donor( [ 'vendor_customer_id' => null ] );

		$this->schedule( $donor, [ 'email' => 'new@example.com' ] );

		$this->assertFalse( $this->is_scheduled( $donor ) );
	}

	public function test_sync_sends_current_donor_to_its_vendor(): void {
		$donor = $this->create_donor( [ 'email' => 'current@example.com' ] );

		$provider = $this->createMock( MolliePaymentProvider::class );
		$provider->expects( $this->once() )
			->method( 'update_customer' )
			->with( $this->callback( fn( DonorEntity $sent ) => 'current@example.com' === $sent->email && 'cst_abc123' === $sent->vendor_customer_id ) )
			->willReturn( true );

		$this->service_with_provider( $provider )->sync_customer( $donor->id );
	}

	public function test_sync_skips_missing_donor(): void {
		$factory = $this->createMock( PaymentProviderFactory::class );
		$factory->expects( $this->never() )->method( 'get_provider' );

		( new VendorCustomerSyncService( $this->donors, $factory ) )->sync_customer( 999999 );
	}

	public function test_registers_hooks(): void {
		$service = $this->service_with_provider( null );
		$service->register();

		$this->assertSame( 10, has_action( 'kudos_rest_patched_donor', [ $service, 'schedule_sync' ] ) );
		$this->assertSame( 10, has_action( VendorCustomerSyncService::SYNC_ACTION, [ $service, 'sync_customer' ] ) );
	}

	public function test_is_registered_by_the_plugin(): void {
		// The test bootstrap has already run init, where the plugin registers this service.
		$this->assertTrue( has_action( 'kudos_rest_patched_donor' ) );
	}
}
