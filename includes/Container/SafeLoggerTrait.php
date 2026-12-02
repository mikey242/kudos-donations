<?php
/**
 * Wrapper for the LoggerAwareTrait to ensure logger is always set.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare( strict_types=1 );

namespace IseardMedia\Kudos\Container;

use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerAwareTrait;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerInterface;
use LogicException;

trait SafeLoggerTrait {

	use LoggerAwareTrait;

	/**
	 * Adds get_logger to ensure logger is set, throws error if not.
	 *
	 * @throws LogicException If logger property not set.
	 */
	protected function get_logger(): LoggerInterface {
		if ( ! $this->logger ) {
			throw new LogicException( 'Logger not set' );
		}

		return $this->logger;
	}
}
