<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// `attachment_ids` lists every file on the lesson (several with the
// Multimedia Attachment add-on); older overrides only pass `attachment_id`.
$attachment_ids = ! empty( $attachment_ids ) && is_array( $attachment_ids ) ? $attachment_ids : ( ! empty( $attachment_id ) ? [ $attachment_id ] : [] );
$is_multiple    = count( $attachment_ids ) > 1;

if ( empty( $attachment_ids ) ) {
	return;
}

?>

<div class="academy-lessons-content__attachment<?php echo $is_multiple ? ' academy-lessons-content__attachment--multiple' : ''; ?>">
	<?php
	foreach ( $attachment_ids as $file_id ) :
		$attachment_url = wp_get_attachment_url( $file_id );
		if ( ! $attachment_url ) {
			continue;
		}
		// One file keeps the plain "Attachment" button; several are told
		// apart by their file names.
		$label = $is_multiple ? wp_basename( (string) get_attached_file( $file_id ) ) : __( 'Attachment', 'academy' );
		?>
		<a href="<?php echo esc_url( $attachment_url ); ?>" class="academy-btn academy-btn--md academy-btn--preset-purple" type="link" rel="noreferrer" target="_blank" title="<?php echo esc_attr( $label ); ?>">
			<span class="academy-icon academy-icon--eye"></span>
			<span class="academy-btn--label"><?php echo esc_html( $label ); ?></span>
		</a>
	<?php endforeach; ?>
</div>
