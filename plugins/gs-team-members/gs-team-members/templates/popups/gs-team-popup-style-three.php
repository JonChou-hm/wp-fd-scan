<?php
namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * GS Team - Single Template 
 * @author GS Plugins <hello@gsplugins.com>
 * 
 * This template can be overridden by copying it to yourtheme/gs-team/gs-team-layout-single.php
 * 
 * @package GS_Team/Templates
 * @version 1.0.2
 */

$designation = get_post_meta( get_the_id(), '_gs_des', true );

$vg = empty( $visibility_group ) ? 'popup' : $visibility_group;

$name_field = get_member_visibility_field( $vg, 'member_name' );
$role_field = get_member_visibility_field( $vg, 'member_designation' );
$desc_field = get_member_visibility_field( $vg, 'member_details' );

?>

<div class="gs-containeer-f" itemscope="" itemtype="http://schema.org/Person">

    <div class="gs-roow">

            <div class="gs-col-md-6 gstm-content-left">

                <div class="gs_member_img">

                    <div class="gs_ribon_wrapper">
                        
                        <!-- Team Image -->
                        <?php member_thumbnail( 'full', true ); ?>
                        <?php do_action( 'gs_team_after_member_thumbnail' ); ?>

                        <!-- Ribbon -->
                        <?php include Template_Loader::locate_template( 'partials/gs-team-layout-ribon.php' ); ?>
                        
                    </div>

                    <!-- Member Name -->
                    <?php if ( is_visible( $name_field ) ) : ?>
                        <h2 class="<?php print_visible_classes( $name_field, 'gs-sin-mem-name' ); ?>" itemprop="name"><?php the_title(); ?></h2>
                        <?php do_action( 'gs_team_after_member_name' ); ?>
                    <?php endif; ?>

                    <!-- Member Designation -->
                    <?php if ( is_visible( $role_field ) ) : ?>
                        <div class="<?php print_visible_classes( $role_field, 'gs-sin-mem-desig' ); ?>" itemprop="jobTitle"><?php echo esc_html( $designation ); ?></div>
                        <?php do_action( 'gs_team_after_member_designation' ); ?>
                    <?php endif; ?>

                    <!-- Description -->
                    <?php if ( is_visible( $desc_field ) ) : ?>
                        <div class="<?php print_visible_classes( $desc_field, 'gs-member-desc' . ( $gs_desc_scroll_contrl == 'on' ? ' gs-team--scrollbar' : '' ) ); ?>" itemprop="description"><?php echo wpautop( do_shortcode( get_the_content() ) ); ?></div>
                        <?php do_action( 'gs_team_after_member_details' ); ?>
                    <?php endif; ?>

                </div>

            </div> <!--End Of gs-col-md-6 -->

            <div class="gs-col-md-6 gstm-content-right">

                <div class="gs_member_details">

                    <!-- Meta Details -->
                    <div class="contact-title">
                        <?php include Template_Loader::locate_template( 'partials/gs-team-layout-meta-details-2.php' ); ?>
                    </div>

                    <!-- Skills -->
                    <?php $is_skills_title = true; ?>
                    <?php include Template_Loader::locate_template( 'partials/gs-team-layout-skills.php' ); ?>

                    <!-- Social Links -->
                    <?php if ( ! empty( get_social_links( get_the_id() ) ) && member_visibility_should_show( 'member_social' ) ) : ?>
                        <div class="gs-tm-sicons">
                            <div class="gs-tm-sicons-lable"><?php echo esc_html($gs_team_follow_me_on); ?></div>
                            <?php include Template_Loader::locate_template( 'partials/gs-team-layout-social-links.php' ); ?>
                        </div>
                    <?php endif; ?>

                </div>

            </div> <!--End Of gs-col-md-6 -->

    </div> <!-- End Of Row -->

</div>