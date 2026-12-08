<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>

<div class="academy-review-form">
	<div class="academy-review-form__add-review">
		<button class="academy-btn academy-btn--bg-purple academy-btn-add-review"><?php esc_html_e( 'Add Review', 'academy' ); ?></button>
	</div>
	<?php
	$academy_comment_form = array(
		/* translators: %s is product title */
		'title_reply'         => '',
		/* translators: %s is product title */
		'title_reply_to'      => esc_html__( 'Leave a Reply to %s', 'academy' ),
		'title_reply_before'  => '<span id="reply-title" class="academy-review-reply-title">',
		'title_reply_after'   => '</span>',
		'comment_notes_after' => '',
		'label_submit'        => esc_html__( 'Submit', 'academy' ),
		'class_submit'        => 'academy-btn academy-btn--bg-purple',
		'logged_in_as'        => '',
		'comment_field'       => '',
	);

	$academy_name_email_required = true;
	$academy_fields              = array(
		'author' => array(
			'label'    => __( 'Name', 'academy' ),
			'type'     => 'text',
			'value'    => '',
			'required' => $academy_name_email_required,
		),
		'email'  => array(
			'label'    => __( 'Email', 'academy' ),
			'type'     => 'email',
			'value'    => '',
			'required' => $academy_name_email_required,
		),
	);

	$academy_comment_form['fields'] = array();

	foreach ( $academy_fields as $academy_key => $academy_field ) {
		$academy_field_html  = '<p class="academy-review-form-' . esc_attr( $academy_key ) . '">';
		$academy_field_html .= '<label for="' . esc_attr( $academy_key ) . '">' . esc_html( $academy_field['label'] );

		if ( $academy_field['required'] ) {
			$academy_field_html .= '&nbsp;<span class="required">*</span>';
		}

		$academy_field_html .= '</label><input id="' . esc_attr( $academy_key ) . '" name="' . esc_attr( $academy_key ) . '" type="' . esc_attr( $academy_field['type'] ) . '" value="' . esc_attr( $academy_field['value'] ) . '" size="30" ' . ( $academy_field['required'] ? 'required' : '' ) . ' /></p>';

		$academy_comment_form['fields'][ $academy_key ] = $academy_field_html;
	}

	$academy_login_page_url = wp_login_url( get_permalink() );
	if ( $academy_login_page_url ) {
		/* translators: %s opening and closing link tags respectively */
		$academy_comment_form['must_log_in'] = '<p class="must-log-in">' . sprintf( esc_html__( 'You must be {{%1$s}}logged in{{%2$s}} to post a review.', 'academy' ), '<a href="' . esc_url( $academy_login_page_url ) . '">', '</a>' ) . '</p>';
	}

	$academy_comment_form['comment_field'] = '<div class="academy-review-form-rating"><select name="academy_rating" id="academy_rating" required>
		<option value="">' . esc_html__( 'Rate&hellip;', 'academy' ) . '</option>
		<option value="5">' . esc_html__( 'Perfect', 'academy' ) . '</option>
		<option value="4">' . esc_html__( 'Good', 'academy' ) . '</option>
		<option value="3">' . esc_html__( 'Average', 'academy' ) . '</option>
		<option value="2">' . esc_html__( 'Not that bad', 'academy' ) . '</option>
		<option value="1">' . esc_html__( 'Very poor', 'academy' ) . '</option>
	</select></div>';

	$academy_comment_form['comment_field'] .= '<p class="academy-review-form-review"><textarea id="academy_comment" name="comment" cols="45" rows="8" placeholder="' . esc_attr__( 'Enter your feedback', 'academy' ) . '" required></textarea></p>';
	comment_form( apply_filters( 'academy/templates/course_review_comment_form_args', $academy_comment_form ) );
	?>
</div>
