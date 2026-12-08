<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Admin {
	private $hook_suffix = '';

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function admin_menu() {
		$capability = current_user_can( 'edit_posts' ) ? 'edit_posts' : 'edit_products';
		$this->hook_suffix = add_management_page(
			__( 'Tag Steward', 'tag-steward' ),
			__( 'Tag Steward', 'tag-steward' ),
			$capability,
			'tag-steward',
			array( $this, 'render_page' )
		);
	}

	public function enqueue_assets( $hook_suffix ) {
		if ( $this->hook_suffix !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'tag-steward-admin', TAG_STEWARD_URL . 'admin/css/admin.css', array(), TAG_STEWARD_VERSION );
		wp_enqueue_script( 'tag-steward-admin', TAG_STEWARD_URL . 'admin/js/admin.js', array( 'wp-i18n' ), TAG_STEWARD_VERSION, true );
		wp_set_script_translations( 'tag-steward-admin', 'tag-steward' );
		wp_localize_script(
			'tag-steward-admin',
			'TagStewardSettings',
			array(
				'restRoot'             => esc_url_raw( rest_url( 'tag-steward/v1/' ) ),
				'nonce'                => wp_create_nonce( 'wp_rest' ),
				'canManageProtected'   => current_user_can( 'manage_categories' ) || current_user_can( 'manage_woocommerce' ),
				'canManagePostProtected' => current_user_can( 'manage_categories' ),
				'canManageProductProtected' => current_user_can( 'manage_woocommerce' ),
				'mutationEnabled'      => Tag_Steward_Mutation_Engine::enabled(),
				'operationDefinitions' => Tag_Steward_Operation_Registry::all(),
			)
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to use Tag Steward.', 'tag-steward' ) );
		}
		/* translators: %s: Tag Steward Lite version. */
		$version_label = sprintf( __( 'v%s', 'tag-steward' ), TAG_STEWARD_VERSION );
		?>
		<div class="wrap tag-steward-wrap">
			<p class="tag-steward-eyebrow"><?php esc_html_e( 'Jays n Dees', 'tag-steward' ); ?></p>
			<h1 class="tag-steward-product-heading">
				<?php esc_html_e( 'Tag Steward Lite', 'tag-steward' ); ?>
				<span class="tag-steward-version"><?php echo esc_html( $version_label ); ?></span>
			</h1>
			<?php if ( Tag_Steward_Mutation_Engine::enabled() ) : ?>
			<div class="notice notice-success inline"><p><strong><?php esc_html_e( 'Guarded tag operations are available.', 'tag-steward' ); ?></strong> <?php esc_html_e( 'Every mutation requires a reviewed preview, a fresh preflight, a deliberate Apply action and immediate invariant verification.', 'tag-steward' ); ?></p></div>
			<?php else : ?>
			<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'The emergency administrator safety lock is active.', 'tag-steward' ); ?></strong> <?php esc_html_e( 'The site owner has temporarily stopped every operation and recovery Apply endpoint. Read-only discovery, previews and preflight checks remain available.', 'tag-steward' ); ?></p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper tag-steward-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Tag Steward sections', 'tag-steward' ); ?>">
				<button id="ts-tab-operations" type="button" class="nav-tab nav-tab-active" role="tab" aria-selected="true" aria-controls="ts-tab-panel-operations" data-ts-tab="operations"><?php esc_html_e( 'Tag Operations', 'tag-steward' ); ?></button>
				<button id="ts-tab-protected" type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="ts-tab-panel-protected" tabindex="-1" data-ts-tab="protected"><?php esc_html_e( 'Protected Classifications', 'tag-steward' ); ?></button>
				<button id="ts-tab-history" type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="ts-tab-panel-history" tabindex="-1" data-ts-tab="history"><?php esc_html_e( 'Operation History', 'tag-steward' ); ?></button>
				<button id="ts-tab-recovery" type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="ts-tab-panel-recovery" tabindex="-1" data-ts-tab="recovery"><?php esc_html_e( 'Recovery', 'tag-steward' ); ?></button>
				<button id="ts-tab-settings" type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="ts-tab-panel-settings" tabindex="-1" data-ts-tab="settings"><?php esc_html_e( 'Settings', 'tag-steward' ); ?></button>
				<button id="ts-tab-help" type="button" class="nav-tab" role="tab" aria-selected="false" aria-controls="ts-tab-panel-help" tabindex="-1" data-ts-tab="help"><?php esc_html_e( 'Help & Diagnostics', 'tag-steward' ); ?></button>
			</nav>

			<div id="ts-tab-panel-operations" class="tag-steward-tab-panel" role="tabpanel" aria-labelledby="ts-tab-operations" tabindex="0">

			<section class="tag-steward-panel" aria-labelledby="ts-mode-heading">
				<h2 id="ts-mode-heading"><?php esc_html_e( 'Taxonomy discovery', 'tag-steward' ); ?></h2>
				<label for="ts-taxonomy"><?php esc_html_e( 'Operating mode', 'tag-steward' ); ?></label>
				<select id="ts-taxonomy">
					<option value="post_tag"><?php esc_html_e( 'WordPress Post Tags', 'tag-steward' ); ?></option>
					<option value="product_tag"><?php esc_html_e( 'WooCommerce Product Tags', 'tag-steward' ); ?></option>
				</select>
				<p id="ts-mode" class="tag-steward-mode">Editing: WordPress Post Tags</p>
				<div class="tag-steward-actions">
					<button id="ts-load" type="button" class="button button-primary"><?php esc_html_e( 'Load tags', 'tag-steward' ); ?></button>
					<button id="ts-refresh" type="button" class="button button-secondary"><?php esc_html_e( 'Refresh Tag Steward data', 'tag-steward' ); ?></button>
					<label for="ts-search" class="screen-reader-text"><?php esc_html_e( 'Filter tags by name or slug', 'tag-steward' ); ?></label>
					<input id="ts-search" type="search" placeholder="<?php esc_attr_e( 'Filter name or slug', 'tag-steward' ); ?>">
				</div>
				<p id="ts-status" role="status"><?php esc_html_e( 'Choose an operating mode, then load its tags.', 'tag-steward' ); ?></p>
			</section>

			<section id="ts-terms-panel" class="tag-steward-panel" hidden aria-labelledby="ts-terms-heading">
				<h2 id="ts-terms-heading"><?php esc_html_e( 'Tags', 'tag-steward' ); ?></h2>
				<p id="ts-count-note"></p>
				<div class="tag-steward-create-builder">
					<h3><?php esc_html_e( 'Create new tag', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'Preview and create an empty tag in the current taxonomy. Creating it does not assign it to any content.', 'tag-steward' ); ?></p>
					<div class="tag-steward-create-grid">
						<div><label for="ts-create-name"><?php esc_html_e( 'Tag name', 'tag-steward' ); ?></label><input id="ts-create-name" type="text"></div>
						<div><label for="ts-create-slug"><?php esc_html_e( 'Tag slug', 'tag-steward' ); ?></label><div class="tag-steward-slug-control"><input id="ts-create-slug" type="text" maxlength="200"><button id="ts-create-generate-slug" type="button" class="button"><?php esc_html_e( 'Generate slug from name', 'tag-steward' ); ?></button></div><p class="description"><?php esc_html_e( 'Leave blank to let WordPress generate the slug from the name.', 'tag-steward' ); ?></p></div>
					</div>
					<button id="ts-preview-create" type="button" class="button button-secondary" disabled><?php esc_html_e( 'Preview new tag', 'tag-steward' ); ?></button>
					<div id="ts-create-feedback" aria-live="assertive"></div>
					<div id="ts-create-preview" hidden>
						<p id="ts-create-summary" class="tag-steward-confirmation"></p>
						<div id="ts-create-conflicts"></div>
						<?php if ( Tag_Steward_Mutation_Engine::enabled() ) : ?>
						<button id="ts-create-tag" type="button" class="button button-primary" disabled><?php esc_html_e( 'Create previewed tag', 'tag-steward' ); ?></button>
						<?php else : ?>
						<p><strong><?php esc_html_e( 'Tag creation is temporarily stopped because the emergency administrator safety lock is active.', 'tag-steward' ); ?></strong></p>
						<?php endif; ?>
					</div>
				</div>
					<div class="tag-steward-table-scroll">
						<table class="widefat striped">
						<caption class="screen-reader-text"><?php esc_html_e( 'Available tags in the selected taxonomy', 'tag-steward' ); ?></caption>
						<thead><tr><th class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'tag-steward' ); ?></span></th><th><?php esc_html_e( 'Name', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Slug', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Published count', 'tag-steward' ); ?></th></tr></thead>
						<tbody id="ts-terms"></tbody>
					</table>
				</div>
				<button id="ts-preview" type="button" class="button button-secondary" disabled><?php esc_html_e( 'Preview affected content', 'tag-steward' ); ?></button>
			<section id="ts-preview-panel" class="tag-steward-panel" hidden aria-labelledby="ts-preview-heading">
				<h2 id="ts-preview-heading"><?php esc_html_e( 'Affected-content preview', 'tag-steward' ); ?></h2>
				<details id="ts-preview-details" class="tag-steward-preview-details" open><summary><?php esc_html_e( 'Show or hide affected-content details', 'tag-steward' ); ?></summary>
				<p id="ts-preview-summary"></p>
				<div id="ts-status-counts" class="tag-steward-status-grid"></div>
				<div class="tag-steward-table-scroll">
					<table class="widefat striped">
						<caption class="screen-reader-text"><?php esc_html_e( 'Affected content and its current classifications', 'tag-steward' ); ?></caption>
						<thead><tr><th><?php esc_html_e( 'ID', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Title', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Status', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Product type', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Catalogue visibility', 'tag-steward' ); ?></th><th id="ts-current-tags-heading"><?php esc_html_e( 'Current Post Tags', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Current categories', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Other taxonomy assignments', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Product relationships', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Protected Classifications', 'tag-steward' ); ?></th></tr></thead>
						<tbody id="ts-items"></tbody>
					</table>
				</div>
				<div class="tag-steward-pagination"><button id="ts-prev" type="button" class="button" disabled><?php esc_html_e( 'Previous', 'tag-steward' ); ?></button><span id="ts-page"></span><button id="ts-next" type="button" class="button" disabled><?php esc_html_e( 'Next', 'tag-steward' ); ?></button></div>
				</details>
			</section>


				<div id="ts-operation-builder" class="tag-steward-operation-builder">
					<h3><?php esc_html_e( 'Read-only Operation Builder', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'Model a proposed operation without changing any tags, terms, posts or products.', 'tag-steward' ); ?></p>
					<div class="tag-steward-operation-grid">
						<div><label for="ts-operation"><?php esc_html_e( 'Operation', 'tag-steward' ); ?></label><select id="ts-operation"><?php foreach ( Tag_Steward_Operation_Registry::all() as $operation_key => $operation_definition ) : ?><option value="<?php echo esc_attr( $operation_key ); ?>"><?php echo esc_html( $operation_definition['label'] ); ?></option><?php endforeach; ?></select></div>
						<div id="ts-destination-field" hidden><label for="ts-destination"><?php esc_html_e( 'Destination tag', 'tag-steward' ); ?></label><select id="ts-destination"></select></div>
						<div id="ts-new-name-field" hidden><label for="ts-new-name"><?php esc_html_e( 'Proposed destination name', 'tag-steward' ); ?></label><input id="ts-new-name" type="text"></div>
						<div id="ts-new-slug-field" class="tag-steward-slug-field" hidden><label for="ts-new-slug"><?php esc_html_e( 'Proposed destination slug', 'tag-steward' ); ?></label><div class="tag-steward-slug-control"><input id="ts-new-slug" type="text" size="24" maxlength="200" aria-describedby="ts-slug-help ts-slug-count"><button id="ts-generate-slug" type="button" class="button"><?php esc_html_e( 'Generate slug from name', 'tag-steward' ); ?></button></div><div class="tag-steward-field-meta"><p id="ts-slug-help" class="description"><?php esc_html_e( 'The generated suggestion is sanitised and checked again by WordPress before any operation can be prepared or applied.', 'tag-steward' ); ?></p><span id="ts-slug-count" class="description" aria-live="polite">0 / 200</span></div></div>
					</div>
					<p id="ts-operation-help"></p>
					<div id="ts-operation-feedback" aria-live="assertive"></div>
					<button id="ts-build-operation" type="button" class="button button-primary" disabled><?php esc_html_e( 'Build proposed-state preview', 'tag-steward' ); ?></button>
				</div>
			<section id="ts-operation-panel" class="tag-steward-panel" hidden aria-labelledby="ts-operation-heading">
				<h2 id="ts-operation-heading"><?php esc_html_e( 'Proposed-state operation preview', 'tag-steward' ); ?></h2>
				<details id="ts-operation-details" class="tag-steward-preview-details" open><summary><?php esc_html_e( 'Show or hide proposed-state details', 'tag-steward' ); ?></summary>
				<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'Proposed state.', 'tag-steward' ); ?></strong> <?php esc_html_e( 'No mutation occurs while building or rechecking this preview.', 'tag-steward' ); ?></p></div>
				<p id="ts-operation-confirmation" class="tag-steward-confirmation"></p>
				<p id="ts-operation-term-summary"></p>
				<div id="ts-term-level-actions"></div>
				<div class="tag-steward-table-scroll">
					<table class="widefat striped">
						<caption class="screen-reader-text"><?php esc_html_e( 'Current and proposed tag assignments with safety checks', 'tag-steward' ); ?></caption>
						<thead><tr><th><?php esc_html_e( 'ID', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Title', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Status', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Current tags', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Proposed tags', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Requested assignment changes', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Proposed invariant checks', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Protected Classifications', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Before-state snapshot', 'tag-steward' ); ?></th></tr></thead>
						<tbody id="ts-operation-items"></tbody>
					</table>
				</div>
				<div class="tag-steward-pagination"><button id="ts-operation-prev" type="button" class="button" disabled><?php esc_html_e( 'Previous', 'tag-steward' ); ?></button><span id="ts-operation-page"></span><button id="ts-operation-next" type="button" class="button" disabled><?php esc_html_e( 'Next', 'tag-steward' ); ?></button></div>
				</details>
				<div class="tag-steward-preflight-block" aria-label="Preflight checks">
				<div id="ts-preflight-summary" class="tag-steward-preflight"></div>
				<p><button id="ts-run-preflight" type="button" class="button button-secondary"><?php esc_html_e( 'Run fresh preflight recheck', 'tag-steward' ); ?></button></p>
				<div id="ts-preflight-result"></div>
				<div id="ts-operation-conflicts"></div>
				</div>
				<?php if ( Tag_Steward_Mutation_Engine::enabled() ) : ?>
				<div id="ts-apply-panel" class="tag-steward-apply-panel">
					<h3><?php esc_html_e( 'Guarded execution', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'First prepare and freeze the complete unique item set. Preparation is read-only. One final Apply click then processes controlled batches of no more than 10 items each.', 'tag-steward' ); ?></p>
					<p class="description"><strong><?php esc_html_e( 'Before applying:', 'tag-steward' ); ?></strong> <?php esc_html_e( 'Maintain a current restorable backup and confirm that the reviewed scope and proposed result are correct.', 'tag-steward' ); ?></p>
					<button id="ts-prepare-operation" type="button" class="button button-secondary"><?php esc_html_e( 'Prepare complete operation', 'tag-steward' ); ?></button>
					<div id="ts-prepared-summary"></div>
					<div id="ts-apply-controls" hidden>
						<div class="tag-steward-actions"><button id="ts-apply-batch" type="button" class="button button-primary" disabled><?php esc_html_e( 'Apply prepared operation', 'tag-steward' ); ?></button><button id="ts-cancel-operation" type="button" class="button"><?php esc_html_e( 'Cancel after current batch', 'tag-steward' ); ?></button><button id="ts-download-recovery" type="button" class="button"><?php esc_html_e( 'Download recovery report', 'tag-steward' ); ?></button></div>
						<p><progress id="ts-operation-progress" value="0" max="1"></progress> <span id="ts-operation-progress-text">0 of 0 processed</span></p>
					</div>
					<div id="ts-execution-report" aria-live="polite"></div>
				</div>
				<?php else : ?>
				<div class="tag-steward-preflight"><strong><?php esc_html_e( 'Apply is stopped by the emergency administrator safety lock.', 'tag-steward' ); ?></strong> <?php esc_html_e( 'The site owner can remove the lock or define TAG_STEWARD_ENABLE_MUTATIONS as true to restore guarded mutation controls.', 'tag-steward' ); ?></div>
				<?php endif; ?>
			</section>
			</section>

			</div>

			<div id="ts-tab-panel-protected" class="tag-steward-tab-panel" role="tabpanel" aria-labelledby="ts-tab-protected" tabindex="0" hidden>
				<section class="tag-steward-panel" aria-labelledby="ts-protected-heading">
					<h2 id="ts-protected-heading"><?php esc_html_e( 'Protected Classifications', 'tag-steward' ); ?></h2>
					<p><?php esc_html_e( 'Tag Steward always preserves non-target taxonomy assignments. Configure classifications for the selected Post Tag or Product Tag mode to highlight their membership and apply stronger stop-on-drift checks during operations.', 'tag-steward' ); ?></p>
					<?php if ( current_user_can( 'manage_categories' ) || current_user_can( 'manage_woocommerce' ) ) : ?>
					<div class="tag-steward-protected-mode">
						<label for="ts-protected-scope"><strong><?php esc_html_e( 'Operating mode', 'tag-steward' ); ?></strong></label>
						<select id="ts-protected-scope">
							<option value="post_tag"><?php esc_html_e( 'WordPress Post Tags', 'tag-steward' ); ?></option>
							<option value="product_tag"><?php esc_html_e( 'WooCommerce Product Tags', 'tag-steward' ); ?></option>
						</select>
						<p id="ts-protected-scope-summary"><?php esc_html_e( 'Loading protection summaries...', 'tag-steward' ); ?></p>
					</div>
					<fieldset><legend><strong><?php esc_html_e( 'Do you want to specially protect any classifications in this mode?', 'tag-steward' ); ?></strong></legend><label class="tag-steward-inline-label"><input type="radio" name="ts-protected-enabled" value="no" checked> <?php esc_html_e( 'No protected classifications', 'tag-steward' ); ?></label><label class="tag-steward-inline-label"><input type="radio" name="ts-protected-enabled" value="yes"> <?php esc_html_e( 'Yes - configure protected classifications', 'tag-steward' ); ?></label></fieldset>
					<div id="ts-protected-config" hidden>
						<div class="tag-steward-protected-builder">
							<div><label for="ts-protected-taxonomy"><?php esc_html_e( 'Content classification', 'tag-steward' ); ?></label><select id="ts-protected-taxonomy"></select></div>
							<div><label for="ts-protected-term"><?php esc_html_e( 'Protected term', 'tag-steward' ); ?></label><select id="ts-protected-term"></select></div>
							<button id="ts-protected-add" type="button" class="button"><?php esc_html_e( 'Add classification', 'tag-steward' ); ?></button>
						</div>
						<table class="widefat striped tag-steward-protected-table"><caption class="screen-reader-text"><?php esc_html_e( 'Configured Protected Classifications', 'tag-steward' ); ?></caption><thead><tr><th><?php esc_html_e( 'Classification', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Protected term', 'tag-steward' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'tag-steward' ); ?></span></th></tr></thead><tbody id="ts-protected-list"></tbody></table>
					</div>
					<div class="tag-steward-protected-save"><button id="ts-protected-save" type="button" class="button button-primary"><?php esc_html_e( 'Save Protected Classifications', 'tag-steward' ); ?></button><span id="ts-protected-status" role="status"></span></div>
					<?php else : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'Category or WooCommerce management permission is required to configure Protected Classifications.', 'tag-steward' ); ?></p></div>
					<?php endif; ?>
				</section>
			</div>

			<div id="ts-tab-panel-history" class="tag-steward-tab-panel" role="tabpanel" aria-labelledby="ts-tab-history" tabindex="0" hidden>
				<section class="tag-steward-panel" aria-labelledby="ts-history-heading">
					<div class="tag-steward-section-heading">
						<div><h2 id="ts-history-heading"><?php esc_html_e( 'Recent operation history', 'tag-steward' ); ?></h2><p><?php esc_html_e( 'Your 20 most recent operation records are retained for up to 30 days. Records are private to the administrator who prepared them.', 'tag-steward' ); ?></p></div>
						<div class="tag-steward-actions"><button id="ts-refresh-history" type="button" class="button button-secondary"><?php esc_html_e( 'Refresh history', 'tag-steward' ); ?></button><button id="ts-clear-history" type="button" class="button button-link-delete"><?php esc_html_e( 'Clear Recovery History', 'tag-steward' ); ?></button></div>
					</div>
					<p class="description"><?php esc_html_e( 'Clearing history permanently removes your Tag Steward operation and recovery records only. It never changes posts, products, tags or assignments, but cleared operations can no longer be recovered.', 'tag-steward' ); ?></p>
					<div id="ts-history-feedback" aria-live="polite"></div>
					<div class="tag-steward-table-scroll tag-steward-history-scroll">
						<table class="widefat striped">
							<caption class="screen-reader-text"><?php esc_html_e( 'Recent Tag Steward operation records', 'tag-steward' ); ?></caption>
							<thead><tr><th><?php esc_html_e( 'Created', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Taxonomy', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Operation', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Status', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Processed', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Results', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Record', 'tag-steward' ); ?></th></tr></thead>
							<tbody id="ts-history-list"></tbody>
						</table>
					</div>
					<div id="ts-history-detail" class="tag-steward-history-detail" hidden></div>
				</section>
			</div>

			<div id="ts-tab-panel-recovery" class="tag-steward-tab-panel" role="tabpanel" aria-labelledby="ts-tab-recovery" tabindex="0" hidden>
				<section class="tag-steward-panel" aria-labelledby="ts-recovery-heading">
					<h2 id="ts-recovery-heading"><?php esc_html_e( 'Recovery', 'tag-steward' ); ?></h2>
					<p><?php esc_html_e( 'Preview restoration from a private operation record. Recovery changes only the selected Post Tag or Product Tag assignments and verifies all recorded invariants.', 'tag-steward' ); ?></p>
					<div class="tag-steward-info-grid">
						<div><h3><?php esc_html_e( 'Eligible recovery', 'tag-steward' ); ?></h3><p><?php esc_html_e( 'Assignment-only operations whose stable content and protected state still match. A WordPress modification timestamp change alone is reported but does not block schema 3 records.', 'tag-steward' ); ?></p></div>
						<div><h3><?php esc_html_e( 'Blocked recovery', 'tag-steward' ); ?></h3><p><?php esc_html_e( 'Operations involving a renamed term, missing before-state data, inaccessible content or any detected drift.', 'tag-steward' ); ?></p></div>
					</div>
					<div class="tag-steward-recovery-builder">
						<label for="ts-recovery-operation"><?php esc_html_e( 'Original operation', 'tag-steward' ); ?></label>
						<div class="tag-steward-actions"><select id="ts-recovery-operation"></select><button id="ts-preview-recovery" type="button" class="button button-primary" disabled><?php esc_html_e( 'Build recovery preview', 'tag-steward' ); ?></button><button id="ts-refresh-recovery" type="button" class="button"><?php esc_html_e( 'Refresh records', 'tag-steward' ); ?></button></div>
					</div>
					<div id="ts-recovery-feedback" aria-live="assertive"></div>
					<div id="ts-recovery-preview" hidden>
						<p id="ts-recovery-confirmation" class="tag-steward-confirmation"></p>
						<div id="ts-recovery-conflicts"></div>
						<div class="tag-steward-table-scroll"><table class="widefat striped"><caption class="screen-reader-text"><?php esc_html_e( 'Reviewed recovery items and current-state comparison', 'tag-steward' ); ?></caption><thead><tr><th><?php esc_html_e( 'ID', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Title', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Status', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Current tag IDs', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Restore tag IDs', 'tag-steward' ); ?></th><th><?php esc_html_e( 'Post-operation state', 'tag-steward' ); ?></th></tr></thead><tbody id="ts-recovery-items"></tbody></table></div>
						<?php if ( Tag_Steward_Mutation_Engine::enabled() ) : ?>
						<div class="tag-steward-apply-panel">
							<button id="ts-prepare-recovery" type="button" class="button button-secondary" disabled><?php esc_html_e( 'Prepare reviewed recovery', 'tag-steward' ); ?></button>
							<div id="ts-recovery-prepared-summary"></div>
							<div id="ts-recovery-apply-controls" hidden><div class="tag-steward-actions"><button id="ts-apply-recovery" type="button" class="button button-primary" disabled><?php esc_html_e( 'Apply prepared recovery', 'tag-steward' ); ?></button><button id="ts-cancel-recovery" type="button" class="button"><?php esc_html_e( 'Cancel after current batch', 'tag-steward' ); ?></button><button id="ts-download-recovery-operation" type="button" class="button"><?php esc_html_e( 'Download recovery-operation record', 'tag-steward' ); ?></button></div><p><progress id="ts-recovery-progress" value="0" max="1"></progress> <span id="ts-recovery-progress-text">0 of 0 processed</span></p></div>
							<div id="ts-recovery-report" aria-live="polite"></div>
						</div>
						<?php else : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'Recovery preparation and Apply controls are stopped because the emergency administrator safety lock is active.', 'tag-steward' ); ?></p></div>
						<?php endif; ?>
					</div>
					<p><button type="button" class="button" data-ts-open-tab="history"><?php esc_html_e( 'Open Operation History', 'tag-steward' ); ?></button></p>
				</section>
			</div>

			<div id="ts-tab-panel-settings" class="tag-steward-tab-panel" role="tabpanel" aria-labelledby="ts-tab-settings" tabindex="0" hidden>
				<section class="tag-steward-panel" aria-labelledby="ts-settings-heading">
					<h2 id="ts-settings-heading"><?php esc_html_e( 'Settings', 'tag-steward' ); ?></h2>
					<p><?php esc_html_e( 'No general configuration is required. Safety processing and verification rules are enforced by the plugin and cannot be weakened from this screen.', 'tag-steward' ); ?></p>
					<ul class="tag-steward-feature-list"><li><?php esc_html_e( 'Processing batch size: 10 items; complete scopes continue through every batch', 'tag-steward' ); ?></li><li><?php esc_html_e( 'Trashed content: always excluded', 'tag-steward' ); ?></li><li><?php esc_html_e( 'Terminal history retention: up to 30 days', 'tag-steward' ); ?></li><li><?php esc_html_e( 'Recent terminal history retained: 20 records per administrator', 'tag-steward' ); ?></li></ul>
					<p><strong><?php esc_html_e( 'Emergency administrator safety lock', 'tag-steward' ); ?></strong></p>
					<p class="description"><?php esc_html_e( 'A site owner can define TAG_STEWARD_ENABLE_MUTATIONS as false in wp-config.php to stop every operation and recovery Apply endpoint during an incident or maintenance period. This is an optional administrator safety control, not an access or feature control. All features are available by default, and read-only discovery, previews and preflight checks remain available while the lock is active.', 'tag-steward' ); ?></p>
					<p><strong><?php esc_html_e( 'Data removal', 'tag-steward' ); ?></strong></p>
					<p class="description"><?php esc_html_e( 'Uninstalling Tag Steward removes its Protected Classification configuration and retained operation records. Deactivation alone preserves them.', 'tag-steward' ); ?></p>
				</section>
			</div>

			<div id="ts-tab-panel-help" class="tag-steward-tab-panel" role="tabpanel" aria-labelledby="ts-tab-help" tabindex="0" hidden>
				<section class="tag-steward-panel" aria-labelledby="ts-help-heading">
					<h2 id="ts-help-heading"><?php esc_html_e( 'Help & Diagnostics', 'tag-steward' ); ?></h2>
					<?php Tag_Steward_Help::render(); ?>
					<hr class="tag-steward-help-divider">
					<h2><?php esc_html_e( 'Installation diagnostics', 'tag-steward' ); ?></h2>
					<p><?php esc_html_e( 'Use this summary when documenting a test result or diagnosing an installation problem. It contains no product, post or customer content.', 'tag-steward' ); ?></p>
					<table class="widefat striped tag-steward-diagnostics"><caption class="screen-reader-text"><?php esc_html_e( 'Tag Steward environment diagnostics', 'tag-steward' ); ?></caption><tbody>
						<tr><th><?php esc_html_e( 'Tag Steward core version', 'tag-steward' ); ?></th><td><?php echo esc_html( TAG_STEWARD_VERSION ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Plugin', 'tag-steward' ); ?></th><td><?php esc_html_e( 'Tag Steward Lite', 'tag-steward' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Update channel', 'tag-steward' ); ?></th><td><?php esc_html_e( 'WordPress.org', 'tag-steward' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'WordPress version', 'tag-steward' ); ?></th><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'PHP version', 'tag-steward' ); ?></th><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
						<tr><th><?php esc_html_e( 'WooCommerce', 'tag-steward' ); ?></th><td><?php echo defined( 'WC_VERSION' ) ? esc_html( 'Available - ' . WC_VERSION ) : esc_html__( 'Not detected', 'tag-steward' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Emergency administrator safety lock', 'tag-steward' ); ?></th><td><?php echo Tag_Steward_Mutation_Engine::enabled() ? esc_html__( 'Inactive - guarded operations are available', 'tag-steward' ) : esc_html__( 'Active - Apply endpoints are temporarily stopped', 'tag-steward' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Post Tag access', 'tag-steward' ); ?></th><td><?php echo current_user_can( 'edit_posts' ) ? esc_html__( 'Available', 'tag-steward' ) : esc_html__( 'Unavailable', 'tag-steward' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Product Tag access', 'tag-steward' ); ?></th><td><?php echo current_user_can( 'edit_products' ) ? esc_html__( 'Available', 'tag-steward' ) : esc_html__( 'Unavailable', 'tag-steward' ); ?></td></tr>
					</tbody></table>
					<h3><?php esc_html_e( 'Safety reminder', 'tag-steward' ); ?></h3>
					<p><?php esc_html_e( 'Review the complete proposed state and run a fresh preflight before preparing an operation. If drift is detected, stop and build a new preview.', 'tag-steward' ); ?></p>
				</section>
			</div>
		</div>
		<?php
	}
}
