<?php
/**
 * Pojedyncza karta wpisu w kalendarzu (HTML, spójna z view-week).
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wspólne renderowanie <article> dla ekranu i odpowiedzi REST.
 */
class DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Item_Render {

	/**
	 * Pojedyncza karta w kolumnie dnia.
	 *
	 * @param WP_Post $p   Wpis.
	 * @param string  $day Klucz Y-m-d dnia w widoku; pusty dla paska bocznego.
	 * @param bool    $is_sidebar  Prawda = szkice, bez przycisków szybkiej edycji (lub włącz wszędzie).
	 * @return void
	 */
	public static function article( WP_Post $p, $day, $is_sidebar = false ) {
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-category-colors.php';

		$pid    = (int) $p->ID;
		$edit   = get_edit_post_link( $pid, 'raw' );
		$time   = get_post_time( 'H:i', false, $p, true );
		$status = (string) get_post_status( $p );
		$status_label = '';
		if ( in_array( $status, array( 'future', 'draft', 'pending' ), true ) ) {
			$st_o = get_post_status_object( $status );
			$status_label = ( $st_o && isset( $st_o->label ) ) ? (string) $st_o->label : $status;
		}
		$cats  = get_the_category( $pid );
		$tags  = get_the_tags( $pid );
		$tag_t = is_array( $tags ) && ! empty( $tags ) ? wp_list_pluck( $tags, 'name' ) : array();
		$first_c = ( is_array( $cats ) && ! empty( $cats ) && isset( $cats[0]->term_id ) ) ? (int) $cats[0]->term_id : 0;
		$ac_bg   = $first_c > 0 ? DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors::get_display( $first_c ) : '#94a3b8';
		$link    = is_string( $edit ) && '' !== $edit
			? $edit
			: ( get_permalink( $pid ) ? (string) get_permalink( $pid ) : '' );
		$editor_url = is_string( $edit ) && '' !== $edit ? $edit : '';
		$can_trash  = current_user_can( 'delete_post', $pid );

		$cat_ids = is_array( $cats ) && ! empty( $cats ) ? array_map( 'intval', wp_list_pluck( $cats, 'term_id' ) ) : array();
		$day_attr = (string) $day;
		$ymd      = '';
		$hi       = '';
		if ( ! empty( $p->post_date ) ) {
			$ymd = substr( (string) $p->post_date, 0, 10 );
			$hi  = is_string( $p->post_date ) && strlen( (string) $p->post_date ) >= 16
				? substr( (string) $p->post_date, 11, 5 ) : ( $time ? $time : '12:00' );
		} else {
			$ymd = $day_attr;
			$hi  = $time ? $time : '12:00';
		}
		$tag_str  = is_array( $tag_t ) ? implode( ', ', $tag_t ) : '';
		$title_es = (string) get_the_title( $p );
		$cat_for_attr = wp_json_encode( $cat_ids, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $cat_for_attr ) {
			$cat_for_attr = '[]';
		}
		?>
<article
	class="dpc-item<?php echo $is_sidebar ? ' dpc-item--sidebar' : ''; ?>"
	data-dpc-id="<?php echo esc_attr( (string) $pid ); ?>"
	data-dpc-day="<?php echo esc_attr( $day_attr ); ?>"
	data-dpc-ymd="<?php echo esc_attr( $ymd ); ?>"
	data-dpc-hi="<?php echo esc_attr( $hi ); ?>"
	data-dpc-cats="<?php echo esc_attr( (string) $cat_for_attr ); ?>"
	data-dpc-tags="<?php echo esc_attr( $tag_str ); ?>"
	data-dpc-title="<?php echo esc_attr( $title_es ); ?>"
	<?php if ( '' !== $editor_url ) : ?>
	data-dpc-editor-url="<?php echo esc_attr( esc_url_raw( $editor_url ) ); ?>"
	<?php endif; ?>
	style="--dpc-accent:<?php echo esc_attr( $ac_bg ); ?>;">
	<div class="dpc-item__top">
		<div class="dpc-time-row">
			<time class="dpc-time" datetime="<?php echo esc_attr( $p->post_date ? mysql2date( 'c', (string) $p->post_date, false ) : '' ); ?>"><?php echo esc_html( $time ? $time : '—' ); ?></time>
			<?php if ( '' !== $status_label && 'publish' !== $status ) : ?>
				<span class="dpc-pill dpc-pill--status" title="<?php echo esc_attr( $status_label ); ?>"><?php echo esc_html( $status_label ); ?></span>
			<?php endif; ?>
			<?php
			$c_list_top = is_array( $cats ) ? $cats : array();
			if ( ! empty( $c_list_top ) ) :
				?>
			<div class="dpc-badges-row dpc-badges-row--top" aria-label="<?php echo esc_attr( __('Categories', 'dziewa-publications-planner-and-organiser') ); ?>">
				<?php
				foreach ( $c_list_top as $cobj ) {
					$tid  = (int) $cobj->term_id;
					$hexb = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors::get_display( $tid );
					$colt = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors::pick_text( $hexb );
					?>
					<span class="dpc-cat-badge dpc-cat-badge--compact" style="--dpc-b:<?php echo esc_attr( $hexb ); ?>;--dpc-c:<?php echo esc_attr( $colt ); ?>"><?php echo esc_html( (string) $cobj->name ); ?></span>
					<?php
				}
				?>
			</div>
				<?php
			endif;
			?>
		</div>
		<?php if ( ! $is_sidebar ) : ?>
		<div class="dpc-item__actions" role="group" aria-label="<?php echo esc_attr( __('Actions', 'dziewa-publications-planner-and-organiser') ); ?>">
			<button type="button" class="button dpc-item__btn dpc-item__btn--qe"><?php echo esc_html( __('Edit', 'dziewa-publications-planner-and-organiser') ); ?></button>
			<button type="button" class="button dpc-item__btn dpc-item__btn--dup" title="<?php echo esc_attr( __('Duplicate', 'dziewa-publications-planner-and-organiser') ); ?>" aria-label="<?php echo esc_attr( __('Duplicate', 'dziewa-publications-planner-and-organiser') ); ?>">
				<span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php echo esc_html( __('Duplicate', 'dziewa-publications-planner-and-organiser') ); ?></span>
			</button>
		</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $is_sidebar ) : ?>
	<div class="dpc-title-wrap">
		<button type="button" class="dpc-title-view" title="<?php echo esc_attr( __('Click to quickly edit the title', 'dziewa-publications-planner-and-organiser') ); ?>">
			<span class="dpc-title-text"><?php echo esc_html( $title_es ); ?></span>
			<span class="screen-reader-text"><?php echo esc_html( __('Edit title', 'dziewa-publications-planner-and-organiser') ); ?></span>
		</button>
		<div class="dpc-title-editor" aria-hidden="true">
			<label class="screen-reader-text" for="dpc-title-inline-<?php echo (int) $pid; ?>"><?php echo esc_html( __('Title', 'dziewa-publications-planner-and-organiser') ); ?></label>
			<input
				type="text"
				id="dpc-title-inline-<?php echo (int) $pid; ?>"
				class="dpc-title-inline-input widefat"
				value="<?php echo esc_attr( $title_es ); ?>"
				autocomplete="off"
			/>
			<span class="dpc-title-inline-actions">
				<button type="button" class="button button-small dpc-title-inline-save"><?php echo esc_html( __('Save', 'dziewa-publications-planner-and-organiser') ); ?></button>
				<button type="button" class="button button-small dpc-title-inline-cancel"><?php echo esc_html( __('Cancel', 'dziewa-publications-planner-and-organiser') ); ?></button>
			</span>
		</div>
	</div>
	<?php elseif ( is_string( $link ) && '' !== $link ) : ?>
		<a class="dpc-title" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $title_es ); ?></a>
	<?php else : ?>
		<span class="dpc-title dpc-title--nolink"><?php echo esc_html( $title_es ); ?></span>
	<?php endif; ?>
	<?php
	$tag_hashes        = array();
	foreach ( $tag_t as $tx ) {
		$tag_hashes[] = '#' . $tx;
	}
	$tag_hashes_str = implode( ' ', $tag_hashes );
	$show_meta      = ! empty( $tag_t ) || ! $is_sidebar;
	if ( $show_meta ) :
		?>
	<div class="dpc-meta dpc-badges">
		<?php if ( ! $is_sidebar ) : ?>
			<div class="dpc-meta__row">
				<div class="dpc-tags-wrap">
					<button type="button" class="dpc-tags-view" title="<?php echo esc_attr( __('Click to edit tags', 'dziewa-publications-planner-and-organiser') ); ?>">
						<?php if ( ! empty( $tag_t ) ) : ?>
							<span class="dpc-terms dpc-terms--tag"><?php echo esc_html( $tag_hashes_str ); ?></span>
						<?php else : ?>
							<span class="dpc-terms dpc-terms--tag dpc-terms--empty"><?php echo esc_html( __('No tags', 'dziewa-publications-planner-and-organiser') ); ?></span>
						<?php endif; ?>
					</button>
					<div class="dpc-tags-editor" aria-hidden="true">
						<label class="screen-reader-text" for="dpc-tags-inline-<?php echo (int) $pid; ?>"><?php echo esc_html( __('Tags (comma-separated)', 'dziewa-publications-planner-and-organiser') ); ?></label>
						<input
							id="dpc-tags-inline-<?php echo (int) $pid; ?>"
							type="text"
							class="dpc-tags-inline-input"
							autocomplete="off"
							value="<?php echo esc_attr( $tag_str ); ?>"
						/>
						<span class="dpc-tags-inline-actions">
							<button type="button" class="button button-small dpc-tags-inline-save"><?php echo esc_html( __('Save', 'dziewa-publications-planner-and-organiser') ); ?></button>
							<button type="button" class="button button-small dpc-tags-inline-cancel"><?php echo esc_html( __('Cancel', 'dziewa-publications-planner-and-organiser') ); ?></button>
						</span>
					</div>
				</div>
				<?php if ( $can_trash ) : ?>
				<div class="dpc-meta__trash">
					<button type="button" class="button dpc-item__btn dpc-item__btn--trash" title="<?php echo esc_attr( __('Move to trash', 'dziewa-publications-planner-and-organiser') ); ?>" aria-label="<?php echo esc_attr( __('Move to trash', 'dziewa-publications-planner-and-organiser') ); ?>">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo esc_html( __('Move to trash', 'dziewa-publications-planner-and-organiser') ); ?></span>
					</button>
				</div>
				<?php endif; ?>
			</div>
		<?php elseif ( ! empty( $tag_t ) ) : ?>
			<span class="dpc-terms dpc-terms--tag" title="<?php echo esc_attr( __('Tags', 'dziewa-publications-planner-and-organiser') ); ?>">
				<?php echo esc_html( $tag_hashes_str ); ?>
			</span>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</article>
		<?php
	}

	/**
	 * Pobrany HTML (REST).
	 *
	 * @param WP_Post $p   Wpis.
	 * @param string  $day Y-m-d.
	 * @param bool    $is_sidebar Czy pasek boczny.
	 * @return string
	 */
	public static function get_article_html( $p, $day, $is_sidebar = false ) {
		$po = $p instanceof WP_Post ? $p : get_post( (int) $p );
		if ( ! ( $po instanceof WP_Post ) ) {
			return '';
		}
		ob_start();
		self::article( $po, (string) $day, (bool) $is_sidebar );
		$html = trim( (string) ob_get_clean() );
		return (string) apply_filters( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_item_html', $html, $po, $day, $is_sidebar );
	}
}
