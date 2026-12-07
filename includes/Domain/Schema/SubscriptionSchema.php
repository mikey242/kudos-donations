<?php
/**
 * Subscription Schema.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Domain\Schema;

use IseardMedia\Kudos\Enum\FieldType;

class SubscriptionSchema extends BaseSchema {

	/**
	 * {@inheritDoc}
	 */
	public function get_additional_column_schema(): array {
		return [
			'value'                  => $this->make_schema_field( FieldType::FLOAT, [ $this, 'sanitize_float' ] ),
			'currency'               => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'frequency'              => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'years'                  => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'status'                 => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'donor_id'               => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'campaign_id'            => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'transaction_id'         => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'vendor'                 => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'vendor_customer_id'     => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'vendor_subscription_id' => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_additional_field_labels(): array {
		return [
			'title'                  => __( 'Reference', 'kudos-donations' ),
			'value'                  => __( 'Amount', 'kudos-donations' ),
			'currency'               => __( 'Currency', 'kudos-donations' ),
			'frequency'              => __( 'Frequency', 'kudos-donations' ),
			'years'                  => __( 'Duration (years)', 'kudos-donations' ),
			'status'                 => __( 'Status', 'kudos-donations' ),
			'donor_id'               => __( 'Donor ID', 'kudos-donations' ),
			'campaign_id'            => __( 'Campaign ID', 'kudos-donations' ),
			'transaction_id'         => __( 'First transaction ID', 'kudos-donations' ),
			'vendor'                 => __( 'Payment provider', 'kudos-donations' ),
			'vendor_customer_id'     => __( 'Provider customer ID', 'kudos-donations' ),
			'vendor_subscription_id' => __( 'Provider subscription ID', 'kudos-donations' ),
		];
	}
}
