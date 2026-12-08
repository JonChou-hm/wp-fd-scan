<?php
    // Replace legacy layout with AI-themed cards
    ?>
<div class="wrap logichop-ai">
    <style>
        .logichop-ai .lh-card { border:1px solid rgba(16,24,40,.08); background:#fff; border-radius:12px; box-shadow:0 6px 20px rgba(2,6,23,.05); padding:14px; margin:12px 0; }
        .logichop-ai h2.lh-title { margin:8px 0 10px; font-size:16px; color:#334155; }
        .logichop-ai .lh-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(260px,1fr)); gap:12px; }
        .logichop-ai .lh-kv { display:flex; justify-content:space-between; gap:12px; align-items:center; border:1px dashed rgba(16,24,40,.06); border-radius:10px; padding:10px 12px; background:#fafbff; }
    </style>

    <div class="lh-card">
        <h2 class="lh-title"><?php echo esc_html__('Quick Start', 'logichop'); ?></h2>
        <ul style="margin:0 0 0 18px; color:#475569; list-style: disc;">
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947519-famous-five-minute-quick-start-guide/?ref=plugin" target="_blank"><?php echo esc_html__('View the Logic Hop 5‑Minute Quick Start Guide.', 'logichop'); ?></a></li>
			</ul>
    </div>

    <div class="lh-card">
        <h2 class="lh-title"><?php echo esc_html__('Documentation', 'logichop'); ?></h2>
        <ul style="margin:0 0 0 18px; color:#475569; list-style: disc;">
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947521-how-to-configure-logic-hop/?ref=plugin" target="_blank"><?php echo esc_html__('How to Install & Configure Logic Hop', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947530-logic-hop-conditions/?ref=plugin" target="_blank"><?php echo esc_html__('How to Create Logic Hop Conditions', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947532-logic-hop-goals/?ref=plugin" target="_blank"><?php echo esc_html__('How to Create Logic Hop Goals', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947557-logic-hop-for-pages-posts/?ref=plugin" target="_blank"><?php echo esc_html__('Using Logic Hop with Pages & Posts', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947534-logic-tags/?ref=plugin" target="_blank"><?php echo esc_html__('Working with Logic Tags', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947696-conditional-widgets/?ref=plugin" target="_blank"><?php echo esc_html__('Using Logic Hop with Widgets', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947700-logic-hop-conditional-css/?ref=plugin" target="_blank"><?php echo esc_html__('Using Logic Hop as Conditional CSS', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947527-logic-hop-caching/?ref=plugin" target="_blank"><?php echo esc_html__('Using Logic Hop with Cache Plugins', 'logichop'); ?></a></li>
            <li><a href="https://logichop.freshdesk.com/support/solutions/articles/80000947718-condition-type-operator-reference/?ref=plugin" target="_blank"><?php echo esc_html__('Condition Type & Operator Reference', 'logichop'); ?></a></li>
			</ul>
    </div>

    <div class="lh-card">
        <h2 class="lh-title"><?php echo esc_html__('Logic Hop Conditions — Quick Guide', 'logichop'); ?></h2>
        <ul style="margin:0 0 0 18px; color:#475569; list-style: disc;">
            <li><strong><?php echo esc_html__('Overview', 'logichop'); ?></strong> — <?php echo esc_html__('Conditions are questions answered true/false to drive what content shows or when goals fire.', 'logichop'); ?></li>
            <li><strong><?php echo esc_html__('Anatomy', 'logichop'); ?></strong> — <?php echo esc_html__('Title & Description, Conditional Statements (Types + Operators + Values), Logic Tags, Slug, optional Conditional CSS.', 'logichop'); ?></li>
            <li><strong><?php echo esc_html__('Create a Condition', 'logichop'); ?></strong> — <?php echo esc_html__('Add new → enter Title/Description → choose Type, Operator, Value → Publish.', 'logichop'); ?></li>
            <li><strong><?php echo esc_html__('Multi‑Statement', 'logichop'); ?></strong> — <?php echo esc_html__('Add multiple blocks combined with And/Or to require all or any statements to be true.', 'logichop'); ?></li>
            <li><strong><?php echo esc_html__('Evaluate with JavaScript', 'logichop'); ?></strong> — <code>logichop_condition('slug', onTrue, onFalse)</code></li>
            <li><strong><?php echo esc_html__('Evaluate with PHP', 'logichop'); ?></strong> — <code>$logichop-&gt;get_condition('slug')</code></li>
            <li><strong><?php echo esc_html__('Delete', 'logichop'); ?></strong> — <?php echo esc_html__('From the Conditions list, use Trash under the item.', 'logichop'); ?></li>
        </ul>
        <p style="margin:8px 0 0;">
            <a href="https://logichop.com/docs/logic-hop-conditions" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Read the full Conditions documentation', 'logichop'); ?></a>
        </p>
    </div>

    <?php
    $options = get_option('logichop-settings');
    $theme   = wp_get_theme();
  $hosting = '';

	if ( $this->is_pantheon() ) {
		$hosting = '<li><strong>Hosting Provider:</strong> Pantheon</li>';
	}
	if ( $this->is_wpengine() ) {
		$hosting = '<li><strong>Hosting Provider:</strong> WPEngine</li>';
	}
    ?>
    <div class="lh-card">
        <h2 class="lh-title"><?php echo esc_html__('Configuration', 'logichop'); ?></h2>
        <div class="lh-grid">
            <div class="lh-kv"><strong><?php echo esc_html__('WordPress Domain:', 'logichop'); ?></strong><span><?php echo esc_html( isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '' ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('Domain Name:', 'logichop'); ?></strong><span><?php echo esc_html( (isset($options['domain']) && $options['domain']) ? $options['domain'] : __('Not Set', 'logichop') ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('WordPress Version:', 'logichop'); ?></strong><span><?php echo esc_html( $wp_version ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('PHP Version:', 'logichop'); ?></strong><span><?php echo esc_html( PHP_VERSION ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('Logic Hop Version:', 'logichop'); ?></strong><span><?php echo esc_html( $this->version ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('License/API Key:', 'logichop'); ?></strong><span><?php echo esc_html( (isset($options['api_key']) && $options['api_key']) ? $options['api_key'] : __('Disabled', 'logichop') ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('Cookie TTL:', 'logichop'); ?></strong><span><?php echo esc_html( isset($options['cookie_ttl']) ? $options['cookie_ttl'] : __('Not Set', 'logichop') ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('JavaScript Referrer:', 'logichop'); ?></strong><span><?php echo esc_html( isset($options['ajax_referrer']) ? $options['ajax_referrer'] : __('Not Set', 'logichop') ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('Cache Enabled:', 'logichop'); ?></strong><span><?php echo esc_html( (defined('WP_CACHE') && WP_CACHE) ? __('Enabled', 'logichop') : __('Disabled', 'logichop') ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('JavaScript Mode:', 'logichop'); ?></strong><span><?php echo esc_html( ($this->logic->js_tracking()) ? __('Enabled', 'logichop') : __('Disabled', 'logichop') ); ?></span></div>
            <?php if (defined('WP_CACHE') && WP_CACHE && !$this->logic->js_tracking()): ?>
                <div class="lh-kv"><strong><?php echo esc_html__('Note:', 'logichop'); ?></strong><span><?php echo esc_html__('Cache is enabled: JavaScript Tracking is recommended.', 'logichop'); ?></span></div>
            <?php endif; ?>
            <?php $theme = function_exists('wp_get_theme') ? wp_get_theme() : null; ?>
            <div class="lh-kv"><strong><?php echo esc_html__('Theme:', 'logichop'); ?></strong><span><?php echo esc_html( $theme ? sprintf('%s, %s', $theme->Name, $theme->Version) : '-' ); ?></span></div>
            <div class="lh-kv"><strong><?php echo esc_html__('Plugins:', 'logichop'); ?></strong><span><?php echo wp_kses_post( $this->get_active_plugins(true) ); ?></span></div>
            <?php if ( $this->is_pantheon() ): ?>
                <div class="lh-kv"><strong><?php echo esc_html__('Hosting Provider:', 'logichop'); ?></strong><span>Pantheon</span></div>
            <?php elseif ( $this->is_wpengine() ): ?>
                <div class="lh-kv"><strong><?php echo esc_html__('Hosting Provider:', 'logichop'); ?></strong><span>WPEngine</span></div>
            <?php endif; ?>
        </div>
    </div>
</div>
