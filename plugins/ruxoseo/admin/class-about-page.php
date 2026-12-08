<?php
/**
 * About Page Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * About Page class
 *
 * Comprehensive documentation and guide
 */
class About_Page
{
    /**
     * Render about page
     *
     * @return void
     */
    public function render()
    {
        $openai_configured = !empty(get_option('ruxoseo_api_key', ''));
        $gemini_configured = !empty(get_option('ruxoseo_gemini_key', ''));
        $gsc_connected     = !empty(get_option('ruxoseo_gsc_token', ''));
        ?>
        <div class="wrap ruxoseo-docs">
            <p style="margin: 12px 0 4px;">
                <img src="<?php echo esc_url(RUXOSEO_URL . 'assets/images/logo-full.png'); ?>"
                     alt="<?php echo esc_attr__('Ruxo SEO', 'ruxoseo'); ?>"
                     style="max-width: 320px; height: auto;" />
            </p>
            <?php /* translators: %s = plugin version */ ?>
            <h1 class="wp-heading-inline">🚀 <?php printf(esc_html__('Ruxo SEO v%s - Manual & History', 'ruxoseo'), esc_html(defined('RUXOSEO_VERSION') ? RUXOSEO_VERSION : '16.2.6')); ?></h1>
            <span class="ruxoseo-version-badge"><?php echo esc_html__('Enterprise SEO Suite', 'ruxoseo'); ?></span>
            <hr class="wp-header-end">

            <div class="nav-tab-wrapper">
                <a href="#tab-overview"      class="nav-tab nav-tab-active" onclick="ruxoseoSwitchAboutTab(event, 'tab-overview')">🏠 <?php echo esc_html__('Overview', 'ruxoseo'); ?></a>
                <a href="#tab-features"      class="nav-tab" onclick="ruxoseoSwitchAboutTab(event, 'tab-features')">✨ <?php echo esc_html__('Features', 'ruxoseo'); ?></a>
                <a href="#tab-architecture"  class="nav-tab" onclick="ruxoseoSwitchAboutTab(event, 'tab-architecture')">⚙️ <?php echo esc_html__('Architecture', 'ruxoseo'); ?></a>
                <a href="#tab-analytics"     class="nav-tab" onclick="ruxoseoSwitchAboutTab(event, 'tab-analytics')">📊 <?php echo esc_html__('Analytics', 'ruxoseo'); ?></a>
                <a href="#tab-debug"         class="nav-tab" onclick="ruxoseoSwitchAboutTab(event, 'tab-debug')">🐞 <?php echo esc_html__('Debug & Logs', 'ruxoseo'); ?></a>
                <a href="#tab-changelog"     class="nav-tab" onclick="ruxoseoSwitchAboutTab(event, 'tab-changelog')">📜 <?php echo esc_html__('Changelog', 'ruxoseo'); ?></a>
            </div>

            <!-- TAB 1: PREZENTARE -->
            <div class="ruxoseo-tab-content active" id="tab-overview">
                <div class="feature-section hero">
                    <h2><?php echo esc_html__('Autonomous SEO Agent for Modern E-commerce', 'ruxoseo'); ?></h2>
                    <p><?php echo esc_html__('Ruxo SEO is not just a passive SEO plugin, but an active agent that takes over the manual optimization work. Using hybrid artificial intelligence (Google Gemini + OpenAI), the plugin automatically analyzes and optimizes the product catalog.', 'ruxoseo'); ?></p>
                </div>

                <div class="two-col-grid">
                    <div class="card">
                        <h3>🎯 <?php echo esc_html__('Plugin Mission', 'ruxoseo'); ?></h3>
                        <p><?php echo esc_html__('The main objective is to eliminate time wasted on repetitive tasks:', 'ruxoseo'); ?></p>
                        <ul class="check-list">
                            <li><strong><?php echo esc_html__('100% Automation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('From titles to tags and ALT attributes.', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Semantic Relevance:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The AI understands the product context.', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Data-Driven:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Decisions based on real data from GSC.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>
                    <div class="card">
                        <h3>🤖 <?php echo esc_html__('Hybrid AI Technology', 'ruxoseo'); ?></h3>
                        <p><?php echo esc_html__('Agnostic provider approach for performance:', 'ruxoseo'); ?></p>
                        <ul>
                            <li><strong><?php echo esc_html__('Primary Brain:', 'ruxoseo'); ?></strong> <?php echo esc_html__('OpenAI GPT-4 (Creativity).', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Secondary Brain:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Google Gemini 1.5 (Speed & Low Cost).', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Automatic Failover:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic switching between providers upon error.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- TAB 2: FEATURES (DETAILED MANUAL) -->
            <div class="ruxoseo-tab-content" id="tab-features">
                <h2>🎨 <?php echo esc_html__('Instruction Manual — Detailed Features', 'ruxoseo'); ?></h2>
                <p style="margin-bottom:20px; color:#646970; font-size:14px;"><?php echo esc_html__('This guide details all 19 features of the Ruxo SEO suite, including how they work, how to configure them, how to verify them, and best practices.', 'ruxoseo'); ?></p>

                <div class="feature-manual-list">

                    <!-- 1. Contextual Generation (NLP) -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">1. 🧠 <?php echo esc_html__('Contextual Generation (NLP)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Generates appealing SEO titles, high-impact meta descriptions, and long structured descriptions in HTML format, tailored to your business context.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The AI (OpenAI/Gemini) analyzes the page\'s original title, product short description, its attributes (color, brand, size), and the global store context to write semantically optimized texts.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → General, choose the AI Provider, add the API key, and complete the Store Description to guide the generation tone.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Open a product\'s edit page, navigate to the Ruxo SEO panel at the bottom, and click the "Generate with AI" button.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Use a tone adapted to your niche (e.g., Luxury & Elegance for premium products, Sales for promotions).', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 2. Smart Taxonomy -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">2. 🗂️ <?php echo esc_html__('Smart Taxonomy', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete semantic optimization for store categories and structure.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The interface analyzes WooCommerce categories and automatically maps products to Google Product Taxonomy trees recommended for shopping campaigns.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Active by default. You can manually or automatically map Google Merchant taxonomies from the WooCommerce category editing screen.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Edit a product category and look for the "Google Product Category Mapping" or "Categories SEO Meta Box" section.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Correctly complete category descriptions using the dedicated AI generator in the categories screen to increase the authority of archive pages.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 3. Computer Vision -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">3. 🖼️ <?php echo esc_html__('Computer Vision (ALT Text AI)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic generation of ALT tags for product images based on visual analysis.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Sends the product image via API to the multimodal AI model that "sees" the object, its colors, and its features, returning an accurate description for search engines and screen readers.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Make sure you use Gemini 1.5 or GPT-4 Vision and that your images are publicly stored (not on local/localhost).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Inside the SEO panel at the product level, under the Images tab, click the visual analysis button.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('This feature is excellent for boosting indexing in Google Images and for compliance with accessibility directives.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 4. Schema.org & Rich Snippets -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">4. ❓ <?php echo esc_html__('Schema.org & Rich Snippets', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic injection of JSON-LD code of type Product, FAQ, and LocalBusiness on the site.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The interface reads real product data (stock, price, reviews) and dynamically injects the necessary structure into the HTML source code to generate stars and questions in Google.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Configure the shipping cost and return policy in Settings → Schema.org.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Use the official "Google Rich Results Test" tool on a product URL to validate the structured data.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('If you add FAQs in the Meta Box, FAQ Schema will be generated instantly and linked to the Product Schema.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 5. Bulk Operations & Automation -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">5. 🏭 <?php echo esc_html__('Bulk Operations & Automation', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic bulk optimization for catalogs with tens, hundreds, or thousands of WooCommerce products.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Uses an asynchronous queue system (Smart Queue) that processes products one by one via sequential AJAX calls to avoid PHP timeout limits on the server.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to the Products list in WooCommerce, check the desired products, choose "Ruxo SEO Auto-Optimize" from "Bulk Actions", and apply.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Track the real-time progress bar displayed on the screen after starting the process.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Make sure you have valid API keys before starting bulk optimization, and the chosen provider has sufficient rate limits.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 6. Technical SEO Suite -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">6. 🛠️ <?php echo esc_html__('Technical SEO Suite', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete management of SEO fundamentals: Sitemap, access rules, error monitoring, and meta tags.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatically generates the XML sitemap, creates an optimized virtual robots.txt, catches 404 errors from traffic, and configures Open Graph, Twitter Cards, and canonical tags.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Active by default upon installation. You can view 404 errors in the Dashboard and configure redirect rules.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Navigate to `/sitemap.xml` or `/robots.txt` to inspect dynamically created files.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Periodically check the "404 Errors" tab to detect broken links within the site and redirect them quickly.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 7. Google Merchant Center (Auto-Sync) -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">7. 🛍️ <?php echo esc_html__('Google Merchant Center (Auto-Sync)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Real-time synchronization of your store\'s catalog with Google Merchant Center.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Uses the Google Content API for Shopping. Whenever you modify a product, stock, or price in WooCommerce, the plugin automatically sends the data to Google Ads/Shopping.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → Google Integration, add the Merchant ID, and check the exclusion of products without price or image.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Check the product statuses in your Google Merchant Center account under the "Products" section.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Enable Google Product Category taxonomy mapping so that your products are classified exactly in Google Shopping campaigns.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 8. GA4 Enhanced Ecommerce Tracking -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">8. 📊 <?php echo esc_html__('GA4 Enhanced Ecommerce Tracking', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete measurement of user buying behavior directly in Google Analytics 4.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Injects the tracking code and sends structured events (view_item, add_to_cart, begin_checkout, purchase) based on client actions in WooCommerce, preventing duplicate data submissions for purchases.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → Tracking & Ads and enter the Measurement ID (G-XXXXXXXXXX) from Google Analytics.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Use Realtime mode in GA4 to view events generated while navigating the store.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Check the "Exclude Administrators" option in the tracking settings to avoid skewing data during tests.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 8a. Google Tag Manager (GTM) Integration -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">8a. 🏷️ <?php echo esc_html__('Google Tag Manager (GTM) Integration', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Integration of the Google Tag Manager (GTM) container directly into the page code (head and body).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatically injects the GTM script into the <head> section and the noscript iframe into the <body> to ensure your tags run correctly without manually editing the WordPress theme.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → Tracking & Ads and enter the container ID (GTM-XXXXXX) obtained from your Google Tag Manager account.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Use the "Preview" function in GTM or the Chrome Tag Assistant extension to confirm the container loads on all pages.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('If you enable GTM, make sure you also enable the "WooCommerce DataLayer" option on the same page to automatically send structured eCommerce events (add_to_cart, view_item, purchase) into the data layer.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 8b. Lead Tracking (Custom Page Conversions) -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">8b. 🎯 <?php echo esc_html__('Lead Tracking (Form Conversions)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic tracking of submitted leads by selecting a specific confirmation page (Thank You page).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('When a visitor reaches the page chosen as the confirmation page for a completed form, the module automatically triggers a "Lead" conversion event in Facebook Pixel and Google Ads.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → Tracking & Ads, select the conversion page under "Choose Lead page", and enter the specific Google Ads label under "Google Ads Lead Label".', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Visit the page as a visitor and use the Meta Pixel Helper and Google Tag Assistant extensions to see the Lead event being sent.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 9. IndexNow & Bing Webmaster -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">9. 🔍 <?php echo esc_html__('IndexNow & Bing Webmaster', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Instant indexing in Bing, Yandex, and Seznam as soon as content is published or modified.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Implements the IndexNow protocol, sending a secure HTTP signal to partner search engines with the link of the newly created or modified page.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → Bing Webmaster, enable IndexNow, and fill in the Bing API Key.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('View the sent URLs directly in Bing Webmaster Tools in the dedicated IndexNow panel.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Leave IndexNow enabled automatically to ensure instant indexing of new products.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 10. Local Business Schema -->
                    <div class="manual-item" style="border-left: 4px solid #2271b1; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#2271b1; margin-top:0;">10. 📍 <?php echo esc_html__('Local Business Schema', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Local structured markup for physical businesses (LocalBusiness JSON-LD) injected on the homepage.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Provides detailed information (address, phone, working hours, coordinates, price range) in a format search engines can process to place the business in local results and Google Maps.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete the dedicated form in Settings → Local SEO.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Verify the site\'s homepage with Google Schema Validator and search for the `LocalBusiness` schema.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Make sure the entered data (NAP - Name, Address, Phone) are identical to those in your Google Business Profile.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 11. llms.txt & llms-full.txt (GEO) -->
                    <div class="manual-item" style="border-left: 4px solid #3fb950; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#3fb950; margin-top:0;">11. 📄 <?php echo esc_html__('llms.txt + llms-full.txt', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Structured documents in text format designed to provide optimized context for AI Crawlers and language models.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('`llms.txt` acts as a quick index, while `llms-full.txt` contains detailed descriptions, prices, attributes, and posts of your store, cached for 12 hours for optimal performance.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('You can limit the number of indexed products in Settings → GEO & AI.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Access the URLs `your-site.com/llms.txt` and `your-site.com/llms-full.txt` directly in your browser.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Generative engines (e.g., Perplexity) use this file to instantly understand your product catalog.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 12. AI Brand Context -->
                    <div class="manual-item" style="border-left: 4px solid #3fb950; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#3fb950; margin-top:0;">12. 🪪 <?php echo esc_html__('AI Brand Context', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('System to control how artificial intelligence bots describe your brand.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Generates the `/ai-context.txt` (AI-readable text) and `/brand.json` (organization structured data) files. These contain the brand\'s mission, recommended tone, correct claims, and corrections for frequent confusions.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete the details about brand identity, core values, and corrections in Settings → GEO & AI.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Open `/ai-context.txt` and `/brand.json` to view the data sent to AI crawlers.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Explicitly enter your business\'s key differentiators (e.g., free shipping, 24/7 support) so AI bots cite you with these details.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 13. Schema BreadcrumbList -->
                    <div class="manual-item" style="border-left: 4px solid #3fb950; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#3fb950; margin-top:0;">13. 🍞 <?php echo esc_html__('Schema BreadcrumbList', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete JSON-LD markup for navigation structure on pages, posts, categories, and products.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatically tracks the structural tree (from Homepage to the deepest category and product level) and generates the BreadcrumbList schema in the header.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Works automatically natively, no configuration needed.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Run the Google Rich Results test on a deep product page and validate the presence of the Breadcrumbs tab.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('This schema is crucial as it helps Google AI Overviews and Perplexity correctly correlate the site\'s internal hierarchy.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 14. GEO Monitor Dashboard -->
                    <div class="manual-item" style="border-left: 4px solid #3fb950; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#3fb950; margin-top:0;">14. 📊 <?php echo esc_html__('GEO Monitor Dashboard', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Audit center and tracker for optimizing visibility in AI engines (GEO).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Analyzes 12 key generative optimization (GEO) factors, generates a global score between 0 and 100, and provides a list of items to correct.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Accessible from the Ruxo SEO → GEO Monitor menu.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Access the page to see the current score and record AI mentions in the tracker.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Use the "Testing Guide" section on the page to copy queries to ask ChatGPT/Gemini assistants to test how your brand is presented.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 15. GSC Rank Tracker (Keyword Position) -->
                    <div class="manual-item" style="border-left: 4px solid #7e3bd0; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7e3bd0; margin-top:0;">15. 📈 <?php echo esc_html__('GSC Rank Tracker (Keyword Position)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic tracking of strategic keyword positions based on official GSC data.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('You add keywords in the panel. A daily cron job queries the Google Search Console API, extracts the average position, clicks, and impressions, storing them in the local database to draw a historical chart.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Search Console → Rank Tracker and use the add keyword field.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Verify the table in the Rank Tracker tab and select a keyword to display its historical progress chart.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Add the most important keywords for your business. Note that GSC data has a native 3-day latency.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 16. AI Link Whisperer (Auto Internal Links) -->
                    <div class="manual-item" style="border-left: 4px solid #7e3bd0; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7e3bd0; margin-top:0;">16. 🔗 <?php echo esc_html__('AI Link Whisperer (Auto Internal Linking)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Optimization of the internal links network via smart detection and quick insertion.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Scans all posts\' content for focus keywords set for other pages or categories. When it finds a match outside HTML tags, it suggests creating a hyperlink to that resource.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Oracle (AI SEO) → Internal Linking and click the "Scan site content" button.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('After scanning, click "Approve & Insert" next to an opportunity. The source post\'s content will be updated instantly with the new link.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Carefully set the "Focus Keyword" in the SEO Meta Box of the target pages/products. These will serve as anchors for the suggested links.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 17. SEO Oracle (AI SEO Recommendations) -->
                    <div class="manual-item" style="border-left: 4px solid #7e3bd0; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7e3bd0; margin-top:0;">17. 🔮 <?php echo esc_html__('SEO Oracle (AI Recommendations)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('AI audit and generation of SEO optimization recommendations based on GSC performance.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Oracle analyzes pages with declining performance or keywords placed on "Page 2" in Google (positions 11-20 - Low Hanging Fruits) and formulates concrete tasks for recovering or improving positions.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Oracle (AI SEO) and click "Start AI Audit" (requires an active Search Console connection).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The list of tasks and SEO recommendations will be displayed in the panel.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Optimizing Page 2 keywords delivers the fastest ROI. Change the titles and descriptions of those products using AI to push them onto the first page.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 18. SEO Meta Box (Pagini, Articole, Produse & Categorii) -->
                    <div class="manual-item" style="border-left: 4px solid #46b450; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#46b450; margin-top:0;">18. 📝 <?php echo esc_html__('SEO Meta Box (Multi-Type Support)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete SEO editing and optimization panel integrated directly into WordPress screens.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Adds interfaces in the editing screens of posts, pages, WooCommerce products, and product categories for manual definition or automatic generation of SEO metadata, real-time Google Search preview, and quality score analysis.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Active automatically. Available on the editing pages of posts, pages, products, and categories (taxonomies).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Edit a page, post, or WooCommerce category and look for the "Ruxo SEO" panel.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Add a Focus Keyword before running the AI generation to guide the generator to optimize the content on that key phrase.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 19. Multilingual Support (Plugin Interface Language) -->
                    <div class="manual-item" style="border-left: 4px solid #46b450; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#46b450; margin-top:0;">19. 🌐 <?php echo esc_html__('Module Interface Language', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete switching of the module\'s interface language between Romanian and English.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The plugin_locale filter reads the setting from the database and loads the corresponding `.mo` file (`ruxoseo-ro_RO.mo` or `ruxoseo-en_US.mo`), dynamically translating all text elements wrapped in hooks.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to Settings → General and change the value of the "Plugin Interface Language" dropdown.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Change the language and save. You will observe the instant translation of menus and settings.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('This option is ideal if your marketing team works in English, while keeping the AI\'s ability to write content in Romanian (configured separately under "In which language should the AI write?").', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 20. Monitorizare PageSpeed & Core Web Vitals -->
                    <div class="manual-item" style="border-left: 4px solid #dba617; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#dba617; margin-top:0;">20. ⚡ <?php echo esc_html__('PageSpeed & Core Web Vitals Monitoring', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic weekly Core Web Vitals and PageSpeed score audits on mobile and desktop for the store\'s key pages.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('A weekly cron runs the Google PageSpeed API for the Homepage, the Shop page, and the last 3 published products. The scores are logged and stored locally (the last 12 runs).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Active by default. You can view the chart and history in Settings → PageSpeed & CWV or run a manual audit anytime.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Open the "PageSpeed & CWV" tab in Settings and check the saved history.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Keeping the mobile score above 90 is a major ranking signal for the Google search engine.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 21. AI-powered Product FAQ Nesting -->
                    <div class="manual-item" style="border-left: 4px solid #7e3bd0; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7e3bd0; margin-top:0;">21. 📦 <?php echo esc_html__('AI-powered Product FAQ Nesting', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('AI FAQ generation linked directly into the JSON-LD Product Schema code under the `subjectOf` property.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The FAQ Schema is embedded directly into the product\'s `Product` schema instead of being displayed as an independent block. This follows current Google recommendations, avoiding result duplication warnings.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Active by default whenever you generate FAQ Schema with AI at the product level.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Test the source code or product URL with the Google Rich Results Test and confirm the structure of the Product object\'s `subjectOf` sub-property.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Recommendation:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Well-matched product FAQs dramatically increase the click-through rate (CTR) in the search engine.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 22. Automatic Redirects -->
                    <div class="manual-item" style="border-left: 4px solid #7C3AED; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7C3AED; margin-top:0;">22. 🔄 <?php echo esc_html__('Automatic Redirects on Slug Change', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Automatic saving of old URLs and creation of 301 redirects when the slug or parent of a post/page/product changes.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('On the `post_updated` hook, the plugin detects whether the slug (`post_name`) or parent (`post_parent`) properties have changed. It temporarily swaps the post in memory to determine the old permalink, then creates a 301 redirect rule from the old URL to the new one.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Works automatically in the background for all published posts, with no configuration.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Change a post\'s slug, save, and check whether the old URL redirects you to the new one. The rule will be saved in the redirects table.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 23. Sitemaps Video & News -->
                    <div class="manual-item" style="border-left: 4px solid #7C3AED; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7C3AED; margin-top:0;">23. 📺 <?php echo esc_html__('Video SEO & News SEO Sitemaps', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Generates dedicated virtual sitemaps for video content (Google Video) and news (Google News).', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The Video sitemap scans content for iframes or embedded videos (YouTube/Vimeo/HTML5), extracting the thumbnail and player details. The News sitemap includes articles published in the last 48 hours (or the last 5 posts as a fallback) according to the Google News standard.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The sitemap routes are registered automatically on activation and self-heal if the permalink rules ever become stale. If a route ever 404s, re-saving Settings -> Permalinks will force a refresh.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Open `/sitemap-ruxo-video.xml` or `/sitemap-ruxo-news.xml` in your browser and validate the XML structure.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 24. Custom Schema Builder -->
                    <div class="manual-item" style="border-left: 4px solid #7C3AED; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7C3AED; margin-top:0;">24. 📐 <?php echo esc_html__('Custom Schema Builder in Meta Box', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Visual builder for custom structured schemas (JSON-LD) at the post level.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Allows the user to select a schema type (Article, LocalBusiness, Product, Recipe, Event, or Custom JSON-LD) through a dedicated tab in the Meta Box, automatically generating and saving the corresponding JSON into the page metadata.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Select the "Schema Builder" tab in the SEO Meta Box on the post/page and choose the desired schema.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Save the post and validate the URL with the Google Schema Sandbox or inspect the page source code.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 25. Multiple Locations Local SEO -->
                    <div class="manual-item" style="border-left: 4px solid #7C3AED; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7C3AED; margin-top:0;">25. 🏢 <?php echo esc_html__('Multiple Locations (Custom Post Type)', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Allows creating multiple physical locations for franchises or store branches using the virtual `ruxo_location` CPT.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Allows defining NAP details, business hours, lat/long coordinates, and a logo for each location. Automatically displays the details on the location\'s single page and generates the corresponding LocalBusiness schema.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Use the "Locations (Local SEO)" menu in the Ruxo SEO panel. Add a location and enter the details in the dedicated meta box.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('View the created location on the frontend to inspect the displayed data and run the structured data test.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 26. Dashboard GA4 -->
                    <div class="manual-item" style="border-left: 4px solid #7C3AED; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7C3AED; margin-top:0;">26. 📈 <?php echo esc_html__('Local GA4 Dashboard Integration', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('A special tab in the Ruxo SEO admin dashboard that uses the GA4 Data API to display traffic performance directly in the site panel.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Makes secure calls to the GA4 API on the configured numeric property ID, retrieving visitors, sessions, page views, conversions, top pages, and top traffic sources.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Add the numeric GA4 property ID in Settings -> Google Integration or Tracking & Ads.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Open the Ruxo SEO Dashboard and select the "Google Analytics 4" tab.', 'ruxoseo'); ?></p>
                    </div>

                    <!-- 27. Coloane Link-uri & Pagini Orfane -->
                    <div class="manual-item" style="border-left: 4px solid #7C3AED; background:#fff; padding:20px; margin-bottom:25px; border-top:1px solid #e5e5e5; border-right:1px solid #e5e5e5; border-bottom:1px solid #e5e5e5; border-radius: 4px;">
                        <h3 style="color:#7C3AED; margin-top:0;">27. 🧟 <?php echo esc_html__('Internal Links Analysis & Orphan Page Detection', 'ruxoseo'); ?></h3>
                        <p><strong><?php echo esc_html__('Description:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Shows the number of incoming links directly in the posts/pages lists and allows quick filtering of orphan pages.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How it works:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Uses a meta-key caching system (`_ruxoseo_incoming_links`) that recalculates automatically when posts are saved. Highlights pages with 0 links using the "Orphan 🧟" label.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('Configuration:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Active by default on the posts, pages, and WooCommerce products list screens.', 'ruxoseo'); ?></p>
                        <p><strong><?php echo esc_html__('How to Verify:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Go to the Posts list in admin and use the "Filter by incoming links" dropdown filter.', 'ruxoseo'); ?></p>
                    </div>

                </div>

            </div>

            <!-- TAB 3: ARCHITECTURE -->
            <div class="ruxoseo-tab-content" id="tab-architecture">
                <h2>⚙️ <?php echo esc_html__('Modular Architecture & Security', 'ruxoseo'); ?></h2>
                <div class="two-col-grid">
                    <div class="card">
                        <h3>🏗️ <?php echo esc_html__('Design Patterns', 'ruxoseo'); ?></h3>
                        <ul class="file-tree">
                            <li><strong>Factory Pattern (<code>AI_Factory</code>):</strong> <?php echo esc_html__('Complete abstraction of the AI provider (Gemini/OpenAI).', 'ruxoseo'); ?></li>
                            <li><strong>Strategy Pattern:</strong> <?php echo esc_html__('Different algorithms per content type.', 'ruxoseo'); ?></li>
                            <li><strong>Singleton:</strong> <?php echo esc_html__('Efficient management of API resources.', 'ruxoseo'); ?></li>
                            <li><strong>Observer Pattern:</strong> <?php echo esc_html__('WordPress hooks for extensibility.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>
                    <div class="card">
                        <h3>🛡️ <?php echo esc_html__('Defensive Security (5-Layers)', 'ruxoseo'); ?></h3>
                        <ol>
                            <li><strong>Nonce Verification:</strong> <?php echo esc_html__('Complete CSRF protection.', 'ruxoseo'); ?></li>
                            <li><strong>Capability Checks:</strong> <?php echo esc_html__('User capability checks.', 'ruxoseo'); ?></li>
                            <li><strong>IDOR Guard:</strong> <?php echo esc_html__('Direct object access protection (IDOR).', 'ruxoseo'); ?></li>
                            <li><strong>Data Sanitization:</strong> <?php echo esc_html__('XSS/SQLi prevention.', 'ruxoseo'); ?></li>
                            <li><strong>Key Encryption:</strong> <?php echo esc_html__('Encrypted AES-256 storage.', 'ruxoseo'); ?></li>
                        </ol>
                    </div>
                </div>

                <h3>📁 <?php echo esc_html__('File Structure', 'ruxoseo'); ?></h3>
                <div class="step-card">
                    <pre style="margin:0; font-size: 12px; line-height: 1.7;">ruxoseo/
├── admin/
│   ├── class-admin-menu.php          # Register WP Admin menus
│   ├── class-settings-page.php       # Settings page (all tabs)
│   ├── class-dashboard-page.php      # Dashboard analytics
│   ├── class-meta-box.php            # Product meta box (AI generator)
│   ├── class-geo-monitor.php         # GEO Monitor — AI audit + tracker (v14.1)
│   └── class-about-page.php          # Documentation (this file)
├── api/
│   ├── class-google-oauth.php        # Google OAuth2 authentication
│   ├── class-google-search-console.php  # GSC API client
│   ├── class-openai.php              # OpenAI API client
│   ├── class-gemini.php              # Google Gemini API client
│   ├── class-google-merchant.php     # Google Merchant Center sync
│   ├── class-bing-webmaster.php      # Bing Webmaster API
│   └── class-indexnow.php            # IndexNow protocol
├── features/
│   ├── class-seo-frontend.php        # Meta tags, OG, Twitter, canonical, hreflang
│   ├── class-schema-output.php       # JSON-LD Product/FAQ/LocalBusiness
│   ├── class-ga4-ecommerce.php       # GA4 Enhanced Ecommerce tracking
│   ├── class-image-sitemap.php       # XML image sitemap
│   ├── class-video-sitemap.php       # WooCommerce XML video sitemap
│   ├── class-llms-txt.php            # llms.txt + llms-full.txt (GEO)
│   ├── class-ai-context.php          # ai-context.txt + brand.json (GEO)
│   ├── class-breadcrumb-schema.php   # Automatic BreadcrumbList schema
│   ├── class-technical-seo.php       # Sitemap XML, robots.txt, 404 monitor
│   ├── class-redirect-manager.php    # 404 redirect manager
│   ├── class-rank-tracker.php        # Keyword Rank Tracker
│   ├── class-link-whisperer.php      # Internal Link Whisperer
│   ├── class-multi-keyword.php       # Secondary keywords + AI suggestions
│   ├── class-cornerstone.php         # Cornerstone content marking
│   └── class-webhook-manager.php     # POST webhooks (SSRF-safe)
├── generators/
│   ├── class-seo-generator.php       # Title/meta/description generator
│   ├── class-faq-generator.php       # FAQ Schema generator
│   └── class-image-optimizer.php     # Image ALT text generator
├── includes/
│   ├── class-plugin.php              # Main bootstrap
│   ├── class-ajax-handlers.php       # All AJAX handlers
│   ├── class-logger.php              # Logging system
│   └── class-installer.php           # Activation/deactivation/uninstall
├── security/
│   ├── class-encryption.php          # AES-256-CBC for API keys
│   ├── class-idor-guard.php          # Direct object access protection
│   ├── class-rate-limiter.php        # Rate limiting on AI endpoints
│   └── class-sanitizer.php           # Input sanitization + anti prompt-injection
├── uninstall.php                     # Full cleanup (tables, options, cron) + Multisite
└── traits/
    ├── trait-singleton.php           # Reusable Singleton trait
    └── trait-ajax-handler.php        # Nonce + centralized AJAX sanitization</pre>
                </div>
            </div>

            <!-- TAB 4: ANALYTICS -->
            <div class="ruxoseo-tab-content" id="tab-analytics">
                <h2>📈 <?php echo esc_html__('Google Search Console, GA4 & Data Mining', 'ruxoseo'); ?></h2>
                <div class="two-col-grid">
                    <div>
                        <h3><?php echo esc_html__('GSC Data Lifecycle', 'ruxoseo'); ?></h3>
                        <ul>
                            <li><strong><?php echo esc_html__('Ingestion:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Daily download of GSC data (Query, Clicks, CTR, Position).', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Cache:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Data stored in WordPress transients (6 hours).', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Analysis:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Calculation of 90-day trends.', 'ruxoseo'); ?></li>
                            <li><strong><?php echo esc_html__('Opportunities:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Identificare cuvinte cheie de pe "Pagina 2" (poz. 11-20).', 'ruxoseo'); ?></li>
                        </ul>
                    </div>
                    <div>
                        <h3><?php echo esc_html__('Algoritmul "Low Hanging Fruits"', 'ruxoseo'); ?></h3>
                        <ol>
                            <li><?php echo esc_html__('Extraction of queries with position 11-20 from GSC API.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('URL to post_id mapping via url_to_postid().', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Displayed in the Dashboard with a direct "Optimize" button.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Click → redirect to product editor for meta updates.', 'ruxoseo'); ?></li>
                        </ol>
                    </div>
                </div>

                <h3 style="margin-top: 30px;"><?php echo esc_html__('📊 GA4 Enhanced Ecommerce — Setup & Verification', 'ruxoseo'); ?></h3>
                <div class="two-col-grid">
                    <div class="card">
                        <h3><?php echo esc_html__('Setup Steps', 'ruxoseo'); ?></h3>
                        <ol>
                            <li><?php echo esc_html__('Go to Settings → Tracking & Ads.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Enter the Measurement ID (format G-XXXXXXXXXX).', 'ruxoseo'); ?><br>
                                <em><?php echo esc_html__('Find it in GA4 → Admin → Data Streams → Web Stream → Measurement ID.', 'ruxoseo'); ?></em></li>
                            <li><?php echo esc_html__('Enable "Exclude Administrators" for clean data.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Save settings.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Verify in browser → Inspect → Network → search for requests to google-analytics.com.', 'ruxoseo'); ?></li>
                        </ol>
                    </div>
                    <div class="card">
                        <h3><?php echo esc_html__('Verify Events in GA4', 'ruxoseo'); ?></h3>
                        <ol>
                            <li><?php echo esc_html__('Open Google Analytics → Reports → Realtime.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Navigate the site (product page, cart, checkout).', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Verify that events appear: view_item, add_to_cart, etc.', 'ruxoseo'); ?></li>
                            <li><?php echo esc_html__('Alternatively use the Chrome extension GA Debugger or GTM Preview.', 'ruxoseo'); ?></li>
                        </ol>
                        <p style="margin-top: 10px; padding: 10px; background: #fff8e5; border-left: 3px solid #f0b849; font-size: 13px;">
                            ⚠️ <strong><?php echo esc_html__('Note:', 'ruxoseo'); ?></strong> <?php echo esc_html__('GA4 events can have a 24-48h delay in standard reports. Use Realtime for immediate verification.', 'ruxoseo'); ?>
                        </p>
                    </div>
                </div>

                <h3 style="margin-top: 30px;"><?php echo esc_html__('🔗 Connect Google Search Console', 'ruxoseo'); ?></h3>
                <div class="step-card">
                    <ol style="margin: 0;">
                        <li><?php echo esc_html__('Go to Settings → Google Integration.', 'ruxoseo'); ?></li>
                        <li><?php echo esc_html__('Complete the Client ID and Client Secret in Google Cloud Console.', 'ruxoseo'); ?></li>
                        <li><?php echo esc_html__('Enable the required APIs: Search Console API and Google Analytics Reporting API.', 'ruxoseo'); ?></li>
                        <li><?php echo esc_html__('Click "Connect with Google" and authorize access.', 'ruxoseo'); ?></li>
                        <li><?php echo esc_html__('After connection, data appears in the Dashboard in max 6 hours (first cache).', 'ruxoseo'); ?></li>
                    </ol>
                </div>
            </div>

            <!-- TAB 5: DEBUG & LOGS -->
            <div class="ruxoseo-tab-content" id="tab-debug">
                <h2>🐞 <?php echo esc_html__('Diagnostic System & Logs', 'ruxoseo'); ?></h2>
                <p><?php echo esc_html__('This section is intended for debugging. Use it if you encounter issues with content generation or API integrations.', 'ruxoseo'); ?></p>

                <div class="two-col-grid">
                    <!-- System Status -->
                    <div class="card">
                        <h3>🖥 <?php echo esc_html__('System Status', 'ruxoseo'); ?></h3>
                        <table class="widefat striped">
                            <tbody>
                                <tr>
                                    <td><strong><?php echo esc_html__('PHP Version:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo esc_html(phpversion()); ?>
                                        <?php if (version_compare(phpversion(), '8.0', '<')): ?>
                                            <span style="color: #d63638;"><?php echo esc_html__('⚠ PHP 8.0+ recommended', 'ruxoseo'); ?></span>
                                        <?php else: ?>
                                            <span style="color: green;">✅</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('WordPress Version:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo esc_html(get_bloginfo('version')); ?></td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('Ruxo SEO Version:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo esc_html(defined('RUXOSEO_VERSION') ? RUXOSEO_VERSION : 'N/A'); ?></td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('WooCommerce:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo class_exists('WooCommerce')
                                        ? '<span style="color:green">✅ ' . esc_html(WC()->version) . '</span>'
                                        : '<span style="color:red">❌ ' . esc_html__('Not Installed', 'ruxoseo') . '</span>'; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('CURL Enabled:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo function_exists('curl_init')
                                        ? '<span style="color:green">✅ YES</span>'
                                        : '<span style="color:red">❌ NO — ' . esc_html__('required for API calls', 'ruxoseo') . '</span>'; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('MBString Enabled:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo extension_loaded('mbstring')
                                        ? '<span style="color:green">✅ YES</span>'
                                        : '<span style="color:red">❌ NO</span>'; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('Memory Limit:', 'ruxoseo'); ?></strong></td>
                                    <td><?php
                                        $mem = ini_get('memory_limit');
                                        $mem_mb = (int) $mem;
                                        echo esc_html($mem);
                                        if ($mem_mb > 0 && $mem_mb < 128) {
                                            echo ' <span style="color:#d63638;">' . esc_html__('⚠ Recommended minimum 128M', 'ruxoseo') . '</span>';
                                        }
                                    ?></td>
                                </tr>
                                <tr>
                                    <td><strong><?php echo esc_html__('Max Execution Time:', 'ruxoseo'); ?></strong></td>
                                    <td><?php echo esc_html(ini_get('max_execution_time')); ?>s
                                        <?php if ((int) ini_get('max_execution_time') < 60 && (int) ini_get('max_execution_time') !== 0): ?>
                                            <span style="color:#f0b849;"><?php echo esc_html__('⚠ Bulk processing might timeout', 'ruxoseo'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- API Connectivity -->
                    <div class="card">
                        <h3>🌐 <?php echo esc_html__('API Connectivity', 'ruxoseo'); ?></h3>
                        <p><?php echo esc_html__('Current status of configured integrations:', 'ruxoseo'); ?></p>
                        <ul class="check-list" id="api-status-list">
                            <li><strong><?php echo esc_html__('Google Search Console:', 'ruxoseo'); ?></strong>
                                <?php echo $gsc_connected
                                    ? '<span style="color:green">✅ ' . esc_html__('Connected', 'ruxoseo') . '</span>'
                                    : '<span style="color:#d63638;">❌ ' . esc_html__('Not connected — go to Settings → Google Integration', 'ruxoseo') . '</span>'; ?>
                            </li>
                            <li><strong><?php echo esc_html__('Google Analytics 4:', 'ruxoseo'); ?></strong>
                                <?php $ga_id = get_option('ruxoseo_ga_measurement_id', '');
                                if (empty($ga_id)) {
                                    $ga_id = get_option('ruxoseo_ga4_id', ''); // fallback
                                }
                                echo !empty($ga_id)
                                    ? '<span style="color:green">✅ ' . esc_html__('Active', 'ruxoseo') . ' (' . esc_html($ga_id) . ')</span>'
                                    : '<span style="color:#f0b849;">⚠ ' . esc_html__('Not set — go to Settings → Tracking & Ads', 'ruxoseo') . '</span>'; ?>
                            </li>
                            <li><strong><?php echo esc_html__('OpenAI API:', 'ruxoseo'); ?></strong>
                                <?php echo $openai_configured
                                    ? '<span style="color:green">✅ ' . esc_html__('Key configured', 'ruxoseo') . '</span>'
                                    : '<span style="color:#f0b849;">⚠ ' . esc_html__('Missing key — go to Settings → General', 'ruxoseo') . '</span>'; ?>
                            </li>
                            <li><strong><?php echo esc_html__('Google Gemini:', 'ruxoseo'); ?></strong>
                                <?php echo $gemini_configured
                                    ? '<span style="color:green">✅ ' . esc_html__('Key configured', 'ruxoseo') . '</span>'
                                    : '<span style="color:#f0b849;">⚠ ' . esc_html__('Missing key — go to Settings → General', 'ruxoseo') . '</span>'; ?>
                            </li>
                            <li><strong><?php echo esc_html__('IndexNow (Bing):', 'ruxoseo'); ?></strong>
                                <?php echo get_option('ruxoseo_indexnow_enabled', false)
                                    ? '<span style="color:green">✅ ' . esc_html__('Active', 'ruxoseo') . '</span>'
                                    : '<span style="color:gray;">○ ' . esc_html__('Disabled — go to Settings → Bing Webmaster', 'ruxoseo') . '</span>'; ?>
                            </li>
                        </ul>
                        <button type="button" class="button button-secondary" id="run-diagnostics" style="margin-top: 15px;">
                            🔄 <?php echo esc_html__('Run Full Diagnostics', 'ruxoseo'); ?>
                        </button>
                        <span id="diag-spinner" class="spinner"></span>
                        <div id="diag-results" style="margin-top: 15px; display: none;"></div>
                    </div>
                </div>

                <h3 style="margin-top: 30px;"><?php echo esc_html__('📄 System Error Logs', 'ruxoseo'); ?></h3>
                <div class="log-viewer-container">
                    <div class="log-actions" style="margin-bottom: 10px;">
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-ajax.php?action=ruxoseo_download_logs'), 'ruxoseo_debug')); ?>"
                            class="button button-secondary" target="_blank">⬇️ <?php echo esc_html__('Download Logs', 'ruxoseo'); ?></a>
                        <button type="button" class="button button-link-delete" id="clear-logs">🗑️ <?php echo esc_html__('Clear Logs', 'ruxoseo'); ?></button>
                        <span style="float:right; font-size:12px; color:#666;"><?php echo esc_html__('Showing the last 100 lines.', 'ruxoseo'); ?></span>
                    </div>

                    <?php
                    $logs = '';
                    if (class_exists('RuxoSEO\Includes\Logger')) {
                        $logger = \RuxoSEO\Includes\Logger::instance();
                        if (method_exists($logger, 'get_logs')) {
                            $logs = $logger->get_logs(100);
                        }
                    }
                    if (empty($logs)) {
                        $logs = esc_html__('No records in log. The system works normally.', 'ruxoseo');
                    }
                    ?>
                    <textarea readonly id="log-viewer"
                        style="width:100%; height:300px; font-family:monospace; font-size:12px; background:#f0f0f1; border:1px solid #ccc; padding:10px;"><?php echo esc_textarea($logs); ?></textarea>
                </div>


            </div>

            <!-- TAB 6: CHANGELOG -->
            <div class="ruxoseo-tab-content" id="tab-changelog">
                <h2>📜 <?php echo esc_html__('Version History & Updates', 'ruxoseo'); ?></h2>
                <p><?php echo esc_html__('The continuous evolution of the Ruxo SEO platform.', 'ruxoseo'); ?></p>

                <div class="changelog-timeline">

                    <!-- v16.2.6 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v16.2.6</span>
                            <span class="version-date"><?php echo esc_html__('July 2026', 'ruxoseo'); ?></span>
                            <span class="version-tag tag-current">CURRENT</span>
                        </div>
                        <ul class="change-list">
                            <li><span class="badge fix">FIX</span> <strong><?php echo esc_html__('Tab Switching:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Fixed tab switching in Settings, About, and the product Meta Box via filemtime cache-busting and defensive event delegation.', 'ruxoseo'); ?></li>
                            <li><span class="badge fix">FIX</span> <strong><?php echo esc_html__('Debug Diagnostics:', 'ruxoseo'); ?></strong> <?php echo esc_html__('The Run Full Diagnostics button now works with 11 real environment, API, and database checks.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('Standardized Text Domain:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Aligned to "ruxoseo" for WordPress.org compliance.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>

                    <!-- v16.2.0 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v16.2.0</span>
                            <span class="version-date"><?php echo esc_html__('July 2026', 'ruxoseo'); ?></span>
                            <span class="version-tag">STABLE</span>
                        </div>
                        <ul class="change-list">
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('Native WordPress 7.0 AI Client:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Support for configuring the AI provider once in Settings → Connectors, with automatic fallback to your own key on WP 6.x.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('AI Overview Monitor:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Detects the keywords where Google AI Overviews cannibalize clicks (stable impressions, declining CTR).', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('Multi-Keyword & Cornerstone:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Up to 5 secondary keywords per page with AI suggestions, plus Cornerstone content marking.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('CSV & Settings Import/Export:', 'ruxoseo'); ?></strong> <?php echo esc_html__('SEO metadata migration via CSV and configuration export/import (API keys excluded from export).', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('Video Sitemap & Webhook Manager:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Dedicated sitemap for products with video and POST webhooks to Zapier/Make with SSRF protection.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong><?php echo esc_html__('AI Revision History:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Every AI-generated field keeps a history with one-click restore.', 'ruxoseo'); ?></li>
                            <li><span class="badge fix">FIX</span> <strong><?php echo esc_html__('Security:', 'ruxoseo'); ?></strong> <?php echo esc_html__('Complete uninstall.php with Multisite support, per-key sanitization on import, and IDOR checks on revision restore.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>

                    <!-- v16.1.0 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v16.1.0</span>
                            <span class="version-date">26 Iunie 2026</span>
                            <span class="version-tag">STABLE</span>
                        </div>
                        <ul class="change-list">
                            <li><span class="badge new">NOU</span> <strong>Google Indexing API Instant Push:</strong> <?php echo esc_html__('Implementation of the official Google Indexing API that allows submitting new URLs directly into the Google index in under 5 minutes.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Bulk AI Metadata Generator:</strong> <?php echo esc_html__('A dashboard page where the user can select dozens or hundreds of posts/products that lack a Meta Title or Meta Description and automatically generate them in bulk with AI, based on the chosen tone (Professional, FOMO, Luxury, etc.).', 'ruxoseo'); ?></li>
                        </ul>
                    </div>

                    <!-- v16.0.0 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v16.0.0</span>
                            <span class="version-date">Iunie 2026</span>
                            <span class="version-tag">STABLE</span>
                        </div>
                        <ul class="change-list">
                            <li><span class="badge new">NOU</span> <strong>Automatic Redirects:</strong> <?php echo esc_html__('Automatic saving of old URLs when the slug or parent page changes.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Sitemaps Video &amp; News:</strong> <?php echo esc_html__('Virtual generation of dedicated XML sitemaps for Google Video and Google News.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Custom Schema Builder:</strong> <?php echo esc_html__('Visual builder directly in the SEO Meta Box for adding any type of JSON-LD schema.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Multiple Locations (Local SEO):</strong> <?php echo esc_html__('Virtual `ruxo_location` CPT for branches, franchises, and multiple locations, with dedicated structured data.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Dashboard GA4 Local:</strong> <?php echo esc_html__('A GA4 tab integrated directly into the main panel with live traffic statistics from Google Analytics 4.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Orphan Page Detection:</strong> <?php echo esc_html__('View the incoming internal links counter, highlight orphan pages (0 links), and quick-filter the list.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>

                    <!-- v15.0.0 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v15.0.0</span>
                            <span class="version-date">Mai 2026</span>
                            <span class="version-tag">STABLE</span>
                        </div>
                        <ul class="change-list">
                            <li><span class="badge new">NOU</span> <strong>GSC SEO Recommendations:</strong> <?php echo esc_html__('Integration with the Google Search Console API to identify pages in positions 11-20 (Low Hanging Fruits) and provide AI-optimized SEO recommendations.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Google Merchant Center Diagnostics:</strong> <?php echo esc_html__('Automatically retrieves product statuses from the feed directly into WordPress and fixes the reported errors (missing GTIN, invalid description) with the AI Quick Fix function.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Monitorizare PageSpeed & CWV:</strong> <?php echo esc_html__('Automatic weekly Core Web Vitals and PageSpeed audit on mobile and desktop for the homepage, shop, and top pages, with a visual history of 12 audits.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Nesting FAQ Schema:</strong> <?php echo esc_html__('AI FAQ generation and direct linking inside the Product Schema under the `subjectOf` property to ensure a clean format, preventing result duplication.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>

                    <!-- v14.1.0 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v14.1.0</span>
                            <span class="version-date">10 Aprilie 2026</span>
                            <span class="version-tag">STABLE</span>
                        </div>

                        <ul class="change-list">
                            <li><span class="badge new">NOU</span> <strong>GSC Rank Tracker:</strong> <?php echo esc_html__('Daily tracking of keywords via cron from GSC and history chart display.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>AI Link Whisperer:</strong> <?php echo esc_html__('Content scanning and automatic internal linking suggestions based on focus keywords.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>SEO Meta Box suport extins:</strong> <?php echo esc_html__('Now available on WordPress Pages, Blog Posts, and WooCommerce Categories.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>llms-full.txt:</strong> <?php echo esc_html__('Extended file with full product descriptions, specifications, attributes, ratings, and blog articles. 12h cache with automatic regeneration.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>AI Brand Context (ai-context.txt):</strong> <?php echo esc_html__('A brand identity file for AI engines — correct statements, confusion corrections, communication tone.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>brand.json:</strong> <?php echo esc_html__('Schema.org Organization in structured JSON format, read by advanced AI crawlers.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Schema BreadcrumbList:</strong> <?php echo esc_html__('Automatic JSON-LD on all pages — products, categories, posts, static pages, with a complete hierarchy.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>GEO Monitor Dashboard:</strong> <?php echo esc_html__('Dedicated panel with a GEO Score (0–100), a 12-signal audit, an AI mentions tracker, and a per-engine testing guide.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>

                    <!-- v6.2.0 -->
                    <div class="changelog-entry">
                        <div class="version-header">
                            <span class="version-number">v6.2.0</span>
                            <span class="version-date"><?php echo esc_html__('March 2026', 'ruxoseo'); ?></span>
                            <span class="version-tag">STABLE</span>
                        </div>
                        <ul class="change-list">
                            <li><span class="badge new">NOU</span> <strong>GA4 Enhanced Ecommerce:</strong> <?php echo esc_html__('Full tracking of WooCommerce events (view_item, add_to_cart, purchase, and others).', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Bulk AI Generation:</strong> <?php echo esc_html__('Bulk processing of products directly from the WooCommerce list.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Smart Queue System:</strong> <?php echo esc_html__('Avoids PHP timeouts through sequential asynchronous processing.', 'ruxoseo'); ?></li>
                            <li><span class="badge new">NOU</span> <strong>Local Business Schema:</strong> <?php echo esc_html__('Automatic JSON-LD on the homepage with the business data.', 'ruxoseo'); ?></li>
                            <li><span class="badge fix">FIX</span> <code>og:type</code> <?php echo esc_html__('invalid for taxonomies and products — corrected to website.', 'ruxoseo'); ?></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- STYLES -->
            

        <?php
        ?>

        <?php
        ?>

        </div><!-- END .wrap.ruxoseo-docs -->
        <?php
    }
}
