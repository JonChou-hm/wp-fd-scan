<?php 

function fvadd_shortcodes_init()
{
    function fvadd_shortcode($atts = [], $content = null)
    {
    	global $wpdb;
		$table = $wpdb->prefix. 'fvadd_videos';
    	$front = $wpdb->get_row( "SELECT * FROM ". $table . " WHERE  type='1'");
    	if($front==null)
    	{
    		$video_id = "Dont Video";
    		$video_source = "Dont Video";
    	}
    	else
    	{
    		$video_id = $front->video_id;
    		$video_source = $front->source;
    	}
    	$listitem = "";
    	$listvideos = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$table." 
				WHERE type2 = '1'
				ORDER BY id DESC
				"
			);
    	if ( $listvideos )
		{
			$i = 0;
			foreach ( $listvideos as $listvideo ){
				$i++;
				$listitem .= '

					<div class="fvadd-thumbnail-item">
						<div class="fvadd-thumbnail-image">
							<a class="change" data-source="'.$listvideo->source.'" data-id="'.$listvideo->video_id.'"> <img src="'.
						    $listvideo->img.'"></a>
						</div>
						<div class="fvadd-thumbnail-content">
							<div class="fvadd-thumbnail-title">
								<font> '.$listvideo->title.' </font>
							</div>
						</div>
					</div>

				';
				if($i==3)
				{
					break;
				}
			}
		}
        $content = '
		<div class="fvadd-content">
		<div id="fvadd-front-fixed">
		<i class="dashicons dashicons-no" id="fvadd-fixed-cancel"></i>
			<div class="fvadd-front vjs-16-9">
				<div id="fvadd-player" data-plyr-provider="'.$video_source.'" data-plyr-embed-id="'.$video_id.'"></div>
			</div>
		</div>
		<div class="fvadd-thumbnail">
			'.$listitem.'
		</div>
	</div>
	<script> sessionStorage.setItem("fvadd-gallery","false"); </script>
        ';
        return $content;
    }
    add_shortcode('fvadd', 'fvadd_shortcode');


    //gallery
    function fvadd_shortcode_gallery($atts = [], $content = null)
    {
    	global $wpdb;
		$table = $wpdb->prefix. 'fvadd_videos';
		$fvadd_item = 9;
    	$total_fvadd = $wpdb->get_var( "SELECT COUNT(1) FROM ". $table);
    	$page = isset( $_GET['fvadd'] ) ? abs( (int) $_GET['fvadd'] ) : 1;
    	$offset = ($page * $fvadd_item) - $fvadd_item;

    	$listitem = "";
    	$listvideos = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$table." 
				WHERE type3 = '1'
				ORDER BY id DESC
				LIMIT ".$offset.",".$fvadd_item."
				"
			);
    	if ( $listvideos )
		{
			$i = 0;
			foreach ( $listvideos as $listvideo ){
				$i++;
				$listitem .= '
				<div class="fvadd-gallery-item">
					<div class="fvadd-gallery-video">
		           		<div class="player" data-plyr-provider="'.$listvideo->source.'" data-plyr-embed-id="'.$listvideo->video_id.'"></div>
		           </div>
				</div>
				';
				if($i==100)
				{
					break;
				}
			}
		}
        $content = '
		<div class="fvadd-gallery-main">
				'.$listitem.'
		</div>
		<script type="text/javascript">
		  const players = Plyr.setup(".player");
		  sessionStorage.setItem("fvadd-gallery","true");
		</script>
        ';
        $paginate = paginate_links( array(
                        'base' => add_query_arg( 'fvadd', '%#%' ),
                        'format' => '',
                        'prev_text' => __('&laquo;'),
                        'next_text' => __('&raquo;'),
                        'total' => ceil($total_fvadd / $fvadd_item),
                        'current' => $page,
                        'type' => 'array'
                    ));
        $paginate_link = '';
		$i = 0;
		if(isset($paginate))
		{
			foreach ( $paginate as $pgl ) {
				$pos = strpos($pgl, "next");
				$poss = strpos($pgl, "prev");
				if($pos===true || $poss === true || $i!=0)
				{
			       $paginate_link .= " - " . $pgl;
				}
				else
				{
					$paginate_link .= $pgl;
				}
				$i++;
			}
		}
		

        $paginate = '<div class="fvadd-paginate">' . $paginate_link . '</div>';

		$paginate = '<div style="text-align: center;">' . $paginate . '</div>';
        return $content ." ". $paginate;
    }
    add_shortcode('fvadd-gallery', 'fvadd_shortcode_gallery');


}
add_action('init', 'fvadd_shortcodes_init');



