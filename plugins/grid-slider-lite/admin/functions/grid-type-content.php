<?php
if( !defined( 'ABSPATH') ) exit();
function cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id ){	
//default, dynamic-posts, dynamic-products, videos, lightbox-gallery, creative

if( $grid_type == 'default' ){ 
/* ******* variables the content ******** */
	
	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if( empty($subtitle_color) ){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if( empty($subtitle_secundary_color) ){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
	 
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];

	// Title size
	$f = cyt_switch_fontes_sizes($grid_layout);
    $it_fontesize = explode(",", $f);
	$q = $x-1;	
	$fontesize = $it_fontesize[$q];	
	
	// Subtitle position
	$subtitle_position = $grid_settings['subtitle_grid'];	
	
	// image background
	$image_size = $it_fontesize[$q];
	$images_settings = get_option('gridslider_images_settings'); // check global
	$images_smartsize = $grid_settings['images_smartsize'];	
	
	$image_url = $grid_itens [$grid]['grid'][$x]['image-bg'];
    $image_id = attachment_url_to_postid($image_url);
    if (($images_settings === 'yes') && ($images_smartsize === 'on')) {
		
                $post_thumbnail_url = wp_get_attachment_image_src($image_id, "grid-slider-$image_size");                
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
				
    } else {
                $image =  $grid_itens [$grid]['grid'][$x]['image-bg'];
				if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
    }
	
?>	
	<div class="grid-grid-cell coy-effect-hover <?php echo $grid_settings['hover_effects']; ?> <?php if ( $grid_settings['inner_effects'] != 'off' ) { echo 'coy-effect-' . $grid_settings['inner_effects']; } ?>" style="background-image: url('<?php echo $image; ?>');"></div>
	<?php if( $grid_settings['inner_shadow'] === 'on' ) { echo '<div class="coy-effect-shadow"></div>'; } ?>
	<?php if( $link != '' ){ ?><a href="<?php echo $link; ?>" class="gridslider-content-text" target="<?php echo $link_target; ?>" data-position="<?php echo $x; ?>" > <?php } 
	else { ?><span class="gridslider-content-text" data-position="<?php echo $x; ?>" > <?php } ?>
                        <?php if ( ($subtitle != '') && ($subtitle_position != 'above-title') ) { ?>
                                    <span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
                            <?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
                                echo 'style=" background:' . $subtitle_secundary_color . '; "';
                            } ?> >
                            <?php echo $subtitle; ?>
                                     <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
                                        </span>
                                    </span>
                        <?php } ?>
                        <?php if ( $title != '' ) { ?>
                                    <div id="coy-<?php echo $grid; ?>-<?php echo $x; ?>" class="gridslider-content-title">
									<?php if($subtitle_position == 'above-title'){ ?>
										<span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
										<?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
											echo 'style=" background:' . $subtitle_secundary_color . '; "';
										} ?> >
										<?php echo $subtitle; ?>
												 <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
													</span>
										</span>
									
									
									
									<?php } ?>
                                        <h3 class="gridslider-title-<?php echo $fontesize; ?> gridslider-title-font-family" <?php if ( $title_color != '' ) { echo 'style="color: ' . $title_color . '"'; } ?>><?php echo $title; ?></h3>
                                    </div>
                        <?php } ?>
    <?php if( $link != '' ){ ?></a><?php } else { ?></span><?php } ?>
	
<?php }	// ************** End Default ***************

elseif( $grid_type == 'dynamic-posts' ){ 

/* ******* variables the content ******** */
	
	// title
	$title = get_the_title($post_id);

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle	
	$subtitle = cyt_get_subtitle_name($post_id);
			
	
	
	//$category = get_term_by('id', $dynamic_cat, 'category');	
	//$subtitle = $category->name;

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if( empty($subtitle_color) ){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if( empty($subtitle_secundary_color) ){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = get_permalink($post_id);
	 
	// link target		
	$link_target = '_parent';

	// Title size
	$f = cyt_switch_fontes_sizes($grid_layout);
    $it_fontesize = explode(",", $f);
	$q = $x-1;	
	$fontesize = $it_fontesize[$q];	
	
	// Subtitle position
	$subtitle_position = $grid_settings['subtitle_grid'];	
	
	// image background
	$image_size = $it_fontesize[$q];
	$images_settings = get_option('gridslider_images_settings'); // check global
	$images_smartsize = $grid_settings['images_smartsize'];		
	
    $image_id = get_post_thumbnail_id($post_id);
    if (($images_settings === 'yes') && ($images_smartsize === 'on')) {
                
				$post_thumbnail_url = wp_get_attachment_image_src($image_id, "grid-slider-$image_size");
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
    
	} elseif (($images_settings === 'yes') && ($images_smartsize === 'off')) {
                
				$post_thumbnail_url = wp_get_attachment_image_src($image_id, "full");
                if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
                
    } else {
                $post_thumbnail_url = wp_get_attachment_image_src($image_id, "full");
                $image = $post_thumbnail_url[0];				
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
				
    }
	
?>	
	<div class="grid-grid-cell coy-effect-hover <?php echo $grid_settings['hover_effects']; ?> <?php if ( $grid_settings['inner_effects'] != 'off' ) { echo 'coy-effect-' . $grid_settings['inner_effects']; } ?>" style="background-image: url('<?php echo $image; ?>');"></div>
	<?php if( $grid_settings['inner_shadow'] === 'on' ) { echo '<div class="coy-effect-shadow"></div>'; } ?>
	<?php if( $link != '' ){ ?><a href="<?php echo $link; ?>" class="gridslider-content-text" target="<?php echo $link_target; ?>" data-position="<?php echo $x; ?>" > <?php } 
	else { ?><span class="gridslider-content-text" data-position="<?php echo $x; ?>" > <?php } ?>
                        <?php if ( ($subtitle != '') && ($subtitle_position != 'above-title') ) { ?>
                                    <span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
                            <?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
                                echo 'style=" background:' . $subtitle_secundary_color . '; "';
                            } ?> >
                            <?php echo $subtitle; ?>
                                     <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
                                        </span>
                                    </span>
                        <?php } ?>
                        <?php if ( $title != '' ) { ?>
                                    <div id="coy-<?php echo $grid; ?>-<?php echo $x; ?>" class="gridslider-content-title">
									<?php if($subtitle_position == 'above-title'){ ?>
										<span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
										<?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
											echo 'style=" background:' . $subtitle_secundary_color . '; "';
										} ?> >
										<?php echo $subtitle; ?>
												 <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
													</span>
										</span>
									
									
									
									<?php } ?>
                                        <h3 class="gridslider-title-<?php echo $fontesize; ?> gridslider-title-font-family" <?php if ( $title_color != '' ) { echo 'style="color: ' . $title_color . '"'; } ?>><?php echo $title; ?></h3>
                                    </div>
                        <?php } ?>
    <?php if( $link != '' ){ ?></a><?php } else { ?></span><?php } ?>

	
<?php } elseif( $grid_type == 'dynamic-products' ){
	
	/* ******* variables the content ******** */
	
	// title
	$title = get_the_title($post_id);

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }			
	
	// subtitle	
	$subtitle = cyt_get_subtitle_product_name($post_id);

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if( empty($subtitle_color) ){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if( empty($subtitle_secundary_color) ){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = get_permalink($post_id);
	 
	// link target		
	$link_target = '_parent';

	// Title size
	$f = cyt_switch_fontes_sizes($grid_layout);
    $it_fontesize = explode(",", $f);
	$q = $x-1;	
	$fontesize = $it_fontesize[$q];	
	
	// Subtitle position
	$subtitle_position = $grid_settings['subtitle_grid'];	
	
	// image background
	$image_size = $it_fontesize[$q];
	$images_settings = get_option('gridslider_images_settings'); // check global
	$images_smartsize = $grid_settings['images_smartsize'];		
	
    $image_id = get_post_thumbnail_id($post_id);
    if (($images_settings === 'yes') && ($images_smartsize === 'on')) {
                
				$post_thumbnail_url = wp_get_attachment_image_src($image_id, "grid-slider-$image_size");
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
    
	} else {
                $post_thumbnail_url = wp_get_attachment_image_src($image_id, "full");                				
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
				
    }
	
?>	
	<div class="grid-grid-cell coy-effect-hover <?php echo $grid_settings['hover_effects']; ?> <?php if ( $grid_settings['inner_effects'] != 'off' ) { echo 'coy-effect-' . $grid_settings['inner_effects']; } ?>" style="background-image: url('<?php echo $image; ?>');"></div>
	<?php if( $grid_settings['inner_shadow'] === 'on' ) { echo '<div class="coy-effect-shadow"></div>'; } ?>
	<?php if( $link != '' ){ ?><a href="<?php echo $link; ?>" class="gridslider-content-text" target="<?php echo $link_target; ?>" data-position="<?php echo $x; ?>" > <?php } 
	else { ?><span class="gridslider-content-text" data-position="<?php echo $x; ?>" > <?php } ?>
                        <?php if ( ($subtitle != '') && ($subtitle_position != 'above-title') ) { ?>
                                    <span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
                            <?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
                                echo 'style=" background:' . $subtitle_secundary_color . '; "';
                            } ?> >
                            <?php echo $subtitle; ?>
                                     <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
                                        </span>
                                    </span>
                        <?php } ?>
                        <?php if ( $title != '' ) { ?>
                                    <div id="coy-<?php echo $grid; ?>-<?php echo $x; ?>" class="gridslider-content-title">
									<?php if($subtitle_position == 'above-title'){ ?>
										<span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
										<?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
											echo 'style=" background:' . $subtitle_secundary_color . '; "';
										} ?> >
										<?php echo $subtitle; ?>
												 <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
													</span>
										</span>
									
									
									
									<?php } ?>
                                        <h3 class="gridslider-title-<?php echo $fontesize; ?> gridslider-title-font-family" <?php if ( $title_color != '' ) { echo 'style="color: ' . $title_color . '"'; } ?>><?php echo $title; ?></h3>
                                    </div>
                        <?php } ?>
    <?php if( $link != '' ){ ?></a><?php } else { ?></span><?php } ?>
	
<?php } elseif( $grid_type == 'lightbox-gallery' ){
	
	 /* ******* variables the content ******** */
	
	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if( empty($subtitle_color) ){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if( empty($subtitle_secundary_color) ){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
	 
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];

	// Title size
	$f = cyt_switch_fontes_sizes($grid_layout);
    $it_fontesize = explode(",", $f);
	$q = $x-1;	
	$fontesize = $it_fontesize[$q];	
	
	// Subtitle position
	$subtitle_position = $grid_settings['subtitle_grid'];	
	
	// image background
	$image_size = $it_fontesize[$q];
	$images_settings = get_option('gridslider_images_settings'); // check global
	$images_smartsize = $grid_settings['images_smartsize'];	
	
	$image_url = $grid_itens [$grid]['grid'][$x]['image-bg'];
    $image_id = attachment_url_to_postid($image_url);
	$lightbox_image_url = wp_get_attachment_image_src($image_id, "full"); 
	$lightbox_image = $image = $lightbox_image_url[0];
	
    if (($images_settings === 'yes') && ($images_smartsize === 'on')) {
		
                $post_thumbnail_url = wp_get_attachment_image_src($image_id, "grid-slider-$image_size");                
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
				
    } else {
                $image =  $grid_itens [$grid]['grid'][$x]['image-bg'];
				if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
    }
	
	$lightbox_settings =  $grid_settings['lightbox_settings']; 
	
?>	
	
	<div class="coy-lightbox-image"></div>
    <div class="coy-grid-lightbox-image">
    <?php if ($lightbox_settings == 'off') {
                 $data_lightbox = 'grid-image-'.$slider_id.'-'.$grid.'-'.$x;
           } else {
                 $data_lightbox = 'grid-image-'.$slider_id;
    } ?>
		<a href="<?php echo $lightbox_image; ?>" class="coy-link-lightbox-image <?php echo $q; ?>" data-lightbox="<?php echo $data_lightbox; ?>" data-title="<?php echo $title; ?>" >Link</a>
    </div>
	
	
	
	<div class="grid-grid-cell coy-effect-hover <?php echo $grid_settings['hover_effects']; ?> <?php if ( $grid_settings['inner_effects'] != 'off' ) { echo 'coy-effect-' . $grid_settings['inner_effects']; } ?>" style="background-image: url('<?php echo $image; ?>');"></div>
	<?php if( $grid_settings['inner_shadow'] === 'on' ) { echo '<div class="coy-effect-shadow"></div>'; } ?>
	<?php if( $link != '' ){ ?><a href="<?php echo $link; ?>" class="gridslider-content-text" target="<?php echo $link_target; ?>" data-position="<?php echo $x; ?>" > <?php } 
	else { ?><span class="gridslider-content-text" data-position="<?php echo $x; ?>" > <?php } ?>
                        <?php if ( ($subtitle != '') && ($subtitle_position != 'above-title') ) { ?>
                                    <span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
                            <?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
                                echo 'style=" background:' . $subtitle_secundary_color . '; "';
                            } ?> >
                            <?php echo $subtitle; ?>
                                     <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
                                        </span>
                                    </span>
                        <?php } ?>
                        <?php if ( $title != '' ) { ?>
                                    <div id="coy-<?php echo $grid; ?>-<?php echo $x; ?>" class="gridslider-content-title">
									<?php if($subtitle_position == 'above-title'){ ?>
										<span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
										<?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
											echo 'style=" background:' . $subtitle_secundary_color . '; "';
										} ?> >
										<?php echo $subtitle; ?>
												 <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
													</span>
										</span>
									
									
									
									<?php } ?>
                                        <h3 class="gridslider-title-<?php echo $fontesize; ?> gridslider-title-font-family" <?php if ( $title_color != '' ) { echo 'style="color: ' . $title_color . '"'; } ?>><?php echo $title; ?></h3>
                                    </div>
                        <?php } ?>
    <?php if( $link != '' ){ ?></a><?php } else { ?></span><?php } 
} elseif( $grid_type == 'videos' ){
	 /* ******* variables the content ******** */
	
	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if( empty($subtitle_color) ){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if( empty($subtitle_secundary_color) ){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
	 
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];

	// Title size
	$f = cyt_switch_fontes_sizes($grid_layout);
    $it_fontesize = explode(",", $f);
	$q = $x-1;	
	$fontesize = $it_fontesize[$q];	
	
	// Subtitle position
	$subtitle_position = $grid_settings['subtitle_grid'];	
	
	// image background
	$image_size = $it_fontesize[$q];
	$images_settings = get_option('gridslider_images_settings'); // check global
	$images_smartsize = $grid_settings['images_smartsize'];	
	
	$image_url = $grid_itens [$grid]['grid'][$x]['image-bg'];
    $image_id = attachment_url_to_postid($image_url);
	$lightbox_image_url = wp_get_attachment_image_src($image_id, "full"); 
	$lightbox_image = $image = $lightbox_image_url[0];
	
    if (($images_settings === 'yes') && ($images_smartsize === 'on')) {
		
                $post_thumbnail_url = wp_get_attachment_image_src($image_id, "grid-slider-$image_size");                
				if($post_thumbnail_url){ $image = $post_thumbnail_url[0]; } else { $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png'; }
				
    } else {
                $image =  $grid_itens [$grid]['grid'][$x]['image-bg'];
				if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
    }
	
	$video_style = $grid_settings['video_settings'];
	$video_id =  $grid_itens [$grid]['grid'][$x]['video_id'];
	$video_type =  $grid_itens [$grid]['grid'][$x]['video_type'];
	
?>	
	
	<div class="coy-video"></div>
    <div class="coy-grid-video-link">
    <a href="#" class="coy-link-lightbox <?php echo $q; ?>" data-videoid="<?php echo $video_id; ?>" data-videosite="<?php echo $video_type; ?>" data-videostyle="grid-slider-video-style<?php echo $video_style; ?>">Link</a>
    </div>
	
	
	
	<div class="grid-grid-cell coy-effect-hover <?php echo $grid_settings['hover_effects']; ?> <?php if ( $grid_settings['inner_effects'] != 'off' ) { echo 'coy-effect-' . $grid_settings['inner_effects']; } ?>" style="background-image: url('<?php echo $image; ?>');"></div>
	<?php if( $grid_settings['inner_shadow'] === 'on' ) { echo '<div class="coy-effect-shadow"></div>'; } ?>
	<?php if( $link != '' ){ ?><a href="<?php echo $link; ?>" class="gridslider-content-text" target="<?php echo $link_target; ?>" data-position="<?php echo $x; ?>" > <?php } 
	else { ?><span class="gridslider-content-text" data-position="<?php echo $x; ?>" > <?php } ?>
                        <?php if ( ($subtitle != '') && ($subtitle_position != 'above-title') ) { ?>
                                    <span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
                            <?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
                                echo 'style=" background:' . $subtitle_secundary_color . '; "';
                            } ?> >
                            <?php echo $subtitle; ?>
                                     <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
                                        </span>
                                    </span>
                        <?php } ?>
                        <?php if ( $title != '' ) { ?>
                                    <div id="coy-<?php echo $grid; ?>-<?php echo $x; ?>" class="gridslider-content-title">
									<?php if($subtitle_position == 'above-title'){ ?>
										<span class="gridslider-content-subtitle gridslider-subtitle-font-family subtitle-<?php echo $subtitle_position; ?>" style="color: <?php echo $subtitle_color; ?>">
                                        <span class="gridslider-subtitle-<?php echo $grid_settings['subtitle_decoration']; ?>"
										<?php if ( $grid_settings['subtitle_decoration'] == 'fill' ) {
											echo 'style=" background:' . $subtitle_secundary_color . '; "';
										} ?> >
										<?php echo $subtitle; ?>
												 <span class="coy-line" style="background-color: <?php echo $subtitle_secundary_color; ?>;"></span>
													</span>
										</span>
									
									
									
									<?php } ?>
                                        <h3 class="gridslider-title-<?php echo $fontesize; ?> gridslider-title-font-family" <?php if ( $title_color != '' ) { echo 'style="color: ' . $title_color . '"'; } ?>><?php echo $title; ?></h3>
                                    </div>
                        <?php } ?>
    <?php if( $link != '' ){ ?></a><?php } else { ?></span><?php } 
	
	
	} 

}