<?php
/**
 * Abstract payment provider.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 *
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Provider\PaymentProvider;

use Exception;
use IseardMedia\Kudos\Domain\Entity\TransactionEntity;
use IseardMedia\Kudos\Domain\Repository\TransactionRepository;
use IseardMedia\Kudos\Helper\Utils;
use IseardMedia\Kudos\Notice\Notice;
use IseardMedia\Kudos\Provider\AbstractProvider;
use IseardMedia\Kudos\Service\SettingsService;

/**
 * Base class for all payment providers.
 *
 * Concrete providers must extend this class rather than AbstractProvider directly.
 * All payment lifecycle hooks are fired through the final methods below — call
 * them instead of do_action() so that hook names and signatures stay consistent
 * across providers and cannot be accidentally omitted.
 */
abstract class AbstractPaymentProvider extends AbstractProvider implements PaymentProviderInterface {

	protected TransactionRepository $transaction_repository;

	/**
	 * Returns the option name for this provider's mode-keyed cache.
	 */
	abstract protected function get_cache_setting(): ?string;

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		add_action( 'kudos_' . static::get_slug() . '_handle_status_change', [ $this, 'handle_status_change' ], 10, 2 );
		$this->register_key_hooks();
		$this->on_init();
	}

	/**
	 * Use to run custom init code.
	 */
	protected function on_init(): void {}

	/**
	 * {@inheritDoc}
	 *
	 * Reads the provider's own `SETTING_API_MODE` option, defaulting to test. Providers that
	 * expose no mode setting (e.g. demo) fall through to 'test'.
	 */
	public function get_api_mode(): string {
		$const = static::class . '::SETTING_API_MODE';
		return \defined( $const ) ? (string) get_option( \constant( $const ), 'test' ) : 'test';
	}

	/**
	 * Wires the API-key option hooks: validate/encrypt on save, then refresh the cached vendor
	 * data once the encrypted key lands. Providers that expose no API keys (e.g. demo) define
	 * none of these constants and are simply skipped.
	 */
	private function register_key_hooks(): void {
		foreach ( [ 'LIVE', 'TEST' ] as $mode ) {
			$plain_key     = static::class . '::SETTING_API_KEY_' . $mode;
			$encrypted_key = static::class . '::SETTING_API_KEY_ENCRYPTED_' . $mode;
			if ( \defined( $plain_key ) ) {
				add_filter( 'pre_update_option_' . \constant( $plain_key ), [ $this, 'handle_key_update' ], 10, 3 );
			}
			if ( \defined( $encrypted_key ) ) {
				add_action( 'update_option_' . \constant( $encrypted_key ), [ $this, 'handle_key_updated' ], 10, 2 );
			}
		}
	}

	/**
	 * Validates and persists an updated API key. Overridden by key-based providers; the base
	 * implementation is a no-op passthrough for providers that expose no keys.
	 *
	 * @param string $value      The new (plain) value being saved.
	 * @param string $_old_value The previous value.
	 * @param string $_option    The option name being updated.
	 */
	public function handle_key_update( string $value, string $_old_value, string $_option ): string {
		return $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Returns test-mode and not-ready warnings for the active vendor. Empty during onboarding or
	 * for providers with no cache setting (e.g. demo).
	 */
	public function get_status_notices(): array {
		if ( null === $this->get_cache_setting() || SettingsService::is_onboarding_active() ) {
			return [];
		}

		$notices = [];

		if ( 'test' === $this->get_api_mode() ) {
			$notices[] = new Notice(
				'test-mode',
				\sprintf(
				// translators: 1: payment provider name, 2: URL to provider settings page.
					__( '%1$s is currently in test mode, please <a href="%2$s">switch to live</a> before going to production.', 'kudos-donations' ),
					static::get_name(),
					admin_url( 'admin.php?page=kudos-settings&tab=payment&panel=apimode' )
				),
				Notice::WARNING
			);
		}

		if ( ! $this->is_vendor_ready() ) {
			$notices[] = new Notice(
				'vendor-ready',
				\sprintf(
				// translators: 1: payment provider name, 2: URL to provider settings page.
					__( '%1$s API keys not set or no payment methods found. Please <a href="%2$s">check your settings</a>.', 'kudos-donations' ),
					static::get_name(),
					admin_url( 'admin.php?page=kudos-settings&tab=payment&panel=apikeys' )
				),
				Notice::WARNING
			);
		}

		return $notices;
	}

	/**
	 * Returns provider-specific fields to merge into get_status(). Override in subclasses.
	 *
	 * @param array $data The cached data for the current provider and mode.
	 * @return array{account?: string}
	 */
	protected function get_status_extra( array $data ): array {
		return [];
	}

	/**
	 * Triggers a refresh after the encrypted key option is successfully saved.
	 *
	 * @param string $_old_value Previous option value.
	 * @param string $new_value  New option value (empty when key was cleared).
	 */
	public function handle_key_updated( string $_old_value, string $new_value ): void {
		if ( ! $new_value ) {
			return;
		}
		$this->refresh();
	}

	/**
	 * Returns the decrypted API key for the given mode.
	 *
	 * @param string|null $mode The API mode. Null, or anything but test or live (e.g. a record's empty mode), means the current one.
	 */
	protected function get_api_key( ?string $mode = null ): string {
		if ( ! \in_array( $mode, [ 'test', 'live' ], true ) ) {
			$mode = $this->get_api_mode();
		}

		$option = \constant( static::class . '::SETTING_API_KEY_ENCRYPTED_' . strtoupper( $mode ) );
		return $this->get_decrypted_key( $option, admin_url( 'admin.php?page=kudos-settings&tab=payment&panel=apikeys' ) );
	}

	/**
	 * Returns the cached data stored for the current API mode.
	 */
	private function get_mode_data(): array {
		$setting = $this->get_cache_setting();
		$cache   = $setting ? (array) get_option( $setting, [] ) : [];
		$mode    = $this->get_api_mode();
		return isset( $cache[ $mode ] ) ? (array) $cache[ $mode ] : [];
	}

	/**
	 * Whether the provider has a usable key and payment methods for the current mode.
	 */
	private function is_ready(): bool {
		$stored = (array) ( $this->get_mode_data()['methods'] ?? [] );
		return ! empty( $this->get_api_key() ) && ! empty( $stored );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_status(): array {
		$data    = $this->get_mode_data();
		$stored  = isset( $data['methods'] ) ? (array) $data['methods'] : [];
		$ready   = $this->is_ready();
		$methods = array_map(
			fn( $m ) => [
				'id'    => $m['id'],
				'label' => $m['description'],
			],
			$stored
		);
		return array_merge(
			[
				'ready'     => $ready,
				'recurring' => $ready && ! empty( $data['recurring'] ),
				'methods'   => $methods,
				'steps'     => $this->get_onboarding_steps(),
			],
			$this->get_status_extra( $data )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * The default flow for a key-based provider: connect with any key (a test key is enough to
	 * start trying things out), then go live once the account is verified. Going live covers
	 * every remaining requirement in one step, so the banner stays the same size; its panel
	 * points at the first thing still missing.
	 */
	public function get_onboarding_steps(): array {
		$go_live_panel = $this->get_go_live_panel();

		return [
			[
				'id'          => 'connect',
				'label'       => \sprintf(
					/* translators: %s: Payment provider name (e.g. Mollie). */
					__( 'Connect %s', 'kudos-donations' ),
					static::get_name()
				),
				'done'        => $this->is_connected(),
				'panel'       => 'apikeys',
				'description' => \sprintf(
					/* translators: %s: Payment provider name (e.g. Mollie). */
					__( 'Add a test API key from your %s dashboard to try everything out before going live.', 'kudos-donations' ),
					static::get_name()
				),
			],
			[
				'id'          => self::STEP_GO_LIVE,
				'label'       => __( 'Go live', 'kudos-donations' ),
				'done'        => null === $go_live_panel,
				'panel'       => $go_live_panel ?? 'apimode',
				'description' => self::get_go_live_description( $go_live_panel ),
			],
		];
	}

	/**
	 * Describes what is still needed to go live, for the panel the step points to.
	 *
	 * @param string|null $panel The settings panel still needed, or null when live.
	 */
	private static function get_go_live_description( ?string $panel ): string {
		switch ( $panel ) {
			case 'apimode':
				return __( 'Switch to live mode to start accepting real donations.', 'kudos-donations' );
			case 'webhook':
				return __( 'Add the webhook signing secret so live payments can be confirmed.', 'kudos-donations' );
			default:
				return __( 'Make a test donation to check everything works, then add your live API key once your account is verified.', 'kudos-donations' );
		}
	}

	/**
	 * Whether the current mode has a saved key that has fetched payment methods. Unlike
	 * is_ready() this needs no decryption, since it runs on every admin page via the notices.
	 */
	private function is_connected(): bool {
		$stored = (array) ( $this->get_mode_data()['methods'] ?? [] );
		return $this->mode_has_key( $this->get_api_mode() ) && ! empty( $stored );
	}

	/**
	 * Returns the settings panel for the first thing still needed to take live payments, or
	 * null when the provider is live. Providers with extra live requirements extend this.
	 */
	protected function get_go_live_panel(): ?string {
		if ( ! $this->has_live_key() ) {
			return 'apikeys';
		}
		if ( 'live' !== $this->get_api_mode() ) {
			return 'apimode';
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_live_key(): bool {
		return $this->mode_has_key( 'live' );
	}

	/**
	 * Whether the given mode has a stored (encrypted) API key.
	 *
	 * @param string $mode The API mode ('test' or 'live').
	 */
	protected function mode_has_key( string $mode ): bool {
		$constant = static::class . '::SETTING_API_KEY_ENCRYPTED_' . strtoupper( $mode );
		if ( ! \defined( $constant ) ) {
			return false;
		}
		return '' !== (string) get_option( \constant( $constant ), '' );
	}

	/**
	 * Activates the given mode, but only when the current mode has no key configured.
	 *
	 * @param string $mode The mode the key being saved belongs to.
	 */
	protected function maybe_activate_mode( string $mode ): void {
		$constant = static::class . '::SETTING_API_MODE';
		if ( ! \defined( $constant ) ) {
			return;
		}
		if ( $this->mode_has_key( $this->get_api_mode() ) ) {
			return;
		}
		update_option( \constant( $constant ), $mode );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_vendor_ready(): bool {
		return $this->is_ready();
	}

	/**
	 * Returns this provider's vendor-specific webhook REST URL.
	 */
	protected static function get_webhook_url(): string {
		return get_rest_url( null, 'kudos/v1/payment/webhook/' . static::get_slug() );
	}

	/**
	 * Returns a donor-facing name for the transaction's payment: its campaign's name, or "Donation"
	 * when the campaign is missing or unnamed. The transaction's own title is an internal reference.
	 *
	 * @param TransactionEntity $transaction The transaction being paid.
	 */
	protected function get_donation_name( TransactionEntity $transaction ): string {
		$campaign = $this->transaction_repository->get_campaign( $transaction, [ 'title' ] );

		return $campaign && '' !== $campaign->title ? $campaign->title : __( 'Donation', 'kudos-donations' );
	}

	/**
	 * Enqueues an async action to process a payment status change for this provider.
	 *
	 * @param string      $payment_id The vendor payment or session ID.
	 * @param string|null $mode       The API mode the payment belongs to. Omitted from the action args
	 *                                when null, so the handler falls back to the current mode.
	 */
	final protected function enqueue_status_change_action( string $payment_id, ?string $mode = null ): void {
		$args = [ 'payment_id' => $payment_id ];
		if ( null !== $mode ) {
			$args['mode'] = $mode;
		}
		Utils::enqueue_async_action(
			'kudos_' . static::get_slug() . '_handle_status_change',
			$args,
			'kudos-donations'
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sync_transaction_status( int $transaction_id ): ?TransactionEntity {
		$transaction = $this->transaction_repository->get( $transaction_id );
		if ( null === $transaction || null === $transaction->vendor_payment_id ) {
			$this->get_logger()->warning( 'sync_transaction_status: transaction not found or missing vendor ID', [ 'transaction_id' => $transaction_id ] );
			return null;
		}
		try {
			$this->handle_status_change( $transaction->vendor_payment_id, $transaction->mode );
		} catch ( Exception $e ) {
			$this->get_logger()->error( $e->getMessage(), [ 'transaction_id' => $transaction_id ] );
		}
		return $this->transaction_repository->get( $transaction_id );
	}

	/**
	 * Fires the transaction status hook.
	 *
	 * Hook name is derived from $transaction->status (e.g. kudos_transaction_paid).
	 * The vendor slug is passed as a second parameter so listeners can filter by provider.
	 *
	 * @param TransactionEntity $transaction The transaction whose status changed.
	 */
	final protected function on_transaction_status_changed( TransactionEntity $transaction ): void {
		do_action( "kudos_transaction_$transaction->status", $transaction->id, static::get_slug() );
	}

	/**
	 * Fires the vendor-agnostic refund hook.
	 *
	 * Call this from handle_status_change() when a refund is confirmed by the provider webhook.
	 * The vendor slug is passed as a second parameter so listeners can filter by provider.
	 *
	 * @param TransactionEntity $transaction The refunded transaction.
	 */
	final protected function on_transaction_refunded( TransactionEntity $transaction ): void {
		do_action( 'kudos_transaction_refunded', $transaction->id, static::get_slug() );
	}

	/**
	 * Records a (partial or full) refund on a transaction and fires the refund hook.
	 *
	 * The transaction stays paid; the refunded and remaining amounts are stored alongside it.
	 * Vendors deliver webhooks at least once, so an amount that is already recorded is ignored.
	 *
	 * @param TransactionEntity $transaction The refunded transaction.
	 * @param float             $refunded    The total amount refunded so far.
	 * @param float             $remaining   The amount still refundable.
	 */
	final protected function record_refund( TransactionEntity $transaction, float $refunded, float $remaining ): void {
		$recorded = json_decode( (string) $transaction->refunds, true );
		if ( \is_array( $recorded ) && (float) ( $recorded['refunded'] ?? 0 ) === $refunded ) {
			$this->get_logger()->debug( 'Duplicate refund webhook. Skipping.', [ 'transaction_id' => $transaction->id ] );
			return;
		}

		$transaction->refunds = wp_json_encode(
			[
				'refunded'  => $refunded,
				'remaining' => $remaining,
			]
		);
		$this->transaction_repository->update( $transaction );

		$this->get_logger()->info(
			'Payment refunded.',
			[
				'transaction_id' => $transaction->id,
				'refunded'       => $refunded,
				'remaining'      => $remaining,
			]
		);
		$this->on_transaction_refunded( $transaction );
	}
}
