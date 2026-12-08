<?php
/**
 * Speaker Template
 *
 * @package Zeventra
 * @since 1.0.0
 */
use Zeventra\Frontend\Template_Functions;
use Zeventra\Helper;

if (!defined('ABSPATH')) {
    exit;  // Exit if accessed directly.
}

get_header();


if (function_exists('zozo_event_custom_title_section')) {
    zozo_event_custom_title_section();
}
    
$zozo_event_term_id = get_queried_object_id();
$zozo_event_header_left_class = '';
$zozo_event_header_right_class = 'col-lg-12';
$zozo_event_has_thumb = false;
$zozo_event_has_skills = false;
$zozo_event_helper = new Helper();

$zozo_event_thumbnail = get_term_meta($zozo_event_term_id, 'speaker_thumbnail', true);
$zozo_event_desgination = get_term_meta($zozo_event_term_id, 'speaker_designation', true);
$zozo_event_company = get_term_meta($zozo_event_term_id, 'speaker_company', true);
$zozo_event_bio = get_term_meta($zozo_event_term_id, 'speaker_bio', true);
$zozo_event_skills = get_term_meta($zozo_event_term_id, 'speaker_skills', true);
$zozo_event_phone = get_term_meta($zozo_event_term_id, 'speaker_phone', true);
$zozo_event_email = get_term_meta($zozo_event_term_id, 'speaker_email', true);
$zozo_event_website = get_term_meta($zozo_event_term_id, 'speaker_website', true);
$zozo_event_facebook = get_term_meta($zozo_event_term_id, 'speaker_facebook', true);
$zozo_event_twitter = get_term_meta($zozo_event_term_id, 'speaker_twitter', true);
$zozo_event_instagram = get_term_meta($zozo_event_term_id, 'speaker_instagram', true);
$zozo_event_linkedin = get_term_meta($zozo_event_term_id, 'speaker_linkedin', true);
$zozo_event_experience = get_term_meta($zozo_event_term_id, 'speaker_experience', true);
$zozo_event_languages = get_term_meta($zozo_event_term_id, 'speaker_languages', true);
$zozo_event_working_days = get_term_meta($zozo_event_term_id, 'speaker_working_days', true);

/**
 * Normalize section visibility from the multicheck option.
 *
 * @param mixed $raw Saved option value.
 * @return array List of enabled section keys.
 */
$zozo_eb_normalize_speaker_sections = static function ( $raw ) {
	$defaults = array(
		'image',
		'designation',
		'title',
		'description',
		'website',
		'social_share',
		'email',
		'phone',
		'experience',
		'language',
		'working_days',
		'bio',
		'skills',
		'related_sessions',
		'navigation',
	);

	if ( empty( $raw ) || ! is_array( $raw ) ) {
		return $defaults;
	}


	$sections = array();
	foreach ( $raw as $key ) {
		if ( ! is_string( $key ) ) {
			continue;
		}
		$sections[] = $key;
	}

	$sections = array_values( array_unique( array_intersect( $sections, $defaults ) ) );

	return ! empty( $sections ) ? $sections : $defaults;
};

$zozo_event_enable_speaker_items = $zozo_eb_normalize_speaker_sections(
	$zozo_event_helper->get_options( 'zozo_speaker_section_order' )
);

if ( $zozo_event_helper->find_in_array( 'image', $zozo_event_enable_speaker_items ) ) {
    if ($zozo_event_thumbnail && !empty($zozo_event_thumbnail) ) {
        $zozo_event_header_left_class = 'col-lg-5 speaker-thumb-wrapper';
        $zozo_event_header_right_class = 'col-lg-7 speaker-content-wrapper';
        $zozo_event_has_thumb = true;
    }
}

if (isset($zozo_event_skills) && !empty($zozo_event_skills)) {
    $zozo_event_skills = explode(',', $zozo_event_skills);
}
if (!empty($zozo_event_skills) && is_array($zozo_event_skills)) {
    $zozo_event_has_skills = true;
}
$zozo_event_layout_width = $zozo_event_helper->get_options('zozo_speaker_layout_width', 'boxed');
$zozo_event_sidebar_layout = $zozo_event_helper->get_options('zozo_speaker_sidebar_alignment', 'none');
$zozo_event_enable_skills = $zozo_event_helper->find_in_array( 'skills', $zozo_event_enable_speaker_items );
if (!$zozo_event_enable_skills) {
    $zozo_event_has_skills = false;
}
$zozo_event_layout_width_class = $zozo_event_layout_width === 'boxed' ? 'container' : 'container-fluid';
$zozo_event_row_class = $zozo_event_sidebar_layout === 'none' ? 'no-sidebar' : $zozo_event_sidebar_layout . '-sidebar';
$zozo_event_content_side_class = 'col-lg-12';
$zozo_event_sidebar_side_class = 'col-lg-4';
if ($zozo_event_sidebar_layout !== 'none') {
    $zozo_event_content_side_class = ($zozo_event_sidebar_layout == 'both') ? 'col-lg-6' : 'col-lg-8';
    $zozo_event_sidebar_side_class = ($zozo_event_sidebar_layout == 'both') ? 'col-lg-3' : 'col-lg-4';
}
$zozo_event_right_sidebar = $zozo_event_helper->get_options('zozo_speaker_sidebar_right_widgets', 'none');
$zozo_event_left_sidebar = $zozo_event_helper->get_options('zozo_speaker_sidebar_left_widgets', 'none');
$zozo_event_enable_related_sessions = $zozo_event_helper->find_in_array( 'related_sessions', $zozo_event_enable_speaker_items );
$zozo_event_enable_filter = $zozo_event_helper->get_options('speaker_related_sessions_filter');
$zozo_event_enable_pagination = $zozo_event_helper->get_options('speaker_related_sessions_pagination');
$zozo_event_sessions_per_page = $zozo_event_helper->get_options('speaker_related_sessions_per_page', 3);
$zozo_eb_enable_nav = $zozo_event_helper->find_in_array( 'navigation', $zozo_event_enable_speaker_items );
$zozo_event_prev = $zozo_event_helper->get_adjacent_term($zozo_event_term_id, 'zozo_speaker', false);
$zozo_event_next = $zozo_event_helper->get_adjacent_term($zozo_event_term_id, 'zozo_speaker', true);

?>
<div class="zozo-event-content zozo-speaker-content">
    <div class="speaker-content-inner">
        <div class="<?php echo esc_attr($zozo_event_layout_width_class); ?>">
            <div class="main-content-wrapper">
                <div class="speaker-header-wrapper">
                    <div class="row gy-4">
                        <?php if ($zozo_event_has_thumb): ?>
                            <div class="<?php echo esc_attr($zozo_event_header_left_class); ?>">
                                <?php echo wp_get_attachment_image($zozo_event_thumbnail, 'full', false, array('class' => 'img-fluid speaker-thumb')); ?>
                            </div>
                        <?php endif; ?>
                        <div class="<?php echo esc_attr($zozo_event_header_right_class); ?>">
                            <div class="speaker-header-content">
                                <?php if ( $zozo_event_helper->find_in_array( 'designation', $zozo_event_enable_speaker_items ) && isset($zozo_event_desgination) && !empty($zozo_event_desgination)): ?>
                                    <div class="speaker-designation"><?php echo esc_html($zozo_event_desgination); ?></div>
                                <?php endif; ?>
                                <?php if ( $zozo_event_helper->find_in_array( 'title', $zozo_event_enable_speaker_items ) ): ?>
                                    <h3 class="speaker-title"><?php echo wp_kses_post( get_term_field('name', $zozo_event_term_id) ); ?></h3>
                                <?php endif; ?>
                                <?php if ( $zozo_event_helper->find_in_array( 'description', $zozo_event_enable_speaker_items ) ): ?>
                                    <div class="speaker-description">
                                        <?php echo wp_kses_post( get_term_field( 'description', $zozo_event_term_id ) ); ?>
                                    </div>
                                <?php endif; ?>
                                <div class="speaker-social-share-wrapper">
                                    <div class="speaker-social-share-inner">
                                        <span class="speaker-social-share-title">
                                            <?php if ( $zozo_event_helper->find_in_array( 'website', $zozo_event_enable_speaker_items ) ): ?>
                                                <a class="plugin-color" href="<?php echo esc_url($zozo_event_website); ?>" target="_blank">
                                                    <i class="fa-solid fa-globe plugin-color me-1"></i>
                                                    <?php esc_html_e('Visit Website', 'zeventra'); ?>
                                                </a>
                                            <?php endif; ?>
                                        </span>
                                        <div class="speaker-social-share-links">
                                            <?php if ( $zozo_event_helper->find_in_array( 'social_share', $zozo_event_enable_speaker_items ) ): ?>
                                                <?php if (isset($zozo_event_facebook) && !empty($zozo_event_facebook)): ?>
                                                    <a href="<?php echo esc_url($zozo_event_facebook); ?>" target="_blank"><i class="fa-brands fa-facebook-f"></i></a>
                                                <?php endif; ?>
                                                <?php if (isset($zozo_event_twitter) && !empty($zozo_event_twitter)): ?>
                                                    <a href="<?php echo esc_url($zozo_event_twitter); ?>" target="_blank"><i class="fa-brands fa-twitter"></i></a>
                                                <?php endif; ?>
                                                <?php if (isset($zozo_event_instagram) && !empty($zozo_event_instagram)): ?>
                                                    <a href="<?php echo esc_url($zozo_event_instagram); ?>" target="_blank"><i class="fa-brands fa-instagram"></i></a>
                                                <?php endif; ?>
                                                <?php if (isset($zozo_event_linkedin) && !empty($zozo_event_linkedin)): ?>
                                                    <a href="<?php echo esc_url($zozo_event_linkedin); ?>" target="_blank"><i class="fa-brands fa-linkedin-in"></i></a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="speaker-details-table-wrapper">
                                    <table class="speaker-details-table">
                                        <tbody>
                                            <?php if ( $zozo_event_helper->find_in_array( 'email', $zozo_event_enable_speaker_items ) && isset($zozo_event_email) && !empty($zozo_event_email)): ?>
                                                <tr>
                                                    <td class="speaker-details-label"><?php esc_html_e('Email : ', 'zeventra'); ?></td>
                                                    <td><a class="plugin-color" href="mailto:<?php echo esc_attr($zozo_event_email); ?>"><?php echo esc_html($zozo_event_email); ?></a></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ( $zozo_event_helper->find_in_array( 'phone', $zozo_event_enable_speaker_items ) && isset($zozo_event_phone) && !empty($zozo_event_phone)): ?>
                                                <tr>
                                                    <td class="speaker-details-label"><?php esc_html_e('Mobile : ', 'zeventra'); ?></td>
                                                    <td><a class="plugin-color" href="tel:<?php echo esc_attr($zozo_event_phone); ?>"><?php echo esc_html($zozo_event_phone); ?></a></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ( $zozo_event_helper->find_in_array( 'experience', $zozo_event_enable_speaker_items ) && isset($zozo_event_experience) && !empty($zozo_event_experience)): ?>
                                                <tr>
                                                    <td class="speaker-details-label"><?php esc_html_e('Experience : ', 'zeventra'); ?></td>
                                                    <td><?php echo esc_html($zozo_event_experience); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ( $zozo_event_helper->find_in_array( 'language', $zozo_event_enable_speaker_items ) && !empty($zozo_event_languages)): ?>
                                                <tr>
                                                    <td class="speaker-details-label"><?php esc_html_e('Languages : ', 'zeventra'); ?></td>
                                                    <td><?php echo esc_html($zozo_event_languages); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ( $zozo_event_helper->find_in_array( 'working_days', $zozo_event_enable_speaker_items ) && !empty($zozo_event_working_days)): ?>
                                                <tr>
                                                    <td class="speaker-details-label"><?php esc_html_e('Working Days : ', 'zeventra'); ?></td>
                                                    <td><?php echo esc_html($zozo_event_working_days); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="speaker-content-row row <?php echo esc_attr($zozo_event_row_class); ?>">
                    <?php if ($zozo_event_sidebar_layout == 'left' || $zozo_event_sidebar_layout == 'both'): ?>
                        <div class="speaker-left-sidebar zozo-event-sidebar event-left-sidebar <?php echo esc_attr($zozo_event_sidebar_side_class); ?>">
                            <?php if ($zozo_event_left_sidebar !== 'none'): ?>
                                <?php dynamic_sidebar($zozo_event_left_sidebar); ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="speaker-content-content-side <?php echo esc_attr($zozo_event_content_side_class); ?>">
                        <div class="speaker-content-wrapper-inner">
                            <div class="speaker-content-inner-content">
                                <div class="row gy-5">
                                    <?php if ( $zozo_event_helper->find_in_array( 'bio', $zozo_event_enable_speaker_items ) ): ?>
                                        <div class="col-lg-12">
                                            <h5 class="speaker-content-title"><?php esc_html_e('Bio', 'zeventra'); ?></h5>
                                            <?php if (isset($zozo_event_bio) && !empty($zozo_event_bio)): ?>
                                                <div class="speaker-bio">
                                                    <?php echo wp_kses_post($zozo_event_bio); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($zozo_event_has_skills && $zozo_event_enable_skills): ?>
                                        <div class="col-lg-12">
                                            <div class="speaker-skills-wrapper">
                                                <h5 class="speaker-content-title"><?php esc_html_e('Skills', 'zeventra'); ?></h5>
                                                <div class="speaker-skills-list">
                                                    <?php
                                                    foreach ($zozo_event_skills as $zozo_event_skill):
                                                        $zozo_event_skill_parts = array_map('trim', explode('|', $zozo_event_skill));
                                                        $zozo_event_skill_name = isset( $zozo_event_skill_parts[0] ) ? $zozo_event_skill_parts[0] : '';
                                                        $zozo_event_skill_percentage = isset( $zozo_event_skill_parts[1] ) ? absint( $zozo_event_skill_parts[1] ) : 0;
                                                        if ( '' === $zozo_event_skill_name ) {
                                                            continue;
                                                        }
                                                        ?>
                                                        <div class="speaker-skill-item">
                                                            <div class="speaker-skill">
                                                                <span class="speaker-skill-name"><?php echo esc_html($zozo_event_skill_name); ?></span>
                                                                <span class="speaker-skill-percentage"><?php echo esc_html($zozo_event_skill_percentage); ?>%</span>
                                                            </div>
                                                            <div class="speaker-skill-progress">
                                                                <div class="speaker-skill-progress-bar" style="width: <?php echo esc_attr($zozo_event_skill_percentage); ?>%;"></div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="speaker-sessions-wrapper">
                            <?php 
                                if ( $zozo_event_enable_related_sessions ) {
                                    $zozo_event_schedules = get_posts( array(
                                        'post_type'      => 'zozo_schedule',
                                        'posts_per_page' => -1,
                                        'post_status'    => 'publish',
                                    ) );
                                    $zozo_event_has_sessions = false;
                                    foreach ( $zozo_event_schedules as $zozo_event_schedule ) {
                                        $zozo_event_event_id = get_post_meta( $zozo_event_schedule->ID, '_zozo_schedule_event', true );
                                        $zozo_event_days = get_post_meta( $zozo_event_schedule->ID, '_zozo_schedule_days', true );
                                        if ( empty( $zozo_event_days ) || ! is_array( $zozo_event_days ) ) {
                                            continue;
                                        }
                                        foreach ( $zozo_event_days as $zozo_event_day ) {
                                            if ( empty( $zozo_event_day['sessions'] ) || ! is_array( $zozo_event_day['sessions'] ) ) {
                                                continue;
                                            }
                                            foreach ( $zozo_event_day['sessions'] as $zozo_event_session ) {
                                                if ( empty( $zozo_event_session['speakers'] ) || ! in_array( $zozo_event_term_id, $zozo_event_session['speakers'] ) ) {
                                                    continue;
                                                }
                                                if ( ! $zozo_event_has_sessions ) {
                                                    $zozo_event_has_sessions = true;
                                                    ?>
                                                    <div class="zozo-speaker-sessions" data-pagination="<?php echo esc_attr( $zozo_event_enable_pagination ? '1' : '0' ); ?>" data-per-page="<?php echo esc_attr( $zozo_event_sessions_per_page ); ?>">
                                                        <div class="zozo-session-header">
                                                            <h2 class="speaker-content-title">
                                                                <?php
                                                                printf(
                                                                    /* translators: %s: Speaker name */
                                                                    esc_html__( 'All Sessions by %s', 'zeventra' ),
                                                                    esc_html( get_term_field('name', $zozo_event_term_id) )
                                                                );
                                                                ?>
                                                            </h2>
                                                            <?php if ( $zozo_event_enable_filter ) : ?>
                                                            <select id="zozo-session-filter" class="zozo-session-filter">
                                                                <option value="upcoming">
                                                                    <?php esc_html_e( 'Upcoming Sessions', 'zeventra' ); ?>
                                                                </option>
                                                                <option value="past">
                                                                    <?php esc_html_e( 'Past Sessions', 'zeventra' ); ?>
                                                                </option>
                                                                <option value="date_desc">
                                                                    <?php esc_html_e( 'Newest Date', 'zeventra' ); ?>
                                                                </option>
                                                                <option value="date_asc">
                                                                    <?php esc_html_e( 'Oldest Date', 'zeventra' ); ?>
                                                                </option>
                                                                <option value="time_asc">
                                                                    <?php esc_html_e( 'Time (Earliest)', 'zeventra' ); ?>
                                                                </option>
                                                                <option value="time_desc">
                                                                    <?php esc_html_e( 'Time (Latest)', 'zeventra' ); ?>
                                                                </option>
                                                            </select>
                                                        <?php endif; ?>
                                                        </div>
                                                        <div class="zozo-session-list">
                                                    <?php
                                                }
                                                ?>
                                                    <div class="zozo-session-card" data-date="<?php echo esc_attr( $zozo_event_day['day_date'] ); ?>" data-time="<?php echo esc_attr( $zozo_event_session['start_time'] ); ?>">
                                                        <div class="session-details">
                                                            <div class="session-top-meta">
                                                                <div class="session-meta-left">
                                                                    <div class="session-date">
                                                                        <?php echo esc_html( date_i18n( 'M d, Y', strtotime( $zozo_event_day['day_date'] ) ) ); ?>
                                                                    </div>
                                                                    <div class="separator">|</div>
                                                                    <div class="session-time">
                                                                        <?php echo esc_html( $zozo_event_session['start_time'] . ' - ' . $zozo_event_session['end_time'] ); ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <h4 class="session-title">
                                                                <?php echo esc_html( $zozo_event_session['title'] ); ?>
                                                            </h4>
                                                            <div class="session-event">
                                                                <?php echo esc_html( zozo_eb_get_plain_post_title( $zozo_event_event_id ) ); ?>
                                                            </div>
                                                            <div class="session-action">
                                                                <a href="<?php echo esc_url( get_permalink( $zozo_event_event_id ) ); ?>" class="session-btn">
                                                                    <?php esc_html_e( 'View Event', 'zeventra' ); ?>
                                                                </a>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php
                                            }
                                        }
                                    }
                                    if ( $zozo_event_has_sessions ) :
                                    ?>
                                            </div><!-- /.zozo-session-list -->
                                            <div class="zozo-no-sessions" style="display:none;">
                                                <i class="fas fa-calendar-times plugin-color"></i>
                                                <h4><?php esc_html_e( 'No Sessions Found', 'zeventra' ); ?></h4>
                                                <p><?php esc_html_e( 'There are no sessions available for the selected filter.', 'zeventra' ); ?></p>
                                            </div>
                                            <?php if ( $zozo_event_enable_pagination ) : ?>
                                                <div class="zozo-session-pagination"></div>
                                            <?php endif; ?>
                                        </div><!-- /.zozo-speaker-sessions -->
                                    <?php endif; ?>
                                <?php } ?>
                            </div>
                        </div>
                        <?php if ($zozo_eb_enable_nav): ?>
                            <div class="speaker-footer-wrapper">
                                <div class="speaker-footer-inner">
                                    <div class="speaker-post-navigation event-post-navigation">
                                        <div class="event-post-previous">
                                            <?php
                                            if ($zozo_event_prev instanceof \WP_Term):
                                                $zozo_event_prev_link = get_term_link($zozo_event_prev);
                                                if (!is_wp_error($zozo_event_prev_link)):
                                                    ?>
                                                    <a href="<?php echo esc_url($zozo_event_prev_link); ?>" class="event-post-previous-link">
                                                        <i class="fa-solid fa-chevron-left"></i>
                                                        <?php echo esc_html($zozo_event_prev->name); ?>
                                                    </a>
                                            <?php
                                                endif;
                                            endif;
                                            ?>
                                        </div>
                                        <div class="event-post-next">
                                            <?php
                                            if ($zozo_event_next instanceof \WP_Term):
                                                $zozo_event_next_link = get_term_link($zozo_event_next);
                                                if (!is_wp_error($zozo_event_next_link)):
                                                    ?>
                                                    <a href="<?php echo esc_url($zozo_event_next_link); ?>" class="event-post-next-link">
                                                        <?php echo esc_html($zozo_event_next->name); ?>
                                                        <i class="fa-solid fa-chevron-right"></i>
                                                    </a>
                                            <?php
                                                endif;
                                            endif;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($zozo_event_sidebar_layout == 'right' || $zozo_event_sidebar_layout == 'both'): ?>
                        <div class="speaker-right-sidebar zozo-event-sidebar event-right-sidebar <?php echo esc_attr($zozo_event_sidebar_side_class); ?>">
                            <?php if ($zozo_event_right_sidebar !== 'none'): ?>
                                <?php dynamic_sidebar($zozo_event_right_sidebar); ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
get_footer();