<?php
/**
 * Declares the given global PSR interfaces first, as another plugin's autoloader
 * would, then loads every scoped third-party class and every Kudos class.
 *
 * An incompatible method signature is an uncatchable compile error, so the
 * process only reaches the final line if nothing is bound to the global ones.
 *
 * Usage: php load-all-classes.php <plugin-dir> <psr-stub-file>...
 */

$plugin_dir = $argv[1];
$stub_files = array_slice( $argv, 2 );

error_reporting( E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED );

// Some Kudos files bail out with `defined( 'ABSPATH' ) || exit`.
define( 'ABSPATH', sys_get_temp_dir() . '/' );

foreach ( $stub_files as $stub_file ) {
	require $stub_file;
}
require $plugin_dir . '/third-party/vendor/scoper-autoload.php';

spl_autoload_register(
	static function ( string $class_name ) use ( $plugin_dir ): void {
		$prefix = 'IseardMedia\\Kudos\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$file = $plugin_dir . '/includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

$classes = array_keys( require $plugin_dir . '/third-party/vendor/composer/autoload_classmap.php' );
$files   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir . '/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	$relative  = substr( $file->getPathname(), strlen( $plugin_dir . '/includes/' ), -4 );
	$classes[] = 'IseardMedia\\Kudos\\' . str_replace( '/', '\\', $relative );
}

$loaded = 0;
foreach ( $classes as $class_name ) {
	try {
		if ( class_exists( $class_name ) || interface_exists( $class_name ) || trait_exists( $class_name ) ) {
			++$loaded;
		}
	} catch ( Throwable $e ) {
		// Parent classes from WordPress or optional packages that aren't loaded here.
		continue;
	}
}

echo "LOADED {$loaded}\n";
