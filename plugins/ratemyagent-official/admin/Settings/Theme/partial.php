<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap">
	<header class="rma-page-header">
		<h1>
			<span class="rma-page-header-logo"><?php esc_html_e('RateMyAgent', 'ratemyagent-official') ?></span>
			<span class="rma-page-header-text"><?php esc_html_e('WordPress tools', 'ratemyagent-official') ?> </span>
		</h1>
	</header>
	<?php if ($notification) : ?>
		<?php echo wp_kses($notification, \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
	<?php endif; ?>
	
	<nav class="nav-tab-wrapper">
		<a href="?page=rma-settings-theme" class="nav-tab nav-tab-active">
			<?php esc_html_e('Theme', 'ratemyagent-official') ?>
		</a>
	</nav>
	<form id="rma-theme-settings" action="" method="post">

		<?php wp_nonce_field($nonce_key); ?>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr($inputs->star) ?>"><?php esc_html_e('Star colour', 'ratemyagent-official') ?></label>
					</th>
					<td>
						<input type="color" id="<?php echo esc_attr($inputs->star) ?>"
							name="<?php echo esc_attr($inputs->star) ?>"
							value="<?php echo esc_attr($theme->star) ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr($inputs->text_primary) ?>"><?php esc_html_e('Primary text colour', 'ratemyagent-official') ?></label>
					</th>
					<td>
						<input type="color" id="<?php echo esc_attr($inputs->text_primary) ?>"
							name="<?php echo esc_attr($inputs->text_primary) ?>"
							value="<?php echo esc_attr($theme->text_primary) ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr($inputs->text_secondary) ?>"><?php esc_html_e('Secondary text color', 'ratemyagent-official') ?></label>
					</th>
					<td>
						<input type="color" id="<?php echo esc_attr($inputs->text_secondary) ?>"
							name="<?php echo esc_attr($inputs->text_secondary) ?>"
							value="<?php echo esc_attr($theme->text_secondary) ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr($inputs->bg) ?>"><?php esc_html_e('Background colour', 'ratemyagent-official') ?></label>
					</th>
					<td>
						<input type="color" id="<?php echo esc_attr($inputs->bg) ?>"
							name="<?php echo esc_attr($inputs->bg) ?>"
							value="<?php echo esc_attr($theme->bg) ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr($inputs->pagination) ?>">
							<?php esc_html_e('Pagination dots', 'ratemyagent-official') ?>
						</label>
					</th>
					<td>
						<input type="color" id="<?php echo esc_attr($inputs->pagination) ?>"
							name="<?php echo esc_attr($inputs->pagination) ?>"
							value="<?php echo esc_attr($theme->pagination) ?>" />
					</td>
				</tr>
			</tbody>
		</table>
		<p class="submit">
			<input type="hidden" name="<?php echo esc_attr($inputs->update_action) ?>" value="true" />
			<input type="submit" value="<?php esc_html_e('Update theme settings', 'ratemyagent-official') ?>"
				id="<?php echo esc_attr($inputs->update_action) ?>"
				class="button button-primary" />
		</p>
	</form>
</div>
