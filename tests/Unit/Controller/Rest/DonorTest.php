<?php
/**
 * Donor rest route tests.
 */

namespace IseardMedia\Kudos\Tests\Controller\Rest;

use IseardMedia\Kudos\Domain\Entity\DonorEntity;
use IseardMedia\Kudos\Domain\Repository\DonorRepository;
use IseardMedia\Kudos\Tests\BaseTestCase;
use WP_REST_Request;

/**
 * Donor rest route related tests.
 */
class DonorTest extends BaseTestCase {

	private DonorRepository $donor_repository;

	public function set_up(): void {
		parent::set_up();

		$this->donor_repository = $this->get_from_container( DonorRepository::class );

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	private function create_donor( string $email, string $mode = 'test', string $vendor = 'mollie', ?string $customer_id = null ): int {
		return $this->donor_repository->insert(
			new DonorEntity(
				[
					'name'               => 'Jane Doe',
					'email'              => $email,
					'mode'               => $mode,
					'vendor'             => $vendor,
					'vendor_customer_id' => $customer_id,
				]
			)
		);
	}

	private function patch( int $id, string $field, string $value ) {
		$request = new WP_REST_Request( 'PATCH', "/kudos/v1/donor/$id" );
		$request->set_param( $field, $value );

		return rest_do_request( $request );
	}

	private function patch_email( int $id, string $email ) {
		return $this->patch( $id, 'email', $email );
	}

	public function test_email_can_be_changed(): void {
		$id = $this->create_donor( 'old@example.com' );

		$response = $this->patch_email( $id, 'new@example.com' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'new@example.com', $this->donor_repository->get( $id )->email );
	}

	public function test_saving_own_email_is_allowed(): void {
		$id = $this->create_donor( 'same@example.com' );

		$response = $this->patch_email( $id, 'same@example.com' );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_duplicate_email_is_rejected(): void {
		$this->create_donor( 'taken@example.com' );
		$id = $this->create_donor( 'mine@example.com' );

		$response = $this->patch_email( $id, 'taken@example.com' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'duplicate_value', $response->get_data()['code'] );
		$this->assertSame( 'mine@example.com', $this->donor_repository->get( $id )->email );
	}

	public function test_same_email_with_other_vendor_is_allowed(): void {
		$this->create_donor( 'shared@example.com', 'test', 'stripe' );
		$id = $this->create_donor( 'mine@example.com', 'test', 'mollie' );

		$response = $this->patch_email( $id, 'shared@example.com' );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_same_email_with_other_mode_is_allowed(): void {
		$this->create_donor( 'shared@example.com', 'live' );
		$id = $this->create_donor( 'mine@example.com', 'test' );

		$response = $this->patch_email( $id, 'shared@example.com' );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_duplicate_vendor_customer_id_is_rejected(): void {
		$this->create_donor( 'a@example.com', 'test', 'mollie', 'cst_taken' );
		$id = $this->create_donor( 'b@example.com', 'test', 'mollie', 'cst_mine' );

		$response = $this->patch( $id, 'vendor_customer_id', 'cst_taken' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'duplicate_value', $response->get_data()['code'] );
		$this->assertSame( 'cst_mine', $this->donor_repository->get( $id )->vendor_customer_id );
	}

	public function test_saving_own_vendor_customer_id_is_allowed(): void {
		$id = $this->create_donor( 'a@example.com', 'test', 'mollie', 'cst_mine' );

		$response = $this->patch( $id, 'vendor_customer_id', 'cst_mine' );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_vendor_customer_id_can_be_changed(): void {
		$id = $this->create_donor( 'a@example.com', 'test', 'mollie', 'cst_old' );

		$response = $this->patch( $id, 'vendor_customer_id', 'cst_new' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'cst_new', $this->donor_repository->get( $id )->vendor_customer_id );
	}

	public function test_create_with_duplicate_email_is_rejected(): void {
		$this->create_donor( 'taken@example.com' );

		$request = new WP_REST_Request( 'POST', '/kudos/v1/donor' );
		$request->set_param( 'email', 'taken@example.com' );
		$request->set_param( 'mode', 'test' );
		$request->set_param( 'vendor', 'mollie' );

		$response = rest_do_request( $request );

		$this->assertSame( 409, $response->get_status() );
		$this->assertCount( 1, $this->donor_repository->find_by( [ 'email' => 'taken@example.com' ] ) );
	}

	public function test_existing_duplicate_does_not_block_other_edits(): void {
		$this->create_donor( 'shared@example.com' );
		$id = $this->create_donor( 'shared@example.com' );

		// The admin form sends every field, including the unchanged email.
		$request = new WP_REST_Request( 'PATCH', "/kudos/v1/donor/$id" );
		$request->set_param( 'email', 'shared@example.com' );
		$request->set_param( 'name', 'Renamed' );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Renamed', $this->donor_repository->get( $id )->name );
	}

	public function test_changing_scope_into_a_conflict_is_rejected(): void {
		$this->create_donor( 'shared@example.com', 'live' );
		$id = $this->create_donor( 'shared@example.com', 'test' );

		$response = $this->patch( $id, 'mode', 'live' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( [ 'email' ], array_keys( $response->get_data()['data']['params'] ) );
	}

	public function test_patch_action_receives_original_and_updated_donor(): void {
		$id   = $this->create_donor( 'old@example.com' );
		$seen = [];
		$spy  = function ( $updated, $original ) use ( &$seen ) {
			$seen = [ $original->email, $updated->email ];
		};
		add_action( 'kudos_rest_patched_donor', $spy, 10, 2 );

		$this->patch_email( $id, 'new@example.com' );

		remove_action( 'kudos_rest_patched_donor', $spy, 10 );
		$this->assertSame( [ 'old@example.com', 'new@example.com' ], $seen );
	}
}
