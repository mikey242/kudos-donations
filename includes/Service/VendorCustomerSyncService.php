<?php
/**
 * Keeps the payment vendor's customer record in line with admin edits to a donor.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Service;

use IseardMedia\Kudos\Container\AbstractRegistrable;
use IseardMedia\Kudos\Domain\Entity\DonorEntity;
use IseardMedia\Kudos\Domain\Repository\DonorRepository;
use IseardMedia\Kudos\Provider\PaymentProvider\PaymentProviderFactory;

class VendorCustomerSyncService extends AbstractRegistrable {

	public const SYNC_ACTION = 'kudos_sync_vendor_customer';

	private DonorRepository $donor_repository;
	private PaymentProviderFactory $payment_provider_factory;

	/**
	 * VendorCustomerSyncService constructor.
	 *
	 * @param DonorRepository        $donor_repository The donor repository.
	 * @param PaymentProviderFactory $payment_provider_factory The payment provider factory.
	 */
	public function __construct( DonorRepository $donor_repository, PaymentProviderFactory $payment_provider_factory ) {
		$this->donor_repository         = $donor_repository;
		$this->payment_provider_factory = $payment_provider_factory;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'kudos_rest_patched_donor', [ $this, 'schedule_sync' ], 10, 2 );
		add_action( self::SYNC_ACTION, [ $this, 'sync_customer' ] );
	}

	/**
	 * Schedules a sync when the edit changed what the vendor stores.
	 *
	 * @param DonorEntity $updated  The donor after the edit.
	 * @param DonorEntity $original The donor before the edit.
	 */
	public function schedule_sync( DonorEntity $updated, DonorEntity $original ): void {
		if ( ! $updated->vendor_customer_id || ( $updated->email === $original->email && $updated->name === $original->name ) ) {
			return;
		}

		wp_schedule_single_event( time(), self::SYNC_ACTION, [ $updated->id ] );
	}

	/**
	 * Sends the donor's current details to their own vendor, which may no longer be the active one.
	 *
	 * @param int $donor_id The donor ID.
	 */
	public function sync_customer( int $donor_id ): void {
		$donor = $this->donor_repository->get( $donor_id );
		if ( null === $donor ) {
			return;
		}

		$provider = $this->payment_provider_factory->get_provider( (string) $donor->vendor );
		if ( null === $provider ) {
			$this->get_logger()->warning(
				'Cannot sync customer: vendor not available.',
				[
					'donor_id' => $donor_id,
					'vendor'   => $donor->vendor,
				]
			);
			return;
		}

		$provider->update_customer( $donor );
	}
}
