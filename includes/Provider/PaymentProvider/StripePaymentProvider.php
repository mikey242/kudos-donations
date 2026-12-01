<?php
/**
 * Stripe payment provider.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 *
 * @phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Provider\PaymentProvider;

use IseardMedia\Kudos\Domain\Entity\DonorEntity;
use IseardMedia\Kudos\Domain\Entity\SubscriptionEntity;
use IseardMedia\Kudos\Domain\Entity\TransactionEntity;
use IseardMedia\Kudos\Domain\Repository\SubscriptionRepository;
use IseardMedia\Kudos\Domain\Repository\TransactionRepository;
use IseardMedia\Kudos\Enum\FieldType;
use IseardMedia\Kudos\Enum\PaymentStatus;
use IseardMedia\Kudos\Helper\Localization;
use IseardMedia\Kudos\Helper\Utils;
use IseardMedia\Kudos\Notice\Notice;
use IseardMedia\Kudos\Notice\NoticeManager;
use IseardMedia\Kudos\ThirdParty\Stripe\Capability;
use IseardMedia\Kudos\ThirdParty\Stripe\Checkout\Session;
use IseardMedia\Kudos\ThirdParty\Stripe\Event;
use IseardMedia\Kudos\ThirdParty\Stripe\Exception\ApiErrorException;
use IseardMedia\Kudos\ThirdParty\Stripe\Exception\SignatureVerificationException;
use IseardMedia\Kudos\ThirdParty\Stripe\Exception\UnexpectedValueException;
use IseardMedia\Kudos\ThirdParty\Stripe\Invoice;
use IseardMedia\Kudos\ThirdParty\Stripe\Stripe;
use IseardMedia\Kudos\ThirdParty\Stripe\StripeClient;
use IseardMedia\Kudos\ThirdParty\Stripe\Subscription;
use IseardMedia\Kudos\ThirdParty\Stripe\Webhook;
use WP_REST_Request;
use WP_REST_Response;

class StripePaymentProvider extends AbstractPaymentProvider {
	public const SETTING_CACHE                  = '_kudos_vendor_stripe_cache';
	public const SETTING_API_MODE               = '_kudos_vendor_stripe_api_mode';
	public const SETTING_API_KEY_TEST           = '_kudos_vendor_stripe_api_key_test';
	public const SETTING_API_KEY_LIVE           = '_kudos_vendor_stripe_api_key_live';
	public const SETTING_API_KEY_ENCRYPTED_TEST = '_kudos_vendor_stripe_api_key_encrypted_test';
	public const SETTING_API_KEY_ENCRYPTED_LIVE = '_kudos_vendor_stripe_api_key_encrypted_live';
	public const SETTING_WEBHOOK                = '_kudos_vendor_stripe_webhook';

	/**
	 * Action Scheduler hook for checkout.session.async_payment_failed events.
	 */
	public const HOOK_PAYMENT_FAILED = 'kudos_stripe_handle_payment_failed';

	private const CAPABILITY_LABELS = [
		'blik_payments'              => 'BLIK',
		'card_payments'              => 'Card',
		'link_payments'              => 'Link',
		'ideal_payments'             => 'iDEAL',
		'sepa_debit_payments'        => 'SEPA Direct Debit',
		'bancontact_payments'        => 'Bancontact',
		'transfers'                  => 'Bank Transfers',
		'klarna_payments'            => 'Klarna',
		'sofort_payments'            => 'Sofort',
		'giropay_payments'           => 'Giropay',
		'eps_payments'               => 'EPS',
		'p24_payments'               => 'Przelewy24',
		'afterpay_clearpay_payments' => 'Afterpay / Clearpay',
		'acss_debit_payments'        => 'Pre-authorized debits (CA)',
		'bacs_debit_payments'        => 'BACS Direct Debit',
		'au_becs_debit_payments'     => 'BECS Direct Debit (AU)',
		'boleto_payments'            => 'Boleto',
		'fpx_payments'               => 'FPX',
		'grabpay_payments'           => 'GrabPay',
		'oxxo_payments'              => 'OXXO',
		'alipay_payments'            => 'Alipay',
		'paynow_payments'            => 'PayNow',
		'promptpay_payments'         => 'PromptPay',
		'pix_payments'               => 'Pix',
		'konbini_payments'           => 'Konbini',
		'revolut_pay_payments'       => 'Revolut Pay',
		'amazon_pay_payments'        => 'Amazon Pay',
		'twint_payments'             => 'TWINT',
	];

	/**
	 * Currencies Stripe expects in whole units rather than the smallest sub-unit.
	 *
	 * @link https://docs.stripe.com/currencies#zero-decimal
	 */
	private const ZERO_DECIMAL_CURRENCIES = [ 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ];

	/**
	 * Zero-decimal currencies Stripe still expects as two-decimal amounts for backwards
	 * compatibility, where the decimal part must always be 00.
	 *
	 * @link https://docs.stripe.com/currencies#special-cases
	 */
	private const WHOLE_UNIT_TWO_DECIMAL_CURRENCIES = [ 'ISK', 'UGX' ];

	/**
	 * Clients keyed by API mode, so objects from either mode can be fetched regardless of the
	 * site's current mode.
	 *
	 * @var array<string, StripeClient>
	 */
	private array $clients = [];
	private SubscriptionRepository $subscription_repository;

	/**
	 * StripePaymentProvider constructor.
	 *
	 * @param TransactionRepository  $transaction_repository The transaction repository.
	 * @param SubscriptionRepository $subscription_repository The subscription repository.
	 */
	public function __construct( TransactionRepository $transaction_repository, SubscriptionRepository $subscription_repository ) {
		$this->transaction_repository  = $transaction_repository;
		$this->subscription_repository = $subscription_repository;
	}

	/**
	 * Returns a StripeClient initialised with the given mode's decrypted key, or null if no key
	 * is stored for that mode. Memorised per mode for the lifetime of the request.
	 *
	 * @param string|null $mode The API mode, or null for the current one.
	 */
	private function get_client( ?string $mode = null ): ?StripeClient {
		if ( ! \in_array( $mode, [ 'test', 'live' ], true ) ) {
			$mode = $this->get_api_mode();
		}
		if ( isset( $this->clients[ $mode ] ) ) {
			return $this->clients[ $mode ];
		}
		$key = $this->get_api_key( $mode );
		if ( ! $key ) {
			return null;
		}
		$this->clients[ $mode ] = new StripeClient( $key );
		return $this->clients[ $mode ];
	}

	/**
	 * {@inheritDoc}
	 *
	 * Adds the SDK-level configuration on top of the shared hook registration. The API client
	 * itself is built lazily in get_client(), so nothing here reads a key or connects.
	 */
	protected function on_init(): void {
		add_action( self::HOOK_PAYMENT_FAILED, [ $this, 'handle_payment_failed' ] );
		Localization::add_admin( 'stripeWebhookUrl', static::get_webhook_url() );
		Stripe::setEnableTelemetry( false );
		Stripe::setLogger( $this->get_logger() );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_name(): string {
		return 'Stripe';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_slug(): string {
		return 'stripe';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_icon_svg(): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" xml:space="preserve" viewBox="0 0 400 400"><path d="M0 0h400v400H0z" style="fill-rule:evenodd;clip-rule:evenodd;fill:#635bff"/><path d="M184.4 155.5c0-9.4 7.7-13.1 20.5-13.1 18.4 0 41.6 5.6 60 15.5v-56.8C244.8 93.1 225 90 205 90c-49.1 0-81.7 25.6-81.7 68.4 0 66.7 91.9 56.1 91.9 84.9 0 11.1-9.7 14.7-23.2 14.7-20.1 0-45.7-8.2-66-19.3v57.5c22.5 9.7 45.2 13.8 66 13.8 50.3 0 84.9-24.9 84.9-68.2-.4-72-92.5-59.2-92.5-86.3" style="fill-rule:evenodd;clip-rule:evenodd;fill:#fff"/></svg>';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_cache_setting(): string {
		return self::SETTING_CACHE;
	}

	/**
	 * Handles the saving of the test and live API keys.
	 *
	 * @param string $value The new value.
	 * @param string $_old_value The previous value.
	 * @param string $option The option name.
	 */
	public function handle_key_update( string $value, string $_old_value, string $option ): string {
		$mode             = ( self::SETTING_API_KEY_LIVE === $option ) ? 'live' : 'test';
		$encrypted_option = \constant( 'self::SETTING_API_KEY_ENCRYPTED_' . strtoupper( $mode ) );

		if ( ! $value ) {
			update_option( $encrypted_option, '' );
			$this->clear_mode_data( $mode );
			return $value;
		}

		if ( ! preg_match( '/^[rs]k_' . $mode . '_/', $value ) ) {
			$this->get_logger()->error( 'Invalid Stripe API key: must start with "rk_' . $mode . '_" or "sk_' . $mode . '_".' );
			return $_old_value;
		}

		$this->maybe_activate_mode( $mode );

		return $this->save_encrypted_key( $value, $encrypted_option );
	}

	/**
	 * {@inheritDoc}
	 */
	public function refresh(): bool {
		$key = $this->get_api_key();

		if ( ! $key ) {
			return false;
		}

		$this->register_webhook();

		$mode           = $this->get_api_mode();
		$cache          = (array) get_option( self::SETTING_CACHE, [] );
		$cache[ $mode ] = [
			'methods'   => $this->get_payment_methods(),
			'recurring' => true, // Stripe subscriptions are available to all accounts.
		];
		update_option( self::SETTING_CACHE, $cache );

		return true;
	}

	/**
	 * Clears the cached payment methods and webhook registration for the given mode.
	 *
	 * The counterpart to refresh(): call this when a mode's key is removed.
	 *
	 * @param string $mode The API mode ('test' or 'live').
	 */
	private function clear_mode_data( string $mode ): void {
		$cache          = (array) get_option( self::SETTING_CACHE, [] );
		$cache[ $mode ] = [];
		update_option( self::SETTING_CACHE, $cache );

		$webhook = (array) get_option( self::SETTING_WEBHOOK, [] );
		unset( $webhook[ $mode ] );
		update_option( self::SETTING_WEBHOOK, $webhook );
	}

	/**
	 * Converts a frequency string (e.g. '1 month', '3 months', '12 months')
	 * into a Stripe recurring interval array.
	 *
	 * @param string $frequency The frequency string.
	 * @return array{interval: string, interval_count: int}
	 */
	private function parse_frequency( string $frequency ): array {
		$parts = explode( ' ', trim( $frequency ) );
		$count = (int) $parts[0];
		return [
			'interval'       => isset( $parts[1] ) ? rtrim( $parts[1], 's' ) : 'month',
			'interval_count' => $count > 0 ? $count : 1,
		];
	}

	/**
	 * Converts a decimal amount into the integer amount Stripe expects for the given currency.
	 *
	 * @param float  $value    The amount in major units (e.g. 10.50).
	 * @param string $currency The ISO currency code.
	 */
	private function to_stripe_amount( float $value, string $currency ): int {
		$currency = strtoupper( $currency );
		if ( \in_array( $currency, self::ZERO_DECIMAL_CURRENCIES, true ) ) {
			return (int) round( $value );
		}
		if ( \in_array( $currency, self::WHOLE_UNIT_TWO_DECIMAL_CURRENCIES, true ) ) {
			return (int) round( $value ) * 100;
		}
		return (int) round( $value * 100 );
	}

	/**
	 * Converts an integer amount from Stripe back into a decimal amount in major units.
	 *
	 * @param int    $amount   The amount as returned by Stripe.
	 * @param string $currency The ISO currency code.
	 */
	private function from_stripe_amount( int $amount, string $currency ): float {
		if ( \in_array( strtoupper( $currency ), self::ZERO_DECIMAL_CURRENCIES, true ) ) {
			return (float) $amount;
		}
		return round( $amount / 100, 2 );
	}

	/**
	 * Creates a local subscription entity linked to the given Stripe subscription ID.
	 *
	 * @param TransactionEntity $transaction The initial transaction.
	 * @param string            $stripe_subscription_id The Stripe subscription ID.
	 * @param string            $frequency The frequency string (e.g. '1 month').
	 * @param int               $years How many years the subscription should run (0 = indefinite).
	 * @return int|false The new subscription entity ID, or false on failure.
	 */
	private function create_subscription( TransactionEntity $transaction, string $stripe_subscription_id, string $frequency, int $years ) {
		$subscription_entity = $this->subscription_repository->new_entity(
			[
				'frequency'              => $frequency,
				'years'                  => $years ? $years : null,
				'value'                  => $transaction->value,
				'currency'               => $transaction->currency,
				'transaction_id'         => $transaction->id,
				'donor_id'               => $transaction->donor_id,
				'campaign_id'            => $transaction->campaign_id,
				'vendor'                 => self::get_slug(),
				'status'                 => Subscription::STATUS_ACTIVE,
				'vendor_subscription_id' => $stripe_subscription_id,
				'vendor_customer_id'     => $transaction->vendor_customer_id,
			]
		);

		$subscription_id = $this->subscription_repository->insert( $subscription_entity );

		if ( false === $subscription_id ) {
			$this->get_logger()->error( 'Failed to insert Stripe subscription entity.', [ 'transaction_id' => $transaction->id ] );
			return false;
		}

		$this->get_logger()->info(
			'Stripe subscription entity created.',
			[
				'subscription_id'        => $subscription_id,
				'stripe_subscription_id' => $stripe_subscription_id,
			]
		);

		return $subscription_id;
	}

	/**
	 * Caps a fixed-term subscription so Stripe stops billing after the requested number of years.
	 *
	 * The cancellation date is placed exactly on a billing period boundary, counted from the
	 * subscription's own billing cycle anchor. A date that falls mid-period makes Stripe shorten
	 * the final period and bill a prorated amount for it, which cannot be disabled when the date
	 * is more than one period away.
	 *
	 * @link https://docs.stripe.com/billing/subscriptions/cancel#custom-cancel-date
	 *
	 * @param string      $subscription_id The Stripe subscription ID.
	 * @param int         $years           How many years the subscription should run (0 = indefinite).
	 * @param string|null $mode            The API mode the subscription belongs to, or null for the current one.
	 */
	private function cap_subscription_duration( string $subscription_id, int $years, ?string $mode ): void {
		if ( $years <= 0 ) {
			return;
		}

		$client = $this->get_client( $mode );
		if ( null === $client ) {
			return;
		}

		try {
			$subscription = $client->subscriptions->retrieve( $subscription_id );
			$anchor       = (int) ( $subscription->billing_cycle_anchor ?? 0 );
			if ( $anchor <= 0 ) {
				$this->get_logger()->error( 'Stripe subscription has no billing cycle anchor, cannot cap its duration.', [ 'stripe_subscription_id' => $subscription_id ] );
				return;
			}
			$cancel_at = self::add_years_to_anchor( $anchor, $years );

			$client->subscriptions->update( $subscription_id, [ 'cancel_at' => $cancel_at ] );
			$this->get_logger()->info(
				'Stripe subscription capped.',
				[
					'stripe_subscription_id' => $subscription_id,
					'years'                  => $years,
					'cancel_at'              => $cancel_at,
				]
			);
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error(
				'Could not set cancellation date on Stripe subscription.',
				[
					'error'                  => $e->getMessage(),
					'stripe_subscription_id' => $subscription_id,
				]
			);
		}
	}

	/**
	 * Adds whole years to a billing cycle anchor the way Stripe advances billing periods: in UTC,
	 * keeping the time of day, and clamping to the end of the month when the anchor day does not
	 * exist in the target month (a 29 February anchor lands on 28 February).
	 *
	 * Every frequency Kudos offers (1, 3 and 12 months) divides a year evenly, so the result is
	 * always the end of a billing period.
	 *
	 * @param int $anchor The billing cycle anchor (Unix seconds).
	 * @param int $years  The number of years to add.
	 */
	private static function add_years_to_anchor( int $anchor, int $years ): int {
		[ $year, $month, $day, $hour, $minute, $second ] = array_map( 'intval', explode( ' ', gmdate( 'Y n j G i s', $anchor ) ) );

		$year         += $years;
		$days_in_month = (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) );

		return gmmktime( $hour, $minute, $second, $month, min( $day, $days_in_month ), $year );
	}

	/**
	 * Fetches payment method capabilities from the Stripe account.
	 *
	 * @return array<int, array{id: string, description: string, status: string}>
	 */
	private function get_payment_methods(): array {
		$client = $this->get_client();
		if ( null === $client ) {
			return [];
		}

		try {
			$account      = $client->accounts->retrieve();
			$capabilities = $account->capabilities->toArray();
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->warning( 'Could not fetch Stripe account capabilities.', [ 'error' => $e->getMessage() ] );
			return [];
		}

		$methods = [];
		foreach ( $capabilities as $key => $status ) {
			if ( Capability::STATUS_ACTIVE === $status ) {
				$methods[] = [
					'id'          => $key,
					'description' => self::CAPABILITY_LABELS[ $key ] ?? '',
					'status'      => (string) $status,
				];
			}
		}

		return $methods;
	}

	/**
	 * Returns the webhook signing secret for the given (or current) API mode.
	 *
	 * Endpoints are registered per mode: a test endpoint cannot verify live events.
	 *
	 * @param string|null $mode The API mode, or null for the current one.
	 */
	private function get_webhook_secret( ?string $mode = null ): string {
		$mode    = $mode ?? $this->get_api_mode();
		$webhook = (array) get_option( self::SETTING_WEBHOOK, [] );
		$stored  = isset( $webhook[ $mode ] ) ? (array) $webhook[ $mode ] : [];
		return (string) ( $stored['secret'] ?? '' );
	}

	/**
	 * Attempts to auto-register a Stripe webhook endpoint and store the signing secret.
	 * If registration fails (e.g. insufficient key permissions), stores an admin notice
	 * directing the user to configure it manually.
	 */
	private function register_webhook(): void {
		$mode = $this->get_api_mode();
		if ( '' !== $this->get_webhook_secret( $mode ) ) {
			return;
		}

		$client = $this->get_client( $mode );
		if ( null === $client ) {
			return;
		}

		$webhook_url = static::get_webhook_url();

		$this->delete_endpoints_for_url( $client, $webhook_url );

		try {
			$endpoint = $client->webhookEndpoints->create(
				[
					'url'            => $webhook_url,
					'enabled_events' => [
						'checkout.session.completed',
						'checkout.session.expired',
						'checkout.session.async_payment_succeeded',
						'checkout.session.async_payment_failed',
						'invoice.payment_succeeded',
						'customer.subscription.deleted',
						'charge.refunded',
					],
				]
			);

			$webhook          = (array) get_option( self::SETTING_WEBHOOK, [] );
			$webhook[ $mode ] = [
				'secret'      => $endpoint->secret,
				'endpoint_id' => $endpoint->id,
			];
			update_option( self::SETTING_WEBHOOK, $webhook );

			$this->get_logger()->info(
				'Stripe webhook endpoint registered.',
				[
					'endpoint_id' => $endpoint->id,
					'mode'        => $mode,
				]
			);
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->warning( 'Could not auto-register Stripe webhook endpoint.', [ 'error' => $e->getMessage() ] );
			NoticeManager::add_notice(
				new Notice(
					'stripe-webhook-registration-failed',
					\sprintf(
						// translators: %1$s is the webhook URL. %2$s is the admin URL.
						__( 'Stripe webhook could not be registered automatically. Add <code>%1$s</code> as a webhook endpoint in your <a href="https://dashboard.stripe.com/webhooks">Stripe Dashboard</a>, then paste the signing secret into the <a href="%2$s">Stripe settings</a>.', 'kudos-donations' ),
						esc_url( $webhook_url ),
						esc_url( admin_url( 'admin.php?page=kudos-settings&tab=payment&panel=webhook' ) ),
					),
					Notice::WARNING,
					true
				)
			);
		}
	}

	/**
	 * Deletes any webhook endpoints registered for the given URL.
	 *
	 * @param StripeClient $client      The client for the mode whose endpoints are being replaced.
	 * @param string       $webhook_url The endpoint URL to match.
	 */
	private function delete_endpoints_for_url( StripeClient $client, string $webhook_url ): void {
		try {
			$endpoints = $client->webhookEndpoints->all( [ 'limit' => 100 ] );
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->warning( 'Could not list Stripe webhook endpoints.', [ 'error' => $e->getMessage() ] );
			return;
		}

		foreach ( $endpoints->data as $endpoint ) {
			if ( $webhook_url !== $endpoint->url ) {
				continue;
			}
			try {
				$client->webhookEndpoints->delete( $endpoint->id );
				$this->get_logger()->info( 'Deleted stale Stripe webhook endpoint.', [ 'endpoint_id' => $endpoint->id ] );
			} catch ( ApiErrorException $e ) {
				$this->get_logger()->warning(
					'Could not delete Stripe webhook endpoint.',
					[
						'error'       => $e->getMessage(),
						'endpoint_id' => $endpoint->id,
					]
				);
			}
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function cancel_subscription( SubscriptionEntity $subscription ): bool {
		if ( empty( $subscription->vendor_subscription_id ) ) {
			return false;
		}

		// Subscriptions carry no mode of their own; it is inherited from the first payment.
		$first_id = $subscription->transaction_id ?? null;
		$first    = null !== $first_id ? $this->transaction_repository->get( $first_id ) : null;
		$client   = $this->get_client( $first->mode ?? null );
		if ( null === $client ) {
			return false;
		}

		try {
			$result = $client->subscriptions->cancel( $subscription->vendor_subscription_id );
			$this->get_logger()->info( 'Stripe subscription cancelled.', [ 'vendor_subscription_id' => $subscription->vendor_subscription_id ] );
			return Subscription::STATUS_CANCELED === $result->status;
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error( 'Error cancelling Stripe subscription.', [ 'error' => $e->getMessage() ] );
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function create_customer( string $email, string $name ) {
		$client = $this->get_client();
		if ( null === $client ) {
			return false;
		}
		try {
			return $client->customers->create(
				[
					'name'        => $name,
					'email'       => $email,
					'description' => __( 'Kudos Donations Donor', 'kudos-donations' ),
				]
			);
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->critical( $e->getMessage() );
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function update_customer( DonorEntity $donor ): bool {
		if ( ! $donor->vendor_customer_id ) {
			return false;
		}

		$client = $this->get_client( $donor->mode );
		if ( null === $client ) {
			return false;
		}

		try {
			$client->customers->update(
				$donor->vendor_customer_id,
				[
					'email' => $donor->email,
					'name'  => $donor->name ?? '',
				]
			);
			return true;
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error(
				'Error updating Stripe customer.',
				[
					'vendor_customer_id' => $donor->vendor_customer_id,
					'error'              => $e->getMessage(),
				]
			);
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function create_payment( array $payment_args, TransactionEntity $transaction, ?string $vendor_customer_id = null ) {
		$client = $this->get_client();
		if ( null === $client ) {
			return false;
		}

		$currency = (string) $payment_args['currency'];

		$price_data = [
			'currency'     => strtolower( $currency ),
			'unit_amount'  => $this->to_stripe_amount( \floatval( $payment_args['value'] ), $currency ),
			'product_data' => [
				'name' => $this->get_donation_name( $transaction ),
			],
		];

		$is_recurring = 'true' === ( $payment_args['recurring'] ?? '' );
		if ( $is_recurring ) {
			$price_data['recurring'] = $this->parse_frequency( (string) ( $payment_args['recurring_frequency'] ?? '1 month' ) );
		}

		$session_args = [
			'mode'        => $is_recurring ? Session::MODE_SUBSCRIPTION : Session::MODE_PAYMENT,
			'submit_type' => Session::SUBMIT_TYPE_DONATE,
			'line_items'  => [
				[
					'price_data' => $price_data,
					'quantity'   => 1,
				],
			],
			'success_url' => (string) $payment_args['return_url'],
			'cancel_url'  => (string) $payment_args['return_url'],
			'metadata'    => [
				'transaction_id'      => (string) $transaction->id,
				'campaign_id'         => (string) $payment_args['campaign_id'],
				'email'               => (string) $payment_args['email'],
				'name'                => (string) $payment_args['name'],
				'recurring_frequency' => (string) ( $payment_args['recurring_frequency'] ?? '' ),
				'recurring_length'    => (string) ( $payment_args['recurring_length'] ?? '0' ),
			],
		];

		if ( null !== $vendor_customer_id ) {
			$session_args['customer'] = $vendor_customer_id;
		}

		try {
			$session = $client->checkout->sessions->create( $session_args );

			$transaction->checkout_url       = $session->url;
			$transaction->vendor_payment_id  = $session->id;
			$transaction->vendor_customer_id = $vendor_customer_id;
			$this->transaction_repository->update( $transaction );

			$this->get_logger()->info(
				'New Stripe Checkout Session created.',
				[
					'transaction_id' => $transaction->id,
					'session_id'     => $session->id,
				]
			);

			return $session->url ?? false;
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error( 'Error creating Stripe Checkout Session', [ 'error' => $e->getMessage() ] );
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function refund( int $entity_id ): bool {
		/** @var TransactionEntity|null $transaction */
		$transaction = $this->transaction_repository->get( $entity_id );
		if ( null === $transaction || null === $transaction->vendor_payment_id ) {
			return false;
		}

		$client = $this->get_client( $transaction->mode );
		if ( null === $client ) {
			return false;
		}

		try {
			$refund = $client->refunds->create( [ 'payment_intent' => $transaction->vendor_payment_id ] );

			$this->get_logger()->info(
				'Stripe refund created.',
				[
					'status'         => $refund->status,
					'payment_intent' => $transaction->vendor_payment_id,
				]
			);
			return \in_array( $refund->status, [ 'succeeded', 'pending' ], true );
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error( 'Error creating Stripe refund', [ 'error' => $e->getMessage() ] );
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function rest_webhook( WP_REST_Request $request ): WP_REST_Response {
		$payload    = (string) $request->get_body();
		$sig_header = $request->get_header( 'stripe_signature' );

		$data   = json_decode( $payload, true );
		$mode   = \is_array( $data ) && ! empty( $data['livemode'] ) ? 'live' : 'test';
		$secret = $this->get_webhook_secret( $mode );

		if ( ! $secret ) {
			$this->get_logger()->error( 'Stripe webhook secret not configured.', [ 'mode' => $mode ] );
			return $this->webhook_error( 'Webhook secret not configured.' );
		}

		try {
			$event = Webhook::constructEvent( $payload, $sig_header, $secret );
		} catch ( SignatureVerificationException | UnexpectedValueException $e ) {
			// Stripe's message distinguishes a bad signature from a malformed payload.
			$this->get_logger()->warning(
				'Stripe webhook rejected.',
				[
					'error' => $e->getMessage(),
					'mode'  => $mode,
				]
			);
			return $this->webhook_error( 'Webhook could not be verified.' );
		}

		$this->get_logger()->info(
			'Stripe webhook received.',
			[
				'type' => $event->type,
				'mode' => $mode,
			]
		);

		// These events are re-fetched from Stripe and synced by handle_status_change().
		$status_change_events = [
			Event::CHECKOUT_SESSION_COMPLETED,
			Event::CHECKOUT_SESSION_EXPIRED,
			Event::CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED,
			Event::INVOICE_PAYMENT_SUCCEEDED,
			Event::CUSTOMER_SUBSCRIPTION_DELETED,
			Event::CHARGE_REFUNDED,
		];
		if ( \in_array( $event->type, $status_change_events, true ) ) {
			$this->enqueue_status_change_action( $event->data->object->id, $mode );
		} elseif ( Event::CHECKOUT_SESSION_ASYNC_PAYMENT_FAILED === $event->type ) {
			// A failed session looks the same as a pending one when re-fetched, so the (verified)
			// event type itself is what marks the failure.
			Utils::enqueue_async_action(
				self::HOOK_PAYMENT_FAILED,
				[ 'session_id' => $event->data->object->id ],
				'kudos-donations'
			);
		}

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Builds the 400 response for a webhook request that cannot be processed.
	 *
	 * @param string $message The reason, returned to Stripe.
	 */
	private function webhook_error( string $message ): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => false,
				'message' => $message,
			],
			400
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle_status_change( string $vendor_payment_id, ?string $mode = null ): void {
		if ( str_starts_with( $vendor_payment_id, 'in_' ) ) {
			$this->handle_invoice_payment( $vendor_payment_id, $mode );
			return;
		}

		if ( str_starts_with( $vendor_payment_id, 'sub_' ) ) {
			$this->handle_subscription_ended( $vendor_payment_id, $mode );
			return;
		}

		if ( str_starts_with( $vendor_payment_id, 'ch_' ) ) {
			$this->handle_charge_refunded( $vendor_payment_id, $mode );
			return;
		}

		// Already reconciled to its PaymentIntent by a prior run — nothing left to sync.
		if ( str_starts_with( $vendor_payment_id, 'pi_' ) ) {
			return;
		}

		$client = $this->get_client( $mode );
		if ( null === $client ) {
			return;
		}

		try {
			// Expand the invoice payments so subscription sessions expose their PaymentIntent.
			$session = $client->checkout->sessions->retrieve(
				$vendor_payment_id,
				[ 'expand' => [ 'invoice.payments' ] ]
			);
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error(
				'Error retrieving Stripe Checkout Session',
				[
					'error'      => $e->getMessage(),
					'session_id' => $vendor_payment_id,
				]
			);
			return;
		}

		$transaction_id = $session->metadata->transaction_id ?? null;
		if ( null === $transaction_id ) {
			$this->get_logger()->warning( 'No transaction_id in Stripe session metadata', [ 'session_id' => $vendor_payment_id ] );
			return;
		}

		/** @var TransactionEntity|null $transaction */
		$transaction = $this->transaction_repository->get( (int) $transaction_id );
		if ( null === $transaction ) {
			$this->get_logger()->warning(
				'Transaction not found for Stripe session.',
				[
					'transaction_id' => $transaction_id,
					'session_id'     => $vendor_payment_id,
				]
			);
			return;
		}

		// Exit early if already processed.
		if ( ! empty( $transaction->status ) && PaymentStatus::OPEN !== $transaction->status ) {
			$this->get_logger()->debug(
				'Duplicate handle_status_change call. Skipping.',
				[
					'session_id'     => $vendor_payment_id,
					'transaction_id' => $transaction->id,
					'status'         => $transaction->status,
				]
			);
			return;
		}

		if ( Session::STATUS_COMPLETE === $session->status && Session::PAYMENT_STATUS_PAID === $session->payment_status ) {
			$transaction->status = PaymentStatus::PAID;
			$transaction->mode   = $session->livemode ? 'live' : 'test';

			// Record what was actually charged, which can differ from the request after rounding.
			if ( isset( $session->amount_total, $session->currency ) ) {
				$transaction->value = $this->from_stripe_amount( (int) $session->amount_total, (string) $session->currency );
			}

			// Store the PaymentIntent so the id matches the Stripe dashboard and can be refunded
			// directly, falling back to the session id if it cannot be resolved.
			$transaction->vendor_payment_id = $this->get_session_payment_intent( $session ) ?? $session->id;

			$stripe_subscription_id = $session->subscription ?? null;
			if ( $stripe_subscription_id && 'first' === $transaction->sequence_type ) {
				$frequency = (string) ( $session->metadata->recurring_frequency ?? '1 month' );
				$years     = (int) ( $session->metadata->recurring_length ?? 0 );

				$subscription_id = $this->create_subscription( $transaction, $stripe_subscription_id, $frequency, $years );
				if ( false !== $subscription_id ) {
					$transaction->subscription_id = $subscription_id;
				}

				$this->cap_subscription_duration( $stripe_subscription_id, $years, $mode );
			}

			$this->transaction_repository->update( $transaction );
			$this->on_transaction_status_changed( $transaction );
		} elseif ( Session::STATUS_EXPIRED === $session->status ) {
			$transaction->status = PaymentStatus::EXPIRED;
			$this->transaction_repository->update( $transaction );
			$this->on_transaction_status_changed( $transaction );
		}
	}

	/**
	 * Handles a Stripe invoice.payment_succeeded event for recurring subscription charges.
	 *
	 * @param string      $invoice_id The Stripe invoice ID.
	 * @param string|null $mode       The API mode the invoice belongs to, or null for the current one.
	 */
	private function handle_invoice_payment( string $invoice_id, ?string $mode ): void {
		$client = $this->get_client( $mode );
		if ( null === $client ) {
			return;
		}

		try {
			$invoice = $client->invoices->retrieve( $invoice_id, [ 'expand' => [ 'payments' ] ] );
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error(
				'Error retrieving Stripe invoice.',
				[
					'error'      => $e->getMessage(),
					'invoice_id' => $invoice_id,
				]
			);
			return;
		}

		// The initial subscription payment is already handled by checkout.session.completed.
		if ( Invoice::BILLING_REASON_SUBSCRIPTION_CYCLE !== $invoice->billing_reason ) {
			return;
		}

		$payment_intent_id = $this->extract_invoice_payment_intent( $invoice );
		if ( null === $payment_intent_id ) {
			$this->get_logger()->warning( 'No payment intent on Stripe invoice.', [ 'invoice_id' => $invoice_id ] );
			return;
		}

		// Stripe delivers webhooks at least once, so skip payments we have already recorded.
		if ( null !== $this->transaction_repository->find_one_by( [ 'vendor_payment_id' => $payment_intent_id ] ) ) {
			$this->get_logger()->debug( 'Duplicate Stripe invoice webhook. Skipping.', [ 'invoice_id' => $invoice_id ] );
			return;
		}

		$stripe_subscription_id = $invoice->parent->subscription_details->subscription ?? null;
		if ( ! $stripe_subscription_id ) {
			$this->get_logger()->warning( 'No subscription on Stripe invoice.', [ 'invoice_id' => $invoice_id ] );
			return;
		}

		/** @var SubscriptionEntity|null $subscription */
		$subscription = $this->subscription_repository->find_one_by( [ 'vendor_subscription_id' => $stripe_subscription_id ] );
		if ( null === $subscription ) {
			$this->get_logger()->warning( 'No local subscription found for Stripe subscription.', [ 'stripe_subscription_id' => $stripe_subscription_id ] );
			return;
		}

		$transaction = $this->transaction_repository->new_entity(
			[
				'donor_id'           => $subscription->donor_id,
				'campaign_id'        => $subscription->campaign_id,
				'subscription_id'    => $subscription->id,
				'vendor_customer_id' => $invoice->customer,
				'vendor_payment_id'  => $payment_intent_id,
				'vendor'             => self::get_slug(),
				'status'             => PaymentStatus::PAID,
				'value'              => $this->from_stripe_amount( (int) $invoice->amount_paid, (string) $invoice->currency ),
				'currency'           => strtoupper( $invoice->currency ),
				'sequence_type'      => 'recurring',
				'mode'               => $invoice->livemode ? 'live' : 'test',
			]
		);

		$transaction_id = $this->transaction_repository->insert( $transaction );
		if ( false === $transaction_id ) {
			$this->get_logger()->error( 'Failed to insert recurring Stripe transaction.', [ 'invoice_id' => $invoice_id ] );
			return;
		}

		$transaction = $this->transaction_repository->get( $transaction_id );
		if ( null === $transaction ) {
			$this->get_logger()->error( 'Failed to re-fetch inserted recurring transaction.', [ 'transaction_id' => $transaction_id ] );
			return;
		}
		$this->get_logger()->info(
			'Recurring Stripe payment recorded.',
			[
				'transaction_id' => $transaction_id,
				'invoice_id'     => $invoice_id,
			]
		);
		$this->on_transaction_status_changed( $transaction );
	}

	/**
	 * Marks the transaction for a Checkout Session as failed, after a delayed payment method
	 * (e.g. SEPA Direct Debit) was declined.
	 *
	 * @param string $session_id The Stripe Checkout Session ID.
	 */
	public function handle_payment_failed( string $session_id ): void {
		// Unpaid transactions still carry the session id they were created with.
		/** @var TransactionEntity|null $transaction */
		$transaction = $this->transaction_repository->find_one_by( [ 'vendor_payment_id' => $session_id ] );
		if ( null === $transaction ) {
			$this->get_logger()->warning( 'Transaction not found for failed Stripe session.', [ 'session_id' => $session_id ] );
			return;
		}

		if ( PaymentStatus::OPEN !== $transaction->status ) {
			$this->get_logger()->debug(
				'Failed Stripe session already processed. Skipping.',
				[
					'session_id'     => $session_id,
					'transaction_id' => $transaction->id,
					'status'         => $transaction->status,
				]
			);
			return;
		}

		$transaction->status = PaymentStatus::FAILED;
		$this->transaction_repository->update( $transaction );
		$this->get_logger()->info(
			'Stripe delayed payment failed.',
			[
				'session_id'     => $session_id,
				'transaction_id' => $transaction->id,
			]
		);
		$this->on_transaction_status_changed( $transaction );
	}

	/**
	 * Syncs a local subscription after Stripe ends it, whether it reached its fixed term, was
	 * cancelled from the Stripe dashboard, or lapsed after failed payment retries.
	 *
	 * @param string      $stripe_subscription_id The Stripe subscription ID.
	 * @param string|null $mode                   The API mode the subscription belongs to, or null for the current one.
	 */
	private function handle_subscription_ended( string $stripe_subscription_id, ?string $mode ): void {
		/** @var SubscriptionEntity|null $subscription */
		$subscription = $this->subscription_repository->find_one_by( [ 'vendor_subscription_id' => $stripe_subscription_id ] );
		if ( null === $subscription ) {
			$this->get_logger()->warning( 'No local subscription found for Stripe subscription.', [ 'stripe_subscription_id' => $stripe_subscription_id ] );
			return;
		}

		// Already ended locally, e.g. cancelled by the donor through Kudos.
		if ( Subscription::STATUS_ACTIVE !== $subscription->status ) {
			return;
		}

		$client = $this->get_client( $mode );
		if ( null === $client ) {
			return;
		}

		try {
			$stripe_subscription = $client->subscriptions->retrieve( $stripe_subscription_id );
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error(
				'Error retrieving Stripe subscription.',
				[
					'error'                  => $e->getMessage(),
					'stripe_subscription_id' => $stripe_subscription_id,
				]
			);
			return;
		}

		if ( ! \in_array( $stripe_subscription->status, [ Subscription::STATUS_CANCELED, Subscription::STATUS_INCOMPLETE_EXPIRED ], true ) ) {
			return;
		}

		// A subscription that ran until its cap_subscription_duration() date has completed its term.
		$cancel_at = $stripe_subscription->cancel_at ?? null;
		$ended_at  = $stripe_subscription->ended_at ?? null;
		$completed = null !== $cancel_at && null !== $ended_at && $ended_at >= $cancel_at;

		$subscription->status = $completed ? 'completed' : 'cancelled';
		$this->subscription_repository->update( $subscription );

		$this->get_logger()->info(
			'Stripe subscription ended.',
			[
				'subscription_id'        => $subscription->id,
				'stripe_subscription_id' => $stripe_subscription_id,
				'status'                 => $subscription->status,
			]
		);

		if ( ! $completed ) {
			/** This action is documented in includes/Controller/Rest/Subscription.php */
			do_action( 'kudos_subscription_cancelled', $subscription->id, $subscription->donor_id );
		}
	}

	/**
	 * Records a refund against the transaction for the given charge. Handles refunds made through
	 * Kudos as well as those issued from the Stripe dashboard, full or partial.
	 *
	 * @param string      $charge_id The Stripe charge ID.
	 * @param string|null $mode      The API mode the charge belongs to, or null for the current one.
	 */
	private function handle_charge_refunded( string $charge_id, ?string $mode ): void {
		$client = $this->get_client( $mode );
		if ( null === $client ) {
			return;
		}

		try {
			$charge = $client->charges->retrieve( $charge_id );
		} catch ( ApiErrorException $e ) {
			$this->get_logger()->error(
				'Error retrieving Stripe charge.',
				[
					'error'     => $e->getMessage(),
					'charge_id' => $charge_id,
				]
			);
			return;
		}

		$payment_intent_id = (string) ( $charge->payment_intent ?? '' );

		/** @var TransactionEntity|null $transaction */
		$transaction = '' !== $payment_intent_id
			? $this->transaction_repository->find_one_by( [ 'vendor_payment_id' => $payment_intent_id ] )
			: null;
		if ( null === $transaction ) {
			$this->get_logger()->warning(
				'Transaction not found for refunded Stripe charge.',
				[
					'charge_id'      => $charge_id,
					'payment_intent' => $payment_intent_id,
				]
			);
			return;
		}

		$currency = (string) $charge->currency;
		$this->record_refund(
			$transaction,
			$this->from_stripe_amount( (int) $charge->amount_refunded, $currency ),
			$this->from_stripe_amount( (int) $charge->amount - (int) $charge->amount_refunded, $currency )
		);
	}

	/**
	 * Resolves the PaymentIntent id for a completed Checkout Session.
	 *
	 * One-off (payment mode) sessions expose it directly on `payment_intent`. Subscription sessions
	 * have no session-level PaymentIntent — it lives on the first invoice, which the caller expands
	 * onto the session via `invoice.payments`.
	 *
	 * @param Session $session The completed Checkout Session.
	 * @return string|null The PaymentIntent id, or null if none could be resolved.
	 */
	private function get_session_payment_intent( Session $session ): ?string {
		if ( ! empty( $session->payment_intent ) ) {
			return (string) $session->payment_intent;
		}

		if ( isset( $session->invoice ) && $session->invoice instanceof Invoice ) {
			return $this->extract_invoice_payment_intent( $session->invoice );
		}

		return null;
	}

	/**
	 * Extracts the PaymentIntent id from an already-fetched invoice's payments.
	 *
	 * @param Invoice $invoice The invoice, retrieved with `payments` expanded.
	 * @return string|null The PaymentIntent id, or null if none is present.
	 */
	private function extract_invoice_payment_intent( Invoice $invoice ): ?string {
		if ( ! isset( $invoice->payments ) ) {
			return null;
		}

		foreach ( $invoice->payments->data as $invoice_payment ) {
			$payment = $invoice_payment->payment ?? null;
			if ( null !== $payment && ! empty( $payment->payment_intent ) ) {
				return (string) $payment->payment_intent;
			}
		}

		return null;
	}

	/**
	 * Returns the REST schema for a single mode's stored webhook endpoint.
	 */
	private static function get_webhook_schema(): array {
		return [
			'type'       => FieldType::OBJECT,
			'properties' => [
				'secret'      => [ 'type' => FieldType::STRING ],
				'endpoint_id' => [ 'type' => FieldType::STRING ],
			],
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * Stripe cannot confirm payments without a webhook, so going live also needs the live
	 * signing secret, for the cases where auto-registration failed and it has to be pasted in.
	 */
	protected function get_go_live_panel(): ?string {
		$panel = parent::get_go_live_panel();
		if ( null === $panel && '' === $this->get_webhook_secret( 'live' ) ) {
			return 'webhook';
		}
		return $panel;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_settings(): array {
		return [
			self::SETTING_CACHE                  => [
				'type'         => FieldType::OBJECT,
				'show_in_rest' => false,
				'default'      => [],
			],
			self::SETTING_API_MODE               => [
				'type'         => FieldType::STRING,
				'show_in_rest' => true,
				'default'      => 'test',
			],
			self::SETTING_API_KEY_TEST           => [
				'type'         => FieldType::STRING,
				'show_in_rest' => true,
				'default'      => '',
			],
			self::SETTING_API_KEY_LIVE           => [
				'type'         => FieldType::STRING,
				'show_in_rest' => true,
				'default'      => '',
			],
			self::SETTING_API_KEY_ENCRYPTED_TEST => [
				'type'         => FieldType::STRING,
				'show_in_rest' => false,
			],
			self::SETTING_API_KEY_ENCRYPTED_LIVE => [
				'type'         => FieldType::STRING,
				'show_in_rest' => false,
			],
			self::SETTING_WEBHOOK                => [
				'type'         => FieldType::OBJECT,
				'show_in_rest' => [
					'schema' => [
						'type'       => FieldType::OBJECT,
						'properties' => [
							'test' => self::get_webhook_schema(),
							'live' => self::get_webhook_schema(),
						],
					],
				],
				'default'      => [],
			],
		];
	}
}
