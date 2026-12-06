<?php
/**
 * Email with a plain message, e.g. the test email.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 *
 * @var array $data Template data, from TemplateService::render().
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
	<p><?php echo esc_html( $data['message'] ?? '' ); ?></p>
<?php
require __DIR__ . '/footer.php';
