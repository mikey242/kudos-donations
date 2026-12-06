<?php
/**
 * Email layout, after the body.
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
									<p class="f-fallback sub align-center u-margin-bottom-none">
										&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <a
												href="<?php echo esc_url( get_bloginfo( 'url' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
									</p>
									<p style="font-style: italic;"
										class="f-fallback sub align-center"><?php echo esc_html( get_bloginfo( 'description' ) ); ?></p>
								</td>
							</tr>
						</table>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>