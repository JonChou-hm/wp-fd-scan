<?php defined( 'ABSPATH' ) || exit; ?>
<?php if (isset($reviews) && count($reviews)) : ?>
	<div class="rma-reviews-carousel <?php echo esc_attr($carousel_id) ?>-container <?php echo esc_attr($classname) ?>">
		<?php echo wp_kses(\Rma\Helpers\TemplateHelpers::trixelImg(), \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
		<?php if ($heading) : ?>
			<strong class="rma-reviews-heading"> <?php echo esc_html($heading) ?></strong>
		<?php endif; ?>
		<div class="swiper rma-multi-slide-carousel" id="<?php echo esc_attr($carousel_id) ?>">
			<div class="swiper-wrapper">
				<?php foreach ($reviews as $review) : ?>

					<div class="swiper-slide ">
						<article
							class="rma-slide-card <?php echo esc_attr($show_img ? '' : 'rma-slide-card-no-image') ?>">

							<?php if ($show_img) : ?>
								<img src="<?php echo esc_url(\Rma\Helpers\TemplateHelpers::placeholderFallback($review->PropertyCoverImage)); ?>" class="rma-card-hero" alt="" />
							<?php endif; ?>

							<div class="rma-card-content">
								<?php if (property_exists($review, 'Agent') && !$hide_agent_details) : ?>
									<a href="<?php echo esc_url($review->Agent->RmaAgentProfileUrl) ?>" target="_blank"
										class="rma-card-profile">

										<?php if ($review->Agent->Branding->Photo) : ?>
											<img class="rma-card-profile-image"
												src="<?php echo esc_url($review->Agent->Branding->Photo) ?>" alt="" />
										<?php endif; ?>

										<div class="rma-card-profile-details">
											<p class="rma-card-profile-name"><?php echo esc_html($review->Agent->Name) ?></p>
											<p class="rma-card-profile-review-count"><?php echo esc_html($review->Agent->ReviewCount) ?>&nbsp; <?php esc_html_e('reviews', 'ratemyagent-official') ?></p>
										</div>
									</a>
								<?php endif; ?>

								<div class="rating">
									<?php for ($x = 0; $x < $review->StarRating; $x++) : ?>
										<span class="rma-review-star">&#9733;</span>
									<?php endfor; ?>
								</div>

								<strong class="rma-card-title"><?php echo esc_html($review->Title) ?></strong>
								<div class="rma-card-body">
									<div class="rma-card-description">
										<?php echo esc_html($review->Description) ?>
									</div>
									<a href="<?php echo esc_url($review->ReviewUrl) ?>" class="rma-read-more-link"
										target="_blank">
										<?php esc_html_e('Read more', 'ratemyagent-official'); ?>
									</a>
								</div>
								<p class="rma-card-details">
									<?php esc_html_e('Reviewed by', 'ratemyagent-official'); ?>
									<strong>
										<?php if ($review->ReviewerName) : ?>
											<?php echo esc_html($review->ReviewerName) ?>
										<?php endif; ?>
										(
                                        <?php
                                        switch ($review->ReviewerType) {
											case 'Vendor':
												esc_html_e('Vendor', 'ratemyagent-official');
									            break;
											case 'Buyer':
												esc_html_e('Buyer', 'ratemyagent-official');
									            break;
											case 'Landlord':
												esc_html_e('Landlord', 'ratemyagent-official');
									            break;
											case 'Tenant':
												esc_html_e('Tenant', 'ratemyagent-official');
									            break;
											case 'New Purchase':
												esc_html_e('New Purchase', 'ratemyagent-official');
									            break;
											case 'Refinanced Loan':
												esc_html_e('Refinanced Loan  ', 'ratemyagent-official');
									            break;
											default:
												esc_html_e('Reviewer', 'ratemyagent-official');
										}
										?>
                                            )
									</strong>
									<?php
									$date = new DateTime($review->ReviewedOn);
									echo esc_html($date->format('j M Y'));
									?>
								</p>
								<?php echo wp_kses(\Rma\Helpers\TemplateHelpers::trixelImg($review->ReviewTrixelImgUrl, 'ReviewCarousel'), \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
							</div>
						</article>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="swiper-button-next"></div>
		<div class="swiper-button-prev"></div>
		<div class="swiper-pagination"></div>
		<div class="rma-corporate-details">
			<div style="display:flex" class="rma-link-back">
				<a href="<?php echo esc_url($profile_url) ?>" target="_blank">
					<?php if ($is_agency) : ?>
						<span class="rma-powered-by"> <?php esc_html_e('Read more of our reviews on ', 'ratemyagent-official') ?></span>
					<?php else : ?>
						<span class="rma-powered-by"> <?php esc_html_e('Read more of my reviews on ', 'ratemyagent-official') ?></span>
					<?php endif; ?>
					<img style="display:block;" alt="RateMyAgent" width="120" height="35" loading="lazy"
						src="https://static.ratemyagent.com.au/assets/images/logos/logo-dark.svg">
				</a>
			</div>
		</div>
	</div>

<?php elseif (is_user_logged_in()) : ?>
	<div>
		<p><?php esc_html_e('There were no results returned. This message is not shown to public users.', 'ratemyagent-official') ?></p>
		<p><?php esc_html_e('If you are expecting results, please check your profile code and clear the cache', 'ratemyagent-official') ?></p>
	</div>
<?php endif ?>

<?php echo wp_kses(\Rma\Helpers\TemplateHelpers::pluginVersion(), \Rma\Helpers\TemplateHelpers::allowed_html()) ?>
