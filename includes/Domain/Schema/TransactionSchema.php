<?php
/**
 * Transaction Schema.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Domain\Schema;

use IseardMedia\Kudos\Enum\FieldType;

class TransactionSchema extends BaseSchema {

	/**
	 * {@inheritDoc}
	 */
	public function get_additional_column_schema(): array {
		return [
			'value'              => $this->make_schema_field( FieldType::FLOAT, [ $this, 'sanitize_float' ] ),
			'currency'           => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'status'             => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'method'             => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'mode'               => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'sequence_type'      => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'donor_id'           => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'campaign_id'        => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'subscription_id'    => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'refunds'            => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'message'            => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'vendor'             => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'invoice_number'     => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'checkout_url'       => $this->make_schema_field( FieldType::STRING, 'sanitize_url' ),
			'vendor_customer_id' => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'vendor_payment_id'  => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_additional_field_labels(): array {
		return [
			'title'              => __( 'Reference', 'kudos-donations' ),
			'created_at'         => __( 'Date', 'kudos-donations' ),
			'value'              => __( 'Amount', 'kudos-donations' ),
			'currency'           => __( 'Currency', 'kudos-donations' ),
			'status'             => __( 'Status', 'kudos-donations' ),
			'method'             => __( 'Payment method', 'kudos-donations' ),
			'mode'               => __( 'Mode', 'kudos-donations' ),
			'sequence_type'      => __( 'Payment type', 'kudos-donations' ),
			'donor_id'           => __( 'Donor ID', 'kudos-donations' ),
			'campaign_id'        => __( 'Campaign ID', 'kudos-donations' ),
			'subscription_id'    => __( 'Subscription ID', 'kudos-donations' ),
			'refunds'            => __( 'Refunds', 'kudos-donations' ),
			'message'            => __( 'Message', 'kudos-donations' ),
			'vendor'             => __( 'Payment provider', 'kudos-donations' ),
			'invoice_number'     => __( 'Receipt number', 'kudos-donations' ),
			'checkout_url'       => __( 'Checkout URL', 'kudos-donations' ),
			'vendor_customer_id' => __( 'Provider customer ID', 'kudos-donations' ),
			'vendor_payment_id'  => __( 'Provider payment ID', 'kudos-donations' ),
		];
	}
}
