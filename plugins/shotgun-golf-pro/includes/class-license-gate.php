<?php

/**
 * License Gatekeeper & Feature Permissions Engine
 *
 * Centralizes all feature authorization checks, graceful degradation rules,
 * and commercial upgrade paths across Shotgun Golf Pro.
 *
 * @package Shotgun_Pro_Golf
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Shotgun_Pro_Gate {
    /**
     * Check if site is authorized to use Premium features.
     *
     * Uses Freemius's official preprocessor directives (__premium_only) so the
     * generated Free Starter build deployed to WordPress.org SVN contains zero
     * locked code (100% compliant with WordPress.org Guidelines 5 & 6), while
     * the Freemius Pro build enforces license validation.
     */
    public static function is_premium_active() : bool {
        $is_active = false;
        if ( function_exists( 'shotgun_pro_fs' ) ) {
        }
        return (bool) apply_filters( 'shotgun_pro_is_premium_active', $is_active );
    }

    /**
     * Gate: Automated Online Payment Gateways (Stripe & PayPal)
     *
     * Free Starter: Offline Check / Cash at Door RSVP only.
     * Shotgun Golf Pro: Instant Credit Card & PayPal processing.
     */
    public static function can_accept_online_payments() : bool {
        return self::is_premium_active();
    }

    /**
     * Gate: Standalone Tablet Operations Kiosk (?standalone=1)
     */
    public static function can_use_kiosk() : bool {
        return self::is_premium_active();
    }

    /**
     * Gate: Multi-Year Event Cloner
     */
    public static function can_use_cloner() : bool {
        return self::is_premium_active();
    }

    /**
     * Gate: Advanced Clubhouse Manifests (Pro Shop Cart, Tee Signs, Quid Pro Quo Tax Audit)
     *
     * Note: Standard Attendee CSV export remains available in the Free Starter tier.
     */
    public static function can_use_advanced_manifests() : bool {
        return self::is_premium_active();
    }

    /**
     * Gate: Captain "Manage My Foursome" Portal & QR FastPass Scanner
     */
    public static function can_use_foursome_portal() : bool {
        return self::is_premium_active();
    }

    /**
     * Gate: Live Hole-by-Hole Mobile Scoring & Clubhouse TV Leaderboard
     */
    public static function can_use_live_scoring() : bool {
        return self::is_premium_active();
    }

    /**
     * Gate: Official IRS 501(c)(3) Native PDF 1.4 Vector Tax Receipt Engine
     */
    public static function can_use_pdf_receipts() : bool {
        return self::is_premium_active();
    }

    /**
     * Get Freemius Upgrade URL for in-app upsell CTAs
     */
    public static function get_upgrade_url() : string {
        $fs = ( function_exists( 'shotgun_pro_fs' ) ? shotgun_pro_fs() : null );
        if ( $fs && method_exists( $fs, 'get_upgrade_url' ) ) {
            return $fs->get_upgrade_url();
        }
        return admin_url( 'admin.php?page=shotgun-golf-pro' );
    }

    /**
     * Render an elegant inline Pro Upgrade Banner for gated admin tabs
     */
    public static function render_upgrade_card( string $feature_title, string $feature_desc, string $badge = 'PRO FEATURE' ) : string {
        $upgrade_url = esc_url( self::get_upgrade_url() );
        ob_start();
        ?>
        <div class="shotgun-golf-pro-upgrade-card" style="background: linear-gradient(135deg, #0d2818 0%, #123e25 100%); border: 1px solid rgba(201, 151, 56, 0.35); border-radius: 12px; padding: 28px; margin: 24px 0; color: #ffffff; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
            <div style="display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 20px;">
                <div style="max-width: 680px;">
                    <div style="display: inline-block; background: #c99738; color: #0d2818; font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; padding: 4px 10px; border-radius: 4px; margin-bottom: 12px;">
                        <?php 
        echo esc_html( $badge );
        ?>
                    </div>
                    <h3 style="font-size: 22px; font-weight: 700; color: #fbfbf9; margin: 0 0 8px 0; letter-spacing: -0.01em;">
                        <?php 
        echo esc_html( $feature_title );
        ?>
                    </h3>
                    <p style="font-size: 14px; line-height: 1.6; color: #d1d5db; margin: 0;">
                        <?php 
        echo esc_html( $feature_desc );
        ?>
                    </p>
                </div>
                <div style="align-self: center;">
                    <a href="<?php 
        echo esc_url( $upgrade_url );
        ?>" class="button button-primary" style="background: #c99738; border-color: #b8862d; color: #0d2818; font-size: 14px; font-weight: 700; padding: 8px 22px; height: auto; border-radius: 6px; text-decoration: none; box-shadow: 0 4px 12px rgba(201, 151, 56, 0.3); transition: all 0.2s ease;">
                        <?php 
        esc_html_e( 'Upgrade to Shotgun Golf Pro', 'shotgun-golf-pro' );
        ?> &rarr;
                    </a>
                </div>
            </div>
        </div>
        <?php 
        return ob_get_clean();
    }

}
