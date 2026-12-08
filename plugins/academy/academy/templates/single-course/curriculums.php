<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( empty( $curriculums ) || empty( $course_id ) ) {
	return;
} ?>
<div class="academy-single-course__content-item academy-single-course__content-item--curriculum">
	<div class="academy-course-curriculum-header">
		<h2 class="academy-curriculum-title"><?php esc_html_e( 'Course Content', 'academy' ); ?></h2>
	</div>

	<ul class="academy-accordion">
		<?php
		if ( is_array( $curriculums ) && count( $curriculums ) ) :
			foreach ( $curriculums as $academy_curriculum_item_index => $academy_curriculum_item ) :
				?>
		<li <?php echo 0 === $academy_curriculum_item_index && true === $topics_first_item_open_status ? 'class="active"' : ''; ?>>
			<a class="academy-accordion__title"><?php echo esc_html( $academy_curriculum_item['title'] ); ?></a>
			<div class="academy-accordion__body">
				<?php
				if ( is_array( $academy_curriculum_item['topics'] ) && count( $academy_curriculum_item['topics'] ) > 0 ) {
					?>
						<ul class="academy-lesson-list">
					<?php
					foreach ( $academy_curriculum_item['topics'] as $academy_index => $academy_topic ) {
						if ( 'sub-curriculum' === $academy_topic['type'] ) : ?>
								<ul class="academy-accordion academy-sub-curriculum-accordion">
								<li <?php echo 0 === $academy_curriculum_item_index && 'on' === $topics_first_item_open_status ? 'class="active"' : ''; ?>>
								<a class="academy-accordion__title"><?php echo esc_html( $academy_topic['name'] ); ?></a>
								<div class="academy-accordion__body">
									<ul class="academy-lesson-list">
									<?php
									// Sub Curriculums loop
									if ( is_array( $academy_topic['topics'] ) && count( $academy_topic['topics'] ) > 0 ) :
										foreach ( $academy_topic['topics'] as $academy_sub_index => $academy_sub_topic ) : ?>
											<li class="academy-lesson-list__item academy-sub-lesson-list__item">
											<div class="academy-entry-content">
											<i class="<?php echo esc_attr( \Academy\Helper::get_topic_icon_class_name( $academy_sub_topic['type'] ) ); ?>" aria-hidden="true"></i>
											<h4 class="academy-entry-title"><?php echo esc_html( $academy_sub_topic['name'] ); ?></h4>
											<?php
											if ( isset( $academy_sub_topic['duration'] ) ) : ?>
												<span class="academy-entry-time"><?php echo esc_html( $academy_sub_topic['duration'] ); ?></span>
												<?php
												endif;
											?>
											</div>
												<div class="academy-entry-control">
												<?php
												if ( isset( $academy_sub_topic['is_accessible'] ) && ! empty( $academy_sub_topic['is_accessible'] ) ) :
													?>
													<a href="<?php echo esc_url( \Academy\Helper::get_topic_play_link( $academy_sub_topic, $course_id ) ); ?>" class="academy-btn-play academy-btn-lesson-preview">
														<i class="academy-icon academy-icon--eye"></i>
													</a>
												<?php else : ?>
													<a href="javascript:void(0);" class="academy-btn-play academy-btn-play-lock" disabled="disabled">
														<i class="academy-icon academy-icon--lock"></i>
													</a>
												<?php endif; ?>
												</div>
											</li>
											<?php
									endforeach;
									endif;
									// End Sub Curriculums loop
									?>
									</ul>
										</div>
											</li>
												</ul>
									<?php else :
										?>
								<li class="academy-lesson-list__item">
									<div class="academy-entry-content">
										<i class="<?php echo esc_attr( \Academy\Helper::get_topic_icon_class_name( $academy_topic['type'] ) ); ?>" aria-hidden="true"></i>
										<h4 class="academy-entry-title"><?php echo esc_html( wp_strip_all_tags( isset( $academy_topic['name'] ) ? $academy_topic['name'] : '' ) ); ?></h4>
										<?php
										if ( isset( $academy_topic['duration'] ) ) : ?>
										<span class="academy-entry-time"><?php echo esc_html( $academy_topic['duration'] ); ?></span>
											<?php
											endif;
										?>
									</div>
									<div class="academy-entry-control">
										<?php
										if ( isset( $academy_topic['is_accessible'] ) && ! empty( $academy_topic['is_accessible'] ) ) :
											?>
											<a href="<?php echo esc_url( \Academy\Helper::get_topic_play_link( $academy_topic, $course_id ) ); ?>" class="academy-btn-play academy-btn-lesson-preview">
												<i class="academy-icon academy-icon--eye"></i>
											</a>
										<?php else : ?>
											<a href="javascript:void(0);" class="academy-btn-play academy-btn-play-lock" disabled="disabled">
												<i class="academy-icon academy-icon--lock"></i>
											</a>
										<?php endif; ?>
									</div>
								</li>
										<?php
							endif;
					}//end foreach
					?>
						</ul>
					<?php
				}//end if
				?>
			</div>
		</li>
				<?php
				endforeach;
			endif;
		?>
	</ul>
</div>
