<?php

namespace IseardMedia\Kudos\Tests\Provider\PaymentProvider;

use IseardMedia\Kudos\Domain\Entity\CampaignEntity;
use IseardMedia\Kudos\Domain\Entity\DonorEntity;
use IseardMedia\Kudos\Domain\Entity\SubscriptionEntity;
use IseardMedia\Kudos\Domain\Entity\TransactionEntity;
use IseardMedia\Kudos\Domain\Repository\CampaignRepository;
use IseardMedia\Kudos\Domain\Repository\DonorRepository;
use IseardMedia\Kudos\Domain\Repository\SubscriptionRepository;
use IseardMedia\Kudos\Domain\Repository\TransactionRepository;
use IseardMedia\Kudos\Enum\PaymentStatus;
use IseardMedia\Kudos\Provider\PaymentProvider\StripePaymentProvider;
use IseardMedia\Kudos\Service\EncryptionService;
use IseardMedia\Kudos\Tests\BaseTestCase;
use IseardMedia\Kudos\Tests\Stubs\FakeStripeHttpClient;
use IseardMedia\Kudos\ThirdParty\Stripe\ApiRequestor;
use IseardMedia\Kudos\ThirdParty\Stripe\Checkout\Session;
use IseardMedia\Kudos\ThirdParty\Stripe\StripeClient;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use WP_REST_Request;

/**
 * @covers \IseardMedia\Kudos\Provider\PaymentProvider\StripePaymentProvider
 */
class StripePaymentProviderTest extends BaseTestCase {

	private const TEST_KEY    = 'sk_test_fakekeyfortesting';
	private const LIVE_KEY    = 'sk_live_fakekeyfortesting';
	private const TEST_SECRET = 'whsec_test_fakesecret';
	private const LIVE_SECRET = 'whsec_live_fakesecret';

	private StripePaymentProvider $provider;
	private FakeStripeHttpClient $http_client;

	protected function setUp(): void {
		parent::setUp();

		$this->http_client = new FakeStripeHttpClient();
		ApiRequestor::setHttpClient( $this->http_client );
		$this->provider = $this->create_provider();
	}

	protected function tearDown(): void {
		ApiRequestor::setHttpClient( null );
		parent::tearDown();
	}

	public function test_get_slug(): void {
		$this->assertSame( 'stripe', StripePaymentProvider::get_slug() );
	}

	public function test_get_name(): void {
		$this->assertSame( 'Stripe', StripePaymentProvider::get_name() );
	}

	public function test_onboarding_go_live_needs_live_webhook_secret(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'live' );
		update_option( StripePaymentProvider::SETTING_API_KEY_ENCRYPTED_LIVE, 'encrypted-live-key' );
		update_option( StripePaymentProvider::SETTING_WEBHOOK, [ 'test' => [ 'secret' => 'whsec_test' ] ] );

		$steps = array_column( $this->provider->get_onboarding_steps(), null, 'id' );

		$this->assertSame( [ 'connect', 'golive' ], array_keys( $steps ) );
		$this->assertSame( 'Connect Stripe', $steps['connect']['label'] );
		$this->assertFalse( $steps['golive']['done'] );
		$this->assertSame( 'webhook', $steps['golive']['panel'] );
		$this->assertStringContainsString( 'webhook signing secret', $steps['golive']['description'] );
	}

	public function test_onboarding_go_live_done_with_live_webhook_secret(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'live' );
		update_option( StripePaymentProvider::SETTING_API_KEY_ENCRYPTED_LIVE, 'encrypted-live-key' );
		update_option( StripePaymentProvider::SETTING_WEBHOOK, [ 'live' => [ 'secret' => 'whsec_live' ] ] );

		$steps = array_column( $this->provider->get_onboarding_steps(), null, 'id' );

		$this->assertTrue( $steps['golive']['done'] );
	}

	public function test_onboarding_go_live_asks_for_live_key_before_webhook(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );
		delete_option( StripePaymentProvider::SETTING_WEBHOOK );

		$steps = array_column( $this->provider->get_onboarding_steps(), null, 'id' );

		$this->assertSame( 'apikeys', $steps['golive']['panel'] );
	}

	public function test_rest_webhook_returns_400_when_no_secret_configured(): void {
		delete_option( StripePaymentProvider::SETTING_WEBHOOK );

		$request = new WP_REST_Request( 'POST', '/kudos/v1/payment/webhook' );
		$request->set_body( '{}' );

		$response = $this->provider->rest_webhook( $request );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_create_payment_uses_payment_mode_for_one_off(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$this->create_payment_fixture();

		$last = $this->http_client->get_last_request();
		$this->assertSame( Session::MODE_PAYMENT, $last['params']['mode'] );
	}

	public function test_create_payment_uses_subscription_mode_for_recurring(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$this->create_payment_fixture( [ 'recurring' => 'true', 'recurring_frequency' => '1 month' ] );

		$last = $this->http_client->get_last_request();
		$this->assertSame( Session::MODE_SUBSCRIPTION, $last['params']['mode'] );
	}

	public function test_create_payment_includes_recurring_interval_in_price_data(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$this->create_payment_fixture( [ 'recurring' => 'true', 'recurring_frequency' => '3 months' ] );

		$last      = $this->http_client->get_last_request();
		$recurring = $last['params']['line_items'][0]['price_data']['recurring'] ?? null;
		$this->assertSame( [ 'interval' => 'month', 'interval_count' => 3 ], $recurring );
	}

	public function test_create_payment_names_product_after_campaign(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$this->create_payment_fixture( [ 'recurring' => 'true', 'recurring_frequency' => '12 months' ] );

		$last = $this->http_client->get_last_request();
		$this->assertSame( 'Save the Whales', $last['params']['line_items'][0]['price_data']['product_data']['name'] );
	}

	public function test_create_payment_falls_back_to_donation_without_campaign(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert( new TransactionEntity( [ 'title' => 'Test' ] ) );
		$this->provider->create_payment(
			[
				'value'       => 10,
				'currency'    => 'EUR',
				'return_url'  => 'https://example.com',
				'campaign_id' => '',
				'email'       => 'donor@example.com',
				'name'        => 'Jane Donor',
			],
			$transactions->get( $transaction_id )
		);

		$last = $this->http_client->get_last_request();
		$this->assertSame( 'Donation', $last['params']['line_items'][0]['price_data']['product_data']['name'] );
	}

	public function test_create_payment_stores_session_id_on_transaction(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture( [ 'id' => 'cs_test_stored' ] ) );

		$result = $this->create_payment_fixture();

		$this->assertSame( 'cs_test_stored', $result['transaction']->vendor_payment_id );
	}

	public function test_create_payment_links_customer_if_provided(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$this->create_payment_fixture( [], 'cus_test_abc123' );

		$last = $this->http_client->get_last_request();
		$this->assertSame( 'cus_test_abc123', $last['params']['customer'] );
	}

	public function test_create_payment_stores_customer_id_on_transaction(): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$result = $this->create_payment_fixture( [], 'cus_test_abc123' );

		$this->assertSame( 'cus_test_abc123', $result['transaction']->vendor_customer_id );
	}

	public function test_create_payment_returns_false_on_api_error(): void {
		$this->http_client->set_response( 'checkout/sessions', [ 'error' => [ 'type' => 'api_error', 'message' => 'fail' ] ], 500 );

		$result = $this->create_payment_fixture();

		$this->assertFalse( $result['checkout_url'] );
	}

	public function test_handle_status_change_marks_transaction_paid_on_complete_session(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert( new TransactionEntity( [ 'title' => 'Test' ] ) );

		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'         => Session::STATUS_COMPLETE,
					'payment_status' => Session::PAYMENT_STATUS_PAID,
					'payment_intent' => 'pi_oneoff_abc123',
					'metadata'       => [ 'transaction_id' => (string) $transaction_id ],
				]
			)
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		$updated = $transactions->get( $transaction_id );
		$this->assertSame( PaymentStatus::PAID, $updated->status );
		$this->assertSame( 'pi_oneoff_abc123', $updated->vendor_payment_id );
	}

	public function test_handle_status_change_marks_transaction_expired(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert( new TransactionEntity( [ 'title' => 'Test' ] ) );

		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'   => Session::STATUS_EXPIRED,
					'metadata' => [ 'transaction_id' => (string) $transaction_id ],
				]
			)
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		$updated = $transactions->get( $transaction_id );
		$this->assertSame( PaymentStatus::EXPIRED, $updated->status );
	}

	public function test_handle_status_change_creates_subscription_for_first_recurring_payment(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'         => 'Test',
					'sequence_type' => 'first',
				]
			)
		);

		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'         => Session::STATUS_COMPLETE,
					'payment_status' => Session::PAYMENT_STATUS_PAID,
					'subscription'   => 'sub_test_abc123',
					'metadata'       => [
						'transaction_id'      => (string) $transaction_id,
						'recurring_frequency' => '1 month',
						'recurring_length'    => '1',
					],
				]
			)
		);
		// The subscription starts when checkout completes, after the session was created (1700000000).
		$this->http_client->set_response(
			'subscriptions',
			[
				'id'                   => 'sub_test_abc123',
				'object'               => 'subscription',
				'billing_cycle_anchor' => gmmktime( 23, 13, 20, 11, 14, 2023 ),
			]
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		/** @var SubscriptionRepository $subscriptions */
		$subscriptions = $this->get_from_container( SubscriptionRepository::class );
		$subscription  = $subscriptions->find_one_by( [ 'vendor_subscription_id' => 'sub_test_abc123' ] );

		$this->assertNotNull( $subscription );
		$this->assertSame( '1 month', $subscription->frequency );

		// A one-year fixed term is capped exactly one year past the billing anchor, so the final
		// period ends on its natural boundary and is not shortened (and prorated) by Stripe.
		$update = null;
		foreach ( $this->http_client->get_requests() as $request ) {
			if ( 'post' === strtolower( $request['method'] ) && str_contains( $request['absUrl'], 'subscriptions/sub_test_abc123' ) ) {
				$update = $request;
			}
		}
		$this->assertNotNull( $update, 'Expected a Stripe subscription update to set the cancellation date.' );
		$this->assertSame( gmmktime( 23, 13, 20, 11, 14, 2024 ), $update['params']['cancel_at'] );
	}

	public function test_cap_subscription_duration_skips_subscription_without_anchor(): void {
		$this->http_client->set_response( 'subscriptions', [ 'id' => 'sub_test_abc123', 'object' => 'subscription' ] );

		$method = new ReflectionMethod( StripePaymentProvider::class, 'cap_subscription_duration' );
		$method->setAccessible( true );
		$method->invoke( $this->provider, 'sub_test_abc123', 1, 'test' );

		foreach ( $this->http_client->get_requests() as $request ) {
			$this->assertNotSame( 'post', strtolower( $request['method'] ), 'No cancellation date should be set without an anchor.' );
		}
	}

	/**
	 * @dataProvider anchor_provider
	 *
	 * @param int $anchor   The billing cycle anchor.
	 * @param int $years    Years to add.
	 * @param int $expected The expected period boundary.
	 */
	public function test_add_years_to_anchor_lands_on_billing_period_boundary( int $anchor, int $years, int $expected ): void {
		$method = new ReflectionMethod( StripePaymentProvider::class, 'add_years_to_anchor' );
		$method->setAccessible( true );

		$this->assertSame( $expected, $method->invoke( null, $anchor, $years ) );
	}

	public function anchor_provider(): array {
		return [
			'keeps time of day'             => [ gmmktime( 9, 15, 30, 6, 10, 2026 ), 1, gmmktime( 9, 15, 30, 6, 10, 2027 ) ],
			'multiple years'                => [ gmmktime( 9, 15, 30, 6, 10, 2026 ), 3, gmmktime( 9, 15, 30, 6, 10, 2029 ) ],
			'month-end anchor'              => [ gmmktime( 23, 59, 59, 1, 31, 2026 ), 1, gmmktime( 23, 59, 59, 1, 31, 2027 ) ],
			'leap day clamps to 28 Feb'     => [ gmmktime( 9, 0, 0, 2, 29, 2028 ), 1, gmmktime( 9, 0, 0, 2, 28, 2029 ) ],
			'leap day to another leap year' => [ gmmktime( 9, 0, 0, 2, 29, 2028 ), 4, gmmktime( 9, 0, 0, 2, 29, 2032 ) ],
		];
	}

	public function test_handle_status_change_does_not_cap_open_ended_subscription(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'         => 'Test',
					'sequence_type' => 'first',
				]
			)
		);

		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'         => Session::STATUS_COMPLETE,
					'payment_status' => Session::PAYMENT_STATUS_PAID,
					'subscription'   => 'sub_test_abc123',
					'metadata'       => [
						'transaction_id'      => (string) $transaction_id,
						'recurring_frequency' => '1 month',
						'recurring_length'    => '0',
					],
				]
			)
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		foreach ( $this->http_client->get_requests() as $request ) {
			$this->assertStringNotContainsString( 'subscriptions/sub_test_abc123', $request['absUrl'], 'Open-ended subscription should not be capped.' );
		}
	}

	public function test_handle_status_change_skips_already_processed_transaction(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'  => 'Test',
					'status' => PaymentStatus::PAID,
				]
			)
		);

		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'         => Session::STATUS_COMPLETE,
					'payment_status' => Session::PAYMENT_STATUS_PAID,
					'metadata'       => [ 'transaction_id' => (string) $transaction_id ],
				]
			)
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		// Status should remain unchanged.
		$updated = $transactions->get( $transaction_id );
		$this->assertSame( PaymentStatus::PAID, $updated->status );
	}

	public function test_handle_invoice_payment_skips_non_subscription_cycle_billing_reason(): void {
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container( TransactionRepository::class );
		$count_before = count( $transactions->all() );

		$this->http_client->set_response(
			'invoices',
			$this->invoice_fixture( [ 'billing_reason' => 'subscription_create' ] )
		);

		$this->provider->handle_status_change( 'in_test_abc123' );

		$this->assertSame( $count_before, count( $transactions->all() ) );
	}

	public function test_handle_invoice_payment_creates_recurring_transaction(): void {
		/** @var SubscriptionRepository $subscriptions */
		$subscriptions   = $this->get_from_container( SubscriptionRepository::class );
		$subscriptions->insert(
			$subscriptions->new_entity(
				[
					'vendor_subscription_id' => 'sub_test_abc123',
					'vendor'                 => 'stripe',
					'status'                 => 'active',
					'value'                  => 10.00,
					'currency'               => 'EUR',
				]
			)
		);

		$this->http_client->set_response( 'invoices', $this->invoice_fixture() );

		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container( TransactionRepository::class );
		$count_before = count( $transactions->all() );

		$this->provider->handle_status_change( 'in_test_abc123' );

        /** @var TransactionEntity[] $all */
        $all   = $transactions->all();
		$this->assertCount( $count_before + 1, $all );

		$new = end( $all );
		$this->assertSame( PaymentStatus::PAID, $new->status );
		$this->assertSame( 'recurring', $new->sequence_type );
		$this->assertSame( 'EUR', $new->currency );
		$this->assertSame( 10.0, $new->value );
		// Stored (and de-duplicated) by the PaymentIntent, not the invoice id.
		$this->assertSame( 'pi_test_abc123', $new->vendor_payment_id );
	}

	public function test_handle_invoice_payment_skips_already_recorded_invoice(): void {
		/** @var SubscriptionRepository $subscriptions */
		$subscriptions = $this->get_from_container( SubscriptionRepository::class );
		$subscriptions->insert(
			$subscriptions->new_entity(
				[
					'vendor_subscription_id' => 'sub_test_abc123',
					'vendor'                 => 'stripe',
					'status'                 => 'active',
					'value'                  => 10.00,
					'currency'               => 'EUR',
				]
			)
		);

		// A transaction for this payment already exists, mimicking a webhook redelivery. It is keyed
		// by the PaymentIntent — the same id the redelivered invoice will resolve to.
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container( TransactionRepository::class );
		$transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'Existing',
					'vendor_payment_id' => 'pi_test_abc123',
					'vendor'            => 'stripe',
					'status'            => PaymentStatus::PAID,
				]
			)
		);
		$count_before = count( $transactions->all() );

		$this->http_client->set_response( 'invoices', $this->invoice_fixture() );

		$this->provider->handle_status_change( 'in_test_abc123' );

		$this->assertSame( $count_before, count( $transactions->all() ), 'A redelivered invoice must not create a duplicate transaction.' );
	}

	public function test_update_customer_sends_email_and_name_with_donor_mode_key(): void {
		$this->http_client->set_response( 'customers', [ 'id' => 'cus_abc123', 'object' => 'customer' ] );

		$donor = $this->create_donor( [ 'vendor_customer_id' => 'cus_abc123', 'mode' => 'live', 'email' => 'new@example.com', 'name' => 'Jane Doe' ] );

		$this->assertTrue( $this->provider->update_customer( $donor ) );

		$request = $this->http_client->get_last_request();
		$this->assertSame( 'post', $request['method'] );
		$this->assertStringEndsWith( '/v1/customers/cus_abc123', $request['absUrl'] );
		$this->assertSame( 'new@example.com', $request['params']['email'] );
		$this->assertSame( 'Jane Doe', $request['params']['name'] );
		$this->assertSame( self::LIVE_KEY, $this->last_request_key() );
	}

	public function test_update_customer_returns_false_without_customer_id(): void {
		$this->assertFalse( $this->provider->update_customer( $this->create_donor( [ 'email' => 'new@example.com' ] ) ) );
		$this->assertNull( $this->http_client->get_last_request() );
	}

	public function test_update_customer_returns_false_on_api_error(): void {
		$this->http_client->set_response( 'customers', [ 'error' => [ 'message' => 'No such customer' ] ], 404 );

		$donor = $this->create_donor( [ 'vendor_customer_id' => 'cus_missing', 'mode' => 'test', 'email' => 'new@example.com' ] );

		$this->assertFalse( $this->provider->update_customer( $donor ) );
	}

	public function test_cancel_subscription_returns_true_when_stripe_confirms_canceled(): void {
		$this->http_client->set_response( 'subscriptions', [ 'id' => 'sub_test_abc123', 'object' => 'subscription', 'status' => 'canceled' ] );

		$subscription                        = new SubscriptionEntity();
		$subscription->vendor_subscription_id = 'sub_test_abc123';

		$result = $this->provider->cancel_subscription( $subscription );

		$this->assertTrue( $result );
	}

	public function test_cancel_subscription_returns_false_when_no_vendor_subscription_id(): void {
		/** @var SubscriptionRepository $subscriptions */
		$subscriptions = $this->get_from_container( SubscriptionRepository::class );
		$subscription  = $subscriptions->new_entity( [ 'vendor_subscription_id' => '' ] );

		$result = $this->provider->cancel_subscription( $subscription );

		$this->assertFalse( $result );
	}

	public function test_handle_status_change_reconciles_subscription_first_payment_to_payment_intent(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'         => 'Test',
					'sequence_type' => 'first',
				]
			)
		);

		// A subscription session carries no session-level PaymentIntent; it lives on the first
		// invoice, expanded onto the session via `invoice.payments`.
		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'         => Session::STATUS_COMPLETE,
					'payment_status' => Session::PAYMENT_STATUS_PAID,
					'subscription'   => 'sub_test_abc123',
					'payment_intent' => null,
					'invoice'        => [
						'id'       => 'in_sub_first',
						'object'   => 'invoice',
						'payments' => $this->payments_list( 'pi_sub_first' ),
					],
					'metadata'       => [
						'transaction_id'      => (string) $transaction_id,
						'recurring_frequency' => '1 month',
						'recurring_length'    => '0',
					],
				]
			)
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		$updated = $transactions->get( $transaction_id );
		$this->assertSame( 'pi_sub_first', $updated->vendor_payment_id );
	}

	public function test_refund_creates_refund_against_stored_payment_intent(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'Test',
					'vendor'            => 'stripe',
					'vendor_payment_id' => 'pi_test_abc123',
					'status'            => PaymentStatus::PAID,
				]
			)
		);

		$this->http_client->set_response( 'refunds', [ 'id' => 're_test_abc123', 'object' => 'refund', 'status' => 'succeeded' ] );

		$result = $this->provider->refund( $transaction_id );

		$this->assertTrue( $result );
		$last = $this->http_client->get_last_request();
		$this->assertStringContainsString( '/refunds', $last['absUrl'] );
		$this->assertSame( 'pi_test_abc123', $last['params']['payment_intent'] );
	}

	public function test_refund_returns_false_without_vendor_payment_id(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert( new TransactionEntity( [ 'title' => 'Test', 'vendor' => 'stripe' ] ) );

		$this->assertFalse( $this->provider->refund( $transaction_id ) );
	}

	public function test_saving_key_activates_mode_when_current_mode_has_no_key(): void {
		// Fresh setup: default test mode with no keys. Saving a live key should activate live mode.
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );

		$this->provider->handle_key_update( 'sk_live_examplekey', '', StripePaymentProvider::SETTING_API_KEY_LIVE );

		$this->assertSame( 'live', get_option( StripePaymentProvider::SETTING_API_MODE ) );
	}

	public function test_saving_key_does_not_demote_a_configured_mode(): void {
		// Live site with a live key already stored: re-saving a test key must leave it in live mode.
		update_option( StripePaymentProvider::SETTING_API_MODE, 'live' );
		update_option( StripePaymentProvider::SETTING_API_KEY_ENCRYPTED_LIVE, 'existing-encrypted-live-key' );

		$this->provider->handle_key_update( 'sk_test_examplekey', '', StripePaymentProvider::SETTING_API_KEY_TEST );

		$this->assertSame( 'live', get_option( StripePaymentProvider::SETTING_API_MODE ) );
	}

	// -------------------------------------------------------------------------
	// Mode handling: events and existing objects use their own mode, not the site's
	// -------------------------------------------------------------------------

	public function test_rest_webhook_verifies_live_event_with_live_secret_while_in_test_mode(): void {
		$this->configure_webhooks( 'test' );

		$response = $this->provider->rest_webhook( $this->signed_webhook_request( true, self::LIVE_SECRET ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotFalse(
			as_next_scheduled_action(
				'kudos_stripe_handle_status_change',
				[
					'payment_id' => 'cs_abc123',
					'mode'       => 'live',
				],
				'kudos-donations'
			),
			'The status change must be queued with the event\'s mode.'
		);
	}

	public function test_rest_webhook_verifies_test_event_with_test_secret_while_in_live_mode(): void {
		$this->configure_webhooks( 'live' );

		$response = $this->provider->rest_webhook( $this->signed_webhook_request( false, self::TEST_SECRET ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotFalse(
			as_next_scheduled_action(
				'kudos_stripe_handle_status_change',
				[
					'payment_id' => 'cs_abc123',
					'mode'       => 'test',
				],
				'kudos-donations'
			)
		);
	}

	public function test_rest_webhook_rejects_event_whose_livemode_does_not_match_its_signature(): void {
		$this->configure_webhooks( 'test' );

		// Claims to be live but is signed with the test secret, so it is checked against the live one.
		$response = $this->provider->rest_webhook( $this->signed_webhook_request( true, self::TEST_SECRET ) );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_handle_status_change_fetches_with_the_given_mode(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );
		$this->http_client->set_response( 'invoices', $this->invoice_fixture( [ 'billing_reason' => 'subscription_create' ] ) );

		$this->provider->handle_status_change( 'in_live_abc123', 'live' );

		$this->assertSame( self::LIVE_KEY, $this->last_request_key() );
	}

	public function test_handle_status_change_without_mode_uses_current_mode(): void {
		// Actions queued before 4.3.0 carry no mode.
		update_option( StripePaymentProvider::SETTING_API_MODE, 'live' );
		$this->http_client->set_response( 'invoices', $this->invoice_fixture( [ 'billing_reason' => 'subscription_create' ] ) );

		$this->provider->handle_status_change( 'in_live_abc123' );

		$this->assertSame( self::LIVE_KEY, $this->last_request_key() );
	}

	public function test_refund_uses_the_transaction_mode(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'Live payment',
					'vendor'            => 'stripe',
					'vendor_payment_id' => 'pi_live_abc123',
					'status'            => PaymentStatus::PAID,
					'mode'              => 'live',
				]
			)
		);
		$this->http_client->set_response( 'refunds', [ 'id' => 're_live_abc123', 'object' => 'refund', 'status' => 'succeeded' ] );

		$this->assertTrue( $this->provider->refund( $transaction_id ) );
		$this->assertSame( self::LIVE_KEY, $this->last_request_key() );
	}

	public function test_refund_without_mode_uses_current_mode(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'No mode',
					'vendor'            => 'stripe',
					'vendor_payment_id' => 'pi_test_abc123',
					'status'            => PaymentStatus::PAID,
				]
			)
		);
		$this->http_client->set_response( 'refunds', [ 'id' => 're_test_abc123', 'object' => 'refund', 'status' => 'succeeded' ] );

		$this->assertTrue( $this->provider->refund( $transaction_id ) );
		$this->assertSame( self::TEST_KEY, $this->last_request_key() );
	}

	public function test_cancel_subscription_uses_the_first_transaction_mode(): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'  => 'First live payment',
					'vendor' => 'stripe',
					'mode'   => 'live',
				]
			)
		);
		$this->http_client->set_response( 'subscriptions', [ 'id' => 'sub_live_abc123', 'object' => 'subscription', 'status' => 'canceled' ] );

		$subscription                         = new SubscriptionEntity();
		$subscription->vendor_subscription_id = 'sub_live_abc123';
		$subscription->transaction_id         = $transaction_id;

		$this->assertTrue( $this->provider->cancel_subscription( $subscription ) );
		$this->assertSame( self::LIVE_KEY, $this->last_request_key() );
	}

	public function test_delete_endpoints_for_url_removes_only_matching_endpoints(): void {
		$webhook_url = get_rest_url( null, 'kudos/v1/payment/webhook/stripe' );

		// The delete path (webhook_endpoints/{id}) must be matched before the bare list path.
		$this->http_client->set_response( 'webhook_endpoints/', [ 'id' => 'we_match', 'object' => 'webhook_endpoint', 'deleted' => true ] );
		$this->http_client->set_response(
			'webhook_endpoints',
			[
				'object'   => 'list',
				'has_more' => false,
				'data'     => [
					[ 'id' => 'we_match', 'object' => 'webhook_endpoint', 'url' => $webhook_url ],
					[ 'id' => 'we_other', 'object' => 'webhook_endpoint', 'url' => 'https://example.com/other' ],
				],
			]
		);

		$method = new ReflectionMethod( StripePaymentProvider::class, 'delete_endpoints_for_url' );
		$method->setAccessible( true );
		$method->invoke( $this->provider, new StripeClient( self::TEST_KEY ), $webhook_url );

		$requests = $this->http_client->get_requests();
		$deleted  = array_filter( $requests, static fn( $r ) => str_contains( $r['absUrl'], 'webhook_endpoints/we_match' ) );
		$this->assertCount( 1, $deleted, 'The endpoint matching our URL should be deleted.' );
		$this->assertEmpty(
			array_filter( $requests, static fn( $r ) => str_contains( $r['absUrl'], 'we_other' ) ),
			'Endpoints for other URLs must not be touched.'
		);
	}

	// -------------------------------------------------------------------------
	// Currency amounts
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider stripe_amount_provider
	 *
	 * @param float  $value    The donation value.
	 * @param string $currency The currency code.
	 * @param int    $expected The unit_amount Stripe should receive.
	 */
	public function test_create_payment_converts_amount_for_currency( float $value, string $currency, int $expected ): void {
		$this->http_client->set_response( 'checkout/sessions', $this->session_fixture() );

		$this->create_payment_fixture(
			[
				'value'    => $value,
				'currency' => $currency,
			]
		);

		$last = $this->http_client->get_last_request();
		$this->assertSame( $expected, $last['params']['line_items'][0]['price_data']['unit_amount'] );
	}

	public function stripe_amount_provider(): array {
		return [
			'two-decimal'                   => [ 10.5, 'EUR', 1050 ],
			'two-decimal rounding'          => [ 19.99, 'GBP', 1999 ],
			'zero-decimal'                  => [ 1000, 'JPY', 1000 ],
			'zero-decimal rounds fractions' => [ 1000.6, 'JPY', 1001 ],
			'whole-unit two-decimal'        => [ 1000, 'ISK', 100000 ],
			'whole-unit drops fractions'    => [ 1000.4, 'ISK', 100000 ],
		];
	}

	public function test_handle_status_change_records_charged_amount_for_zero_decimal_currency(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'    => 'Test',
					'value'    => 1000.6,
					'currency' => 'JPY',
				]
			)
		);

		$this->http_client->set_response(
			'checkout/sessions',
			$this->session_fixture(
				[
					'status'         => Session::STATUS_COMPLETE,
					'payment_status' => Session::PAYMENT_STATUS_PAID,
					'payment_intent' => 'pi_jpy_abc123',
					'amount_total'   => 1001,
					'currency'       => 'jpy',
					'metadata'       => [ 'transaction_id' => (string) $transaction_id ],
				]
			)
		);

		$this->provider->handle_status_change( 'cs_test_abc123' );

		$this->assertSame( 1001.0, $transactions->get( $transaction_id )->value );
	}

	public function test_handle_invoice_payment_records_zero_decimal_amount(): void {
		/** @var SubscriptionRepository $subscriptions */
		$subscriptions = $this->get_from_container( SubscriptionRepository::class );
		$subscriptions->insert(
			$subscriptions->new_entity(
				[
					'vendor_subscription_id' => 'sub_test_abc123',
					'vendor'                 => 'stripe',
					'status'                 => 'active',
					'value'                  => 1000,
					'currency'               => 'JPY',
				]
			)
		);

		$this->http_client->set_response(
			'invoices',
			$this->invoice_fixture(
				[
					'currency'    => 'jpy',
					'amount_paid' => 1000,
				]
			)
		);

		$this->provider->handle_status_change( 'in_test_abc123' );

		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container( TransactionRepository::class );
		$recorded     = $transactions->find_one_by( [ 'vendor_payment_id' => 'pi_test_abc123' ] );
		$this->assertSame( 1000.0, $recorded->value );
		$this->assertSame( 'JPY', $recorded->currency );
	}

	// -------------------------------------------------------------------------
	// Failed delayed payments, ended subscriptions and refunds
	// -------------------------------------------------------------------------

	public function test_rest_webhook_queues_async_payment_failure_separately(): void {
		$this->configure_webhooks( 'test' );

		$response = $this->provider->rest_webhook(
			$this->signed_webhook_request( false, self::TEST_SECRET, 'checkout.session.async_payment_failed' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotFalse(
			as_next_scheduled_action( StripePaymentProvider::HOOK_PAYMENT_FAILED, [ 'session_id' => 'cs_abc123' ], 'kudos-donations' )
		);
		$this->assertFalse(
			as_next_scheduled_action( 'kudos_stripe_handle_status_change', null, 'kudos-donations' ),
			'A failed session must not go through the status sync, which would read it as still pending.'
		);
	}

	/**
	 * @dataProvider status_change_event_provider
	 *
	 * @param string $type        The event type.
	 * @param string $object_id   The event's data object id.
	 * @param string $object_type The event's data object type.
	 */
	public function test_rest_webhook_queues_status_change_for_lifecycle_events( string $type, string $object_id, string $object_type ): void {
		$this->configure_webhooks( 'test' );

		$response = $this->provider->rest_webhook(
			$this->signed_webhook_request( false, self::TEST_SECRET, $type, $object_id, $object_type )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotFalse(
			as_next_scheduled_action(
				'kudos_stripe_handle_status_change',
				[
					'payment_id' => $object_id,
					'mode'       => 'test',
				],
				'kudos-donations'
			)
		);
	}

	public function status_change_event_provider(): array {
		return [
			'subscription deleted' => [ 'customer.subscription.deleted', 'sub_abc123', 'subscription' ],
			'charge refunded'      => [ 'charge.refunded', 'ch_abc123', 'charge' ],
		];
	}

	public function test_handle_payment_failed_marks_open_transaction_failed(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'Test',
					'status'            => PaymentStatus::OPEN,
					'vendor_payment_id' => 'cs_test_failed',
				]
			)
		);

		$this->provider->handle_payment_failed( 'cs_test_failed' );

		$this->assertSame( PaymentStatus::FAILED, $transactions->get( $transaction_id )->status );
	}

	public function test_handle_payment_failed_leaves_resolved_transaction_alone(): void {
		/** @var TransactionRepository $transactions */
		$transactions   = $this->get_from_container( TransactionRepository::class );
		$transaction_id = $transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'Test',
					'status'            => PaymentStatus::EXPIRED,
					'vendor_payment_id' => 'cs_test_failed',
				]
			)
		);

		$this->provider->handle_payment_failed( 'cs_test_failed' );

		$this->assertSame( PaymentStatus::EXPIRED, $transactions->get( $transaction_id )->status );
	}

	public function test_handle_subscription_ended_marks_dashboard_cancellation_cancelled(): void {
		$subscription_id = $this->insert_active_subscription();
		$this->http_client->set_response(
			'subscriptions',
			$this->stripe_subscription_fixture(
				[
					'cancel_at' => null,
					'ended_at'  => 1700000000,
				]
			)
		);

		$this->provider->handle_status_change( 'sub_test_abc123' );

		$this->assertSame( 'cancelled', $this->get_from_container( SubscriptionRepository::class )->get( $subscription_id )->status );
	}

	public function test_handle_subscription_ended_marks_fixed_term_subscription_completed(): void {
		$subscription_id = $this->insert_active_subscription();
		$this->http_client->set_response(
			'subscriptions',
			$this->stripe_subscription_fixture(
				[
					'cancel_at' => 1700000000,
					'ended_at'  => 1700000000,
				]
			)
		);

		$this->provider->handle_status_change( 'sub_test_abc123' );

		$this->assertSame( 'completed', $this->get_from_container( SubscriptionRepository::class )->get( $subscription_id )->status );
	}

	public function test_handle_subscription_ended_marks_early_cancellation_of_fixed_term_cancelled(): void {
		$subscription_id = $this->insert_active_subscription();
		$this->http_client->set_response(
			'subscriptions',
			$this->stripe_subscription_fixture(
				[
					'cancel_at' => 1800000000,
					'ended_at'  => 1700000000,
				]
			)
		);

		$this->provider->handle_status_change( 'sub_test_abc123' );

		$this->assertSame( 'cancelled', $this->get_from_container( SubscriptionRepository::class )->get( $subscription_id )->status );
	}

	public function test_handle_subscription_ended_skips_subscription_already_ended_locally(): void {
		$subscription_id = $this->insert_active_subscription( 'cancelled' );

		$this->provider->handle_status_change( 'sub_test_abc123' );

		$this->assertSame( 'cancelled', $this->get_from_container( SubscriptionRepository::class )->get( $subscription_id )->status );
		$this->assertNull( $this->http_client->get_last_request(), 'No API call is needed once the subscription has ended locally.' );
	}

	public function test_handle_subscription_ended_ignores_still_active_subscription(): void {
		$subscription_id = $this->insert_active_subscription();
		$this->http_client->set_response( 'subscriptions', $this->stripe_subscription_fixture( [ 'status' => 'active' ] ) );

		$this->provider->handle_status_change( 'sub_test_abc123' );

		$this->assertSame( 'active', $this->get_from_container( SubscriptionRepository::class )->get( $subscription_id )->status );
	}

	public function test_handle_charge_refunded_records_partial_refund(): void {
		$transaction_id = $this->insert_paid_transaction();
		$this->http_client->set_response( 'charges', $this->charge_fixture( [ 'amount_refunded' => 400 ] ) );

		$this->provider->handle_status_change( 'ch_test_abc123' );

		$updated = $this->get_from_container( TransactionRepository::class )->get( $transaction_id );
		$this->assertSame( PaymentStatus::PAID, $updated->status );
		$this->assertEquals(
			[
				'refunded'  => 4.0,
				'remaining' => 6.0,
			],
			json_decode( (string) $updated->refunds, true )
		);
	}

	public function test_handle_charge_refunded_fires_refund_hook_once_per_refund(): void {
		$this->insert_paid_transaction();
		$this->http_client->set_response( 'charges', $this->charge_fixture( [ 'amount_refunded' => 1000 ] ) );

		$fired = 0;
		add_action(
			'kudos_transaction_refunded',
			static function () use ( &$fired ): void {
				++$fired;
			}
		);

		$this->provider->handle_status_change( 'ch_test_abc123' );
		$this->provider->handle_status_change( 'ch_test_abc123' );

		$this->assertSame( 1, $fired, 'A redelivered refund webhook must not fire the refund hook again.' );
	}

	public function test_handle_charge_refunded_ignores_unknown_payment_intent(): void {
		$transaction_id = $this->insert_paid_transaction();
		$this->http_client->set_response( 'charges', $this->charge_fixture( [ 'payment_intent' => 'pi_unknown' ] ) );

		$this->provider->handle_status_change( 'ch_test_abc123' );

		$this->assertEmpty( $this->get_from_container( TransactionRepository::class )->get( $transaction_id )->refunds );
	}

	public function test_register_webhook_subscribes_to_lifecycle_events(): void {
		delete_option( StripePaymentProvider::SETTING_WEBHOOK );
		update_option( StripePaymentProvider::SETTING_API_MODE, 'test' );
		$this->http_client->set_response( 'webhook_endpoints', [ 'object' => 'list', 'data' => [], 'has_more' => false ], 200, 'get' );
		$this->http_client->set_response(
			'webhook_endpoints',
			[
				'id'     => 'we_new',
				'object' => 'webhook_endpoint',
				'secret' => 'whsec_new',
			],
			200,
			'post'
		);

		$method = new ReflectionMethod( StripePaymentProvider::class, 'register_webhook' );
		$method->setAccessible( true );
		$method->invoke( $this->provider );

		$create = array_values(
			array_filter( $this->http_client->get_requests(), static fn( $r ) => 'post' === strtolower( $r['method'] ) )
		);
		$this->assertNotEmpty( $create );
		$events = $create[0]['params']['enabled_events'];
		foreach ( [ 'checkout.session.async_payment_failed', 'customer.subscription.deleted', 'charge.refunded' ] as $event ) {
			$this->assertContains( $event, $events );
		}
		$this->assertSame(
			[
				'secret'      => 'whsec_new',
				'endpoint_id' => 'we_new',
			],
			get_option( StripePaymentProvider::SETTING_WEBHOOK )['test']
		);
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Inserts a local Stripe subscription linked to sub_test_abc123, returning its id.
	 *
	 * @param string $status The local subscription status.
	 */
	private function insert_active_subscription( string $status = 'active' ): int {
		/** @var SubscriptionRepository $subscriptions */
		$subscriptions = $this->get_from_container( SubscriptionRepository::class );
		return (int) $subscriptions->insert(
			$subscriptions->new_entity(
				[
					'vendor_subscription_id' => 'sub_test_abc123',
					'vendor'                 => 'stripe',
					'status'                 => $status,
					'value'                  => 10.00,
					'currency'               => 'EUR',
				]
			)
		);
	}

	/**
	 * Inserts a paid Stripe transaction for pi_test_abc123, returning its id.
	 */
	private function insert_paid_transaction(): int {
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container( TransactionRepository::class );
		return (int) $transactions->insert(
			new TransactionEntity(
				[
					'title'             => 'Test',
					'vendor'            => 'stripe',
					'vendor_payment_id' => 'pi_test_abc123',
					'status'            => PaymentStatus::PAID,
					'value'             => 10.00,
					'currency'          => 'EUR',
				]
			)
		);
	}

	/**
	 * Returns a minimal ended Subscription response array, mergeable with overrides.
	 *
	 * @param array $overrides Fields to override.
	 */
	private function stripe_subscription_fixture( array $overrides = [] ): array {
		return array_merge(
			[
				'id'        => 'sub_test_abc123',
				'object'    => 'subscription',
				'status'    => 'canceled',
				'cancel_at' => null,
				'ended_at'  => 1700000000,
				'livemode'  => false,
			],
			$overrides
		);
	}

	/**
	 * Returns a minimal refunded Charge response array, mergeable with overrides.
	 *
	 * @param array $overrides Fields to override.
	 */
	private function charge_fixture( array $overrides = [] ): array {
		return array_merge(
			[
				'id'              => 'ch_test_abc123',
				'object'          => 'charge',
				'amount'          => 1000,
				'amount_refunded' => 1000,
				'currency'        => 'eur',
				'payment_intent'  => 'pi_test_abc123',
				'refunded'        => true,
				'livemode'        => false,
			],
			$overrides
		);
	}

	private function create_provider(): StripePaymentProvider {
		$provider = new StripePaymentProvider(
			$this->get_from_container( TransactionRepository::class ),
			$this->get_from_container( SubscriptionRepository::class )
		);
		$provider->setLogger( $this->createMock( LoggerInterface::class ) );
		$provider->set_encryption( $this->get_from_container( EncryptionService::class ) );

		// Inject a real StripeClient per mode, wired to our fake HTTP client. Distinct keys let tests
		// assert which mode's client made a request.
		$ref = new ReflectionProperty( StripePaymentProvider::class, 'clients' );
		$ref->setAccessible( true );
		$ref->setValue(
			$provider,
			[
				'test' => new StripeClient( self::TEST_KEY ),
				'live' => new StripeClient( self::LIVE_KEY ),
			]
		);

		return $provider;
	}

	/**
	 * Inserts a donor and loads it back, so every field is set as on a real donor.
	 */
	private function create_donor( array $data ): DonorEntity {
		$donors = $this->get_from_container( DonorRepository::class );
		return $donors->get( $donors->insert( new DonorEntity( $data ) ) );
	}

	/**
	 * Returns the API key the most recent request was authenticated with.
	 */
	private function last_request_key(): string {
		foreach ( $this->http_client->get_last_request()['headers'] ?? [] as $header ) {
			if ( str_starts_with( $header, 'Authorization: Bearer ' ) ) {
				return substr( $header, \strlen( 'Authorization: Bearer ' ) );
			}
		}
		return '';
	}

	/**
	 * Builds a webhook request carrying a signed Stripe event.
	 *
	 * @param bool   $livemode    The event's livemode flag.
	 * @param string $secret      The secret to sign the payload with.
	 * @param string $type        The event type.
	 * @param string $object_id   The id of the event's data object.
	 * @param string $object_type The object type of the event's data object.
	 */
	private function signed_webhook_request( bool $livemode, string $secret, string $type = 'checkout.session.completed', string $object_id = 'cs_abc123', string $object_type = 'checkout.session' ): WP_REST_Request {
		$payload   = (string) wp_json_encode(
			[
				'id'       => 'evt_abc123',
				'object'   => 'event',
				'type'     => $type,
				'livemode' => $livemode,
				'data'     => [
					'object' => [
						'id'     => $object_id,
						'object' => $object_type,
					],
				],
			]
		);
		$timestamp = time();
		$signature = hash_hmac( 'sha256', "{$timestamp}.{$payload}", $secret );

		$request = new WP_REST_Request( 'POST', '/kudos/v1/payment/webhook/stripe' );
		$request->set_body( $payload );
		$request->set_header( 'stripe_signature', "t={$timestamp},v1={$signature}" );

		return $request;
	}

	/**
	 * Stores webhook secrets for both modes and sets the site's current mode.
	 *
	 * @param string $current_mode The site's current API mode.
	 */
	private function configure_webhooks( string $current_mode ): void {
		update_option( StripePaymentProvider::SETTING_API_MODE, $current_mode );
		update_option(
			StripePaymentProvider::SETTING_WEBHOOK,
			[
				'test' => [ 'secret' => self::TEST_SECRET ],
				'live' => [ 'secret' => self::LIVE_SECRET ],
			]
		);
	}

	/**
	 * Creates a payment with default args, returning the result array.
	 *
	 * @param array   $overrides         Payment args to override.
	 * @param ?string $vendor_customer_id Optional Stripe customer ID.
	 */
	private function create_payment_fixture( array $overrides = [], ?string $vendor_customer_id = null ): array {
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container( TransactionRepository::class );

		$campaign    = new CampaignEntity( [ 'title' => 'Save the Whales' ] );
		$campaign_id = $this->get_from_container( CampaignRepository::class )->insert( $campaign );

		$transaction    = new TransactionEntity( [ 'title' => 'Test', 'campaign_id' => $campaign_id ] );
		$transaction_id = $transactions->insert( $transaction );
		$transaction    = $transactions->get( $transaction_id );

		$args = array_merge(
			[
				'value'               => 10,
				'currency'            => 'EUR',
				'recurring'           => 'false',
				'recurring_frequency' => '',
				'recurring_length'    => 0,
				'return_url'          => 'https://example.com',
				'campaign_id'         => $campaign_id,
				'email'               => 'donor@example.com',
				'name'                => 'Jane Donor',
			],
			$overrides
		);

		$checkout_url = $this->provider->create_payment( $args, $transaction, $vendor_customer_id );

		return [
			'transaction_id' => $transaction_id,
			'transaction'    => $transactions->get( $transaction_id ),
			'checkout_url'   => $checkout_url,
		];
	}

	/**
	 * Returns a minimal Checkout Session response array, mergeable with overrides.
	 *
	 * @param array $overrides Fields to override.
	 */
	private function session_fixture( array $overrides = [] ): array {
		return array_merge(
			[
				'id'             => 'cs_test_abc123',
				'object'         => 'checkout.session',
				'created'        => 1700000000,
				'url'            => 'https://checkout.stripe.com/pay/cs_test_abc123',
				'status'         => 'open',
				'payment_status' => 'unpaid',
				'payment_intent' => null,
				'subscription'   => null,
				'livemode'       => false,
				'mode'           => 'payment',
				'metadata'       => [],
			],
			$overrides
		);
	}

	/**
	 * Returns a minimal Invoice response array for a subscription cycle, mergeable with overrides.
	 *
	 * @param array $overrides Fields to override.
	 */
	private function invoice_fixture( array $overrides = [] ): array {
		return array_merge(
			[
				'id'             => 'in_test_abc123',
				'object'         => 'invoice',
				'billing_reason' => 'subscription_cycle',
				'currency'       => 'eur',
				'amount_paid'    => 1000,
				'livemode'       => false,
				'customer'       => 'cus_test_abc123',
				'payments'       => $this->payments_list(),
				'parent'         => [
					'type'                 => 'subscription_details',
					'subscription_details' => [
						'subscription' => 'sub_test_abc123',
					],
				],
			],
			$overrides
		);
	}

	/**
	 * Returns an expanded invoice `payments` list object exposing a PaymentIntent, as the SDK
	 * would deserialize it from a retrieve with `expand: ['payments']`.
	 *
	 * @param string $payment_intent The PaymentIntent id the payment resolves to.
	 */
	private function payments_list( string $payment_intent = 'pi_test_abc123' ): array {
		return [
			'object'   => 'list',
			'has_more' => false,
			'data'     => [
				[
					'id'      => 'inpay_test_abc123',
					'object'  => 'invoice_payment',
					'status'  => 'paid',
					'payment' => [
						'type'           => 'payment_intent',
						'payment_intent' => $payment_intent,
					],
				],
			],
		];
	}
}