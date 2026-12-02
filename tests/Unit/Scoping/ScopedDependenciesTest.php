<?php
/**
 * Guards against conflicts with libraries other plugins load unscoped.
 */

namespace IseardMedia\Kudos\Tests\Scoping;

use FilesystemIterator;
use PhpToken;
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
	 * @dataProvider provide_global_psr_versions
	 */
	public function test_classes_load_alongside_other_psr_versions( string $stub_file ): void {
		$command = implode(
			' ',
			array_map(
				'escapeshellarg',
				[ PHP_BINARY, __DIR__ . '/fixtures/load-all-classes.php', realpath( self::PLUGIN_DIR ), $stub_file ]
			)
		);
		exec( $command . ' 2>&1', $output, $exit_code );

		$this->assertSame( 0, $exit_code, implode( "\n", $output ) );
		$this->assertMatchesRegularExpression( '/^LOADED \d{3,}$/', (string) end( $output ), implode( "\n", $output ) );
	}

	public static function provide_global_psr_versions(): array {
		return [
			'psr/container 1.0, psr/log 1.0' => [ __DIR__ . '/fixtures/psr-legacy.php' ],
			'psr/container 2.0, psr/log 3.0' => [ __DIR__ . '/fixtures/psr-modern.php' ],
		];
	}

	/**
	 * Fully qualified names plus namespace-level imports, as [line, name]. Relative
	 * names (e.g. trait `use` inside a class body) resolve within the file's own
	 * prefixed namespace, so they're skipped.
	 *
	 * @return list<array{int, string}>
	 */
	private function namespaced_references( string $code ): array {
		$references   = [];
		$depth        = 0;
		$import_depth = 0;
		$in_namespace = false;
		$previous     = null;

		foreach ( PhpToken::tokenize( $code ) as $token ) {
			if ( $token->isIgnorable() ) {
				continue;
			}
			if ( '{' === $token->text || $token->is( [ T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ] ) ) {
				++$depth;
			} elseif ( '}' === $token->text ) {
				--$depth;
			}
			if ( $token->is( T_NAMESPACE ) ) {
				$in_namespace = true;
			} elseif ( $in_namespace && in_array( $token->text, [ ';', '{' ], true ) ) {
				$import_depth = $depth;
				$in_namespace = false;
			}

			$name = null;
			if ( $token->is( T_NAME_FULLY_QUALIFIED ) ) {
				$name = ltrim( $token->text, '\\' );
			} elseif ( $token->is( T_NAME_QUALIFIED ) && $previous && $previous->is( T_USE ) && $depth === $import_depth ) {
				$name = $token->text;
			}
			if ( $name && false !== strpos( $name, '\\' ) ) {
				$references[] = [ $token->line, $name ];
			}
			$previous = $token;
		}

		return $references;
	}
}
