<?php
/**
 * Campaign Schema.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Domain\Schema;

use IseardMedia\Kudos\Enum\FieldType;

class CampaignSchema extends BaseSchema {

	/**
	 * {@inheritDoc}
	 */
	public function get_additional_column_schema(): array {
		return [
			'wp_post_slug'               => $this->make_schema_field( FieldType::STRING, 'sanitize_title_with_dashes' ),
			'currency'                   => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'goal'                       => $this->make_schema_field( FieldType::FLOAT, [ $this, 'sanitize_float' ] ),
			'show_goal'                  => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'additional_funds'           => $this->make_schema_field( FieldType::FLOAT, [ $this, 'sanitize_float' ] ),
			'amount_type'                => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'fixed_amounts'              => $this->make_schema_field( FieldType::OBJECT, [ $this, 'rest_sanitize_json_field' ] ),
			'minimum_donation'           => $this->make_schema_field( FieldType::FLOAT, [ $this, 'sanitize_float' ] ),
			'maximum_donation'           => $this->make_schema_field( FieldType::FLOAT, [ $this, 'sanitize_float' ] ),
			'donation_type'              => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'frequency_options'          => $this->make_schema_field( FieldType::OBJECT, [ $this, 'sanitize_json_object_field' ] ),
			'duration_options'           => $this->make_schema_field( FieldType::OBJECT, [ $this, 'sanitize_json_object_field' ] ),
			'email_enabled'              => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'email_required'             => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'name_enabled'               => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'name_required'              => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'address_enabled'            => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'address_required'           => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'message_enabled'            => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'message_required'           => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'theme_color'                => $this->make_schema_field( FieldType::STRING, 'sanitize_hex_color' ),
			'terms_link'                 => $this->make_schema_field( FieldType::STRING, 'esc_url_raw' ),
			'privacy_link'               => $this->make_schema_field( FieldType::STRING, 'esc_url_raw' ),
			'show_return_message'        => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'use_custom_return_url'      => $this->make_schema_field( FieldType::BOOLEAN, 'rest_sanitize_boolean' ),
			'custom_return_url'          => $this->make_schema_field( FieldType::STRING, 'esc_url_raw' ),
			'payment_description_format' => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'custom_styles'              => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
			'initial_title'              => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'initial_description'        => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
			'subscription_title'         => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'subscription_description'   => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
			'address_title'              => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'address_description'        => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
			'message_title'              => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'message_description'        => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
			'payment_title'              => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'payment_description'        => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
			'return_message_title'       => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'return_message_text'        => $this->make_schema_field( FieldType::STRING, 'sanitize_textarea_field' ),
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_additional_field_labels(): array {
		return [
			'title'                      => __( 'Name', 'kudos-donations' ),
			'wp_post_slug'               => __( 'Slug', 'kudos-donations' ),
			'currency'                   => __( 'Currency', 'kudos-donations' ),
			'goal'                       => __( 'Goal', 'kudos-donations' ),
			'show_goal'                  => __( 'Show goal', 'kudos-donations' ),
			'additional_funds'           => __( 'Additional funds', 'kudos-donations' ),
			'amount_type'                => __( 'Amount type', 'kudos-donations' ),
			'fixed_amounts'              => __( 'Fixed amounts', 'kudos-donations' ),
			'minimum_donation'           => __( 'Minimum donation', 'kudos-donations' ),
			'maximum_donation'           => __( 'Maximum donation', 'kudos-donations' ),
			'donation_type'              => __( 'Donation type', 'kudos-donations' ),
			'frequency_options'          => __( 'Frequency options', 'kudos-donations' ),
			'duration_options'           => __( 'Duration options', 'kudos-donations' ),
			'email_enabled'              => __( 'Email enabled', 'kudos-donations' ),
			'email_required'             => __( 'Email required', 'kudos-donations' ),
			'name_enabled'               => __( 'Name enabled', 'kudos-donations' ),
			'name_required'              => __( 'Name required', 'kudos-donations' ),
			'address_enabled'            => __( 'Address enabled', 'kudos-donations' ),
			'address_required'           => __( 'Address required', 'kudos-donations' ),
			'message_enabled'            => __( 'Message enabled', 'kudos-donations' ),
			'message_required'           => __( 'Message required', 'kudos-donations' ),
			'theme_color'                => __( 'Theme color', 'kudos-donations' ),
			'terms_link'                 => __( 'Terms link', 'kudos-donations' ),
			'privacy_link'               => __( 'Privacy link', 'kudos-donations' ),
			'show_return_message'        => __( 'Show return message', 'kudos-donations' ),
			'use_custom_return_url'      => __( 'Use custom return URL', 'kudos-donations' ),
			'custom_return_url'          => __( 'Custom return URL', 'kudos-donations' ),
			'payment_description_format' => __( 'Payment description format', 'kudos-donations' ),
			'custom_styles'              => __( 'Custom styles', 'kudos-donations' ),
			'initial_title'              => __( 'Initial title', 'kudos-donations' ),
			'initial_description'        => __( 'Initial description', 'kudos-donations' ),
			'subscription_title'         => __( 'Subscription title', 'kudos-donations' ),
			'subscription_description'   => __( 'Subscription description', 'kudos-donations' ),
			'address_title'              => __( 'Address title', 'kudos-donations' ),
			'address_description'        => __( 'Address description', 'kudos-donations' ),
			'message_title'              => __( 'Message title', 'kudos-donations' ),
			'message_description'        => __( 'Message description', 'kudos-donations' ),
			'payment_title'              => __( 'Payment title', 'kudos-donations' ),
			'payment_description'        => __( 'Payment description', 'kudos-donations' ),
			'return_message_title'       => __( 'Return message title', 'kudos-donations' ),
			'return_message_text'        => __( 'Return message text', 'kudos-donations' ),
		];
	}
}
