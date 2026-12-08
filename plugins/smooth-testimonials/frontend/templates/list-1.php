<?php
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }

if ( $query->have_posts() ) : ?>
    <div class="stsm-testimonial-list style-1 stsm-testimonial-wrapper" style=<?php echo esc_attr( $dynamic_css ); ?>>
        <?php while ( $query->have_posts() ) : $query->the_post(); 
            $reviewer_name  = get_post_meta( get_the_ID(), '_stsm_reviewer_name', true );
            $reviewer_role  = get_post_meta( get_the_ID(), '_stsm_reviewer_role', true );
            $reviewer_image = get_post_meta( get_the_ID(), '_stsm_reviewer_image', true );
            $image_id = attachment_url_to_postid( $reviewer_image );
            $saved_rating = get_post_meta( get_the_ID(), '_stsm_reviewer_rating', true );
            $reviewer_company = get_post_meta( get_the_ID(), '_stsm_reviewer_company', true );
            ?>
            <div class="stsm-testimonial">
                <?php if( '0' === $hide_quote ) { ?>
                    <div class="qoute-img"><?php the_post_thumbnail(); ?></div>
                <?php } ?>
                <div class="feedback-wrap">
                    <?php if( '0' === $hide_rating ) { 
                        if ( $saved_rating ) { ?>
                        <div class="reviewer-rating">
                            <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                                <span class="<?php echo ( $i <= $saved_rating ) ? 'star-filled' : 'star-empty'; ?>">★</span>
                            <?php endfor; ?>
                        </div>
                        <?php 
                        }
                    } ?>
                    <div class="feedback"><?php the_content(); ?></div>
                    <div class="reviewer-info">
                        <?php if ( $reviewer_image && '0' === $hide_reviewer_img ){ ?>
                            <div class="image">
                            <?php
                            if ( $image_id ) {
                                echo wp_get_attachment_image( $image_id, 'full', false, array( 'alt' => esc_attr( $reviewer_name ) ) );
                            }
                            ?>
                            </div>
                        <?php } ?>
                        <div class="info">
                            <h3 class="name"><?php echo esc_html( $reviewer_name ); ?></h3>
                            <?php if( $reviewer_role || $reviewer_company ) { ?>
                                <p><?php
                                    echo esc_html( $reviewer_role );
                                    if($reviewer_company) { ?> 
                                    <span><?php echo ', ' . esc_html( $reviewer_company ); ?></span>
                                    <?php } ?>
                                </p>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
<?php endif; ?>


