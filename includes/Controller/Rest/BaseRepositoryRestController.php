<?php
/**
 * Boilerplate repository rest controller.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Controller\Rest;

use IseardMedia\Kudos\Domain\Entity\BaseEntity;
use IseardMedia\Kudos\Domain\Repository\BaseRepository;
use IseardMedia\Kudos\Enum\FieldType;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * @template TEntity of BaseEntity
 */
abstract class BaseRepositoryRestController extends BaseRestController {

	protected BaseRepository $repository;

	/**
	 * Specifies the standard CRUD routes for repository endpoints.
	 */
	protected function get_crud_routes(): array {
		return [
			'/'            => [
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => $this->can_list(),
					'args'                => [
						'columns'  => [
							'type'     => 'array',
							'required' => false,
						],
						'page'     => [
							'type'              => FieldType::INTEGER,
							'default'           => 1,
							'sanitize_callback' => 'absint',
						],
						'per_page' => [
							'type'              => FieldType::INTEGER,
							'default'           => 20,
							'sanitize_callback' => fn( int $value ) => $value,
						],
						'order'    => [
							'type'              => FieldType::STRING,
							'default'           => 'DESC',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'orderby'  => [
							'type'              => FieldType::STRING,
							'default'           => 'created_at',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'where'    => [
							'type'              => FieldType::OBJECT,
							'sanitize_callback' => [ $this, 'sanitize_where_field' ],
						],
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_item' ],
					'permission_callback' => $this->can_create(),
					'args'                => $this->get_rest_args(),
				],
			],
			'/(?P<id>\d+)' => [
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_item' ],
					'permission_callback' => $this->can_read_one(),
					'args'                => [
						'id' => [
							'required' => true,
							'type'     => FieldType::INTEGER,
						],
					],
				],
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'patch_item' ],
					'permission_callback' => $this->can_update(),
					'args'                => [
						'id' => [
							'required' => true,
							'type'     => FieldType::INTEGER,
						],
					],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_item' ],
					'permission_callback' => $this->can_delete(),
					'args'                => [
						'id' => [
							'required' => true,
							'type'     => FieldType::INTEGER,
						],
					],
				],
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_routes(): array {
		return array_merge(
			$this->get_crud_routes(),
			$this->get_extra_routes()
		);
	}

	/**
	 * Override to supply extra routes beyond the standard CRUD set.
	 */
	protected function get_extra_routes(): array {
		return [];
	}

	/**
	 * Generates rest route args based on schema.
	 */
	protected function get_rest_args(): array {
		$schema = $this->repository->get_schema()->get_column_schema();
		$args   = [];

		foreach ( $schema as $key => $field ) {
			$type = $field['type'];
			switch ( $type ) {
				case FieldType::FLOAT:
					$rest_type = 'number';
					break;
				default:
					$rest_type = $type;
					break;
			}

			$args[ $key ] = [
				'type'              => $rest_type,
				'default'           => $field['default'] ?? null,
				'sanitize_callback' => $field['sanitize_callback'] ?? null,
			];
		}

		return $args;
	}

	/**
	 * Get a single entity by ID.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_Error|WP_REST_Response
	 */
	public function get_item( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		// Try to find the entity by id.
		/** @var ?TEntity $item */
		$item = $this->repository->get( $id );

		if ( null === $item ) {
			// translators: %s is the entity type singular name (e.g. Transaction).
			return new WP_Error( 'not_found', \sprintf( __( '%s not found.', 'kudos-donations' ), $this->repository::get_singular_name() ), [ 'status' => 404 ] );
		}

		return new WP_REST_Response( $this->add_rest_fields( $item ), 200 );
	}

	/**
	 * Query and prepare items directly without a REST request/response wrapper.
	 *
	 * @param array $args Query args (limit, offset, orderby, order, where, columns).
	 * @return array<array<string, mixed>>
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
	protected function get_prepared_items( array $args = [] ): array {
		$items = $this->repository->query( $args );
		return array_map( fn( $item ) => $this->add_rest_fields( $item ), $items );
	}

	/**
	 * Get the repository items.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @psalm-suppress InvalidArgument
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response {
		$page         = max( 1, (int) $request->get_param( 'page' ) );
		$per_page_raw = (int) $request->get_param( 'per_page' );
		$per_page     = -1 === $per_page_raw ? -1 : max( 1, $per_page_raw );
		$columns      = $request->get_param( 'columns' );
		$orderby      = $request->get_param( 'orderby' );
		$order        = $request->get_param( 'order' );
		$offset       = -1 === $per_page ? 0 : ( $page - 1 ) * $per_page;
		/** @var array<string, scalar> $where */
		$where = $request->get_param( 'where' ) ?? [];

		$args = [
			'columns' => $columns,
			'limit'   => $per_page,
			'offset'  => $offset,
			'orderby' => $orderby,
			'order'   => $order,
			'where'   => $where,
		];

		$items       = $this->get_prepared_items( $args );
		$total       = $this->repository->count_query( $where );
		$total_pages = -1 === $per_page ? 1 : (int) max( ceil( $total / $per_page ), 1 );

		$response = new WP_REST_Response( $items, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );

		return $response;
	}

	/**
	 * Create a new entity.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_Error|WP_REST_Response
	 */
	public function create_item( WP_REST_Request $request ) {
		$schema_keys = array_keys( $this->repository->get_schema()->get_column_schema() );
		$filtered    = array_intersect_key( $request->get_params(), array_flip( $schema_keys ) );

		// Create upserts, so an id means an existing row is being overwritten.
		$existing = isset( $filtered['id'] ) ? $this->repository->get( (int) $filtered['id'] ) : null;

		$duplicate = $this->check_unique_fields( $filtered, $existing );
		if ( $duplicate ) {
			return $duplicate;
		}

		$entity = $this->repository->new_entity( $filtered );

		// Create/update record.
		$id = $this->repository->upsert( $entity );

		if ( false === $id ) {
			return new WP_Error(
				'cannot_create',
				// translators: %s is the entity singular name (e.g Campaign).
				\sprintf( __( 'Could not create %s.', 'kudos-donations' ), $this->repository::get_singular_name() ),
				[ 'status' => 500 ]
			);
		}

		return new WP_REST_Response( $this->repository->get( $id ), 201 );
	}

	/**
	 * Delete entity.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_Error|WP_REST_Response
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id      = (int) $request->get_param( 'id' );
		$deleted = $this->repository->delete( $id );

		if ( ! $deleted ) {
			return new WP_Error( 'cannot_delete', __( 'Failed to delete item.', 'kudos-donations' ), [ 'status' => 500 ] );
		}

		return new WP_REST_Response(
			[ 'message' => __( 'Item deleted.', 'kudos-donations' ) ],
			200
		);
	}

	/**
	 * Patch an existing entity.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_Error|WP_REST_Response
	 */
	public function patch_item( WP_REST_Request $request ) {
		$id   = (int) $request->get_param( 'id' );
		$data = array_intersect_key(
			$request->get_params(),
			array_flip( $this->repository->get_all_fields() )
		);

		unset( $data['id'] );

		$entity = $this->repository->get( $id );

		if ( null === $entity ) {
			return new WP_Error(
				'not_found',
				// translators: %s is the entity singular name (e.g Campaign).
				\sprintf( __( '%s not found.', 'kudos-donations' ), $this->repository::get_singular_name() ),
				[ 'status' => 404 ]
			);
		}

		$duplicate = $this->check_unique_fields( $data, $entity );
		if ( $duplicate ) {
			return $duplicate;
		}

		$this->repository->patch( $id, $data );
		$updated = $this->repository->get( $id );

		/**
		 * Fires after a REST edit, e.g. `kudos_rest_patched_donor`. Unlike `kudos_{type}_saved`, it
		 * skips payment and webhook writes and carries the entity from before the edit.
		 *
		 * @param TEntity $updated  The entity after the edit.
		 * @param TEntity $original The entity before the edit.
		 */
		do_action( 'kudos_rest_patched_' . $this->rest_base, $updated, $entity );

		return new WP_REST_Response( $this->add_rest_fields( $updated ), 200 );
	}

	/**
	 * Returns an error naming the unique fields whose new value another entity already uses.
	 *
	 * @param array<string, mixed> $changes The incoming values.
	 * @param TEntity|null         $entity  The entity being saved, null for a new one.
	 */
	private function check_unique_fields( array $changes, ?BaseEntity $entity ): ?WP_Error {
		$conflicts = $this->repository->find_unique_conflicts( $changes, $entity );

		if ( [] === $conflicts ) {
			return null;
		}

		return new WP_Error(
			'duplicate_value',
			// translators: %s is a comma-separated list of field names.
			\sprintf( __( 'Value already in use: %s', 'kudos-donations' ), implode( ', ', $conflicts ) ),
			[
				'status' => 409,
				'params' => array_fill_keys( $conflicts, __( 'This value is already used by another record.', 'kudos-donations' ) ),
			]
		);
	}

	/**
	 * Build the response array for an entity. Override in child controllers to add computed fields.
	 *
	 * @param TEntity $item Item to prepare.
	 *
	 * @phpcs:disable Squiz.Commenting.FunctionComment.IncorrectTypeHint
	 */
	protected function prepare_item( BaseEntity $item ): array {
		return (array) $item;
	}

	/**
	 * Prepare an entity for the REST response and apply the `kudos_rest_fields_{type}` filter.
	 *
	 * External plugins can add fields via:
	 *   add_filter( 'kudos_rest_fields_campaign', function( array $data, CampaignEntity $item ) { ... }, 10, 2 );
	 *
	 * @param TEntity $item Item to add to the response object.
	 *
	 * @phpcs:disable Squiz.Commenting.FunctionComment.IncorrectTypeHint
	 */
	protected function add_rest_fields( BaseEntity $item ): array {
		return apply_filters( 'kudos_rest_fields_' . $this->rest_base, $this->prepare_item( $item ), $item );
	}

	/**
	 * Specifies who can read a specified record of this entity.
	 */
	protected function can_read_one(): callable {
		return [ $this, 'can_manage_options' ];
	}

	/**
	 * Specifies who can list all records of this entity.
	 */
	protected function can_list(): callable {
		return [ $this, 'can_manage_options' ];
	}

	/**
	 * Specifies who can create records of this entity.
	 */
	protected function can_create(): callable {
		return [ $this, 'can_edit_posts' ];
	}

	/**
	 * Specifies who can update records of this entity.
	 */
	protected function can_update(): callable {
		return [ $this, 'can_edit_posts' ];
	}

	/**
	 * Specifies who can delete records of this entity.
	 */
	protected function can_delete(): callable {
		return [ $this, 'can_edit_posts' ];
	}

	/**
	 * Sanitizes known fields and filters out unknown ones.
	 *
	 * Supports scalar equality: [ 'column' => $value ]
	 * and range operators: [ 'column' => [ 'operator' => '>=', 'value' => $value ] ]
	 *
	 * @param array $value The "where" value.
	 */
	public function sanitize_where_field( array $value ): array {
		$schema            = $this->repository->get_schema()->get_column_schema();
		$allowed_operators = [ '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'BETWEEN' ];
		$sanitized         = [];

		foreach ( $value as $field => $condition ) {
			if ( ! \array_key_exists( $field, $schema ) ) {
				continue;
			}

			$callback = $schema[ $field ]['sanitize_callback'] ?? null;
			$sanitize = fn( $v ) => $callback && \is_callable( $callback ) ? \call_user_func( $callback, $v ) : $v;

			if ( \is_array( $condition ) && isset( $condition['operator'], $condition['value'] ) ) {
				$operator = strtoupper( (string) $condition['operator'] );
				if ( ! \in_array( $operator, $allowed_operators, true ) ) {
					continue;
				}

				if ( 'BETWEEN' === $operator ) {
					if ( ! \is_array( $condition['value'] ) || 2 !== \count( $condition['value'] ) ) {
						continue;
					}
					$sanitized_value = array_map( $sanitize, array_values( $condition['value'] ) );
				} else {
					$sanitized_value = $sanitize( $condition['value'] );
				}

				$sanitized[ $field ] = [
					'operator' => $operator,
					'value'    => $sanitized_value,
				];
			} else {
				$sanitized[ $field ] = $sanitize( $condition );
			}
		}

		return $sanitized;
	}
}
