<?php
if (! defined('ABSPATH')) {
    exit;
}
?>
    <section class="maildroppa-box maildroppa-report" data-subscriber-report aria-labelledby="maildroppa-report-title">
        <div class="maildroppa-report-heading">
            <div>
                <h2 id="maildroppa-report-title"><?php echo esc_html__('Subscriber history — last 30 days', 'maildroppa'); ?></h2>
                <p class="description"><?php echo esc_html__('Entire Maildroppa account', 'maildroppa'); ?></p>
            </div>
            <span class="maildroppa-report-legend"><?php echo esc_html__('Confirmed subscribers', 'maildroppa'); ?></span>
        </div>
        <p data-report-loading role="status"><?php echo esc_html__('Loading...', 'maildroppa'); ?></p>
        <p data-report-error role="alert" hidden><?php echo esc_html__('The subscriber report could not be loaded.', 'maildroppa'); ?></p>
        <p data-report-empty hidden><?php echo esc_html__('No report data for this period.', 'maildroppa'); ?></p>
        <div data-report-content hidden>
            <div class="maildroppa-report-chart" data-report-chart></div>
            <div class="maildroppa-report-dates" data-report-dates aria-hidden="true"></div>
            <p class="maildroppa-report-value" data-report-value aria-live="polite"></p>
            <p class="description"><span><?php echo esc_html__('As of', 'maildroppa'); ?></span> <time data-report-updated></time></p>
            <details>
                <summary><?php echo esc_html__('View data', 'maildroppa'); ?></summary>
                <table class="widefat striped">
                    <thead><tr><th scope="col"><?php echo esc_html__('Date', 'maildroppa'); ?></th><th scope="col"><?php echo esc_html__('Confirmed subscribers', 'maildroppa'); ?></th></tr></thead>
                    <tbody data-report-rows></tbody>
                </table>
            </details>
        </div>
    </section>
