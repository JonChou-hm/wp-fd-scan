<?php
/**
 * Front-end add / edit form.
 *
 * Override by copying to yourtheme/ppclassifieds/submit-form.php. Keep the field
 * names: PPClassifieds_Submit::handle() reads them.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, action:string} $args
 */

defined( 'ABSPATH' ) || exit;

$ppclassifieds_id      = (int) $args['post_id'];
$ppclassifieds_post    = $ppclassifieds_id ? get_post( $ppclassifieds_id ) : null;
$ppclassifieds_profile = PPClassifieds_Profiles::current();
$ppclassifieds_one     = mb_strtolower( (string) $ppclassifieds_profile['singular'] );
$ppclassifieds_uid     = wp_unique_id( 'ppd-sub-' );
$ppclassifieds_meta    = static function ( $key ) use ( $ppclassifieds_id ) {
	return $ppclassifieds_id ? (string) get_post_meta( $ppclassifieds_id, $key, true ) : '';
};
$ppclassifieds_term    = static function ( $tax ) use ( $ppclassifieds_id ) {
	$t = $ppclassifieds_id ? get_the_terms( $ppclassifieds_id, $tax ) : false;
	if ( ! $ppclassifieds_id && PPClassifieds_Post_Types::TAX_LOCATION === $tax ) {
		return PPClassifieds_Wizard::home_place(); // New listings start in the town picked in setup.
	}
	return is_array( $t ) && $t ? (int) $t[0]->term_id : 0;
};
$ppclassifieds_images  = $ppclassifieds_id ? PPClassifieds_Listing::image_ids( $ppclassifieds_id ) : array();
$ppclassifieds_terms   = PPClassifieds_Settings::get()['terms_page'];
?>
<div class="ppd ppd-submit">
	<?php if ( $ppclassifieds_post ) : ?>
		<p class="ppd-submit__status">
			<?php
			$ppclassifieds_status = get_post_status_object( (string) $ppclassifieds_post->post_status );
			/* translators: %s: status, e.g. Pending */
			echo esc_html( sprintf( __( 'Status: %s', 'premiumpress-classifieds' ), $ppclassifieds_status ? $ppclassifieds_status->label : $ppclassifieds_post->post_status ) );
			if ( 'publish' === $ppclassifieds_post->post_status ) {
				echo ' &middot; <a href="' . esc_url( (string) get_permalink( $ppclassifieds_post ) ) . '">' . esc_html__( 'View', 'premiumpress-classifieds' ) . '</a>';
			}
			?>
		</p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ppd-form">
		<input type="hidden" name="action" value="<?php echo esc_attr( $args['action'] ); ?>">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $ppclassifieds_id ); ?>">
		<?php wp_nonce_field( $args['action'], '_ppd_nonce' ); ?>
		<?php echo PPClassifieds_Antispam::fields( $args['action'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>

		<fieldset class="ppd-form__group">
			<legend><?php esc_html_e( 'About', 'premiumpress-classifieds' ); ?></legend>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-title"><?php esc_html_e( 'Title', 'premiumpress-classifieds' ); ?> <span class="ppd-req" aria-hidden="true">*</span></label>
				<input type="text" id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-title" name="ppd_title" required maxlength="200" value="<?php echo esc_attr( $ppclassifieds_post ? $ppclassifieds_post->post_title : '' ); ?>">
			</p>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-desc"><?php esc_html_e( 'Description', 'premiumpress-classifieds' ); ?></label>
				<textarea id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-desc" name="ppd_description" rows="7"><?php echo esc_textarea( $ppclassifieds_post ? wp_strip_all_tags( (string) $ppclassifieds_post->post_content ) : '' ); ?></textarea>
			</p>
			<div class="ppd-form__row">
				<?php
				foreach ( array(
					'ppd_cat' => array( PPClassifieds_Post_Types::TAX_CATEGORY, __( 'Category', 'premiumpress-classifieds' ) ),
					'ppd_loc' => array( PPClassifieds_Post_Types::TAX_LOCATION, __( 'Location', 'premiumpress-classifieds' ) ),
				) as $ppclassifieds_name => $ppclassifieds_tax ) :
					if ( 'ppd_loc' === $ppclassifieds_name && ! PPClassifieds_Profiles::has_section( 'location' ) ) {
						continue;
					}
					$ppclassifieds_list = get_terms(
						array(
							'taxonomy'   => $ppclassifieds_tax[0],
							'hide_empty' => false,
						)
					);
					if ( ! is_array( $ppclassifieds_list ) || ! $ppclassifieds_list ) {
						continue;
					}
					?>
					<p class="ppd-form__field">
						<label for="<?php echo esc_attr( $ppclassifieds_uid . '-' . $ppclassifieds_name ); ?>"><?php echo esc_html( $ppclassifieds_tax[1] ); ?></label>
						<select id="<?php echo esc_attr( $ppclassifieds_uid . '-' . $ppclassifieds_name ); ?>" name="<?php echo esc_attr( $ppclassifieds_name ); ?>">
							<option value=""><?php esc_html_e( '— Choose —', 'premiumpress-classifieds' ); ?></option>
							<?php foreach ( $ppclassifieds_list as $ppclassifieds_t ) : ?>
								<option value="<?php echo esc_attr( (string) $ppclassifieds_t->term_id ); ?>" <?php selected( $ppclassifieds_t->term_id, $ppclassifieds_term( $ppclassifieds_tax[0] ) ); ?>><?php echo esc_html( $ppclassifieds_t->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<?php if ( PPClassifieds_Profiles::fields() ) : ?>
			<fieldset class="ppd-form__group">
				<legend><?php esc_html_e( 'Details', 'premiumpress-classifieds' ); ?></legend>
				<div class="ppd-form__row">
					<?php
					foreach ( PPClassifieds_Profiles::fields() as $ppclassifieds_key => $ppclassifieds_field ) :
						$ppclassifieds_value = $ppclassifieds_id ? PPClassifieds_Profiles::get_field( (int) $ppclassifieds_id, $ppclassifieds_key, $ppclassifieds_field ) : '';
						$ppclassifieds_fid   = $ppclassifieds_uid . '-f-' . $ppclassifieds_key;
						$ppclassifieds_type  = (string) ( $ppclassifieds_field['type'] ?? 'text' );
						$ppclassifieds_label = (string) $ppclassifieds_field['label'] . ( ! empty( $ppclassifieds_field['money'] ) ? ' (' . PPClassifieds_Profiles::currency_symbol() . ')' : '' );
						$ppclassifieds_req   = ! empty( $ppclassifieds_field['required'] );
						?>
						<?php if ( 'title' === $ppclassifieds_type ) : ?>
							<h3 class="ppd-form__caption ppd-form__field--wide"><?php echo esc_html( $ppclassifieds_label ); ?></h3>
						<?php elseif ( 'radio' === $ppclassifieds_type ) : ?>
							<fieldset class="ppd-form__field ppd-form__field--wide">
								<legend><?php echo esc_html( $ppclassifieds_label ); ?><?php echo $ppclassifieds_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></legend>
								<div class="ppd-form__checks">
									<?php foreach ( (array) $ppclassifieds_field['options'] as $ppclassifieds_opt ) : ?>
										<label><input type="radio" name="ppd_f[<?php echo esc_attr( $ppclassifieds_key ); ?>]" value="<?php echo esc_attr( $ppclassifieds_opt ); ?>" <?php checked( $ppclassifieds_opt, $ppclassifieds_value ); ?><?php echo $ppclassifieds_req ? ' required' : ''; ?>> <?php echo esc_html( $ppclassifieds_opt ); ?></label>
									<?php endforeach; ?>
								</div>
							</fieldset>
						<?php elseif ( 'textarea' === $ppclassifieds_type ) : ?>
							<p class="ppd-form__field ppd-form__field--wide">
								<label for="<?php echo esc_attr( $ppclassifieds_fid ); ?>"><?php echo esc_html( $ppclassifieds_label ); ?><?php echo $ppclassifieds_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></label>
								<textarea id="<?php echo esc_attr( $ppclassifieds_fid ); ?>" name="ppd_f[<?php echo esc_attr( $ppclassifieds_key ); ?>]" rows="4"<?php echo $ppclassifieds_req ? ' required' : ''; ?>><?php echo esc_textarea( $ppclassifieds_value ); ?></textarea>
								<?php if ( ! empty( $ppclassifieds_field['help'] ) ) : ?>
									<span class="ppd-form__help"><?php echo esc_html( (string) $ppclassifieds_field['help'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php elseif ( 'checkbox' === $ppclassifieds_type ) : ?>
							<fieldset class="ppd-form__field ppd-form__field--wide">
								<legend><?php echo esc_html( $ppclassifieds_label ); ?><?php echo $ppclassifieds_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></legend>
								<div class="ppd-form__checks">
									<?php foreach ( PPClassifieds_Profiles::options( $ppclassifieds_field ) as $ppclassifieds_opt => $ppclassifieds_opt_label ) : ?>
										<label><input type="checkbox" name="ppd_f[<?php echo esc_attr( $ppclassifieds_key ); ?>][]" value="<?php echo esc_attr( (string) $ppclassifieds_opt ); ?>" <?php checked( in_array( (string) $ppclassifieds_opt, array_map( 'trim', explode( ',', $ppclassifieds_value ) ), true ) ); ?>> <?php echo esc_html( $ppclassifieds_opt_label ); ?></label>
									<?php endforeach; ?>
								</div>
							</fieldset>
						<?php elseif ( 'select' === $ppclassifieds_type ) : ?>
							<p class="ppd-form__field">
								<label for="<?php echo esc_attr( $ppclassifieds_fid ); ?>"><?php echo esc_html( $ppclassifieds_label ); ?><?php echo $ppclassifieds_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></label>
								<select id="<?php echo esc_attr( $ppclassifieds_fid ); ?>" name="ppd_f[<?php echo esc_attr( $ppclassifieds_key ); ?>]"<?php echo $ppclassifieds_req ? ' required' : ''; ?>>
									<option value=""><?php esc_html_e( '— Choose —', 'premiumpress-classifieds' ); ?></option>
									<?php foreach ( PPClassifieds_Profiles::options( $ppclassifieds_field ) as $ppclassifieds_opt => $ppclassifieds_opt_label ) : ?>
										<option value="<?php echo esc_attr( (string) $ppclassifieds_opt ); ?>" <?php selected( (string) $ppclassifieds_opt, $ppclassifieds_value ); ?>><?php echo esc_html( $ppclassifieds_opt_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						<?php else : ?>
							<p class="ppd-form__field">
								<label for="<?php echo esc_attr( $ppclassifieds_fid ); ?>"><?php echo esc_html( $ppclassifieds_label ); ?><?php echo $ppclassifieds_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></label>
								<input type="<?php echo esc_attr( in_array( $ppclassifieds_type, array( 'number', 'url', 'date' ), true ) ? $ppclassifieds_type : 'text' ); ?>" id="<?php echo esc_attr( $ppclassifieds_fid ); ?>" name="ppd_f[<?php echo esc_attr( $ppclassifieds_key ); ?>]" value="<?php echo esc_attr( $ppclassifieds_value ); ?>"<?php echo 'number' === $ppclassifieds_type ? ' min="0" step="any"' : ''; ?><?php echo $ppclassifieds_req ? ' required' : ''; ?>>
								<?php if ( ! empty( $ppclassifieds_field['help'] ) ) : ?>
									<span class="ppd-form__help"><?php echo esc_html( (string) $ppclassifieds_field['help'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</fieldset>
		<?php endif; ?>

		<?php
		$ppclassifieds_groups = array();
		if ( PPClassifieds_Profiles::has_section( 'contact' ) ) {
			$ppclassifieds_groups[ __( 'Contact', 'premiumpress-classifieds' ) ] = PPClassifieds_Meta::contact_fields();
		}
		if ( PPClassifieds_Profiles::has_section( 'location' ) ) {
			$ppclassifieds_groups[ __( 'Address', 'premiumpress-classifieds' ) ] = PPClassifieds_Meta::location_fields();
		}
		foreach ( $ppclassifieds_groups as $ppclassifieds_legend => $ppclassifieds_fields ) :
			?>
			<fieldset class="ppd-form__group">
				<legend><?php echo esc_html( $ppclassifieds_legend ); ?></legend>
				<div class="ppd-form__row">
					<?php foreach ( $ppclassifieds_fields as $ppclassifieds_key => $ppclassifieds_def ) : ?>
						<p class="ppd-form__field">
							<label for="<?php echo esc_attr( $ppclassifieds_uid . '-' . $ppclassifieds_key ); ?>"><?php echo esc_html( $ppclassifieds_def[0] ); ?></label>
							<input type="<?php echo esc_attr( $ppclassifieds_def[1] ); ?>" id="<?php echo esc_attr( $ppclassifieds_uid . '-' . $ppclassifieds_key ); ?>" name="ppd[<?php echo esc_attr( $ppclassifieds_key ); ?>]" value="<?php echo esc_attr( $ppclassifieds_meta( $ppclassifieds_key ) ); ?>" placeholder="<?php echo esc_attr( $ppclassifieds_def[2] ); ?>">
						</p>
					<?php endforeach; ?>
				</div>
				<?php if ( PPClassifieds_Meta::location_fields() === $ppclassifieds_fields ) : ?>
					<?php echo PPClassifieds_Submit::pin_picker( $ppclassifieds_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pin_picker(). ?>
				<?php endif; ?>
			</fieldset>
		<?php endforeach; ?>

		<?php if ( PPClassifieds_Profiles::has_section( 'hours' ) ) : ?>
			<fieldset class="ppd-form__group">
				<legend><?php esc_html_e( 'Opening hours', 'premiumpress-classifieds' ); ?></legend>
				<table class="ppd-form__hours">
					<tbody>
						<?php
						$ppclassifieds_hours = $ppclassifieds_id ? PPClassifieds_Meta::hours( $ppclassifieds_id ) : array();
						foreach ( PPClassifieds_Meta::days() as $ppclassifieds_day => $ppclassifieds_label ) :
							$ppclassifieds_d = $ppclassifieds_hours[ $ppclassifieds_day ] ?? array();
							$ppclassifieds_r = $ppclassifieds_d['ranges'][0] ?? array(
								'from' => '',
								'to'   => '',
							);
							?>
							<tr>
								<th scope="row"><?php echo esc_html( $ppclassifieds_label ); ?></th>
								<td><label><input type="checkbox" name="ppd_hours[<?php echo esc_attr( $ppclassifieds_day ); ?>][open]" value="1" <?php checked( ! empty( $ppclassifieds_d['open'] ) ); ?>> <?php esc_html_e( 'Open', 'premiumpress-classifieds' ); ?></label></td>
								<td>
									<?php /* translators: %s: day of the week */ ?>
									<input type="time" name="ppd_hours[<?php echo esc_attr( $ppclassifieds_day ); ?>][from]" value="<?php echo esc_attr( $ppclassifieds_r['from'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s opening time', 'premiumpress-classifieds' ), $ppclassifieds_label ) ); ?>">
									&ndash;
									<?php /* translators: %s: day of the week */ ?>
									<input type="time" name="ppd_hours[<?php echo esc_attr( $ppclassifieds_day ); ?>][to]" value="<?php echo esc_attr( $ppclassifieds_r['to'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s closing time', 'premiumpress-classifieds' ), $ppclassifieds_label ) ); ?>">
								</td>
								<td><label><input type="checkbox" name="ppd_hours[<?php echo esc_attr( $ppclassifieds_day ); ?>][h24]" value="1" <?php checked( ! empty( $ppclassifieds_d['h24'] ) ); ?>> <?php esc_html_e( '24 hours', 'premiumpress-classifieds' ); ?></label></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</fieldset>
		<?php endif; ?>

		<fieldset class="ppd-form__group">
			<legend><?php esc_html_e( 'Photos', 'premiumpress-classifieds' ); ?></legend>
			<?php if ( $ppclassifieds_images ) : ?>
				<div class="ppd-form__thumbs">
					<?php foreach ( $ppclassifieds_images as $ppclassifieds_img ) : ?>
						<?php echo wp_get_attachment_image( $ppclassifieds_img, 'thumbnail' ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php $ppclassifieds_room = PPClassifieds_Submit::MAX_IMAGES - count( $ppclassifieds_images ); ?>
			<?php if ( $ppclassifieds_room > 0 ) : ?>
				<p class="ppd-form__field">
					<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-images"><?php esc_html_e( 'Add photos', 'premiumpress-classifieds' ); ?></label>
					<input type="file" id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-images" name="ppd_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
					<?php /* translators: %d: how many more photos can be added */ ?>
					<span class="ppd-form__help"><?php echo esc_html( sprintf( _n( 'You can add %d more photo. JPG, PNG, WebP or GIF, up to 5 MB each. The first becomes the main photo.', 'You can add %d more photos. JPG, PNG, WebP or GIF, up to 5 MB each. The first becomes the main photo.', $ppclassifieds_room, 'premiumpress-classifieds' ), $ppclassifieds_room ) ); ?></span>
				</p>
			<?php else : ?>
				<p class="ppd-form__help"><?php esc_html_e( 'You\'ve reached the photo limit.', 'premiumpress-classifieds' ); ?></p>
			<?php endif; ?>
		</fieldset>

		<?php if ( ! $ppclassifieds_id && $ppclassifieds_terms && 'publish' === get_post_status( $ppclassifieds_terms ) ) : ?>
			<p class="ppd-form__terms">
				<label>
					<input type="checkbox" name="ppd_terms" value="1" required>
					<?php
					printf(
						/* translators: %s: link to the terms page */
						esc_html__( 'I agree to the %s', 'premiumpress-classifieds' ),
						'<a href="' . esc_url( (string) get_permalink( $ppclassifieds_terms ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $ppclassifieds_terms ) ) . '</a>'
					);
					?>
				</label>
			</p>
		<?php endif; ?>

		<p class="ppd-form__actions">
			<button type="submit" class="ppd-button wp-element-button">
				<?php
				if ( $ppclassifieds_id ) {
					esc_html_e( 'Save changes', 'premiumpress-classifieds' );
				} else {
					/* translators: %s: item name, e.g. listing */
					echo esc_html( sprintf( __( 'Submit %s', 'premiumpress-classifieds' ), $ppclassifieds_one ) );
				}
				?>
			</button>
			<?php if ( '' !== PPClassifieds_Pages::url( 'account' ) ) : ?>
				<?php /* translators: %s: plural item name */ ?>
				<a href="<?php echo esc_url( PPClassifieds_Pages::url( 'account' ) ); ?>"><?php echo esc_html( sprintf( __( 'Back to my %s', 'premiumpress-classifieds' ), mb_strtolower( (string) $ppclassifieds_profile['plural'] ) ) ); ?></a>
			<?php endif; ?>
		</p>
	</form>
</div>
