<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<?php
	echo '<div class="academy-blanks">' . wp_kses( $processQuestion, \AcademyQuizzes\Helper::fill_in_the_blanks_allowed_html() ) . '</div>';

