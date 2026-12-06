<?php
/**
 * Donation receipt PDF.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 *
 * @var array $data Template data, from TemplateService::render().
 */

defined( 'ABSPATH' ) || exit;

$text = $data['text'];

require __DIR__ . '/header.php';
?>
	<table class="purchase" width="100%" cellpadding="0" cellspacing="0" role="presentation">
		<tr>
			<td>
				<h1><?php echo esc_html( $text['receipt'] . ': ' . $data['id'] ); ?></h1>
				<h3 ><?php echo esc_html( $text['date'] . ': ' . mysql2date( 'd/m/y', $data['date'] ) ); ?></h3>
			</td>
		</tr>
		<tr>
			<td style="vertical-align: top;">
				<p><?php echo esc_html( $text['from'] ); ?>:</p>
				<h2 style="margin-bottom:0"><?php echo wp_kses_post( $data['company_name'] ); ?></h2>
				<p><?php echo nl2br( esc_html( (string) $data['company_address'] ) ); ?></p>
			</td>
			<td style="vertical-align: top;"  class="align-right">
				<p><?php echo esc_html( $text['to'] ); ?>:</p>
				<h2 style="margin-bottom:0"><?php echo esc_html( $data['donor_name'] ?? '' ); ?></h2>
				<p>
					<?php echo esc_html( $data['donor_business'] ?? '' ); ?>
					<?php echo esc_html( $data['donor_street'] ?? '' ); ?><br/>
					<?php echo esc_html( ( $data['donor_postcode'] ?? '' ) . ' ' . ( $data['donor_city'] ?? '' ) ); ?><br/>
					<?php echo esc_html( $data['donor_country'] ?? '' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<td colspan="2">
				<table class="purchase_content" width="100%" cellpadding="0" cellspacing="0">
					<tr>
						<th class="purchase_heading" align="left">
							<p class="f-fallback"><?php echo esc_html( $text['description'] ); ?></p>
						</th>
						<th class="purchase_heading" align="right">
							<p class="f-fallback"><?php echo esc_html( $text['amount'] ); ?></p>
						</th>
					</tr>
					<?php foreach ( $data['items'] as $description => $value ) : ?>
						<tr>
							<td width="80%" class="purchase_item"><span class="f-fallback"><?php echo esc_html( $description ); ?></span></td>
							<td class="purchase_item align-right" width="20%"><span class="f-fallback"><?php echo esc_html( $data['currency_symbol'] . $value ); ?></span></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<td width="80%" class="purchase_footer" valign="middle">
							<p class="f-fallback purchase_total purchase_total--label"><?php echo esc_html( $text['total'] ); ?></p>
						</td>
						<td width="20%" class="purchase_footer" valign="middle">
							<p class="f-fallback purchase_total"><?php echo esc_html( $data['currency_symbol'] . $data['total'] ); ?></p>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
<?php
require __DIR__ . '/footer.php';
