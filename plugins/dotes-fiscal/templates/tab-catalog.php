<?php
/**
 * Products tab: summary of the catalog, "Apply to a category", the NCM search
 * and the tax classification (IBS/CBS) search.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotes_fiscal_summary = Dotes_Fiscal_Catalog::summary();

Dotes_Fiscal_Admin_Page::open_section( __( 'Catalog', 'dotes-fiscal' ), 'dashicons-products' );
?>
<div class="dotes-fiscal-section__body">
	<div class="dotes-fiscal-stats">
		<div><strong><?php echo esc_html( number_format_i18n( $dotes_fiscal_summary['total'] ) ); ?></strong><span><?php esc_html_e( 'physical products', 'dotes-fiscal' ); ?></span></div>
		<div class="is-ok"><strong><?php echo esc_html( number_format_i18n( $dotes_fiscal_summary['ok'] ) ); ?></strong><span><?php esc_html_e( 'complete', 'dotes-fiscal' ); ?></span></div>
		<div class="<?php echo $dotes_fiscal_summary['incomplete'] ? 'is-bad' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $dotes_fiscal_summary['incomplete'] ) ); ?></strong><span><?php esc_html_e( 'missing fiscal data', 'dotes-fiscal' ); ?></span></div>
	</div>
	<p>
		<a class="button" href="<?php echo esc_url( Dotes_Fiscal_Catalog::incomplete_url() ); ?>"><?php esc_html_e( 'See the products missing fiscal data', 'dotes-fiscal' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'All products', 'dotes-fiscal' ); ?></a>
	</p>
	<p class="description"><?php esc_html_e( 'Edit one product in its "Fiscal" tab (variations have their own fields, and empty ones use the values of the product). To change many at once, select them in the products list and choose Bulk actions > Edit, or use the tool below for a whole category. A variable product counts as complete when the product itself has NCM and origin.', 'dotes-fiscal' ); ?></p>
</div>
<?php
Dotes_Fiscal_Admin_Page::close_section();

Dotes_Fiscal_Admin_Page::open_section( __( 'Apply to a category', 'dotes-fiscal' ), 'dashicons-category', __( 'Sets the fields below on every product of a category (and its subcategories). Empty fields are not changed.', 'dotes-fiscal' ), 'dotes-fiscal-category-tool' );
?>
<form class="dotes-fiscal-section__body" id="dotes-fiscal-category-form">
	<p>
		<label for="dotes-fiscal-category"><strong><?php esc_html_e( 'Category', 'dotes-fiscal' ); ?></strong></label><br>
		<?php
		wp_dropdown_categories(
			array(
				'taxonomy'          => 'product_cat',
				'name'              => 'term',
				'id'                => 'dotes-fiscal-category',
				'hierarchical'      => true,
				'hide_empty'        => false,
				'show_count'        => true,
				'show_option_none'  => __( '— Choose a category —', 'dotes-fiscal' ),
				'option_none_value' => '0',
			)
		);
		?>
		<span class="dotes-fiscal-category-count" aria-live="polite"></span>
	</p>
	<div class="dotes-fiscal-grid">
		<?php foreach ( Dotes_Fiscal_Fields::definitions() as $dotes_fiscal_key => $dotes_fiscal_field ) : ?>
			<p>
				<label for="dotes-fiscal-cat-<?php echo esc_attr( $dotes_fiscal_key ); ?>"><strong><?php echo esc_html( $dotes_fiscal_field['label'] ); ?></strong></label><br>
				<?php if ( 'text' === $dotes_fiscal_field['type'] ) : ?>
					<input type="text" id="dotes-fiscal-cat-<?php echo esc_attr( $dotes_fiscal_key ); ?>" name="fields[<?php echo esc_attr( $dotes_fiscal_key ); ?>]" placeholder="<?php esc_attr_e( '— No change —', 'dotes-fiscal' ); ?>">
				<?php else : ?>
					<?php
					$dotes_fiscal_options = 'checkbox' === $dotes_fiscal_field['type'] ? array(
						'yes' => __( 'Yes', 'dotes-fiscal' ),
						'no'  => __( 'No', 'dotes-fiscal' ),
					) : Dotes_Fiscal_Fields::options( $dotes_fiscal_key );
					?>
					<select id="dotes-fiscal-cat-<?php echo esc_attr( $dotes_fiscal_key ); ?>" name="fields[<?php echo esc_attr( $dotes_fiscal_key ); ?>]">
						<option value=""><?php esc_html_e( '— No change —', 'dotes-fiscal' ); ?></option>
						<?php foreach ( $dotes_fiscal_options as $dotes_fiscal_value => $dotes_fiscal_label ) : ?>
							<option value="<?php echo esc_attr( $dotes_fiscal_value ); ?>"><?php echo esc_html( $dotes_fiscal_label ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<small><?php echo esc_html( $dotes_fiscal_field['help'] ); ?></small>
			</p>
		<?php endforeach; ?>
	</div>
	<p>
		<label><input type="checkbox" name="only_empty" value="1" checked> <?php esc_html_e( 'Only fill fields that are empty (keep values already set on each product)', 'dotes-fiscal' ); ?></label>
	</p>
	<p>
		<button type="submit" class="button button-primary" disabled><?php esc_html_e( 'Apply to the category', 'dotes-fiscal' ); ?></button>
		<span class="dotes-fiscal-progress" aria-live="polite"></span>
	</p>
</form>
<?php
Dotes_Fiscal_Admin_Page::close_section();

Dotes_Fiscal_Admin_Page::open_section( __( 'Find an NCM', 'dotes-fiscal' ), 'dashicons-search', '', 'dotes-fiscal-ncm-search' );
?>
<div class="dotes-fiscal-section__body">
	<p>
		<label class="screen-reader-text" for="dotes-fiscal-ncm-query"><?php esc_html_e( 'Code or description', 'dotes-fiscal' ); ?></label>
		<input type="search" class="regular-text" id="dotes-fiscal-ncm-query" placeholder="<?php esc_attr_e( 'Code or words, for example 9405 or abajur', 'dotes-fiscal' ); ?>">
		<button type="button" class="button" id="dotes-fiscal-ncm-button"><?php esc_html_e( 'Search', 'dotes-fiscal' ); ?></button>
	</p>
	<table class="widefat striped dotes-fiscal-ncm-results" hidden>
		<thead><tr><th><?php esc_html_e( 'NCM', 'dotes-fiscal' ); ?></th><th><?php esc_html_e( 'Description', 'dotes-fiscal' ); ?></th></tr></thead>
		<tbody></tbody>
	</table>
	<p class="description">
		<?php
		if ( Dotes_Fiscal_Ncm::available() ) {
			/* translators: 1: number of codes, 2: version of the table. */
			echo esc_html( sprintf( __( 'Official NCM table of Siscomex embedded in the plugin: %1$s codes, %2$s. Your accountant has the final word on the code of each product.', 'dotes-fiscal' ), number_format_i18n( Dotes_Fiscal_Ncm::count() ), Dotes_Fiscal_Ncm::version() ) );
		} else {
			esc_html_e( 'The NCM table is not available: only the format (8 digits) is checked.', 'dotes-fiscal' );
		}
		?>
	</p>
</div>
<?php
Dotes_Fiscal_Admin_Page::close_section();

Dotes_Fiscal_Admin_Page::open_section( __( 'Find a tax classification (IBS/CBS)', 'dotes-fiscal' ), 'dashicons-search', __( 'Tax reform (LC 214/2025): the cClassTrib tells how the IBS and the CBS apply to the product. It is not required on the NF-e yet.', 'dotes-fiscal' ), 'dotes-fiscal-cclasstrib-search' );
?>
<div class="dotes-fiscal-section__body">
	<p>
		<label class="screen-reader-text" for="dotes-fiscal-cclasstrib-query"><?php esc_html_e( 'Code or description', 'dotes-fiscal' ); ?></label>
		<input type="search" class="regular-text" id="dotes-fiscal-cclasstrib-query" placeholder="<?php esc_attr_e( 'Code or words, for example 000001 or alimentação', 'dotes-fiscal' ); ?>">
		<button type="button" class="button" id="dotes-fiscal-cclasstrib-button"><?php esc_html_e( 'Search', 'dotes-fiscal' ); ?></button>
	</p>
	<table class="widefat striped dotes-fiscal-cclasstrib-results" hidden>
		<thead><tr><th><?php esc_html_e( 'cClassTrib', 'dotes-fiscal' ); ?></th><th><?php esc_html_e( 'Description', 'dotes-fiscal' ); ?></th></tr></thead>
		<tbody></tbody>
	</table>
	<p class="description">
		<?php
		if ( Dotes_Fiscal_Cclasstrib::available() ) {
			/* translators: 1: number of classifications, 2: version of the table. */
			echo esc_html( sprintf( __( 'Official IBS/CBS classification table of the Receita Federal embedded in the plugin: %1$s classifications, version %2$s. Only classifications for goods are listed. Your accountant has the final word on the classification of each product.', 'dotes-fiscal' ), number_format_i18n( Dotes_Fiscal_Cclasstrib::count() ), Dotes_Fiscal_Cclasstrib::version() ) );
		} else {
			esc_html_e( 'The classification table is not available: only the format (6 digits) is checked.', 'dotes-fiscal' );
		}
		?>
	</p>
</div>
<?php
Dotes_Fiscal_Admin_Page::close_section();
