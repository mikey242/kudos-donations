<?php
/**
 * Localization helper.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Helper;

/**
 * Collects localization data for each context and exposes it for wp_localize_script.
 * Each getter applies a filter so addons can extend window.kudos.
 */
class Localization {

	public const FILTER_GLOBAL = 'kudos_global_localization';
	public const FILTER_ADMIN  = 'kudos_admin_localization';
	public const FILTER_FRONT  = 'kudos_front_localization';

	private static array $global = [];
	private static array $admin  = [];
	private static array $front  = [];

	/**
	 * Global values computed only when localization data is output.
	 *
	 * @var array<string, callable>
	 */
	private static array $global_lazy = [];

	/**
	 * Add a value available in all contexts.
	 *
	 * @param string $key   The key used in window.kudos.
	 * @param mixed  $value The value to expose.
	 */
	public static function add_global( string $key, $value ): void {
		self::$global[ $key ] = $value;
	}

	/**
	 * Merge values into a global array, keeping what is already there.
	 *
	 * @param string               $key   The key used in window.kudos.
	 * @param array<string, mixed> $value The values to add. A key that exists is replaced.
	 */
	public static function merge_global( string $key, array $value ): void {
		self::$global[ $key ] = array_merge( (array) ( self::$global[ $key ] ?? [] ), $value );
	}

	/**
	 * Add a global value that is computed only when localization data is output, so requests
	 * that never print a Kudos script don't pay for it.
	 *
	 * @param string   $key      The key used in window.kudos.
	 * @param callable $resolver Returns the value to expose.
	 */
	public static function add_global_lazy( string $key, callable $resolver ): void {
		self::$global_lazy[ $key ] = $resolver;
	}

	/**
	 * Add a value available only on admin pages.
	 *
	 * @param string $key   The key used in window.kudos.
	 * @param mixed  $value The value to expose.
	 */
	public static function add_admin( string $key, $value ): void {
		self::$admin[ $key ] = $value;
	}

	/**
	 * Add a value available only on front-end pages.
	 *
	 * @param string $key   The key used in window.kudos.
	 * @param mixed  $value The value to expose.
	 */
	public static function add_front( string $key, $value ): void {
		self::$front[ $key ] = $value;
	}

	/**
	 * Returns global data.
	 * The global data is passed through a filter for addon extensibility.
	 */
	public static function get_global(): array {
		return (array) apply_filters( self::FILTER_GLOBAL, self::resolve_global() );
	}

	/**
	 * Returns global data merged with admin-specific data nested under 'admin'.
	 * The admin-specific data is passed through a filter for addon extensibility.
	 *
	 * @return  array<string,array>
	 */
	public static function get_admin(): array {
		$admin = (array) apply_filters( self::FILTER_ADMIN, self::$admin );
		return array_merge( self::resolve_global(), [ 'admin' => $admin ] );
	}

	/**
	 * Returns global data merged with front-specific data nested under 'front'.
	 * The front-specific data is passed through a filter for addon extensibility.
	 *
	 * @return  array<string,array>
	 */
	public static function get_front(): array {
		$front = (array) apply_filters( self::FILTER_FRONT, self::$front );
		return array_merge( self::resolve_global(), [ 'front' => $front ] );
	}

	/**
	 * Resets all localization data. Intended for use in tests.
	 */
	public static function reset(): void {
		self::$global = [];
		self::$admin  = [];
		self::$front  = [];

		self::$global_lazy = [];
	}

	/**
	 * Computes any pending lazy global values, once, and returns the global data.
	 */
	private static function resolve_global(): array {
		foreach ( self::$global_lazy as $key => $resolver ) {
			self::$global[ $key ] = $resolver();
		}
		self::$global_lazy = [];

		return self::$global;
	}
}
