<?php

namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * GS Team - Layout No Member
 * @author GS Plugins <hello@gsplugins.com>
 *
 * Shown when a team has no members to display. Admins and editors (and the builder
 * preview) see why and what to do; visitors see a short line.
 *
 * This template can be overridden by copying it to yourtheme/gs-team/partials/gs-team-layout-no-team-member.php
 *
 * @package GS_Team/Templates
 * @version 1.1.0
 */

$gsteam_can_manage = ! empty( $is_preview ) || current_user_can( 'publish_pages' );

if ( $gsteam_can_manage ) {
    $gsteam_counts      = wp_count_posts( 'gs_team' );
    $gsteam_has_members = $gsteam_counts && (int) $gsteam_counts->publish > 0;
}

?>

<div class="gs-col-md-12 gs-team--no-team-found">

    <?php if ( $gsteam_can_manage ) : ?>

        <div class="gs-team-empty">

            <span class="gs-team-empty__icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </span>

            <?php if ( $gsteam_has_members ) : ?>

                <h3 class="gs-team-empty__title"><?php esc_html_e( 'No team members match this team', 'gsteam' ); ?></h3>
                <p class="gs-team-empty__text"><?php esc_html_e( 'Check the Include and Exclude settings in the Query tab, or assign members to the groups and taxonomies you picked.', 'gsteam' ); ?></p>

            <?php else : ?>

                <h3 class="gs-team-empty__title"><?php esc_html_e( 'No team members yet', 'gsteam' ); ?></h3>
                <p class="gs-team-empty__text"><?php esc_html_e( 'Add your team members, or install the demo data to try every design.', 'gsteam' ); ?></p>

                <div class="gs-team-empty__actions">
                    <a class="gs-team-empty__btn gs-team-empty__btn--primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=gs_team' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Add New Member', 'gsteam' ); ?></a>
                    <a class="gs-team-empty__btn" href="<?php echo esc_url( admin_url( 'edit.php?post_type=gs_team&page=gs-team-shortcode#/demo-data' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Install Demo Data', 'gsteam' ); ?></a>
                </div>

            <?php endif; ?>

            <?php if ( empty( $is_preview ) ) : ?>
                <p class="gs-team-empty__note"><?php esc_html_e( 'Only admins and editors see this message.', 'gsteam' ); ?></p>
            <?php endif; ?>

        </div>

    <?php else : ?>

        <p class="gs-team-empty__visitor"><?php esc_html_e( 'No team members to show right now.', 'gsteam' ); ?></p>

    <?php endif; ?>

</div>

<?php do_action( 'gs_team_after_no_team_found' ); ?>
