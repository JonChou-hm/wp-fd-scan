<?php
/**
 * Frontend Shortcodes and Oxygen Builder Components
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Shortcodes {

    public static function init(): void {
        // Primary Shotgun Golf Pro Shortcodes
        add_shortcode('shotgun_pro', [__CLASS__, 'render_full_page']);
        add_shortcode('shotgun_pro_tournament', [__CLASS__, 'render_full_page']);
        add_shortcode('shotgun_pro_kiosk', [__CLASS__, 'render_frontend_dashboard']);
        add_shortcode('shotgun_pro_dashboard', [__CLASS__, 'render_frontend_dashboard']);
        add_shortcode('shotgun_pro_packages', [__CLASS__, 'render_packages_grid']);
        add_shortcode('shotgun_pro_sponsors', [__CLASS__, 'render_sponsors']);
        add_shortcode('shotgun_pro_leaderboard', [__CLASS__, 'render_awards_leaderboard']);
        add_shortcode('shotgun_pro_agenda', [__CLASS__, 'render_agenda_location']);

        // Legacy Aliases (100% backward compatibility with existing pages)
        add_shortcode('golf_tournament_page', [__CLASS__, 'render_full_page']);
        add_shortcode('golf_tournament_hero', [__CLASS__, 'render_hero']);
        add_shortcode('golf_packages_grid', [__CLASS__, 'render_packages_grid']);
        add_shortcode('golf_sponsors', [__CLASS__, 'render_sponsors']);
        add_shortcode('golf_agenda_location', [__CLASS__, 'render_agenda_location']);
        add_shortcode('golf_awards_leaderboard', [__CLASS__, 'render_awards_leaderboard']);
        add_shortcode('golf_registration_modal', [__CLASS__, 'render_registration_modal']);
        add_shortcode('golf_tournament_dashboard', [__CLASS__, 'render_frontend_dashboard']);
        add_shortcode('golf_operations_dashboard', [__CLASS__, 'render_frontend_dashboard']);
        add_shortcode('golf_kiosk', [__CLASS__, 'render_frontend_dashboard']);

        // Automatically render tournament template on single golf_event permalink
        add_filter('the_content', [__CLASS__, 'filter_single_event_content']);
    }

    public static function filter_single_event_content(string $content): string {
        if (is_singular('golf_event')) {
            return self::render_full_page(['id' => get_the_ID()]);
        }
        return $content;
    }

    /**
     * Master All-in-One Tournament Page Shortcode
     */
    public static function render_full_page(array $atts = []): string {
        wp_enqueue_style('shotgun-golf-pro-frontend');
        wp_enqueue_script('shotgun-golf-pro-frontend');

        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            return '<div class="golf-notice">No upcoming golf tournament currently scheduled. Please check back soon!</div>';
        }

        $status = get_post_meta($event_id, '_golf_event_status', true);

        ob_start();
        ?>
        <div class="golf-tournament-container" data-event-id="<?php echo esc_attr($event_id); ?>">
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo self::render_hero(['id' => $event_id]); ?>

            <?php if ($status === 'completed'): ?>
                <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php echo self::render_awards_leaderboard(['id' => $event_id]); ?>
            <?php endif; ?>

            <section class="golf-section golf-sponsorships-section" id="register">
                <div class="golf-wrapper">
                    <div class="golf-section-header">
                        <span class="golf-eyebrow">Play & Partner</span>
                        <h2 class="golf-title">Tournament Registration & Sponsorship Packages</h2>
                        <p class="golf-subtitle">Every sponsorship tier directly benefits the community initiatives and youth development programs of the foundation.</p>
                    </div>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php echo self::render_packages_grid(['id' => $event_id]); ?>
                </div>
            </section>

            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo self::render_sponsors(['id' => $event_id]); ?>
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo self::render_agenda_location(['id' => $event_id]); ?>
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo self::render_registration_modal(['id' => $event_id]); ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Hero Section
     */
    public static function render_hero(array $atts = []): string {
        wp_enqueue_style('shotgun-golf-pro-frontend');
        wp_enqueue_script('shotgun-golf-pro-frontend');

        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) return '';

        $title      = get_the_title($event_id);
        $date_str   = get_post_meta($event_id, '_golf_event_date', true);
        $time_str   = get_post_meta($event_id, '_golf_event_time', true) ?: '09:00';
        $course     = get_post_meta($event_id, '_golf_course_name', true) ?: 'Chapel Hills Golf Course';
        $stats      = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $givelify   = get_post_meta($event_id, '_golf_givelify_url', true);
        $status     = get_post_meta($event_id, '_golf_event_status', true);
        $org_logo    = WP_Charity_Golf_CPT::get_organization_logo($event_id);
        $org_name    = WP_Charity_Golf_CPT::get_organization_name($event_id);
        $hero_bg_cfg = WP_Charity_Golf_CPT::get_hero_background_config($event_id);
        $hero_bg_url = $hero_bg_cfg['bg_url'];
        $hero_op     = max(0.40, min(0.85, round($hero_bg_cfg['opacity'] / 100, 2)));
        $hero_op_end = max(0.35, round($hero_op - 0.06, 2));
        $hero_style  = !empty($hero_bg_url)
            ? sprintf('background-image: url(\'%s\'); background-size: cover; background-position: center;', esc_url($hero_bg_url))
            : '';
        $overlay_style = !empty($hero_bg_url)
            ? sprintf('background: linear-gradient(135deg, rgba(14, 46, 28, %.2f), rgba(15, 23, 42, %.2f));', $hero_op, $hero_op_end)
            : '';
        $cobrand_html = WP_Charity_Golf_CPT::render_cobrand_lockup($event_id, 'hero');
        $timestamp  = $date_str ? strtotime($date_str . ' ' . $time_str) : 0;
        $formatted_date = $date_str ? gmdate('l, F j, Y', strtotime($date_str)) : 'Date To Be Announced';

        ob_start();
        ?>
        <section class="golf-hero"<?php echo $hero_style ? ' style="' . esc_attr($hero_style) . '"' : ''; ?>>
            <div class="golf-hero-overlay"<?php echo $overlay_style ? ' style="' . esc_attr($overlay_style) . '"' : ''; ?>></div>
            <div class="golf-wrapper golf-hero-content">
                <?php if (!empty($cobrand_html)): ?>
                    <?php echo $cobrand_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
                <div class="golf-badge-pill">Annual Charity Golf Classic</div>
                <h1 class="golf-hero-title"><?php echo esc_html($title); ?></h1>
                
                <div class="golf-hero-meta">
                    <div class="golf-meta-item">
                        <svg class="golf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        <span><?php echo esc_html($formatted_date); ?></span>
                    </div>
                    <div class="golf-meta-item">
                        <svg class="golf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                        <span><?php echo esc_html($course); ?></span>
                    </div>
                </div>

                <?php if ($timestamp > time() && $status === 'upcoming'): ?>
                    <div class="golf-countdown" data-countdown="<?php echo esc_attr(gmdate('c', $timestamp)); ?>">
                        <div class="golf-countdown-item"><span class="golf-cd-num" id="cd-days">00</span><span class="golf-cd-label">Days</span></div>
                        <div class="golf-countdown-item"><span class="golf-cd-num" id="cd-hours">00</span><span class="golf-cd-label">Hours</span></div>
                        <div class="golf-countdown-item"><span class="golf-cd-num" id="cd-mins">00</span><span class="golf-cd-label">Mins</span></div>
                        <div class="golf-countdown-item"><span class="golf-cd-num" id="cd-secs">00</span><span class="golf-cd-label">Secs</span></div>
                    </div>
                <?php endif; ?>

                <div class="golf-hero-actions">
                    <?php if ($stats['is_sold_out']): ?>
                        <button type="button" class="golf-btn golf-btn-accent golf-btn-open-waitlist" data-event-id="<?php echo esc_attr($event_id); ?>" data-package-id="" data-package-name="Standby Golfer" data-players="1"><?php esc_html_e('Join Official Waitlist', 'shotgun-golf-pro'); ?></button>
                        <a href="#register" class="golf-btn golf-btn-primary"><?php esc_html_e('Sponsor Event', 'shotgun-golf-pro'); ?></a>
                    <?php else: ?>
                        <a href="#register" class="golf-btn golf-btn-primary"><?php esc_html_e('Register or Sponsor', 'shotgun-golf-pro'); ?></a>
                    <?php endif; ?>

                    <?php if (!empty($givelify)): ?>
                        <a href="<?php echo esc_url($givelify); ?>" target="_blank" rel="noopener noreferrer" class="golf-btn golf-btn-outline">
                            Donate on Givelify
                        </a>
                    <?php endif; ?>
                    
                    <a href="#agenda" class="golf-btn golf-btn-ghost">View Agenda & Course</a>
                </div>

                <!-- Registration Capacity Status Bar -->
                <div class="golf-cap-indicator">
                    <div class="golf-cap-text">
                        <span><strong><?php echo esc_html($stats['total_players']); ?></strong> registered of <strong><?php echo esc_html($stats['player_cap']); ?></strong> player capacity</span>
                        <span><?php echo esc_html($stats['available_slots']); ?> spots remaining</span>
                    </div>
                    <div class="golf-cap-track">
                        <?php $pct = min(100, round(($stats['total_players'] / max(1, $stats['player_cap'])) * 100)); ?>
                        <div class="golf-cap-fill" style="width: <?php echo esc_attr($pct); ?>%;"></div>
                    </div>
                </div>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     * Packages & Sponsorship Tiers Grid
     */
    public static function render_packages_grid(array $atts = []): string {
        $event_id   = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        $packages   = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $stats      = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $reg_closed = WP_Charity_Golf_CPT::is_registration_closed($event_id);

        ob_start();
        if (!empty($reg_closed['closed']) && !empty($reg_closed['reason'])) :
            ?>
            <div class="golf-reg-closed-banner" style="max-width:920px; margin:0 auto 24px; padding:14px 20px; background:#fef3c7; border:1px solid #c99738; border-left:5px solid #123e25; border-radius:10px; color:#78350f; font-weight:600; font-size:15px; text-align:center;">
                <?php echo esc_html($reg_closed['reason']); ?>
            </div>
            <?php
        endif;
        ?>
        <div class="golf-packages-grid">
            <?php foreach ($packages as $key => $pkg): 
                $is_featured    = ($key === 'title' || $key === 'gold' || $key === 'diamond');
                $pkg_players    = (int) ($pkg['players'] ?? 0);
                $pkg_max        = absint($pkg['max_qty'] ?? 0);
                $pkg_taken      = absint($stats['package_counts'][$key] ?? 0);
                $pkg_spots_left = $pkg_max > 0 ? max(0, $pkg_max - $pkg_taken) : 999;
                $is_tier_full   = ($pkg_max > 0 && $pkg_taken >= $pkg_max);
                $is_full        = $is_tier_full || ($pkg_players > 0 && $stats['available_slots'] < $pkg_players);
                ?>
                <div class="golf-package-card <?php echo $is_featured ? 'golf-card-featured' : ''; ?>" data-package="<?php echo esc_attr($key); ?>">
                    <?php if ($is_full): ?>
                        <div class="golf-card-badge" style="background:#ef4444; color:#fff;"><?php esc_html_e('Sold Out', 'shotgun-golf-pro'); ?></div>
                    <?php elseif (!empty($pkg['badge'])): ?>
                        <div class="golf-card-badge"><?php echo esc_html($pkg['badge']); ?></div>
                    <?php endif; ?>
                    
                    <h3 class="golf-package-title"><?php echo esc_html($pkg['name']); ?></h3>
                    <div class="golf-package-price">
                        <span class="golf-curr">$</span><span class="golf-amt"><?php echo esc_html(number_format($pkg['price'], 0)); ?></span>
                    </div>
                    <?php if ($pkg_max > 0 && empty($reg_closed['closed'])): ?>
                        <div class="golf-pkg-inventory-pill" style="margin:-4px 0 10px;">
                            <?php if ($is_tier_full): ?>
                                <span style="display:inline-block; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; background:#fee2e2; color:#991b1b; border:1px solid #fecaca;">
                                    <?php esc_html_e('All Sponsorship Spots Claimed', 'shotgun-golf-pro'); ?>
                                </span>
                            <?php elseif ($pkg_spots_left <= 3): ?>
                                <span style="display:inline-block; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; background:#fef3c7; color:#78350f; border:1px solid #c99738;">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: %d: number of spots remaining in this package tier */
                                            _n('Only %d Spot Remaining', 'Only %d Spots Remaining', $pkg_spots_left, 'shotgun-golf-pro'),
                                            $pkg_spots_left
                                        )
                                    );
                                    ?>
                                </span>
                            <?php else: ?>
                                <span style="display:inline-block; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:600; background:rgba(18,62,37,0.08); color:#123e25; border:1px solid rgba(18,62,37,0.18);">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: 1: spots remaining, 2: total spots in tier */
                                            __('%1$d of %2$d Spots Available', 'shotgun-golf-pro'),
                                            $pkg_spots_left,
                                            $pkg_max
                                        )
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <p class="golf-package-desc"><?php echo esc_html($pkg['description']); ?></p>

                    <ul class="golf-package-features">
                        <?php foreach ($pkg['features'] as $f): ?>
                            <li>
                                <svg class="golf-check-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><?php echo esc_html($f); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if (!empty($reg_closed['closed'])): ?>
                        <button type="button" class="golf-btn golf-btn-block" disabled style="background:#cbd5e1; color:#475569; cursor:not-allowed; font-weight:700; border:none;">
                            <?php esc_html_e('Registration Closed', 'shotgun-golf-pro'); ?>
                        </button>
                    <?php elseif ($is_full): ?>
                        <button type="button" class="golf-btn golf-btn-block golf-btn-open-waitlist" data-event-id="<?php echo esc_attr($event_id); ?>" data-package-id="<?php echo esc_attr($key); ?>" data-package-name="<?php echo esc_attr($pkg['name']); ?>" data-players="<?php echo esc_attr($pkg_players ?: 1); ?>" style="background:#e0a82e; color:#0d2316; font-weight:700;">
                            <?php esc_html_e('Join Standby Waitlist', 'shotgun-golf-pro'); ?>
                        </button>
                    <?php else: ?>
                        <button type="button" class="golf-btn golf-btn-block golf-btn-open-register" data-package-id="<?php echo esc_attr($key); ?>" data-package-name="<?php echo esc_attr($pkg['name']); ?>" data-package-price="<?php echo esc_attr($pkg['price']); ?>" data-foursomes="<?php echo esc_attr($pkg['foursomes']); ?>" data-players="<?php echo esc_attr($pkg['players']); ?>" data-is-sponsor="<?php echo !empty($pkg['is_sponsor']) ? '1' : '0'; ?>">
                            Select <?php echo esc_html($pkg['name']); ?>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Tiered Sponsor Showcase
     */
    public static function render_sponsors(array $atts = []): string {
        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) return '';

        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $sponsors = get_posts([
            'post_type'      => 'golf_sponsor',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [
                ['key' => '_golf_event_id', 'value' => $event_id],
            ],
            'orderby'        => 'meta_value_num',
            'meta_key'       => '_golf_sponsor_priority',
            'order'          => 'ASC',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

        if (empty($sponsors)) {
            return '';
        }

        $by_tier = [
            'title'  => [],
            'gold'   => [],
            'silver' => [],
            'bronze' => [],
        ];

        foreach ($sponsors as $s) {
            $tier = get_post_meta($s->ID, '_golf_sponsor_tier', true) ?: 'bronze';
            // Normalize legacy tier slugs
            if ($tier === 'diamond') { $tier = 'gold'; }
            elseif ($tier === 'crimson') { $tier = 'silver'; }
            elseif ($tier === 'cream') { $tier = 'bronze'; }

            if (isset($by_tier[$tier])) {
                $by_tier[$tier][] = $s;
            } else {
                $by_tier['bronze'][] = $s;
            }
        }

        ob_start();
        ?>
        <section class="golf-section golf-sponsors-section">
            <div class="golf-wrapper">
                <div class="golf-section-header">
                    <span class="golf-eyebrow">Our Partners</span>
                    <h2 class="golf-title">Tournament Sponsors</h2>
                    <p class="golf-subtitle">Special gratitude to our community leaders and corporate benefactors supporting youth mentorship and college scholarships.</p>
                </div>

                <!-- Title Sponsors (Tier 1 - Featured) -->
                <?php if (!empty($by_tier['title'])): ?>
                    <div class="golf-sponsor-group">
                        <div class="golf-tier-badge badge-title">Title Sponsors</div>
                        <div class="golf-sponsor-grid golf-grid-title">
                            <?php foreach ($by_tier['title'] as $s): 
                                $url = get_post_meta($s->ID, '_golf_sponsor_website', true);
                                $img = get_the_post_thumbnail_url($s->ID, 'large');
                                ?>
                                <div class="golf-sponsor-card golf-card-title">
                                    <?php if ($url): ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                                        <?php if ($img): ?>
                                            <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($s->post_title); ?>">
                                        <?php else: ?>
                                            <div class="golf-sponsor-text-logo"><?php echo esc_html($s->post_title); ?></div>
                                        <?php endif; ?>
                                    <?php if ($url): ?></a><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Gold Sponsors (Tier 2) -->
                <?php if (!empty($by_tier['gold'])): ?>
                    <div class="golf-sponsor-group">
                        <div class="golf-tier-badge badge-gold">Gold Sponsors</div>
                        <div class="golf-sponsor-grid golf-grid-mid">
                            <?php foreach ($by_tier['gold'] as $s): 
                                $url = get_post_meta($s->ID, '_golf_sponsor_website', true);
                                $img = get_the_post_thumbnail_url($s->ID, 'medium_large');
                                ?>
                                <div class="golf-sponsor-card">
                                    <?php if ($url): ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                                        <?php if ($img): ?>
                                            <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($s->post_title); ?>">
                                        <?php else: ?>
                                            <div class="golf-sponsor-text-logo"><?php echo esc_html($s->post_title); ?></div>
                                        <?php endif; ?>
                                    <?php if ($url): ?></a><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Silver Sponsors (Tier 3) -->
                <?php if (!empty($by_tier['silver'])): ?>
                    <div class="golf-sponsor-group">
                        <div class="golf-tier-badge badge-silver">Silver Sponsors</div>
                        <div class="golf-sponsor-grid golf-grid-mid">
                            <?php foreach ($by_tier['silver'] as $s): 
                                $url = get_post_meta($s->ID, '_golf_sponsor_website', true);
                                $img = get_the_post_thumbnail_url($s->ID, 'medium_large');
                                ?>
                                <div class="golf-sponsor-card">
                                    <?php if ($url): ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                                        <?php if ($img): ?>
                                            <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($s->post_title); ?>">
                                        <?php else: ?>
                                            <div class="golf-sponsor-text-logo"><?php echo esc_html($s->post_title); ?></div>
                                        <?php endif; ?>
                                    <?php if ($url): ?></a><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Bronze & Hole Sponsors (Tier 4) -->
                <?php if (!empty($by_tier['bronze'])): ?>
                    <div class="golf-sponsor-group">
                        <div class="golf-tier-badge badge-bronze">Bronze & Hole Sponsors</div>
                        <div class="golf-sponsor-grid golf-grid-small">
                            <?php foreach ($by_tier['bronze'] as $s): 
                                $url = get_post_meta($s->ID, '_golf_sponsor_website', true);
                                $img = get_the_post_thumbnail_url($s->ID, 'medium');
                                ?>
                                <div class="golf-sponsor-card golf-card-small">
                                    <?php if ($url): ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                                        <?php if ($img): ?>
                                            <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($s->post_title); ?>">
                                        <?php else: ?>
                                            <div class="golf-sponsor-text-logo"><?php echo esc_html($s->post_title); ?></div>
                                        <?php endif; ?>
                                    <?php if ($url): ?></a><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     * Agenda & Course Location Section
     */
    public static function render_agenda_location(array $atts = []): string {
        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) return '';

        $course  = get_post_meta($event_id, '_golf_course_name', true) ?: 'Chapel Hills Golf Course';
        $address = get_post_meta($event_id, '_golf_course_address', true) ?: '3300 Golf Ridge Blvd, Douglasville, GA 30135';
        $phone    = get_post_meta($event_id, '_golf_course_phone', true) ?: '(770) 949-0030';
        $map_url  = get_post_meta($event_id, '_golf_map_embed_url', true);
        $schedule = WP_Charity_Golf_CPT::get_event_schedule($event_id);

        ob_start();
        ?>
        <section class="golf-section golf-agenda-section" id="agenda">
            <div class="golf-wrapper">
                <div class="golf-agenda-grid">
                    <!-- Schedule Card -->
                    <div class="golf-agenda-card">
                        <div class="golf-card-header">
                            <h3>Tournament Day Schedule</h3>
                        </div>
                        <ul class="golf-timeline">
                            <?php if (!empty($schedule) && is_array($schedule)): ?>
                                <?php foreach ($schedule as $item): ?>
                                    <li>
                                        <div class="golf-time"><?php echo esc_html($item['time'] ?? ''); ?></div>
                                        <div class="golf-timeline-desc">
                                            <strong><?php echo esc_html($item['title'] ?? ''); ?></strong>
                                            <?php if (!empty($item['desc'])): ?>
                                                <p><?php echo esc_html($item['desc']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <!-- Location & Directions Card -->
                    <div class="golf-location-card">
                        <div class="golf-card-header">
                            <h3>Host Venue & Directions</h3>
                        </div>
                        <div class="golf-location-details">
                            <h4><?php echo esc_html($course); ?></h4>
                            <p><?php echo nl2br(esc_html($address)); ?></p>
                            <p><strong>Clubhouse:</strong> <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9]/', '', $phone)); ?>"><?php echo esc_html($phone); ?></a></p>
                        </div>
                        <?php if ($map_url): ?>
                            <div class="golf-map-embed">
                                <iframe src="<?php echo esc_url($map_url); ?>" width="100%" height="240" style="border:0;" allowfullscreen="" loading="lazy"></iframe>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     * Post-Event Scoring & Champions Podium
     */
    public static function render_awards_leaderboard(array $atts = []): string {
        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) return '';

        $awards = get_post_meta($event_id, '_golf_awards_data', true);
        if (empty($awards) || empty($awards['champ_team'])) {
            return '';
        }

        ob_start();
        ?>
        <section class="golf-section golf-awards-section">
            <div class="golf-wrapper">
                <div class="golf-section-header">
                    <span class="golf-eyebrow">Results & Honors</span>
                    <h2 class="golf-title">Tournament Champions & Winners</h2>
                    <p class="golf-subtitle">Congratulations to our podium finishers and contest winners!</p>
                </div>

                <div class="golf-podium-grid">
                    <!-- 2nd Place -->
                    <?php if (!empty($awards['second_team'])): ?>
                        <div class="golf-podium-card podium-second">
                            <div class="podium-rank">
                                <span class="sg-icon" style="width:18px;height:18px;color:#94a3b8;"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8" r="6"/><path d="M15.4 14.5L18 22l-6-3-6 3 2.6-7.5"/></svg></span>
                                <?php esc_html_e('2nd Place', 'shotgun-golf-pro'); ?>
                            </div>
                            <h3><?php echo esc_html($awards['second_team']); ?></h3>
                            <?php if (!empty($awards['second_score'])): ?><div class="podium-score"><?php echo esc_html($awards['second_score']); ?></div><?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- 1st Place (Center / Taller) -->
                    <div class="golf-podium-card podium-champ">
                        <div class="podium-crown">
                            <span class="sg-icon" style="width:36px;height:36px;color:#c99738;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0 0 11 15.9V19H7v2h10v-2h-4v-3.1c1.91-.4 3.39-1.93 3.61-3.96C19.08 11.63 21 9.55 21 7V5c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/></svg></span>
                        </div>
                        <div class="podium-rank">
                            <span class="sg-icon" style="width:18px;height:18px;color:#c99738;"><svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
                            <?php esc_html_e('1st Place Champions', 'shotgun-golf-pro'); ?>
                        </div>
                        <h3><?php echo esc_html($awards['champ_team']); ?></h3>
                        <?php if (!empty($awards['champ_score'])): ?><div class="podium-score"><?php echo esc_html($awards['champ_score']); ?></div><?php endif; ?>
                    </div>

                    <!-- 3rd Place -->
                    <?php if (!empty($awards['third_team'])): ?>
                        <div class="golf-podium-card podium-third">
                            <div class="podium-rank">
                                <span class="sg-icon" style="width:18px;height:18px;color:#b45309;"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8" r="6"/><path d="M15.4 14.5L18 22l-6-3-6 3 2.6-7.5"/></svg></span>
                                <?php esc_html_e('3rd Place', 'shotgun-golf-pro'); ?>
                            </div>
                            <h3><?php echo esc_html($awards['third_team']); ?></h3>
                            <?php if (!empty($awards['third_score'])): ?><div class="podium-score"><?php echo esc_html($awards['third_score']); ?></div><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- On-Course Contests -->
                <?php if (!empty($awards['longest_drive']) || !empty($awards['closest_pin'])): ?>
                    <div class="golf-contests-row">
                        <?php if (!empty($awards['longest_drive'])): ?>
                            <div class="golf-contest-card" style="display:inline-flex; align-items:center; gap:8px;">
                                <span class="sg-icon" style="width:16px;height:16px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="5" r="3"/><path d="M12 8v13"/><path d="M9 21h6"/></svg></span>
                                <strong><?php esc_html_e('Longest Drive:', 'shotgun-golf-pro'); ?></strong> <span><?php echo esc_html($awards['longest_drive']); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($awards['closest_pin'])): ?>
                            <div class="golf-contest-card" style="display:inline-flex; align-items:center; gap:8px;">
                                <span class="sg-icon" style="width:16px;height:16px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg></span>
                                <strong><?php esc_html_e('Closest to Pin:', 'shotgun-golf-pro'); ?></strong> <span><?php echo esc_html($awards['closest_pin']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($awards['scorecard_url'])): ?>
                    <div class="golf-center-btn" style="margin-top:20px; text-align:center;">
                        <a href="<?php echo esc_url($awards['scorecard_url']); ?>" target="_blank" class="golf-btn golf-btn-secondary">Download Official Full Scorecard (PDF)</a>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     * Interactive Registration & Stripe Payment Modal
     */
    public static function render_registration_modal(array $atts = []): string {
        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        $upsell   = WP_Charity_Golf_CPT::get_event_upsell_config($event_id);
        $waiver   = WP_Charity_Golf_CPT::get_event_waiver_config($event_id);
        $org_logo = WP_Charity_Golf_CPT::get_organization_logo($event_id);
        $org_name = WP_Charity_Golf_CPT::get_organization_name($event_id);
        ob_start();
        ?>
        <div class="golf-modal-backdrop" id="golfRegModal" style="display:none;">
            <div class="golf-modal-dialog">
                <button type="button" class="golf-modal-close" id="golfModalClose">&times;</button>
                
                <div class="golf-modal-header">
                    <div class="golf-modal-top-row" style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:12px; padding-right:52px;">
                        <div style="flex:1; min-width:0;">
                            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:4px;">
                                <?php if (!empty($org_logo)): ?>
                                    <img src="<?php echo esc_url($org_logo); ?>" alt="<?php echo esc_attr($org_name); ?>" class="golf-modal-org-logo" style="max-height:40px; max-width:180px; width:auto; height:auto; object-fit:contain; display:block;">
                                <?php endif; ?>
                                <span class="golf-badge-pill" id="modalPackageBadge" style="margin:0;">Registration</span>
                            </div>
                            <h3 id="modalPackageTitle" style="margin:4px 0 2px;">Package Selection</h3>
                        </div>
                        <div class="golf-modal-price" id="modalPackagePrice">$0.00</div>
                    </div>

                    <!-- Wizard Progress Header -->
                    <div class="golf-wizard-progress-bar-wrap">
                        <div class="golf-wizard-progress-fill" id="golfWizardProgressFill" style="width: 25%;"></div>
                    </div>
                    <div class="golf-wizard-steps-header" id="golfWizardStepsHeader">
                        <div class="golf-wizard-step-pill active" data-step-target="1" id="pillStep1">
                            <span class="pill-num" id="pillNum1">1</span>
                            <span class="pill-text"><?php esc_html_e('Contact', 'shotgun-golf-pro'); ?></span>
                        </div>
                        <div class="golf-wizard-step-pill" data-step-target="2" id="pillStep2">
                            <span class="pill-num" id="pillNum2">2</span>
                            <span class="pill-text"><?php esc_html_e('Roster', 'shotgun-golf-pro'); ?></span>
                        </div>
                        <div class="golf-wizard-step-pill" data-step-target="3" id="pillStep3">
                            <span class="pill-num" id="pillNum3">3</span>
                            <span class="pill-text"><?php esc_html_e('Perks', 'shotgun-golf-pro'); ?></span>
                        </div>
                        <div class="golf-wizard-step-pill" data-step-target="4" id="pillStep4">
                            <span class="pill-num" id="pillNum4">4</span>
                            <span class="pill-text"><?php esc_html_e('Checkout', 'shotgun-golf-pro'); ?></span>
                        </div>
                    </div>
                    <div class="golf-wizard-mobile-status" id="golfWizardMobileStatus">
                        <span id="mobileStatusStep"><?php esc_html_e('Step 1 of 4', 'shotgun-golf-pro'); ?></span>: <strong id="mobileStatusTitle"><?php esc_html_e('Contact & Organization', 'shotgun-golf-pro'); ?></strong>
                    </div>
                </div>

                <form id="golfRegistrationForm" novalidate>
                    <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">
                    <input type="hidden" name="package_id" id="formPackageId" value="">
                    <input type="hidden" name="logo_attachment_id" id="formLogoAttachmentId" value="">

                    <!-- Anti-Bot Verification Trap -->
                    <div style="position:absolute; left:-9999px; top:-9999px; opacity:0; pointer-events:none;" aria-hidden="true">
                        <label for="golf_verification_hp"><?php esc_html_e('Leave this verification field empty', 'shotgun-golf-pro'); ?></label>
                        <input type="text" name="golf_verification_hp" id="golf_verification_hp" tabindex="-1" autocomplete="off" value="">
                    </div>

                    <!-- Modal Error Notice Banner -->
                    <div id="golfModalGlobalError" class="golf-error-banner" style="display:none; margin:14px 0; padding:12px 14px; background:#fef2f2; border:1px solid #fecaca; border-left:4px solid #ef4444; border-radius:6px; color:#991b1b; font-size:13px; line-height:1.4;">
                        <div style="display:flex; align-items:flex-start; gap:8px;">
                            <span class="dashicons dashicons-warning" style="color:#ef4444; font-size:18px; width:18px; height:18px; flex-shrink:0; margin-top:1px;"></span>
                            <span id="golfModalGlobalErrorText"></span>
                        </div>
                    </div>

                    <!-- STEP 1: Purchaser / Sponsor Information -->
                    <div class="golf-wizard-step active" id="wizardStep1" data-step="1">
                        <div class="golf-form-section" style="border-bottom:none; margin-bottom:0; padding-bottom:0;">
                            <div class="golf-step-instruction">
                                <h4><span class="step-head-num" id="stepHeadNum1">1</span>. <?php esc_html_e('Contact & Organization Details', 'shotgun-golf-pro'); ?></h4>
                                <p class="golf-section-subtext"><?php esc_html_e('We will send your tournament confirmation, tax receipt, and captain management link here.', 'shotgun-golf-pro'); ?></p>
                            </div>

                            <div class="golf-form-grid">
                                <div class="golf-field">
                                    <label for="purchaser_name"><?php esc_html_e('Full Name', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                                    <input type="text" id="purchaser_name" name="purchaser_name" required placeholder="John Doe">
                                </div>
                                <div class="golf-field">
                                    <label for="purchaser_email"><?php esc_html_e('Email Address', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                                    <input type="email" id="purchaser_email" name="purchaser_email" required placeholder="john@example.com">
                                </div>
                                <div class="golf-field">
                                    <label for="purchaser_phone"><?php esc_html_e('Phone Number', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                                    <input type="tel" id="purchaser_phone" name="purchaser_phone" required placeholder="(404) 555-0199">
                                </div>
                                <div class="golf-field" id="companyFieldWrap">
                                    <label for="company_name"><?php esc_html_e('Company / Sponsor Name', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" id="company_name" name="company_name" placeholder="Pinnacle Health, etc.">
                                </div>
                            </div>

                            <div class="golf-field" id="websiteFieldWrap" style="display:none; margin-top:14px;">
                                <label for="website_url"><?php esc_html_e('Company Website URL', 'shotgun-golf-pro'); ?></label>
                                <input type="url" id="website_url" name="website_url" placeholder="https://example.com">
                            </div>

                            <!-- Logo Uploader (Shown for Sponsors) -->
                            <div class="golf-field" id="logoUploadWrap" style="display:none; margin-top:14px;">
                                <label><?php esc_html_e('Sponsor Logo for Website & Banners', 'shotgun-golf-pro'); ?></label>
                                <div class="golf-dropzone" id="golfLogoDropzone">
                                    <input type="file" id="logoFileInput" accept="image/*" style="display:none;">
                                    <div id="dropzonePrompt">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:28px;height:28px;margin:0 auto 6px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                                        <p><strong><?php esc_html_e('Click to upload', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('or drag and drop logo (PNG, JPG, SVG)', 'shotgun-golf-pro'); ?></p>
                                    </div>
                                    <div id="dropzonePreview" style="display:none;">
                                        <img id="logoPreviewImg" src="" alt="Logo Preview" style="max-height:60px;">
                                        <span id="removeLogoBtn">&times; <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: Golfer Roster Information -->
                    <div class="golf-wizard-step" id="wizardStep2" data-step="2" style="display:none;">
                        <div class="golf-form-section" id="rosterSection" style="border-bottom:none; margin-bottom:0; padding-bottom:0;">
                            <div class="golf-step-instruction">
                                <h4><span class="step-head-num" id="stepHeadNum2">2</span>. <?php esc_html_e('Golfer Roster Information', 'shotgun-golf-pro'); ?></h4>
                                <p class="golf-section-subtext" id="rosterSubtext"><?php esc_html_e('Enter player details now, or submit later anytime via your Captain Magic Link.', 'shotgun-golf-pro'); ?></p>
                            </div>

                            <!-- Mobile-First Quick Checkout Roster Choice -->
                            <div class="golf-roster-quick-card" style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:10px; padding:14px 16px; margin-bottom:18px;">
                                <label style="display:flex; align-items:flex-start; gap:12px; cursor:pointer; margin:0;">
                                    <input type="checkbox" id="toggleSubmitRosterLater" name="submit_later" value="1" style="accent-color:#123e25; width:20px; height:20px; margin-top:2px; flex-shrink:0;">
                                    <div style="font-size:13px; line-height:1.4;">
                                        <strong style="color:#0f172a; font-size:14px; display:block; margin-bottom:2px;">
                                            <?php esc_html_e('I will submit golfer names later via Captain Magic Link', 'shotgun-golf-pro'); ?>
                                            <span style="background:#e0f2fe; color:#0369a1; font-size:11px; font-weight:700; padding:2px 7px; border-radius:4px; margin-left:6px;"><?php esc_html_e('Quick Mobile Checkout', 'shotgun-golf-pro'); ?></span>
                                        </strong>
                                        <span style="color:#64748b; font-size:12px;">
                                            <?php esc_html_e('Check this box if you don’t have all teammate names right now. We will email you a private 1-click roster link to fill in handicaps and polo sizes anytime before the tournament.', 'shotgun-golf-pro'); ?>
                                        </span>
                                    </div>
                                </label>
                            </div>
                            
                            <div id="playerSlotsContainer" class="golf-slots-container">
                                <!-- Populated dynamically via JS based on selected package -->
                            </div>
                        </div>
                    </div>

                    <!-- STEP 3: Optional Tournament Perks & Add-Ons -->
                    <div class="golf-wizard-step" id="wizardStep3" data-step="3" style="display:none;">
                        <div class="golf-form-section" style="border-bottom:none; margin-bottom:0; padding-bottom:0;">
                            <div class="golf-step-instruction">
                                <h4><span class="step-head-num" id="stepHeadNum3">3</span>. <?php esc_html_e('Tournament Perks & Add-Ons', 'shotgun-golf-pro'); ?></h4>
                                <p class="golf-section-subtext"><?php esc_html_e('Maximize your day on the green with tournament package upgrades and entries.', 'shotgun-golf-pro'); ?></p>
                            </div>

                            <?php if (!empty($upsell['enabled'])): ?>
                                <!-- Featured Super Ticket Upsell Pack -->
                                <div id="golfSuperTicketUpsellWrap" style="background:linear-gradient(135deg, #fdfbf7 0%, #ffffff 100%); border:2px solid #c99738; border-radius:10px; padding:14px 16px; margin-bottom:16px; box-shadow:0 4px 12px rgba(201, 151, 56, 0.12);">
                                    <label style="display:flex; align-items:flex-start; gap:12px; cursor:pointer; margin:0;">
                                        <input type="checkbox" id="golfSuperTicketCheckbox" name="super_ticket_upsell" value="1" data-price="<?php echo esc_attr($upsell['price']); ?>" data-mulligans="<?php echo esc_attr($upsell['mulligans']); ?>" data-raffles="<?php echo esc_attr($upsell['raffles']); ?>" style="accent-color:#c99738; width:20px; height:20px; margin-top:2px; flex-shrink:0;">
                                        <div style="flex:1;">
                                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                                                <strong style="color:#0f172a; font-size:15px; font-family:var(--golf-font-heading);"><?php echo esc_html($upsell['title']); ?></strong>
                                                <span style="background:#c99738; color:#ffffff; font-weight:700; font-size:12px; padding:2px 8px; border-radius:4px;">+<?php echo esc_html('$' . number_format($upsell['price'], 2)); ?></span>
                                            </div>
                                            <div style="font-size:13px; color:#475569; margin-top:4px;">
                                                <?php
                                                printf(
                                                    /* translators: 1: number of mulligans, 2: number of raffle tickets */
                                                    wp_kses_post(__('Includes <strong>%1$d Mulligans</strong> and <strong>%2$d Raffle Tickets</strong>. Best value tournament package!', 'shotgun-golf-pro')),
                                                    (int) $upsell['mulligans'],
                                                    (int) $upsell['raffles']
                                                );
                                                ?>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            <?php endif; ?>

                            <?php
                            $event_addons = WP_Charity_Golf_CPT::get_event_addons($event_id);
                            foreach ($event_addons as $addon_item) :
                                if (isset($addon_item['enabled']) && !$addon_item['enabled']) {
                                    continue;
                                }
                                $addon_id    = sanitize_key($addon_item['id'] ?? '');
                                $addon_title = $addon_item['title'] ?? '';
                                $addon_desc  = $addon_item['description'] ?? '';
                                $addon_price = floatval($addon_item['price'] ?? 10.00);
                                $addon_type  = ($addon_item['type'] ?? 'counter') === 'checkbox' ? 'checkbox' : 'counter';
                                $addon_max   = max(1, absint($addon_item['max_qty'] ?? 16));
                                if (!$addon_id || !$addon_title) {
                                    continue;
                                }
                                ?>
                                <div class="golf-addon-row">
                                    <div class="golf-addon-info">
                                        <strong>
                                            <?php echo esc_html($addon_title); ?>
                                            <span style="color:#123e25; font-weight:700; font-size:13px; margin-left:6px;">(+$<?php echo esc_html(number_format($addon_price, 2)); ?>)</span>
                                        </strong>
                                        <?php if (!empty($addon_desc)) : ?>
                                            <span><?php echo esc_html($addon_desc); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($addon_type === 'checkbox') : ?>
                                        <div class="golf-addon-counter" style="padding:4px 8px;">
                                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; margin:0; font-weight:600; font-size:13px; color:#0f172a;">
                                                <input
                                                    type="checkbox"
                                                    id="<?php echo esc_attr($addon_id); ?>"
                                                    name="custom_addons[<?php echo esc_attr($addon_id); ?>]"
                                                    class="golf-custom-addon-input"
                                                    value="1"
                                                    data-addon-id="<?php echo esc_attr($addon_id); ?>"
                                                    data-addon-title="<?php echo esc_attr($addon_title); ?>"
                                                    data-addon-price="<?php echo esc_attr($addon_price); ?>"
                                                    data-addon-type="checkbox"
                                                    style="accent-color:#123e25; width:18px; height:18px; cursor:pointer;"
                                                >
                                                <?php esc_html_e('Add', 'shotgun-golf-pro'); ?>
                                            </label>
                                        </div>
                                    <?php else : ?>
                                        <?php
                                        /* translators: %s: add-on title */
                                        $dec_label = sprintf(__('Decrease %s', 'shotgun-golf-pro'), $addon_title);
                                        /* translators: %s: add-on title */
                                        $inc_label = sprintf(__('Increase %s', 'shotgun-golf-pro'), $addon_title);
                                        ?>
                                        <div class="golf-addon-counter">
                                            <button type="button" class="btn-qty" data-action="dec" data-target="<?php echo esc_attr($addon_id); ?>" aria-label="<?php echo esc_attr($dec_label); ?>">-</button>
                                            <input
                                                type="number"
                                                id="<?php echo esc_attr($addon_id); ?>"
                                                name="custom_addons[<?php echo esc_attr($addon_id); ?>]"
                                                class="golf-custom-addon-input"
                                                value="0"
                                                min="0"
                                                max="<?php echo esc_attr($addon_max); ?>"
                                                data-addon-id="<?php echo esc_attr($addon_id); ?>"
                                                data-addon-title="<?php echo esc_attr($addon_title); ?>"
                                                data-addon-price="<?php echo esc_attr($addon_price); ?>"
                                                data-addon-type="counter"
                                                readonly
                                            >
                                            <button type="button" class="btn-qty" data-action="inc" data-target="<?php echo esc_attr($addon_id); ?>" aria-label="<?php echo esc_attr($inc_label); ?>">+</button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php 
                    $can_online_pay    = Shotgun_Pro_Gate::can_accept_online_payments();
                    $settings          = get_option('shotgun_pro_golf_settings', []);
                    $paypal_enabled    = $can_online_pay && WP_Charity_Golf_PayPal::is_enabled();
                    $check_enabled     = !$can_online_pay || !empty($settings['enable_check_payments']);
                    $enable_fee_offset = !isset($settings['enable_fee_offset']) || !empty($settings['enable_fee_offset']);
                    $fee_offset_pct    = floatval($settings['fee_offset_percent'] ?? 3.0);
                    ?>

                    <!-- STEP 4: Review, Waiver & Secure Payment -->
                    <div class="golf-wizard-step" id="wizardStep4" data-step="4" style="display:none;">
                        <div class="golf-form-section" style="border-bottom:none; margin-bottom:0; padding-bottom:0;">
                            <div class="golf-step-instruction">
                                <h4><span class="step-head-num" id="stepHeadNum4">4</span>. <?php esc_html_e('Review & Payment', 'shotgun-golf-pro'); ?></h4>
                                <p class="golf-section-subtext"><?php esc_html_e('Review your order summary, accept tournament terms, and complete registration.', 'shotgun-golf-pro'); ?></p>
                            </div>

                            <!-- Live Order Summary Box -->
                            <div class="golf-wizard-review-card" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; margin-bottom:16px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; border-bottom:1px dashed #cbd5e1; padding-bottom:8px;">
                                    <span style="font-weight:600; color:#0f172a;" id="reviewPackageName">Package</span>
                                    <span style="font-weight:700; color:#123e25;" id="reviewPackagePrice">$0.00</span>
                                </div>
                                <div id="reviewAddonsList" style="font-size:12px; color:#64748b; margin-bottom:6px; display:none;">
                                    <!-- Populated dynamically via JS -->
                                </div>
                                <div style="display:flex; justify-content:space-between; align-items:center; font-size:14px; color:#0f172a; padding-top:4px;">
                                    <strong><?php esc_html_e('Total Amount Due', 'shotgun-golf-pro'); ?></strong>
                                    <strong style="font-size:18px; color:#123e25;" id="reviewTotalAmount">$0.00</strong>
                                </div>
                            </div>

                            <?php if (!empty($waiver['required'])): ?>
                                <!-- Participant Agreement & Safety Waiver -->
                                <div class="golf-field" id="waiverSection" style="margin-bottom:16px;">
                                    <div id="golfLiabilityWaiverWrap" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:14px 16px;">
                                        <label style="display:flex; align-items:flex-start; gap:12px; cursor:pointer; margin:0; font-size:13px; color:#334155; line-height:1.5;">
                                            <input type="checkbox" id="golfWaiverCheckbox" name="liability_waiver" value="1" required style="accent-color:#123e25; width:20px; height:20px; margin-top:2px; flex-shrink:0;">
                                            <div>
                                                <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('I agree to the tournament participation waiver & rules:', 'shotgun-golf-pro'); ?> <span class="req">*</span></strong>
                                                <span style="color:#475569; display:block; margin-top:6px; font-size:12px; line-height:1.4; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:10px 12px; max-height:100px; overflow-y:auto;"><?php echo esc_html($waiver['text']); ?></span>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Payment Options -->
                            <div id="paymentSection">
                                <label style="display:block; font-size:13px; font-weight:700; color:#0f172a; margin-bottom:8px;"><?php esc_html_e('Select Payment Method', 'shotgun-golf-pro'); ?></label>

                                <?php if ($can_online_pay): ?>
                                    <!-- Multi-Gateway Selector (Pro) -->
                                    <div class="golf-payment-method-selector" style="display:flex; gap:10px; margin-bottom:15px; flex-wrap:wrap;">
                                        <label class="golf-payment-choice-label" style="flex:1; min-width:130px; border:2px solid #123e25; border-radius:8px; padding:10px 14px; cursor:pointer; display:flex; align-items:center; gap:8px; background:#f8fafc;">
                                            <input type="radio" name="payment_method_choice" value="stripe" checked style="accent-color:#123e25;">
                                            <strong><?php esc_html_e('Credit Card', 'shotgun-golf-pro'); ?></strong>
                                        </label>
                                        <?php if ($paypal_enabled): ?>
                                            <label class="golf-payment-choice-label" style="flex:1; min-width:130px; border:1px solid #cbd5e1; border-radius:8px; padding:10px 14px; cursor:pointer; display:flex; align-items:center; gap:8px;">
                                                <input type="radio" name="payment_method_choice" value="paypal" style="accent-color:#123e25;">
                                                <strong><?php esc_html_e('PayPal', 'shotgun-golf-pro'); ?></strong>
                                            </label>
                                        <?php endif; ?>
                                        <?php if ($check_enabled): ?>
                                            <label class="golf-payment-choice-label" style="flex:1; min-width:130px; border:1px solid #cbd5e1; border-radius:8px; padding:10px 14px; cursor:pointer; display:flex; align-items:center; gap:8px;">
                                                <input type="radio" name="payment_method_choice" value="check" style="accent-color:#123e25;">
                                                <strong><?php esc_html_e('Pay by Check', 'shotgun-golf-pro'); ?></strong>
                                            </label>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($enable_fee_offset): ?>
                                        <!-- Donor Covers Processing Fee Card (Online Payments Only: Credit Card & PayPal) -->
                                        <div id="golfFeeOffsetWrap" class="golf-fee-offset-card" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px; margin-bottom:16px;">
                                            <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; margin:0;">
                                                <input type="checkbox" id="golfCoverFeeCheckbox" name="cover_fee" value="1" checked style="accent-color:#123e25; width:18px; height:18px; margin-top:2px; flex-shrink:0;">
                                                <div style="font-size:13px; color:#1e293b; line-height:1.4;">
                                                    <strong>
                                                        <?php
                                                        /* translators: %s: processing fee percentage */
                                                        printf(wp_kses_post(__('I would like to add %s%% (<span id="golfFeeAmountDisplay">$0.00</span>) to cover processing fees', 'shotgun-golf-pro')), esc_html($fee_offset_pct));
                                                        ?>
                                                    </strong>
                                                    <div style="color:#64748b; font-size:12px; margin-top:2px;">
                                                        <?php esc_html_e('100% of your registration will directly benefit the tournament cause. Thank you for your generosity!', 'shotgun-golf-pro'); ?>
                                                    </div>
                                                </div>
                                            </label>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Stripe Credit Card Box -->
                                    <div id="stripePaymentElementWrap">
                                        <div id="stripeCardElement" class="golf-stripe-box">
                                            <!-- Stripe Elements will mount here -->
                                        </div>
                                        <div id="stripeErrorMsg" class="golf-error" style="display:none;"></div>
                                        <div style="margin-top:8px; font-size:11px; color:#64748b; display:flex; align-items:center; gap:6px;">
                                            <span class="dashicons dashicons-shield-alt" style="font-size:14px; width:14px; height:14px; color:#166534;"></span>
                                            <span><?php esc_html_e('Supports Visa, Mastercard, AMEX, Discover, and Apple Pay.', 'shotgun-golf-pro'); ?></span>
                                        </div>
                                    </div>

                                    <!-- PayPal Smart Buttons Box -->
                                    <?php if ($paypal_enabled): ?>
                                        <div id="paypalPaymentElementWrap" style="display:none; margin-top:10px;">
                                            <div id="paypalButtonsContainer"></div>
                                            <div id="paypalErrorMsg" class="golf-error" style="display:none;"></div>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Check Instructions Box (Pro Optional) -->
                                    <?php if ($check_enabled): ?>
                                        <div id="checkPaymentElementWrap" style="display:none; margin-top:10px;">
                                            <div style="background:#fffbeb; border:1px solid #fde68a; border-left:4px solid #f59e0b; padding:14px; border-radius:6px;">
                                                <strong style="color:#92400e; font-size:14px; display:block; margin-bottom:4px;"><?php esc_html_e('Pay by Physical Check', 'shotgun-golf-pro'); ?></strong>
                                                <p style="margin:0; font-size:13px; color:#78350f;"><?php esc_html_e('Your spots will be reserved immediately upon confirmation. Remit check payment per the instructions sent to your email.', 'shotgun-golf-pro'); ?></p>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                <?php else: ?>
                                    <!-- Free Starter Offline Registration Mode -->
                                    <div id="freeCheckPaymentWrap">
                                        <input type="hidden" name="payment_method_choice" value="check">
                                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-left:4px solid #123e25; padding:16px; border-radius:6px;">
                                            <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                                                <span class="dashicons dashicons-clipboard" style="color:#123e25; font-size:20px; width:20px; height:20px;"></span>
                                                <strong style="color:#123e25; font-size:15px;"><?php esc_html_e('Offline Registration (Pay by Check / At Door)', 'shotgun-golf-pro'); ?></strong>
                                            </div>
                                            <p style="margin:0 0 10px; font-size:13px; color:#475569; line-height:1.5;">
                                                <?php esc_html_e('Reserve your tournament package and player slots today. You can mail your check or remit payment at the registration desk on tournament morning.', 'shotgun-golf-pro'); ?>
                                            </p>
                                            <?php 
                                            $payable = $settings['check_payable_to'] ?? get_bloginfo('name');
                                            if ($payable): ?>
                                                <div style="font-size:13px; color:#1e293b; background:#ffffff; padding:10px 12px; border-radius:6px; border:1px solid #cbd5e1;">
                                                    <strong><?php esc_html_e('Make Check Payable To:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($payable); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Wizard Navigation Footer -->
                    <div class="golf-modal-footer">
                        <div class="golf-total-summary" style="display:flex; flex-direction:column; align-items:flex-start; gap:2px;">
                            <div id="modalSummarySubtotalRow" style="font-size:12px; color:#64748b; display:none;">
                                <span><?php esc_html_e('Subtotal:', 'shotgun-golf-pro'); ?> <span id="modalSummarySubtotal">$0.00</span></span>
                                <span id="modalSummaryFeeRow" style="margin-left:8px;">| <?php esc_html_e('Fee Offset:', 'shotgun-golf-pro'); ?> <span id="modalSummaryFee" style="color:#166534; font-weight:600;">+$0.00</span></span>
                            </div>
                            <div>
                                <span style="font-size:12px; color:#64748b; text-transform:uppercase; letter-spacing:0.04em;"><?php esc_html_e('Total Due:', 'shotgun-golf-pro'); ?></span>
                                <strong id="modalSummaryTotal" style="font-size:22px; color:#123e25; font-family:var(--golf-font-heading);">$0.00</strong>
                            </div>
                        </div>

                        <div class="golf-wizard-nav-buttons" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <button type="button" class="golf-btn golf-btn-outline" id="btnWizardBack" style="display:none; padding:10px 18px;">
                                &larr; <?php esc_html_e('Back', 'shotgun-golf-pro'); ?>
                            </button>
                            <button type="button" class="golf-btn golf-btn-primary" id="btnWizardNext" style="padding:10px 22px;">
                                <span id="btnWizardNextText"><?php esc_html_e('Continue to Roster', 'shotgun-golf-pro'); ?></span> &rarr;
                            </button>
                            <button type="submit" class="golf-btn golf-btn-primary golf-btn-large" id="btnSubmitRegistration" style="display:none;">
                                <span class="btn-text"><?php echo $can_online_pay ? esc_html__('Complete Secure Registration', 'shotgun-golf-pro') : esc_html__('Confirm & Reserve Registration', 'shotgun-golf-pro'); ?></span>
                                <span class="btn-spinner" style="display:none;"><?php esc_html_e('Processing...', 'shotgun-golf-pro'); ?></span>
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Success Confirmation State -->
                <div id="golfSuccessState" style="display:none; text-align:center; padding:20px 10px;">
                    <div class="golf-lock-crest" style="margin: 0 auto 14px;">
                        <span class="sg-icon" style="width:30px;height:30px;color:#ffffff;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg></span>
                    </div>
                    <h3 style="color:#123e25; font-size:24px; margin:0 0 6px;"><?php esc_html_e('Registration Confirmed!', 'shotgun-golf-pro'); ?></h3>
                    <p style="color:#64748b; font-size:15px; margin:0 0 20px;"><?php esc_html_e('Thank you for your generous support! A confirmation email and tax receipt have been sent to your inbox.', 'shotgun-golf-pro'); ?></p>
                    
                    <!-- Captain Magic Link Card -->
                    <div class="golf-success-magic-box" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:18px 20px; text-align:left; margin-bottom:18px;">
                        <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                            <span class="sg-icon" style="width:18px;height:18px;color:#166534;"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2"/><path d="M15.89 8.11C15.5 7.72 14.83 7 13.53 7h-2.54c-1.1 0-2 .9-2 2v4c0 .55.45 1 1 1s1-.45 1-1v-3.5h1.23l-1.8 7.19-2.82 2.82c-.39.39-.39 1.02 0 1.41.39.39 1.02.39 1.41 0l3.07-3.07 1.87-4.68.85 2.12c.18.45.54.79.99.93l3.65 1.15c.53.17 1.09-.13 1.25-.66.17-.53-.13-1.09-.66-1.25l-3.08-.97-1.42-3.55 1.77-1.77c.39-.39.39-1.02 0-1.41z"/></svg></span>
                            <strong style="color:#166534; font-size:15px;"><?php esc_html_e('Captain Roster Portal', 'shotgun-golf-pro'); ?></strong>
                        </div>
                        <p style="margin:0 0 12px; font-size:13px; color:#374151; line-height:1.4;">
                            <?php esc_html_e('Need to submit or update your player names, handicaps, or polo shirt sizes? Use your private tokenized magic link anytime up to 48 hours before tee-off without logging in:', 'shotgun-golf-pro'); ?>
                        </p>
                        <div style="display:flex; flex-wrap:wrap; gap:10px;">
                            <a href="#" id="golfSuccessPortalLink" target="_blank" class="golf-btn golf-btn-primary" style="font-size:13px; padding:8px 16px;">
                                <?php esc_html_e('Open Foursome Portal &rarr;', 'shotgun-golf-pro'); ?>
                            </a>
                            <button type="button" class="golf-btn golf-btn-secondary" id="golfSuccessCopyLink" style="font-size:13px; padding:8px 16px; display:inline-flex; align-items:center; gap:6px;">
                                <span class="sg-icon" style="width:14px;height:14px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg></span>
                                <span><?php esc_html_e('Copy Magic Link', 'shotgun-golf-pro'); ?></span>
                            </button>
                        </div>
                    </div>

                    <!-- 501(c)(3) Charitable Tax Substantiation Box -->
                    <div id="golfSuccessTaxBox" class="golf-success-tax-box" style="background:#fdfcf7; border:1px dashed #d4c5a9; border-radius:8px; padding:14px 18px; text-align:left; margin-bottom:20px; font-size:12px; color:#5d5343;">
                        <h4 style="margin:0 0 6px; color:#123e25; font-size:13px; display:flex; align-items:center; gap:6px;">
                            <span class="sg-icon" style="width:15px;height:15px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></span>
                            <?php esc_html_e('Official 501(c)(3) Tax Substantiation', 'shotgun-golf-pro'); ?>
                        </h4>
                        <div id="golfSuccessTaxDetails" style="line-height:1.5;"></div>
                        <div id="golfSuccessPdfAction" style="margin-top:10px; display:none;">
                            <a href="#" id="golfSuccessPdfLink" target="_blank" class="golf-btn golf-btn-secondary" style="font-size:12px; padding:8px 14px; display:inline-flex; align-items:center; gap:6px; background:#ffffff; border:1.5px solid #c99738; color:#123e25; font-weight:700; text-decoration:none; border-radius:6px;">
                                <span class="sg-icon" style="width:14px;height:14px;color:#b91c1c;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M12 18v-6"/><path d="M9 15l3 3 3-3"/></svg></span>
                                <span><?php esc_html_e('Download Official 501(c)(3) PDF Tax Receipt', 'shotgun-golf-pro'); ?></span>
                            </a>
                        </div>
                    </div>

                    <!-- 1-Click Add to Calendar Card -->
                    <?php if (class_exists('WP_Charity_Golf_Calendar')): ?>
                        <div id="golfSuccessCalendarWrap" style="margin-bottom:20px;">
                            <?php echo wp_kses_post(WP_Charity_Golf_Calendar::render_web_calendar_card($event_id)); ?>
                        </div>
                    <?php endif; ?>

                    <button type="button" class="golf-btn golf-btn-secondary" onclick="document.getElementById('golfRegModal').style.display='none';"><?php esc_html_e('Return to Tournament Page', 'shotgun-golf-pro'); ?></button>
                </div>
            </div>
        </div>

        <!-- Standby Waitlist Modal -->
        <div class="golf-modal-backdrop" id="golfWaitlistModal" style="display:none;">
            <div class="golf-modal-dialog" style="max-width:540px;">
                <button type="button" class="golf-modal-close" id="golfWaitlistModalClose">&times;</button>

                <div class="golf-modal-header" style="border-bottom:1px solid #f1f5f9; padding-bottom:16px; padding-right:48px;">
                    <span class="golf-badge-pill" id="waitlistModalBadge"><?php esc_html_e('Official Standby Waitlist', 'shotgun-golf-pro'); ?></span>
                    <h3 style="margin-top:6px;"><?php esc_html_e('Join the Tournament Waitlist', 'shotgun-golf-pro'); ?></h3>
                    <p style="color:#64748b; font-size:13px; margin:4px 0 0; line-height:1.4;">
                        <?php esc_html_e('The player field is currently at maximum capacity. Complete this request to secure your spot in our standby priority queue. When a spot opens up, you will receive an instant private checkout link.', 'shotgun-golf-pro'); ?>
                    </p>
                </div>

                <form id="golfWaitlistForm" novalidate style="margin-top:16px;">
                    <input type="hidden" name="event_id" id="waitlistEventId" value="<?php echo esc_attr($event_id); ?>">
                    <input type="hidden" name="package_id" id="waitlistPackageId" value="">

                    <!-- Anti-Bot Verification Trap -->
                    <div style="position:absolute; left:-9999px; top:-9999px; opacity:0; pointer-events:none;" aria-hidden="true">
                        <label for="waitlist_verification_hp"><?php esc_html_e('Leave this verification field empty', 'shotgun-golf-pro'); ?></label>
                        <input type="text" name="golf_verification_hp" id="waitlist_verification_hp" tabindex="-1" autocomplete="off" value="">
                    </div>

                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px; margin-bottom:16px;">
                        <span style="font-size:12px; color:#64748b; text-transform:uppercase; font-weight:700;"><?php esc_html_e('Requested Package / Tier:', 'shotgun-golf-pro'); ?></span>
                        <div id="waitlistPackageDisplay" style="font-weight:700; color:#0f172a; font-size:15px; margin-top:2px;">Standard Golfer</div>
                    </div>

                    <div class="golf-form-grid" style="grid-template-columns: 1fr 1fr; gap:12px;">
                        <div class="golf-field" style="grid-column: span 2;">
                            <label for="waitlist_name"><?php esc_html_e('Full Name', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                            <input type="text" id="waitlist_name" name="name" required placeholder="John Doe">
                        </div>
                        <div class="golf-field">
                            <label for="waitlist_email"><?php esc_html_e('Email Address', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                            <input type="email" id="waitlist_email" name="email" required placeholder="john@example.com">
                        </div>
                        <div class="golf-field">
                            <label for="waitlist_phone"><?php esc_html_e('Phone Number', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                            <input type="tel" id="waitlist_phone" name="phone" required placeholder="(404) 555-0199">
                        </div>
                        <div class="golf-field">
                            <label for="waitlist_company"><?php esc_html_e('Company / Team (Optional)', 'shotgun-golf-pro'); ?></label>
                            <input type="text" id="waitlist_company" name="company" placeholder="Organization Name">
                        </div>
                        <div class="golf-field">
                            <label for="waitlist_player_count"><?php esc_html_e('Number of Golfers', 'shotgun-golf-pro'); ?> <span class="req">*</span></label>
                            <select id="waitlist_player_count" name="player_count" style="width:100%; height:42px; border:1px solid #cbd5e1; border-radius:6px; padding:0 10px;">
                                <option value="1">1 Golfer (Solo Player)</option>
                                <option value="2">2 Golfers (Twosome)</option>
                                <option value="3">3 Golfers (Threesome)</option>
                                <option value="4" selected>4 Golfers (Full Foursome)</option>
                            </select>
                        </div>
                        <div class="golf-field" style="grid-column: span 2;">
                            <label for="waitlist_notes"><?php esc_html_e('Special Notes / Pairing Preferences', 'shotgun-golf-pro'); ?></label>
                            <textarea id="waitlist_notes" name="notes" rows="2" placeholder="e.g. Happy to be paired with another twosome or solo player, etc."></textarea>
                        </div>
                    </div>

                    <div id="waitlistErrorMsg" class="golf-error" style="display:none; margin:12px 0;"></div>

                    <div class="golf-modal-footer" style="margin-top:18px; padding-top:16px; border-top:1px solid #f1f5f9; display:flex; justify-content:flex-end; gap:10px;">
                        <button type="button" class="golf-btn golf-btn-secondary" id="golfWaitlistCancelBtn"><?php esc_html_e('Cancel', 'shotgun-golf-pro'); ?></button>
                        <button type="submit" class="golf-btn golf-btn-primary" id="btnSubmitWaitlist" style="background:#123e25; border-color:#0d2818;">
                            <span class="btn-text"><?php esc_html_e('Submit Waitlist Request', 'shotgun-golf-pro'); ?></span>
                            <span class="btn-spinner" style="display:none;"><?php esc_html_e('Submitting...', 'shotgun-golf-pro'); ?></span>
                        </button>
                    </div>
                </form>

                <!-- Waitlist Success State -->
                <div id="golfWaitlistSuccess" style="display:none; text-align:center; padding:24px 12px;">
                    <div class="golf-lock-crest" style="margin: 0 auto 14px; background:#166534;">
                        <span class="sg-icon" style="width:28px;height:28px;color:#ffffff;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg></span>
                    </div>
                    <h3 style="color:#123e25; font-size:22px; margin:0 0 8px;"><?php esc_html_e('You Are On The Waitlist!', 'shotgun-golf-pro'); ?></h3>
                    <p style="color:#475569; font-size:14px; line-height:1.5; margin:0 0 16px;">
                        <?php esc_html_e('Your request has been officially recorded in our standby queue. A confirmation email has been dispatched to your inbox.', 'shotgun-golf-pro'); ?>
                    </p>
                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px; text-align:left; font-size:13px; color:#166534; margin-bottom:20px;">
                        <strong><?php esc_html_e('What happens next?', 'shotgun-golf-pro'); ?></strong>
                        <p style="margin:4px 0 0; color:#374151; line-height:1.4;">
                            <?php esc_html_e('As soon as tournament capacity opens or a registered team withdraws, our committee will email you a private, time-locked checkout link with 48 hours to secure your registration.', 'shotgun-golf-pro'); ?>
                        </p>
                    </div>
                    <button type="button" class="golf-btn golf-btn-secondary" id="golfWaitlistDoneBtn"><?php esc_html_e('Return to Tournament Page', 'shotgun-golf-pro'); ?></button>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Frontend Operations Kiosk & Check-in Terminal
     */
    public static function render_frontend_dashboard(array $atts = []): string {
        wp_enqueue_style('shotgun-golf-pro-frontend');
        wp_enqueue_script('shotgun-golf-pro-frontend');

        $event_id = !empty($atts['id']) ? absint($atts['id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            return '<div class="golf-notice">No active golf tournament found. Please create one in WordPress Admin first.</div>';
        }

        $is_authorized = WP_Charity_Golf_Admin::is_staff_authorized();
        $event         = get_post($event_id);
        $title         = get_the_title($event_id);
        $course        = get_post_meta($event_id, '_golf_course_name', true) ?: 'Chapel Hills Golf Course';
        $date          = get_post_meta($event_id, '_golf_event_date', true);
        $time          = get_post_meta($event_id, '_golf_event_time', true) ?: '09:00';
        $formatted_date= $date ? gmdate('l, F j, Y', strtotime($date)) : 'Date TBD';
        $public_url    = WP_Charity_Golf_CPT::get_public_tournament_url($event_id);
        $stats         = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $status        = get_post_meta($event_id, '_golf_event_status', true) ?: 'upcoming';
        $awards        = get_post_meta($event_id, '_golf_awards_data', true) ?: [];
        $org_logo      = WP_Charity_Golf_CPT::get_organization_logo($event_id);
        $org_name      = WP_Charity_Golf_CPT::get_organization_name($event_id);

        ob_start();
        ?>
        <div class="golf-kiosk-wrap" id="golfKioskContainer" data-event-id="<?php echo esc_attr($event_id); ?>">
            <?php if (!$is_authorized): ?>
                <!-- PASSCODE LOCKSCREEN -->
                <div class="golf-kiosk-lockscreen" id="kioskLockscreen">
                    <div class="golf-lock-card">
                        <?php
                        $lock_cobrand_html = WP_Charity_Golf_CPT::render_cobrand_lockup($event_id, 'lock');
                        if (!empty($lock_cobrand_html)):
                            echo $lock_cobrand_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        else: ?>
                            <div class="golf-lock-crest">
                                <span class="sg-icon" style="width:30px;height:30px;color:#ffffff;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg></span>
                            </div>
                        <?php endif; ?>
                        <span class="golf-badge-pill" style="margin-bottom:12px;"><?php esc_html_e('Staff Operations Gate', 'shotgun-golf-pro'); ?></span>
                        <h2 class="golf-lock-title"><?php echo esc_html($title); ?></h2>
                        <p class="golf-lock-subtitle"><?php esc_html_e('Enter the tournament committee passcode to access the morning check-in terminal and official scoring desk.', 'shotgun-golf-pro'); ?></p>

                        <form id="golfKioskLoginForm" class="golf-lock-form">
                            <input type="hidden" name="action" value="golf_staff_login">
                            <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('wp_golf_kiosk_nonce')); ?>">

                            <div class="golf-pin-input-wrap" style="position:relative; display:inline-block; width:100%; max-width:280px;">
                                <input type="password" id="kioskPinInput" name="pin" maxlength="8" placeholder="••••" autocomplete="off" autofocus inputmode="numeric" pattern="[0-9]*" style="padding-right:44px;">
                                <button type="button" id="btnTogglePinVisibility" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; font-size:16px; color:#64748b; padding:4px; display:flex; align-items:center;" title="<?php esc_attr_e('Show / Hide Passcode', 'shotgun-golf-pro'); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>

                            <div id="kioskLoginError" class="golf-lock-error" style="display:none;"></div>

                            <button type="submit" class="golf-btn golf-btn-primary golf-btn-block" id="btnUnlockKiosk">
                                <span class="btn-text"><?php esc_html_e('Unlock Operations Kiosk', 'shotgun-golf-pro'); ?></span>
                                <span class="btn-spinner" style="display:none;"><?php esc_html_e('Verifying...', 'shotgun-golf-pro'); ?></span>
                            </button>

                            <div class="golf-lock-footer">
                                <?php if (is_user_logged_in()): ?>
                                    <div style="font-size:13px; color:#64748b; margin-bottom:8px;">
                                        <?php esc_html_e('Signed in as:', 'shotgun-golf-pro'); ?> <strong><?php echo esc_html(wp_get_current_user()->display_name); ?></strong>
                                    </div>
                                    <?php if (current_user_can('edit_posts')): ?>
                                        <button type="button" class="golf-lock-link" id="btnAdminQuickUnlock" style="background:none; border:none; cursor:pointer; color:#166534; font-weight:700; padding:4px 0; display:inline-flex; align-items:center; gap:6px;">
                                            <span class="sg-icon" style="width:14px;height:14px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 2l-2 2m-1.5 1.5L14 9l-1.5-1.5L11 9l-1-1-4 4a5.5 5.5 0 1 0 7.78 7.78l4-4-1-1 1.5-1.5L17 12l3.5-3.5L22 7l-1-5z"/></svg></span>
                                            <span><?php esc_html_e('Unlock with Administrator Session →', 'shotgun-golf-pro'); ?></span>
                                        </button>
                                    <?php endif; ?>

                                    <?php if (current_user_can('manage_options')): 
                                        $kiosk_staff_pin = WP_Charity_Golf_Admin::get_staff_pin();
                                    ?>
                                        <div class="golf-admin-pin-assistant" style="margin-top:12px; padding:10px 14px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; text-align:left;">
                                            <div style="font-size:12px; font-weight:700; color:#475569; margin-bottom:6px; display:flex; align-items:center; justify-content:space-between;">
                                                <span><?php esc_html_e('Admin Passcode Assistant', 'shotgun-golf-pro'); ?></span>
                                                <span style="font-size:10px; background:#e2e8f0; color:#334155; padding:2px 6px; border-radius:4px;"><?php esc_html_e('Admin Only', 'shotgun-golf-pro'); ?></span>
                                            </div>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <span style="font-size:12px; color:#64748b;"><?php esc_html_e('Passcode:', 'shotgun-golf-pro'); ?></span>
                                                <code id="kioskAdminPinDisplay" data-pin="<?php echo esc_attr($kiosk_staff_pin); ?>" style="font-family:monospace; font-size:15px; font-weight:700; letter-spacing:3px; background:#ffffff; border:1px solid #cbd5e1; padding:2px 8px; border-radius:4px; color:#0f172a; min-width:48px; text-align:center;">••••</code>
                                                <button type="button" id="btnToggleKioskAdminPin" title="<?php esc_attr_e('Show / Hide Passcode', 'shotgun-golf-pro'); ?>" style="background:#fff; border:1px solid #cbd5e1; border-radius:4px; padding:4px 6px; cursor:pointer; display:inline-flex; align-items:center;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                </button>
                                                <button type="button" id="btnCopyKioskAdminPin" title="<?php esc_attr_e('Copy Passcode', 'shotgun-golf-pro'); ?>" style="background:#fff; border:1px solid #cbd5e1; border-radius:4px; padding:4px 6px; cursor:pointer; display:inline-flex; align-items:center;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                                </button>
                                                <button type="button" id="btnResetKioskAdminPin" title="<?php esc_attr_e('Reset Passcode', 'shotgun-golf-pro'); ?>" style="background:#fff; border:1px solid #cbd5e1; border-radius:4px; padding:4px 8px; cursor:pointer; color:#b45309; margin-left:auto; font-size:11px; font-weight:600;">
                                                    <?php esc_html_e('Reset', 'shotgun-golf-pro'); ?>
                                                </button>
                                            </div>
                                            <div id="kioskAdminPinFeedback" style="display:none; font-size:11px; color:#15803d; font-weight:600; margin-top:4px;"></div>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="<?php echo esc_url(wp_login_url(get_permalink())); ?>" class="golf-lock-link">
                                        <?php esc_html_e('Or sign in with WordPress admin account →', 'shotgun-golf-pro'); ?>
                                    </a>
                                <?php endif; ?>

                                <?php
                                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only standalone query parameter.
                                if (empty($_GET['standalone'])):
                                ?>
                                    <div style="margin-top:12px; padding-top:10px; border-top:1px dashed #e2e8f0;">
                                        <a href="<?php echo esc_url(add_query_arg('standalone', '1')); ?>" class="golf-lock-link" style="color:#c99738; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                                            <span class="sg-icon" style="width:14px;height:14px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg></span>
                                            <span><?php esc_html_e('Switch to Fullscreen Tablet Mode →', 'shotgun-golf-pro'); ?></span>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <!-- AUTHORIZED OPERATIONS DASHBOARD -->
                <?php
                // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                $registrations = get_posts([
                    'post_type'      => 'golf_registration',
                    'post_status'    => 'publish',
                    'posts_per_page' => -1,
                    'meta_query'     => [
                        [
                            'key'     => '_golf_event_id',
                            'value'   => $event_id,
                            'compare' => '=',
                        ],
                    ],
                    'orderby'        => 'date',
                    'order'          => 'ASC',
                ]);
                // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                ?>
                <div class="golf-kiosk-app" id="kioskApp">
                    <!-- Top Operational Bar -->
                    <header class="golf-kiosk-topbar">
                        <div class="kiosk-brand">
                            <?php
                            $kiosk_cobrand_html = WP_Charity_Golf_CPT::render_cobrand_lockup($event_id, 'kiosk');
                            if (!empty($kiosk_cobrand_html)): ?>
                                <div class="kiosk-org-logo-wrap" style="display:flex; align-items:center; justify-content:center; padding:6px 12px; background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.16); border-radius:8px;">
                                    <?php echo $kiosk_cobrand_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </div>
                            <?php else: ?>
                                <div class="kiosk-logo-badge">
                                    <span class="sg-icon" style="width:24px;height:24px;color:#ffffff;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg></span>
                                </div>
                            <?php endif; ?>
                            <div>
                                <h1 class="kiosk-event-title"><?php echo esc_html($title); ?></h1>
                                <div class="kiosk-meta">
                                    <span><?php echo esc_html($formatted_date); ?></span> &bull; 
                                    <span><?php echo esc_html($course); ?></span> &bull; 
                                    <span class="kiosk-live-badge"><span class="kiosk-live-dot"></span> Active Event Day</span>
                                </div>
                            </div>
                        </div>
                        <div class="kiosk-top-actions">
                            <!-- Offline Kiosk Status & Reconnect Sync -->
                            <div class="kiosk-connection-status" id="kioskConnectionStatus" title="<?php esc_attr_e('Live Network & Offline Sync Status', 'shotgun-golf-pro'); ?>">
                                <span class="kiosk-status-dot online" id="kioskStatusDot"></span>
                                <span class="kiosk-status-text" id="kioskStatusText"><?php esc_html_e('Online', 'shotgun-golf-pro'); ?></span>
                                <button type="button" class="kiosk-sync-btn" id="kioskSyncBtn" style="display:none;" title="<?php esc_attr_e('Sync offline queued check-ins to server', 'shotgun-golf-pro'); ?>">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
                                    <span id="kioskSyncCount">0</span> <?php esc_html_e('Queued', 'shotgun-golf-pro'); ?>
                                </button>
                            </div>

                            <button type="button" class="golf-kiosk-btn" style="background:#c99738; color:#0d2316; font-weight:700; border:none;" id="btnLaunchQrScanner">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                                <span><?php esc_html_e('Scan Golfer QR', 'shotgun-golf-pro'); ?></span>
                            </button>
                            <?php
                            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only standalone query parameter.
                            if (empty($_GET['standalone'])):
                            ?>
                                <a href="<?php echo esc_url(add_query_arg('standalone', '1')); ?>" class="golf-kiosk-btn golf-kiosk-btn-outline" style="border-color:#c99738; color:#c99738;" title="<?php esc_attr_e('Switch to edge-to-edge tablet app mode (removes website header & footer)', 'shotgun-golf-pro'); ?>">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                                    <span><?php esc_html_e('Tablet Mode', 'shotgun-golf-pro'); ?></span>
                                </a>
                            <?php endif; ?>
                            <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="golf-kiosk-btn golf-kiosk-btn-outline">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                                <span><?php esc_html_e('Public Page', 'shotgun-golf-pro'); ?></span>
                            </a>
                            <button type="button" class="golf-kiosk-btn golf-kiosk-btn-danger btn-lock-kiosk" id="btnLockKiosk" onclick="if(window.shotgunLockTerminal){ window.shotgunLockTerminal(); }">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                <span><?php esc_html_e('Lock Terminal', 'shotgun-golf-pro'); ?></span>
                            </button>
                        </div>
                    </header>

                    <!-- Pulse Metrics Strip -->
                    <div class="golf-kiosk-metrics">
                        <div class="kiosk-metric-card metric-checkin">
                            <div class="metric-icon">
                                <span class="sg-icon"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2"/><path d="M15.89 8.11C15.5 7.72 14.83 7 13.53 7h-2.54c-1.1 0-2 .9-2 2v4c0 .55.45 1 1 1s1-.45 1-1v-3.5h1.23l-1.8 7.19-2.82 2.82c-.39.39-.39 1.02 0 1.41.39.39 1.02.39 1.41 0l3.07-3.07 1.87-4.68.85 2.12c.18.45.54.79.99.93l3.65 1.15c.53.17 1.09-.13 1.25-.66.17-.53-.13-1.09-.66-1.25l-3.08-.97-1.42-3.55 1.77-1.77c.39-.39.39-1.02 0-1.41z"/></svg></span>
                            </div>
                            <div class="metric-data">
                                <span class="metric-num" id="kioskCheckedInCount"><?php echo esc_html($stats['checked_in']); ?> / <?php echo esc_html($stats['total_players']); ?></span>
                                <span class="metric-label"><?php esc_html_e('Golfers Checked In', 'shotgun-golf-pro'); ?></span>
                                <div class="kiosk-progress-bar">
                                    <?php $pct = min(100, round(($stats['checked_in'] / max(1, $stats['total_players'])) * 100)); ?>
                                    <div class="kiosk-progress-fill" id="kioskProgressBar" style="width: <?php echo esc_attr($pct); ?>%;"></div>
                                </div>
                            </div>
                        </div>

                        <div class="kiosk-metric-card">
                            <div class="metric-icon">
                                <span class="sg-icon"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg></span>
                            </div>
                            <div class="metric-data">
                                <span class="metric-num"><?php echo esc_html($stats['total_foursomes']); ?></span>
                                <span class="metric-label"><?php esc_html_e('Foursomes Registered', 'shotgun-golf-pro'); ?></span>
                                <span class="metric-sub"><?php echo esc_html($stats['available_slots']); ?> <?php esc_html_e('player slots open', 'shotgun-golf-pro'); ?></span>
                            </div>
                        </div>

                        <div class="kiosk-metric-card">
                            <div class="metric-icon">
                                <span class="sg-icon"><svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
                            </div>
                            <div class="metric-data">
                                <span class="metric-num"><?php echo esc_html($stats['total_sponsors']); ?></span>
                                <span class="metric-label"><?php esc_html_e('Corporate Sponsors', 'shotgun-golf-pro'); ?></span>
                                <span class="metric-sub"><?php esc_html_e('Banners & Signage', 'shotgun-golf-pro'); ?></span>
                            </div>
                        </div>

                        <div class="kiosk-metric-card metric-revenue">
                            <div class="metric-icon">
                                <span class="sg-icon"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 14.5h-2v-.89c-1.42-.25-2.5-1.12-2.5-2.61h1.75c0 .76.65 1.25 1.5 1.25.96 0 1.5-.47 1.5-1.15 0-.75-.54-1.07-1.8-1.42-1.6-.45-2.7-1.05-2.7-2.68 0-1.37 1.05-2.3 2.25-2.56V5.5h2v.89c1.28.24 2.22 1.06 2.27 2.36h-1.77c-.07-.63-.58-1-1.25-1-.77 0-1.25.4-1.25 1 0 .63.46.96 1.7 1.34 1.75.52 2.8 1.15 2.8 2.76 0 1.48-1.12 2.4-2.25 2.65v1z"/></svg></span>
                            </div>
                            <div class="metric-data">
                                <span class="metric-num">$<?php echo esc_html(number_format($stats['total_revenue'], 2)); ?></span>
                                <span class="metric-label"><?php esc_html_e('Total Gross Raised', 'shotgun-golf-pro'); ?></span>
                                <span class="metric-sub"><?php esc_html_e('Sponsors & Golfers', 'shotgun-golf-pro'); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Navigation Tabs -->
                    <div class="golf-kiosk-nav">
                        <button type="button" class="kiosk-tab-btn active" data-tab="checkinTab">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 11 12 14 22 4"></polyline><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                            <span>Morning Check-In Desk</span>
                        </button>
                        <button type="button" class="kiosk-tab-btn" data-tab="scoresTab">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
                            <span>Scores & Awards Desk</span>
                        </button>
                        <button type="button" class="kiosk-tab-btn" data-tab="exportsTab">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                            <span>Clubhouse Manifests</span>
                        </button>
                    </div>

                    <!-- TAB 1: CHECK-IN DESK -->
                    <section class="kiosk-tab-pane active" id="checkinTab">
                        <!-- Search & Quick Filters -->
                        <div class="kiosk-controls-row">
                            <div class="kiosk-search-wrap">
                                <svg class="kiosk-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                <input type="text" id="kioskSearchInput" placeholder="Instant Search: Type Golfer Name, Company, Captain, or Hole #...">
                                <button type="button" id="kioskSearchClear" style="display:none;">&times;</button>
                            </div>
                            <div class="kiosk-pills">
                                <button type="button" class="kiosk-filter-pill active" data-filter="all">All Teams (<?php echo count($registrations); ?>)</button>
                                <button type="button" class="kiosk-filter-pill" data-filter="pending">Pending Check-In</button>
                                <button type="button" class="kiosk-filter-pill" data-filter="checked">Checked In (<?php echo esc_html($stats['checked_in']); ?>)</button>
                                <button type="button" class="kiosk-filter-pill" data-filter="sponsor">Sponsors (<?php echo esc_html($stats['total_sponsors']); ?>)</button>
                                <button type="button" class="kiosk-filter-pill" data-filter="unpaired"><?php esc_html_e('Unpaired / House Teams', 'shotgun-golf-pro'); ?> (<?php echo esc_html($stats['unpaired_count']); ?>)</button>
                            </div>
                        </div>

                        <!-- Teams & Roster List -->
                        <div class="kiosk-roster-list" id="kioskRosterList">
                            <?php if (empty($registrations)): ?>
                                <div class="kiosk-empty-card">
                                    <h3>No registrations recorded yet.</h3>
                                    <p>Once players and sponsors register, their team cards will appear here for fast tournament check-in.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($registrations as $reg): 
                                    $reg_id      = $reg->ID;
                                    $is_waitlist = (bool) get_post_meta($reg_id, '_golf_is_waitlist', true);
                                    if ($is_waitlist) {
                                        continue; // Standby waitlist entries are hidden from check-in desk
                                    }
                                    $pkg_id      = get_post_meta($reg_id, '_golf_package_id', true);
                                    $company     = get_post_meta($reg_id, '_golf_purchaser_company', true);
                                    $purchaser   = get_post_meta($reg_id, '_golf_purchaser_name', true);
                                    $email       = get_post_meta($reg_id, '_golf_purchaser_email', true);
                                    $phone       = get_post_meta($reg_id, '_golf_purchaser_phone', true);
                                    $amount      = (float) get_post_meta($reg_id, '_golf_total_amount', true) ?: (float) get_post_meta($reg_id, '_golf_amount_paid', true);
                                    $pay_status  = get_post_meta($reg_id, '_golf_payment_status', true);
                                    $pay_method  = get_post_meta($reg_id, '_golf_payment_method', true) ?: 'check';
                                    $check_num   = get_post_meta($reg_id, '_golf_check_number', true);
                                    $is_paid     = in_array($pay_status, ['paid', 'completed', 'succeeded'], true);
                                    $mulligans   = WP_Charity_Golf_CPT::get_registration_mulligans($reg_id);
                                    $raffles     = WP_Charity_Golf_CPT::get_registration_raffles($reg_id);
                                    $hole        = get_post_meta($reg_id, '_golf_starting_hole', true);
                                    $checked_in  = (bool) get_post_meta($reg_id, '_golf_checked_in', true);
                                    $is_spon     = (bool) get_post_meta($reg_id, '_golf_is_sponsor', true);
                                    $group_id    = get_post_meta($reg_id, '_golf_foursome_group_id', true);
                                    $group_name  = get_post_meta($reg_id, '_golf_foursome_group_name', true);
                                    $cart_assign = get_post_meta($reg_id, '_golf_cart_assignment', true);
                                    $roster      = get_post_meta($reg_id, '_golf_roster_data', true);
                                    $players     = !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [];
                                    $is_unpaired = (!empty($group_id) || count($players) < 4 || $pkg_id === 'individual') ? '1' : '0';
                                    $team_name   = !empty($group_name) ? $group_name : (!empty($roster['team_name']) ? $roster['team_name'] : ($company ? $company : ($purchaser ? $purchaser . ' Team' : 'Team #' . $reg_id)));
                                    $pkg_name    = isset($packages[$pkg_id]) ? $packages[$pkg_id]['name'] : ucfirst($pkg_id);
                                    $search_text = strtolower($team_name . ' ' . $purchaser . ' ' . $company . ' ' . $email . ' ' . $phone . ' ' . $hole . ' ' . $pkg_name . ' ' . $group_name);
                                    foreach ($players as $p) {
                                        $search_text .= ' ' . strtolower(($p['name'] ?? '') . ' ' . ($p['email'] ?? ''));
                                    }
                                ?>
                                    <div class="kiosk-card <?php echo $checked_in ? 'is-checked-in' : 'is-pending'; ?> <?php echo $is_spon ? 'is-sponsor' : ''; ?>" 
                                         id="kioskCard-<?php echo esc_attr($reg_id); ?>"
                                         data-reg-id="<?php echo esc_attr($reg_id); ?>"
                                         data-checked="<?php echo $checked_in ? '1' : '0'; ?>"
                                         data-is-sponsor="<?php echo $is_spon ? '1' : '0'; ?>"
                                         data-unpaired="<?php echo esc_attr($is_unpaired); ?>"
                                         data-search="<?php echo esc_attr($search_text); ?>">
                                        
                                        <div class="kiosk-card-header">
                                            <div class="kiosk-team-info">
                                                <div class="kiosk-title-line">
                                                    <h3 class="kiosk-team-name"><?php echo esc_html($team_name); ?></h3>
                                                    <?php if (!empty($group_name)): ?>
                                                        <span class="kiosk-pkg-badge" style="background:#1e3a8a; color:#ffffff; font-weight:700;"><?php esc_html_e('House Foursome', 'shotgun-golf-pro'); ?><?php echo $cart_assign ? ' &bull; ' . esc_html($cart_assign) : ''; ?></span>
                                                    <?php endif; ?>
                                                    <span class="kiosk-pkg-badge badge-<?php echo esc_attr($pkg_id); ?>"><?php echo esc_html($pkg_name); ?></span>
                                                    <?php if ($is_paid): ?>
                                                        <span class="kiosk-price-badge">$<?php echo esc_html(number_format($amount, 2)); ?> Paid<?php echo !empty($check_num) ? ' (' . esc_html(__('Check #', 'shotgun-golf-pro') . $check_num) . ')' : ''; ?></span>
                                                    <?php else: ?>
                                                        <span class="kiosk-price-badge" style="background:#fef3c7; color:#92400e; border:1px solid #fde68a;">
                                                            ⏳ $<?php echo esc_html(number_format($amount, 2)); ?> <?php esc_html_e('Check Due', 'shotgun-golf-pro'); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="kiosk-contact-line">
                                                    <strong>Captain/Contact:</strong> <?php echo esc_html($purchaser); ?> &bull; 
                                                    <span><?php echo esc_html($phone); ?></span> &bull; 
                                                    <span><?php echo esc_html($email); ?></span>
                                                </div>
                                            </div>

                                            <div class="kiosk-card-actions">
                                                <div class="kiosk-hole-box">
                                                    <label>Hole #</label>
                                                    <input type="text" class="kiosk-hole-input" data-reg-id="<?php echo esc_attr($reg_id); ?>" value="<?php echo esc_attr($hole); ?>" placeholder="e.g. 1A" title="Enter Shotgun Starting Hole">
                                                </div>

                                                <button type="button" 
                                                        class="kiosk-checkin-btn <?php echo $checked_in ? 'is-checked' : ''; ?>" 
                                                        data-reg-id="<?php echo esc_attr($reg_id); ?>">
                                                    <span class="checkin-icon">
                                                        <?php if ($checked_in): ?>
                                                            <span class="sg-icon" style="width:14px;height:14px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></span>
                                                        <?php else: ?>
                                                            <span class="sg-icon" style="width:14px;height:14px;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg></span>
                                                        <?php endif; ?>
                                                    </span>
                                                    <span class="checkin-label"><?php echo $checked_in ? esc_html__('Checked In', 'shotgun-golf-pro') : esc_html__('Check In', 'shotgun-golf-pro'); ?></span>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Tournament Perks Counter -->
                                        <?php if ($mulligans > 0 || $raffles > 0): ?>
                                            <div class="kiosk-perks-strip">
                                                <span class="perks-label"><?php esc_html_e('Perks to Distribute:', 'shotgun-golf-pro'); ?></span>
                                                <?php if ($mulligans > 0): ?>
                                                    <span class="perk-badge perk-mulligan">
                                                        <span class="sg-icon" style="width:12px;height:12px;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M22 10V6c0-1.11-.9-2-2-2H4c-1.1 0-1.99.89-1.99 2v4c1.1 0 1.99.9 1.99 2s-.89 2-2 2v4c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2v-4c-1.1 0-2-.9-2-2s.9-2 2-2zm-9 7.5h-2v-2h2v2zm0-4.5h-2v-2h2v2zm0-4.5h-2v-2h2v2z"/></svg></span>
                                                        <span><?php echo esc_html($mulligans); ?> <?php esc_html_e('Mulligans', 'shotgun-golf-pro'); ?></span>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($raffles > 0): ?>
                                                    <span class="perk-badge perk-raffle">
                                                        <span class="sg-icon" style="width:12px;height:12px;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M20 4H4c-1.11 0-1.99.89-1.99 2L2 18c0 1.11.89 2 2 2h16c1.11 0 2-.89 2-2V6c0-1.11-.89-2-2-2zm-5 14H9v-2h6v2zm0-5H9v-2h6v2zm0-5H9V6h6v2z"/></svg></span>
                                                        <span><?php echo esc_html($raffles); ?> <?php esc_html_e('Raffle Tickets', 'shotgun-golf-pro'); ?></span>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Player Roster Table -->
                                        <div class="kiosk-roster-wrap">
                                            <?php if (!empty($players)): ?>
                                                <div class="kiosk-roster-grid">
                                                    <?php foreach ($players as $idx => $player): ?>
                                                        <div class="kiosk-player-pill">
                                                            <div class="player-num">#<?php echo (int) ($idx + 1); ?></div>
                                                            <div class="player-details">
                                                                <strong class="player-name"><?php echo esc_html($player['name'] ?? 'TBD'); ?></strong>
                                                                <span class="player-meta">
                                                                    <?php if (!empty($player['handicap'])): ?><span class="meta-tag">HCP: <?php echo esc_html($player['handicap']); ?></span><?php endif; ?>
                                                                    <?php if (!empty($player['shirt'])): ?><span class="meta-tag">Size: <?php echo esc_html($player['shirt']); ?></span><?php endif; ?>
                                                                    <?php if (!empty($player['email'])): ?><span class="meta-tag"><?php echo esc_html($player['email']); ?></span><?php endif; ?>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="kiosk-roster-pending">
                                                    <em>Roster names pending submission by captain. Check in allowed.</em>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>

                    <!-- TAB 2: SCORES & AWARDS DESK -->
                    <section class="kiosk-tab-pane" id="scoresTab" style="display:none;">
                        <?php
                        $scoring_status = class_exists('WP_Charity_Golf_Live_Scoring') ? WP_Charity_Golf_Live_Scoring::get_scoring_status($event_id) : 'closed';
                        $leaderboard    = class_exists('WP_Charity_Golf_Live_Scoring') ? WP_Charity_Golf_Live_Scoring::get_leaderboard($event_id, true) : [];
                        $live_teams     = $leaderboard['teams'] ?? [];
                        $tv_url         = class_exists('WP_Charity_Golf_Live_Scoring') ? WP_Charity_Golf_Live_Scoring::get_leaderboard_tv_url($event_id) : '';

                        $started_count  = 0;
                        $finished_count = 0;
                        $missing_count  = 0;
                        foreach ($live_teams as $lt) {
                            if ($lt['thru'] > 0) $started_count++;
                            if ($lt['thru'] >= 18) $finished_count++;
                            if ($lt['thru'] > 0 && $lt['thru'] < 18) $missing_count++;
                        }
                        ?>
                        <div class="kiosk-scores-card">
                            <div class="scores-header" style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:14px;">
                                <div>
                                    <h2 style="display:flex; align-items:center; gap:8px;">
                                        <span class="sg-icon" style="width:24px;height:24px;color:#c99738;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0 0 11 15.9V19H7v2h10v-2h-4v-3.1c1.91-.4 3.39-1.93 3.61-3.96C19.08 11.63 21 9.55 21 7V5c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/></svg></span>
                                        <?php esc_html_e('Tournament Scoring & Awards Desk', 'shotgun-golf-pro'); ?>
                                    </h2>
                                    <p><?php esc_html_e('Monitor live digital scorecards, apply committee overrides, certify podium champions with USGA retrogression, and broadcast to clubhouse television displays.', 'shotgun-golf-pro'); ?></p>
                                </div>
                                <div style="display:flex; gap:10px; align-items:center;">
                                    <?php if (!empty($tv_url)): ?>
                                        <a href="<?php echo esc_url($tv_url); ?>" target="_blank" class="golf-kiosk-btn" style="background:#1e293b; color:#ffffff; font-weight:700; border:none;" title="<?php esc_attr_e('Open 1080p Clubhouse TV Broadcast in new window', 'shotgun-golf-pro'); ?>">
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="15" rx="2" ry="2"/><polyline points="17 2 12 7 7 2"/></svg>
                                            <span><?php esc_html_e('Launch TV Broadcast ↗', 'shotgun-golf-pro'); ?></span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Live Scoring Engine Controller Strip -->
                            <div class="kiosk-live-scoring-bar">
                                <div class="kiosk-scoring-status-indicator">
                                    <span class="kiosk-status-dot status-<?php echo esc_attr($scoring_status); ?>" id="kioskScoringDot"></span>
                                    <div>
                                        <div class="kiosk-status-label"><?php esc_html_e('Mobile Scoring State:', 'shotgun-golf-pro'); ?></div>
                                        <strong class="kiosk-status-text" id="kioskScoringStatusText">
                                            <?php
                                            if ($scoring_status === 'live') {
                                                echo esc_html__('LIVE • Accepting Hole Scores', 'shotgun-golf-pro');
                                            } elseif ($scoring_status === 'certified') {
                                                echo esc_html__('CERTIFIED • Results & Podium Locked', 'shotgun-golf-pro');
                                            } else {
                                                echo esc_html__('CLOSED • Scoring Suspended', 'shotgun-golf-pro');
                                            }
                                            ?>
                                        </strong>
                                    </div>
                                </div>

                                <div class="kiosk-scoring-actions">
                                    <button type="button" class="golf-kiosk-btn golf-kiosk-btn-sm" id="btnOpenScoring" <?php echo ($scoring_status === 'live') ? 'disabled style="opacity:0.6;"' : ''; ?>>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                        <span><?php esc_html_e('Open Live Scoring', 'shotgun-golf-pro'); ?></span>
                                    </button>
                                    <button type="button" class="golf-kiosk-btn golf-kiosk-btn-sm golf-kiosk-btn-outline" id="btnCloseScoring" <?php echo ($scoring_status === 'closed') ? 'disabled style="opacity:0.6;"' : ''; ?>>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                                        <span><?php esc_html_e('Close Scoring', 'shotgun-golf-pro'); ?></span>
                                    </button>
                                    <button type="button" class="golf-kiosk-btn golf-kiosk-btn-sm" style="background:#c99738; color:#0d2316; font-weight:800; border:none;" id="btnCertifyScoring">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                        <span><?php esc_html_e('Certify & Lock Podium', 'shotgun-golf-pro'); ?></span>
                                    </button>
                                </div>
                            </div>

                            <!-- Pulse Strip: Realtime Team Field Metrics -->
                            <div class="kiosk-scoring-overview-strip">
                                <div class="scoring-stat-pill">
                                    <span class="stat-num"><?php echo (int) count($live_teams); ?></span>
                                    <span class="stat-lbl"><?php esc_html_e('Field Teams', 'shotgun-golf-pro'); ?></span>
                                </div>
                                <div class="scoring-stat-pill">
                                    <span class="stat-num" id="kioskStartedCount"><?php echo (int) $started_count; ?></span>
                                    <span class="stat-lbl"><?php esc_html_e('On Course', 'shotgun-golf-pro'); ?></span>
                                </div>
                                <div class="scoring-stat-pill">
                                    <span class="stat-num" id="kioskFinishedCount"><?php echo (int) $finished_count; ?></span>
                                    <span class="stat-lbl"><?php esc_html_e('Finished (18 Holes)', 'shotgun-golf-pro'); ?></span>
                                </div>
                                <div class="scoring-stat-pill <?php echo $missing_count > 0 ? 'alert' : ''; ?>" id="kioskMissingPill">
                                    <span class="stat-num" id="kioskMissingCount"><?php echo (int) $missing_count; ?></span>
                                    <span class="stat-lbl"><?php esc_html_e('Incomplete / Missing Holes', 'shotgun-golf-pro'); ?></span>
                                </div>
                            </div>

                            <!-- Live Team Scoring Table & Committee Overrides -->
                            <div class="kiosk-live-table-wrap" style="margin:24px 0;">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                                    <h3 style="margin:0; font-size:16px; font-weight:800; color:#0f172a; display:flex; align-items:center; gap:8px;">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                                        <?php esc_html_e('Live Team Scoring Desk & Committee Overrides', 'shotgun-golf-pro'); ?>
                                    </h3>
                                    <span style="font-size:12px; color:#64748b;"><?php esc_html_e('USGA scramble tie-breakers applied automatically. Click "Override / Edit" to enter paper scorecards.', 'shotgun-golf-pro'); ?></span>
                                </div>

                                <div style="overflow-x:auto;">
                                    <table class="kiosk-live-scores-table">
                                        <thead>
                                            <tr>
                                                <th style="width:50px; text-align:center;"><?php esc_html_e('Rank', 'shotgun-golf-pro'); ?></th>
                                                <th><?php esc_html_e('Team / Captain', 'shotgun-golf-pro'); ?></th>
                                                <th style="width:70px; text-align:center;"><?php esc_html_e('Start', 'shotgun-golf-pro'); ?></th>
                                                <th style="width:70px; text-align:center;"><?php esc_html_e('Thru', 'shotgun-golf-pro'); ?></th>
                                                <th style="width:90px; text-align:center;"><?php esc_html_e('To Par', 'shotgun-golf-pro'); ?></th>
                                                <th style="width:70px; text-align:center;"><?php esc_html_e('Gross', 'shotgun-golf-pro'); ?></th>
                                                <th style="width:70px; text-align:center;"><?php esc_html_e('Putts', 'shotgun-golf-pro'); ?></th>
                                                <th><?php esc_html_e('Status / Warnings', 'shotgun-golf-pro'); ?></th>
                                                <th style="text-align:right; width:220px;"><?php esc_html_e('Actions', 'shotgun-golf-pro'); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody id="kioskLiveScoresTbody">
                                            <?php if (empty($live_teams)): ?>
                                                <tr>
                                                    <td colspan="9" style="text-align:center; padding:24px; color:#64748b;">
                                                        <?php esc_html_e('No registered teams recorded for this tournament yet.', 'shotgun-golf-pro'); ?>
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($live_teams as $lt): 
                                                    $is_done = ($lt['thru'] >= 18);
                                                    $has_started = ($lt['thru'] > 0);
                                                    $missing_holes = [];
                                                    for ($h = 1; $h <= 18; $h++) {
                                                        if (!isset($lt['scores'][$h]['g']) || $lt['scores'][$h]['g'] === '' || $lt['scores'][$h]['g'] === null) {
                                                            $missing_holes[] = $h;
                                                        }
                                                    }
                                                    $score_url = class_exists('WP_Charity_Golf_Live_Scoring') ? WP_Charity_Golf_Live_Scoring::get_scorecard_url($lt['registration_id']) : '';
                                                    $to_par_class = 'even';
                                                    if ($lt['to_par'] < 0) $to_par_class = 'under';
                                                    elseif ($lt['to_par'] > 0) $to_par_class = 'over';
                                                ?>
                                                    <tr id="teamRow-<?php echo esc_attr($lt['registration_id']); ?>">
                                                        <td style="text-align:center; font-weight:800; font-size:14px; color:#0f172a;">
                                                            <?php echo esc_html($lt['rank']); ?>
                                                        </td>
                                                        <td>
                                                            <strong style="color:#0f172a; font-size:14px; display:block;"><?php echo esc_html($lt['team_name']); ?></strong>
                                                            <?php if (!empty($lt['players'])): ?>
                                                                <span style="font-size:11px; color:#64748b;"><?php echo esc_html(implode(' &bull; ', $lt['players'])); ?></span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td style="text-align:center;">
                                                            <span class="kiosk-hole-badge"><?php echo esc_html($lt['starting_hole']); ?></span>
                                                        </td>
                                                        <td style="text-align:center; font-weight:700; color:#334155;">
                                                            <?php echo esc_html($lt['thru']); ?>/18
                                                        </td>
                                                        <td style="text-align:center;">
                                                            <span class="kiosk-to-par-badge <?php echo esc_attr($to_par_class); ?>">
                                                                <?php echo esc_html($lt['to_par_display']); ?>
                                                            </span>
                                                        </td>
                                                        <td style="text-align:center; font-weight:700; font-size:14px; color:#0f172a;">
                                                            <?php echo $has_started ? esc_html($lt['total']) : '—'; ?>
                                                        </td>
                                                        <td style="text-align:center; color:#64748b; font-weight:600;">
                                                            <?php echo $has_started ? esc_html($lt['putts']) : '—'; ?>
                                                        </td>
                                                        <td>
                                                            <?php if ($is_done): ?>
                                                                <span class="kiosk-status-badge complete">
                                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                                    <?php esc_html_e('Card Complete', 'shotgun-golf-pro'); ?>
                                                                </span>
                                                            <?php elseif ($has_started): ?>
                                                                <span class="kiosk-status-badge in-progress">
                                                                    <?php
                                                                    /* translators: %d: number of missing holes */
                                                                    printf(esc_html__('Playing (Needs %d holes)', 'shotgun-golf-pro'), (int) count($missing_holes));
                                                                    ?>
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="kiosk-status-badge pending">
                                                                    <?php esc_html_e('Not Started', 'shotgun-golf-pro'); ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td style="text-align:right; white-space:nowrap;">
                                                            <button type="button" class="kiosk-table-btn btn-copy-score-url" data-url="<?php echo esc_attr($score_url); ?>" title="<?php esc_attr_e('Copy mobile scorecard URL for players', 'shotgun-golf-pro'); ?>">
                                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                                                <span><?php esc_html_e('Scorecard Link', 'shotgun-golf-pro'); ?></span>
                                                            </button>
                                                            <button type="button" class="kiosk-table-btn kiosk-table-btn-primary btn-override-score" 
                                                                    data-reg-id="<?php echo esc_attr($lt['registration_id']); ?>" 
                                                                    data-team="<?php echo esc_attr($lt['team_name']); ?>" 
                                                                    data-start="<?php echo esc_attr($lt['starting_hole']); ?>" 
                                                                    data-scores='<?php echo esc_attr(wp_json_encode($lt['scores'])); ?>'>
                                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                                                <span><?php esc_html_e('Override / Edit', 'shotgun-golf-pro'); ?></span>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Awards & Podium Form -->
                            <form id="kioskAwardsForm" style="border-top:1px solid #f1f5f9; padding-top:24px;">
                                <input type="hidden" name="action" value="golf_save_awards">
                                <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">
                                <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('wp_golf_kiosk_nonce')); ?>">

                                <h3 style="margin:0 0 14px; font-size:16px; font-weight:800; color:#0f172a;">
                                    <?php esc_html_e('Official Podium Champions & Website Showcase', 'shotgun-golf-pro'); ?>
                                </h3>

                                <!-- Event Status Toggle -->
                                <div class="kiosk-form-box status-selector-box">
                                    <label><strong><?php esc_html_e('Tournament Public Status:', 'shotgun-golf-pro'); ?></strong></label>
                                    <div class="status-options">
                                        <label class="radio-label">
                                            <input type="radio" name="event_status" value="upcoming" <?php checked($status, 'upcoming'); ?>>
                                            <span><?php esc_html_e('Registration Open / In Progress', 'shotgun-golf-pro'); ?></span>
                                        </label>
                                        <label class="radio-label">
                                            <input type="radio" name="event_status" value="closed" <?php checked($status, 'closed'); ?>>
                                            <span><?php esc_html_e('Registration Closed (Waitlist)', 'shotgun-golf-pro'); ?></span>
                                        </label>
                                        <label class="radio-label highlight-completed">
                                            <input type="radio" name="event_status" value="completed" <?php checked($status, 'completed'); ?>>
                                            <span><strong><?php esc_html_e('Completed (Show Champion Podium on Website)', 'shotgun-golf-pro'); ?></strong></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="kiosk-scores-grid">
                                    <!-- 1st Place Champions -->
                                    <div class="score-tier-card gold-champ">
                                        <div class="tier-crown">
                                            <span class="sg-icon" style="width:28px;height:28px;color:#c99738;"><svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
                                        </div>
                                        <h3><?php esc_html_e('1st Place Tournament Champions', 'shotgun-golf-pro'); ?></h3>
                                        <div class="kiosk-field">
                                            <label><?php esc_html_e('Champion Team / Captain Name', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="champ_team" id="champTeamInput" value="<?php echo esc_attr($awards['champ_team'] ?? ''); ?>" placeholder="e.g. Pinnacle Health Foursome">
                                        </div>
                                        <div class="kiosk-field">
                                            <label><?php esc_html_e('Official Score', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="champ_score" id="champScoreInput" value="<?php echo esc_attr($awards['champ_score'] ?? ''); ?>" placeholder="e.g. 54 (-18)">
                                        </div>
                                    </div>

                                    <!-- 2nd Place -->
                                    <div class="score-tier-card silver-champ">
                                        <div class="tier-crown">
                                            <span class="sg-icon" style="width:28px;height:28px;color:#94a3b8;"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8" r="6"/><path d="M15.4 14.5L18 22l-6-3-6 3 2.6-7.5"/></svg></span>
                                        </div>
                                        <h3><?php esc_html_e('2nd Place Runners Up', 'shotgun-golf-pro'); ?></h3>
                                        <div class="kiosk-field">
                                            <label><?php esc_html_e('Team / Captain Name', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="second_team" id="secondTeamInput" value="<?php echo esc_attr($awards['second_team'] ?? ''); ?>" placeholder="e.g. Georgia Power Team">
                                        </div>
                                        <div class="kiosk-field">
                                            <label><?php esc_html_e('Score', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="second_score" id="secondScoreInput" value="<?php echo esc_attr($awards['second_score'] ?? ''); ?>" placeholder="e.g. 56 (-16)">
                                        </div>
                                    </div>

                                    <!-- 3rd Place -->
                                    <div class="score-tier-card bronze-champ">
                                        <div class="tier-crown">
                                            <span class="sg-icon" style="width:28px;height:28px;color:#b45309;"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8" r="6"/><path d="M15.4 14.5L18 22l-6-3-6 3 2.6-7.5"/></svg></span>
                                        </div>
                                        <h3><?php esc_html_e('3rd Place Podium', 'shotgun-golf-pro'); ?></h3>
                                        <div class="kiosk-field">
                                            <label><?php esc_html_e('Team / Captain Name', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="third_team" id="thirdTeamInput" value="<?php echo esc_attr($awards['third_team'] ?? ''); ?>" placeholder="e.g. Marcus Johnson Team">
                                        </div>
                                        <div class="kiosk-field">
                                            <label><?php esc_html_e('Score', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="third_score" id="thirdScoreInput" value="<?php echo esc_attr($awards['third_score'] ?? ''); ?>" placeholder="e.g. 58 (-14)">
                                        </div>
                                    </div>
                                </div>

                                <!-- Contests & Scorecard -->
                                <div class="kiosk-contests-row">
                                    <div class="kiosk-field">
                                        <label style="display:inline-flex; align-items:center; gap:6px;">
                                            <span class="sg-icon" style="width:14px;height:14px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="5" r="3"/><path d="M12 8v13"/><path d="M9 21h6"/></svg></span>
                                            <span><?php esc_html_e('Longest Drive Winner', 'shotgun-golf-pro'); ?></span>
                                        </label>
                                        <input type="text" name="longest_drive" value="<?php echo esc_attr($awards['longest_drive'] ?? ''); ?>" placeholder="e.g. David Williams (Hole #9 - 315 yds)">
                                    </div>
                                    <div class="kiosk-field">
                                        <label style="display:inline-flex; align-items:center; gap:6px;">
                                            <span class="sg-icon" style="width:14px;height:14px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg></span>
                                            <span><?php esc_html_e('Closest to Pin Winner', 'shotgun-golf-pro'); ?></span>
                                        </label>
                                        <input type="text" name="closest_pin" value="<?php echo esc_attr($awards['closest_pin'] ?? ''); ?>" placeholder="e.g. Robert Smith (Hole #14 - 2ft 4in)">
                                    </div>
                                    <div class="kiosk-field full-width">
                                        <label style="display:inline-flex; align-items:center; gap:6px;">
                                            <span class="sg-icon" style="width:14px;height:14px;color:#64748b;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>
                                            <span><?php esc_html_e('Official Scorecard PDF Link (Optional)', 'shotgun-golf-pro'); ?></span>
                                        </label>
                                        <input type="url" name="scorecard_url" value="<?php echo esc_attr($awards['scorecard_url'] ?? ''); ?>" placeholder="https://example.com/scorecard.pdf">
                                    </div>
                                </div>

                                <div class="kiosk-form-actions">
                                    <button type="submit" class="golf-btn golf-btn-primary golf-btn-large" id="btnSaveScores">
                                        <span class="btn-text"><?php esc_html_e('Save Scores & Publish to Leaderboard', 'shotgun-golf-pro'); ?></span>
                                        <span class="btn-spinner" style="display:none;"><?php esc_html_e('Saving...', 'shotgun-golf-pro'); ?></span>
                                    </button>
                                    <span id="scoresFeedback" class="scores-feedback" style="display:none;"></span>
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- TAB 3: CLUBHOUSE MANIFESTS & EXPORTS -->
                    <section class="kiosk-tab-pane" id="exportsTab" style="display:none;">
                        <div class="kiosk-exports-grid">
                            <div class="kiosk-export-card">
                                <div class="export-icon">
                                    <span class="sg-icon" style="width:24px;height:24px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg></span>
                                </div>
                                <h3><?php esc_html_e('Cart Scorecards Manifest', 'shotgun-golf-pro'); ?></h3>
                                <p><?php esc_html_e('Printable roster with starting holes, cart assignments, and direct mobile scoring links for carts.', 'shotgun-golf-pro'); ?></p>
                                <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('cart_scorecards', $event_id)); ?>" class="golf-btn golf-btn-primary" target="_blank">
                                    <?php esc_html_e('Download Cart Scorecards (CSV)', 'shotgun-golf-pro'); ?>
                                </a>
                            </div>

                            <div class="kiosk-export-card">
                                <div class="export-icon">
                                    <span class="sg-icon" style="width:24px;height:24px;color:#123e25;"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="4" r="2"/><path d="M15.89 8.11C15.5 7.72 14.83 7 13.53 7h-2.54c-1.1 0-2 .9-2 2v4c0 .55.45 1 1 1s1-.45 1-1v-3.5h1.23l-1.8 7.19-2.82 2.82c-.39.39-.39 1.02 0 1.41.39.39 1.02.39 1.41 0l3.07-3.07 1.87-4.68.85 2.12c.18.45.54.79.99.93l3.65 1.15c.53.17 1.09-.13 1.25-.66.17-.53-.13-1.09-.66-1.25l-3.08-.97-1.42-3.55 1.77-1.77c.39-.39.39-1.02 0-1.41z"/></svg></span>
                                </div>
                                <h3><?php esc_html_e('Pro Shop Cart Manifest', 'shotgun-golf-pro'); ?></h3>
                                <p><?php esc_html_e('Ready-to-print manifest for the golf course pro shop to stage carts, bag drops, and player pairings.', 'shotgun-golf-pro'); ?></p>
                                <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('pro_shop', $event_id)); ?>" class="golf-btn golf-btn-secondary" target="_blank">
                                    <?php esc_html_e('Download Cart Manifest (CSV)', 'shotgun-golf-pro'); ?>
                                </a>
                            </div>

                            <div class="kiosk-export-card">
                                <div class="export-icon">
                                    <span class="sg-icon" style="width:24px;height:24px;color:#123e25;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg></span>
                                </div>
                                <h3><?php esc_html_e('Tee Sign & Banner List', 'shotgun-golf-pro'); ?></h3>
                                <p><?php esc_html_e('Sponsorship tiers, company names, hole assignments, and high-res logo links for the print vendor.', 'shotgun-golf-pro'); ?></p>
                                <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('signage', $event_id)); ?>" class="golf-btn golf-btn-secondary" target="_blank">
                                    <?php esc_html_e('Download Signage List (CSV)', 'shotgun-golf-pro'); ?>
                                </a>
                            </div>

                            <div class="kiosk-export-card">
                                <div class="export-icon">
                                    <span class="sg-icon" style="width:24px;height:24px;color:#123e25;"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 14.5h-2v-.89c-1.42-.25-2.5-1.12-2.5-2.61h1.75c0 .76.65 1.25 1.5 1.25.96 0 1.5-.47 1.5-1.15 0-.75-.54-1.07-1.8-1.42-1.6-.45-2.7-1.05-2.7-2.68 0-1.37 1.05-2.3 2.25-2.56V5.5h2v.89c1.28.24 2.22 1.06 2.27 2.36h-1.77c-.07-.63-.58-1-1.25-1-.77 0-1.25.4-1.25 1 0 .63.46.96 1.7 1.34 1.75.52 2.8 1.15 2.8 2.76 0 1.48-1.12 2.4-2.25 2.65v1z"/></svg></span>
                                </div>
                                <h3><?php esc_html_e('Treasurer Financial Audit', 'shotgun-golf-pro'); ?></h3>
                                <p><?php esc_html_e('Reconciliation report for the foundation board with transactions, purchaser info, and gross totals.', 'shotgun-golf-pro'); ?></p>
                                <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('financial', $event_id)); ?>" class="golf-btn golf-btn-outline" target="_blank">
                                    <?php esc_html_e('Download Financial Audit (CSV)', 'shotgun-golf-pro'); ?>
                                </a>
                            </div>
                        </div>
                    </section>

                    <!-- Tablet Camera QR Scanner Modal -->
                    <div id="golfQrModal" class="golf-qr-modal" style="display:none;">
                        <div class="golf-qr-backdrop" id="golfQrBackdrop"></div>
                        <div class="golf-qr-dialog">
                            <div class="golf-qr-dialog-header">
                                <div style="display:flex; align-items:center; gap:8px;">
                                    <span class="sg-icon" style="width:18px;height:18px;color:#ffffff;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg></span>
                                    <h3 style="margin:0; font-size:17px; color:#ffffff; font-weight:700;"><?php esc_html_e('FastPass Golfer QR Scanner', 'shotgun-golf-pro'); ?></h3>
                                </div>
                                <button type="button" class="golf-qr-close" id="btnCloseQrModal" aria-label="Close">&times;</button>
                            </div>
                            <div class="golf-qr-body">
                                <div class="golf-qr-viewport-wrap" id="golfQrViewportWrap">
                                    <video id="golfQrVideo" autoplay playsinline muted></video>
                                    <div class="golf-qr-crosshair">
                                        <div class="golf-qr-scanline"></div>
                                    </div>
                                    <div id="golfQrCameraError" class="golf-qr-cam-error" style="display:none;">
                                        <span class="sg-icon" style="width:32px;height:32px;color:#94a3b8;display:block;margin:0 auto 8px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg></span>
                                        <p><?php esc_html_e('Camera access unavailable. Point tablet or enter Pass # below.', 'shotgun-golf-pro'); ?></p>
                                    </div>
                                </div>
                                <p class="golf-qr-instruction"><?php esc_html_e('Hold tablet camera steady over the golfer FastPass QR code on phone or printed sheet.', 'shotgun-golf-pro'); ?></p>
                                
                                <div class="golf-qr-manual-row">
                                    <input type="text" id="manualPassIdInput" placeholder="<?php esc_html_e('Or enter Pass # / Reg ID (e.g. 48)', 'shotgun-golf-pro'); ?>">
                                    <button type="button" class="golf-btn golf-btn-primary" id="btnManualPassCheckin"><?php esc_html_e('Check In', 'shotgun-golf-pro'); ?></button>
                                </div>
                            </div>
                            <div id="golfQrScanResult" class="golf-qr-result" style="display:none;"></div>
                        </div>
                    </div>

                    <!-- Committee Hole Score Override Modal -->
                    <div id="golfScoreOverrideModal" class="golf-override-modal" style="display:none;">
                        <div class="golf-override-backdrop" id="golfOverrideBackdrop"></div>
                        <div class="golf-override-dialog">
                            <div class="golf-override-header">
                                <div>
                                    <span class="golf-badge-pill" style="margin-bottom:6px;"><?php esc_html_e('Committee Scorecard Override', 'shotgun-golf-pro'); ?></span>
                                    <h3 id="overrideTeamTitle" style="margin:0; font-size:18px; color:#ffffff; font-weight:800;">Team Name</h3>
                                    <span id="overrideTeamSubtitle" style="font-size:12px; color:#cbd5e1;">Starting Hole: 1A</span>
                                </div>
                                <button type="button" class="golf-override-close" id="btnCloseOverrideModal">&times;</button>
                            </div>
                            <form id="golfScoreOverrideForm" class="golf-override-body">
                                <input type="hidden" id="overrideRegId" name="registration_id" value="">
                                <input type="hidden" id="overrideEventId" name="event_id" value="<?php echo esc_attr($event_id); ?>">

                                <div class="golf-override-grid">
                                    <!-- Front 9 -->
                                    <div class="override-nine-card">
                                        <h4><?php esc_html_e('Front 9 (Holes 1 – 9)', 'shotgun-golf-pro'); ?></h4>
                                        <table class="override-table">
                                            <thead>
                                                <tr>
                                                    <th><?php esc_html_e('Hole', 'shotgun-golf-pro'); ?></th>
                                                    <th><?php esc_html_e('Par', 'shotgun-golf-pro'); ?></th>
                                                    <th><?php esc_html_e('Gross Score', 'shotgun-golf-pro'); ?></th>
                                                    <th><?php esc_html_e('Putts', 'shotgun-golf-pro'); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php for ($h = 1; $h <= 9; $h++): 
                                                    $par = isset($course_holes[$h-1]['par']) ? $course_holes[$h-1]['par'] : 4;
                                                ?>
                                                    <tr>
                                                        <td><strong>#<?php echo (int) $h; ?></strong></td>
                                                        <td><span class="hole-par-pill">Par <?php echo (int) $par; ?></span></td>
                                                        <td>
                                                            <input type="number" min="1" max="15" class="override-gross-input" data-hole="<?php echo (int) $h; ?>" data-par="<?php echo (int) $par; ?>" placeholder="—">
                                                        </td>
                                                        <td>
                                                            <input type="number" min="0" max="9" class="override-putts-input" data-hole="<?php echo (int) $h; ?>" placeholder="—">
                                                        </td>
                                                    </tr>
                                                <?php endfor; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                    <!-- Back 9 -->
                                    <div class="override-nine-card">
                                        <h4><?php esc_html_e('Back 9 (Holes 10 – 18)', 'shotgun-golf-pro'); ?></h4>
                                        <table class="override-table">
                                            <thead>
                                                <tr>
                                                    <th><?php esc_html_e('Hole', 'shotgun-golf-pro'); ?></th>
                                                    <th><?php esc_html_e('Par', 'shotgun-golf-pro'); ?></th>
                                                    <th><?php esc_html_e('Gross Score', 'shotgun-golf-pro'); ?></th>
                                                    <th><?php esc_html_e('Putts', 'shotgun-golf-pro'); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php for ($h = 10; $h <= 18; $h++): 
                                                    $par = isset($course_holes[$h-1]['par']) ? $course_holes[$h-1]['par'] : 4;
                                                ?>
                                                    <tr>
                                                        <td><strong>#<?php echo (int) $h; ?></strong></td>
                                                        <td><span class="hole-par-pill">Par <?php echo (int) $par; ?></span></td>
                                                        <td>
                                                            <input type="number" min="1" max="15" class="override-gross-input" data-hole="<?php echo (int) $h; ?>" data-par="<?php echo (int) $par; ?>" placeholder="—">
                                                        </td>
                                                        <td>
                                                            <input type="number" min="0" max="9" class="override-putts-input" data-hole="<?php echo (int) $h; ?>" placeholder="—">
                                                        </td>
                                                    </tr>
                                                <?php endfor; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Live Calculated Override Summary -->
                                <div class="override-summary-strip">
                                    <div class="summary-metric">
                                        <span class="lbl"><?php esc_html_e('Holes Thru', 'shotgun-golf-pro'); ?></span>
                                        <strong id="overrideThruDisplay">0 / 18</strong>
                                    </div>
                                    <div class="summary-metric">
                                        <span class="lbl"><?php esc_html_e('Gross Total', 'shotgun-golf-pro'); ?></span>
                                        <strong id="overrideTotalDisplay">0</strong>
                                    </div>
                                    <div class="summary-metric">
                                        <span class="lbl"><?php esc_html_e('Score to Par', 'shotgun-golf-pro'); ?></span>
                                        <strong id="overrideToParDisplay" class="to-par-tag">E</strong>
                                    </div>
                                    <div class="summary-metric">
                                        <span class="lbl"><?php esc_html_e('Total Putts', 'shotgun-golf-pro'); ?></span>
                                        <strong id="overridePuttsDisplay">0</strong>
                                    </div>
                                </div>

                                <div id="overrideModalFeedback" class="override-feedback" style="display:none;"></div>

                                <div class="golf-override-actions">
                                    <button type="button" class="golf-btn golf-btn-secondary" id="btnCancelOverride"><?php esc_html_e('Cancel', 'shotgun-golf-pro'); ?></button>
                                    <button type="submit" class="golf-btn golf-btn-primary" id="btnSaveOverride">
                                        <span class="btn-text"><?php esc_html_e('Save & Recalculate Leaderboard', 'shotgun-golf-pro'); ?></span>
                                        <span class="btn-spinner" style="display:none;"><?php esc_html_e('Saving Overrides...', 'shotgun-golf-pro'); ?></span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

