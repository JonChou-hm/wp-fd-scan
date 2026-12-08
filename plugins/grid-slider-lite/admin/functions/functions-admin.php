<?php 
if( !defined( 'ABSPATH') ) { exit(); }
// get name category
function cyt_get_subtitle_name($post_id){
	
	$categories = get_the_category($post_id);			
	if ( ! empty( $categories ) ) {
				$var = $categories[0]->term_id;
	} else { 
		$var = false; 
	}
	if( $var ){
		$category = get_term_by('id', $var, 'category');	
		$subtitle = $category->name;
	} else {
		$subtitle = '';
	}
	
	return $subtitle;	
	
}
function cyt_get_subtitle_product_name($post_id){
	
	global $post;
	$terms = get_the_terms( $post_id, 'product_cat' );
	foreach ($terms as $term) {
		$product_cat_id = $term->term_id;
		break;
	}
	if( $product_cat_id ){
		$category = get_term_by('id', $product_cat_id, 'product_cat');	
		$subtitle = $category->name;
	} else {
		$subtitle = '';
	}
	
	return $subtitle;	
	
}
// Function to count the amount of grids
function cyt_count_grids($slider_id){	
	$i = 0;
	$var2 = get_post_meta($slider_id, 'grid_itens', true);
	if($var2){
		foreach ( $var2 as $key => $value ) { 
			$i++;
			$grids[$i] = $var2 [$key]['grid'];			
		}
		$total = count($grids);
	} else {
		$total = 0;
	}	
	return $total;
}
// Function to display layout options
function cyt_layouts_grid_metabox() {
	echo '<select id="select-grid-layou" name="grid_layout" class="select-grid-layou">';
        for ($x = 1; $x <= 17; $x++) { 
			$image = plugin_dir_url(__FILE__) . "../../images/layout-$x.png"; 
		?>
		<option value="<?php echo $x; ?>" data-url="<?php echo $image; ?>" <?php if($x != 1){ echo 'disabled'; } ?>> Layout <?php echo $x; ?> </option>        
            
<?php }
	echo '</select>';
}
/*
 * Inserts a new key/value before the key in the array.
 *
 * @param $key
 *   The key to insert before.
 * @param $array
 *   An array to insert in to.
 * @param $new_key
 *   The key to insert.
 * @param $new_value
 *   An value to insert.
 *
 * @return
 *   The new array if the key exists, FALSE otherwise.
 *
 * @see array_insert_after()
 */
function cyt_array_insert_before($key, $array, $new_key, $new_value) {
  if (array_key_exists($key, $array)) {
    $new = array();
    foreach ($array as $k => $value) {
      if ($k === $key) {
        $new[$new_key] = $new_value;
      }
      $new[$k] = $value;
    }
    return $new;
  }
  return FALSE;
}
/*
 * Inserts a new key/value after the key in the array.
 *
 * @param $key
 *   The key to insert after.
 * @param $array
 *   An array to insert in to.
 * @param $new_key
 *   The key to insert.
 * @param $new_value
 *   An value to insert.
 *
 * @return
 *   The new array if the key exists, FALSE otherwise.
 *
 * @see array_insert_before()
 */
function cyt_array_insert_after($key, $array, $new_key, $new_value) {
  if (array_key_exists ($key, $array)) {
    $new = array();
    foreach ($array as $k => $value) {
      $new[$k] = $value;
      if ($k === $key) {
        $new[$new_key] = $new_value;
      }
    }
    return $new;
  }
  return FALSE;
}
// Function for stripe google fonts
function cyt_grid_slider_select_return_google_fonts($var){	 
//$fonts = wp_remote_get("https://www.googleapis.com/webfonts/v1/webfonts?key=AIzaSyCpfnm5kVng8hhP_jnAnnTXVP7MEUM89-k");
$response = wp_remote_get( 'https://www.googleapis.com/webfonts/v1/webfonts?key=AIzaSyCpfnm5kVng8hhP_jnAnnTXVP7MEUM89-k' );

$body = json_decode($response['body']);
$font_list = $body->items;
foreach ( $font_list as $font ) { 
$current_font = str_replace(' ', '+', $font->family);
if( $var === $current_font ){ $select = 'selected="selected"';  } else { $select = '';} ?>            
       <option value="<?php echo str_replace(' ', '+', $font->family); ?>" <?php echo $select; ?> ><?php echo $font->family; ?></option>                     
<?php } 
}

// Function for select standart fonts
function cyt_grid_slider_select_return_standart_fonts($var){
	$coy_standard_fonts = array(
			//"0" => 'Select Font',
			"1" => 'Arial, Helvetica, sans-serif',
			"2" => "'Arial Black', Gadget, sans-serif",
			"3" => "'Bookman Old Style', serif",
			"4" => "'Comic Sans MS', cursive",
			"5" => "Courier, monospace",
			"6" => "Garamond, serif",
			"7" => "Georgia, serif",
			"8" => "Impact, Charcoal, sans-serif",
			"9" => "'Lucida Console', Monaco, monospace",
			"10" => "'Lucida Sans Unicode', 'Lucida Grande', sans-serif",
			"11" => "'MS Sans Serif', Geneva, sans-serif",
			"12" => "'MS Serif', 'New York', sans-serif",
			"13" => "'Palatino Linotype', 'Book Antiqua', Palatino, serif",
			"14" => "Tahoma, Geneva, sans-serif",
			"15" => "'Times New Roman', Times, serif",
			"16" => "'Trebuchet MS', Helvetica, sans-serif",
			"17" => "Verdana, Geneva, sans-serif"
		);
		foreach ( $coy_standard_fonts as $key => $value ) {
                    if($value === $var){  
				echo '<option id="'.$key.'" value="'.$value.'" selected="selected" >'.$value.'</option>';
                    } else { 
                        echo '<option id="'.$key.'" value="'.$value.'">'.$value.'</option>';
                    }
			}
}
function cyt_grid_slider_validate_field_input($var){
    $options = get_option($var);
    if(!(empty($options))){
        $value = $options;
    }
    else { $value = '';
    }
    return $value;
 }
function cyt_grid_slider_fontes_max_sizes($var, $value){
    $option = get_option($var);
    if (!empty($option)){
        $result = $option;
    } else {
        $result = $value;
    }
    return $result;
}
// View the amount of items according to the selected layout
function cyt_itens_grid_count($i){
     switch ($i) {
        case 0:
            $var = 0;
            break;
        case 1:
            $var = 3;
            break;
        case 2:
            $var = 3;
            break;
        case 3:
            $var = 5;
            break;
        case 4:
            $var = 5;
            break;
        case 5:
            $var = 4;
            break;
        case 6:
            $var = 4;
            break;
        case 7:
            $var = 4;
            break;
        case 8:
            $var = 4;
            break;
        case 9:
            $var = 4;
            break;
        case 10:
            $var = 6;
            break;
        case 11:
            $var = 6;
            break;
        case 12:
            $var = 6;
            break;
        case 13:
            $var = 6;
            break;
        case 14:
            $var = 6;
            break;
        case 15:
            $var = 6;
            break;
        case 16:
            $var = 2;
            break;
		case 17:
            $var = 1;
            break;	
    }
    return $var;
 }
//function to define the classes of titles
function cyt_switch_fontes_sizes($i){
    // Variables
    $large = 'large';
    $medium = 'medium';
    $small = 'small';
	$unic = 'large';
    
    switch ($i) {
    case 0:
        $var = "erro-font";
        break;
    case 1:
        $var = "$large,$medium,$medium";
        break;
    case 2:
        $var = "$large,$medium,$medium";
        break;
    case 3:
        $var = "$large,$small,$small,$small,$small";
        break;
    case 4:
        $var = "$large,$small,$small,$small,$small";
        break;
    case 5:
        $var = "$large,$medium,$small,$small";
        break;
    case 6:
        $var = "$large,$medium,$small,$small";
        break;
    case 7:
        $var = "$large,$small,$small,$medium";
        break;
    case 8:
        $var = "$large,$small,$small,$medium";
        break;
    case 9:
        $var = "$medium,$medium,$medium,$medium";
        break;
    case 10:
        $var = "$small,$small,$medium,$medium,$small,$small";
        break;
    case 11:
        $var = "$medium,$small,$small,$small,$small,$medium";
        break;
    case 12:
        $var = "$medium,$medium,$small,$small,$small,$small";
        break;
    case 13:
        $var = "$small,$small,$small,$small,$medium,$medium";
        break;
    case 14:
        $var = "$medium,$small,$small,$medium,$small,$small";
        break;
    case 15:
        $var = "$small,$small,$medium,$small,$small,$medium";
        break;
    case 16:
        $var = "$large,$large";
        break;    
	case 17:
        $var = "$unic";
        break;
    }
    return $var;
    
} 
function cyt_loop_options_grid_slider(){
    $x = 0;
    while($x <= 500) {     
     echo '<option id="'.$x.'" value="'.$x.'" />'.$x.' px</option>';
                                   $x++;  
	}
}

function cyt_loop_options_grid_slider_item($var){
    $x = 0;
    while($x <= 500) {
     if (!empty($var) && ($var == $x)) {
        $op = 'selected="selected"';
     } else {
        $op = '';
     }
	 if($x === 0) { $xp = "None"; } else { $xp = '-'.$x; }
	 
		 echo '<option id="'.$x.'" value="'.$x.'" '.$op.' />'.$xp.'</option>';
	 
                                   $x++;  
	}
}
function cyt_grid_slider_menu_admin() {
	ob_start(); ?>
	<ul>
						<li><a href="https://www.facebook.com/coyotewp/" class="coy-tooltip" target="_blank"><?php _e('Facebook', 'grid-slider-lite'); ?>
						<span><?php _e('Like our fanpage','grid-slider-lite'); ?></span>
						</a></li>
                        <li><a href="http://www.coyotewp.com/documentation/" class="coy-tooltip" target="_blank"><?php _e('Documentation', 'grid-slider-lite'); ?>
						<span><?php _e('Access the complete documentation', 'grid-slider-lite'); ?></span>
						</a></li>
                        <li><a href="http://www.coyotewp.com/support/" class="coy-tooltip" target="_blank"><?php _e('Support', 'grid-slider-lite'); ?>
						<span><?php _e('Need help? Fill out our form and soon we will contact you', 'grid-slider-lite'); ?></span></a></li>
                        <li><a href="http://www.coyotewp.com/coyote-product/grid-slider-slider/" class="coy-tooltip" target="_blank"><?php _e('Demos', 'grid-slider-lite'); ?>
						<span><?php _e('View details and demos', 'grid-slider-lite'); ?></span>
						</a></li>                        
                    </ul>
<?php /* Get the buffered content into a var */
    $var = ob_get_contents();
/* Clean buffer */
    ob_end_clean();
    
/* Return the content as usual */
    return $var;
}