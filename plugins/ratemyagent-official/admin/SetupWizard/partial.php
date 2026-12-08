<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ($notification) : ?>
	<?php echo wp_kses($notification, \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
<?php endif; ?>

<div class="wrap rma-setup-wizard">
	<?php if ($step > $total) : ?>
		<div class="rma-setup-wizard-complete">
			<?php echo wp_kses(\Rma\Helpers\TemplateHelpers::card_header(), \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
			<div class="rma-setup-wizard-complete-content">
				<h1><?php esc_html_e("Congrats! You're all connected and ready to go!", 'ratemyagent-official') ?></h1>
				<p> <?php esc_html_e('Get introduced to our plugin by watching our getting started video. It will guide you through the steps needed to add and customise your RateMyAgent reviews for your website. ', 'ratemyagent-official') ?></p>

				<div class="rma-setup-wizard-complete-actions">
					<a href="<?php echo esc_attr(admin_url()) ?>edit.php?post_type=page" class="button button-primary"> <?php esc_html_e('Add reviews to a page', 'ratemyagent-official') ?></a>
					<a href="?page=rma-settings-theme" class="button button-secondary"> <?php esc_html_e('Update your theme', 'ratemyagent-official') ?></a>
				</div>
			</div>
		</div>
	<?php else : ?>
		<form id="rma-setup-wizard-form" action="" method="post">
			<?php echo wp_kses(\Rma\Helpers\TemplateHelpers::card_header(), \Rma\Helpers\TemplateHelpers::allowed_html()) ?>

			<div class="rma-setup-wizard-content">
				<div class="rma-setup-wizard-status">
					<?php
					/* translators: 1: current step, 2: total steps. */
					echo wp_kses(sprintf(__('Step %1$s of %2$s', 'ratemyagent-official'), $step, $total), \Rma\Helpers\TemplateHelpers::allowed_html())
					?>
				</div>
				<?php wp_nonce_field($nonce_key); ?>
				<didv class="rma-setup-wizard-form">
					<?php
                    switch ($step) :
						case 1:
							?>
							<div class="rma-setup-wizard-step rma-setup-wizard-step-1">
								<strong class="rma-setup-wizard-step-heading"><?php esc_html_e('Your Region', 'ratemyagent-official') ?></strong>
								<p class="rma-setup-wizard-step-body"> <?php esc_html_e("Select what region you're in", 'ratemyagent-official') ?></p>

								<select id="<?php echo esc_attr($inputs->region) ?>" name="<?php echo esc_attr($inputs->region) ?>" class="regular-text">
									<option value="AU" <?php echo esc_attr($options->region === 'AU' ? 'selected' : null) ?>><?php esc_html_e('Australia', 'ratemyagent-official') ?></option>
									<option value="NZ" <?php echo esc_attr($options->region === 'NZ' ? 'selected' : null) ?>><?php esc_html_e('New Zealand', 'ratemyagent-official') ?></option>
									<option value="US" <?php echo esc_attr($options->region === 'US' ? 'selected' : null) ?>><?php esc_html_e('United Stated', 'ratemyagent-official') ?></option>
								</select>

								<div class="rma-setup-wizard-actions">
									<input type="hidden" name="<?php echo esc_attr($inputs->set_region_action) ?>" value="true" />

									<button type="submit" id="<?php echo esc_attr($inputs->set_region_action) ?>" class="button button-primary">
										<?php esc_html_e('Next', 'ratemyagent-official') ?>
									</button>
								</div>
							</div>
							<?php break; ?>
						<?php
						case 2:
							?>
							<div class="rma-setup-wizard-step rma-setup-wizard-step-2">
								<strong class="rma-setup-wizard-step-heading"><?php esc_html_e('Add your API Details', 'ratemyagent-official') ?></strong>
								<div class="rma-setup-wizard-step-body">
									<p>
										<?php esc_html_e("Add your RateMyAgent details to connect your account. You can", 'ratemyagent-official') ?>
										<a href="<?php echo esc_url(\Rma\Helpers\UrlHelpers::get_rma_config_url()) ?>" target="_blank"> <?php esc_html_e("generate your keys here", 'ratemyagent-official') ?></a>
									</p>
								</div>

								<div class="rma-setup-wizard-form-group">
									<label for="<?php echo esc_attr($inputs->client_id) ?>"><?php esc_html_e('Client ID', 'ratemyagent-official') ?></label>
									<input type="text" id="<?php echo esc_attr($inputs->client_id) ?>" name="<?php echo esc_attr($inputs->client_id) ?>" placeholder="eg. rma.profile-code.au" value="<?php echo esc_attr($options->client->id) ?>" class="regular-text" required />
								</div>

								<div class="rma-setup-wizard-form-group">
									<label for="<?php echo esc_attr($inputs->client_secret) ?>"><?php esc_html_e('Client secret', 'ratemyagent-official') ?></label>
									<input type="text" id="<?php echo esc_attr($inputs->client_secret) ?>" name="<?php echo esc_attr($inputs->client_secret) ?>" placeholder="eg. xxxxxxxxxx" value="<?php echo esc_attr($options->client->secret) ?>" class="regular-text" required />
								</div>

								<div class="rma-setup-wizard-actions">
									<input type="hidden" name="<?php echo esc_attr($inputs->set_client_action) ?>" value="true" />
									<button type="submit" id="<?php echo esc_attr($inputs->set_client_action) ?>" class="button button-primary">
										<?php esc_html_e('Confirm', 'ratemyagent-official') ?>
									</button>
								</div>
							</div>
							<?php break; ?>
						<?php
						case 3:
							?>
							<div class="rma-setup-wizard-step rma-setup-wizard-step-3">
								<strong class="rma-setup-wizard-step-heading"><?php esc_html_e('Your profile details', 'ratemyagent-official') ?></strong>
								<p>
									<?php esc_html_e("Select your account type and add your agent code. You can ", 'ratemyagent-official') ?>
									<a href="<?php echo esc_url(\Rma\Helpers\UrlHelpers::get_rma_config_url()) ?>" target="_blank"> <?php esc_html_e("get your profile code here.", 'ratemyagent-official') ?></a>
								</p>
								<div class="rma-setup-wizard-form-group">
									<label for="<?php echo esc_attr($inputs->profile_type) ?>">
										<?php esc_html_e('Profile type', 'ratemyagent-official') ?>
									</label>
									<select id="<?php echo esc_attr($inputs->profile_type) ?>" name="<?php echo esc_attr($inputs->profile_type) ?>" class="regular-text">
										<?php foreach ($profile_types as $profile_type_option) : ?>
											<option value="<?php echo esc_attr($profile_type_option['value']) ?>" <?php echo esc_attr($options->profile->type === $profile_type_option['value'] ? 'selected' : null) ?>>
												<?php echo esc_attr($profile_type_option['label']) ?>
											</option>
										<?php endforeach ?>
									</select>
								</div>

								<div class="rma-setup-wizard-form-group">
									<label for="<?php echo esc_attr($inputs->profile_code) ?>">
										<?php esc_html_e('Profile code (Note: all lowercase)', 'ratemyagent-official') ?>
									</label>
									<input type="text" id="<?php echo esc_attr($inputs->profile_code) ?>" name="<?php echo esc_attr($inputs->profile_code) ?>" placeholder="eg. hs621" required value="<?php echo esc_attr($options->profile->code) ?>" class="regular-text" />
								</div>

								<div class="rma-setup-wizard-actions">
									<input type="hidden" name="<?php echo esc_attr($inputs->set_profile_action) ?>" value="true" />
									<input type="submit" value="<?php esc_html_e('Confirm', 'ratemyagent-official') ?>" id="<?php echo esc_attr($inputs->set_profile_action) ?>" class="button button-primary" />
								</div>

							</div>
							<?php break; ?>
					<?php endswitch; ?>
			</div>
</div>
</form>
<?php endif; ?>
</div>
