<?php
/**
* This class is loaded on the front-end since its main job is
* to display the WhatsApp box.
*/
class ACMFCF_Display {
	private $fields = array();
    private $names = array();
	public function __construct () {
		add_action('wpcf7_init', array($this, 'MFCF_cf7_autocomplete_add_tag_generator'));
		add_action( 'admin_init', array($this, 'MFCF_add_products_tag_generator_menu'));
		add_action( 'wpcf7_validate_googlemapfield', array($this, 'MFCF_products_validation_filter'), 10, 2 );
		add_action( 'wpcf7_validate_googlemapfield*', array($this, 'MFCF_products_validation_filter'), 10, 2 );
		// Support special mail-tags like [field-postalcode] or [field-postcode]
		add_filter( 'wpcf7_special_mail_tags', array( $this, 'mfcf_special_mail_tags' ), 10, 3 );
	}
	
	public function MFCF_cf7_autocomplete_add_tag_generator()
	{
		
		wpcf7_add_form_tag( array( 'googlemapfield', 'googlemapfield*' ),array($this, 'MFCF_wpcf7_cfpl_products_shortcode_handler'),true);
		
		
		
	}
	public function MFCF_wpcf7_cfpl_products_shortcode_handler( $tag )
	{
		
		if (empty($tag->name)) 
		{
			return '';
		}
		
		$validation_error = wpcf7_get_validation_error( $tag->name );
		$class = wpcf7_form_controls_class( $tag->type, 'googlemapfield' );
		
		/* $class = wpcf7_form_controls_class( $tag->type ); */

		if ( $validation_error ) 
		{
			$class .= ' wpcf7-not-valid';
		}
		
		$atts = array();
		$atts['size']		= $tag->get_size_option( '40' );
		$atts['maxlength']	= $tag->get_maxlength_option();
		$atts['class']		= $tag->get_class_option( $class );
		$atts['id']			= $tag->get_id_option();
		$atts['tabindex']	= $tag->get_option( 'tabindex', 'int', true );

		if ( $tag->has_option( 'readonly' ) ) 
		{
			$atts['readonly'] = 'readonly';
		}

		if ( $tag->is_required() ) 
		{
			$atts['aria-required'] = 'true';
		}
		$atts['aria-invalid'] = $validation_error ? 'true' : 'false';
		
		
		
		$atts['placeholder'] = get_option('mfcf_tr_enter_loc')!=''?get_option('mfcf_tr_enter_loc'):'Enter a location';		
		$atts['type']	= 'text';
		$atts['name']	= $tag->name;
		$atts = wpcf7_format_atts($atts);
        $this->fields[$tag->name]   = $tag->values;
        $this->names[]  = $tag->name;   
        $mfcf_address_option = get_option('mfcf_address_option',array());
        if(empty($mfcf_address_option)){
        	$mfcf_address_option = array();
        }
        ob_start();
        ?>
      
        <div class="wpcf7-form-control-wrap-main <?php echo esc_attr( sanitize_html_class( $tag->name ) ); ?>">
			<span class="wpcf7-form-control-wrap" data-name="<?php echo esc_attr( $tag->name ); ?>">
    <div id="<?php echo esc_attr( $tag->name ); ?>_autocomplete_wrapper"></div>
    <input 
        <?php echo wp_kses_post( $atts ); ?>
        style="position:absolute;opacity:0;pointer-events:none;height:0;width:0;border:0;padding:0;"
        autocomplete="off"
    />
    <?php echo wp_kses_post( $validation_error ); ?>
</span>

			<?php if ( in_array( 'street_number', $mfcf_address_option, true ) ) : ?>
				<div class="full-field">
					<label>
						<?php
						echo esc_html(
							get_option( 'mfcf_tr_apartment' )
								? get_option( 'mfcf_tr_apartment' )
								: 'Apartment, unit, suite, or floor #'
						);
						?>
					</label>
					<input 
						id="<?php echo esc_attr( $tag->name . '_address2' ); ?>" 
						name="<?php echo esc_attr( $tag->name . '_address2' ); ?>" 
					/>
				</div>
			<?php endif; ?>

			<?php if ( in_array( 'locality', $mfcf_address_option, true ) ) : ?>
				<div class="full-field">
					<label>
						<?php
						echo esc_html(
							get_option( 'mfcf_tr_city' )
								? get_option( 'mfcf_tr_city' )
								: 'City'
						);
						?>
					</label>
					<input 
						id="<?php echo esc_attr( $tag->name . '_locality' ); ?>" 
						name="<?php echo esc_attr( $tag->name . '_locality' ); ?>" 
					/>
				</div>
			<?php endif; ?>

			<?php if ( in_array( 'administrative_area_level_1', $mfcf_address_option, true ) ) : ?>
				<div class="full-field">
					<label class="form-label">
						<?php
						echo esc_html(
							get_option( 'mfcf_tr_state' )
								? get_option( 'mfcf_tr_state' )
								: 'State/Province'
						);
						?>
					</label>
					<input 
						id="<?php echo esc_attr( $tag->name . '_state' ); ?>" 
						name="<?php echo esc_attr( $tag->name . '_state' ); ?>" 
					/>
				</div>
			<?php endif; ?>

			<?php if ( in_array( 'postcode', $mfcf_address_option, true ) ) : ?>
				<div class="full-field">
					<label>
						<?php
						echo esc_html(
							get_option( 'mfcf_tr_postalcode' )
								? get_option( 'mfcf_tr_postalcode' )
								: 'Postal code'
						);
						?>
					</label>
					<input 
						id="<?php echo esc_attr( $tag->name . '_postcode' ); ?>" 
						name="<?php echo esc_attr( $tag->name . '_postcode' ); ?>" 
					/>
				</div>
			<?php endif; ?>

			<?php if ( in_array( 'country', $mfcf_address_option, true ) ) : ?>
				<div class="full-field">
					<label>
						<?php
						echo esc_html(
							get_option( 'mfcf_tr_country' )
								? get_option( 'mfcf_tr_country' )
								: 'Country/Region'
						);
						?>
					</label>
					<input 
						id="<?php echo esc_attr( $tag->name . '_country' ); ?>" 
						name="<?php echo esc_attr( $tag->name . '_country' ); ?>" 
					/>
				</div>
			<?php endif; ?>
			<div class="full-field">
					<div 
						id="<?php echo esc_attr( $tag->name . 'map' ); ?>" 
						class="mfcf_map">
					</div>
				</div>
		</div>

        <?php
        $html = ob_get_clean();
		return $html;
	}
	public function MFCF_add_products_tag_generator_menu()
	{
		$tag_generator = WPCF7_TagGenerator::get_instance();
		$tag_generator->add( 'googlemapfield', __( 'Google Map Field', 'map-field-for-contact-form-7' ),array($this, 'MFCF_wpcf7_tag_products_generator_menu') ,array('version'=>2));
	}
	function MFCF_wpcf7_tag_products_generator_menu( $contact_form, $args = '' ) {
		$args = wp_parse_args( $args, array() );
		$type = 'googlemapfield';
	 	$mfcf_cf7_geo_api_key = get_option('mfcf_cf7_geo_api_key','');
		?>        
		<header class="description-box">
			<h3>googlemapfield form tag generator</h3>
			<p>
			<?php
			if($mfcf_cf7_geo_api_key==''){
			?>
			<?php
			$url = admin_url( 'admin.php?page=map-field-for-contact-form-7' );
			?>

			<a 
				href="<?php echo esc_url( $url ); ?>" 
				target="_blank" 
				rel="noopener noreferrer"
				class="mfcf-api-link"
			>
				<?php esc_html_e( 'Setup Google Places API Key', 'map-field-for-contact-form-7' ); ?>
			</a>

			<?php
			}
			?>
			</p>
		</header> 
		<div class="control-box">
			<fieldset>
				<legend><?php echo esc_html( __( 'Field type', 'map-field-for-contact-form-7' ) ); ?></legend>
				<input type="hidden" data-tag-part="basetype" value="googlemapfield" >
				<label>
				<input type="checkbox" data-tag-part="type-suffix" value="*">This is a required field.
				</label>
			</fieldset>
			<fieldset>
				<legend>Name</legend>
				<input type="text" data-tag-part="name" pattern="[A-Za-z][A-Za-z0-9_\-]*">
			</fieldset>
			<fieldset>
				<legend>Id</legend>
				<input type="text" data-tag-part="option" data-tag-option="id:" pattern="[A-Za-z][A-ZaZ0-9_\-]*">
			</fieldset>
			<fieldset>
				<legend>Class</legend>
				<input type="text" data-tag-part="option" data-tag-option="class:" pattern="[A-Za-z0-9_\-\s]*" >
			</fieldset>
		</div>
		<div class="insert-box">
			<div class="flex-container">
				<input type="text" class="code" readonly="readonly" onfocus="this.select();" data-tag-part="tag">
				<div class="submitbox">
					<input type="button" class="button button-primary insert-tag" value="Insert Tag" />
				</div>
	    	</div/>
			<p class="mail-tag-tip">
				<label for="tag-generator-panel-googlemapfield-mailtag">
					To use the value input through this field in a mail field, you need to insert the corresponding mail-tag (<strong><span class="mail-tag"></span></strong>) into the field on the Mail tab.	</label>
			</p>

		</div>
		<?php
	}
	public function MFCF_products_validation_filter($result, $tag)
	{
	    $tag = new WPCF7_FormTag($tag);
	    $name = $tag->name;
	    $value = isset($_POST[$name]) ? sanitize_text_field($_POST[$name]) : '';

	    if ($tag->is_required() && empty($value)) {
	        $result->invalidate($tag, 'This field is required.');
	    }

	    return $result;
	}
	
	/**
	 * Handle special mail-tags for address components retrieval.
	 * Supported mail-tags (both hyphen and underscore separators):
	 *   [field-address2] or [field_address2]    -> {field}_address2
	 *   [field-locality] or [field_locality]    -> {field}_locality
	 *   [field-state] or [field_state]          -> {field}_state
	 *   [field-postcode] or [field_postcode]    -> {field}_postcode
	 *   [field-country] or [field_country]      -> {field}_country
	 */
	public function mfcf_special_mail_tags( $output, $name, $html = false ) {
		if ( preg_match( '/^(.+)[-_](address2|locality|state|postcode|country)$/', $name, $m ) ) {
			$base = $m[1];
			$component = $m[2];
			$field = $base . '_' . $component; // inputs are named like {tagname}_postcode
			if ( isset( $_POST[ $field ] ) ) {
				return sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
			return '';
		}

		return $output;
	}
}