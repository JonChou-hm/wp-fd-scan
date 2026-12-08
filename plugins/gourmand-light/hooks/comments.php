<?php

	/**
	 *	Comments Hook
	 *
	 *  @creaded    May 31, 2018
	 *  @updated    May 31, 2018
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_custom_comments( $use_custom )
	{
		global $post;

		/* FACEBOOK COMMENTS */
		$fb_nr_comments = gourmand_mod::get( 'fb-nr-comments' );

		if( 'facebook' == gourmand_mod::get( 'comments-type' ) && $fb_nr_comments > 0  ){

			$permalink = get_permalink( $post -> ID );

			echo '<div class="gourmand-custom-comments">';
			echo '<div class="fb-comments" data-href="' . esc_url( $permalink ) . '" data-numposts="' . absint( $fb_nr_comments ) . '" data-colorscheme="light"></div>';
			echo '</div>';
			echo '</div>';

			return true;
		}


		/* DISQUS COMMENTS */
		$dq_shortname = gourmand_mod::get( 'disqus-shortname' );

		if( 'disqus' == gourmand_mod::get( 'comments-type' ) && !empty( $dq_shortname ) ){

			echo '<div class="gourmand-custom-comments">';
			echo '<div id="disqus_thread"></div>';
			?>
				<script type="text/javascript">
					/* * * CONFIGURATION VARIABLES * * */
					var disqus_shortname = '<?php echo esc_attr( $dq_shortname ); ?>';

					/* * * DON'T EDIT BELOW THIS LINE * * */
					(function() {
						var dsq = document.createElement('script'); dsq.type = 'text/javascript'; dsq.async = true;
						dsq.src = '//' + disqus_shortname + '.disqus.com/embed.js';
						(document.getElementsByTagName('head')[0] || document.getElementsByTagName('body')[0]).appendChild(dsq);
					})();
				</script>
				<script id="dsq-count-scr" src="//<?php echo esc_attr( $dq_shortname ); ?>.disqus.com/count.js" async></script>
			<?php
			echo '<noscript>' . sprintf( __( 'Please enable JavaScript to view the %s.', 'gourmand-light' ), '<a href="https://disqus.com/?ref_noscript" rel="nofollow">' . __( 'comments powered by Disqus' , 'gourmand-light' ) . '</a>' ) . '</noscript>';
			echo '</div>';
			echo '</div>';

			return true;
		}

		return $use_custom;
	}

	add_filter( 'gourmand_custom_comments', 'gourmand_light_custom_comments' );
?>
