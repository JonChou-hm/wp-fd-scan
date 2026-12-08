<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
get_header();

while ( have_posts() ) :
    the_post();

    $zozo_eb_days = get_post_meta(
        get_the_ID(),
        '_zozo_schedule_days',
        true
    );

    $zozo_eb_layout = get_post_meta(
        get_the_ID(),
        '_zozo_schedule_layout',
        true
    );

    if ( empty( $zozo_eb_layout ) ) {
        $zozo_eb_layout = 'tabs';
    }

    if ( ! is_array( $zozo_eb_days ) ) {
        $zozo_eb_days = [];
    }

    $zozo_eb_selected_event_id = get_post_meta(
        get_the_ID(),
        '_zozo_schedule_event',
        true
    );

    $zozo_eb_selected_event_title = '';

    if ( ! empty( $zozo_eb_selected_event_id ) ) {

        $zozo_eb_selected_event_title = zozo_eb_get_plain_post_title(
            $zozo_eb_selected_event_id
        );
    }

    $zozo_schedule_options = get_option( 'zozo_eventcalendar', [] );

    $zozo_eb_slider_pagination = $zozo_schedule_options['zozo_single_schedule_slider_pagination'] ?? true;

    $zozo_eb_slider_navigation = $zozo_schedule_options['zozo_single_schedule_slider_navigation'] ?? true;

    $zozo_eb_slider_autoplay = $zozo_schedule_options['zozo_single_schedule_slider_autoplay'] ?? true;

    $zozo_eb_slider_autoplay_delay = $zozo_schedule_options['zozo_single_schedule_slider_autoplay_delay'] ?? 4000;
?>

<div class="zozo-schedule-wrapper zozo-layout-<?php echo esc_attr( $zozo_eb_layout ); ?>">

    <div class="container">

        <h1 class="zozo-schedule-main-title">

            <?php if ( ! empty( $zozo_eb_selected_event_id ) ) : ?>

                <a href="<?php echo esc_url( get_permalink( $zozo_eb_selected_event_id ) ); ?>">
                    <?php echo esc_html( $zozo_eb_selected_event_title ); ?>
                </a>

            <?php else : ?>

                <?php echo esc_html( $zozo_eb_selected_event_title ); ?>

            <?php endif; ?>

        </h1>

        <?php if ( 'tabs' === $zozo_eb_layout ) : ?>

            <div class="zozo-tabs-nav">

                <?php foreach ( $zozo_eb_days as $zozo_eb_day_index => $zozo_eb_day ) : ?>

                    <button
                        class="zozo-tab-btn <?php echo 0 === $zozo_eb_day_index ? 'active' : ''; ?>"
                        data-tab="zozo-tab-<?php echo esc_attr( $zozo_eb_day_index ); ?>"
                    >

                        <?php echo esc_html( $zozo_eb_day['day_title'] ?? '' ); ?>

                    </button>

                <?php endforeach; ?>

            </div>

            <?php foreach ( $zozo_eb_days as $zozo_eb_day_index => $zozo_eb_day ) : ?>

                <div
                    class="zozo-tab-content <?php echo 0 === $zozo_eb_day_index ? 'active' : ''; ?>"
                    id="zozo-tab-<?php echo esc_attr( $zozo_eb_day_index ); ?>"
                >

                    <?php
                    $zozo_eb_sessions = $zozo_eb_day['sessions'] ?? [];

                    foreach ( $zozo_eb_sessions as $zozo_eb_session ) :

                        $zozo_eb_speakers = $zozo_eb_session['speakers'] ?? [];
                    ?>

                        <div class="zozo-modern-session-card">

                            <div class="zozo-session-left">

                                <div class="zozo-session-time">

                                    <i class="fa-regular fa-clock"></i>

<span>
                                        <?php
                                        echo esc_html(
                                            function_exists( 'zozo_eb_format_event_time_range' )
                                                ? zozo_eb_format_event_time_range(
                                                    $zozo_eb_session['start_time'] ?? '',
                                                    $zozo_eb_session['end_time'] ?? ''
                                                )
                                                : trim( ( $zozo_eb_session['start_time'] ?? '' ) . ( ! empty( $zozo_eb_session['end_time'] ) ? ' - ' . $zozo_eb_session['end_time'] : '' ) )
                                        );
                                        ?>
                                    </span>

                                </div>

                                <div class="zozo-session-location">

                                    <i class="fa-solid fa-location-dot"></i>

                                    <?php echo esc_html( $zozo_eb_session['location'] ?? '' ); ?>

                                </div>

                                <?php
                                $zozo_eb_speaker_names = [];

                                if ( ! empty( $zozo_eb_speakers ) ) {

                                    foreach ( $zozo_eb_speakers as $zozo_eb_speaker_id ) {

                                        $zozo_eb_speaker = get_term(
                                            $zozo_eb_speaker_id,
                                            'zozo_speaker'
                                        );

                                        if ( $zozo_eb_speaker && ! is_wp_error( $zozo_eb_speaker ) ) {

                                            $zozo_eb_speaker_names[] = $zozo_eb_speaker->name;
                                        }
                                    }
                                }

                                if ( ! empty( $zozo_eb_speaker_names ) ) :
                                ?>

                                    <div class="zozo-session-speaker-names">

                                        <i class="fa-solid fa-user"></i>

                                        <?php echo esc_html( implode( ', ', $zozo_eb_speaker_names ) ); ?>

                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="zozo-session-center">

                                    <div class="zozo-session-header">

                                        <h3>

                                            <?php echo esc_html( $zozo_eb_session['title'] ?? '' ); ?>

                                        </h3>

                                        <button
                                            type="button"
                                            class="zozo-session-toggle"
                                            aria-label="Toggle Description"
                                        ></button>

                                    </div>

                                    <?php if ( ! empty( $zozo_eb_speakers ) ) : ?>

                                    <div class="zozo-session-speakers-wrap">

                                        <div class="zozo-speakers-label">

                                            Speakers

                                        </div>

                                        <div class="zozo-session-speakers">

                                            <?php foreach ( $zozo_eb_speakers as $zozo_eb_speaker_id ) : 

                                                $zozo_eb_speaker_image_id = get_term_meta(
                                                    $zozo_eb_speaker_id,
                                                    'speaker_thumbnail',
                                                    true
                                                );

                                                $zozo_eb_speaker_image = '';

                                                if ( ! empty( $zozo_eb_speaker_image_id ) ) {

                                                    $zozo_eb_speaker_image = wp_get_attachment_image_url(
                                                        $zozo_eb_speaker_image_id,
                                                        'thumbnail'
                                                    );
                                                }

                                                $zozo_eb_speaker = get_term(
                                                    $zozo_eb_speaker_id,
                                                    'zozo_speaker'
                                                );

                                                if ( ! $zozo_eb_speaker || is_wp_error( $zozo_eb_speaker ) ) {
                                                    continue;
                                                }

                                            ?>

                                            <div class="zozo-speaker-item">

                                                <?php if ( ! empty( $zozo_eb_speaker_image ) ) : ?>

                                                    <img
                                                        src="<?php echo esc_url( $zozo_eb_speaker_image ); ?>"
                                                        alt="<?php echo esc_attr( $zozo_eb_speaker->name ); ?>"
                                                    >

                                                <?php else : ?>

                                                    <div class="zozo-speaker-placeholder">

                                                        <?php
                                                        echo esc_html(
                                                            strtoupper(
                                                                mb_substr(
                                                                    $zozo_eb_speaker->name,
                                                                    0,
                                                                    1
                                                                )
                                                            )
                                                        );
                                                        ?>

                                                    </div>

                                                <?php endif; ?>

                                                <span class="zozo-speaker-tooltip">

                                                    <?php echo esc_html( $zozo_eb_speaker->name ); ?>

                                                </span>

                                            </div>

                                            <?php endforeach; ?>

                                        </div>

                                    </div>

                                <?php endif; ?>

                                    <div class="zozo-session-description">

                                        <?php echo wp_kses_post( wpautop( $zozo_eb_session['description'] ?? '' ) ); ?>

                                    </div>


                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endforeach; ?>

        <?php elseif ( 'list' === $zozo_eb_layout ) : ?>

            <div class="zozo-sticky-schedule-wrapper">

                <?php foreach ( $zozo_eb_days as $zozo_eb_day ) : ?>

                    <div class="zozo-sticky-day-row">

                        <div class="zozo-sticky-day <?php echo ! empty( $sticky_day ) ? 'zozo-day-is-sticky' : ''; ?>">

                            <div class="zozo-day-sticky-box">

                                <h2>

                                    <?php echo esc_html( $zozo_eb_day['day_title'] ?? '' ); ?>

                                </h2>

                                <span>

                                    <?php echo esc_html( $zozo_eb_day['day_date'] ?? '' ); ?>

                                </span>

                            </div>

                        </div>

                        <div class="zozo-day-sessions">

                            <?php
                            $zozo_eb_sessions = $zozo_eb_day['sessions'] ?? [];

                            foreach ( $zozo_eb_sessions as $zozo_eb_session ) :

                                $zozo_eb_speakers = $zozo_eb_session['speakers'] ?? [];
                            ?>

                                <div class="zozo-modern-session-card">

                                    <div class="zozo-session-left">

                                        <div class="zozo-session-time">

                                            <i class="fa-regular fa-clock"></i>

                                            <span>
                                                <?php
                                                echo esc_html(
                                                    function_exists( 'zozo_eb_format_event_time_range' )
                                                        ? zozo_eb_format_event_time_range(
                                                            $zozo_eb_session['start_time'] ?? '',
                                                            $zozo_eb_session['end_time'] ?? ''
                                                        )
                                                        : trim( ( $zozo_eb_session['start_time'] ?? '' ) . ( ! empty( $zozo_eb_session['end_time'] ) ? ' - ' . $zozo_eb_session['end_time'] : '' ) )
                                                );
                                                ?>
                                            </span>

                                        </div>

                                        <div class="zozo-session-location">

                                            <i class="fa-solid fa-location-dot"></i>

                                            <?php echo esc_html( $zozo_eb_session['location'] ?? '' ); ?>

                                        </div>

                                        <?php
                                        $zozo_eb_speaker_names = [];

                                        if ( ! empty( $zozo_eb_speakers ) ) {

                                            foreach ( $zozo_eb_speakers as $zozo_eb_speaker_id ) {

                                                $zozo_eb_speaker = get_term(
                                                    $zozo_eb_speaker_id,
                                                    'zozo_speaker'
                                                );

                                                if ( $zozo_eb_speaker && ! is_wp_error( $zozo_eb_speaker ) ) {

                                                    $zozo_eb_speaker_names[] = $zozo_eb_speaker->name;
                                                }
                                            }
                                        }

                                        if ( ! empty( $zozo_eb_speaker_names ) ) :
                                        ?>

                                            <div class="zozo-session-speaker-names">

                                                <i class="fa-solid fa-user"></i>

                                                <?php echo esc_html( implode( ', ', $zozo_eb_speaker_names ) ); ?>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                    <div class="zozo-session-center">

                                            <div class="zozo-session-header">

                                                <h3>

                                                    <?php echo esc_html( $zozo_eb_session['title'] ?? '' ); ?>

                                                </h3>

                                                <button
                                                    type="button"
                                                    class="zozo-session-toggle"
                                                    aria-label="Toggle Description"
                                                ></button>

                                            </div>

                                            <?php if ( ! empty( $zozo_eb_speakers ) ) : ?>

                                            <div class="zozo-session-speakers-wrap">

                                                <div class="zozo-speakers-label">

                                                    Speakers

                                                </div>

                                                <div class="zozo-session-speakers">

                                                    <?php foreach ( $zozo_eb_speakers as $zozo_eb_speaker_id ) : 

                                                        $zozo_eb_speaker_image_id = get_term_meta(
                                                            $zozo_eb_speaker_id,
                                                            'speaker_thumbnail',
                                                            true
                                                        );

                                                        $zozo_eb_speaker_image = '';

                                                        if ( ! empty( $zozo_eb_speaker_image_id ) ) {

                                                            $zozo_eb_speaker_image = wp_get_attachment_image_url(
                                                                $zozo_eb_speaker_image_id,
                                                                'thumbnail'
                                                            );
                                                        }

                                                        $zozo_eb_speaker = get_term(
                                                            $zozo_eb_speaker_id,
                                                            'zozo_speaker'
                                                        );

                                                        if ( ! $zozo_eb_speaker || is_wp_error( $zozo_eb_speaker ) ) {
                                                            continue;
                                                        }

                                                    ?>

                                                        <div class="zozo-speaker-item">

                                                            <?php if ( ! empty( $zozo_eb_speaker_image ) ) : ?>

                                                                <img
                                                                    src="<?php echo esc_url( $zozo_eb_speaker_image ); ?>"
                                                                    alt="<?php echo esc_attr( $zozo_eb_speaker->name ); ?>"
                                                                >

                                                            <?php else : ?>

                                                                <div class="zozo-speaker-placeholder">

                                                                    <?php
                                                                    echo esc_html(
                                                                        strtoupper(
                                                                            mb_substr(
                                                                                $zozo_eb_speaker->name,
                                                                                0,
                                                                                1
                                                                            )
                                                                        )
                                                                    );
                                                                    ?>

                                                                </div>

                                                            <?php endif; ?>

                                                            <span class="zozo-speaker-tooltip">

                                                                <?php echo esc_html( $zozo_eb_speaker->name ); ?>

                                                            </span>

                                                        </div>

                                                    <?php endforeach; ?>

                                                </div>

                                            </div>

                                        <?php endif; ?>

                                            <div class="zozo-session-description">

                                                <?php echo wp_kses_post( wpautop( $zozo_eb_session['description'] ?? '' ) ); ?>

                                            </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php elseif ( 'slider' === $zozo_eb_layout ) : ?>

            <div
                class="swiper zozo-swiper-slider main-schedule-slider"
                data-pagination="<?php echo ! empty( $zozo_eb_slider_pagination ) ? 'true' : 'false'; ?>"
                data-navigation="<?php echo ! empty( $zozo_eb_slider_navigation ) ? 'true' : 'false'; ?>"
                data-autoplay="<?php echo ! empty( $zozo_eb_slider_autoplay ) ? 'true' : 'false'; ?>"
                data-delay="<?php echo esc_attr( $zozo_eb_slider_autoplay_delay ); ?>"
            >

                <div class="swiper-wrapper">

                    <?php foreach ( $zozo_eb_days as $zozo_eb_day ) : ?>

                        <div class="swiper-slide">

                            <div class="zozo-slider-day-header">

                                <h2>

                                    <?php echo esc_html( $zozo_eb_day['day_title'] ?? '' ); ?>

                                </h2>

                                <span>

                                    <?php echo esc_html( $zozo_eb_day['day_date'] ?? '' ); ?>

                                </span>

                            </div>

                            <?php
                            $zozo_eb_sessions = $zozo_eb_day['sessions'] ?? [];

                            foreach ( $zozo_eb_sessions as $zozo_eb_session ) :

                                $zozo_eb_speakers = $zozo_eb_session['speakers'] ?? [];
                            ?>

                                <div class="zozo-modern-session-card">

                                    <div class="zozo-session-left">

                                        <div class="zozo-session-time">

                                            <i class="fa-regular fa-clock"></i>

                                            <span>
                                                <?php
                                                echo esc_html(
                                                    function_exists( 'zozo_eb_format_event_time_range' )
                                                        ? zozo_eb_format_event_time_range(
                                                            $zozo_eb_session['start_time'] ?? '',
                                                            $zozo_eb_session['end_time'] ?? ''
                                                        )
                                                        : trim( ( $zozo_eb_session['start_time'] ?? '' ) . ( ! empty( $zozo_eb_session['end_time'] ) ? ' - ' . $zozo_eb_session['end_time'] : '' ) )
                                                );
                                                ?>
                                            </span>

                                        </div>

                                        <div class="zozo-session-location">

                                            <i class="fa-solid fa-location-dot"></i>

                                            <?php echo esc_html( $zozo_eb_session['location'] ?? '' ); ?>

                                        </div>

                                        <?php
                                        $zozo_eb_speaker_names = [];

                                        if ( ! empty( $zozo_eb_speakers ) ) {

                                            foreach ( $zozo_eb_speakers as $zozo_eb_speaker_id ) {

                                                $zozo_eb_speaker = get_term(
                                                    $zozo_eb_speaker_id,
                                                    'zozo_speaker'
                                                );

                                                if ( $zozo_eb_speaker && ! is_wp_error( $zozo_eb_speaker ) ) {

                                                    $zozo_eb_speaker_names[] = $zozo_eb_speaker->name;
                                                }
                                            }
                                        }

                                        if ( ! empty( $zozo_eb_speaker_names ) ) :
                                        ?>

                                            <div class="zozo-session-speaker-names">

                                                <i class="fa-solid fa-user"></i>

                                                <?php echo esc_html( implode( ', ', $zozo_eb_speaker_names ) ); ?>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                    <div class="zozo-session-center">

                                            <div class="zozo-session-header">

                                                <h3>

                                                    <?php echo esc_html( $zozo_eb_session['title'] ?? '' ); ?>

                                                </h3>

                                                <button
                                                    type="button"
                                                    class="zozo-session-toggle"
                                                    aria-label="Toggle Description"
                                                ></button>

                                            </div>

                                            <?php if ( ! empty( $zozo_eb_speakers ) ) : ?>

                                                <div class="zozo-session-speakers-wrap">

                                                    <div class="zozo-speakers-label">

                                                        Speakers

                                                    </div>

                                                    <div class="zozo-session-speakers">

                                                        <?php foreach ( $zozo_eb_speakers as $zozo_eb_speaker_id ) : 

                                                            $zozo_eb_speaker_image_id = get_term_meta(
                                                                $zozo_eb_speaker_id,
                                                                'speaker_thumbnail',
                                                                true
                                                            );

                                                            $zozo_eb_speaker_image = '';

                                                            if ( ! empty( $zozo_eb_speaker_image_id ) ) {

                                                                $zozo_eb_speaker_image = wp_get_attachment_image_url(
                                                                    $zozo_eb_speaker_image_id,
                                                                    'thumbnail'
                                                                );
                                                            }

                                                            $zozo_eb_speaker = get_term(
                                                                $zozo_eb_speaker_id,
                                                                'zozo_speaker'
                                                            );

                                                            if ( ! $zozo_eb_speaker || is_wp_error( $zozo_eb_speaker ) ) {
                                                                continue;
                                                            }

                                                        ?>

                                                            <div class="zozo-speaker-item">

                                                                <?php if ( ! empty( $zozo_eb_speaker_image ) ) : ?>

                                                                    <img
                                                                        src="<?php echo esc_url( $zozo_eb_speaker_image ); ?>"
                                                                        alt="<?php echo esc_attr( $zozo_eb_speaker->name ); ?>"
                                                                    >

                                                                <?php else : ?>

                                                                    <div class="zozo-speaker-placeholder">

                                                                        <?php
                                                                        echo esc_html(
                                                                            strtoupper(
                                                                                mb_substr(
                                                                                    $zozo_eb_speaker->name,
                                                                                    0,
                                                                                    1
                                                                                )
                                                                            )
                                                                        );
                                                                        ?>

                                                                    </div>

                                                                <?php endif; ?>

                                                                <span class="zozo-speaker-tooltip">

                                                                    <?php echo esc_html( $zozo_eb_speaker->name ); ?>

                                                                </span>

                                                            </div>

                                                        <?php endforeach; ?>

                                                    </div>

                                                </div>

                                            <?php endif; ?>


                                            <div class="zozo-session-description">

                                                <?php echo wp_kses_post( wpautop( $zozo_eb_session['description'] ?? '' ) ); ?>

                                            </div>

                                            
                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endforeach; ?>

                </div>

                <?php if ( ! empty( $zozo_eb_slider_pagination ) ) : ?>

                    <div class="swiper-pagination main-sche-pagination"></div>

                <?php endif; ?>

                <?php if ( ! empty( $zozo_eb_slider_navigation ) ) : ?>

                    <div class="swiper-button-prev main-sche-prev"></div>

                    <div class="swiper-button-next main-sche-next"></div>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>


<?php
endwhile;

get_footer();
?>