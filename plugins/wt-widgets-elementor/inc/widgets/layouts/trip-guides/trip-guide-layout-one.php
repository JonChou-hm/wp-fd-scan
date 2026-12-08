
<div class="wptravel-tg-column design-one">

    <div class="wptravel-tg-wrapper guide-list">

        <div class="wptravel-tg-gallary">

            <!-- Guide image -->
            <div class="wptravel-tg-guideimage">

                <?php if ( ! empty( $guide['image'] ) ) : ?>

                    <img
                        width="100%"
                        height="100%"
                        src="<?php echo esc_url( $guide['image'] ); ?>"
                        alt="<?php echo esc_attr( $guide['name'] ); ?>"
                    >

                <?php endif; ?>

                <!-- Guide rating -->
                <div class="wptravel-tg-rating">

                    <?php
                    $avg_rating = isset( $guide['rating'] )
                        ? floatval( $guide['rating'] )
                        : 0;

                    for ( $i = 1; $i <= 5; $i++ ) :

                        $star_checked = '';

                        if ( $i <= $avg_rating ) {
                            $star_checked = 'checked';
                        }
                        ?>

                        <span
                            class="fa fa-star <?php echo esc_attr( $star_checked ); ?>"
                        ></span>

                    <?php endfor; ?>

                </div>

            </div>


            <div class="entry-container">

                <!-- Guide name -->
                <header class="wptravel-tg-guidename">

                    <h2 class="entry-title">

                        <a
                            class="heading-link"
                            href="<?php echo esc_url( $guide['url'] ); ?>"
                        >
                            <?php
                            echo esc_html(
                                $guide['name']
                            );
                            ?>
                        </a>

                    </h2>

                </header>


                <!-- Experience -->
                <?php if ( ! empty( $guide['experience'] ) ) : ?>

                    <div class="wptravel-tg-guide-experiance">

                        <span>
                            <?php
                            echo esc_html__(
                                'Experience: ',
                                'wp-travel-pro'
                            );
                            ?>
                        </span>

                        <?php
                        echo esc_html(
                            $guide['experience']
                        );
                        ?>

                    </div>

                <?php endif; ?>


                <!-- Address -->
                <?php if ( ! empty( $guide['location'] ) ) : ?>

                    <div class="wptravel-tg-address">

                        <span>
                            <?php
                            echo esc_html__(
                                'From: ',
                                'wp-travel-pro'
                            );
                            ?>
                        </span>

                        <?php
                        echo esc_html(
                            $guide['location']
                        );
                        ?>

                    </div>

                <?php endif; ?>


                <!-- Language -->
                <?php if ( ! empty( $guide['language'] ) ) : ?>

                    <div class="wptravel-tg-guide-language">

                        <span>
                            <?php
                            echo esc_html__(
                                'Speaks: ',
                                'wp-travel-pro'
                            );
                            ?>
                        </span>

                        <?php
                        echo esc_html(
                            $guide['language']
                        );
                        ?>

                    </div>

                <?php endif; ?>


                <!-- Description -->
                <?php if ( ! empty( $guide['description'] ) ) : ?>

                    <div class="wptravel-tg-guide-description">

                        <?php
                        echo wp_kses_post(
                            $guide['description']
                        );
                        ?>

                    </div>

                <?php endif; ?>


                <!-- Social links -->

                <?php
                $has_social =
                    ! empty( $guide['facebook'] ) ||
                    ! empty( $guide['twitter'] ) ||
                    ! empty( $guide['instagram'] ) ||
                    ! empty( $guide['linkedin'] ) ||
                    ! empty( $guide['tiktok'] ) ||
                    ! empty( $guide['youtube'] );

                if ( $has_social ) :
                    ?>

                    <ul class="wp-social">

                        <!-- Facebook -->
                        <?php if ( ! empty( $guide['facebook'] ) ) : ?>

                            <li>

                                <a
                                    href="<?php echo esc_url( $guide['facebook'] ); ?>"
                                    aria-label="Facebook"
                                    alt="fb-link"
                                >

                                    <svg
                                        width="25"
                                        height="25"
                                        viewBox="0 0 24 24"
                                    >
                                        <path d="M12,2C6.477,2,2,6.477,2,12c0,5.013,3.693,9.153,8.505,9.876V14.65H8.031v-2.629h2.474v-1.749c0-2.896,1.411-4.167,3.818-4.167c1.153,0,1.762,0.085,2.051,0.124v2.294h-1.642c-1.022,0-1.379,0.969-1.379,2.061v1.437h2.995l-0.406,2.629h-2.588v7.247C18.235,21.236,22,17.062,22,12C22,6.477,17.523,2,12,2z" />
                                    </svg>

                                </a>

                            </li>

                        <?php endif; ?>


                        <!-- Twitter -->
                        <?php if ( ! empty( $guide['twitter'] ) ) : ?>

                            <li>

                                <a
                                    href="<?php echo esc_url( $guide['twitter'] ); ?>"
                                    aria-label="Twitter"
                                    alt="twitter-link"
                                >

                                    <svg
                                        width="25"
                                        height="25"
                                        viewBox="0 0 48 48"
                                    >
                                        <path
                                            fill="#03A9F4"
                                            d="M42,12.429c-1.323,0.586-2.746,0.977-4.247,1.162c1.526-0.906,2.7-2.351,3.251-4.058c-1.428,0.837-3.01,1.452-4.693,1.776C34.967,9.884,33.05,9,30.926,9c-4.08,0-7.387,3.278-7.387,7.32c0,0.572,0.067,1.129,0.193,1.67c-6.138-0.308-11.582-3.226-15.224-7.654c-0.64,1.082-1,2.349-1,3.686c0,2.541,1.301,4.778,3.285,6.096c-1.211-0.037-2.351-0.374-3.349-0.914c0,0.022,0,0.055,0,0.086c0,3.551,2.547,6.508,5.923,7.181c-0.617,0.169-1.269,0.263-1.941,0.263c-0.477,0-0.942-0.054-1.392-0.135c0.94,2.902,3.667,5.023,6.898,5.086c-2.528,1.96-5.712,3.134-9.174,3.134c-0.598,0-1.183-0.034-1.761-0.104C9.268,36.786,13.152,38,17.321,38c13.585,0,21.017-11.156,21.017-20.834c0-0.317-0.01-0.633-0.025-0.945C39.763,15.197,41.013,13.905,42,12.429"
                                        />
                                    </svg>

                                </a>

                            </li>

                        <?php endif; ?>


                        <!-- Instagram -->
                        <?php if ( ! empty( $guide['instagram'] ) ) : ?>

                            <li>

                                <a
                                    href="<?php echo esc_url( $guide['instagram'] ); ?>"
                                    aria-label="Instagram"
                                    alt="insta-link"
                                >

                                    <svg
                                        width="25"
                                        height="25"
                                        viewBox="0 0 24 24"
                                    >
                                        <path d="M8 3C5.239 3 3 5.239 3 8v8c0 2.761 2.239 5 5 5h8c2.761 0 5-2.239 5-5V8c0-2.761-2.239-5-5-5H8zm10 2c.552 0 1 .448 1 1s-.448 1-1 1-1-.448-1-1 .448-1 1-1zm-6 2c2.761 0 5 2.239 5 5s-2.239 5-5 5-5-2.239-5-5 2.239-5 5-5zm0 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6z" />
                                    </svg>

                                </a>

                            </li>

                        <?php endif; ?>


                        <!-- LinkedIn -->
                        <?php if ( ! empty( $guide['linkedin'] ) ) : ?>

                            <li>

                                <a
                                    href="<?php echo esc_url( $guide['linkedin'] ); ?>"
                                    aria-label="LinkedIn"
                                    alt="linkedin-link"
                                >

                                    <svg
                                        width="25"
                                        height="25"
                                        viewBox="0 0 24 24"
                                    >
                                        <path d="M19 3H5C3.895 3 3 3.895 3 5v14c0 1.105.895 2 2 2h14c1.105 0 2-.895 2-2V5c0-1.105-.895-2-2-2zM9 17H6.477v-7H9v7zM7.694 8.717c-.771 0-1.286-.514-1.286-1.2s.514-1.2 1.371-1.2c.771 0 1.286.514 1.286 1.2s-.514 1.2-1.371 1.2zM18 17h-2.442v-3.826c0-1.058-.651-1.302-.895-1.302s-1.058.163-1.058 1.302V17h-2.523v-7h2.523v.977C13.93 10.407 14.581 10 15.802 10 17.023 10 18 10.977 18 13.174V17z" />
                                    </svg>

                                </a>

                            </li>

                        <?php endif; ?>


                        <!-- TikTok -->
                        <?php if ( ! empty( $guide['tiktok'] ) ) : ?>

                            <li>

                                <a
                                    href="<?php echo esc_url( $guide['tiktok'] ); ?>"
                                    aria-label="TikTok"
                                >

                                    <svg
                                        width="25"
                                        height="25"
                                        viewBox="0 0 24 24"
                                    >
                                        <path d="M12 7v7a1 1 0 1 1-1-1v-2a3 3 0 1 0 3 3v-3.715c.668.449 1.395.715 2 .715V9c-.529 0-2-0.995-2-2h-2z" />
                                    </svg>

                                </a>

                            </li>

                        <?php endif; ?>


                        <!-- YouTube -->
                        <?php if ( ! empty( $guide['youtube'] ) ) : ?>

                            <li>

                                <a
                                    href="<?php echo esc_url( $guide['youtube'] ); ?>"
                                    aria-label="YouTube"
                                >

                                    <svg
                                        width="25"
                                        height="25"
                                        viewBox="0 0 48 48"
                                    >
                                        <path
                                            fill="#FF3D00"
                                            d="M43.2,33.9c-0.4,2.1-2.1,3.7-4.2,4c-3.3,0.5-8.8,1.1-15,1.1c-6.1,0-11.6-0.6-15-1.1c-2.1-0.3-3.8-1.9-4.2-4C4.4,31.6,4,28.2,4,24c0-4.2,0.4-7.6,0.8-9.9c0.4-2.1,2.1-3.7,4.2-4C12.3,9.6,17.8,9,24,9c6.2,0,11.6,0.6,15,1.1c2.1,0.3,3.8,1.9,4.2,4c0.4,2.3,0.9,5.7,0.9,9.9C44,28.2,43.6,31.6,43.2,33.9z"
                                        />

                                        <path
                                            fill="#FFF"
                                            d="M20 31L20 17 32 24z"
                                        />

                                    </svg>

                                </a>

                            </li>

                        <?php endif; ?>

                    </ul>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>
