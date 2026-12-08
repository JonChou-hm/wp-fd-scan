<?php
/**
 * Week view template.
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/partials/week-table.php';

/**
 * Renderuje ekran kalendarza tygodniowego (zmienne z DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Admin::render_page).
 *
 * @param array $template_vars Zmienne przekazane z compact() w render_page.
 * @return void
 */
function DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_render_week_view( array $template_vars ) {
	// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Zmienne lokalne dla tego szablonu (jak core load_template).
	extract( $template_vars, EXTR_SKIP );

	$kp_coffee_url   = 'https://buycoffee.to/rdziewa';
	$kp_credit_body  = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_credit_body( $kp_coffee_url );
	$kp_kses_credit = array(
		'a' => array(
			'href'   => true,
			'class'  => true,
			'target' => true,
			'rel'    => true,
		),
	);
	?>
<div class="wrap dpc-wrap dpc-wrap--credit-fly">
	<aside class="dpc-credit-fly" aria-label="<?php echo esc_attr( __('About this plugin', 'dziewa-publications-planner-and-organiser') ); ?>">
		<p><?php echo wp_kses( $kp_credit_body, $kp_kses_credit ); ?></p>
	</aside>
	<h1 class="dpc-title">
		<?php echo esc_html( 'DZIEWA Publications Planner and Organiser' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralTextDomain -- Brand name in English. ?>
	</h1>
	<p id="dpc-a11y-status" class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true"></p>
	<div class="dpc-toolbar">
		<a class="button" href="<?php echo esc_url( $url_prev ); ?>"><?php echo esc_html( __('← Previous week', 'dziewa-publications-planner-and-organiser') ); ?></a>
		<a class="button" href="<?php echo esc_url( $url_today ); ?>"><?php echo esc_html( __('Current week', 'dziewa-publications-planner-and-organiser') ); ?></a>
		<a class="button" href="<?php echo esc_url( $url_next ); ?>"><?php echo esc_html( __('Next week →', 'dziewa-publications-planner-and-organiser') ); ?></a>
		<span class="dpc-range" aria-label="<?php echo esc_attr( __('Date range', 'dziewa-publications-planner-and-organiser') ); ?>">
			<?php echo esc_html( $label_week ); ?>
		</span>
		<span class="dpc-count">
			<?php echo esc_html( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_posts_in_view_label( (int) count( $posts ) ) ); ?>
		</span>
	</div>

	<?php
	$kp_sel_columns = $columns;
	$kp_sel_by_day  = $by_day;
	?>
	<div class="dpc-panels" data-dpc-dnd data-dpc-cat="<?php echo esc_attr( (string) (int) $cat_id ); ?>">
		<div class="dpc-weeks-stack">
			<section
				class="dpc-week-panel dpc-week-panel--adjacent dpc-week-panel--lazy-placeholder"
				aria-label="<?php echo esc_attr( __('Preview: previous week', 'dziewa-publications-planner-and-organiser') ); ?>"
				data-dpc-lazy-preview="1"
				data-dpc-lazy-side="prev"
				data-dpc-week-start="<?php echo esc_attr( $week_prev_monday_ymd ); ?>"
			>
				<div class="dpc-week-lazy-placeholder-inner">
					<p class="dpc-week-lazy-hint"><?php echo esc_html( $label_week_prev_ui ); ?></p>
					<button type="button" class="button button-secondary dpc-week-lazy-load"><?php echo esc_html( __('Show previous week', 'dziewa-publications-planner-and-organiser') ); ?></button>
				</div>
			</section>

			<section
				id="dpc-week-current"
				class="dpc-week-panel dpc-week-panel--current"
				data-dpc-week-start="<?php echo esc_attr( $week_m_ymd ); ?>"
				data-dpc-url-prev="<?php echo esc_url( $url_prev ); ?>"
				data-dpc-url-next="<?php echo esc_url( $url_next ); ?>"
			>
				<div
					class="dpc-week-strip"
					role="region"
					aria-label="<?php echo esc_attr( __('Week view — change week', 'dziewa-publications-planner-and-organiser') ); ?>"
					tabindex="0"
				>
					<div class="dpc-week-nav">
						<a class="button dpc-week-flybtn dpc-week-flybtn--prev" href="<?php echo esc_url( $url_prev ); ?>" title="<?php echo esc_attr( __('Previous week', 'dziewa-publications-planner-and-organiser') ); ?>">
							<span class="dpc-week-flybtn__txt" aria-hidden="true">«</span>
							<span class="screen-reader-text"><?php echo esc_html( __('Previous week', 'dziewa-publications-planner-and-organiser') ); ?></span>
						</a>
						<a class="button dpc-week-flybtn dpc-week-flybtn--next" href="<?php echo esc_url( $url_next ); ?>" title="<?php echo esc_attr( __('Next week', 'dziewa-publications-planner-and-organiser') ); ?>">
							<span class="dpc-week-flybtn__txt" aria-hidden="true">»</span>
							<span class="screen-reader-text"><?php echo esc_html( __('Next week', 'dziewa-publications-planner-and-organiser') ); ?></span>
						</a>
					</div>
					<div class="dpc-week-outer">
						<?php
						DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_render_week_table_markup(
							array(
								'table_class' => '',
								'aria_label'  => __('DZIEWA Publications Planner — week (7 days)', 'dziewa-publications-planner-and-organiser'),
								'columns'       => $kp_sel_columns,
								'by_day'        => $kp_sel_by_day,
							)
						);
						?>
					</div>
				</div>
			</section>

			<section
				class="dpc-week-panel dpc-week-panel--adjacent dpc-week-panel--lazy-placeholder"
				aria-label="<?php echo esc_attr( __('Preview: next week', 'dziewa-publications-planner-and-organiser') ); ?>"
				data-dpc-lazy-preview="1"
				data-dpc-lazy-side="next"
				data-dpc-week-start="<?php echo esc_attr( $week_next_monday_ymd ); ?>"
			>
				<div class="dpc-week-lazy-placeholder-inner">
					<p class="dpc-week-lazy-hint"><?php echo esc_html( $label_week_next_ui ); ?></p>
					<button type="button" class="button button-secondary dpc-week-lazy-load"><?php echo esc_html( __('Show next week', 'dziewa-publications-planner-and-organiser') ); ?></button>
				</div>
			</section>
		</div>

		<aside class="dpc-sidebar" aria-label="<?php echo esc_attr( __('Recent drafts (drag onto a day)', 'dziewa-publications-planner-and-organiser') ); ?>">
			<div class="dpc-sidebar-h"><?php echo esc_html( __('Recent drafts', 'dziewa-publications-planner-and-organiser') ); ?></div>
			<div class="dpc-unsched-body" data-dpc-drop="pool">
			<?php
			$kp_u_ids = wp_list_pluck( $unscheduled, 'ID' );
			$kp_u_ids = array_map( 'intval', is_array( $kp_u_ids ) ? $kp_u_ids : array() );
			if ( ! empty( $kp_u_ids ) ) {
				update_object_term_cache( $kp_u_ids, 'post' );
			}
			foreach ( $unscheduled as $kp_dpost ) {
				if ( $kp_dpost instanceof WP_Post ) {
					DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Item_Render::article( $kp_dpost, '', true );
				}
			}
			if ( empty( $unscheduled ) ) {
				?>
				<p class="dpc-empty dpc-unsched-empty">—</p>
				<?php
			}
			?>
			</div>
		</aside>
	</div>

	<div class="dpc-filters" role="group" aria-label="<?php echo esc_attr( __('Category filter', 'dziewa-publications-planner-and-organiser') ); ?>">
		<div class="dpc-filters__head">
			<span class="dpc-filters-label"><?php echo esc_html( __('Category:', 'dziewa-publications-planner-and-organiser') ); ?></span>
		</div>
		<div class="dpc-filters__pills">
		<?php
		$kp_w_for_cat = ( new DateTime( 'now', wp_timezone() ) );
		$kp_w_for_cat->setTimestamp( (int) $week_start );
		$kp_ymd = $kp_w_for_cat->format( 'Y-m-d' );
		$kp_all = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Admin::build_calendar_url( $kp_ymd, null );
		?>
		<a class="button dpc-cat-pill dpc-cat-pill--all dpc-cat-pill--link" href="<?php echo esc_url( $kp_all ); ?>"><?php echo esc_html( __('All', 'dziewa-publications-planner-and-organiser') ); ?></a>
		<?php
		foreach ( $category_list as $kp_term ) {
			if ( ! ( $kp_term instanceof WP_Term ) ) {
				continue;
			}
			$kp_u    = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Admin::build_calendar_url( $kp_ymd, (int) $kp_term->term_id );
			$kp_hex  = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors::get_display( (int) $kp_term->term_id );
			$kp_text = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors::pick_text( $kp_hex );
			$kp_sel  = ( (int) $kp_term->term_id === (int) $cat_id );
			?>
			<a class="button dpc-cat-pill dpc-cat-pill--link<?php echo $kp_sel ? ' dpc-cat-pill--active' : ''; ?>"
				href="<?php echo esc_url( $kp_u ); ?>"
				style="--dpc-cat-pill-bg:<?php echo esc_attr( $kp_hex ); ?>;--dpc-cat-pill-fg:<?php echo esc_attr( $kp_text ); ?>;">
				<?php echo esc_html( (string) $kp_term->name ); ?>
			</a>
		<?php } ?>
		</div>
		<?php if ( $cat_id > 0 && '' !== $cat_filter_lbl ) : ?>
			<span class="dpc-filters-hint">
				<?php
				printf(
					esc_html(
						/* translators: %s: Category name used as the active filter. */
						__('Filtering: %s', 'dziewa-publications-planner-and-organiser')
					),
					esc_html( $cat_filter_lbl )
				);
				?>
			</span>
		<?php endif; ?>
	</div>

	<?php if ( current_user_can( 'manage_categories' ) ) : ?>
	<p class="dpc-cat-colors-help">
		<?php
		printf(
			wp_kses_post(
				/* translators: %s: URL to the Posts → Categories admin screen. */
				__('<strong>Category colors:</strong> for each category you can set a custom color (picker + palette). Go to <a href="%s">Posts → Categories</a> and click "Edit" on a category.', 'dziewa-publications-planner-and-organiser')
			),
			esc_url( admin_url( 'edit-tags.php?taxonomy=category' ) )
		);
		?>
	</p>
	<?php endif; ?>

	<p class="dpc-hint">
		<?php
		echo esc_html(
			__('Edit / Duplicate - buttons on the card; pencil on tags - inline tag editing with suggestions (like Quick Edit). Quick Edit saves without reloading the whole page when the post stays in this week. Duplicating creates a new post (title + "(copy)", content, categories, tags) and refreshes the calendar. The selected week is in the center; adjacent weeks show above and below - the frame grows with content, scroll inside when it exceeds the limit, or drag the bottom-right corner to resize vertically. Change the active week with the arrows above the calendar, the toolbar buttons, or the Left/Right arrow keys when focus is on the week strip.', 'dziewa-publications-planner-and-organiser')
		);
		?>
	</p>

	<div id="dpc-modal-qe" class="dpc-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="dpc-modal-qe-h">
		<div class="dpc-modal__scrim" tabindex="-1"></div>
		<div class="dpc-modal__box" role="document">
			<h2 id="dpc-modal-qe-h"><?php echo esc_html( __('Quick Edit', 'dziewa-publications-planner-and-organiser') ); ?></h2>
			<p class="dpc-modal__intro">
				<?php echo esc_html( __('Change the headline, date, time, categories, and tags. Full content and post settings are only available in the WordPress editor.', 'dziewa-publications-planner-and-organiser') ); ?>
			</p>
			<p class="dpc-modal__editor-wrap">
				<a href="#" class="dpc-modal__editor-link" id="dpc-qe-open-editor" style="display:none"><?php echo esc_html( __('Open post in editor', 'dziewa-publications-planner-and-organiser') ); ?></a>
			</p>
			<div class="dpc-modal__fields">
				<p>
					<label for="dpc-qe-title"><?php echo esc_html( __('Title', 'dziewa-publications-planner-and-organiser') ); ?></label>
					<input type="text" class="widefat" id="dpc-qe-title" autocomplete="off" />
				</p>
				<p class="dpc-inline">
					<label for="dpc-qe-date"><?php echo esc_html( __('Date', 'dziewa-publications-planner-and-organiser') ); ?></label>
					<input type="date" id="dpc-qe-date" />
					<label for="dpc-qe-time" class="dpc-qe-time-lbl"><?php echo esc_html( __('Time', 'dziewa-publications-planner-and-organiser') ); ?></label>
					<input type="time" id="dpc-qe-time" step="60" />
				</p>
				<p>
					<label for="dpc-qe-cats"><?php echo esc_html( __('Categories', 'dziewa-publications-planner-and-organiser') ); ?></label>
					<select id="dpc-qe-cats" class="dpc-qe-cats" multiple size="5">
					<?php
					foreach ( $category_list as $kp_c_term ) {
						if ( $kp_c_term instanceof WP_Term ) {
							echo '<option value="' . esc_attr( (string) (int) $kp_c_term->term_id ) . '">' . esc_html( (string) $kp_c_term->name ) . '</option>';
						}
					}
					?>
					</select>
				</p>
				<p>
					<label for="dpc-qe-tags"><?php echo esc_html( __('Tags (comma-separated; suggestions from existing tags)', 'dziewa-publications-planner-and-organiser') ); ?></label>
					<input type="text" class="widefat" id="dpc-qe-tags" autocomplete="off" />
				</p>
			</div>
			<p class="dpc-modal__bar">
				<button type="button" class="button button-primary" id="dpc-qe-save"><?php echo esc_html( __('Save', 'dziewa-publications-planner-and-organiser') ); ?></button>
				<button type="button" class="button" id="dpc-qe-close"><?php echo esc_html( __('Cancel', 'dziewa-publications-planner-and-organiser') ); ?></button>
			</p>
		</div>
	</div>

	<div id="dpc-modal-dup" class="dpc-modal" style="display:none" role="dialog" aria-modal="true" aria-labelledby="dpc-modal-dup-h">
		<div class="dpc-modal__scrim" tabindex="-1"></div>
		<div class="dpc-modal__box" role="document">
			<h2 id="dpc-modal-dup-h"><?php echo esc_html( __('Duplicate post', 'dziewa-publications-planner-and-organiser') ); ?></h2>
			<p class="dpc-dup-hint" id="dpc-dup-hint"></p>
			<p class="dpc-inline">
				<label for="dpc-dup-date"><?php echo esc_html( __('Date', 'dziewa-publications-planner-and-organiser') ); ?></label>
				<input type="date" id="dpc-dup-date" />
				<label for="dpc-dup-time" class="dpc-qe-time-lbl"><?php echo esc_html( __('Time', 'dziewa-publications-planner-and-organiser') ); ?></label>
				<input type="time" id="dpc-dup-time" step="60" />
			</p>
			<fieldset>
				<legend class="screen-reader-text"><?php echo esc_html( __('As', 'dziewa-publications-planner-and-organiser') ); ?></legend>
				<label class="dpc-dup-lbl">
					<input type="radio" name="dpc-dup-as" value="draft" checked /> <?php echo esc_html( __('Draft (with the date field as the schedule — editorial planning)', 'dziewa-publications-planner-and-organiser') ); ?>
				</label>
				<label class="dpc-dup-lbl">
					<input type="radio" name="dpc-dup-as" value="future" /> <?php echo esc_html( __('Scheduled (for a future date; requires a user who can publish)', 'dziewa-publications-planner-and-organiser') ); ?>
				</label>
			</fieldset>
			<p class="dpc-modal__bar">
				<button type="button" class="button button-primary" id="dpc-dup-go"><?php echo esc_html( __('Create copy', 'dziewa-publications-planner-and-organiser') ); ?></button>
				<button type="button" class="button" id="dpc-dup-close"><?php echo esc_html( __('Cancel', 'dziewa-publications-planner-and-organiser') ); ?></button>
			</p>
		</div>
	</div>
	<div class="dpc-credit">
		<p><?php echo wp_kses( $kp_credit_body, $kp_kses_credit ); ?></p>
	</div>
</div>
	<?php
}
