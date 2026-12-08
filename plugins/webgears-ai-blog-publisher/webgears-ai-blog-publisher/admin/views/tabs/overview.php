<?php
/**
 * Overview tab: Getting started 1–4, queue at a glance, Free or Pro.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wgbp_provider    = WGBP_AI::provider( $wgbp_options );
$wgbp_has_ai_key  = WGBP_AI::has_key( $wgbp_options );
$wgbp_has_img_key = ! empty( $wgbp_options['unsplash_api_key'] ) || ! empty( $wgbp_options['pexels_api_key'] );

$wgbp_steps = array(
	array(
		'done'  => $wgbp_has_ai_key,
		'title' => __( 'Connect an AI service', 'webgears-ai-blog-publisher' ),
		'desc'  => $wgbp_has_ai_key
			/* translators: 1: AI service name (OpenAI or Google Gemini), 2: model name */
			? sprintf( __( '%1$s · model %2$s', 'webgears-ai-blog-publisher' ), WGBP_AI::provider_name( $wgbp_provider ), WGBP_AI::model( $wgbp_options ) )
			: __( 'Choose OpenAI or Google Gemini (has a free tier) and paste the key. Without it no posts can be written.', 'webgears-ai-blog-publisher' ),
		'url'   => WGBP_Admin::settings_url( 'ai', $wgbp_has_ai_key ? ( 'gemini' === $wgbp_provider ? 'wgbp-gemini-key' : 'wgbp-openai-key' ) : 'wgbp-ai-provider' ),
		'cta'   => __( 'Connect', 'webgears-ai-blog-publisher' ),
	),
	array(
		'done'     => $wgbp_has_img_key,
		'optional' => true,
		'title'    => __( 'Images', 'webgears-ai-blog-publisher' ),
		'desc'     => $wgbp_has_img_key
			? __( 'A featured image is added to every post.', 'webgears-ai-blog-publisher' )
			: __( 'Optional. Add a free Unsplash key to get a featured image for every post.', 'webgears-ai-blog-publisher' ),
		'url'      => WGBP_Admin::settings_url( 'images', 'wgbp-unsplash-key' ),
		'cta'      => __( 'Add key', 'webgears-ai-blog-publisher' ),
	),
	array(
		'done'  => $wgbp_pending > 0,
		'title' => __( 'Add topics', 'webgears-ai-blog-publisher' ),
		'desc'  => $wgbp_pending > 0
			/* translators: %d: number of waiting topics */
			? sprintf( _n( '%d topic waiting in the queue', '%d topics waiting in the queue', $wgbp_pending, 'webgears-ai-blog-publisher' ), $wgbp_pending )
			: __( 'Write the topics you want posts about, one per line.', 'webgears-ai-blog-publisher' ),
		'url'   => '#topics/wgbp-new-topics',
		'cta'   => __( 'Add topics', 'webgears-ai-blog-publisher' ),
	),
	array(
		'done'     => $wgbp_schedule_on,
		'optional' => true,
		'title'    => __( 'Turn on daily drafts', 'webgears-ai-blog-publisher' ),
		'desc'     => $wgbp_schedule_on
			/* translators: %s: date and time of the next post */
			? sprintf( __( 'Next post: %s', 'webgears-ai-blog-publisher' ), $wgbp_next_run_text )
			: __( 'Optional. One draft a day from the queue, at the hour you choose. You can also click Generate by hand.', 'webgears-ai-blog-publisher' ),
		'url'      => '#schedule/wgbp_schedule_enabled',
		'cta'      => __( 'Set up', 'webgears-ai-blog-publisher' ),
	),
);
$wgbp_all_done = $wgbp_has_ai_key && $wgbp_has_img_key && $wgbp_pending > 0 && $wgbp_schedule_on;

// Free vs Pro by feature type (no numeric limits in Free). Keep in sync with readme.txt.
$wgbp_compare = array(
	array(
		__( 'Writing', 'webgears-ai-blog-publisher' ),
		__( 'Full posts with OpenAI or Google Gemini (free tier), your own instructions, any language. No limit on length or number of posts.', 'webgears-ai-blog-publisher' ),
		__( 'Same — nothing to unlock here.', 'webgears-ai-blog-publisher' ),
	),
	array(
		__( 'Topics', 'webgears-ai-blog-publisher' ),
		__( 'You write the topics, one per line.', 'webgears-ai-blog-publisher' ),
		__( 'AI suggests topics from one keyword. Import topics from RSS feeds.', 'webgears-ai-blog-publisher' ),
	),
	array(
		__( 'Generating', 'webgears-ai-blog-publisher' ),
		__( 'One post at a time, with a click.', 'webgears-ai-blog-publisher' ),
		__( 'Select many topics and let it write them one after another.', 'webgears-ai-blog-publisher' ),
	),
	array(
		__( 'Schedule', 'webgears-ai-blog-publisher' ),
		__( 'Every day, one post, at the hour you choose — saved as a draft.', 'webgears-ai-blog-publisher' ),
		__( 'Publish automatically, several posts a day, only on chosen days.', 'webgears-ai-blog-publisher' ),
	),
	array(
		__( 'Images', 'webgears-ai-blog-publisher' ),
		__( 'Featured image from Unsplash.', 'webgears-ai-blog-publisher' ),
		__( 'Pexels too, images inside the text, ALT text and captions from templates.', 'webgears-ai-blog-publisher' ),
	),
	array(
		__( 'Links', 'webgears-ai-blog-publisher' ),
		__( 'Key page link: one word or phrase linked to the page you want to grow, in every post.', 'webgears-ai-blog-publisher' ),
		__( 'More links: a list of phrases with backup phrases, internal and external links, WooCommerce categories and related posts. You choose how many links a post gets.', 'webgears-ai-blog-publisher' ),
	),
);
?>

<div class="wgbp-grid2">
	<div class="wgbp-card">
		<div class="wgbp-card-h">
			<h2 class="wgbp-grow"><?php echo esc_html__( 'Getting started', 'webgears-ai-blog-publisher' ); ?></h2>
			<?php if ( $wgbp_all_done ) : ?>
				<span class="wgbp-status"><span class="wgbp-dot"></span><?php echo esc_html__( 'Everything is set up', 'webgears-ai-blog-publisher' ); ?></span>
			<?php elseif ( $wgbp_has_ai_key && $wgbp_pending + $wgbp_used > 0 ) : ?>
				<span class="wgbp-status"><span class="wgbp-dot"></span><?php echo esc_html__( 'Ready to write', 'webgears-ai-blog-publisher' ); ?></span>
			<?php else : ?>
				<span class="wgbp-status"><span class="wgbp-dot is-off"></span><?php echo esc_html__( 'A few steps left', 'webgears-ai-blog-publisher' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="wgbp-card-b" style="padding-top:4px;padding-bottom:4px;">
			<ul class="wgbp-checklist">
				<?php foreach ( $wgbp_steps as $wgbp_i => $wgbp_step ) : ?>
				<li>
					<?php if ( $wgbp_step['done'] ) : ?>
						<span class="wgbp-step is-done">&#10003;</span>
					<?php else : ?>
						<span class="wgbp-step<?php echo ! empty( $wgbp_step['optional'] ) ? ' is-optional' : ''; ?>"><?php echo (int) $wgbp_i + 1; ?></span>
					<?php endif; ?>
					<div class="wgbp-t">
						<?php echo esc_html( $wgbp_step['title'] ); ?>
						<small><?php echo esc_html( $wgbp_step['desc'] ); ?></small>
					</div>
					<?php if ( $wgbp_step['done'] ) : ?>
						<a class="wgbp-tab-link" href="<?php echo esc_url( $wgbp_step['url'] ); ?>"><?php echo esc_html__( 'Change', 'webgears-ai-blog-publisher' ); ?></a>
					<?php else : ?>
						<a class="button<?php echo empty( $wgbp_step['optional'] ) ? ' button-primary' : ''; ?> wgbp-tab-link" href="<?php echo esc_url( $wgbp_step['url'] ); ?>"><?php echo esc_html( $wgbp_step['cta'] ); ?></a>
					<?php endif; ?>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>

	<div class="wgbp-card">
		<div class="wgbp-card-h">
			<h2 class="wgbp-grow"><?php echo esc_html__( 'Your queue', 'webgears-ai-blog-publisher' ); ?></h2>
			<a href="#history" class="wgbp-tab-link"><?php echo esc_html__( 'History', 'webgears-ai-blog-publisher' ); ?></a>
		</div>
		<div class="wgbp-stats">
			<div class="wgbp-stat"><b><?php echo esc_html( number_format_i18n( $wgbp_pending ) ); ?></b><span><?php echo esc_html__( 'waiting', 'webgears-ai-blog-publisher' ); ?></span></div>
			<div class="wgbp-stat"><b><?php echo esc_html( number_format_i18n( $wgbp_used ) ); ?></b><span><?php echo esc_html__( 'written', 'webgears-ai-blog-publisher' ); ?></span></div>
			<div class="wgbp-stat<?php echo $wgbp_failed ? ' is-failed' : ''; ?>"><b><?php echo esc_html( number_format_i18n( $wgbp_failed ) ); ?></b><span><?php echo esc_html__( 'failed', 'webgears-ai-blog-publisher' ); ?></span></div>
		</div>
		<div class="wgbp-card-b">
			<p>
				<strong>
				<?php
				if ( $wgbp_schedule_on ) {
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Next post: %s', 'webgears-ai-blog-publisher' ), $wgbp_next_run_text ) );
				} else {
					echo esc_html__( 'Automatic publishing is off.', 'webgears-ai-blog-publisher' );
				}
				?>
				</strong><br>
				<span class="description">
				<?php
				if ( $wgbp_schedule_on && $wgbp_pending ) {
					/* translators: %d: number of days */
					echo esc_html( sprintf( _n( 'Your topics last about %d day.', 'Your topics last about %d days.', $wgbp_days_left, 'webgears-ai-blog-publisher' ), $wgbp_days_left ) );
				} elseif ( $wgbp_schedule_on ) {
					echo esc_html__( 'The queue is empty — add topics so the schedule has something to write.', 'webgears-ai-blog-publisher' );
				} else {
					echo esc_html__( 'Posts are written only when you click Generate.', 'webgears-ai-blog-publisher' );
				}
				?>
				</span>
			</p>
			<p class="wgbp-inline">
				<a href="#topics" class="button button-primary wgbp-tab-link"><?php echo esc_html__( 'Open Topics', 'webgears-ai-blog-publisher' ); ?></a>
				<?php if ( $wgbp_failed ) : ?>
				<a href="<?php echo esc_url( WGBP_Admin::main_url( 'topics', '', array( 'topic_status' => 'failed' ) ) ); ?>">
					<?php
					/* translators: %d: number of failed topics */
					echo esc_html( sprintf( _n( 'See %d failed topic', 'See %d failed topics', $wgbp_failed, 'webgears-ai-blog-publisher' ), $wgbp_failed ) );
					?>
				</a>
				<?php endif; ?>
			</p>
		</div>
	</div>
</div>

<div class="wgbp-card" id="wgbp-compare">
	<div class="wgbp-card-h">
		<h2 class="wgbp-grow"><?php echo esc_html__( 'Free or Pro?', 'webgears-ai-blog-publisher' ); ?></h2>
		<?php if ( $wgbp_is_pro ) : ?>
			<span class="wgbp-status" style="color:#7e57c2;">&#10003; <?php echo esc_html__( 'Pro is active on this site', 'webgears-ai-blog-publisher' ); ?></span>
		<?php endif; ?>
	</div>
	<div class="wgbp-card-b">
		<table class="wgbp-compare">
			<thead>
				<tr>
					<th></th>
					<th><?php echo esc_html__( 'Free', 'webgears-ai-blog-publisher' ); ?></th>
					<th class="wgbp-col-pro"><?php echo esc_html__( 'Pro adds', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $wgbp_compare as $wgbp_row ) : ?>
				<tr>
					<td><?php echo esc_html( $wgbp_row[0] ); ?></td>
					<td><?php echo esc_html( $wgbp_row[1] ); ?></td>
					<td class="wgbp-col-pro"><span class="wgbp-plus">+</span> <?php echo esc_html( $wgbp_row[2] ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<div class="wgbp-examples">
			<div><b><?php echo esc_html__( 'A week with Free', 'webgears-ai-blog-publisher' ); ?></b><?php echo esc_html__( 'You add 20 topics. Every morning at 9:00 a new draft is waiting, with a link to your shop page. You read it and press Publish.', 'webgears-ai-blog-publisher' ); ?></div>
			<div class="wgbp-ex-pro"><b><?php echo esc_html__( 'A week with Pro', 'webgears-ai-blog-publisher' ); ?></b><?php echo esc_html__( 'You type “home gardening” and get 30 topics. Two posts go live every weekday, with links to your product categories. You just check in.', 'webgears-ai-blog-publisher' ); ?>
				<?php if ( ! $wgbp_is_pro ) : ?>
					<a href="<?php echo esc_url( WGBP_Admin::pro_url() ); ?>" class="wgbp-buy-btn" target="_blank" rel="noopener"><?php echo esc_html__( 'Get Pro →', 'webgears-ai-blog-publisher' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php WGBP_Admin::render_lock_cta( __( 'Pro is a separate add-on. The free plugin keeps working exactly as it is.', 'webgears-ai-blog-publisher' ) ); ?>
</div>
