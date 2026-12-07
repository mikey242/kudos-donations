<?php
/**
 * Base Schema.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Domain\Schema;

use IseardMedia\Kudos\Domain\Repository\SanitizeTrait;
use IseardMedia\Kudos\Enum\FieldType;

abstract class BaseSchema {

	use SanitizeTrait;

	private ?array $column_schema = null;

	/**
	 * Defines the common entity schema.
	 */
	private function get_base_column_schema(): array {
		return [
			'id'         => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'wp_post_id' => $this->make_schema_field( FieldType::INTEGER, 'absint' ),
			'title'      => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'created_at' => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
			'updated_at' => $this->make_schema_field( FieldType::STRING, 'sanitize_text_field' ),
		];
	}

	/**
	 * Returns the entire column schema.
	 */
	public function get_column_schema(): array {
		if ( null === $this->column_schema ) {
			$this->column_schema = array_merge( $this->get_base_column_schema(), $this->get_additional_column_schema() );
		}
		return $this->column_schema;
	}

	/**
	 * Get the schema for the repository.
	 */
	abstract public function get_additional_column_schema(): array;

	/**
	 * Returns the translated display name of every field, keyed by field, e.g. for column
	 * headers. Kept out of get_column_schema() on purpose: that result is cached and can be
	 * built before translations are loaded, which would cache untranslated labels.
	 *
	 * @return array<string, string>
	 */
	public function get_field_labels(): array {
		return array_merge(
			[
				'id'         => __( 'ID', 'kudos-donations' ),
				'wp_post_id' => __( 'Post ID', 'kudos-donations' ),
				'title'      => __( 'Title', 'kudos-donations' ),
				'created_at' => __( 'Created', 'kudos-donations' ),
				'updated_at' => __( 'Updated', 'kudos-donations' ),
			],
			$this->get_additional_field_labels()
		);
	}

	/**
	 * Returns the translated display names of this schema's own fields. Can also relabel a
	 * base field, e.g. "title" as "Reference".
	 *
	 * @return array<string, string>
	 */
	abstract protected function get_additional_field_labels(): array;

	/**
	 * Cast the provided row as the types specified in get_column_schema.
	 *
	 * @param array $row The row to cast.
	 */
	public function cast_types( array $row ): array {
		$schema = $this->get_column_schema();

		foreach ( $schema as $key => $args ) {
			if ( ! \array_key_exists( $key, $row ) ) {
				continue;
			}

			$value = $row[ $key ];
			$type  = $args['type'] ?? null;

			switch ( $type ) {
				case FieldType::INTEGER:
					$row[ $key ] = is_numeric( $value ) ? (int) $value : null;
					break;

				case FieldType::FLOAT:
					$row[ $key ] = '' === $value || null === $value ? null : (float) $value;
					break;

				case FieldType::BOOLEAN:
					$row[ $key ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
					break;

				case FieldType::OBJECT:
					if ( \is_array( $value ) || \is_object( $value ) ) {
						// Already decoded.
						$row[ $key ] = $value;
					} elseif ( \is_string( $value ) && $this->is_valid_json( $value ) ) {
						$row[ $key ] = json_decode( $value, true );
					} else {
						$row[ $key ] = null;
					}
					break;

				case FieldType::STRING:
				default:
					$row[ $key ] = \is_scalar( $value ) ? (string) $value : '';
					break;
			}
		}

		return $row;
	}

	/**
	 * Prepares values for insertion into db.
	 *
	 * @param array $data The data for insertion.
	 */
	public function sanitize_data_from_schema( array $data ): array {
		$schema  = $this->get_column_schema();
		$allowed = array_intersect_key( $data, $schema );

		foreach ( $allowed as $key => &$value ) {
			if ( '' === $value ) {
				$value = null;
			}

			$callback = $schema[ $key ]['sanitize_callback'] ?? null;
			if ( $callback && null !== $value && \is_callable( $callback ) ) {
				$value = \call_user_func( $callback, $value );
			}
		}

		return $allowed;
	}

	/**
	 * Returns the fields marked as unique.
	 *
	 * @return string[]
	 */
	public function get_unique_fields(): array {
		return array_keys( array_filter( $this->get_column_schema(), fn( array $field ): bool => ! empty( $field['unique'] ) ) );
	}

	/**
	 * Override to make unique fields unique only among rows sharing these columns' values.
	 *
	 * @return string[]
	 */
	public function get_unique_scope(): array {
		return [];
	}

	/**
	 * Returns the schema field.
	 *
	 * Uniqueness is only enforced on admin edits (see BaseRepositoryRestController), never on
	 * writes from payments or webhooks, so a clash can't stop a donation being recorded.
	 *
	 * @param string   $type The type of field (e.g. string).
	 * @param callable $sanitize Sanitize callback.
	 * @param bool     $unique Whether the value may only belong to one row.
	 */
	protected function make_schema_field( string $type, callable $sanitize, bool $unique = false ): array {
		return [
			'type'              => $type,
			'sanitize_callback' => $sanitize,
			'unique'            => $unique,
		];
	}
}
