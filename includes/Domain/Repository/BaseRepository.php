<?php
/**
 * Base repository.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Domain\Repository;

use InvalidArgumentException;
use IseardMedia\Kudos\Domain\Entity\BaseEntity;
use IseardMedia\Kudos\Domain\Schema\BaseSchema;
use IseardMedia\Kudos\Helper\Utils;
use IseardMedia\Kudos\Helper\WpDb;

/**
 * Template for BaseEntity classes.
 *
 * @template TEntity of BaseEntity
 */
abstract class BaseRepository implements RepositoryInterface, RepositoryAwareInterface {

	use RepositoryAwareTrait;

	protected WpDb $wpdb;
	protected string $table;
	private BaseSchema $schema;

	/**
	 * BaseRepository constructor.
	 *
	 * @param WpDb       $wpdb For interfacing with the wpdb.
	 * @param BaseSchema $schema The schema for this repository.
	 */
	public function __construct( WpDb $wpdb, BaseSchema $schema ) {
		$this->wpdb   = $wpdb;
		$this->table  = $this->wpdb->table( static::get_table_name() );
		$this->schema = $schema;
	}

	/**
	 * Returns the table name.
	 */
	abstract public static function get_table_name(): string;

	/**
	 * The singular name.
	 */
	abstract public static function get_singular_name(): string;

	/**
	 * The plural name.
	 */
	abstract public static function get_plural_name(): string;

	/**
	 * Gets the associated entity class.
	 *
	 * @return class-string<TEntity>
	 */
	abstract protected function get_entity_class(): string;

	/**
	 * Get the specified row by id.
	 *
	 * @param int           $id The id to fetch.
	 * @param array<string> $columns List of columns to return. Defaults to all.
	 * @return TEntity|null
	 */
	public function get( int $id, array $columns = [ '*' ] ) {
		return $this->find_one_by( [ 'id' => $id ], $columns );
	}

	/**
	 * Find by specified criteria.
	 *
	 * @param array<string, mixed> $criteria Key-value pairs for WHERE clause.
	 * @param array<string>        $columns List of columns to return. Defaults to all.
	 * @return TEntity[]
	 */
	public function find_by( array $criteria, array $columns = [ '*' ] ): array {
		return $this->query(
			[
				'where'   => $criteria,
				'columns' => array_values( $columns ),
			]
		);
	}

	/**
	 * Returns the unique fields whose new value is already used by another row.
	 *
	 * Only fields whose value or scope changes are checked, so rows with duplicates from before
	 * uniqueness was enforced can still be edited.
	 *
	 * @param array<string, mixed> $changes The incoming values.
	 * @param TEntity|null         $entity  The entity being saved, null for a new one.
	 * @return string[]
	 */
	public function find_unique_conflicts( array $changes, ?BaseEntity $entity = null ): array {
		$current    = $entity ? $entity->to_array() : [];
		$exclude_id = $entity ? $entity->id : null;
		$changes    = $this->schema->sanitize_data_from_schema( $changes );
		$changed    = array_keys(
			array_filter(
				$changes,
				fn( $value, string $field ): bool => 0 !== strcmp( (string) $value, (string) ( $current[ $field ] ?? '' ) ),
				ARRAY_FILTER_USE_BOTH
			)
		);

		$scope         = $this->schema->get_unique_scope();
		$scope_changed = [] !== array_intersect( $scope, $changed );
		$values        = array_merge( $current, $changes );
		$conflicts     = [];

		foreach ( $this->schema->get_unique_fields() as $field ) {
			$value = $values[ $field ] ?? null;
			if ( null === $value || '' === $value || ( ! $scope_changed && ! \in_array( $field, $changed, true ) ) ) {
				continue;
			}

			$criteria = [ $field => $value ];
			foreach ( $scope as $scope_field ) {
				$criteria[ $scope_field ] = $values[ $scope_field ] ?? null;
			}

			foreach ( $this->find_by( $criteria, [ 'id' ] ) as $match ) {
				if ( $match->id !== $exclude_id ) {
					$conflicts[] = $field;
					break;
				}
			}
		}

		return $conflicts;
	}

	/**
	 * Find a single row by specified criteria.
	 *
	 * @param array<string, mixed> $criteria Key-value pairs for WHERE clause.
	 * @param array<string>        $columns  List of columns to return. Defaults to all.
	 * @return TEntity | null     The matching row, or null if not found.
	 */
	public function find_one_by( array $criteria, array $columns = [ '*' ] ): ?BaseEntity {
		$results = $this->query(
			[
				'where'   => $criteria,
				'columns' => array_values( $columns ),
				'limit'   => 1,
			]
		);

		return $results[0] ?? null;
	}

	/**
	 * Insert record with provided data.
	 *
	 * @param TEntity $entity The data to insert.
	 * @return int|false The inserted row ID or false on failure.
	 *
	 * @phpcs:disable Squiz.Commenting.FunctionComment.IncorrectTypeHint
	 */
	public function insert( BaseEntity $entity ) {
		$data = $this->schema->sanitize_data_from_schema( $entity->to_array() );

		if ( empty( $data['created_at'] ) ) {
			$data['created_at'] = current_time( 'mysql', true );
		}

		$success = $this->wpdb->insert( $this->table, $data );

		if ( false === $success ) {
			return false;
		}

		$id = $this->wpdb->get_insert_id();

		if ( $id ) {
			$this->after_insert( $id, $data );
			$this->fire_saved( (int) $id );
		}

		return $id;
	}

	/**
	 * Method called after a successful insert.
	 *
	 * @param int                  $id   The inserted row ID.
	 * @param array<string, mixed> $data The sanitized data that was inserted.
	 */
	protected function after_insert( int $id, array $data ): void {
		if ( empty( $data['title'] ) ) {
			$entity = $this->get( $id );
			if ( $entity ) {
				$formatted_id = Utils::get_id( $entity, static::get_singular_name() );
				$title        = static::get_singular_name() . \sprintf( ' (%1$s)', $formatted_id );
				$this->wpdb->update( $this->table, [ 'title' => $title ], [ 'id' => $id ] );
			}
		}
	}

	/**
	 * Update the provided record.
	 *
	 * @throws InvalidArgumentException Thrown if id missing.
	 *
	 * @param TEntity $entity The data to update.
	 */
	public function update( BaseEntity $entity ): bool {
		$data = $this->schema->sanitize_data_from_schema( $entity->to_array() );

		if ( ! isset( $data['id'] ) ) {
			throw new InvalidArgumentException( 'Cannot update entity without ID.' );
		}

		$id = (int) $data['id'];
		unset( $data['id'] );

		$data['updated_at'] = current_time( 'mysql', true );

		$updated = $this->wpdb->update( $this->table, $data, [ 'id' => $id ] ) !== false;
		if ( $updated ) {
			$this->fire_saved( $id );
		}

		return $updated;
	}

	/**
	 * Save a record (insert or update depending on presence of ID).
	 *
	 * @param TEntity $entity The data to upsert.
	 * @return int|false The inserted or updated row ID, or false on failure.
	 */
	public function upsert( BaseEntity $entity ) {
		if ( isset( $entity->id ) ) {
			return $this->update( $entity ) ? $entity->id : false;
		}

		return $this->insert( $entity );
	}

	/**
	 * Patch specific fields of an existing entity.
	 *
	 * @param int   $id   The ID of the entity to update.
	 * @param array $data The partial data to update.
	 * @return bool  True if any rows were updated.
	 */
	public function patch( int $id, array $data ): bool {
		$data = $this->schema->sanitize_data_from_schema( $data );

		$patched = $this->wpdb->update( $this->table, $data, [ 'id' => $id ] ) > 0;
		if ( $patched ) {
			$this->fire_saved( $id );
		}

		return $patched;
	}

	/**
	 * Delete the record.
	 *
	 * @param int $id id of the record to delete.
	 */
	public function delete( int $id ): bool {
		$deleted = $this->wpdb->delete( $this->table, [ 'id' => $id ] ) !== false;
		if ( $deleted ) {
			/**
			 * Fires after an entity is deleted, e.g. `kudos_campaign_deleted`.
			 *
			 * @param int $id The deleted entity's ID.
			 */
			do_action( 'kudos_' . $this->get_hook_slug() . '_deleted', $id );
		}

		return $deleted;
	}

	/**
	 * Stable, untranslated slug used in this repository's hook names, derived from the
	 * entity class: `CampaignEntity` gives `campaign`, so hooks are `kudos_campaign_saved`
	 * and `kudos_campaign_deleted`.
	 */
	protected function get_hook_slug(): string {
		$class = $this->get_entity_class();
		$short = substr( $class, (int) strrpos( $class, '\\' ) + 1 );

		return strtolower( (string) preg_replace( '/Entity$/', '', $short ) );
	}

	/**
	 * Announces that an entity was inserted, updated or patched.
	 *
	 * @param int $id The saved entity's ID.
	 */
	private function fire_saved( int $id ): void {
		/**
		 * Fires after an entity is inserted, updated or patched, e.g. `kudos_campaign_saved`.
		 *
		 * @param int $id The saved entity's ID.
		 */
		do_action( 'kudos_' . $this->get_hook_slug() . '_saved', $id );
	}

	/**
	 * Return all records for this repository.
	 *
	 * @param list<string> $columns The list of columns to return.
	 */
	public function all( array $columns = [ '*' ] ): array {
		return $this->query( [ 'columns' => $columns ] );
	}

	/**
	 * Main query method for fetching rows.
	 *
	 * @param array $args The args to pass to the query.
	 *
	 * phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
	 * @return TEntity[]
	 *
	 * @phpstan-param array{
	 * columns?: list<string>|array<string>,
	 * where?: array<string, scalar|null>,
	 * orderby?: string,
	 * order?: 'ASC'|'DESC',
	 * limit?: int,
	 * offset?: int
	 * } $args
	 */
	public function query( array $args = [] ): array {
		// A partial select loads only the requested columns. The id is always included, so
		// the entity can still be identified (e.g. a related campaign in a REST response).
		$is_partial = isset( $args['columns'] ) && [ '*' ] !== $args['columns'];
		if ( $is_partial ) {
			$columns         = array_filter( $args['columns'], fn( $col ) => $this->is_valid_column( $col ) );
			$args['columns'] = array_values( array_unique( array_merge( [ 'id' ], $columns ) ) );
		}
		$select = isset( $args['columns'] ) ? implode( ', ', $args['columns'] ) : '*';

		$where     = $this->build_where_clause( $args['where'] ?? [] );
		$where_sql = $where['condition'] ? 'WHERE ' . $where['condition'] : '';
		$params    = $where['params'];

		$order_by = '';
		if ( isset( $args['orderby'] ) && $this->is_valid_column( $args['orderby'] ) ) {
			$order    = isset( $args['order'] ) && 'DESC' === strtoupper( $args['order'] ) ? 'DESC' : 'ASC';
			$order_by = "ORDER BY `{$args['orderby']}` $order";
		}
		$limit      = $args['limit'] ?? null;
		$offset     = $args['offset'] ?? null;
		$has_limit  = isset( $limit ) && -1 !== $limit;
		$limit_sql  = $has_limit ? 'LIMIT ' . absint( $limit ) : '';
		$offset_sql = $has_limit && isset( $offset ) ? 'OFFSET ' . absint( $offset ) : '';

		$sql = trim( "SELECT $select FROM $this->table $where_sql $order_by $limit_sql $offset_sql" );

		if ( ! empty( $params ) ) {
			$sql = $this->wpdb->prepare( $sql, ...$params );
		}

		$results = $this->wpdb->get_results(
			(string) $sql,
			ARRAY_A
		);

		if ( ! \is_array( $results ) ) {
			$results = [];
		}

		// Don't fill a partial entity's other properties with defaults: they would be returned as
		// if they were stored values. Unloaded properties are left unset instead.
		return array_map( fn( array $row ) => $this->transform_result( $row, ! $is_partial ), $results );
	}

	/**
	 * Count results of a specific query.
	 *
	 * @param array<string, scalar|null> $where The WHERE clause.
	 */
	public function count_query( array $where = [] ): int {
		$parts     = $this->build_where_clause( $where );
		$where_sql = $parts['condition'] ? 'WHERE ' . $parts['condition'] : '';
		$sql       = "SELECT COUNT(*) FROM $this->table $where_sql";

		if ( ! empty( $parts['params'] ) ) {
			$sql = $this->wpdb->prepare( $sql, ...$parts['params'] );

			if ( null === $sql ) {
				return 0;
			}
		}

		return (int) $this->wpdb->get_var( (string) $sql );
	}

	/**
	 * Sum a column for results of a specific query.
	 *
	 * @param string                     $column The column to sum.
	 * @param array<string, scalar|null> $where  The WHERE clause.
	 */
	public function sum_query( string $column, array $where = [] ): float {
		$parts     = $this->build_where_clause( $where );
		$where_sql = $parts['condition'] ? 'WHERE ' . $parts['condition'] : '';
		$sql       = "SELECT SUM(`$column`) FROM $this->table $where_sql";

		if ( ! empty( $parts['params'] ) ) {
			$sql = $this->wpdb->prepare( $sql, ...$parts['params'] );

			if ( null === $sql ) {
				return 0.0;
			}
		}

		return (float) $this->wpdb->get_var( (string) $sql );
	}

	/**
	 * Generate the WHERE SQL clause.
	 *
	 * Supports equality shorthand: [ 'column' => $value ]
	 * and range operators: [ 'column' => [ 'operator' => '>=', 'value' => $value ] ]
	 * For BETWEEN: [ 'column' => [ 'operator' => 'BETWEEN', 'value' => [ $from, $to ] ] ]
	 *
	 * @param array $criteria The criteria.
	 */
	private function build_where_clause( array $criteria ): array {
		$clauses           = [];
		$params            = [];
		$allowed_operators = [ '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'BETWEEN' ];

		foreach ( $criteria as $column => $value ) {
			if ( ! $this->is_valid_column( $column ) ) {
				continue;
			}

			if ( \is_array( $value ) && isset( $value['operator'], $value['value'] ) ) {
				$operator = strtoupper( (string) $value['operator'] );
				if ( ! \in_array( $operator, $allowed_operators, true ) ) {
					continue;
				}

				if ( 'BETWEEN' === $operator ) {
					if ( ! \is_array( $value['value'] ) || 2 !== \count( $value['value'] ) ) {
						continue;
					}
					$clauses[] = "`$column` BETWEEN %s AND %s";
					$params[]  = $value['value'][0];
					$params[]  = $value['value'][1];
				} else {
					$format    = \is_int( $value['value'] ) ? '%d' : ( \is_float( $value['value'] ) ? '%f' : '%s' );
					$clauses[] = "`$column` $operator $format";
					$params[]  = $value['value'];
				}
				continue;
			}

			if ( null === $value ) {
				$clauses[] = "`$column` IS NULL";
			} elseif ( \is_int( $value ) ) {
				$clauses[] = "`$column` = %d";
				$params[]  = $value;
			} elseif ( \is_float( $value ) ) {
				$clauses[] = "`$column` = %f";
				$params[]  = $value;
			} else {
				$clauses[] = "`$column` = %s";
				$params[]  = $value;
			}
		}

		return [
			'condition' => $clauses ? implode( ' AND ', $clauses ) : '',
			'params'    => $params,
		];
	}

	/**
	 * Gets a list of fields for the current repository as defined in get_column_schema().
	 */
	public function get_all_fields(): array {
		return array_keys( $this->schema->get_column_schema() );
	}

	/**
	 * Check if a column name exists in the schema.
	 *
	 * @param string $column The column name to validate.
	 */
	private function is_valid_column( string $column ): bool {
		return \in_array( $column, $this->get_all_fields(), true );
	}

	/**
	 * Creates a new entity from data array.
	 *
	 * @param array $data The raw array data.
	 * @return TEntity
	 */
	public function new_entity( array $data ): BaseEntity {
		$entity_class = $this->get_entity_class();
		$data         = $this->schema->cast_types( $data );
		/** @psalm-suppress UnsafeInstantiation */
		return new $entity_class( $data );
	}

	/**
	 * Convert result into entity.
	 *
	 * @param array $row The result from the db.
	 * @param bool  $apply_defaults Whether to apply default values or not.
	 * @return TEntity
	 */
	private function transform_result( array $row, bool $apply_defaults = true ): BaseEntity {
		$entity_class = $this->get_entity_class();
		$data         = $this->schema->cast_types( $row );
		/** @psalm-suppress UnsafeInstantiation */
		return new $entity_class( $data, $apply_defaults );
	}

	/**
	 * Returns last error reported by $wpdb.
	 */
	public function get_last_db_error(): string {
		return $this->wpdb->last_error;
	}

	/**
	 * Return the linked schema instance.
	 */
	public function get_schema(): BaseSchema {
		return $this->schema;
	}
}
