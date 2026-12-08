<?php
defined('ABSPATH') or die('No script kiddies please!');
?>
<h1 class="ti-header-title"><?php
/* translators: %d: 3 or 4 */
echo esc_html(sprintf(__('%d Quick & Easy Ways to Get More Reviews', 'review-widgets-for-szallas-hu'), class_exists('Woocommerce') ? 4 : 3));
?></h1>
<p class="ti-mb-2">
<?php echo esc_html(__('Skyrocket your sales by collecting real customer reviews quickly and easily.', 'review-widgets-for-szallas-hu')); ?>
<br />
<?php echo esc_html(__('Boost your credibility, climb higher in search results, and attract more customers with our proven review collection solutions!', 'review-widgets-for-szallas-hu')); ?>
</p>
<div class="ti-box ti-promobox-with-image">
<div class="ti-box-header">1. <?php echo esc_html(__('Email Campaigns', 'review-widgets-for-szallas-hu')); ?></div>
<div class="ti-promobox-body">
<div class="ti-promobox-text">
<?php echo esc_html(__('Boost your review count effortlessly with targeted, review-collecting email campaigns!', 'review-widgets-for-szallas-hu')); ?>

<?php echo esc_html(__('Easily reach out to your customer base and collect 100+ new customer reviews effortlessly.', 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<?php echo esc_html(__('With automated follow-ups and customizable templates, email campaigns streamline the review collection process, boost your online reputation, and help you climb to the top of Google Maps in your industry.', 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<a href="https://www.trustindex.io/?a=sys&c=wp-getmore-email&url=/features-list/collect-reviews/email-campaigns/" target="_blank" class="ti-btn"><?php echo esc_html(__('Create Your Review Collector Campaign Now!', 'review-widgets-for-szallas-hu')); ?></a>
</div>
<div class="ti-promobox-image">
<img src="<?php echo esc_url($pluginManagerInstance->get_plugin_file_url('static/img/review-collection-sm.png')); ?>" />
</div>
</div>
</div>
<div class="ti-box ti-promobox-with-image">
<div class="ti-box-header">2. <?php echo esc_html(__('Review Collector NFC Cards', 'review-widgets-for-szallas-hu')); ?></div>
<div class="ti-promobox-body">
<div class="ti-promobox-text">
<?php
/* translators: %s: 130 */
echo esc_html(sprintf(__('Collect new reviews daily with a single tap! Use the Review Collector NFC Cards to get ratings on %d+ platforms.', 'review-widgets-for-szallas-hu'), 130));
?>
<br /><br />
<?php echo esc_html(__("By tapping their smartphones on these NFC-enabled cards, customers are instantly directed to your business's review platform, making it easy and convenient for them to leave feedback. Get more reviews effortlessly with this convenient and modern solution!", 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<a href="https://www.trustindex.io/?a=sys&c=wp-getmore-nfc&url=/features-list/collect-reviews/nfc-cards/" target="_blank" class="ti-btn"><?php echo esc_html(__('Order Your NFC Cards Today!', 'review-widgets-for-szallas-hu')); ?></a>
</div>
<div class="ti-promobox-image">
<img src="<?php echo esc_url($pluginManagerInstance->get_plugin_file_url('static/img/nfc-card-sm.png')); ?>" />
</div>
</div>
</div>
<div class="ti-box ti-promobox-with-image ti-qr-code-promo">
<div class="ti-box-header">3. <?php echo esc_html(__('QR Codes', 'review-widgets-for-szallas-hu')); ?></div>
<div class="ti-promobox-body">
<div class="ti-promobox-text">
<?php echo esc_html(__('Make reviewing quick and convenient for your customers!', 'review-widgets-for-szallas-hu')); ?>
<br />
<?php echo esc_html(__('QR codes offer a seamless and effective way to gather customer feedback.', 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<?php echo esc_html(__('Our smartphone-scannable QR codes guide your customers to your review platforms in just a few seconds. Print and display them in your business to gather reviews daily on platforms like Google, Facebook, and more!', 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<a href="https://www.trustindex.io/?a=sys&c=wp-getmore-qr&url=/features-list/collect-reviews/qr-codes/" target="_blank" class="ti-btn"><?php echo esc_html(__('Create Your Custom QR Code!', 'review-widgets-for-szallas-hu')); ?></a>
</div>
<div class="ti-promobox-image">
<img src="<?php echo esc_url($pluginManagerInstance->get_plugin_file_url('static/img/sample-qr.jpg')); ?>" />
</div>
</div>
</div>
<?php if (class_exists('Woocommerce')): ?>
<div class="ti-box ti-promobox-with-image">
<div class="ti-box-header">4. <?php echo esc_html(__('WooCommerce Integrations', 'review-widgets-for-szallas-hu')); ?></div>
<div class="ti-promobox-body">
<div class="ti-promobox-text">
<?php echo esc_html(__('Automate your review collection on WooCommerce! Collect customer feedback on Google, Facebook, Yelp, and more, directly from your WooCommerce store.', 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<?php echo esc_html(__('This tool enables automated review requests after purchases, ensuring a steady flow of feedback for your business. Seamlessly integrate your online shop with Trustindex and watch the reviews roll in without lifting a finger.', 'review-widgets-for-szallas-hu')); ?>
<br /><br />
<a href="https://wordpress.org/plugins/customer-reviews-collector-for-woocommerce/" target="_blank" class="ti-btn"><?php echo esc_html(__('Explore Our WooCommerce Integrations Now!', 'review-widgets-for-szallas-hu')); ?></a>
</div>
<div class="ti-promobox-image">
<img src="<?php echo esc_url($pluginManagerInstance->get_plugin_file_url('static/img/woocommerce-logo.png')); ?>" />
</div>
</div>
</div>
<?php endif; ?>
