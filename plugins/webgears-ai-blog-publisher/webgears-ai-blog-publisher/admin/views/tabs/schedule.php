<?php
/**
 * Schedule tab: when posts are written, and where they go.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wgbp_hour = intval( $wgbp_options['schedule_hour'] ?? 9 );
?>

<form method="post" action="options.php" class="wgbp-tab-form">
	<?php settings_fields( 'wgbp_settings_group' ); ?>

	<?php if ( ! $wgbp_is_pro ) : ?>
	<div class="wgbp-card wgbp-hero">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'Daily drafts', 'webgears-ai-blog-publisher' ); ?></h2>
				<p><?php echo esc_html__( 'One post a day from your queue, written automatically and saved as a draft for you to publish.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
			<?php if ( $wgbp_schedule_on ) : ?>
				<span class="wgbp-status"><span class="wgbp-dot"></span><?php echo esc_html__( 'On', 'webgears-ai-blog-publisher' ); ?></span>
			<?php else : ?>
				<span class="wgbp-status"><span class="wgbp-dot is-off"></span><?php echo esc_html__( 'Off', 'webgears-ai-blog-publisher' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="wgbp-card-b">
			<div class="wgbp-cols">
				<div class="wgbp-field">
					<label for="wgbp_schedule_enabled"><?php echo esc_html__( 'Write a post every day', 'webgears-ai-blog-publisher' ); ?></label>
					<select name="wgbp_settings[schedule_enabled]" id="wgbp_schedule_enabled">
						<option value="no" <?php selected( $wgbp_options['schedule_enabled'] ?? 'no', 'no' ); ?>><?php echo esc_html__( 'Off — only when I click Generate', 'webgears-ai-blog-publisher' ); ?></option>
						<option value="yes" <?php selected( $wgbp_options['schedule_enabled'] ?? 'no', 'yes' ); ?>><?php echo esc_html__( 'On — one post every day', 'webgears-ai-blog-publisher' ); ?></option>
					</select>
				</div>
				<div class="wgbp-field">
					<label for="wgbp-schedule-hour"><?php echo esc_html__( 'At', 'webgears-ai-blog-publisher' ); ?></label>
					<select name="wgbp_settings[schedule_hour]" id="wgbp-schedule-hour">
						<?php for ( $wgbp_h = 0; $wgbp_h < 24; $wgbp_h++ ) : ?>
							<option value="<?php echo (int) $wgbp_h; ?>" <?php selected( $wgbp_hour, $wgbp_h ); ?>><?php echo esc_html( sprintf( '%02d:00', $wgbp_h ) ); ?></option>
						<?php endfor; ?>
					</select>
					<p class="description">
						<?php
						/* translators: %s: site timezone, e.g. Europe/Sofia */
						echo esc_html( sprintf( __( 'Site time (%s).', 'webgears-ai-blog-publisher' ), wp_timezone_string() ) );
						?>
					</p>
				</div>
			</div>
			<div class="wgbp-model-info">
				<?php
				if ( $wgbp_schedule_on ) {
					/* translators: 1: date and time, 2: number of days */
					echo esc_html( sprintf( __( 'Next post: %1$s. Your topics last about %2$d days.', 'webgears-ai-blog-publisher' ), $wgbp_next_run_text, $wgbp_days_left ) );
				} else {
					echo esc_html__( 'Turn it on and save to see when the next post is written. WordPress runs scheduled tasks when someone visits the site.', 'webgears-ai-blog-publisher' );
				}
				?>
			</div>
		</div>
	</div>

	<div class="wgbp-card wgbp-locked">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'Advanced schedule', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
				<p><?php echo esc_html__( 'Several posts a day, only on chosen days, every hour or every week.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
		</div>
		<div class="wgbp-card-b" aria-hidden="true">
			<div class="wgbp-cols">
				<div class="wgbp-field"><span class="wgbp-label"><?php echo esc_html__( 'Posts per day', 'webgears-ai-blog-publisher' ); ?></span><input type="number" value="2" class="small-text" disabled></div>
				<div class="wgbp-field"><span class="wgbp-label"><?php echo esc_html__( 'Days', 'webgears-ai-blog-publisher' ); ?></span>
					<span class="wgbp-days"><span class="is-on">Mon</span><span class="is-on">Tue</span><span class="is-on">Wed</span><span class="is-on">Thu</span><span class="is-on">Fri</span><span>Sat</span><span>Sun</span></span>
				</div>
			</div>
		</div>
		<?php WGBP_Admin::render_lock_cta( __( 'Example: 2 posts on weekdays → about 40 posts a month, without you.', 'webgears-ai-blog-publisher' ) ); ?>
	</div>
	<?php else : ?>
	<div class="wgbp-card wgbp-hero">
		<div class="wgbp-card-h">
			<div class="wgbp-grow"><h2><?php echo esc_html__( 'Schedule', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2></div>
			<?php if ( $wgbp_schedule_on ) : ?>
				<span class="wgbp-status"><span class="wgbp-dot"></span><?php echo esc_html( sprintf( /* translators: %s: date and time */ __( 'Next post: %s', 'webgears-ai-blog-publisher' ), $wgbp_next_run_text ) ); ?></span>
			<?php endif; ?>
		</div>
		<div class="wgbp-card-b"><?php do_action( 'wgbp_pro_advanced_schedule_ui', $wgbp_options ); ?></div>
	</div>
	<?php endif; ?>

	<div class="wgbp-card">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'New posts', 'webgears-ai-blog-publisher' ); ?></h2>
				<p><?php echo esc_html__( 'Where the written posts go — for the schedule and for Generate.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
		</div>
		<div class="wgbp-card-b">
			<div class="wgbp-cols">
				<div class="wgbp-field">
					<label for="wgbp-default-category"><?php echo esc_html__( 'Category', 'webgears-ai-blog-publisher' ); ?></label>
					<?php
					wp_dropdown_categories(
						array(
							'name'              => 'wgbp_settings[default_category]',
							'id'                => 'wgbp-default-category',
							'selected'          => intval( $wgbp_options['default_category'] ?? 0 ),
							'show_option_none'  => __( '— Default category —', 'webgears-ai-blog-publisher' ),
							'option_none_value' => 0,
							'hierarchical'      => true,
							'hide_empty'        => false,
						)
					);
					?>
				</div>
				<div class="wgbp-field">
					<label for="wgbp-default-tags"><?php echo esc_html__( 'Tags', 'webgears-ai-blog-publisher' ); ?></label>
					<input type="text" id="wgbp-default-tags" name="wgbp_settings[default_tags]" value="<?php echo esc_attr( $wgbp_options['default_tags'] ?? '' ); ?>" class="regular-text">
					<p class="description"><?php echo esc_html__( 'Comma-separated, added to every post.', 'webgears-ai-blog-publisher' ); ?></p>
				</div>
			</div>
			<div class="wgbp-field">
				<span class="wgbp-label"><?php echo esc_html__( 'When a post is ready', 'webgears-ai-blog-publisher' ); ?></span>
				<?php if ( $wgbp_is_pro ) : ?>
					<p style="margin:0;"><?php echo esc_html__( 'Saved as a draft unless Auto-publish is on in the schedule above.', 'webgears-ai-blog-publisher' ); ?></p>
				<?php else : ?>
					<div>
						<p style="margin:0;"><?php echo esc_html__( 'Saved as a draft. You read it and press Publish yourself.', 'webgears-ai-blog-publisher' ); ?></p>
						<p class="description" style="margin:4px 0 0;"><?php echo esc_html__( 'The separate Pro add-on can also publish posts automatically, as soon as they are written.', 'webgears-ai-blog-publisher' ); ?> <a href="<?php echo esc_url( WGBP_Admin::pro_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Get Pro', 'webgears-ai-blog-publisher' ); ?></a></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<div class="wgbp-card-f">
			<?php submit_button( __( 'Save schedule', 'webgears-ai-blog-publisher' ), 'primary', 'submit', false ); ?>
		</div>
	</div>
</form>
