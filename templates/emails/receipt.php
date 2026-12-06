<?php
/**
 * Donation receipt email.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 *
 * @var array $data Template data, from TemplateService::render().
 */

defined( 'ABSPATH' ) || exit;

$text              = $data['text'];
$date              = (string) mysql2date( 'd/m/y', $data['date'] );
$data['preheader'] = $text['preheader'] . ' ' . $date;

require __DIR__ . '/header.php';
?>
	<p><?php echo esc_html( $text['body'] ); ?></p>
	<table class="purchase" width="100%" cellpadding="0" cellspacing="0" role="presentation">
		<?php if ( ! empty( $data['campaign_name'] ) ) : ?>
			<tr>
				<td><h3><?php echo esc_html( $text['campaign'] . ': ' . $data['campaign_name'] ); ?></h3></td>
			</tr>
		<?php endif; ?>
		<tr>
			<td>
				<h3><?php echo esc_html( $text['order_id'] . ': ' . $data['receipt_id'] ); ?></h3></td>
			<td>
				<h3 class="align-right"><?php echo esc_html( $text['date'] . ': ' . $date ); ?></h3></td>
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
					<tr>
						<td width="80%" class="purchase_item"><span class="f-fallback"><?php echo esc_html( $data['description'] ); ?></span></td>
						<td class="align-right purchase_item" width="20%"><span
									class="f-fallback"><?php echo esc_html( $data['amount'] ); ?></span></td>
					</tr>
					<tr>
						<td width="80%" class="purchase_footer" valign="middle">
							<p class="f-fallback purchase_total purchase_total--label"><?php echo esc_html( $text['total'] ); ?></p>
						</td>
						<td width="20%" class="purchase_footer" valign="middle">
							<p class="f-fallback purchase_total"><?php echo esc_html( $data['amount'] ); ?></p>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
	<p><?php echo esc_html( $text['thanks'] ); ?>,
		<br><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
	<!-- Cancel subscription -->
	<?php if ( ! empty( $data['cancel_url'] ) ) : ?>
		<table class="body-sub" role="presentation">
			<tr>
				<td>
					<p class="f-fallback sub"><?php echo esc_html( $text['cancel_sub'] ); ?> <a
								href="<?php echo esc_url( $data['cancel_url'] ); ?>"><?php echo esc_html( $text['cancel_sub_button'] ); ?></a>.</p>
				</td>
			</tr>
		</table>
	<?php endif; ?>
<?php
require __DIR__ . '/footer.php';
