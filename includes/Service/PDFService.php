<?php
/**
 * PDF Generating service.
 *
 * @link https://code.iseard.media/michael/kudos-donations/
 *
 * @copyright 2026 Iseard Media
 */

declare(strict_types=1);

namespace IseardMedia\Kudos\Service;

use Exception;
use IseardMedia\Kudos\Container\ActivationAwareInterface;
use IseardMedia\Kudos\Notice\Notice;
use IseardMedia\Kudos\Notice\NoticeManager;
use IseardMedia\Kudos\ThirdParty\Dompdf\Dompdf;
use IseardMedia\Kudos\ThirdParty\Dompdf\Options;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerAwareInterface;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerAwareTrait;

class PDFService implements ActivationAwareInterface, LoggerAwareInterface {

	use LoggerAwareTrait;

	public const INVOICE_DIR = KUDOS_STORAGE_DIR . 'invoices/';
	private const FONTS_DIR  = KUDOS_CACHE_DIR . 'fonts/';
	private TemplateService $templates;

	/**
	 * Pdf constructor.
	 *
	 * @param TemplateService $templates TemplateService.
	 */
	public function __construct( TemplateService $templates ) {
		$this->templates = $templates;
	}

	/**
	 * Creates a configured Dompdf. Built per PDF rather than in the constructor: ReceiptService,
	 * which holds this service, is built on every request.
	 */
	private function create_dompdf(): Dompdf {
		$options = new Options();
		$options->setIsRemoteEnabled( true );
		$options->setDefaultFont( 'sans-serif' );
		$options->setFontDir( self::FONTS_DIR );
		$options->setFontCache( self::FONTS_DIR );
		$options->setFontHeightRatio( 1 );
		$options->setIsFontSubsettingEnabled( true );
		$options->setDefaultPaperSize( 'A4' );

		return new Dompdf( $options );
	}

	/**
	 * Create the invoice and font cache directories.
	 */
	public function on_plugin_activation(): void {
		if ( wp_mkdir_p( self::INVOICE_DIR ) && wp_mkdir_p( self::FONTS_DIR ) ) {
			$this->logger->info( 'Receipt directory created successfully.', [ 'location' => self::INVOICE_DIR ] );
		} else {
			$this->logger->info( 'Unable to create invoice directory.', [ 'location' => self::INVOICE_DIR ] );
		}
	}

	/**
	 * Streams the provided PDF, handling any exceptions.
	 *
	 * @param string $file The full path to the file.
	 */
	public function stream( string $file ): void {
		try {
			$body = $this->get_file_contents( $file );
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: inline; filename=' . basename( $file ) . ' ' );
			header( 'Content-Length: ' . \strlen( $body ) );
			header( 'Accept-Ranges: bytes' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $body;
			exit;
		} catch ( Exception $e ) {
			NoticeManager::add_notice(
				new Notice(
					'pdf-fetch-error',
					__( 'Error fetching invoice. Please check log for details.', 'kudos-donations' ),
					Notice::ERROR,
					true
				)
			);
			$this->logger->warning( $e->getMessage(), [ 'file' => $file ] );
		}
	}

	/**
	 * Streams the provided PDF.
	 *
	 * @throws Exception If the file does not exist or an error occurs during streaming.
	 *
	 * @param string $file The full path to the file.
	 */
	private function get_file_contents( string $file ): string {
		if ( ! file_exists( $file ) ) {
			throw new Exception( esc_html( 'File not found: ' . $file ) );
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$body = file_get_contents( $file );
		if ( empty( $body ) ) {
			throw new Exception( esc_html( __( 'Unable to read PDF file.', 'kudos-donations' ) ) );
		}

		return $body;
	}

	/**
	 * Generates and outputs / streams the pdf.
	 *
	 * @param string $file The output file.
	 * @param string $template Template to use.
	 * @param array  $data Data to pass to template.
	 */
	public function generate( string $file, string $template, array $data ): ?string {

		$target_dir = \dirname( $file );
		wp_mkdir_p( $target_dir );

		// Check if target folder is writeable.
		if ( ! wp_is_writable( $target_dir ) ) {
			NoticeManager::add_notice( new Notice( 'pdf-dir-not-writable', __( 'Cannot generate PDF. Directory not writeable', 'kudos-donations' ) . ': ' . $target_dir, Notice::ERROR, true ) );
			return null;
		}

		try {
			$dompdf = $this->create_dompdf();
			$dompdf->loadHtml(
				$this->templates->render( $template, $data )
			);

			$dompdf->render();

			$pdf = $dompdf->output();

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( file_put_contents( $file, $pdf ) > 0 ) {
				$this->logger->debug( 'PDF successfully generated', [ 'file' => $file ] );

				return $file;
			}

			return null;

		} catch ( \Throwable $e ) {
			$this->logger->critical( $e->getMessage(), $data );

			return null;
		}
	}
}
