<?php
/**
 * Mailer service.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Service;

use IseardMedia\Kudos\Container\AbstractRegistrable;
use IseardMedia\Kudos\Container\HasSettingsInterface;
use IseardMedia\Kudos\Domain\Entity\CampaignEntity;
use IseardMedia\Kudos\Domain\Entity\DonorEntity;
use IseardMedia\Kudos\Domain\Entity\SubscriptionEntity;
use IseardMedia\Kudos\Domain\Entity\TransactionEntity;
use IseardMedia\Kudos\Domain\Repository\SubscriptionRepository;
use IseardMedia\Kudos\Domain\Repository\TransactionRepository;
use IseardMedia\Kudos\Enum\FieldType;
use IseardMedia\Kudos\Helper\Currency;
use IseardMedia\Kudos\Helper\Utils;
use IseardMedia\Kudos\Provider\EmailProvider\EmailProviderFactory;
use IseardMedia\Kudos\Provider\EmailProvider\EmailProviderInterface;

class MailerService extends AbstractRegistrable implements HasSettingsInterface {
	public const SETTING_EMAIL_VENDOR         = '_kudos_email_vendor';
	public const SETTING_EMAIL_RECEIPT_ENABLE = '_kudos_email_receipt_enable';
	public const SETTING_EMAIL_SHOW_CAMPAIGN  = '_kudos_email_show_campaign_name';
	private EmailProviderFactory $factory;
	private ?EmailProviderInterface $vendor = null;
	private TransactionRepository $transaction_repository;
	private SubscriptionRepository $subscription_repository;

	/**
	 * MailerService constructor.
	 *
	 * @param EmailProviderFactory   $factory The email vendor factory.
	 * @param TransactionRepository  $transaction_repository Transaction repository.
	 * @param SubscriptionRepository $subscription_repository Subscription repository.
	 */
	public function __construct( EmailProviderFactory $factory, TransactionRepository $transaction_repository, SubscriptionRepository $subscription_repository ) {
		$this->factory                 = $factory;
		$this->transaction_repository  = $transaction_repository;
		$this->subscription_repository = $subscription_repository;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {}

	/**
	 * Resolves the active email provider on first use. Deferred out of the constructor so the
	 * container can build this service without reading options; the null result is memoised too.
	 */
	private function get_vendor(): ?EmailProviderInterface {
		if ( ! $this->vendor ) {
			$this->vendor = $this->factory->get_active_provider();
		}
		return $this->vendor;
	}

	/**
	 * Sends a message.
	 *
	 * @param string $email Email address.
	 * @param string $header Message header.
	 * @param string $message Message body.
	 */
	public function send_message( string $email, string $header, string $message ): bool {
		$vendor = $this->get_vendor();
		if ( ! $vendor ) {
			return false;
		}
		return $vendor->send_message( $email, $header, $message );
	}

	/**
	 * Sends receipt to the donor.
	 *
	 * @param int $transaction_id Transaction id.
	 */
	public function send_receipt( int $transaction_id ): bool {
		$vendor = $this->get_vendor();
		if ( ! $vendor ) {
			return false;
		}

		// Check if setting enabled.
		if ( ! get_option( self::SETTING_EMAIL_RECEIPT_ENABLE ) ) {
			return false;
		}

		$this->logger->debug( 'Receipt emails enabled, setting up email.', [ 'transaction_id' => $transaction_id ] );

		/** @var ?TransactionEntity $transaction */
		$transaction = $this->transaction_repository->get( $transaction_id );
		if ( ! $transaction ) {
			$this->logger->debug( 'Cannot send receipt: transaction not found', [ 'transaction_id' => $transaction_id ] );
			return false;
		}

		/** @var ?DonorEntity $donor */
		$donor = $this->transaction_repository->get_donor( $transaction );
		if ( ! $donor || ! $donor->email ) {
			$this->logger->debug( 'Cannot send receipt: donor or email not found', [ 'transaction_id' => $transaction_id ] );
			return false;
		}

		$email = $donor->email;

		// Switch to donor's locale.
		$locale = $donor->locale;
		if ( $locale ) {
			$this->logger->debug( "Switching locale to $locale" );
			Utils::switch_locale( $locale );
		}

		// Assign attachment.
		$attachments = apply_filters( 'kudos_receipt_attachment', [], $transaction->id );

		// Get campaign name if enabled.
		$campaign_name = '';
		if ( get_option( self::SETTING_EMAIL_SHOW_CAMPAIGN ) ) {
			/** @var ?CampaignEntity $campaign */
			$campaign      = $this->transaction_repository->get_campaign( $transaction );
			$campaign_name = $campaign ? $campaign->title : '';
		}

		// Create array of variables for use in the email template.
		$args = [
			'name'          => $donor->name ?? '',
			'date'          => get_date_from_gmt( $transaction->created_at ),
			'description'   => $transaction->title,
			'amount'        => ( ! empty( $transaction->currency ) ? html_entity_decode(
				Currency::get_currencies()[ $transaction->currency ]
			) : '' ) . number_format_i18n(
				$transaction->value,
				2
			),
			'receipt_id'    => Utils::get_id( $transaction, TransactionRepository::get_singular_name() ),
			'campaign_name' => $campaign_name,
			'attachments'   => $attachments,
		];

		// Add a cancel button if this is the receipt for a subscription payment.
		try {
			if ( 'oneoff' !== $transaction->sequence_type ) {
				$this->logger->debug( 'Detected recurring payment. Adding cancel button.', [ 'transaction_id' => $transaction->id ] );
				/**
				 * Renewal transactions link forwards via subscription_id; only the initial
				 * transaction is referenced by the subscription's own transaction_id, so fall
				 * back to that lookup for rows created before the forward link was stored.
				 *
				 * @var ?SubscriptionEntity $subscription
				 */
				$subscription = $transaction->subscription_id
					? $this->subscription_repository->get( $transaction->subscription_id )
					: $this->subscription_repository->find_one_by(
						[
							'transaction_id' => $transaction->id,
						]
					);
				if ( $subscription ) {
					$this->logger->debug( 'Found subscription', [ 'subscription' => $subscription ] );
					$args['cancel_url'] = add_query_arg(
						[
							'kudos_action' => 'cancel_subscription',
							'token'        => EncryptionService::generate_token( (string) $subscription->id ),
							'id'           => $subscription->id,
						],
						apply_filters( 'kudos_cancel_subscription_url', get_home_url() )
					);
				} else {
					$this->logger->warning(
						'No subscription found for recurring payment, receipt will not include a cancel button.',
						[
							'transaction_id'  => $transaction->id,
							'subscription_id' => $transaction->subscription_id,
						]
					);
				}
			}
		} catch ( \Exception $e ) {
			$this->logger->error( 'Error adding cancel button', [ 'message' => $e->getMessage() ] );
		}

		$this->logger->debug(
			'Creating receipt email.',
			array_merge(
				[ 'email' => $email ],
				$args
			)
		);

		$result = $vendor->send_receipt( $email, $args );
		restore_previous_locale();
		return $result;
	}


	/**
	 * {@inheritDoc}
	 */
	public static function get_settings(): array {
		return [
			self::SETTING_EMAIL_VENDOR         => [
				'type'         => FieldType::STRING,
				'show_in_rest' => true,
				'default'      => 'smtp',
			],
			self::SETTING_EMAIL_RECEIPT_ENABLE => [
				'type'              => FieldType::BOOLEAN,
				'show_in_rest'      => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			],
			self::SETTING_EMAIL_SHOW_CAMPAIGN  => [
				'type'              => FieldType::BOOLEAN,
				'default'           => false,
				'show_in_rest'      => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
			],
		];
	}
}
