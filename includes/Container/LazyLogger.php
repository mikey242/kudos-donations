<?php
/**
 * Logger that builds the real logger on first use.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Container;

use Closure;
use IseardMedia\Kudos\ThirdParty\Psr\Log\AbstractLogger;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerInterface;

/**
 * Most services take a logger but most requests log nothing, so Monolog is only built (and
 * loaded) when something is logged.
 */
class LazyLogger extends AbstractLogger {

	private Closure $factory;
	private ?LoggerInterface $logger = null;

	/**
	 * Constructor.
	 *
	 * @param Closure $factory Returns the real logger.
	 */
	public function __construct( Closure $factory ) {
		$this->factory = $factory;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed   $level   The log level.
	 * @param string  $message The message.
	 * @param mixed[] $context The context.
	 */
	public function log( $level, $message, array $context = [] ): void {
		if ( null === $this->logger ) {
			$this->logger = ( $this->factory )();
		}

		$this->logger->log( $level, $message, $context );
	}
}
