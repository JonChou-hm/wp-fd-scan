<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- this file
// is never executed directly; WordPress's own core template loader always includes it from inside
// a function (via the template_include filter), so every variable below is local to that function's
// scope, not a true global, despite appearing at this file's top level.
/**
 * Default single-name template. Every section here is computed
 * dynamically from the current post's data - nothing is hard-coded.
 * A theme can override this entirely by providing its own
 * single-wpned_name.php file (see WPNED_Templates).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

WPNED_Templates::render_header();

while ( have_posts() ) :
	the_post();

	$post_id       = get_the_ID();
	$name_title    = get_the_title();
	$meaning       = get_post_meta( $post_id, '_wpned_meaning', true );
	$pronunciation = get_post_meta( $post_id, '_wpned_pronunciation', true );
	$spellings_raw = get_post_meta( $post_id, '_wpned_spellings', true );
	$rank_raw      = get_post_meta( $post_id, '_wpned_popularity_rank', true );

	$genders = get_the_terms( $post_id, 'wpned_gender' );
	$origins = get_the_terms( $post_id, 'wpned_origin' );

	$gender_names = array();
	if ( $genders && ! is_wp_error( $genders ) ) {
		foreach ( $genders as $term ) {
			$gender_names[] = $term->name;
		}
	}

	$origin_names = array();
	if ( $origins && ! is_wp_error( $origins ) ) {
		foreach ( $origins as $term ) {
			$origin_names[] = $term->name;
		}
	}

	// Roots: each kept as name + archive link + ID (the ID drives the
	// "other names sharing this root" lookup below).
	$roots      = get_the_terms( $post_id, 'wpned_root' );
	$root_items = array();
	if ( $roots && ! is_wp_error( $roots ) ) {
		foreach ( $roots as $term ) {
			$root_link = get_term_link( $term );
			if ( ! is_wp_error( $root_link ) ) {
				$root_items[] = array(
					'id'   => (int) $term->term_id,
					'name' => $term->name,
					'url'  => $root_link,
				);
			}
		}
	}
	$root_columns = class_exists( 'WPNED_Settings' ) ? (int) WPNED_Settings::get( 'default_columns', 3 ) : 3;
	$root_related = ! empty( $root_items )
		? WPNED_Shortcodes::get_names_sharing_roots( $post_id, wp_list_pluck( $root_items, 'id' ), 12 )
		: array();

	$primary_gender_term = ( $genders && ! is_wp_error( $genders ) && ! empty( $genders ) ) ? $genders[0] : null;

	$archive_link = get_post_type_archive_link( 'wpned_name' );

	$spellings = array();
	if ( '' !== trim( (string) $spellings_raw ) ) {
		foreach ( explode( ',', $spellings_raw ) as $spelling ) {
			$spelling = trim( $spelling );
			if ( '' !== $spelling ) {
				$spellings[] = $spelling;
			}
		}
	}

	$similar_names = WPNED_Similar::get_similar_names( $post_id, 20 );

	$rank = '' !== trim( (string) $rank_raw ) ? absint( $rank_raw ) : 0;
	?>

	<main id="wpned-single-name" class="wpned-single-name wpned-page-shell">
		<article <?php post_class( 'wpned-name-article' ); ?>>

			<?php echo wp_kses( WPNED_Breadcrumbs::render( WPNED_Breadcrumbs::trail() ), WPNED_Kses::allowed_html() ); ?>

			<header class="wpned-name-header">
				<h1 class="wpned-name-title"><?php echo esc_html( $name_title ); ?></h1>

				<?php
				$label_add   = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'namelist_label_add' ) : __( 'Add to my Namelist', 'estasoft-name-catalog' );
				$label_added = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'namelist_label_added' ) : __( 'Added to my Namelist', 'estasoft-name-catalog' );
				?>
				<button
					type="button"
					class="wpned-favorite-button"
					data-id="<?php echo esc_attr( $post_id ); ?>"
					data-label-add="<?php echo esc_attr( $label_add ); ?>"
					data-label-remove="<?php echo esc_attr( $label_added ); ?>"
					aria-pressed="false"
				>
					<span class="wpned-favorite-icon" aria-hidden="true">&#9825;</span>
					<span class="wpned-favorite-label"><?php echo esc_html( $label_add ); ?></span>
				</button>
			</header>

			<?php
			$share_url  = get_permalink( $post_id );
			$share_text = sprintf(
				/* translators: %s: the name */
				__( 'Check out the name %s', 'estasoft-name-catalog' ),
				$name_title
			);

			$enabled_buttons = class_exists( 'WPNED_Settings' )
				? (array) WPNED_Settings::get( 'share_buttons' )
				: array( 'x', 'facebook', 'whatsapp', 'copy_link' );
			?>
			<?php if ( ! empty( $enabled_buttons ) ) : ?>
				<div class="wpned-share-buttons">
					<span class="wpned-share-label"><?php esc_html_e( 'Share:', 'estasoft-name-catalog' ); ?></span>

					<?php if ( in_array( 'x', $enabled_buttons, true ) ) : ?>
						<a
							class="wpned-share-button wpned-share-x"
							href="<?php echo esc_url( 'https://twitter.com/intent/tweet?text=' . rawurlencode( $share_text ) . '&url=' . rawurlencode( $share_url ) ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="<?php esc_attr_e( 'Share on X (opens in a new window)', 'estasoft-name-catalog' ); ?>"
						><?php esc_html_e( 'X', 'estasoft-name-catalog' ); ?></a>
					<?php endif; ?>

					<?php if ( in_array( 'facebook', $enabled_buttons, true ) ) : ?>
						<a
							class="wpned-share-button wpned-share-facebook"
							href="<?php echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $share_url ) ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="<?php esc_attr_e( 'Share on Facebook (opens in a new window)', 'estasoft-name-catalog' ); ?>"
						><?php esc_html_e( 'Facebook', 'estasoft-name-catalog' ); ?></a>
					<?php endif; ?>

					<?php if ( in_array( 'whatsapp', $enabled_buttons, true ) ) : ?>
						<a
							class="wpned-share-button wpned-share-whatsapp"
							href="<?php echo esc_url( 'https://api.whatsapp.com/send?text=' . rawurlencode( $share_text . ' ' . $share_url ) ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="<?php esc_attr_e( 'Share on WhatsApp (opens in a new window)', 'estasoft-name-catalog' ); ?>"
						><?php esc_html_e( 'WhatsApp', 'estasoft-name-catalog' ); ?></a>
					<?php endif; ?>

					<?php if ( in_array( 'pinterest', $enabled_buttons, true ) ) : ?>
						<a
							class="wpned-share-button wpned-share-pinterest"
							href="<?php echo esc_url( 'https://pinterest.com/pin/create/button/?url=' . rawurlencode( $share_url ) . '&description=' . rawurlencode( $share_text ) ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="<?php esc_attr_e( 'Share on Pinterest (opens in a new window)', 'estasoft-name-catalog' ); ?>"
						><?php esc_html_e( 'Pinterest', 'estasoft-name-catalog' ); ?></a>
					<?php endif; ?>

					<?php if ( in_array( 'telegram', $enabled_buttons, true ) ) : ?>
						<a
							class="wpned-share-button wpned-share-telegram"
							href="<?php echo esc_url( 'https://t.me/share/url?url=' . rawurlencode( $share_url ) . '&text=' . rawurlencode( $share_text ) ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="<?php esc_attr_e( 'Share on Telegram (opens in a new window)', 'estasoft-name-catalog' ); ?>"
						><?php esc_html_e( 'Telegram', 'estasoft-name-catalog' ); ?></a>
					<?php endif; ?>

					<?php if ( in_array( 'copy_link', $enabled_buttons, true ) ) : ?>
						<button
							type="button"
							class="wpned-share-button wpned-share-copy"
							data-url="<?php echo esc_attr( $share_url ); ?>"
							data-label-default="<?php esc_attr_e( 'Copy link', 'estasoft-name-catalog' ); ?>"
							data-label-copied="<?php esc_attr_e( 'Copied!', 'estasoft-name-catalog' ); ?>"
						><?php esc_html_e( 'Copy link', 'estasoft-name-catalog' ); ?></button>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="wpned-quick-facts">
				<?php if ( ! empty( $gender_names ) ) : ?>
					<div class="wpned-quick-fact">
						<span class="wpned-quick-fact-label"><?php esc_html_e( 'Gender', 'estasoft-name-catalog' ); ?></span>
						<span class="wpned-quick-fact-value"><?php echo esc_html( implode( ', ', $gender_names ) ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $origin_names ) ) : ?>
					<div class="wpned-quick-fact">
						<span class="wpned-quick-fact-label"><?php esc_html_e( 'Origin', 'estasoft-name-catalog' ); ?></span>
						<span class="wpned-quick-fact-value"><?php echo esc_html( implode( ', ', $origin_names ) ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( $meaning ) : ?>
					<div class="wpned-quick-fact">
						<span class="wpned-quick-fact-label"><?php esc_html_e( 'Meaning', 'estasoft-name-catalog' ); ?></span>
						<span class="wpned-quick-fact-value" dir="auto"><?php echo esc_html( $meaning ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $root_items ) ) : ?>
					<div class="wpned-quick-fact">
						<span class="wpned-quick-fact-label"><?php echo esc_html( _n( 'Root', 'Roots', count( $root_items ), 'estasoft-name-catalog' ) ); ?></span>
						<span class="wpned-quick-fact-value">
							<?php
							foreach ( array_values( $root_items ) as $root_index => $root_item ) {
								if ( $root_index > 0 ) {
									echo ' + ';
								}
								printf(
									'<a class="wpned-root-link" href="%1$s">%2$s</a>',
									esc_url( $root_item['url'] ),
									esc_html( $root_item['name'] )
								);
							}
							?>
						</span>
					</div>
				<?php endif; ?>
			</div>

			<hr class="wpned-divider" />

			<?php if ( $meaning || ! empty( $gender_names ) || ! empty( $origin_names ) ) : ?>
				<section class="wpned-section">
					<h2 class="wpned-section-title">
						<?php
						/* translators: %s: the name, e.g. "Aadya" */
						echo esc_html( sprintf( __( 'What does %s mean?', 'estasoft-name-catalog' ), $name_title ) );
						?>
					</h2>
					<p class="wpned-section-body">
						<?php
						/* translators: 1: the name, 2: gender word (e.g. "Female"), 3: origin (e.g. "Indian") */
						$template = __( 'The name %1$s is primarily a %2$s name of %3$s origin', 'estasoft-name-catalog' );

						$gender_word = ! empty( $gender_names ) ? implode( '/', $gender_names ) : __( 'unisex', 'estasoft-name-catalog' );
						$origin_word = ! empty( $origin_names ) ? implode( ', ', $origin_names ) : __( 'uncertain', 'estasoft-name-catalog' );

						echo esc_html( sprintf( $template, $name_title, $gender_word, $origin_word ) );

						if ( $meaning ) {
							/* translators: %s: the meaning text */
							echo ' ' . esc_html( sprintf( __( 'that means %s.', 'estasoft-name-catalog' ), $meaning ) );
						} else {
							echo '.';
						}
						?>
					</p>

					<?php if ( $pronunciation ) : ?>
						<p class="wpned-section-body wpned-pronunciation">
							<strong><?php esc_html_e( 'Pronunciation:', 'estasoft-name-catalog' ); ?></strong>
							<span dir="auto"><?php echo esc_html( $pronunciation ); ?></span>
						</p>
					<?php endif; ?>

					<?php if ( get_the_content() ) : ?>
						<div class="wpned-name-description" dir="auto">
							<?php the_content(); ?>
						</div>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $spellings ) ) : ?>
				<section class="wpned-section">
					<h2 class="wpned-section-title">
						<span class="wpned-section-icon wpned-icon-spellings" aria-hidden="true"></span>
						<?php
						/* translators: %s: the name */
						echo esc_html( sprintf( __( 'What are different spellings of the name %s?', 'estasoft-name-catalog' ), $name_title ) );
						?>
					</h2>
					<p class="wpned-section-body">
						<?php
						// Each spelling gets its OWN dir="auto" span, not one
						// direction for the whole comma-joined line - a mixed
						// list (e.g. "Aras, ئاراس") needs each item's direction
						// detected independently, since a single dir on the
						// whole string would misjudge whichever script isn't
						// first.
						foreach ( array_values( $spellings ) as $spelling_index => $spelling ) {
							if ( $spelling_index > 0 ) {
								echo ', ';
							}
							printf( '<span dir="auto">%s</span>', esc_html( $spelling ) );
						}
						?>
					</p>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $similar_names ) ) : ?>
				<section class="wpned-section">
					<h2 class="wpned-section-title">
						<span class="wpned-section-icon wpned-icon-similar" aria-hidden="true"></span>
						<?php
						/* translators: %s: the name */
						echo esc_html( sprintf( __( 'What are similar names to %s?', 'estasoft-name-catalog' ), $name_title ) );
						?>
					</h2>
					<p class="wpned-section-body wpned-similar-names">
						<?php
						foreach ( array_values( $similar_names ) as $similar_index => $similar ) {
							if ( $similar_index > 0 ) {
								echo ', ';
							}
							printf(
								'<a href="%1$s">%2$s</a>',
								esc_url( $similar['link'] ),
								esc_html( $similar['title'] )
							);
						}
						?>
					</p>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $root_items ) && ! empty( $root_related ) ) : ?>
				<section class="wpned-section">
					<h2 class="wpned-section-title">
						<span class="wpned-section-icon wpned-icon-roots" aria-hidden="true"></span>
						<?php
						$root_name_list = implode( ' / ', wp_list_pluck( $root_items, 'name' ) );
						/* translators: %s: root name(s), e.g. "Roj" or "Roj / Da" */
						echo esc_html( sprintf( __( 'Other names built from %s', 'estasoft-name-catalog' ), $root_name_list ) );
						?>
					</h2>
					<?php echo wp_kses( WPNED_Shortcodes::render_ranked_grid( $root_related, $root_columns ), WPNED_Kses::allowed_html() ); ?>
					<p class="wpned-section-body">
						<?php
						foreach ( $root_items as $index => $root_item ) {
							if ( $index > 0 ) {
								echo ' &middot; ';
							}
							printf(
								'<a href="%1$s">%2$s</a>',
								esc_url( $root_item['url'] ),
								/* translators: %s: root name */
								esc_html( sprintf( __( 'See every name built from "%s"', 'estasoft-name-catalog' ), $root_item['name'] ) )
							);
						}
						?>
					</p>
				</section>
			<?php endif; ?>

			<hr class="wpned-divider" />

			<section class="wpned-section">
				<h2 class="wpned-section-title">
					<span class="wpned-section-icon wpned-icon-popularity" aria-hidden="true"></span>
					<?php
					/* translators: %s: the name */
					echo esc_html( sprintf( __( 'How popular is the name %s?', 'estasoft-name-catalog' ), $name_title ) );
					?>
				</h2>
				<?php if ( $rank > 0 ) : ?>
					<p class="wpned-section-body">
						<?php if ( $rank <= 100 ) : ?>
							<?php
							/* translators: 1: the name, 2: rank number */
							echo esc_html( sprintf( __( '%1$s is currently ranked #%2$d', 'estasoft-name-catalog' ), $name_title, $rank ) );
							?>
							<?php esc_html_e( 'on the', 'estasoft-name-catalog' ); ?>
						<?php else : ?>
							<?php
							/* translators: %s: the name */
							echo esc_html( sprintf( __( '%s is currently not in the top 100 on the', 'estasoft-name-catalog' ), $name_title ) );
							?>
						<?php endif; ?>
						<?php if ( $archive_link ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'wpned_orderby', 'popularity', $archive_link ) ); ?>">
								<?php esc_html_e( 'Popularity Charts', 'estasoft-name-catalog' ); ?>
							</a>
						<?php else : ?>
							<?php esc_html_e( 'Popularity Charts', 'estasoft-name-catalog' ); ?>
						<?php endif; ?>
					</p>
					<p class="wpned-section-body">
						<?php
						/* translators: 1: the name, 2: rank number */
						echo esc_html( sprintf( __( '%1$s is currently ranked #%2$d in the', 'estasoft-name-catalog' ), $name_title, $rank ) );
						?>
						<?php if ( $archive_link ) : ?>
							<a href="<?php echo esc_url( $archive_link ); ?>"><?php esc_html_e( 'name directory', 'estasoft-name-catalog' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'name directory', 'estasoft-name-catalog' ); ?>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<p class="wpned-section-body">
						<?php
						/* translators: %s: the name */
						echo esc_html( sprintf( __( '%s is not currently ranked in the', 'estasoft-name-catalog' ), $name_title ) );
						?>
						<?php if ( $archive_link ) : ?>
							<a href="<?php echo esc_url( $archive_link ); ?>"><?php esc_html_e( 'name directory', 'estasoft-name-catalog' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'name directory', 'estasoft-name-catalog' ); ?>
						<?php endif; ?>.
					</p>
				<?php endif; ?>
			</section>

		</article>
	</main>

	<?php
endwhile;

WPNED_Templates::render_footer();
