<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://indras3hat.com/
 * @since      1.0.0
 *
 * @package    Glyph_Generator
 * @subpackage Glyph_Generator/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Glyph_Generator
 * @subpackage Glyph_Generator/public
 * @author     indras3hat <me@indras3hat.com>
 */
class Glyph_Generator_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}
    
    /**
     * Register Shortcode for the public integration
     *
     * @since 1.0.0
     */
    public function draglyph_shortcode($atts){
        
        $args = shortcode_atts( array(
	        'fonturl'  => '',
	        'fill'    => '',
	        'stroke'   => '',
            'numpage'  => '',
            'upfont'   => '',
	    ), $atts );
        
        $fonturl        = !empty($args['fonturl']) ? $args['fonturl'] : plugin_dir_url( __FILE__ ) . 'js/Roboto-Black.ttf';
        $fillcolor     = !empty($args['fill']) ? $args['fill'] : "#000";
        $strokecolor    = !empty($args['stroke']) ? $args['stroke'] : "#000";
        $perpage        = !empty($args['numpage']) ? $args['numpage'] : '104';
        $upfont         = !empty($args['upfont']) ? $args['upfont'] : '0';
        
        
        $dra_custom = array( 'font_url'     =>  $fonturl,
                             'colorfill'  =>  $fillcolor,
                             'strokecolor' =>  $strokecolor,
                             'perpage'      =>  $perpage                           
                           );
        
        
        wp_localize_script( 'drascript', 'dra_custom', $dra_custom );

        if($upfont==1){
        $fileup='<label class="fileContainer">
                    Clik here to add your font
                <input id="file" type="file">
                </label>                
                <div id="message"></div>
                <hr>';
        }else{
            $fileup = '<input type="hidden" id="file" value=>';
        }
        $content='
            
            <div class="glyphcontainer">'.$fileup.'            
            <div class="check clear">
                <div class="info" id="font-name"></div>
                <input type="checkbox" onclick="OnChangeCheckbox(this)" id="bezier" name="bezier" value="0">
                <label class="label-bezier" style="color:'.$glyphcolor.'"> Stroke Only </label><br>
            </div>
    <div>
        <div id="glyph-display">
            <canvas id="glyph-bg" width="400" height="400"></canvas>
            <canvas id="glyph" width="400" height="400"></canvas>
        </div>
    </div><div class="divpagi" style="color:'.$glyphcolor.'">
        <span id="pagination"></span>
        <br>
        <div id="glyph-list-end"></div>
    </div>
<div style="clear: both"></div>
</div>
        ';
        return $content;
    }

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Glyph_Generator_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Glyph_Generator_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( 'dra-style', plugin_dir_url( __FILE__ ) . 'css/style.css', array(), $this->version, 'all' );

	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Glyph_Generator_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Glyph_Generator_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( 'opentype', plugin_dir_url( __FILE__ ) . 'js/opentype.js', array( 'jquery' ), $this->version, false );
        wp_enqueue_script( 'drascript', plugin_dir_url( __FILE__ ) . 'js/main.js', array( 'jquery' ), $this->version, true );

	}

}
