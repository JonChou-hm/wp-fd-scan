<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
$oaib_used      = OAIB_Counter::used();
$oaib_period    = OAIB_Counter::current_period();
$oaib_has_key   = (bool) get_option( 'oaib_openai_api_key' );
?>
<div class="wrap oaib-wrap">
    <div class="oaib-page-title"><h1>MrNiche Autoblogger AI</h1></div>
    <p class="oaib-subtitle">v<?php echo esc_html( OAIB_VERSION ); ?> — Generate AI-powered blog articles using your own OpenAI API key.</p>

    <div class="oaib-cards cols-3" style="margin-bottom:24px">
        <div class="oaib-card oaib-card-accent" style="text-align:center">
            <div style="font-size:11px;text-transform:uppercase;color:#666;font-weight:700;letter-spacing:.5px">Articles This Month</div>
            <div style="font-size:42px;font-weight:800;line-height:1;margin:10px 0;color:#4f46e5"><?php echo esc_html( $oaib_used ); ?></div>
            <div style="font-size:12px;color:#888">generated · resets <?php echo esc_html( gmdate( 'M Y', strtotime( $oaib_period . '-01 +1 month' ) ) ); ?></div>
        </div>

        <div class="oaib-card" style="text-align:center">
            <div style="font-size:11px;text-transform:uppercase;color:#666;font-weight:700;letter-spacing:.5px">API Status</div>
            <div style="font-size:24px;margin:14px 0;color:<?php echo esc_attr( $oaib_has_key ? '#16a34a' : '#dc2626' ); ?>">
                <?php echo esc_html( $oaib_has_key ? '✅ OpenAI Connected' : '❌ OpenAI Not Connected' ); ?>
            </div>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=mrniche-autoblogger-ai-api' ) ); ?>" class="oaib-btn oaib-btn-ghost" style="font-size:12px"><?php echo esc_html( $oaib_has_key ? 'Manage API Key' : 'Add API Key →' ); ?></a>
        </div>

        <div class="oaib-card oaib-card-accent" style="text-align:center;background:linear-gradient(135deg,rgba(79,70,229,.06),rgba(6,182,212,.06))">
            <div style="font-size:11px;text-transform:uppercase;color:#666;font-weight:700;letter-spacing:.5px">Upgrade</div>
            <div style="font-size:18px;font-weight:700;margin:12px 0">Pro adds AutoPilot, multi-pass writing, humanizer</div>
            <a href="<?php echo esc_url( OAIB_PRO_URL ); ?>" target="_blank" rel="noopener" class="oaib-btn oaib-btn-primary" style="font-size:13px">See Pro Features →</a>
        </div>
    </div>

    <div class="oaib-cards cols-2">
        <div class="oaib-card">
            <h2>Quick Start</h2>
            <ol style="font-size:14px;line-height:1.9;padding-left:20px;margin:0">
                <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=mrniche-autoblogger-ai-api' ) ); ?>"><strong>Add your OpenAI API key</strong></a> — get one at <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">platform.openai.com/api-keys</a></li>
                <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=mrniche-autoblogger-ai-manual' ) ); ?>"><strong>Generate article titles</strong></a> for one of your WordPress categories</li>
                <li>Pick titles, optionally add a content brief, and publish — drafts, scheduled, or live</li>
            </ol>
        </div>

        <div class="oaib-card">
            <h2>What this version does</h2>
            <ul style="font-size:13px;line-height:1.9;padding-left:20px;margin:0">
                <li>Single-pass article writing (~800–1,200 words)</li>
                <li>Editable prompts (Prompt Studio)</li>
                <li>Optional AI featured image (gpt-image-1)</li>
                <li>Basic Article JSON-LD schema</li>
                <li>Manual title generation per category</li>
            </ul>
            <p style="margin:14px 0 0;font-size:12px;color:#888">Pro adds multi-pass writing, the humanizer, AutoPilot scheduling, SEO injection, internal linking, FAQ schema, queue system, writing-style profiles and webhooks at <a href="<?php echo esc_url( OAIB_PRO_URL ); ?>" target="_blank" rel="noopener">wpaiautoblogger.com</a>.</p>
        </div>
    </div>

    <?php OAIB_Admin::upgrade_banner(); ?>
</div>
