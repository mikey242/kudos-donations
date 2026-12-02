<?php
/**
 * PHPUnit bootstrap file.
 */

// Change filesystem access method.
use IseardMedia\Kudos\Helper\Utils;
use IseardMedia\Kudos\ThirdParty\Monolog\Handler\StreamHandler;
use IseardMedia\Kudos\ThirdParty\Monolog\Logger;
use IseardMedia\Kudos\ThirdParty\Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerInterface;
use function IseardMedia\Kudos\ThirdParty\Symfony\Component\DependencyInjection\Loader\Configurator\service;

const FS_METHOD = 'direct';

require dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
$_phpunit_polyfills_path = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
if ( false !== $_phpunit_polyfills_path ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_phpunit_polyfills_path );
}

if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$_tests_dir}/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once "{$_tests_dir}/includes/functions.php";

// Manually load the plugin being tested.
function _manually_load_plugin() {
	$loaded = [];
	foreach ( glob( WP_PLUGIN_DIR . '/*', GLOB_ONLYDIR ) as $plugin_dir ) {
		$slug        = basename( $plugin_dir );
		$plugin_file = $plugin_dir . '/' . $slug . '.php';
		if ( 'kudos-donations' !== $slug && file_exists( $plugin_file ) ) {
			require $plugin_file;
			$loaded[] = $slug;
		}
	}

	$compat_list = $loaded ? implode( ', ', $loaded ) : 'none';
	echo "Plugins loaded: {$compat_list}" . PHP_EOL;

	require dirname( __DIR__ ) . '/kudos-donations.php';
	$wpdb = new \IseardMedia\Kudos\Helper\WpDb();
	Utils::create_all_tables($wpdb);
}

tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// Add a stdout handler so log output is visible during test runs.
tests_add_filter(
	'kudos_container_configurator',
	static function ( ServicesConfigurator $services ): void {
		$services->set( 'kudos.test_logger_handler', StreamHandler::class )
			->args( [ 'php://stdout', Logger::ERROR ] );
		$services->get( LoggerInterface::class )
			->call( 'pushHandler', [ service( 'kudos.test_logger_handler' ) ] );
	}
);

// Start up the WP testing environment.
require "{$_tests_dir}/includes/bootstrap.php";

// Alias PHPUnit\Framework\Assert for the scoped Mollie SDK fake classes.
class_alias( \PHPUnit\Framework\Assert::class, \IseardMedia\Kudos\ThirdParty\PHPUnit\Framework\Assert::class );
