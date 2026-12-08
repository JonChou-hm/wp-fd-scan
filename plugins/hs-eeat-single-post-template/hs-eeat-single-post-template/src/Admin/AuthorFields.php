<?php
/**
 * Author profile fields (Users → Profile): job title, credentials, expertise
 * and profile links. Used in the byline, the author box and the schema.
 *
 * The bio is WordPress's own "Biographical Info" field, and the avatar comes
 * from Gravatar or an avatar plugin, as everywhere else in WordPress.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate\Admin;

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Profile fields.
 */
class AuthorFields extends Api {

	/**
	 * Nonce action and field name.
	 */
	const NONCE = 'eeat_pt_author_fields';

	/**
	 * Register the fields on the profile screens.
	 */
	public function __construct() {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	/**
	 * Output the fields.
	 *
	 * @param \WP_User $user User being edited.
	 * @return void
	 */
	public function render( $user ) {
		if ( ! user_can( $user, 'edit_posts' ) ) {
			return;
		}
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<h2><?php esc_html_e( 'Author expertise (E-E-A-T)', 'hs-eeat-single-post-template' ); ?></h2>
		<p><?php esc_html_e( 'Shown in the byline and the author box of your posts, and in the schema search engines read. Your bio is the Biographical Info field above.', 'hs-eeat-single-post-template' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="eeat-pt-job-title"><?php esc_html_e( 'Job title', 'hs-eeat-single-post-template' ); ?></label></th>
				<td>
					<input type="text" id="eeat-pt-job-title" name="eeat_pt_job_title" class="regular-text" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, Data::USER_JOB_TITLE, true ) ); ?>" placeholder="<?php esc_attr_e( 'Founder and WordPress developer', 'hs-eeat-single-post-template' ); ?>">
				</td>
			</tr>
			<tr>
				<th><label for="eeat-pt-credentials"><?php esc_html_e( 'Credentials', 'hs-eeat-single-post-template' ); ?></label></th>
				<td>
					<input type="text" id="eeat-pt-credentials" name="eeat_pt_credentials" class="large-text" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, Data::USER_CREDENTIALS, true ) ); ?>">
					<p class="description"><?php esc_html_e( 'One line on what qualifies you, e.g. "WordPress core contributor, 10 years building sites".', 'hs-eeat-single-post-template' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="eeat-pt-expertise"><?php esc_html_e( 'Expertise', 'hs-eeat-single-post-template' ); ?></label></th>
				<td>
					<input type="text" id="eeat-pt-expertise" name="eeat_pt_expertise" class="large-text" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, Data::USER_EXPERTISE, true ) ); ?>">
					<p class="description"><?php esc_html_e( 'Topics you know well, separated by commas.', 'hs-eeat-single-post-template' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="eeat-pt-profiles"><?php esc_html_e( 'Profile links', 'hs-eeat-single-post-template' ); ?></label></th>
				<td>
					<textarea id="eeat-pt-profiles" name="eeat_pt_profiles" rows="4" class="large-text code"><?php echo esc_textarea( (string) get_user_meta( $user->ID, Data::USER_PROFILES, true ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One link per line: LinkedIn, GitHub, WordPress.org, X and so on.', 'hs-eeat-single-post-template' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the fields.
	 *
	 * @param int $user_id User being saved.
	 * @return void
	 */
	public function save( $user_id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$text_fields = array(
			'eeat_pt_job_title'   => Data::USER_JOB_TITLE,
			'eeat_pt_credentials' => Data::USER_CREDENTIALS,
			'eeat_pt_expertise'   => Data::USER_EXPERTISE,
		);
		foreach ( $text_fields as $field => $meta_key ) {
			$value = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			update_user_meta( $user_id, $meta_key, wp_slash( $value ) );
		}

		$profiles = isset( $_POST['eeat_pt_profiles'] ) ? sanitize_textarea_field( wp_unslash( $_POST['eeat_pt_profiles'] ) ) : '';
		update_user_meta( $user_id, Data::USER_PROFILES, wp_slash( implode( "\n", Data::urls( $profiles ) ) ) );
	}
}
