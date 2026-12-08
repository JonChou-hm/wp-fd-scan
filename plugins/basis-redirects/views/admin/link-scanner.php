<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Admin Link Scanner page.
 *
 * @package BasisRedirects
 */


use BasisRedirects\Model\LinkScanRepository;

$repo      = new LinkScanRepository();
$scan      = $repo->get_latest_scan();
$active_id = isset( $_GET['scan'] ) ? absint( wp_unslash( $_GET['scan'] ) ) : ( $scan['id'] ?? 0 );
if ( $active_id && ( ! $scan || (int) $scan['id'] !== $active_id ) ) {
	// fetch again
	$scan = $repo->get_latest_scan();
}
$filters_nonce_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'basis_link_scanner_filters' );
$per_page         = ( $filters_nonce_ok && isset( $_GET['per_page'] ) ) ? max( 1, absint( wp_unslash( $_GET['per_page'] ) ) ) : 20;
$paged            = ( $filters_nonce_ok && isset( $_GET['paged'] ) ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
$filters          = array(
	'status_code'  => ( $filters_nonce_ok && isset( $_GET['status_code'] ) ) ? absint( wp_unslash( $_GET['status_code'] ) ) : 0,
	'status_range' => ( $filters_nonce_ok && isset( $_GET['status_range'] ) ) ? sanitize_text_field( wp_unslash( $_GET['status_range'] ) ) : '',
	'q'            => ( $filters_nonce_ok && isset( $_GET['q'] ) ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '',
);
$total            = $active_id ? $repo->count_broken_links_filtered( $active_id, $filters ) : 0;
$broken           = $active_id ? $repo->get_broken_links_filtered( $active_id, $filters, $per_page, $paged ) : array();
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Link Scanner', 'basis-redirects' ); ?></h1>

	<div class="basisr-card">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="basisr-form">
			<?php wp_nonce_field( 'basis_link_scanner' ); ?>
			<input type="hidden" name="action" value="basis_link_scanner_start" />
			<p class="basisr-card__subtitle"><?php echo esc_html__( 'Start a new scan to find potentially broken links. Seeds with the homepage; you can enqueue more URLs below.', 'basis-redirects' ); ?></p>
			<p>
				<label><input type="checkbox" name="respect_robots" value="1" checked> <?php echo esc_html__( 'Respect robots.txt', 'basis-redirects' ); ?></label><br>
				<label><input type="checkbox" name="include_sitemap" value="1" checked> <?php echo esc_html__( 'Seed with /sitemap.xml', 'basis-redirects' ); ?></label><br>
				<label><?php echo esc_html__( 'Scope Paths (comma-separated)', 'basis-redirects' ); ?><br>
				<input type="text" name="scope_paths" class="regular-text" placeholder="/blog,/docs" />
				</label>
			</p>
			<div class="basisr-toolbar"><span></span><div><button class="button button-primary"><?php echo esc_html__( 'Start New Scan', 'basis-redirects' ); ?></button></div></div>
		</form>
	</div>

	<?php if ( $scan ) : ?>
	<div class="basisr-card">
		<h2 class="basisr-card__title"><?php echo esc_html__( 'Latest Scan', 'basis-redirects' ); ?></h2>
		<p>
			<?php echo esc_html__( 'Status', 'basis-redirects' ); ?>: <strong><?php echo esc_html( $scan['status'] ); ?></strong>
			&nbsp; | &nbsp; <?php echo esc_html__( 'Processed', 'basis-redirects' ); ?>: <strong><?php echo (int) $scan['processed']; ?></strong> / <strong><?php echo (int) $scan['total']; ?></strong>
			&nbsp; | &nbsp; <?php echo esc_html__( 'Broken found', 'basis-redirects' ); ?>: <strong><?php echo (int) $scan['found_broken']; ?></strong>
		</p>
		<p>
			<?php echo esc_html__( 'Scope Host', 'basis-redirects' ); ?>: <code><?php echo esc_html( $scan['scope_host'] ?? '' ); ?></code>
			&nbsp; | &nbsp; <?php echo esc_html__( 'Scope Paths', 'basis-redirects' ); ?>: <code><?php echo esc_html( $scan['scope_paths'] ?? '' ); ?></code>
			&nbsp; | &nbsp; <?php echo esc_html__( 'Respect robots.txt', 'basis-redirects' ); ?>: <strong><?php echo ! empty( $scan['respect_robots'] ) ? esc_html__( 'Yes', 'basis-redirects' ) : esc_html__( 'No', 'basis-redirects' ); ?></strong>
			&nbsp; | &nbsp; <?php echo esc_html__( 'Seeded sitemap', 'basis-redirects' ); ?>: <strong><?php echo ! empty( $scan['include_sitemap'] ) ? esc_html__( 'Yes', 'basis-redirects' ) : esc_html__( 'No', 'basis-redirects' ); ?></strong>
		</p>
	</div>


	<div class="basisr-card">
		<h3 class="basisr-card__title"><?php echo esc_html__( 'Enqueue URLs', 'basis-redirects' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="basisr-form">
			<?php wp_nonce_field( 'basis_link_scanner' ); ?>
			<input type="hidden" name="action" value="basis_link_scanner_enqueue" />
			<input type="hidden" name="scan_id" value="<?php echo esc_attr( (string) $scan['id'] ); ?>" />
			<textarea name="urls" rows="5" class="large-text" placeholder="https://example.com/page-1
https://example.com/page-2"></textarea>
			<div class="basisr-toolbar"><span></span><div><button class="button"><?php echo esc_html__( 'Add to Scan Queue', 'basis-redirects' ); ?></button></div></div>
		</form>
	</div>
	<div class="basisr-card">
		<form method="get" class="basisr-form basis-filters">
			<input type="hidden" name="page" value="basis-redirects-link-scanner" />
			<?php wp_nonce_field( 'basis_link_scanner_filters' ); ?>
			<label><?php echo esc_html__( 'Status', 'basis-redirects' ); ?>
			<select name="status_code">
				<option value="">--</option>
				<?php foreach ( array( 400, 401, 403, 404, 410, 500, 503 ) as $sc ) : ?>
				<option value="<?php echo esc_attr( (string) $sc ); ?>" <?php selected( (int) $filters['status_code'], $sc ); ?>><?php echo esc_html( (string) $sc ); ?></option>
				<?php endforeach; ?>
			</select>
			</label>
			&nbsp;
			<label><?php echo esc_html__( 'Range', 'basis-redirects' ); ?>
			<select name="status_range">
				<option value="">--</option>
				<option value="4xx" <?php selected( (string) $filters['status_range'], '4xx' ); ?>>4xx</option>
				<option value="5xx" <?php selected( (string) $filters['status_range'], '5xx' ); ?>>5xx</option>
			</select>
			</label>
			&nbsp;
			<label><?php echo esc_html__( 'Search', 'basis-redirects' ); ?> <input type="search" name="q" value="<?php echo esc_attr( (string) $filters['q'] ); ?>" /></label>
			&nbsp;
			<label><?php echo esc_html__( 'Per page', 'basis-redirects' ); ?> <input type="number" name="per_page" min="1" max="200" value="<?php echo esc_attr( (string) $per_page ); ?>" /></label>
			&nbsp;
			<button class="button"><?php echo esc_html__( 'Filter', 'basis-redirects' ); ?></button>
		</form>
	</div>


	<div class="basisr-card basisr-table-wrap">
		<h2 class="basisr-card__title"><?php echo esc_html__( 'Broken Links (latest scan)', 'basis-redirects' ); ?></h2>
		<table class="widefat fixed striped">

			<?php
			// Pagination controls
			$total_pages = max( 1, (int) ceil( $total / $per_page ) );
			if ( $total_pages > 1 ) {
				$base_args = array(
					'page'        => 'basis-redirects-link-scanner',
					'status_code' => $filters['status_code'] ?: '',
					'q'           => $filters['q'] ?: '',
					'per_page'    => $per_page,
				);
				echo '<div class="tablenav"><div class="tablenav-pages">';
				$prev_args = $base_args + array( 'paged' => max( 1, $paged - 1 ) );
				$next_args = $base_args + array( 'paged' => min( $total_pages, $paged + 1 ) );
				if ( $paged > 1 ) {
					echo '<a class="button" href="' . esc_url( add_query_arg( $prev_args, admin_url( 'admin.php' ) ) ) . '">&laquo; ' . esc_html__( 'Previous', 'basis-redirects' ) . '</a> ';
				}
				/* translators: 1: current page number, 2: total number of pages */
				echo '<span class="paging-input">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'basis-redirects' ), $paged, $total_pages ) ) . '</span> ';
				if ( $paged < $total_pages ) {
					echo '<a class="button" href="' . esc_url( add_query_arg( $next_args, admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Next', 'basis-redirects' ) . ' &raquo;</a>';
				}
				echo '</div></div>';
			}
			?>

			<thead>
			<tr>
				<th><?php echo esc_html__( 'URL', 'basis-redirects' ); ?></th>
				<th><?php echo esc_html__( 'Status', 'basis-redirects' ); ?></th>
				<th><?php echo esc_html__( 'Last Checked', 'basis-redirects' ); ?></th>
				<th><?php echo esc_html__( 'Actions', 'basis-redirects' ); ?></th>
			</tr>
			</thead>
			<tbody>
			<?php if ( empty( $broken ) ) : ?>
				<tr><td colspan="4"><?php echo esc_html__( 'No broken links found yet.', 'basis-redirects' ); ?></td></tr>
				<?php
			else :
				foreach ( $broken as $b ) :
					?>
				<tr>
				<td><a href="<?php echo esc_url( $b['url'] ); ?>" target="_blank" rel="noreferrer noopener"><?php echo esc_html( $b['url'] ); ?></a></td>
				<td><?php echo (int) $b['status_code']; ?></td>
				<td><?php echo esc_html( $b['last_checked'] ); ?></td>
				<td>
								<?php
								$src  = wp_parse_url( $b['url'], PHP_URL_PATH ) ?: '/';
								$edit = add_query_arg(
									array(
										'page'           => 'basis-redirects',
										'action'         => 'edit',
										'prefill_source' => $src,
									),
									admin_url( 'admin.php' )
								);
								?>
					<a class="button button-small" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html__( 'Create Redirect', 'basis-redirects' ); ?></a>
				</td>
				</tr>
					<?php
			endforeach;
	endif;
			?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</div>

