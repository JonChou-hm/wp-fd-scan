<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_Help {

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        ?>
        <div class="wrap cps-wrap">
            <h1><span class="dashicons dashicons-search"></span> <?php echo esc_html( FPFHACD_PLUGIN_NAME ); ?></h1>
            <?php FPFHACD_Tabs::render( 'help' ); ?>

            <div class="cps-help-grid">

                <div class="cps-card">
                    <h2>What this plugin does</h2>
                    <p>WP Phrase Scanner searches your entire site &mdash; including Elementor content stored in page meta &mdash; for <strong>any exact text you specify</strong>. It ships with a built-in list of AI artifact signatures, but it works for far more than cleanup.</p>
                    <p>A common problem it solves: when content is copied from AI chat tools like ChatGPT or Claude and pasted into WordPress, hidden HTML attributes and CSS classes come along for the ride (for example <code>data-testid</code>, <code>conversation-turn</code>, or <code>font-claude-response-body</code>). These are invisible to visitors but readable by search engines, where they can signal unedited machine-generated content and hurt SEO.</p>
                </div>

                <div class="cps-card">
                    <h2>Common use cases</h2>
                    <ul>
                        <li><strong>AI artifact removal</strong> &mdash; catch ChatGPT/Claude HTML pasted into pages.</li>
                        <li><strong>Misspellings</strong> &mdash; find a typo a team member keeps making (e.g. <code>trafic</code>).</li>
                        <li><strong>Brand standardisation</strong> &mdash; locate every "Stag Rentals" to change to "Stag Power Rentals".</li>
                        <li><strong>Brand removal</strong> &mdash; find and strip a competitor or old brand name across the site.</li>
                        <li><strong>Security spot-checks</strong> &mdash; search for suspicious words (e.g. <code>casino</code>) that may signal a hack or spam injection.</li>
                        <li><strong>Compliance</strong> &mdash; locate any phrase you are not allowed to publish.</li>
                    </ul>
                </div>

                <div class="cps-card">
                    <h2>How to run a scan</h2>
                    <ol>
                        <li>Open the <strong>Settings</strong> tab.</li>
                        <li>Review the phrase checklist and add any custom phrases.</li>
                        <li>Make sure <strong>Scan Elementor / Meta content</strong> is enabled.</li>
                        <li>Click <strong>Save Settings</strong> &mdash; changes only apply once saved.</li>
                        <li>Click <strong>Run Scan Now</strong> and watch the progress bar.</li>
                    </ol>
                </div>

                <div class="cps-card">
                    <h2>Reading the results</h2>
                    <ul>
                        <li><strong>By Page</strong> &mdash; one row per affected page, all phrases combined. Best for a clean-up list.</li>
                        <li><strong>By Phrase</strong> &mdash; one row per phrase, showing how many pages contain it.</li>
                        <li><strong>Individual Matches</strong> &mdash; one row per occurrence, for precise auditing.</li>
                    </ul>
                    <p>Use the per-row <strong>Rescan</strong> button after editing a page to confirm it is clean &mdash; clean pages drop off the list.</p>
                </div>

            </div>

            <?php FPFHACD_Support::render_box(); ?>
        </div>
        <?php
    }

    public static function render_support() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        ?>
        <div class="wrap cps-wrap">
            <h1><span class="dashicons dashicons-search"></span> <?php echo esc_html( FPFHACD_PLUGIN_NAME ); ?></h1>
            <?php FPFHACD_Tabs::render( 'support' ); ?>

            <div class="cps-card" style="max-width:720px;">
                <h2>Get Support from Medium Interactive</h2>
                <p>This plugin is built and maintained by <strong>Medium Interactive</strong>, a digital marketing and SEO agency. If you have a question, found a bug, or want a new feature, get in touch through our contact page and a real person will help.</p>
                <p><a href="<?php echo esc_url( FPFHACD_Support::CONTACT_URL ); ?>" target="_blank" class="button button-primary button-hero">Contact Medium Interactive</a></p>
                <p class="description">We use this plugin daily across our own client sites, so feedback directly shapes its roadmap.</p>
            </div>

            <?php FPFHACD_Support::render_box(); ?>
        </div>
        <?php
    }
}