<?php
/**
 * Guards against conflicts with libraries other plugins load unscoped.
 */

namespace IseardMedia\Kudos\Tests\Scoping;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

class ScopedDependenciesTest extends WP_UnitTestCase {

	private const PLUGIN_DIR = __DIR__ . '/../../..';

	/**
	 * Any namespaced reference in third-party/ that php-scoper left unprefixed
	 * resolves to whatever version another plugin loaded first.
	 */
	public function test_scoped_code_only_references_prefixed_namespaces(): void {
		$vendor_dir = realpath( self::PLUGIN_DIR . '/third-party/vendor' );
		$offenders  = [];

		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $vendor_dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$relative = substr( $file->getPathname(), strlen( $vendor_dir ) + 1 );
			// Composer's autoloader files are copied in and namespace-rewritten by the build script.
			if ( 'php' !== $file->getExtension() || 0 === strpos( $relative, 'composer/' ) ) {
				continue;
			}
			foreach ( $this->namespaced_references( (string) file_get_contents( $file->getPathname() ) ) as [ $line, $name ] ) {
				if ( 0 !== strpos( $name, 'IseardMedia\\Kudos\\ThirdParty\\' ) ) {
					$offenders[] = "$relative:$line $name";
				}
			}
		}

		$this->assertSame( [], $offenders );
	}

	/**
	 * vendor/'s classmap is authoritative, so an entry left behind for a package moved into
	 * third-party/ makes it include a missing file whenever another plugin autoloads its own
	 * copy of that class. Guards the package list in composer.json's remove-from-vendor.
	 */
	public function test_vendor_autoloader_only_lists_existing_files(): void {
		$composer_dir = self::PLUGIN_DIR . '/vendor/composer';
		$entries      = array_merge(
			array_values( require $composer_dir . '/autoload_classmap.php' ),
			array_values( require $composer_dir . '/autoload_files.php' )
		);
		$missing      = array_filter( $entries, static fn( string $file ): bool => ! file_exists( $file ) );

		$this->assertSame( [], array_values( array_unique( array_map( 'dirname', $missing ) ) ) );
	}

	/**
	 * @dataProvider provide_global_psr_versions
	 */
	public function test_classes_load_alongside_other_psr_versions( string ...$stub_files ): void {
		$command = implode(
			' ',
			array_map(
				'escapeshellarg',
				array_merge(
					[ PHP_BINARY, __DIR__ . '/fixtures/load-all-classes.php', realpath( self::PLUGIN_DIR ) ],
					array_map( static fn( string $stub ): string => __DIR__ . "/fixtures/$stub", $stub_files )
				)
			)
		);
		exec( $command . ' 2>&1', $output, $exit_code );

		$this->assertSame( 0, $exit_code, implode( "\n", $output ) );
		$this->assertMatchesRegularExpression( '/^LOADED \d{3,}$/', (string) end( $output ), implode( "\n", $output ) );
	}

	public static function provide_global_psr_versions(): array {
		$sets = [
			'psr/container 1.0, psr/log 1.0' => [ 'psr-container-1.php', 'psr-log-1.php' ],
			'psr/container 2.0'              => [ 'psr-container-2.php' ],
		];
		// psr/log 3.0 uses union types, so no plugin can load it before PHP 8.
		if ( PHP_VERSION_ID >= 80000 ) {
			$sets['psr/log 3.0'] = [ 'psr-log-3.php' ];
		}
		return $sets;
	}

	/**
	 * Fully qualified names plus namespace-level imports, as [line, name]. Relative
	 * names (e.g. trait `use` inside a class body) resolve within the file's own
	 * prefixed namespace, so they're skipped.
	 *
	 * @return list<array{int, string}>
	 */
	private function namespaced_references( string $code ): array {
		// PHP 8 tokenizes `Foo\Bar` as one T_NAME_* token; PHP 7.4 as a run of T_STRING and T_NS_SEPARATOR.
		$name_ids = [ T_STRING, T_NS_SEPARATOR ];
		foreach ( [ 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE' ] as $constant ) {
			if ( defined( $constant ) ) {
				$name_ids[] = constant( $constant );
			}
		}

		$references   = [];
		$depth        = 0;
		$import_depth = 0;
		$in_namespace = false;
		$previous     = null;
		$name         = '';
		$name_line    = 0;

		foreach ( token_get_all( $code ) as $token ) {
			[ $id, $text, $line ] = is_array( $token ) ? $token : [ null, $token, $name_line ];

			if ( null !== $id && in_array( $id, $name_ids, true ) ) {
				if ( '' === $name ) {
					$name_line = $line;
				}
				$name .= $text;
				continue;
			}

			if ( '' !== $name ) {
				$is_relative = T_NAMESPACE === $previous;
				if ( $is_relative ) {
					// `namespace\Foo` on PHP 7.4, not a namespace declaration.
					$in_namespace = '\\' !== $name[0];
				}
				$is_fully_qualified = '\\' === $name[0] && ! $is_relative;
				$is_import          = T_USE === $previous && $depth === $import_depth;
				$trimmed            = ltrim( $name, '\\' );
				if ( ( $is_fully_qualified || $is_import ) && false !== strpos( $trimmed, '\\' ) ) {
					$references[] = [ $name_line, $trimmed ];
				}
				$previous = T_STRING;
				$name     = '';
			}

			if ( in_array( $id, [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				continue;
			}
			if ( '{' === $text || in_array( $id, [ T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ], true ) ) {
				++$depth;
			} elseif ( '}' === $text ) {
				--$depth;
			}
			if ( T_NAMESPACE === $id ) {
				$in_namespace = true;
			} elseif ( $in_namespace && ( ';' === $text || '{' === $text ) ) {
				$import_depth = $depth;
				$in_namespace = false;
			}
			$previous = $id ?? $text;
		}

		return $references;
	}
}
