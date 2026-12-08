<?php
/**
 * The "E-E-A-T details" box on the post screen.
 *
 * Plain fields a writer can fill in a minute: a quick answer, a disclosure,
 * question and answer pairs for the FAQ, the sources, and who reviewed the
 * post. Works in the block editor and the classic editor.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate\Admin;

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Post meta box.
 */
class PostFields extends Api {

	/**
	 * Nonce action and field name.
	 */
	const NONCE = 'eeat_pt_post_fields';

	/**
	 * Most FAQ rows saved for one post.
	 */
	const MAX_FAQ = 30;

	/**
	 * Register the box and its save handler.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Add the box to every post type that gets the layout.
	 *
	 * @return void
	 */
	public function add_box() {
		foreach ( Data::post_types() as $post_type ) {
			add_meta_box(
				'eeat-pt-details',
				__( 'E-E-A-T details', 'hs-eeat-single-post-template' ),
				array( $this, 'render' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Output the box.
	 *
	 * @param \WP_Post $post Post being edited.
	 * @return void
	 */
	public function render( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );

		$answer     = (string) get_post_meta( $post->ID, Data::META_ANSWER, true );
		$disclosure = (string) get_post_meta( $post->ID, Data::META_DISCLOSURE, true );
		$sources    = (string) get_post_meta( $post->ID, Data::META_SOURCES, true );
		$reviewer   = (int) get_post_meta( $post->ID, Data::META_REVIEWER, true );
		$disabled   = (bool) get_post_meta( $post->ID, Data::META_DISABLED, true );
		$faq        = Data::faq( $post->ID );
		$default    = (string) self::get_setting( 'default_disclosure', '' );
		?>
		<div class="eeat-pt-box">
			<p class="eeat-pt-box__intro">
				<?php esc_html_e( 'These details show readers and search engines who wrote this post and why it can be trusted. Leave a field empty to hide that part.', 'hs-eeat-single-post-template' ); ?>
			</p>

			<p class="eeat-pt-box__field">
				<label for="eeat-pt-answer"><strong><?php esc_html_e( 'Summary', 'hs-eeat-single-post-template' ); ?></strong></label>
				<textarea id="eeat-pt-answer" name="eeat_pt_answer" rows="3" class="widefat" placeholder="<?php echo esc_attr( wp_strip_all_tags( $post->post_excerpt ) ); ?>"><?php echo esc_textarea( $answer ); ?></textarea>
				<span class="description"><?php esc_html_e( 'One or two sentences under the title that answer the post\'s main question. Leave empty to use the excerpt.', 'hs-eeat-single-post-template' ); ?></span>
			</p>

			<p class="eeat-pt-box__field">
				<label for="eeat-pt-disclosure"><strong><?php esc_html_e( 'Disclosure', 'hs-eeat-single-post-template' ); ?></strong></label>
				<textarea id="eeat-pt-disclosure" name="eeat_pt_disclosure" rows="2" class="widefat" placeholder="<?php echo esc_attr( $default ); ?>"><?php echo esc_textarea( $disclosure ); ?></textarea>
				<span class="description">
					<?php
					echo '' !== $default
						? esc_html__( 'Sponsorships, affiliate links or anything you received for free. Leave empty to use the default disclosure from the settings.', 'hs-eeat-single-post-template' )
						: esc_html__( 'Sponsorships, affiliate links or anything you received for free.', 'hs-eeat-single-post-template' );
					?>
				</span>
			</p>

			<fieldset class="eeat-pt-box__field eeat-pt-faq-editor">
				<legend><strong><?php esc_html_e( 'Frequently asked questions', 'hs-eeat-single-post-template' ); ?></strong></legend>
				<div class="eeat-pt-faq-editor__rows">
					<?php
					foreach ( $faq as $row ) {
						$this->faq_row( $row['q'], $row['a'] );
					}
					?>
				</div>
				<template class="eeat-pt-faq-editor__template"><?php $this->faq_row( '', '' ); ?></template>
				<button type="button" class="button eeat-pt-faq-editor__add"><?php esc_html_e( 'Add a question', 'hs-eeat-single-post-template' ); ?></button>
			</fieldset>

			<p class="eeat-pt-box__field">
				<label for="eeat-pt-sources"><strong><?php esc_html_e( 'Sources', 'hs-eeat-single-post-template' ); ?></strong></label>
				<textarea id="eeat-pt-sources" name="eeat_pt_sources" rows="3" class="widefat code" placeholder="<?php esc_attr_e( 'WordPress Developer Resources | https://developer.wordpress.org/', 'hs-eeat-single-post-template' ); ?>"><?php echo esc_textarea( $sources ); ?></textarea>
				<span class="description"><?php esc_html_e( 'One per line: a title, a | sign and the link, or just the link.', 'hs-eeat-single-post-template' ); ?></span>
			</p>

			<p class="eeat-pt-box__field">
				<label for="eeat-pt-reviewer"><strong><?php esc_html_e( 'Reviewed by', 'hs-eeat-single-post-template' ); ?></strong></label><br>
				<?php
				wp_dropdown_users(
					array(
						'name'              => 'eeat_pt_reviewer',
						'id'                => 'eeat-pt-reviewer',
						'selected'          => $reviewer,
						'show_option_none'  => __( 'Nobody', 'hs-eeat-single-post-template' ),
						'option_none_value' => 0,
						'capability'        => array( 'edit_posts' ),
					)
				);
				?>
				<br><span class="description"><?php esc_html_e( 'An expert who checked the facts. Shown in the byline.', 'hs-eeat-single-post-template' ); ?></span>
			</p>

			<p class="eeat-pt-box__field">
				<label>
					<input type="checkbox" name="eeat_pt_disabled" value="1" <?php checked( $disabled ); ?>>
					<?php esc_html_e( 'Use the theme\'s normal layout for this post', 'hs-eeat-single-post-template' ); ?>
				</label>
			</p>
		</div>
		<?php
	}

	/**
	 * Output one FAQ row.
	 *
	 * @param string $question Question.
	 * @param string $answer   Answer.
	 * @return void
	 */
	private function faq_row( $question, $answer ) {
		?>
		<div class="eeat-pt-faq-editor__row">
			<input type="text" name="eeat_pt_faq[q][]" value="<?php echo esc_attr( $question ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Question', 'hs-eeat-single-post-template' ); ?>" aria-label="<?php esc_attr_e( 'Question', 'hs-eeat-single-post-template' ); ?>">
			<textarea name="eeat_pt_faq[a][]" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Answer', 'hs-eeat-single-post-template' ); ?>" aria-label="<?php esc_attr_e( 'Answer', 'hs-eeat-single-post-template' ); ?>"><?php echo esc_textarea( $answer ); ?></textarea>
			<button type="button" class="button-link button-link-delete eeat-pt-faq-editor__remove"><?php esc_html_e( 'Remove', 'hs-eeat-single-post-template' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Save the box.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, Data::post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$answer     = isset( $_POST['eeat_pt_answer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['eeat_pt_answer'] ) ) : '';
		$disclosure = isset( $_POST['eeat_pt_disclosure'] ) ? sanitize_textarea_field( wp_unslash( $_POST['eeat_pt_disclosure'] ) ) : '';
		$sources    = isset( $_POST['eeat_pt_sources'] ) ? sanitize_textarea_field( wp_unslash( $_POST['eeat_pt_sources'] ) ) : '';
		$reviewer   = isset( $_POST['eeat_pt_reviewer'] ) ? absint( $_POST['eeat_pt_reviewer'] ) : 0;
		$disabled   = ! empty( $_POST['eeat_pt_disabled'] );

		$faq = array();
		if ( isset( $_POST['eeat_pt_faq'] ) && is_array( $_POST['eeat_pt_faq'] ) ) {
			$raw       = wp_unslash( $_POST['eeat_pt_faq'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitised below.
			$questions = isset( $raw['q'] ) && is_array( $raw['q'] ) ? array_values( $raw['q'] ) : array();
			$answers   = isset( $raw['a'] ) && is_array( $raw['a'] ) ? array_values( $raw['a'] ) : array();
			foreach ( $questions as $i => $question ) {
				$question = sanitize_text_field( is_string( $question ) ? $question : '' );
				$reply    = isset( $answers[ $i ] ) && is_string( $answers[ $i ] ) ? wp_kses_post( $answers[ $i ] ) : '';
				if ( '' === $question || '' === trim( $reply ) ) {
					continue;
				}
				$faq[] = array(
					'q' => $question,
					'a' => $reply,
				);
				if ( count( $faq ) >= self::MAX_FAQ ) {
					break;
				}
			}
		}

		if ( $reviewer && ! get_userdata( $reviewer ) ) {
			$reviewer = 0;
		}

		self::update_or_delete( $post_id, Data::META_ANSWER, $answer );
		self::update_or_delete( $post_id, Data::META_DISCLOSURE, $disclosure );
		self::update_or_delete( $post_id, Data::META_SOURCES, $sources );
		self::update_or_delete( $post_id, Data::META_REVIEWER, $reviewer );
		self::update_or_delete( $post_id, Data::META_DISABLED, $disabled ? 1 : 0 );
		self::update_or_delete( $post_id, Data::META_FAQ, $faq );
	}

	/**
	 * Save a meta value, or delete it when empty so posts don't collect empty rows.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @return void
	 */
	private static function update_or_delete( $post_id, $key, $value ) {
		if ( empty( $value ) ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, wp_slash( $value ) ); // update_post_meta() unslashes, and the input is already unslashed.
	}
}
