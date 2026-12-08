<?php
/**
 * Template of the Categories admin page.
 *
 * @package CreatorAssistantCategories
 *
 * @var array  $state     Run_State::get().
 * @var array  $settings  Settings::get().
 * @var string $notice    Notice code from the last action.
 * @var bool   $hub_ready Whether Creator Assistant Hub is connected.
 * @var array|null $plan  Category_Planner::plan() of the preview, null without one.
 */

use CreatorAssistantCategories\Admin\Admin_Page;
use CreatorAssistantCategories\Run_State;

defined( 'ABSPATH' ) || exit;

$creator_assistant_categories_status = (string) $state['status'];
$creator_assistant_categories_tree   = is_array( $state['tree'] ?? null ) ? $state['tree'] : null;
$creator_assistant_categories_error  = is_scalar( $state['error'] ?? null ) ? (string) $state['error'] : '';
$creator_assistant_categories_detail = is_array( $state['error_detail'] ?? null ) ? $state['error_detail'] : array();
// Why the failure happened. A known detail code becomes translated text; an
// unknown one falls back to its English description. The reason reported by
// the clustering service (ECS: "OutOfMemory", ...) and the message of an
// unexpected error are technical texts that only exist in English.
$creator_assistant_categories_detail_code = is_scalar( $creator_assistant_categories_detail['code'] ?? null ) ? (string) $creator_assistant_categories_detail['code'] : '';
$creator_assistant_categories_detail_text = Admin_Page::detail_message( $creator_assistant_categories_detail_code );
$creator_assistant_categories_reason      = implode(
	' ',
	array_filter(
		array(
			'' !== $creator_assistant_categories_detail_text
				? $creator_assistant_categories_detail_text
				: ( is_scalar( $creator_assistant_categories_detail['description'] ?? null ) ? (string) $creator_assistant_categories_detail['description'] : '' ),
			is_scalar( $creator_assistant_categories_detail['reason'] ?? null ) ? (string) $creator_assistant_categories_detail['reason'] : '',
			is_scalar( $creator_assistant_categories_detail['message'] ?? null ) ? (string) $creator_assistant_categories_detail['message'] : '',
		),
		static function ( string $text ): bool {
			return '' !== $text;
		}
	)
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Categories', 'creator-assistant-categories' ); ?></h1>

	<?php if ( '' !== Admin_Page::message( $notice ) ) : ?>
		<div class="notice is-dismissible <?php echo esc_attr( in_array( $notice, array( 'analysis_started', 'applied' ), true ) ? 'notice-success' : 'notice-error' ); ?>"><p><?php echo esc_html( Admin_Page::message( $notice ) ); ?></p></div>
	<?php endif; ?>

	<p><?php esc_html_e( 'Groups your articles by topic on three levels, names each group and turns the groups into categories. Every article goes into the most specific category; the parent categories show the articles of their subcategories too.', 'creator-assistant-categories' ); ?></p>

	<?php if ( ! $hub_ready ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php esc_html_e( 'Creator Assistant Hub is not connected yet: the analysis needs it to read your articles.', 'creator-assistant-categories' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=creator-assistant-hub' ) ); ?>"><?php esc_html_e( 'Complete the Hub settings', 'creator-assistant-categories' ); ?></a>
		</p></div>
	<?php endif; ?>

	<?php if ( in_array( $creator_assistant_categories_status, array( Run_State::PENDING, Run_State::RECEIVED ), true ) ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Analysis in progress. Reload this page in a few minutes.', 'creator-assistant-categories' ); ?></p></div>
	<?php elseif ( Run_State::APPLYING === $creator_assistant_categories_status ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Applying categories…', 'creator-assistant-categories' ); ?></p></div>
	<?php elseif ( Run_State::FAILED === $creator_assistant_categories_status ) : ?>
		<div class="notice notice-error inline"><p>
			<?php
			$creator_assistant_categories_error_text = Admin_Page::message( $creator_assistant_categories_error );
			// An unknown code (a state written by a newer version) still gets a sentence.
			echo esc_html( '' !== $creator_assistant_categories_error_text ? $creator_assistant_categories_error_text : __( 'The analysis failed.', 'creator-assistant-categories' ) );
			?>
			<?php if ( '' !== $creator_assistant_categories_reason ) : ?>
				<?php /* translators: %s: technical reason reported by the analysis service. */ ?>
				<br><?php echo esc_html( sprintf( __( 'Details: %s', 'creator-assistant-categories' ), $creator_assistant_categories_reason ) ); ?>
			<?php endif; ?>
		</p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Analysis', 'creator-assistant-categories' ); ?></h2>
	<p><?php esc_html_e( 'The categories of your site are of three kinds. Topic categories are created and managed by this plugin: every article has exactly one, its primary category. Categories you made yourself and did not protect are suggestions for the analysis: it may adopt them as topic categories, or delete them. Protected categories are service categories for your theme or other plugins, such as “Featured”: they are never used to classify articles, nor changed or deleted. You protect a category when you edit it.', 'creator-assistant-categories' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( Admin_Page::ANALYZE_ACTION ); ?>">
		<?php wp_nonce_field( Admin_Page::ANALYZE_ACTION ); ?>
		<table class="form-table" role="presentation">
			<?php
			$creator_assistant_categories_labels = array(
				__( 'Similarity for main categories', 'creator-assistant-categories' ),
				__( 'Similarity for subcategories', 'creator-assistant-categories' ),
				__( 'Similarity for the third level', 'creator-assistant-categories' ),
			);
			foreach ( $creator_assistant_categories_labels as $creator_assistant_categories_level => $creator_assistant_categories_label ) :
				?>
				<tr>
					<th scope="row"><label for="creator-assistant-categories-threshold-<?php echo esc_attr( (string) $creator_assistant_categories_level ); ?>"><?php echo esc_html( $creator_assistant_categories_label ); ?></label></th>
					<td><input type="number" step="0.01" min="0.01" max="0.99" required id="creator-assistant-categories-threshold-<?php echo esc_attr( (string) $creator_assistant_categories_level ); ?>" name="thresholds[]" value="<?php echo esc_attr( (string) $settings['thresholds'][ $creator_assistant_categories_level ] ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<td colspan="2"><p class="description"><?php esc_html_e( 'From 0 to 1: how close articles must be to share a category. Higher values give more, smaller categories.', 'creator-assistant-categories' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="creator-assistant-categories-min-size"><?php esc_html_e( 'Minimum articles per category', 'creator-assistant-categories' ); ?></label></th>
				<td>
					<input type="number" min="1" max="20" required id="creator-assistant-categories-min-size" name="min_cluster_size" value="<?php echo esc_attr( (string) $settings['min_cluster_size'] ); ?>">
					<p class="description"><?php esc_html_e( 'Smaller groups join the closest one.', 'creator-assistant-categories' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
		// Unique names: two buttons called "submit" on one page clash for
		// scripts and for assistive technology.
		submit_button( __( 'Analyze', 'creator-assistant-categories' ), 'secondary', 'creator-assistant-categories-analyze', true, $hub_ready ? '' : array( 'disabled' => 'disabled' ) );
		?>
	</form>

	<?php if ( in_array( $creator_assistant_categories_status, array( Run_State::READY, Run_State::APPLIED ), true ) && null !== $creator_assistant_categories_tree ) : ?>
		<h2><?php echo esc_html( Run_State::READY === $creator_assistant_categories_status ? __( 'Preview', 'creator-assistant-categories' ) : __( 'Applied categories', 'creator-assistant-categories' ) ); ?></h2>

		<?php if ( Run_State::READY === $creator_assistant_categories_status && 1 === count( $creator_assistant_categories_tree ) ) : ?>
			<?php // One main category would hold every article: the usual cause is a first threshold that is too low. ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The preview has a single main category, which would hold all your articles. The similarity for main categories may be too low: raise it and analyze again.', 'creator-assistant-categories' ); ?></p></div>
		<?php endif; ?>

		<?php
		// Only for a preview: after the application every category exists and
		// the labels would say nothing.
		$creator_assistant_categories_plan_nodes = Run_State::READY === $creator_assistant_categories_status && is_array( $plan ) ? $plan['nodes'] : array();
		?>
		<?php if ( array() !== $creator_assistant_categories_plan_nodes ) : ?>
			<p><?php esc_html_e( 'Next to each category: whether it exists already and stays where it is, exists already and moves under another category, or is new; “adopted” means a category you made yourself that the analysis kept as a topic. An existing category keeps its description and its place in your menus; a moved one changes address, because the address contains the category above it.', 'creator-assistant-categories' ); ?></p>
		<?php endif; ?>

		<?php Admin_Page::render_tree( $creator_assistant_categories_tree, $creator_assistant_categories_plan_nodes ); ?>

		<?php
		// Two lists with the same shape: the categories that go, and those that
		// are emptied the same way but stay for a category below them.
		$creator_assistant_categories_lists = Run_State::READY === $creator_assistant_categories_status && is_array( $plan )
			? array(
				array(
					'terms' => $plan['deleted'],
					'title' => __( 'Categories that will be deleted', 'creator-assistant-categories' ),
					'intro' => __( 'These categories are not part of the preview. The analyzed articles move to the new categories; the other articles, such as drafts, leave these categories and go to the default category if they have no other.', 'creator-assistant-categories' ),
				),
				array(
					'terms' => $plan['emptied'],
					'title' => __( 'Categories that will be emptied but kept', 'creator-assistant-categories' ),
					'intro' => __( 'Each of these categories holds a category that stays, such as one with content other than articles: deleting it would move that category up a level. Its articles leave it like those of the categories that will be deleted.', 'creator-assistant-categories' ),
				),
			)
			: array();
		?>
		<?php foreach ( $creator_assistant_categories_lists as $creator_assistant_categories_list ) : ?>
			<?php if ( array() !== $creator_assistant_categories_list['terms'] ) : ?>
				<h3><?php echo esc_html( $creator_assistant_categories_list['title'] ); ?></h3>
				<p><?php echo esc_html( $creator_assistant_categories_list['intro'] ); ?></p>
				<ul class="ul-disc">
					<?php foreach ( $creator_assistant_categories_list['terms'] as $creator_assistant_categories_term ) : ?>
						<li>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: category name, 2: number of articles in it. */
									_n( '%1$s (%2$d article)', '%1$s (%2$d articles)', $creator_assistant_categories_term['count'], 'creator-assistant-categories' ),
									$creator_assistant_categories_term['name'],
									$creator_assistant_categories_term['count']
								)
							);

							// Only when it holds content other than articles.
							if ( ( $creator_assistant_categories_term['other'] ?? 0 ) > 0 ) {
								echo ' ';
								echo esc_html(
									sprintf(
										/* translators: %d: number of items (pages or other content). */
										_n( 'It also holds %d other item, which will leave it too.', 'It also holds %d other items, which will leave it too.', $creator_assistant_categories_term['other'], 'creator-assistant-categories' ),
										$creator_assistant_categories_term['other']
									)
								);
							}
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php if ( Run_State::READY === $creator_assistant_categories_status && is_array( $plan ) && array() !== $plan['losing_protection'] ) : ?>
			<h3><?php esc_html_e( 'Categories that will lose their protection', 'creator-assistant-categories' ); ?></h3>
			<p><?php esc_html_e( 'These categories were protected, but they are now under a category created by the analysis, and a protected category cannot be. They are treated like any category you made: the analysis may adopt them, or they will be deleted.', 'creator-assistant-categories' ); ?></p>
			<ul class="ul-disc">
				<?php foreach ( $plan['losing_protection'] as $creator_assistant_categories_lost ) : ?>
					<li><?php echo esc_html( $creator_assistant_categories_lost['name'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( Run_State::READY === $creator_assistant_categories_status && is_array( $plan ) && array() !== $plan['protected'] ) : ?>
			<h3><?php esc_html_e( 'Protected categories', 'creator-assistant-categories' ); ?></h3>
			<p><?php esc_html_e( 'These categories are protected, with the categories above and below them: they stay, and so do their articles.', 'creator-assistant-categories' ); ?></p>
			<ul class="ul-disc">
				<?php foreach ( $plan['protected'] as $creator_assistant_categories_protected ) : ?>
					<li><?php echo esc_html( $creator_assistant_categories_protected['name'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( Run_State::READY === $creator_assistant_categories_status ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( Admin_Page::APPLY_ACTION ); ?>">
				<?php wp_nonce_field( Admin_Page::APPLY_ACTION ); ?>
				<p class="description"><?php esc_html_e( 'Applying puts every analyzed article in one topic category of the preview, which is also its primary category; the article keeps its protected categories. It replaces any change you made by hand to the topic categories and to the primary category of the analyzed articles.', 'creator-assistant-categories' ); ?></p>
				<?php submit_button( __( 'Apply categories', 'creator-assistant-categories' ), 'primary', 'creator-assistant-categories-apply' ); ?>
			</form>
		<?php elseif ( is_array( $state['stats'] ?? null ) ) : ?>
			<p>
				<?php
				if ( is_numeric( $state['applied_at'] ?? null ) ) {
					echo esc_html(
						sprintf(
							/* translators: %s: date and time the categories were applied. */
							__( 'Applied on %s.', 'creator-assistant-categories' ),
							wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $state['applied_at'] )
						)
					);
					echo ' ';
				}

				// Labels and numbers, not a sentence: a sentence would need a
				// plural form for each of the four counts.
				echo esc_html(
					sprintf(
						/* translators: 1: categories created, 2: categories reused, 3: categories deleted, 4: articles assigned. */
						__( 'Categories created: %1$d, reused: %2$d, deleted: %3$d. Articles assigned: %4$d.', 'creator-assistant-categories' ),
						(int) ( $state['stats']['created'] ?? 0 ),
						(int) ( $state['stats']['reused'] ?? 0 ),
						(int) ( $state['stats']['deleted'] ?? 0 ),
						(int) ( $state['stats']['assigned'] ?? 0 )
					)
				);

				// Only when it happened: the model kept categories whose parent
				// changed, so their address changed too.
				if ( (int) ( $state['stats']['moved'] ?? 0 ) > 0 ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %d: number of categories. */
							__( 'Reused categories moved under another category: %d.', 'creator-assistant-categories' ),
							(int) $state['stats']['moved']
						)
					);
				}

				// Only when it happened: the model kept categories the owner made.
				if ( (int) ( $state['stats']['adopted'] ?? 0 ) > 0 ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %d: number of categories. */
							__( 'Categories you made that were adopted as topics: %d.', 'creator-assistant-categories' ),
							(int) $state['stats']['adopted']
						)
					);
				}

				// Only when it happened: WordPress refused a category name.
				if ( (int) ( $state['stats']['skipped'] ?? 0 ) > 0 ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %d: number of articles. */
							__( 'Articles whose category could not be created: %d.', 'creator-assistant-categories' ),
							(int) $state['stats']['skipped']
						)
					);
				}

				// Only when it happened: drafts and posts Hub had not summarized
				// were in old categories of the plugin.
				if ( (int) ( $state['stats']['released'] ?? 0 ) > 0 ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %d: number of articles. */
							__( 'Articles left out of the analysis and taken out of the old categories: %d.', 'creator-assistant-categories' ),
							(int) $state['stats']['released']
						)
					);
				}
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
