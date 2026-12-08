<?php

class StWelcome {

    private $whizzie_instance;

    public function __construct($whizzie_instance) {
        $this->whizzie_instance = $whizzie_instance;
    }

    public function render_stdi_main_welcome_page() { ?>
        <style>
            .stdi-welcome-wrap {
                max-width: 1100px;
                margin: 32px auto;
                padding: 0 20px;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif;
            }

            /* ---- Hero ---- */
            .stdi-hero {
                background: linear-gradient(135deg, #3B3664 0%, #2a2549 100%);
                border-radius: 14px;
                padding: 56px 60px;
                display: flex;
                align-items: center;
                gap: 48px;
                margin-bottom: 28px;
                overflow: hidden;
                position: relative;
            }
            .stdi-hero::before {
                content: '';
                position: absolute;
                top: -60px; right: -60px;
                width: 260px; height: 260px;
                background: rgba(255,223,115,.07);
                border-radius: 50%;
                pointer-events: none;
            }
            .stdi-hero::after {
                content: '';
                position: absolute;
                bottom: -80px; left: 40%;
                width: 320px; height: 320px;
                background: rgba(255,133,52,.06);
                border-radius: 50%;
                pointer-events: none;
            }
            .stdi-hero-text {
                flex: 1;
                position: relative;
                z-index: 1;
            }
            .stdi-hero-eyebrow {
                display: inline-block;
                background: rgba(255,223,115,.15);
                color: #FFDF73;
                font-size: 12px;
                font-weight: 700;
                letter-spacing: .08em;
                text-transform: uppercase;
                padding: 4px 12px;
                border-radius: 20px;
                margin-bottom: 16px;
            }
            .stdi-hero-text h1 {
                font-size: 36px;
                font-weight: 800;
                color: #fff;
                line-height: 1.2;
                margin: 0 0 14px;
            }
            .stdi-hero-text h1 span {
                color: #FFDF73;
            }
            .stdi-hero-text p {
                font-size: 15px;
                color: rgba(255,255,255,.7);
                line-height: 1.65;
                margin: 0 0 28px;
                max-width: 460px;
            }
            .stdi-hero-actions {
                display: flex;
                gap: 12px;
                flex-wrap: wrap;
            }
            .stdi-btn-primary {
                background: #FF8534 !important;
                color: #fff !important;
                font-size: 14px !important;
                font-weight: 700 !important;
                padding: 11px 24px !important;
                border-radius: 7px !important;
                text-decoration: none !important;
                border: none !important;
                display: inline-flex;
                align-items: center;
                gap: 7px;
                transition: background .2s, transform .15s !important;
                box-shadow: none !important;
                cursor: pointer;
            }
            .stdi-btn-primary:hover {
                background: #e6722a !important;
                transform: translateY(-1px);
                color: #fff !important;
            }
            .stdi-btn-ghost {
                background: rgba(255,255,255,.1) !important;
                color: #fff !important;
                font-size: 14px !important;
                font-weight: 600 !important;
                padding: 11px 22px !important;
                border-radius: 7px !important;
                text-decoration: none !important;
                border: 1px solid rgba(255,255,255,.25) !important;
                display: inline-flex;
                align-items: center;
                gap: 7px;
                transition: background .2s !important;
            }
            .stdi-btn-ghost:hover {
                background: rgba(255,255,255,.18) !important;
                color: #fff !important;
            }
            .stdi-hero-image {
                flex: 0 0 380px;
                position: relative;
                z-index: 1;
            }
            .stdi-hero-image img {
                width: 100%;
                height: auto;
                border-radius: 10px;
                box-shadow: 0 20px 60px rgba(0,0,0,.35);
            }

            /* ---- Stat pills ---- */
            .stdi-stats {
                display: flex;
                gap: 16px;
                margin-bottom: 28px;
                flex-wrap: wrap;
            }
            .stdi-stat-pill {
                background: #fff;
                border: 1px solid #DCDCDE;
                border-radius: 10px;
                padding: 18px 24px;
                flex: 1;
                min-width: 140px;
                text-align: center;
                box-shadow: 0 2px 8px rgba(59,54,100,.06);
            }
            .stdi-stat-pill strong {
                display: block;
                font-size: 26px;
                font-weight: 800;
                color: #3B3664;
                line-height: 1;
                margin-bottom: 4px;
            }
            .stdi-stat-pill span {
                font-size: 12px;
                color: #777;
                font-weight: 500;
            }

            /* ---- Quick-access cards ---- */
            .stdi-quick-cards {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 20px;
                margin-bottom: 28px;
            }
            .stdi-quick-card {
                background: #fff;
                border: 1px solid #DCDCDE;
                border-radius: 12px;
                padding: 28px 24px;
                text-decoration: none !important;
                display: flex;
                flex-direction: column;
                gap: 12px;
                transition: transform .2s, box-shadow .2s;
                box-shadow: 0 2px 8px rgba(59,54,100,.06);
                position: relative;
                overflow: hidden;
            }
            .stdi-quick-card::after {
                content: '';
                position: absolute;
                bottom: 0; left: 0; right: 0;
                height: 3px;
                background: #FF8534;
                transform: scaleX(0);
                transform-origin: left;
                transition: transform .25s ease;
            }
            .stdi-quick-card:hover {
                transform: translateY(-3px);
                box-shadow: 0 10px 28px rgba(59,54,100,.12);
            }
            .stdi-quick-card:hover::after {
                transform: scaleX(1);
            }
            .stdi-quick-card-icon {
                width: 44px; height: 44px;
                border-radius: 10px;
                display: flex; align-items: center; justify-content: center;
                font-size: 22px;
                flex-shrink: 0;
            }
            .stdi-qc-purple .stdi-quick-card-icon { background: rgba(59,54,100,.1); }
            .stdi-qc-orange .stdi-quick-card-icon { background: rgba(255,133,52,.12); }
            .stdi-qc-yellow .stdi-quick-card-icon { background: rgba(255,223,115,.25); }
            .stdi-quick-card-title {
                font-size: 15px;
                font-weight: 700;
                color: #3B3664;
                margin: 0;
            }
            .stdi-quick-card-desc {
                font-size: 13px;
                color: #777;
                line-height: 1.5;
                margin: 0;
                flex: 1;
            }
            .stdi-quick-card-arrow {
                font-size: 18px;
                color: #FF8534;
                align-self: flex-end;
                line-height: 1;
            }

            /* ---- Responsive ---- */
            @media (max-width: 960px) {
                .stdi-hero { flex-direction: column; padding: 40px 32px; }
                .stdi-hero-image { flex: none; width: 100%; max-width: 500px; }
                .stdi-quick-cards { grid-template-columns: 1fr 1fr; }
            }
            @media (max-width: 600px) {
                .stdi-hero { padding: 32px 24px; }
                .stdi-hero-text h1 { font-size: 26px; }
                .stdi-quick-cards { grid-template-columns: 1fr; }
                .stdi-stats { flex-direction: column; }
            }
        </style>

        <div class="stdi-welcome-wrap">

            <!-- Hero -->
            <div class="stdi-hero">
                <div class="stdi-hero-text">
                    <span class="stdi-hero-eyebrow"><?php esc_html_e('ST Demo Importer', 'st-demo-importer'); ?></span>
                    <h1><?php echo wp_kses(__('Import a <span>beautiful demo</span> in minutes', 'st-demo-importer'), array('span' => array())); ?></h1>
                    <p><?php esc_html_e('Set up your WordPress site with professionally designed demo content — pages, posts, images, widgets and settings — all with a single click.', 'st-demo-importer'); ?></p>
                    <div class="stdi-hero-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=stdemoimporter-wizard')); ?>" class="stdi-btn-primary">
                            <span class="dashicons dashicons-download" style="font-size:16px;width:16px;height:16px;margin-top:1px;"></span>
                            <?php esc_html_e('Import Demo Content', 'st-demo-importer'); ?>
                        </a>
                        <a href="https://striviothemes.com/product/wordpress-theme-bundle/" target="_blank" rel="noopener noreferrer" class="stdi-btn-ghost">
                            <?php esc_html_e('Buy Bundle', 'st-demo-importer'); ?>
                        </a>
                    </div>
                </div>
                <div class="stdi-hero-image">
                    <img src="<?php echo esc_url(STDI_URL . 'theme-wizard/assets/images/welcome.png'); ?>" alt="<?php esc_attr_e('ST Demo Importer', 'st-demo-importer'); ?>">
                </div>
            </div>

            <!-- Stats -->
            <div class="stdi-stats">
                <div class="stdi-stat-pill">
                    <strong>1-Click</strong>
                    <span><?php esc_html_e('Demo Import', 'st-demo-importer'); ?></span>
                </div>
                <div class="stdi-stat-pill">
                    <strong>50+</strong>
                    <span><?php esc_html_e('Premium Themes', 'st-demo-importer'); ?></span>
                </div>
                <div class="stdi-stat-pill">
                    <strong>Free</strong>
                    <span><?php esc_html_e('Themes Available', 'st-demo-importer'); ?></span>
                </div>
                <div class="stdi-stat-pill">
                    <strong>Elementor</strong>
                    <span><?php esc_html_e('Compatible', 'st-demo-importer'); ?></span>
                </div>
            </div>

            <!-- Quick Access -->
            <div class="stdi-quick-cards">
                <a href="<?php echo esc_url(admin_url('admin.php?page=stdemoimporter-wizard')); ?>" class="stdi-quick-card stdi-qc-purple">
                    <div class="stdi-quick-card-icon">🚀</div>
                    <p class="stdi-quick-card-title"><?php esc_html_e('Demo Importer', 'st-demo-importer'); ?></p>
                    <p class="stdi-quick-card-desc"><?php esc_html_e('Run the setup wizard to import demo content for your active theme instantly.', 'st-demo-importer'); ?></p>
                    <span class="stdi-quick-card-arrow">→</span>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=stdi_premium_templates_submenu')); ?>" class="stdi-quick-card stdi-qc-orange">
                    <div class="stdi-quick-card-icon">⭐</div>
                    <p class="stdi-quick-card-title"><?php esc_html_e('Premium Themes', 'st-demo-importer'); ?></p>
                    <p class="stdi-quick-card-desc"><?php esc_html_e('Browse our collection of professionally crafted premium WordPress themes.', 'st-demo-importer'); ?></p>
                    <span class="stdi-quick-card-arrow">→</span>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=stdi_free_templates_submenu')); ?>" class="stdi-quick-card stdi-qc-yellow">
                    <div class="stdi-quick-card-icon">🎨</div>
                    <p class="stdi-quick-card-title"><?php esc_html_e('Free Themes', 'st-demo-importer'); ?></p>
                    <p class="stdi-quick-card-desc"><?php esc_html_e('Explore free themes from our catalogue — install and activate with one click.', 'st-demo-importer'); ?></p>
                    <span class="stdi-quick-card-arrow">→</span>
                </a>
            </div>

        </div>
    <?php }
}
