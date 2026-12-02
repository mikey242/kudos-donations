<?php

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

/**
 * Scoper config for the psr/* interface packages.
 *
 * Other plugins commonly ship unscoped psr/container or psr/log at different
 * major versions with incompatible signatures (e.g. psr/container 1.0's untyped
 * `get($id)`), and whichever loads first wins. Prefixing them keeps our scoped
 * libraries bound to our own copy.
 */
return [
	'finders'  => [
		Finder::create()
			->files()
			->ignoreVCS( true )
			->ignoreDotFiles( true )
			->name( '*.php' )
			->in( 'vendor/psr' ),
	],
	'patchers' => [],
];
