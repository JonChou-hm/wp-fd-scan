<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Renders the built-in, translation-ready user guide. */
final class Tag_Steward_Help {
	public static function render() {
		?>
		<section class="tag-steward-help" aria-labelledby="ts-user-guide-heading">
			<div class="tag-steward-section-heading">
				<div>
					<h2 id="ts-user-guide-heading"><?php esc_html_e( 'Tag Steward Help Guide', 'tag-steward' ); ?></h2>
					<p><?php esc_html_e( 'Start here for the normal workflow, operation meanings and the safeguards that protect your content.', 'tag-steward' ); ?></p>
				</div>
				<span class="tag-steward-help-product"><?php esc_html_e( 'Included help', 'tag-steward' ); ?></span>
			</div>

			<nav class="tag-steward-help-links" aria-label="<?php esc_attr_e( 'Help topics', 'tag-steward' ); ?>">
				<a href="#ts-help-start"><?php esc_html_e( 'Getting started', 'tag-steward' ); ?></a>
				<a href="#ts-help-operations"><?php esc_html_e( 'Operations', 'tag-steward' ); ?></a>
				<a href="#ts-help-safety"><?php esc_html_e( 'Safety workflow', 'tag-steward' ); ?></a>
				<a href="#ts-help-operating-notice"><?php esc_html_e( 'Operating notice', 'tag-steward' ); ?></a>
				<a href="#ts-help-recovery"><?php esc_html_e( 'History and recovery', 'tag-steward' ); ?></a>
				<a href="#ts-help-updates"><?php esc_html_e( 'Updates', 'tag-steward' ); ?></a>
				<a href="#ts-help-emergency-lock"><?php esc_html_e( 'Emergency safety lock', 'tag-steward' ); ?></a>
				<a href="#ts-help-troubleshooting"><?php esc_html_e( 'Troubleshooting', 'tag-steward' ); ?></a>
			</nav>

			<div class="tag-steward-help-grid">
				<article id="ts-help-start">
					<h3><?php esc_html_e( 'Getting started', 'tag-steward' ); ?></h3>
					<ol>
						<li><?php esc_html_e( 'Choose WordPress Post Tags or WooCommerce Product Tags.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Load the current tags and select the intended source tag or tags.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Preview affected content and review statuses, classifications and protected items.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Choose an operation and build its proposed-state preview.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Run a fresh preflight, prepare the complete operation, then apply only after the frozen scope is correct.', 'tag-steward' ); ?></li>
					</ol>
				</article>

				<article id="ts-help-operations">
					<h3><?php esc_html_e( 'Operation guide', 'tag-steward' ); ?></h3>
					<dl>
						<dt><?php esc_html_e( 'Create', 'tag-steward' ); ?></dt><dd><?php esc_html_e( 'Creates an empty tag without assigning it to content.', 'tag-steward' ); ?></dd>
						<dt><?php esc_html_e( 'Add', 'tag-steward' ); ?></dt><dd><?php esc_html_e( 'Adds a destination tag to the unique content found through one or more selected scope tags while preserving existing tags.', 'tag-steward' ); ?></dd>
						<dt><?php esc_html_e( 'Remove', 'tag-steward' ); ?></dt><dd><?php esc_html_e( 'Removes one or more selected tags while preserving every other tag.', 'tag-steward' ); ?></dd>
						<dt><?php esc_html_e( 'Rename', 'tag-steward' ); ?></dt><dd><?php esc_html_e( 'Changes one tag name and optionally its slug without changing assignments. It selects exactly one tag because renaming changes one term identity.', 'tag-steward' ); ?></dd>
					</dl>
				</article>

				<article id="ts-help-safety">
					<h3><?php esc_html_e( 'How the safety workflow works', 'tag-steward' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Affected-content and proposed-state previews are read-only.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Each preview opens directly below its button. You can collapse its details while preflight results and guarded execution controls stay visible.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Preflight checks that the terms and content still match the reviewed state.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Preparation freezes the complete unique item scope before mutation.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Add and Remove accept any non-empty source-tag selection.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Processing uses controlled batches of no more than 10 items.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Each changed item is immediately checked for unintended status, taxonomy or product-data drift.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Detected drift stops the remaining operation.', 'tag-steward' ); ?></li>
					</ul>
					<p><strong><?php esc_html_e( 'Tag Steward never intentionally publishes, unpublishes or deletes posts or products.', 'tag-steward' ); ?></strong></p>
				</article>

				<article>
					<h3><?php esc_html_e( 'Protected Classifications', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'In Post Tag mode, protect important categories and eligible public custom Post taxonomies. In Product Tag mode, protect product categories, brands, attributes and eligible public custom Product taxonomies. Each mode keeps its own settings.', 'tag-steward' ); ?></p>
					<p><?php esc_html_e( 'Use the Operating mode selector inside Protected Classifications to review either set directly. It stays synchronised with the selector in Tag Operations, and the summary reports how many protections are configured in each mode.', 'tag-steward' ); ?></p>
					<p><?php esc_html_e( 'Post Tags and Product Tags cannot themselves be Protected Classifications. Tag Steward highlights protected membership and applies stronger stop-on-drift checks without removing those classifications during tag operations.', 'tag-steward' ); ?></p>
				</article>

				<article id="ts-help-operating-notice">
					<h3><?php esc_html_e( 'Important operating notice', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'Tag Steward modifies taxonomy information stored by WordPress. Before applying a bulk operation, maintain a current restorable backup and carefully review the affected-content, proposed-state and preflight results.', 'tag-steward' ); ?></p>
					<p><?php esc_html_e( 'WordPress installations can contain third-party plugins, themes, custom code and hosting behaviour that Jays n Dees cannot test in every combination. You remain responsible for selecting the intended tags and scope, testing significant changes on a staging site when practical, and confirming the completed result.', 'tag-steward' ); ?></p>
					<p><strong><?php esc_html_e( 'Nothing in this notice excludes, restricts or modifies any right or remedy that cannot lawfully be excluded, including rights under the Australian Consumer Law.', 'tag-steward' ); ?></strong></p>
				</article>

				<article id="ts-help-recovery">
					<h3><?php esc_html_e( 'History and recovery', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'Operation History records reviewed results and provides private recovery reports. Recovery is available only when Tag Steward can prove that restoring the recorded tag assignments is complete and the current guarded state still matches.', 'tag-steward' ); ?></p>
					<p><?php esc_html_e( 'A recovery can be blocked when source terms were deleted, required records are incomplete, or content changed after the original operation. A blocked recovery protects against a partial or misleading restoration.', 'tag-steward' ); ?></p>
				</article>

				<article id="ts-help-updates">
					<h3><?php esc_html_e( 'Updates', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'Every feature described in this guide is included, enabled by default and processed locally. Updates are delivered through WordPress.org.', 'tag-steward' ); ?></p>
					<p><code>TAG_STEWARD_API_VERSION</code> <?php esc_html_e( 'is a public compatibility identifier for independently installed integrations. It reports interface compatibility only and never registers, enables, disables, restricts or changes a Tag Steward feature.', 'tag-steward' ); ?></p>
				</article>

				<article id="ts-help-emergency-lock">
					<h3><?php esc_html_e( 'Emergency administrator safety lock', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'A site owner can define TAG_STEWARD_ENABLE_MUTATIONS as false in wp-config.php to stop every operation and recovery Apply endpoint during an incident or maintenance period. This is an optional administrator safety control, not an access or feature control. All features are available by default. Read-only discovery, previews and preflight checks remain available while the safety lock is active.', 'tag-steward' ); ?></p>
				</article>

				<article id="ts-help-troubleshooting">
					<h3><?php esc_html_e( 'Troubleshooting checklist', 'tag-steward' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Refresh Tag Steward data after another administrator, import or plugin changes tags or content.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Build a new preview after any stale-state or drift warning.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Confirm WooCommerce is active and your account can edit products when Product Tags are unavailable.', 'tag-steward' ); ?></li>
						<li><?php esc_html_e( 'Copy the diagnostics below when documenting a problem. They contain no post, product or customer content.', 'tag-steward' ); ?></li>
					</ul>
				</article>
			</div>
		</section>
		<?php
	}
}
