<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ($notification) : ?>
	<?php echo wp_kses($notification, \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
<?php endif; ?>

<h2> <?php esc_html_e('Advanced', 'ratemyagent-official') ?> </h2>

<form action="" method="post">

	<?php wp_nonce_field( $nonce_key ); ?> 

	<table class="form-table" role="presentation">
		<tbody>
			<tr>
				<th scope="row">
					<label for="<?php echo esc_attr($inputs->rating_limit) ?>"><?php esc_html_e('Rating limit', 'ratemyagent-official') ?></label>
				</th>
				<td>
					<select id="<?php echo esc_attr($inputs->rating_limit) ?>" name="<?php echo esc_attr($inputs->rating_limit) ?>" class="regular-text">
						<?php foreach (range(\Rma\Helpers\ValidationConstants::MIN_STAR_RATING, \Rma\Helpers\ValidationConstants::MAX_STAR_RATING) as $rating) : ?>
							<option value="<?php echo esc_attr($rating) ?>" <?php echo esc_attr($ratingLimit === $rating ? 'selected' : null) ?>><?php echo esc_html($rating) ?></option>
						<?php endforeach ?>
					</select>
				</td>
			</tr>
		</tbody>
	</table>
	<p class="submit">
		<input type="hidden" name="<?php echo esc_attr($inputs->update_advanced_config) ?>" value="true" />

		<button type="submit" id="<?php echo esc_attr($inputs->update_advanced_config) ?>" class="button button-primary">
			<?php esc_html_e('Update advanced options', 'ratemyagent-official') ?>
		</button>
	</p>
</form>


<?php if ($hasPermission) : ?>

	<h3> <?php esc_html_e('Cache', 'ratemyagent-official') ?> </h3>
	<form action="" method="post">
		<?php wp_nonce_field( $nonce_key ); ?> 

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="<?php echo esc_attr($inputs->duration) ?>"><?php esc_html_e('Data sync', 'ratemyagent-official') ?></label>
					</th>
					<td>
						<select id="<?php echo esc_attr($inputs->duration) ?>" name="<?php echo esc_attr($inputs->duration) ?>" class="regular-text">
							<option value="<?php echo esc_attr(\Rma\Helpers\ValidationConstants::CACHE_HOURLY) ?>" <?php echo esc_attr($duration === (string) \Rma\Helpers\ValidationConstants::CACHE_HOURLY ? 'selected' : null) ?>><?php esc_html_e('Hourly', 'ratemyagent-official') ?></option>
							<option value="<?php echo esc_attr(\Rma\Helpers\ValidationConstants::CACHE_DAILY) ?>" <?php echo esc_attr($duration === (string) \Rma\Helpers\ValidationConstants::CACHE_DAILY ? 'selected' : null) ?>><?php esc_html_e('Daily', 'ratemyagent-official') ?></option>
							<option value="<?php echo esc_attr(\Rma\Helpers\ValidationConstants::CACHE_WEEKLY) ?>" <?php echo esc_attr($duration === (string) \Rma\Helpers\ValidationConstants::CACHE_WEEKLY ? 'selected' : null) ?>><?php esc_html_e('Weekly', 'ratemyagent-official') ?></option>
							<option value="<?php echo esc_attr(\Rma\Helpers\ValidationConstants::CACHE_MONTHLY) ?>" <?php echo esc_attr($duration === (string) \Rma\Helpers\ValidationConstants::CACHE_MONTHLY ? 'selected' : null) ?>><?php esc_html_e('Monthly', 'ratemyagent-official') ?></option>
						</select>
						<p><?php esc_html_e('How often the data synchronises with the database. Daily recommended.', 'ratemyagent-official') ?></p>
					</td>
				</tr>
			</tbody>
		</table>
		<p class="submit">
			<input type="hidden" name="<?php echo esc_attr($inputs->update_action) ?>" value="true" />

			<button type="submit" id="<?php echo esc_attr($inputs->update_action) ?>" class="button button-primary">
				<?php esc_html_e('Update cache settings', 'ratemyagent-official') ?>
			</button>
		</p>
	</form>

	<form action="" method="post">
		<?php wp_nonce_field( $nonce_key ); ?> 
		<input type="hidden" name="<?php echo esc_attr($inputs->clear_action) ?>" value="true" />
		<button type="submit" id="<?php echo esc_attr($inputs->clear_action) ?>" class="button button-secondary">
			<?php esc_html_e('Clear cache', 'ratemyagent-official') ?>
		</button>
	</form>
<?php else : ?>
	<?php esc_html_e('We could not access the cache folder', 'ratemyagent-official') ?> : <?php echo esc_html($cacheFolder) ?>
<?php endif; ?>
</div>
