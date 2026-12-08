<?php
/**
 * The accessibility statement screen.
 *
 * @package Auditwright
 *
 * @var array $context Statement context.
 * @var int   $page_id Existing statement page, or 0.
 * @var string $notice Result of the last action.
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

$auditwright_notices = array(
	'saved'       => array( 'success', __( 'Saved.', 'auditwright-wcag-accessibility-scanner' ) ),
	'created'     => array( 'success', __( 'Statement created as a draft page. Review it, then publish it yourself.', 'auditwright-wcag-accessibility-scanner' ) ),
	'updated'     => array( 'success', __( 'The statement page has been brought up to date with the latest scan.', 'auditwright-wcag-accessibility-scanner' ) ),
	'no-scan'     => array( 'error', __( 'Scan the site first. There is nothing to base a statement on yet.', 'auditwright-wcag-accessibility-scanner' ) ),
	'page-failed' => array( 'error', __( 'The page could not be created.', 'auditwright-wcag-accessibility-scanner' ) ),
);

$auditwright_may_claim_full = Statement::may_claim_full( $context['outstanding'] );
?>
<div class="wrap auditwright">
	<h1><?php esc_html_e( 'Accessibility statement', 'auditwright-wcag-accessibility-scanner' ); ?></h1>

	<?php if ( isset( $auditwright_notices[ $notice ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $auditwright_notices[ $notice ][0] ); ?> is-dismissible">
			<p><?php echo esc_html( $auditwright_notices[ $notice ][1] ); ?></p>
		</div>
	<?php endif; ?>

	<p class="auditwright-lede">
		<?php
		esc_html_e(
			'Publishing an accessibility statement is expected of sites covered by the European Accessibility Act. It has to say what standard you are aiming at, how the site was assessed, when that happened, and what is still wrong. This one is written from your last scan rather than from memory, so it can be brought back up to date every time you scan.',
			'auditwright-wcag-accessibility-scanner'
		);
		?>
	</p>

	<?php if ( ! $context['has_scan'] ) : ?>
		<div class="auditwright-empty">
			<p><?php esc_html_e( 'No scan yet.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
			<p class="description">
				<?php esc_html_e( 'A statement generated without one would just be a form you filled in, which is the thing this is meant to replace.', 'auditwright-wcag-accessibility-scanner' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_SLUG ) ); ?>">
					<?php esc_html_e( 'Scan the site', 'auditwright-wcag-accessibility-scanner' ); ?>
				</a>
			</p>
		</div>
		<?php return; ?>
	<?php endif; ?>

	<?php if ( Statement::is_stale() ) : ?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'The published statement is out of date.', 'auditwright-wcag-accessibility-scanner' ); ?></strong>
				<?php esc_html_e( 'It was generated from an earlier scan. A statement describing a state your site is no longer in is a written claim you cannot support, so update it.', 'auditwright-wcag-accessibility-scanner' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="auditwright-statement-form">
		<?php wp_nonce_field( 'auditwright_statement' ); ?>
		<input type="hidden" name="action" value="auditwright_statement_save" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="auditwright_statement_org"><?php esc_html_e( 'Responsible organisation', 'auditwright-wcag-accessibility-scanner' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="auditwright_statement_org"
						name="auditwright_statement_org"
						value="<?php echo esc_attr( $context['org'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Who is answerable for this site. Usually the site owner, not the agency.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="auditwright_statement_contact"><?php esc_html_e( 'Feedback contact', 'auditwright-wcag-accessibility-scanner' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="auditwright_statement_contact"
						name="auditwright_statement_contact"
						value="<?php echo esc_attr( $context['contact'] ); ?>" />
					<p class="description"><?php esc_html_e( 'An email address or the URL of a contact form. Someone who cannot use the site has to be able to tell you so.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="auditwright_statement_manual"><?php esc_html_e( 'Manual testing carried out', 'auditwright-wcag-accessibility-scanner' ); ?></label>
				</th>
				<td>
					<input type="text" class="large-text" id="auditwright_statement_manual"
						name="auditwright_statement_manual"
						value="<?php echo esc_attr( $context['manual'] ); ?>"
						placeholder="<?php esc_attr_e( 'Keyboard-only testing and NVDA screen reader testing on key journeys, March 2026.', 'auditwright-wcag-accessibility-scanner' ); ?>" />
					<p class="description">
						<?php
						esc_html_e(
							'Describe any testing a person did, in your own words. Leave it empty if none was done and the statement will say so. This is the only field that unlocks a claim of full conformance, because an automated scan alone can never support one.',
							'auditwright-wcag-accessibility-scanner'
						);
						?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="auditwright_statement_status"><?php esc_html_e( 'Conformance status', 'auditwright-wcag-accessibility-scanner' ); ?></label>
				</th>
				<td>
					<select id="auditwright_statement_status" name="auditwright_statement_status">
						<option value="<?php echo esc_attr( Statement::STATUS_PARTIAL ); ?>" <?php selected( $context['status'], Statement::STATUS_PARTIAL ); ?>>
							<?php esc_html_e( 'Partially conformant', 'auditwright-wcag-accessibility-scanner' ); ?>
						</option>
						<option value="<?php echo esc_attr( Statement::STATUS_NONE ); ?>" <?php selected( $context['status'], Statement::STATUS_NONE ); ?>>
							<?php esc_html_e( 'Non-conformant', 'auditwright-wcag-accessibility-scanner' ); ?>
						</option>
						<option value="<?php echo esc_attr( Statement::STATUS_FULL ); ?>" <?php selected( $context['status'], Statement::STATUS_FULL ); ?> <?php disabled( ! $auditwright_may_claim_full ); ?>>
							<?php esc_html_e( 'Fully conformant', 'auditwright-wcag-accessibility-scanner' ); ?>
						</option>
					</select>

					<?php if ( ! $auditwright_may_claim_full ) : ?>
						<p class="description">
							<?php if ( $context['outstanding'] > 0 ) : ?>
								<?php
								printf(
									/* translators: %d: number of outstanding failures. */
									esc_html( _n(
										'Full conformance cannot be selected: the last scan left %d automated failure outstanding.',
										'Full conformance cannot be selected: the last scan left %d automated failures outstanding.',
										$context['outstanding'],
										'auditwright-wcag-accessibility-scanner'
									) ),
									esc_html( $context['outstanding'] )
								);
								?>
							<?php else : ?>
								<?php esc_html_e( 'Automated testing found nothing outstanding, which is not the same as conformance. Record what manual testing was done above and this becomes selectable.', 'auditwright-wcag-accessibility-scanner' ); ?>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="auditwright_statement_enforcement"><?php esc_html_e( 'Complaints procedure', 'auditwright-wcag-accessibility-scanner' ); ?></label>
				</th>
				<td>
					<textarea id="auditwright_statement_enforcement" name="auditwright_statement_enforcement"
						class="large-text" rows="3"><?php echo esc_textarea( $context['enforcement'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Optional. Where somebody can escalate if your answer does not satisfy them. In the EU this is usually the national enforcement body.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save details', 'auditwright-wcag-accessibility-scanner' ) ); ?>
	</form>

	<h2><?php esc_html_e( 'Preview', 'auditwright-wcag-accessibility-scanner' ); ?></h2>

	<p class="description">
		<?php
		printf(
			/* translators: 1: number of pages, 2: date of the scan. */
			esc_html__( 'Generated from the scan of %1$d pages on %2$s.', 'auditwright-wcag-accessibility-scanner' ),
			esc_html( $context['pages'] ),
			esc_html( $context['assessed_on'] ? mysql2date( get_option( 'date_format' ), $context['assessed_on'] ) : '—' )
		);
		?>
	</p>

	<div class="auditwright-statement-preview">
		<?php
		// The statement is assembled from escaped parts in render_html(), which
		// is the point at which every value is made safe. Re-escaping here would
		// print the markup instead of rendering it.
		echo wp_kses_post( Statement::render_html( $context ) );
		?>
	</div>

	<div class="auditwright-statement-actions">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'auditwright_statement_publish' ); ?>
			<input type="hidden" name="action" value="auditwright_statement_publish" />
			<button type="submit" class="button button-primary">
				<?php
				echo $page_id
					? esc_html__( 'Update the statement page', 'auditwright-wcag-accessibility-scanner' )
					: esc_html__( 'Create as a draft page', 'auditwright-wcag-accessibility-scanner' );
				?>
			</button>
			<?php if ( $page_id ) : ?>
				<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $page_id, 'raw' ) ); ?>">
					<?php esc_html_e( 'Edit the page', 'auditwright-wcag-accessibility-scanner' ); ?>
				</a>
				<a class="button-link" href="<?php echo esc_url( (string) get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'View it', 'auditwright-wcag-accessibility-scanner' ); ?>
				</a>
			<?php endif; ?>
		</form>
	</div>

	<p class="description">
		<?php
		esc_html_e(
			'Auditwright creates the page as a draft and never publishes it for you. What your site claims about its own accessibility is a decision for the person answerable for the site.',
			'auditwright-wcag-accessibility-scanner'
		);
		?>
	</p>
</div>
