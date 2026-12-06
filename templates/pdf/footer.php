<?php
/**
 * Receipt PDF layout, after the body.
 *
 * @link https://code.iseard.media/michael/kudos-donations
 *
 * @copyright 2026 Iseard Media
 *
 * @var array $data Template data, from TemplateService::render().
 */

defined( 'ABSPATH' ) || exit;
?>
									</div>
								</td>
							</tr>
						</table>
					</td>
				</tr>
				<tr>
					<td>
						<table class="email-footer" align="center" width="570" cellpadding="0" cellspacing="0"
								role="presentation">
							<tr>
								<td class="content-cell" align="center">
									<p class="sub align-center">
										&copy; <?php echo esc_html( wp_date( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?>
										<?php if ( ! empty( $data['vat_number'] ) ) : ?>
											| <?php echo esc_html( $data['text']['vat_number'] . ': ' . $data['vat_number'] ); ?>
										<?php endif; ?>
									</p>
								</td>
							</tr>
						</table>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body></html>