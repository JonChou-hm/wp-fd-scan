<?php
/**
 * Sitemap admin page.
 *
 * @package AgenizedChatWidget
 */

namespace AgenizedChatWidget\AdminPages;

use AgenizedChatWidget\AgenizedApi;
use AgenizedChatWidget\OAuth;

if (!defined('ABSPATH')) {
	exit;
}

final class SourcesSitemapPage {
	public static function render(): void {
		if (!current_user_can('manage_options')) {
			return;
		}

		if (!OAuth::is_connected()) {
			?>
			<div class="wrap">
				<h1><?php esc_html_e('Agenized - Sitemap', 'agenized-for-woocommerce'); ?></h1>
				<p><?php esc_html_e('Please connect via OAuth first.', 'agenized-for-woocommerce'); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=agenized-connection')); ?>"><?php esc_html_e('Go to Connection', 'agenized-for-woocommerce'); ?></a></p>
			</div>
			<?php
			return;
		}

		$notice = null;

		$agents_res = AgenizedApi::list_agents();
		$agents = $agents_res['ok'] ? ($agents_res['agents'] ?? []) : [];

		$selected_agent_id = isset($_GET['agent_id']) ? sanitize_text_field(wp_unslash($_GET['agent_id'])) : '';

		// Handle actions
		if (isset($_POST['agenized_action'])) {
			check_admin_referer('agenized_admin_actions');
			$action = sanitize_text_field(wp_unslash($_POST['agenized_action']));

			if ($action === 'add_sitemaps_to_agent') {
				$agent_id = isset($_POST['agent_id']) ? sanitize_text_field(wp_unslash($_POST['agent_id'])) : '';
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized per element in loop below.
				$raw_urls = isset($_POST['sitemap_urls']) ? (array) wp_unslash($_POST['sitemap_urls']) : [];
				$urls = [];
				foreach ($raw_urls as $u) {
					$u = esc_url_raw(trim((string) $u));
					if ($u !== '') {
						$urls[] = $u;
					}
				}
				$manual_url = isset($_POST['manual_sitemap_url']) ? trim(sanitize_text_field(wp_unslash($_POST['manual_sitemap_url']))) : '';
				
				// Add manual URL if provided
				if ($manual_url !== '') {
					// If it's a relative URL, make it absolute
					if (strpos($manual_url, 'http') !== 0) {
						$manual_url = home_url($manual_url);
					}
					$urls[] = $manual_url;
				}
				
				if ($agent_id === '' || count($urls) === 0) {
					$notice = ['type' => 'error', 'text' => __('Select an agent and provide at least one sitemap URL (check boxes or enter manually).', 'agenized-for-woocommerce')];
				} else {
					$ok = 0;
					$fail = 0;
					foreach ($urls as $u) {
						$res = AgenizedApi::create_agent_web_source($agent_id, [
							'url' => $u,
							'type' => 'sitemap',
						]);
						if ($res['ok']) {
							$ok++;
						} else {
							$fail++;
						}
					}
					if ($fail === 0) {
						/* translators: %1$d is the number of sitemap sources added. */
						$notice = ['type' => 'success', 'text' => sprintf(__('Added %1$d sitemap source(s) to the agent.', 'agenized-for-woocommerce'), $ok)];
					} else {
						/* translators: %1$d is number of sources added, %2$d is number of failed sources. */
						$notice = ['type' => 'warning', 'text' => sprintf(__('Added %1$d source(s), %2$d failed. Check that the sitemap URLs are reachable by the Merchant API worker.', 'agenized-for-woocommerce'), $ok, $fail)];
					}
					$selected_agent_id = $agent_id;
				}
			}

			if ($action === 'delete_web_source') {
				$agent_id = isset($_POST['agent_id']) ? sanitize_text_field(wp_unslash($_POST['agent_id'])) : '';
				$web_source_id = isset($_POST['web_source_id']) ? sanitize_text_field(wp_unslash($_POST['web_source_id'])) : '';
				$res = AgenizedApi::delete_agent_web_source($agent_id, $web_source_id);
				$notice = $res['ok']
					? ['type' => 'success', 'text' => __('Web source deleted.', 'agenized-for-woocommerce')]
					: ['type' => 'error', 'text' => __('Delete failed:', 'agenized-for-woocommerce') . ' ' . ($res['message'] ?? '')];
				$selected_agent_id = $agent_id;
			}

			if ($action === 'refresh_web_source') {
				$agent_id = isset($_POST['agent_id']) ? sanitize_text_field(wp_unslash($_POST['agent_id'])) : '';
				$web_source_id = isset($_POST['web_source_id']) ? sanitize_text_field(wp_unslash($_POST['web_source_id'])) : '';
				$res = AgenizedApi::refresh_agent_web_source($agent_id, $web_source_id);
				$notice = $res['ok']
					? ['type' => 'success', 'text' => __('Refresh queued.', 'agenized-for-woocommerce')]
					: ['type' => 'error', 'text' => __('Refresh failed:', 'agenized-for-woocommerce') . ' ' . ($res['message'] ?? '')];
				$selected_agent_id = $agent_id;
			}
		}

		$sitemap_data = self::discover_sitemaps();
		$main_sitemap = $sitemap_data['main'] ?? '';
		$subsitemaps = $sitemap_data['subsitemaps'] ?? [];

		$sources_res = ($selected_agent_id !== '') ? AgenizedApi::list_agent_web_sources($selected_agent_id) : ['ok' => true, 'sources' => []];
		$sources = $sources_res['ok'] ? ($sources_res['sources'] ?? []) : [];

		?>
		<div class="wrap">
			<h1><?php esc_html_e('Agenized - Sitemap', 'agenized-for-woocommerce'); ?></h1>

			<?php if ($notice): ?>
				<div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
					<p><?php echo esc_html($notice['text']); ?></p>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e('Select agent', 'agenized-for-woocommerce'); ?></h2>
			<form method="get">
				<input type="hidden" name="page" value="agenized-sources-sitemap" />
				<select name="agent_id">
					<option value=""><?php esc_html_e('- Select -', 'agenized-for-woocommerce'); ?></option>
					<?php foreach ($agents as $a): ?>
						<?php
						$a_id = is_array($a) && isset($a['id']) ? (string) $a['id'] : '';
						$a_name = is_array($a) && isset($a['name']) ? (string) $a['name'] : $a_id;
						?>
						<option value="<?php echo esc_attr($a_id); ?>" <?php selected($selected_agent_id, $a_id); ?>>
							<?php echo esc_html($a_name); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<?php submit_button(__('Load', 'agenized-for-woocommerce'), 'secondary', 'submit', false); ?>
			</form>

			<hr />

			<h2><?php esc_html_e('Add sitemap sections to agent', 'agenized-for-woocommerce'); ?></h2>
			<?php if ($selected_agent_id === ''): ?>
				<p class="description"><?php esc_html_e('Select an agent first.', 'agenized-for-woocommerce'); ?></p>
			<?php else: ?>
				<form method="post">
					<?php wp_nonce_field('agenized_admin_actions'); ?>
					<input type="hidden" name="agenized_action" value="add_sitemaps_to_agent" />
					<input type="hidden" name="agent_id" value="<?php echo esc_attr($selected_agent_id); ?>" />
					<?php if ($main_sitemap === '' && count($subsitemaps) === 0): ?>
						<div class="notice notice-info">
							<p><strong><?php esc_html_e('No sitemap URLs found automatically.', 'agenized-for-woocommerce'); ?></strong></p>
							<p><?php esc_html_e('WordPress sitemaps may be disabled, or you may need to enter sitemap URLs manually below.', 'agenized-for-woocommerce'); ?></p>
							<?php if (function_exists('wp_sitemaps_get_server')): ?>
								<p><?php esc_html_e('WordPress sitemaps appear to be available. Try accessing:', 'agenized-for-woocommerce'); ?> <a href="<?php echo esc_url(home_url('/wp-sitemap.xml')); ?>" target="_blank"><?php echo esc_html(home_url('/wp-sitemap.xml')); ?></a></p>
							<?php else: ?>
								<p><?php esc_html_e('WordPress sitemaps (WP 5.5+) may not be enabled. You can manually enter sitemap URLs below.', 'agenized-for-woocommerce'); ?></p>
							<?php endif; ?>
						</div>
						<p><strong><?php esc_html_e('Or enter sitemap URLs manually:', 'agenized-for-woocommerce'); ?></strong></p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="manual_sitemap_url"><?php esc_html_e('Sitemap URL', 'agenized-for-woocommerce'); ?></label></th>
								<td>
									<input id="manual_sitemap_url" name="manual_sitemap_url" type="url" class="regular-text" placeholder="https://example.com/wp-sitemap.xml" />
									<p class="description"><?php esc_html_e('Enter a sitemap URL (e.g.,', 'agenized-for-woocommerce'); ?> <code>/wp-sitemap.xml</code> <?php esc_html_e('or', 'agenized-for-woocommerce'); ?> <code>/sitemap.xml</code>)</p>
								</td>
							</tr>
						</table>
						<?php submit_button(__('Add sitemap', 'agenized-for-woocommerce'), 'primary'); ?>
					<?php else: ?>
						<?php if ($main_sitemap !== ''): ?>
							<p class="description"><?php esc_html_e('Found main sitemap:', 'agenized-for-woocommerce'); ?> <a href="<?php echo esc_url($main_sitemap); ?>" target="_blank"><code><?php echo esc_html($main_sitemap); ?></code></a></p>
						<?php endif; ?>
						
						<?php if (count($subsitemaps) > 0): ?>
							<p class="description"><strong><?php esc_html_e('Select which subsitemaps to add to this agent:', 'agenized-for-woocommerce'); ?></strong></p>
							<fieldset style="max-height: 400px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #f9f9f9;">
								<?php foreach ($subsitemaps as $u): ?>
									<?php
									$label = self::get_sitemap_label($u);
									?>
									<label style="display:block; margin: 6px 0; padding: 6px; border-bottom: 1px solid #eee;">
										<input type="checkbox" name="sitemap_urls[]" value="<?php echo esc_attr($u); ?>" style="margin-right: 8px;" />
										<strong><?php echo esc_html($label); ?></strong>
										<br />
										<code style="font-size: 11px; color: #666; margin-left: 24px;"><?php echo esc_html($u); ?></code>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description" style="margin-top: 8px;">
								<button type="button" class="button button-small" onclick="document.querySelectorAll('input[name=\'sitemap_urls[]\']').forEach(cb => cb.checked = true);"><?php esc_html_e('Select all', 'agenized-for-woocommerce'); ?></button>
								<button type="button" class="button button-small" onclick="document.querySelectorAll('input[name=\'sitemap_urls[]\']').forEach(cb => cb.checked = false);"><?php esc_html_e('Deselect all', 'agenized-for-woocommerce'); ?></button>
							</p>
						<?php else: ?>
							<p class="description"><?php esc_html_e('No subsitemaps found in the main sitemap index. You can add the main sitemap or enter a custom URL below.', 'agenized-for-woocommerce'); ?></p>
						<?php endif; ?>
						
						<p style="margin-top: 20px;"><strong><?php esc_html_e('Or enter a custom sitemap URL:', 'agenized-for-woocommerce'); ?></strong></p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="manual_sitemap_url"><?php esc_html_e('Custom sitemap URL', 'agenized-for-woocommerce'); ?></label></th>
								<td>
									<input id="manual_sitemap_url" name="manual_sitemap_url" type="url" class="regular-text" placeholder="https://example.com/custom-sitemap.xml" />
									<p class="description"><?php esc_html_e('You can also add the main sitemap index or any other sitemap URL manually.', 'agenized-for-woocommerce'); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button(__('Add selected sitemaps', 'agenized-for-woocommerce'), 'primary'); ?>
					<?php endif; ?>
				</form>

				<hr />

				<h2><?php esc_html_e('Existing web sources for this agent', 'agenized-for-woocommerce'); ?></h2>
				<?php if (!$sources_res['ok']): ?>
					<p class="description"><?php esc_html_e('Failed to load sources:', 'agenized-for-woocommerce'); ?> <?php echo esc_html($sources_res['message'] ?? ''); ?></p>
				<?php elseif (count($sources) === 0): ?>
					<p class="description"><?php esc_html_e('No sources configured yet.', 'agenized-for-woocommerce'); ?></p>
				<?php else: ?>
					<table class="widefat striped" style="max-width: 1100px;">
						<thead><tr><th><?php esc_html_e('URL', 'agenized-for-woocommerce'); ?></th><th><?php esc_html_e('Type', 'agenized-for-woocommerce'); ?></th><th><?php esc_html_e('Status', 'agenized-for-woocommerce'); ?></th><th><?php esc_html_e('Actions', 'agenized-for-woocommerce'); ?></th></tr></thead>
						<tbody>
						<?php foreach ($sources as $s): ?>
							<?php
							$s_id = is_array($s) && isset($s['id']) ? (string) $s['id'] : '';
							$s_url = is_array($s) && isset($s['url']) ? (string) $s['url'] : '';
							$s_type = is_array($s) && isset($s['type']) ? (string) $s['type'] : '';
							$s_status = is_array($s) && isset($s['status']) ? (string) $s['status'] : '';
							?>
							<tr>
								<td><?php echo $s_url ? '<code>' . esc_html($s_url) . '</code>' : ''; ?></td>
								<td><?php echo esc_html($s_type); ?></td>
								<td><?php echo esc_html($s_status); ?></td>
								<td>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field('agenized_admin_actions'); ?>
										<input type="hidden" name="agenized_action" value="refresh_web_source" />
										<input type="hidden" name="agent_id" value="<?php echo esc_attr($selected_agent_id); ?>" />
										<input type="hidden" name="web_source_id" value="<?php echo esc_attr($s_id); ?>" />
										<?php submit_button(__('Refresh', 'agenized-for-woocommerce'), 'secondary', 'submit', false); ?>
									</form>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field('agenized_admin_actions'); ?>
										<input type="hidden" name="agenized_action" value="delete_web_source" />
										<input type="hidden" name="agent_id" value="<?php echo esc_attr($selected_agent_id); ?>" />
										<input type="hidden" name="web_source_id" value="<?php echo esc_attr($s_id); ?>" />
										<?php submit_button(__('Delete', 'agenized-for-woocommerce'), 'delete', 'submit', false); ?>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Discover sitemaps and return main index + subsitemaps.
	 *
	 * @return array{main: string, subsitemaps: array<int, string>}
	 */
	private static function discover_sitemaps(): array {
		$candidates = [
			home_url('/wp-sitemap.xml'),
			home_url('/sitemap.xml'),
		];

		$main_sitemap = '';
		$subsitemaps = [];
		
		// Try each candidate sitemap URL
		foreach ($candidates as $candidate) {
			$locs = self::fetch_sitemap_locs($candidate);
			if (count($locs) > 0) {
				// Found a valid sitemap index with subsitemaps
				if ($main_sitemap === '') {
					$main_sitemap = $candidate;
				}
				foreach ($locs as $loc) {
					$loc = trim((string) $loc);
					if ($loc && !in_array($loc, $subsitemaps, true)) {
						$subsitemaps[] = $loc;
					}
				}
				// If we found subsitemaps, we're done
				if (count($subsitemaps) > 0) {
					break;
				}
			} elseif ($main_sitemap === '') {
				// Even if no subsitemaps found, set as main if it's a valid sitemap
				// (might be a single sitemap, not an index)
				$main_sitemap = $candidate;
			}
		}

		return [
			'main' => $main_sitemap,
			'subsitemaps' => array_values($subsitemaps),
		];
	}

	/**
	 * Fetches sitemap XML and returns <loc> URLs (works for sitemapindex and urlset).
	 *
	 * @return array<int, string>
	 */
	private static function fetch_sitemap_locs(string $sitemap_url): array {
		$xml = self::fetch_sitemap_xml($sitemap_url);
		
		// Fallback: if localhost failed, try host.docker.internal
		if ($xml === '' && strpos($sitemap_url, 'localhost') !== false) {
			$fallback_url = str_replace('localhost', 'host.docker.internal', $sitemap_url);
			$xml = self::fetch_sitemap_xml($fallback_url);
		}
		
		if ($xml === '') {
			return [];
		}

		$locs = [];

		// Try to use SimpleXML if available (handles namespaces better)
		if (function_exists('simplexml_load_string')) {
			libxml_use_internal_errors(true);
			$sxe = @simplexml_load_string($xml);
			if ($sxe !== false) {
				// Register namespace
				$sxe->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
				// Try sitemapindex first (main sitemap with subsitemaps)
				$sitemaps = $sxe->xpath('//s:sitemap/s:loc');
				if ($sitemaps && count($sitemaps) > 0) {
					foreach ($sitemaps as $loc) {
						$url = trim((string) $loc);
						if ($url) {
							$locs[] = $url;
						}
					}
					return $locs;
				}
				// Fallback: try urlset (individual sitemap with URLs)
				$urls = $sxe->xpath('//s:url/s:loc');
				if ($urls && count($urls) > 0) {
					foreach ($urls as $loc) {
						$url = trim((string) $loc);
						if ($url) {
							$locs[] = $url;
						}
					}
					return $locs;
				}
			}
		}

		// Fallback: simple regex-based parsing
		// Match <loc>...</loc> tags (works even with namespaces in the root element)
		if (preg_match_all('/<loc>([^<]+)<\/loc>/i', $xml, $matches)) {
			foreach ($matches[1] as $loc) {
				$loc = trim((string) $loc);
				if ($loc) {
					$locs[] = $loc;
				}
			}
		}

		return $locs;
	}

	/**
	 * Fetches sitemap XML via the WordPress HTTP API (wp_remote_get).
	 *
	 * @param string $sitemap_url
	 * @return string Empty string on failure.
	 */
	private static function fetch_sitemap_xml(string $sitemap_url): string {
		$host = (string) wp_parse_url($sitemap_url, PHP_URL_HOST);
		$is_local_host = in_array($host, ['localhost', '127.0.0.1', 'host.docker.internal'], true);
		$is_dev_env = function_exists('wp_get_environment_type') && wp_get_environment_type() !== 'production';
		$ssl_verify = !($is_local_host && $is_dev_env);

		$res = wp_remote_get(
			$sitemap_url,
			[
				'timeout' => 10,
				'sslverify' => $ssl_verify,
				'redirection' => 5,
			]
		);

		if (is_wp_error($res)) {
			return '';
		}

		$status = (int) wp_remote_retrieve_response_code($res);
		if ($status < 200 || $status >= 300) {
			return '';
		}

		return (string) wp_remote_retrieve_body($res);
	}

	/**
	 * Get a friendly label for a sitemap URL.
	 *
	 * @param string $url
	 * @return string
	 */
	private static function get_sitemap_label(string $url): string {
		// Extract the sitemap type from the URL
		// Examples:
		// wp-sitemap-posts-post-1.xml -> "Blog Posts"
		// wp-sitemap-posts-page-1.xml -> "Pages"
		// wp-sitemap-posts-product-1.xml -> "Products"
		// wp-sitemap-taxonomies-category-1.xml -> "Categories"
		// wp-sitemap-taxonomies-product_cat-1.xml -> "Product Categories"
		// wp-sitemap-users-1.xml -> "Users"

		if (preg_match('/wp-sitemap-posts-([^-]+)/', $url, $m)) {
			$type = $m[1];
			$labels = [
				'post' => 'Blog Posts',
				'page' => 'Pages',
				'product' => 'Products',
			];
			return $labels[$type] ?? ucfirst($type);
		}

		if (preg_match('/wp-sitemap-taxonomies-([^-]+)/', $url, $m)) {
			$type = $m[1];
			$labels = [
				'category' => 'Categories',
				'product_cat' => 'Product Categories',
				'tag' => 'Tags',
				'product_tag' => 'Product Tags',
			];
			return $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
		}

		if (preg_match('/wp-sitemap-users/', $url)) {
			return 'Users';
		}

		// Fallback: use the filename
		$path = wp_parse_url($url, PHP_URL_PATH);
		return $path !== null ? basename($path) : $url;
	}
}


