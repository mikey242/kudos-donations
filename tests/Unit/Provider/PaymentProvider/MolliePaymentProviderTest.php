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
use IseardMedia\Kudos\Tests\BaseTestCase;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Fake\MockMollieClient;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Fake\MockResponse;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\PendingRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\Requests\CreateCustomerRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\Requests\CreatePaymentRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\Requests\CreateSubscriptionRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\Requests\GetCustomerRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\Requests\GetMandateRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Http\Requests\UpdateCustomerRequest;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\MollieApiClient;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Resources\Customer;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Resources\Mandate;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Resources\Payment;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Resources\Subscription;
use IseardMedia\Kudos\ThirdParty\Mollie\Api\Types\SequenceType;
use IseardMedia\Kudos\Provider\PaymentProvider\MolliePaymentProvider;
use IseardMedia\Kudos\Service\EncryptionService;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerInterface;

/**
 * @covers \IseardMedia\Kudos\Provider\PaymentProvider\MolliePaymentProvider;
 */
class MolliePaymentProviderTest extends BaseTestCase {

	private MockMollieClient $client;
	private MolliePaymentProvider $vendor;

	protected function setUp(): void {
		parent::setUp();

		$this->client = MollieApiClient::fake([
			CreatePaymentRequest::class => MockResponse::resource(Payment::class)->with([
				'id' => 'tr_abc123',
				'_links' => [
					'checkout' => [
						'href' => 'https://mollie.com/checkout/123',
						'type' => 'text/html',
					],
				],
			])->create(),
		], true);

		$this->vendor = $this->create_vendor($this->client);
	}

	/**
	 * Test that create_payment updates a transaction.
	 */
	public function test_creates_payment_successfully(): void {
		$result = $this->create_payment_fixture();

		$this->assertSame('https://mollie.com/checkout/123', $result['checkout_url']);
		$this->assertSame('tr_abc123', $result['transaction']->vendor_payment_id);
	}


	/**
	 * Test that sequence type is set to first for recurring payments.
	 */
	public function test_creates_payment_sets_sequence_type_to_first_for_recurring(): void {
		$this->create_payment_fixture([
			'recurring' => 'true',
			'recurring_frequency' => '1 month',
		]);

		$this->client->assertSent(function (PendingRequest $request) {
			return $request->payload()->get('sequenceType') === SequenceType::FIRST;
		});
	}

	/**
	 * Test that non-recurring payments have a sequence type of oneoff.
	 */
	public function test_creates_payment_sets_sequence_type_to_oneoff_for_non_recurring(): void {
		$this->create_payment_fixture([
			'recurring' => 'false',
		]);

		$this->client->assertSent(function (PendingRequest $request) {
			return $request->payload()->get('sequenceType') === SequenceType::ONEOFF;
		});
	}

	/**
	 * Test that the Mollie payment metadata is created correctly.
	 */
	public function test_creates_payment_includes_expected_metadata(): void {
		$this->create_payment_fixture();

		$this->client->assertSent(function (PendingRequest $request) {
			$meta = $request->payload()->get('metadata');
			return $meta['email'] === 'john.smith@example.com'
				&& $meta['name'] === 'John Smith'
				&& isset($meta['campaign_id'])
				&& isset($meta['transaction_id']);
		});
	}

	/**
	 * Test that customer id is included in payment request.
	 */
	public function test_creates_payment_with_customer_id(): void {
		$this->create_payment_fixture([], 'cst_abc123');

		$this->client->assertSent(function (PendingRequest $request) {
			return $request->payload()->get('customerId') === 'cst_abc123';
		});
	}

	public function test_creates_payment_described_by_campaign_name(): void {
		$this->create_payment_fixture();

		$this->client->assertSent(function (PendingRequest $request) {
			return $request->payload()->get('description') === 'Save the Whales';
		});
	}

	public function test_create_subscription_described_by_campaign_name_and_reference(): void {
		$client = MollieApiClient::fake([
			GetCustomerRequest::class => MockResponse::resource(Customer::class)->with(['id' => 'cst_abc123'])->create(),
			GetMandateRequest::class => MockResponse::resource(Mandate::class)->with(['id' => 'mdt_abc123', 'status' => 'valid'])->create(),
			CreateSubscriptionRequest::class => MockResponse::resource(Subscription::class)->with([
				'id' => 'sub_abc123',
				'status' => 'active',
				'customerId' => 'cst_abc123',
			])->create(),
		], true);
		$vendor = $this->create_vendor($client);

		$campaign_id = $this->get_from_container(CampaignRepository::class)->insert(new CampaignEntity(['title' => 'Save the Whales']));
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container(TransactionRepository::class);
		$transaction_id = $transactions->insert(new TransactionEntity([
			'campaign_id' => $campaign_id,
			'donor_id' => 1,
			'vendor_customer_id' => 'cst_abc123',
			'value' => 10,
			'currency' => 'EUR',
			'mode' => 'test',
		]));

		$subscription_id = $vendor->create_subscription($transactions->get($transaction_id), 'mdt_abc123', '1 month', 0);

		$this->assertIsInt($subscription_id);
		/** @var SubscriptionEntity $subscription */
		$subscription = $this->get_from_container(SubscriptionRepository::class)->get($subscription_id);
		$reference = substr($subscription->title, strpos($subscription->title, '(') + 1, -1);
		$client->assertSent(function (PendingRequest $request) use ($reference) {
			return $request->getRequest() instanceof CreateSubscriptionRequest
				&& $request->payload()->get('description') === 'Save the Whales (' . $reference . ')';
		});
	}

	/**
	 * Test that create_payment returns false if exception thrown by Mollie api.
	 */
	public function test_create_payment_returns_false_on_failure(): void {
		$client = MollieApiClient::fake([
			CreatePaymentRequest::class => MockResponse::unprocessableEntity(),
		]);
		$vendor = $this->create_vendor($client);

		$campaign = new CampaignEntity(['title' => 'Fail campaign']);
		$campaign_id = $this->get_from_container(CampaignRepository::class)->insert($campaign);
		$payment_args = [
			'amount' => [ 'currency' => 'EUR', 'value' => '10.00' ],
			'description' => 'Fail test',
			'recurring' => 'false',
			'recurring_length' => '0',
			'value' => 10,
			'return_url' => 'https://example.com',
			'campaign_id' => $campaign_id,
			'currency' => 'EUR',
			'email' => 'fail@example.com',
			'name' => 'Fail Tester',
		];
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container(TransactionRepository::class);

		$transaction = new TransactionEntity(['title' => 'Failing Transaction']);
		$transaction_id = $transactions->insert($transaction);
		$transaction = $transactions->get($transaction_id);

		$result = $vendor->create_payment($payment_args, $transaction);

		$this->assertFalse($result);
	}

	/**
	 * Test that valid customer is created.
	 */
	public function test_creates_customer(): void {
		$client = MollieApiClient::fake([
			CreateCustomerRequest::class => MockResponse::resource(Customer::class)->create(),
		]);
		$vendor = $this->create_vendor($client);

		$customer = $vendor->create_customer('Jane Doe', 'jane@example.com');

		$this->assertInstanceOf(Customer::class, $customer);
		$client->assertSent(function (PendingRequest $request) {
			return get_class($request->getRequest()) === CreateCustomerRequest::class;
		});
	}

	/**
	 * Test that the customer is updated with the donor's email and name.
	 */
	public function test_updates_customer(): void {
		$client = MollieApiClient::fake([
			UpdateCustomerRequest::class => MockResponse::resource(Customer::class)->create(),
		]);
		$vendor = $this->create_vendor($client);

		$donor = $this->create_donor(['vendor_customer_id' => 'cst_abc123', 'email' => 'new@example.com', 'name' => 'Jane Doe']);

		$this->assertTrue($vendor->update_customer($donor));
		$client->assertSent(function (PendingRequest $request) {
			return get_class($request->getRequest()) === UpdateCustomerRequest::class
				&& str_ends_with($request->getUri(), 'customers/cst_abc123')
				&& $request->payload()->get('email') === 'new@example.com'
				&& $request->payload()->get('name') === 'Jane Doe';
		});
	}

	/**
	 * Test that nothing is sent for a donor without a customer record.
	 */
	public function test_update_customer_returns_false_without_customer_id(): void {
		$client = MollieApiClient::fake([]);
		$vendor = $this->create_vendor($client);

		$this->assertFalse($vendor->update_customer($this->create_donor(['email' => 'new@example.com'])));
		$client->assertSentCount(0);
	}

	/**
	 * Check the response from get_slug is valid.
	 */
	public function test_get_vendor_slug(): void {
		$this->assertSame('mollie', $this->vendor->get_slug());
	}

	/**
	 * Creates a MolliePaymentProvider with the given API client.
	 */
	/**
	 * A fresh install has two steps to do: connect, then go live.
	 */
	public function test_onboarding_steps_on_fresh_install(): void {
		$steps = array_column($this->vendor->get_onboarding_steps(), null, 'id');

		$this->assertSame(['connect', 'golive'], array_keys($steps));
		$this->assertSame('Connect Mollie', $steps['connect']['label']);
		$this->assertStringContainsString('Mollie dashboard', $steps['connect']['description']);
		$this->assertStringContainsString('test donation', $steps['golive']['description']);
		$this->assertFalse($steps['connect']['done']);
		$this->assertSame('apikeys', $steps['connect']['panel']);
		$this->assertFalse($steps['golive']['done']);
		$this->assertSame('apikeys', $steps['golive']['panel']);
	}

	/**
	 * A test key with fetched payment methods completes the connect step on its own.
	 */
	public function test_onboarding_connect_step_done_with_test_key_only(): void {
		update_option(MolliePaymentProvider::SETTING_API_MODE, 'test');
		update_option(MolliePaymentProvider::SETTING_API_KEY_ENCRYPTED_TEST, 'encrypted-test-key');
		update_option(MolliePaymentProvider::SETTING_CACHE, ['test' => ['methods' => [['id' => 'ideal', 'description' => 'iDEAL']]]]);

		$steps = array_column($this->vendor->get_onboarding_steps(), null, 'id');

		$this->assertTrue($steps['connect']['done']);
		$this->assertFalse($steps['golive']['done']);
		$this->assertSame('apikeys', $steps['golive']['panel']);
	}

	/**
	 * A key that fetched no payment methods (e.g. rejected) does not count as connected.
	 */
	public function test_onboarding_connect_step_not_done_without_payment_methods(): void {
		update_option(MolliePaymentProvider::SETTING_API_MODE, 'test');
		update_option(MolliePaymentProvider::SETTING_API_KEY_ENCRYPTED_TEST, 'encrypted-test-key');
		update_option(MolliePaymentProvider::SETTING_CACHE, ['test' => []]);

		$steps = array_column($this->vendor->get_onboarding_steps(), null, 'id');

		$this->assertFalse($steps['connect']['done']);
	}

	/**
	 * With a live key still in test mode, going live points at the mode switch.
	 */
	public function test_onboarding_go_live_points_to_mode_when_live_key_saved(): void {
		update_option(MolliePaymentProvider::SETTING_API_MODE, 'test');
		update_option(MolliePaymentProvider::SETTING_API_KEY_ENCRYPTED_LIVE, 'encrypted-live-key');

		$steps = array_column($this->vendor->get_onboarding_steps(), null, 'id');

		$this->assertFalse($steps['golive']['done']);
		$this->assertSame('apimode', $steps['golive']['panel']);
		$this->assertStringContainsString('live mode', $steps['golive']['description']);
	}

	/**
	 * A live key in live mode completes going live.
	 */
	public function test_onboarding_go_live_done_in_live_mode(): void {
		update_option(MolliePaymentProvider::SETTING_API_MODE, 'live');
		update_option(MolliePaymentProvider::SETTING_API_KEY_ENCRYPTED_LIVE, 'encrypted-live-key');

		$steps = array_column($this->vendor->get_onboarding_steps(), null, 'id');

		$this->assertTrue($steps['golive']['done']);
	}

	private function create_vendor(MockMollieClient $client): MolliePaymentProvider {
		$logger = $this->createMock(LoggerInterface::class);
		$vendor = new MolliePaymentProvider(
			$this->get_from_container(CampaignRepository::class),
			$this->get_from_container(TransactionRepository::class),
			$this->get_from_container(DonorRepository::class),
			$this->get_from_container(SubscriptionRepository::class),
			$client
		);
		$vendor->setLogger($logger);
		// The lazy client reads (and would decrypt) the stored key on first use, so wire
		// encryption just as the container does. No key is stored, so the injected fake client
		// is used as-is.
		$vendor->set_encryption($this->get_from_container(EncryptionService::class));

		return $vendor;
	}

	/**
	 * Inserts a donor and loads it back, so every field is set as on a real donor.
	 */
	private function create_donor(array $data): DonorEntity {
		$donors = $this->get_from_container(DonorRepository::class);
		return $donors->get($donors->insert(new DonorEntity($data)));
	}

	/**
	 * Creates a payment with default values that can be overridden.
	 *
	 * @param array $overrides Values to override.
	 * @param ?string $vendor_customer_id The vendor customer id.
	 */
	private function create_payment_fixture(array $overrides = [], ?string $vendor_customer_id = null): array {
		$default_args = [
			'amount' => [ 'currency' => 'EUR', 'value' => '10.00' ],
			'description' => 'Test donation',
			'recurring' => 'false',
			'recurring_length' => '0',
			'value' => 10,
			'return_url' => 'https://example.com',
			'campaign_id' => null,
			'currency' => 'EUR',
			'email' => 'john.smith@example.com',
			'name' => 'John Smith'
		];
		/** @var TransactionRepository $transactions */
		$transactions = $this->get_from_container(TransactionRepository::class);

		$payment_args = array_merge($default_args, $overrides);

		$campaign = new CampaignEntity(['title' => 'Save the Whales']);
		$campaign_id = $this->get_from_container(CampaignRepository::class)->insert($campaign);

		$payment_args['campaign_id'] = $campaign_id;

		$transaction = new TransactionEntity(['title' => 'Test transaction', 'campaign_id' => $campaign_id]);
		$transaction_id = $transactions->insert($transaction);
		$transaction = $transactions->get($transaction_id);

		$checkout_url = $this->vendor->create_payment($payment_args, $transaction, $vendor_customer_id);

		$updated = $transactions->get($transaction_id);

		return [
			'transaction_id' => $transaction_id,
			'transaction'    => $updated,
			'checkout_url'   => $checkout_url,
		];
	}
}
