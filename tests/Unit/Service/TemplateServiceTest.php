<?php
/**
 * TemplateService tests.
 */

namespace IseardMedia\Kudos\Tests\Service;

use IseardMedia\Kudos\Service\TemplateService;
use IseardMedia\Kudos\ThirdParty\Psr\Log\LoggerInterface;
use IseardMedia\Kudos\ThirdParty\Psr\Log\NullLogger;
use WP_UnitTestCase;

/**
 * @covers \IseardMedia\Kudos\Service\TemplateService
 */
class TemplateServiceTest extends WP_UnitTestCase {

	private const XSS = '<script>alert(1)</script>';

	private TemplateService $templates;

	public function set_up(): void {
		parent::set_up();
		$this->templates = new TemplateService();
		$this->templates->setLogger( new NullLogger() );
	}

	public function test_message_email_escapes_header_and_message(): void {
		$html = $this->templates->render(
			'emails/message.php',
			[
				'header'  => 'Hello ' . self::XSS,
				'message' => 'Body ' . self::XSS,
			]
		);

		$this->assertStringStartsWith( '<!DOCTYPE html', (string) $html );
		$this->assertStringContainsString( '<h1>Hello &lt;script&gt;', $html );
		$this->assertStringContainsString( '<p>Body &lt;script&gt;', $html );
		$this->assertStringNotContainsString( self::XSS, $html );
		$this->assertStringContainsString( '</html>', $html );
	}

	public function test_receipt_email(): void {
		$html = $this->templates->render( 'emails/receipt.php', $this->receipt_email_data() );

		$this->assertStringContainsString( 'This is a receipt: 05/03/26', $html, 'The preheader shows the donation date.' );
		$this->assertStringContainsString( 'Date: 05/03/26', $html );
		$this->assertStringContainsString( 'Campaign name: Roof &lt;script&gt;', $html );
		$this->assertStringContainsString( 'Order ID: T-2026-12', $html );
		$this->assertStringContainsString( '€12.50', $html );
		$this->assertStringContainsString( 'href="https://example.org/?kudos_action=cancel&#038;id=1"', $html );
		$this->assertStringNotContainsString( self::XSS, $html );
	}

	public function test_receipt_email_without_campaign_or_cancel_link(): void {
		$html = $this->templates->render(
			'emails/receipt.php',
			array_merge(
				$this->receipt_email_data(),
				[
					'campaign_name' => '',
					'cancel_url'    => '',
				]
			)
		);

		$this->assertStringNotContainsString( 'Campaign name', $html );
		$this->assertStringNotContainsString( 'Want to cancel', $html );
	}

	public function test_receipt_pdf(): void {
		$html = $this->templates->render(
			'pdf/receipt.php',
			[
				'id'              => '2026_7',
				'date'            => '2026-03-05 14:30:00',
				'company_name'    => 'Acme <em>Charity</em>',
				'company_address' => "1 High Street\nLondon " . self::XSS,
				'vat_number'      => 'GB123',
				'currency_symbol' => '€',
				'items'           => [
					'Donation ' . self::XSS => '12.50',
					'VAT'                   => 0,
				],
				'total'           => '12.50',
				'donor_business'  => '',
				'donor_name'      => 'Jane ' . self::XSS,
				'donor_street'    => '2 Low Road',
				'donor_postcode'  => 'AB1 2CD',
				'donor_city'      => 'Leeds',
				'donor_country'   => 'UK',
				'text'            => [
					'receipt'     => 'Receipt',
					'date'        => 'Date',
					'to'          => 'To',
					'from'        => 'From',
					'description' => 'Description',
					'amount'      => 'Amount',
					'total'       => 'Total',
					'vat_number'  => 'VAT Number',
					'created_by'  => 'Created by',
				],
			]
		);

		$this->assertStringContainsString( 'Receipt: 2026_7', $html );
		$this->assertStringContainsString( 'Date: 05/03/26', $html );
		$this->assertStringContainsString( 'Acme <em>Charity</em>', $html, 'The company name may hold markup.' );
		$this->assertStringContainsString( "1 High Street<br />\nLondon &lt;script&gt;", $html );
		$this->assertStringContainsString( 'Jane &lt;script&gt;', $html );
		$this->assertStringContainsString( 'AB1 2CD Leeds', $html );
		$this->assertStringContainsString( '€12.50', $html );
		$this->assertStringContainsString( '€0', $html );
		$this->assertStringContainsString( 'VAT Number: GB123', $html );
		$this->assertStringNotContainsString( self::XSS, $html );
	}

	public function test_missing_template_returns_null_and_logs(): void {
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->once() )->method( 'critical' );
		$this->templates->setLogger( $logger );

		$this->assertNull( $this->templates->render( 'emails/missing.php' ) );
	}

	/**
	 * Receipt email data as MailerService builds it.
	 */
	private function receipt_email_data(): array {
		return [
			'name'          => 'Jane ' . self::XSS,
			'date'          => '2026-03-05 14:30:00',
			'description'   => 'Donation ' . self::XSS,
			'amount'        => '€12.50',
			'receipt_id'    => 'T-2026-12',
			'campaign_name' => 'Roof ' . self::XSS,
			'cancel_url'    => 'https://example.org/?kudos_action=cancel&id=1',
			'text'          => [
				'preheader'         => 'This is a receipt:',
				'body'              => 'Thanks for your donation.',
				'campaign'          => 'Campaign name',
				'order_id'          => 'Order ID',
				'date'              => 'Date',
				'description'       => 'Description',
				'amount'            => 'Amount',
				'total'             => 'Total',
				'thanks'            => 'Thanks',
				'cancel_sub'        => 'Want to cancel your subscription?',
				'cancel_sub_button' => 'Click here',
			],
		];
	}
}
