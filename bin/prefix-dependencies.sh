#!/usr/bin/env bash
#
# Scopes the runtime dependencies listed in config/php-scoper/ into third-party/vendor,
# then deletes the unscoped copies from vendor/ and from its autoloader. Otherwise
# vendor/'s authoritative classmap would still claim those classes and include files
# that no longer exist whenever another plugin autoloads its own copy.
#
# Runs after composer install/update. Requires php-scoper on the PATH.
#
# Kudos Donations and Kudos Donations Plus share this script: only the settings differ.

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

# --- Settings -------------------------------------------------------------------------

# The prefix in scoper.inc.php.
prefix='IseardMedia\Kudos\ThirdParty'

# A scoped package. If it's missing from vendor/, vendor/ has already been scoped.
guard_package='symfony/dependency-injection'

# A class the scoped classmap must contain, or scoping went wrong.
required_class='Symfony\Component\DependencyInjection\ContainerBuilder'

# Scoped packages whose "files" autoloads aren't loaded, space-separated:
#   laminas/laminas-code      — its ReflectionEnum polyfill aliases a global class below PHP 8.1
#   sabberworm/php-css-parser — deprecated class aliases
#   stripe/stripe-php         — a PHP version check the plugin header already makes
#   twig/twig                 — deprecated global function wrappers
skip_files_autoload='laminas/laminas-code sabberworm/php-css-parser stripe/stripe-php twig/twig'

# --------------------------------------------------------------------------------------

if [ ! -d "vendor/$guard_package" ]; then
	echo "prefix-dependencies: vendor/ has already been scoped; run composer install to restore it." >&2
	exit 1
fi

rm -rf third-party
php-scoper add-prefix --output-dir=third-party/vendor --force --quiet

# Scoped packages, as <vendor>/<package> directories.
packages=()
while IFS= read -r package; do
	packages+=("$package")
done < <(cd third-party/vendor && ls -d -- */*/ | sed 's#/$##')

# Classmap the scoped code, and load the scoped packages' "files" autoloads.
php -- "$skip_files_autoload" "${packages[@]}" > third-party/composer.json <<'PHP'
<?php
$skip      = preg_split( '/\s+/', $argv[1], -1, PREG_SPLIT_NO_EMPTY );
$scoped    = array_diff( array_slice( $argv, 2 ), $skip );
$installed = json_decode( file_get_contents( 'vendor/composer/installed.json' ), true );
$autoload  = [ 'classmap' => [ 'vendor/' ] ];
foreach ( $installed['packages'] as $package ) {
	if ( in_array( $package['name'], $scoped, true ) ) {
		foreach ( $package['autoload']['files'] ?? [] as $file ) {
			$autoload['files'][] = "vendor/{$package['name']}/{$file}";
		}
	}
}
echo json_encode( [ 'autoload' => $autoload ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
PHP
composer dump-autoload --working-dir third-party --no-dev --classmap-authoritative --quiet
# The dumped classmap lists InstalledVersions but doesn't write it.
cp vendor/composer/InstalledVersions.php vendor/composer/installed.php third-party/vendor/composer/

# The generated autoloader declares Composer\Autoload\ClassLoader and Composer\InstalledVersions,
# which other plugins' autoloaders declare too. Then check the result.
php -- "$prefix" "$required_class" <<'PHP'
<?php
[ , $prefix, $required_class ] = $argv;
foreach ( glob( 'third-party/vendor/composer/*.php' ) as $file ) {
	$code = file_get_contents( $file );
	$code = str_replace( 'Composer\\Autoload', "{$prefix}\\Composer\\Autoload", $code );
	$code = str_replace( 'Composer\\\\InstalledVersions', str_replace( '\\', '\\\\', $prefix ) . '\\\\Composer\\\\InstalledVersions', $code );
	$code = preg_replace( '/^namespace Composer;$/m', "namespace {$prefix}\\Composer;", $code );
	file_put_contents( $file, $code );
}

// includes/Autoloader.php loads this.
if ( ! file_exists( 'third-party/vendor/scoper-autoload.php' ) ) {
	fwrite( STDERR, "php-scoper did not generate third-party/vendor/scoper-autoload.php.\n" );
	exit( 1 );
}
$map     = require 'third-party/vendor/composer/autoload_classmap.php';
$missing = array_keys( array_filter( $map, fn( $file ) => ! file_exists( $file ) ) );
if ( $missing ) {
	fwrite( STDERR, "Missing scoped files:\n" . implode( "\n", $missing ) . "\n" );
	exit( 1 );
}
if ( ! isset( $map["{$prefix}\\{$required_class}"] ) ) {
	fwrite( STDERR, 'Scoped classmap is incomplete (' . count( $map ) . " classes).\n" );
	exit( 1 );
}
PHP

for package in "${packages[@]}"; do
	rm -rf "vendor/$package"
done
find vendor -mindepth 1 -maxdepth 1 -type d -empty -delete

# Drop the deleted packages' entries from vendor/'s autoloader.
php -- "${packages[@]}" <<'PHP'
<?php
$names   = implode( '|', array_map( fn( $package ) => preg_quote( $package, '#' ), array_slice( $argv, 1 ) ) );
$pattern = "#'/({$names})['/]#";
foreach ( glob( 'vendor/composer/autoload_*.php' ) as $file ) {
	$lines = file( $file );
	file_put_contents( $file, implode( '', array_filter( $lines, fn( $line ) => ! preg_match( $pattern, $line ) ) ) );
}
PHP

echo "Scoped ${#packages[@]} packages into third-party/vendor."
