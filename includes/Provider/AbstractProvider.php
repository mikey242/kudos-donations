<?php
/**
 * Abstract vendor class.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

namespace IseardMedia\Kudos\Provider;

use IseardMedia\Kudos\Container\EncryptionAwareInterface;
use IseardMedia\Kudos\Container\EncryptionAwareTrait;
use IseardMedia\Kudos\Container\HasSettingsInterface;
use IseardMedia\Kudos\Container\SafeLoggerTrait;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerAwareInterface;

abstract class AbstractProvider implements ProviderInterface, HasSettingsInterface, EncryptionAwareInterface, LoggerAwareInterface {
	use SafeLoggerTrait;
	use EncryptionAwareTrait;

	/**
	 * {@inheritDoc}
	 */
	public static function is_enabled(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_status_notices(): array {
		return [];
	}
}
