<?php
/**
 * Links.
 *
 * Orphan pages, keyword cannibalization and proposed internal links.
 *
 * Cannibalization is computed entirely from Search Console data, so it costs
 * nothing in AI spend and is one of the highest-value findings here: two of
 * your own pages competing for one query is invisible from inside WordPress
 * and obvious from the data.
 *
 * @var SMSEO_Plugin $plugin
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'The service finds pages nothing links to and pages that compete for the same search, and suggests internal links.', 'studiometa-seo-audit-fix' ) );
	return;
}

$orphans     = $plugin->api->get( '/plugin/links/orphans' );
$cannib      = $plugin->api->get( '/plugin/links/cannibalization' );
$decay       = $plugin->api->get( '/plugin/links/decay' );
$suggestions = $plugin->api->get( '/plugin/links/suggestions' );

// "Nothing found" means two different things: Search Console is not connected
// (so nothing can be known), or it is connected and has nothing to report.
$gsc_status    = $plugin->api->get( '/oauth/google/status' );
$gsc_connected = $gsc_status['ok'] && ! empty(
	array_filter(
		(array) ( $gsc_status['data']['connections'] ?? array() ),
		function ( $c ) {
			return isset( $c['status'] ) && 'connected' === $c['status'];
		}
	)
);

/**
 * Show the paragraph with the anchor marked, so the reader can see exactly
 * what will be linked and where.
 *
 * Both halves are escaped separately and only <mark> is added, because the
 * paragraph is page content and the anchor came from a model — neither may
 * emit markup here. The match is case-insensitive because the backend records
 * the page's own capitalisation, which can differ from the stored anchor.
 */
function smseo_mark_anchor( $paragraph, $anchor ) {
	$paragraph = (string) $paragraph;
	$anchor    = (string) $anchor;
	$at        = '' === $anchor ? false : mb_stripos( $paragraph, $anchor );

	if ( false === $at ) {
		return esc_html( $paragraph );
	}

	return esc_html( mb_substr( $paragraph, 0, $at ) )
		. '<mark>' . esc_html( mb_substr( $paragraph, $at, mb_strlen( $anchor ) ) ) . '</mark>'
		. esc_html( mb_substr( $paragraph, $at + mb_strlen( $anchor ) ) );
}
?>

<section class="smseo-card">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Suggested links', 'studiometa-seo-audit-fix' ); ?></h2>
		<button type="button" class="button" id="smseo-generate-links">
			<?php esc_html_e( 'Find more', 'studiometa-seo-audit-fix' ); ?>
		</button>
	</div>
	<p class="smseo-muted">
		<?php
		esc_html_e(
			'Each one names the exact wording to link and the paragraph it sits in, so applying it changes that phrase and nothing else. Every link is undone with one click and measured in Search Console afterwards.',
			'studiometa-seo-audit-fix'
		);
		?>
	</p>

	<div id="smseo-links-message" class="smseo-message" aria-live="polite"></div>

	<?php $rows = $suggestions['ok'] ? (array) ( $suggestions['data']['suggestions'] ?? array() ) : array(); ?>
	<?php if ( ! $suggestions['ok'] ) : ?>
		<p class="smseo-muted"><?php echo esc_html( $suggestions['message'] ); ?></p>
	<?php elseif ( ! $rows ) : ?>
		<p class="smseo-muted">
			<?php esc_html_e( 'None waiting. Run an audit, then use "Find more" to look for new ones.', 'studiometa-seo-audit-fix' ); ?>
		</p>
	<?php else : ?>
		<ul class="smseo-suggestion-list">
			<?php foreach ( $rows as $row ) : ?>
				<li class="smseo-suggestion" data-id="<?php echo esc_attr( $row['id'] ); ?>">
					<div class="smseo-suggestion-head">
						<span class="smseo-suggestion-route">
							<a href="<?php echo esc_url( $row['from_url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $row['from_title'] ? $row['from_title'] : $row['from_url'] ); ?>
							</a>
							<span class="smseo-arrow" aria-hidden="true">→</span>
							<a href="<?php echo esc_url( $row['to_url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $row['to_title'] ? $row['to_title'] : $row['to_url'] ); ?>
							</a>
						</span>
						<?php if ( isset( $row['confidence'] ) ) : ?>
							<span class="smseo-tag smseo-tag-muted">
								<?php echo esc_html( round( (float) $row['confidence'] * 100 ) . '%' ); ?>
							</span>
						<?php endif; ?>
					</div>

					<blockquote class="smseo-suggestion-context">
						<?php
						echo smseo_mark_anchor( // phpcs:ignore WordPress.Security.EscapeOutput
							$row['context_before'],
							$row['anchor_text']
						);
						?>
					</blockquote>

					<?php if ( ! empty( $row['reason'] ) ) : ?>
						<p class="smseo-muted smseo-suggestion-reason"><?php echo esc_html( $row['reason'] ); ?></p>
					<?php endif; ?>

					<?php if ( empty( $row['from_wp_post_id'] ) ) : ?>
						<p class="smseo-muted">
							<?php esc_html_e( 'This page is not a WordPress post, so the link cannot be applied from here.', 'studiometa-seo-audit-fix' ); ?>
						</p>
					<?php else : ?>
						<div class="smseo-suggestion-actions">
							<button type="button" class="button button-primary smseo-link-apply">
								<?php esc_html_e( 'Apply', 'studiometa-seo-audit-fix' ); ?>
							</button>
							<button type="button" class="button-link smseo-link-reject">
								<?php esc_html_e( 'Dismiss', 'studiometa-seo-audit-fix' ); ?>
							</button>
						</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>

<section class="smseo-card smseo-mt">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Orphan pages', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>
	<p class="smseo-muted">
		<?php
		esc_html_e(
			'Pages that nothing links to outside the navigation menu. Menu links are excluded on purpose — every page on a WordPress site is in the menu, so counting them would report zero orphans on every site forever.',
			'studiometa-seo-audit-fix'
		);
		?>
	</p>
	<?php $rows = $orphans['ok'] ? (array) ( $orphans['data']['orphans'] ?? array() ) : array(); ?>
	<?php if ( ! $orphans['ok'] ) : ?>
		<p class="smseo-muted"><?php echo esc_html( $orphans['message'] ); ?></p>
	<?php elseif ( ! $rows ) : ?>
		<p class="smseo-muted"><?php esc_html_e( 'None found.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php else : ?>
		<?php
		// The list used to end there, right under "No new links were worth
		// suggesting", with nothing to do next (studiometa.io, 2026-11-19).
		?>
		<p class="smseo-inline-note">
			<span>
				<?php
				esc_html_e(
					'What to do: "Find more" links to these pages wherever your other pages already name them. When it finds nothing, open a related page, add a sentence that mentions the page, link it and update; the next audit takes it off this list. A page that does not need visitors from search (a thank-you page, for example) can be left out of audits in Settings.',
					'studiometa-seo-audit-fix'
				);
				?>
			</span>
		</p>
		<ul class="smseo-url-list">
			<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
				<?php $smseo_orphan_id = url_to_postid( (string) $row['url'] ); ?>
				<li>
					<a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $row['url'] ); ?></a>
					<?php if ( $smseo_orphan_id && current_user_can( 'edit_post', $smseo_orphan_id ) ) : ?>
						· <a href="<?php echo esc_url( (string) get_edit_post_link( $smseo_orphan_id ) ); ?>"><?php esc_html_e( 'Edit', 'studiometa-seo-audit-fix' ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p><a class="smseo-btn smseo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=settings' ) ); ?>"><?php esc_html_e( 'Pages to leave out of audits', 'studiometa-seo-audit-fix' ); ?></a></p>
	<?php endif; ?>
</section>

<section class="smseo-card smseo-mt">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Competing pages', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>
	<?php $rows = $cannib['ok'] ? (array) ( $cannib['data']['findings'] ?? array() ) : array(); ?>
	<?php if ( ! $cannib['ok'] ) : ?>
		<p class="smseo-muted"><?php echo esc_html( $cannib['message'] ); ?></p>
	<?php elseif ( ! $rows ) : ?>
		<p class="smseo-muted"><?php echo esc_html( $gsc_connected ? __( 'Nothing found. Search Console is connected and nothing needs attention.', 'studiometa-seo-audit-fix' ) : __( 'Nothing found. This needs Search Console connected.', 'studiometa-seo-audit-fix' ) ); ?></p>
	<?php else : ?>
		<table class="smseo-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Query', 'studiometa-seo-audit-fix' ); ?></th>
					<th><?php esc_html_e( 'Pages', 'studiometa-seo-audit-fix' ); ?></th>
					<th><?php esc_html_e( 'Should own it', 'studiometa-seo-audit-fix' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row['query'] ); ?></td>
					<td><?php echo (int) $row['page_count']; ?></td>
					<td>
						<?php if ( ! empty( $row['primary_url'] ) ) : ?>
							<a href="<?php echo esc_url( $row['primary_url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $row['primary_title'] ? $row['primary_title'] : $row['primary_url'] ); ?>
							</a>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</section>

<section class="smseo-card smseo-mt">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Losing traffic', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>
	<?php $rows = $decay['ok'] ? (array) ( $decay['data']['findings'] ?? array() ) : array(); ?>
	<?php if ( ! $decay['ok'] ) : ?>
		<p class="smseo-muted"><?php echo esc_html( $decay['message'] ); ?></p>
	<?php elseif ( ! $rows ) : ?>
		<p class="smseo-muted"><?php echo esc_html( $gsc_connected ? __( 'Nothing found. Search Console is connected and nothing needs attention.', 'studiometa-seo-audit-fix' ) : __( 'Nothing found. This needs Search Console connected.', 'studiometa-seo-audit-fix' ) ); ?></p>
	<?php else : ?>
		<ul class="smseo-decay-list">
			<?php foreach ( array_slice( $rows, 0, 30 ) as $row ) : ?>
				<li>
					<a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener">
						<?php echo esc_html( $row['title'] ? $row['title'] : $row['url'] ); ?>
					</a>
					<span class="smseo-badge smseo-badge-error">
						<?php echo esc_html( '-' . round( (float) $row['drop_pct'] ) . '%' ); ?>
					</span>
					<?php if ( ! empty( $row['seasonal_suspected'] ) ) : ?>
						<span class="smseo-tag smseo-tag-muted">
							<?php esc_html_e( 'possibly seasonal', 'studiometa-seo-audit-fix' ); ?>
						</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
