<?php
/**
 * "Which Facebook Page does this website publish to?"
 *
 * Meta's consent screen grants ACCESS to Pages; it never asks where to publish.
 * A customer who manages two Pages is therefore bound to one of them without
 * ever having chosen it, so this has to be asked somewhere.
 *
 * Rendered twice:
 *  - as a BLOCKING popup the moment a Meta connection comes back, because a
 *    notice on the page is easy to scroll past and the cost of scrolling past
 *    it is publishing under someone else's brand;
 *  - quietly on the Networks tab forever after, so it stays changeable.
 *
 * The popup is a plain form inside a fixed overlay: with CSS or JS broken it
 * degrades to the same form rendered inline, never to a locked-out page.
 *
 * @package Historification
 * @var array|WP_Error|null $status             Decoded /v1/oauth/status response.
 * @var bool                $hsf_pick_prominent Show the blocking popup version.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View partial.

$hsf_pages = Historification_OAuth::page_choices( $status );
if ( count( $hsf_pages ) < 2 ) {
	return; // Nothing to choose between.
}
$hsf_modal   = ! empty( $hsf_pick_prominent );
$hsf_current = Historification_OAuth::account_for( $status, 'facebook' );
$hsf_site    = wp_parse_url( home_url(), PHP_URL_HOST );
$hsf_id      = $hsf_modal ? 'hsf-page-id-modal' : 'hsf-page-id-tab';

// When the Page we landed on already serves another website it is probably the
// wrong one, so don't pre-answer the question: make them pick.
$hsf_suspect = $hsf_current['other_sites'] > 0;

if ( $hsf_modal ) : ?>
<div class="hsf-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="hsf-modal-title">
	<div class="hsf-modal">
<?php endif; ?>

	<form method="post"
		action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
		class="hsf-page-pick<?php echo $hsf_modal ? ' hsf-page-pick-modal' : ''; ?>">
		<input type="hidden" name="action" value="historification_choose_page" />
		<?php wp_nonce_field( 'historification_choose_page' ); ?>

		<?php if ( $hsf_modal ) : ?>
			<h2 id="hsf-modal-title"><?php esc_html_e( 'Which Facebook Page should this website publish to?', 'historification' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: this website's domain */
					esc_html__( 'You gave Historification access to more than one Page. Everything %s publishes will go to the Page you choose here.', 'historification' ),
					'<strong>' . esc_html( $hsf_site ) . '</strong>'
				);
				?>
			</p>
			<?php if ( $hsf_suspect ) : ?>
				<p class="hsf-page-pick-alarm">
					<?php
					printf(
						/* translators: %s: the Page currently selected */
						esc_html__( 'Right now it is set to %s — a Page another website already publishes to, so it is probably not the right one for this site.', 'historification' ),
						'<strong>' . esc_html( $hsf_current['name'] ) . '</strong>'
					);
					?>
				</p>
			<?php endif; ?>
		<?php else : ?>
			<label for="<?php echo esc_attr( $hsf_id ); ?>">
				<strong><?php esc_html_e( 'Publish to this Facebook Page', 'historification' ); ?></strong>
			</label>
		<?php endif; ?>

		<div class="hsf-page-pick-row">
			<select name="page_id" id="<?php echo esc_attr( $hsf_id ); ?>" required>
				<?php if ( $hsf_modal && $hsf_suspect ) : ?>
					<option value="" selected disabled><?php esc_html_e( '— choose a Page —', 'historification' ); ?></option>
				<?php endif; ?>
				<?php foreach ( $hsf_pages as $hsf_choice ) : ?>
					<option value="<?php echo esc_attr( $hsf_choice['id'] ); ?>"
						<?php echo ( ! $hsf_suspect ) ? selected( $hsf_current['id'], $hsf_choice['id'], false ) : ''; ?>>
						<?php echo esc_html( $hsf_choice['name'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button<?php echo $hsf_modal ? ' button-primary button-hero' : ''; ?>">
				<?php echo $hsf_modal ? esc_html__( 'Confirm and continue', 'historification' ) : esc_html__( 'Use this Page', 'historification' ); ?>
			</button>
		</div>

		<p class="description">
			<?php esc_html_e( 'Instagram publishes to the account linked to the same Page.', 'historification' ); ?>
			<?php if ( $hsf_modal ) : ?>
				<?php esc_html_e( 'You can change this later on the Networks tab.', 'historification' ); ?>
			<?php endif; ?>
		</p>
	</form>

<?php if ( $hsf_modal ) : ?>
	</div>
</div>
<script>
	( function () {
		var back = document.querySelector( '.hsf-modal-backdrop' );
		if ( ! back ) { return; }
		// Move it out to <body>: inside the admin markup an ancestor stacking
		// context lets WordPress's admin bar paint over the overlay, which both
		// looks broken and leaves a way to click past the question.
		document.body.appendChild( back );
		document.body.classList.add( 'hsf-modal-open' );
		var sel = document.getElementById( <?php echo wp_json_encode( $hsf_id ); ?> );
		if ( sel ) { sel.focus(); }
	} )();
</script>
<?php endif; ?>
