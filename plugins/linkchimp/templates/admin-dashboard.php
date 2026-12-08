<?php
/**
 * Admin Dashboard View
 *
 * @package LinkChimp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$keywords_list = LinkChimp_DB::get_all_keywords();
$total_count   = LinkChimp_DB::get_total_keywords_count();
?>

<div class="wrap linkchimp-wrap">
	<div class="linkchimp-header">
		<h1><?php echo esc_html__( 'LinkChimp Dashboard', 'linkchimp' ); ?></h1>
		<p class="description"><?php echo esc_html__( 'Automate your internal links effortlessly and boost your site SEO.', 'linkchimp' ); ?></p>
	</div>

	<?php if ( isset( $_GET['message'] ) && 'added' === $_GET['message'] ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Keyword added successfully!', 'linkchimp' ); ?></p></div>
	<?php endif; ?>

	<?php if ( isset( $_GET['message'] ) && 'deleted' === $_GET['message'] ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Keyword deleted successfully!', 'linkchimp' ); ?></p></div>
	<?php endif; ?>

	<!-- Stats Grid -->
	<div class="linkchimp-stats-grid">
		<div class="linkchimp-card">
			<h3><?php echo esc_html__( 'Total Keywords', 'linkchimp' ); ?></h3>
			<p class="linkchimp-stat-number"><?php echo esc_html( $total_count ); ?></p>
		</div>
		<div class="linkchimp-card">
			<h3><?php echo esc_html__( 'Status', 'linkchimp' ); ?></h3>
			<p class="linkchimp-stat-badge active"><?php echo esc_html__( 'Active', 'linkchimp' ); ?></p>
		</div>
	</div>

	<div class="linkchimp-grid-container" style="display: flex; gap: 20px;">
		<!-- Add New Keyword Form -->
		<div class="linkchimp-card" style="flex: 1;">
			<h2><?php echo esc_html__( 'Add New Keyword Rule', 'linkchimp' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'linkchimp_add_keyword_action', 'linkchimp_add_keyword_nonce' ); ?>
				
				<p>
					<label for="keyword"><strong><?php echo esc_html__( 'Keyword:', 'linkchimp' ); ?></strong></label><br>
					<input type="text" id="keyword" name="keyword" class="widefat" placeholder="<?php esc_attr_e( 'e.g. SEO Guide', 'linkchimp' ); ?>" required />
				</p>

				<p>
					<label for="target_url"><strong><?php echo esc_html__( 'Target URL:', 'linkchimp' ); ?></strong></label><br>
					<input type="url" id="target_url" name="target_url" class="widefat" placeholder="https://yourdomain.com/seo-guide/" required />
				</p>

				<p>
					<label for="rel_type"><strong><?php echo esc_html__( 'Rel Attribute:', 'linkchimp' ); ?></strong></label><br>
					<select name="rel_type" id="rel_type" class="widefat">
						<option value="dofollow"><?php echo esc_html__( 'dofollow', 'linkchimp' ); ?></option>
						<option value="nofollow"><?php echo esc_html__( 'nofollow', 'linkchimp' ); ?></option>
					</select>
				</p>

				<p>
					<label>
						<input type="checkbox" name="open_new_tab" value="1" checked />
						<?php echo esc_html__( 'Open link in new tab (target="_blank")', 'linkchimp' ); ?>
					</label>
				</p>

				<p>
					<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Add Keyword', 'linkchimp' ); ?>" />
				</p>
			</form>
		</div>

		<!-- Keywords Table -->
		<div class="linkchimp-card" style="flex: 2;">
			<h2><?php echo esc_html__( 'Active Keywords', 'linkchimp' ); ?></h2>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Keyword', 'linkchimp' ); ?></th>
						<th><?php echo esc_html__( 'Target URL', 'linkchimp' ); ?></th>
						<th><?php echo esc_html__( 'Rel', 'linkchimp' ); ?></th>
						<th><?php echo esc_html__( 'Action', 'linkchimp' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! empty( $keywords_list ) ) : ?>
						<?php foreach ( $keywords_list as $row ) : ?>
							<?php 
							$delete_url = wp_nonce_url(
								admin_url( 'admin.php?page=linkchimp&action=delete&id=' . absint( $row['id'] ) ),
								'linkchimp_delete_keyword_' . absint( $row['id'] )
							);
							?>
							<tr>
								<td><strong><?php echo esc_html( $row['keyword'] ); ?></strong></td>
								<td><a href="<?php echo esc_url( $row['target_url'] ); ?>" target="_blank"><?php echo esc_html( $row['target_url'] ); ?></a></td>
								<td><code><?php echo esc_html( $row['rel_type'] ); ?></code></td>
								<td>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small button-link-delete" onclick="return confirm('<?php esc_attr_e( 'Are you sure?', 'linkchimp' ); ?>');">
										<?php echo esc_html__( 'Delete', 'linkchimp' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="4"><?php echo esc_html__( 'No keywords added yet.', 'linkchimp' ); ?></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>