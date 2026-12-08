<?php
    global $post;

    $show_comments  = gourmand_mod::get( 'blog-comments' ) && gourmand_mod::get( $post -> post_type . '-comments' );
    $show_views     = gourmand_mod::get( 'blog-views' );
	$show_share     = gourmand_mod::get( 'blog-share' );

    if( !( $show_comments && $post -> comment_status == 'open' || $show_views && function_exists( 'stats_get_csv' ) || $show_share ) )
        return;

    echo '<div class="meta activity">';

        // comments
        if( $post -> comment_status == 'open' && $show_comments ) {
            $nr = get_comments_number( $post -> ID );

            echo '<a class="activity-item comments" href="' . esc_url( get_comments_link( $post -> ID ) ) . '">';
            echo '<i class="gourmand-icon-chat-empty"></i> ' . apply_filters( 'gardener_nr_comments', '<span>' . number_format_i18n( absint( $nr ) ) . '</span>', $post );
            echo '</a>';
        }

        // number of views ( support with jetpack plugin )
        if( function_exists( 'stats_get_csv' ) && $show_views ) {

            $args = array(
                'days'      => -1,
                'post_id'   => $post -> ID,
            );

            $result = stats_get_csv( 'postviews', $args );
            $views  = $result[ 0 ][ 'views' ];

            echo '<span class="activity-item views">';
            echo '<i class="gourmand-icon-eye-4"></i> ' . number_format_i18n( absint( $views ) );
            echo '</span>';
        }

		if( $show_share ) {

            $thumbnail          = get_post( get_post_thumbnail_id( $post ) );
            $has_post_thumbnail = has_post_thumbnail( $post ) && isset( $thumbnail -> ID ) && wp_attachment_is( 'image', $thumbnail );

			$excerpt             = strip_shortcodes( strip_tags( $post -> post_excerpt ) );
			$content             = strip_shortcodes( strip_tags( $post -> post_content ) );

			$post_url        	= esc_url( get_permalink( $post -> ID ) );
			$post_title      	= esc_attr( get_the_title( $post -> ID ) );
			$length 			= 180;
			$post_excerpt    	= '';

			if( !empty( $excerpt ) ){
				if( mb_strlen( $excerpt ) > $length ){
					$post_excerpt = mb_substr( $excerpt, 0, $length ) . ' ...';
				}
				else{
					$post_excerpt = $excerpt;
				}
			}
			else{
				if( mb_strlen( $content ) > $length ){
					$post_excerpt = mb_substr( $content, 0, $length ) . ' ...';
				}
				else{
					$post_excerpt = $content;
				}
			}

			/* FACEBOOK */
			$rd_title = $ln_title = $fb_title = $post_title;

			/* TWITTER CONTENT */
			$tw_content = '';

	        if( strlen( $post_url ) < 137 ){
	            if( strlen( $post_title . ' - ' . $post_url ) < 140 ){
	                $tw_content = $post_title . ' - ' . esc_url( $post_url );
	            }
	            else{
	                $tw_content = mb_substr( $post_title , 0 , 137 - strlen( ' - ' . $post_url ) ) . '.. ' . esc_url( $post_url );
	            }
	        }
	        else{
	            $tw_content = esc_url( $post_url );
	        }

	        /* PINTEREST CONTENT */
	        $pin_content = '';

	        if( strlen( $post_url ) < 137 ){
	            if( strlen( $post_excerpt . '... ' . $post_url ) < 490 ){
	                $pin_content = $post_excerpt . '... ' . esc_url( $post_url );
	            }
	            else{
	                $pin_content = mb_substr( $post_excerpt , 0 , 490 - strlen( '... ' . $post_url ) ) . '... ' . esc_url( $post_url );
	            }
	        }
	        else{
	            $pin_content = esc_url( $post_url );
	        }

	        $ln_content = $pin_content;

	        /* PINTEREST MEDIA */
	        $pin_media = '';

	        if( has_post_thumbnail( $post -> ID ) ){
	            $args = wp_get_attachment_image_src( get_post_thumbnail_id( $post -> ID ), 'full' );

	            if( !empty( $args ) && isset( $args[ 0 ] ) )
	                $pin_media = esc_url( $args[ 0 ] );
	        }

	        /* EMAIL */
	        $mailto_subject = str_replace( '&amp;', '%26', rawurlencode( $post_title ) );
	        $mailto_body = str_replace( '&amp;', '%26', rawurlencode( $post_excerpt . "\n\n" . esc_url( $post_url ) ) );

			echo '<span class="activity-item social-share">';
			echo '<a class="gourmand-icon-reddit" href="http://www.reddit.com/submit?url=' . urlencode( esc_url( $post_url ) ) . '&amp;title=' . urlencode( esc_attr( $rd_title ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Reddit' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-twitter" href="https://twitter.com/intent/tweet?text=' . urlencode( esc_attr( $tw_content ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Twitter' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-facebook" href="https://www.facebook.com/sharer/sharer.php?display=popup&amp;u=' . urlencode( esc_url( $post_url ) ) . '&amp;t=' . urlencode( esc_attr( $fb_title ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Facebook' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-gplus" href="https://plus.google.com/share?url=' . urlencode( esc_url( $post_url ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=350,width=480\' ); return false;" title="' . __( 'Share on Google Plus' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-linkedin" href="https://www.linkedin.com/shareArticle?mini=true&amp;url=' . urlencode( esc_url( $post_url ) ) . '&amp;title=' . urlencode( esc_attr( $ln_title ) ) . '&amp;summary=' . urlencode( esc_attr( $ln_content ) ) . '&amp;source=' . urlencode( esc_attr( get_bloginfo( 'name' ) ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on LinkedIn' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-pinterest" href="http://pinterest.com/pin/create/button?description=' . urlencode( esc_attr( $pin_content ) ) . '&amp;media=' . urlencode( esc_url( $pin_media ) ) . '&amp;url=' . urlencode( esc_url( $post_url ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Pinterest' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-tumblr" href="http://www.tumblr.com/share/link?url=' . urlencode( esc_url( $post_url ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Tumblr' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-mail-alt" href="mailto:?Subject=' . esc_attr( $mailto_subject ) . '&amp;Body=' . esc_attr( $mailto_body ) . '" data-social-network-link rel="nofollow" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Email' , 'gourmand-light' ) . '"></a>';
			echo '<a href="javascript:void(null);" class="gourmand-icon-link-2" data-panel-id="share-panel-' . absint( $post -> ID ) . '" title="' . sprintf( __( 'Url - %1s', 'gourmand-light' ), esc_attr( $post_title ) ) . '"></a>';
            echo '<a href="javascript:void(null);" class="gourmand-icon-share hidden" data-panel-id="share-panel-' . absint( $post -> ID ) . '" title="' . sprintf( __( 'Share - %1s', 'gourmand-light' ), esc_attr( $post_title ) ) . '"></a>';
            echo '<a href="javascript:void(null);" class="gourmand-icon-plus hidden" data-panel-id="share-panel-' . absint( $post -> ID ) . '" title="' . sprintf( __( 'More Share Items - %1s', 'gourmand-light' ), esc_attr( $post_title ) ) . '"></a>';
			echo '</span>';

            // Share Panel
            echo '<div id="share-panel-' . absint( $post -> ID ) . '" class="share-panel">';
            echo '<div class="flex-container valign-middle">';
            echo '<div class="share-panel-shadow"></div>';
            echo '<div class="flex-item">';

            echo '<div class="share-panel-article">';

            if( !$has_post_thumbnail ){
                echo '<a href="javascript:void(null);" class="gourmand-icon-cancel-5"></a>';
            }

            if( $has_post_thumbnail ){
                echo '<div class="thumbnail-wrapper">';
                echo '<a href="javascript:void(null);" class="gourmand-icon-cancel-5"></a>';

                echo gourmand_image::picture( $thumbnail -> ID, array(
                    'gourmand-860',     // 860,
                    'gourmand-767',		// 767,
                    'gourmand-540',		// 540,
                ),
                array(
                    'alt'	=> esc_attr( get_the_title( $post ) )
                ));

                echo '</div>';
            }

            echo '<div class="content-wrapper">';
            echo '<h3 class="title">' . esc_html( $post_title ) . '</h3>';
            echo '<p>' . esc_html( $post_excerpt ) . '</p>';
            echo '</div>';

            echo '<div class="share-items">';

            echo '<strong>' . __( 'Share:', 'gourmand-light' ) . '</strong>';

            echo '<div class="social-share">';
			echo '<a class="gourmand-icon-reddit" href="http://www.reddit.com/submit?url=' . urlencode( esc_url( $post_url ) ) . '&amp;title=' . urlencode( esc_attr( $rd_title ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Reddit' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-twitter" href="https://twitter.com/intent/tweet?text=' . urlencode( esc_attr( $tw_content ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Twitter' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-facebook" href="https://www.facebook.com/sharer/sharer.php?display=popup&amp;u=' . urlencode( esc_url( $post_url ) ) . '&amp;t=' . urlencode( esc_attr( $fb_title ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Facebook' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-gplus" href="https://plus.google.com/share?url=' . urlencode( esc_url( $post_url ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=350,width=480\' ); return false;" title="' . __( 'Share on Google Plus' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-linkedin" href="https://www.linkedin.com/shareArticle?mini=true&amp;url=' . urlencode( esc_url( $post_url ) ) . '&amp;title=' . urlencode( esc_attr( $ln_title ) ) . '&amp;summary=' . urlencode( esc_attr( $ln_content ) ) . '&amp;source=' . urlencode( esc_attr( get_bloginfo( 'name' ) ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on LinkedIn' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-pinterest" href="http://pinterest.com/pin/create/button?description=' . urlencode( esc_attr( $pin_content ) ) . '&amp;media=' . urlencode( esc_url( $pin_media ) ) . '&amp;url=' . urlencode( esc_url( $post_url ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Pinterest' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-tumblr" href="http://www.tumblr.com/share/link?url=' . urlencode( esc_url( $post_url ) ) . '" data-social-network-link rel="nofollow" target="_blank" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Tumblr' , 'gourmand-light' ) . '"></a>';
			echo '<a class="gourmand-icon-mail-alt" href="mailto:?Subject=' . esc_attr( $mailto_subject ) . '&amp;Body=' . esc_attr( $mailto_body ) . '" data-social-network-link rel="nofollow" onclick="javascript:window.open( this.href, \'\', \'menubar=no,toolbar=no,resizable=yes,scrollbars=yes,height=300,width=600\' ); return false;" title="' . __( 'Share on Email' , 'gourmand-light' ) . '"></a>';
            echo '</div>';

            echo '<div class="post-url">';
            echo '<input type="url" value="' . esc_url( $post_url ) . '" readonly="readonly"/>';
            echo '</div>';

            echo '</div>';

            echo '</div>';
            echo '</div>';
            echo '</div>';
            echo '</div>';
		}

    echo '</div>';
?>
