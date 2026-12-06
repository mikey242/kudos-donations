<?php
/**
 * TemplateService.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Service;

use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerAwareInterface;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerAwareTrait;
use Throwable;

class TemplateService implements LoggerAwareInterface {

	use LoggerAwareTrait;

	public const TEMPLATE_DIR = KUDOS_PLUGIN_DIR . 'templates/';

	/**
	 * Renders a template from the templates folder and returns the output.
	 *
	 * Templates are plain PHP and must escape their own output. They see the data as $data.
	 *
	 * @param string $template The template path, relative to the templates folder, e.g. emails/receipt.php.
	 * @param array  $data     The data the template uses.
	 */
	public function render( string $template, array $data = [] ): ?string {
		$file = self::TEMPLATE_DIR . $template;
		if ( ! is_readable( $file ) ) {
			$this->logger->critical( 'Template not found.', [ 'template' => $template ] );
			return null;
		}

		ob_start();
		try {
			self::include_template( $file, $data );
		} catch ( Throwable $e ) {
			ob_end_clean();
			$this->logger->critical(
				$e->getMessage(),
				[
					'location' => $e->getFile(),
					'line'     => $e->getLine(),
				]
			);

			return null;
		}

		return (string) ob_get_clean();
	}

	/**
	 * Includes the template in a scope holding only $file and $data.
	 *
	 * @param string $file The template file.
	 * @param array  $data The data the template uses.
	 */
	private static function include_template( string $file, array $data ): void { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The template reads $data.
		require $file;
	}
}
