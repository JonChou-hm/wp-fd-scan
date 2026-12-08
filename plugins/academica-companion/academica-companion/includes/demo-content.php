<?php
/**
 * School Kit: demo content definitions used by the one-click setup.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper: a paragraph block.
 *
 * @param string $text Text (plain).
 * @return string
 */
function academica_school_kit_p( $text ) {
	return "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n\n";
}

/**
 * Helper: a heading block.
 *
 * @param string $text  Text.
 * @param int    $level Level.
 * @return string
 */
function academica_school_kit_h( $text, $level = 2 ) {
	$level = (int) $level;
	$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
	return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">" . esc_html( $text ) . "</h{$level}>\n<!-- /wp:heading -->\n\n";
}

/**
 * Helper: a bulleted list block.
 *
 * @param string[] $items Items.
 * @param bool     $ordered Ordered list.
 * @return string
 */
function academica_school_kit_list( $items, $ordered = false ) {
	$tag   = $ordered ? 'ol' : 'ul';
	$attrs = $ordered ? ' {"ordered":true}' : '';
	$out   = "<!-- wp:list{$attrs} -->\n<{$tag} class=\"wp-block-list\">";
	foreach ( $items as $item ) {
		$out .= "<!-- wp:list-item -->\n<li>" . esc_html( $item ) . "</li>\n<!-- /wp:list-item -->";
	}
	return $out . "</{$tag}>\n<!-- /wp:list -->\n\n";
}

/**
 * Pages created by the setup.
 *
 * @param string $school School name.
 * @return array key => { title, slug, content, template, hide_title }
 */
function academica_school_kit_demo_pages( $school ) {
	return array(
		'home'       => array(
			'title'      => __( 'Home', 'academica-companion' ),
			'slug'       => 'home',
			'content'    => academica_school_kit_homepage_content( $school ),
			'template'   => 'template-full-width.php',
			'hide_title' => true,
		),
		'about'      => array(
			'title'   => __( 'About', 'academica-companion' ),
			'slug'    => 'about',
			'content' => academica_school_kit_h( __( 'Our mission', 'academica-companion' ) )
				. academica_school_kit_p( sprintf( /* translators: %s: school name. */ __( '%s is a community where curiosity is celebrated and every student is known by name. We combine high expectations with genuine support, so every student leaves us with the skills, confidence and connections for what comes next.', 'academica-companion' ), $school ) )
				. academica_school_kit_h( __( 'What we value', 'academica-companion' ) )
				. academica_school_kit_list( array( __( 'Excellence: we aim high in everything we do.', 'academica-companion' ), __( 'Belonging: every student has a place and a voice, whatever their age or background.', 'academica-companion' ), __( 'Curiosity: we ask questions and love to learn.', 'academica-companion' ), __( 'Responsibility: we look after each other and our planet.', 'academica-companion' ) ) )
				. academica_school_kit_h( __( 'Our history', 'academica-companion' ) )
				. academica_school_kit_p( __( 'Founded in 1962 as a small technical institute, the college has grown to more than 3,400 students, while keeping the close-knit feel that students tell us they value most.', 'academica-companion' ) ),
		),
		'admissions' => array(
			'title'   => __( 'Admissions', 'academica-companion' ),
			'slug'    => 'admissions',
			'content' => academica_school_kit_p( __( 'We welcome applications from school leavers, adults returning to study and international students. Here is how to join us.', 'academica-companion' ) )
				. academica_school_kit_h( __( 'How to apply', 'academica-companion' ) )
				. academica_school_kit_list( array( __( 'Come to an open day or book a campus tour.', 'academica-companion' ), __( 'Choose your programme and apply online.', 'academica-companion' ), __( 'Meet our admissions team or attend an interview, for some programmes.', 'academica-companion' ), __( 'Receive your decision within three weeks, then enrol in time for Freshers Week.', 'academica-companion' ) ), true )
				. academica_school_kit_h( __( 'Key dates', 'academica-companion' ) )
				. academica_school_kit_p( __( 'See the college calendar for open days, application deadlines and enrolment dates.', 'academica-companion' ) )
				. '<!-- wp:academica/upcoming-events {"count":3,"category":"admissions"} /-->' . "\n\n"
				. academica_school_kit_pattern_admissions_cta(),
			'template' => 'template-full-width.php',
		),
		'academics'  => array(
			'title'   => __( 'Academics', 'academica-companion' ),
			'slug'    => 'academics',
			'content' => academica_school_kit_p( __( 'We offer more than 60 programmes across four schools, from one-year foundation courses to three-year bachelor degrees.', 'academica-companion' ) )
				. academica_school_kit_h( __( 'Foundation and access courses', 'academica-companion' ) )
				. academica_school_kit_p( __( 'One-year courses that build the study skills and subject knowledge needed for a diploma or degree, open to school leavers and adults returning to learning.', 'academica-companion' ) )
				. academica_school_kit_h( __( 'Diplomas and higher national certificates', 'academica-companion' ) )
				. academica_school_kit_p( __( 'Career-focused programmes in business, computing, engineering, health and the creative arts, with industry placements built in.', 'academica-companion' ) )
				. academica_school_kit_h( __( 'Bachelor degrees', 'academica-companion' ) )
				. academica_school_kit_p( __( 'Three-year degrees with small seminar groups, a final-year project and dedicated careers guidance.', 'academica-companion' ) ),
		),
		'staff'      => array(
			'title'    => __( 'People', 'academica-companion' ),
			'slug'     => 'people-directory',
			'content'  => academica_school_kit_p( __( 'Find the right person to contact. Search by name or role, or filter by department.', 'academica-companion' ) )
				. '<!-- wp:academica/people-directory {"columns":3} /-->',
			'template' => 'template-full-width.php',
		),
		'news'       => array(
			'title'   => __( 'News', 'academica-companion' ),
			'slug'    => 'news',
			'content' => '',
		),
		'contact'    => array(
			'title'   => __( 'Contact', 'academica-companion' ),
			'slug'    => 'contact',
			'content' => '<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column">' . academica_school_kit_h( __( 'Student information centre', 'academica-companion' ) ) . academica_school_kit_p( __( '1 College Road, Northfield, NF1 2AB', 'academica-companion' ) ) . academica_school_kit_p( __( 'Phone: 01234 567 890', 'academica-companion' ) ) . academica_school_kit_p( __( 'Email: info@example.org', 'academica-companion' ) ) . '</div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column">' . academica_school_kit_h( __( 'Opening hours', 'academica-companion' ) ) . academica_school_kit_p( __( 'Monday to Friday, 8:30 am to 6:00 pm. Saturday, 9:00 am to 1:00 pm.', 'academica-companion' ) ) . academica_school_kit_p( __( 'For admissions questions, call and choose option 1, or email admissions@example.org.', 'academica-companion' ) ) . '</div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

' . academica_school_kit_p( __( 'Looking for a particular person? Use the people directory to find their email address.', 'academica-companion' ) ),
		),
	);
}

/**
 * Event categories and departments created by the setup.
 *
 * @return array taxonomy => [ slug => name ]
 */
function academica_school_kit_demo_terms() {
	return array(
		'academica_event_category' => array(
			'academics'  => __( 'Academics', 'academica-companion' ),
			'admissions' => __( 'Admissions', 'academica-companion' ),
			'arts'       => __( 'Arts & Music', 'academica-companion' ),
			'sports'     => __( 'Sports', 'academica-companion' ),
			'community'  => __( 'Community', 'academica-companion' ),
		),
		'category'       => array(
			'achievements' => __( 'Achievements', 'academica-companion' ),
			'campus'       => __( 'Campus', 'academica-companion' ),
			'trips'        => __( 'Trips & Visits', 'academica-companion' ),
		),
		'academica_department' => array(
			'leadership'      => __( 'Leadership', 'academica-companion' ),
			'science-maths'   => __( 'Science & Engineering', 'academica-companion' ),
			'humanities'      => __( 'Arts & Humanities', 'academica-companion' ),
			'student-support' => __( 'Student Services', 'academica-companion' ),
		),
	);
}

/**
 * Sample events, dated relative to today so they are always upcoming.
 *
 * @return array
 */
function academica_school_kit_demo_events() {
	return array(
		'open-day'    => array(
			'title'    => __( 'Open Day for Prospective Students', 'academica-companion' ),
			'days'     => 3,
			'start'    => '09:30',
			'end'      => '12:30',
			'category' => 'admissions',
			'location' => __( 'Great Hall', 'academica-companion' ),
			'url'      => home_url( '/admissions/' ),
			'label'    => __( 'Book a place', 'academica-companion' ),
			'excerpt'  => __( 'Tour the campus with our student ambassadors, try a taster lecture and meet the admissions team.', 'academica-companion' ),
		),
		'parents'     => array(
			'title'    => __( 'Freshers Week', 'academica-companion' ),
			'days'     => 7,
			'start'    => '16:00',
			'end'      => '19:30',
			'category' => 'academics',
			'location' => __( 'Student Union and Main Campus', 'academica-companion' ),
			'excerpt'  => __( 'A week of welcome talks, campus tours, club fairs and social events for new students.', 'academica-companion' ),
		),
		'football'    => array(
			'title'    => __( 'Varsity Football Match', 'academica-companion' ),
			'days'     => 10,
			'start'    => '14:00',
			'end'      => '16:00',
			'category' => 'sports',
			'location' => __( 'College Sports Ground', 'academica-companion' ),
			'excerpt'  => __( 'Our first team takes on our rivals from across the river. Come and cheer them on!', 'academica-companion' ),
		),
		'concert'     => array(
			'title'    => __( 'Winter Concert', 'academica-companion' ),
			'days'     => 14,
			'start'    => '18:30',
			'end'      => '20:30',
			'category' => 'arts',
			'location' => __( 'Performing Arts Centre', 'academica-companion' ),
			'url'      => home_url( '/contact/' ),
			'label'    => __( 'Reserve free tickets', 'academica-companion' ),
			'excerpt'  => __( 'Orchestra, choirs and jazz band perform festive favourites. Refreshments in the interval.', 'academica-companion' ),
		),
		'science'     => array(
			'title'    => __( 'Student Research Showcase', 'academica-companion' ),
			'days'     => 21,
			'end_days' => 22,
			'all_day'  => true,
			'category' => 'academics',
			'location' => __( 'Innovation Centre', 'academica-companion' ),
			'excerpt'  => __( 'Final-year students present their projects, from robotics to public health, with demonstrations open to everyone.', 'academica-companion' ),
		),
		'deadline'    => array(
			'title'    => __( 'Application Deadline for September', 'academica-companion' ),
			'days'     => 30,
			'all_day'  => true,
			'category' => 'admissions',
			'url'      => home_url( '/admissions/' ),
			'label'    => __( 'Apply online', 'academica-companion' ),
			'excerpt'  => __( 'Last day to apply for full-time programmes starting next September.', 'academica-companion' ),
		),
		'fundraiser'  => array(
			'title'    => __( 'Community Fun Run', 'academica-companion' ),
			'days'     => 35,
			'start'    => '10:00',
			'end'      => '13:00',
			'category' => 'community',
			'location' => __( 'Riverside Park', 'academica-companion' ),
			'excerpt'  => __( 'A 5 km run and walk for students, staff and the local community, raising money for student hardship grants.', 'academica-companion' ),
		),
	);
}

/**
 * Sample staff.
 *
 * @return array
 */
function academica_school_kit_demo_staff() {
	return array(
		'head'      => array( 'Dr. Eleanor Hughes', __( 'Principal', 'academica-companion' ), 'leadership', 'e.hughes@example.org', '01234 567 801', __( 'By appointment', 'academica-companion' ) ),
		'deputy'    => array( 'Marcus Bennett', __( 'Vice Principal, Academic Affairs', 'academica-companion' ), 'leadership', 'm.bennett@example.org', '01234 567 802', __( 'Mon & Thu, 2:00 to 3:00 pm', 'academica-companion' ) ),
		'science'   => array( 'Dr. Priya Raman', __( 'Head of the School of Science & Engineering', 'academica-companion' ), 'science-maths', 'p.raman@example.org', '01234 567 811', __( 'Tue, 3:30 to 4:30 pm', 'academica-companion' ) ),
		'maths'     => array( 'Tomás García', __( 'Lecturer in Mathematics', 'academica-companion' ), 'science-maths', 't.garcia@example.org', '01234 567 812', __( 'Wed, 12:30 to 1:15 pm', 'academica-companion' ) ),
		'english'   => array( 'Sarah O\'Connell', __( 'Head of the School of Arts & Humanities', 'academica-companion' ), 'humanities', 's.oconnell@example.org', '01234 567 821', __( 'Mon, 3:30 to 4:30 pm', 'academica-companion' ) ),
		'history'   => array( 'James Whitaker', __( 'Lecturer in History & Politics', 'academica-companion' ), 'humanities', 'j.whitaker@example.org', '01234 567 822', __( 'Fri, 12:30 to 1:15 pm', 'academica-companion' ) ),
		'senco'     => array( 'Aisha Mensah', __( 'Disability and Learning Support Adviser', 'academica-companion' ), 'student-support', 'a.mensah@example.org', '01234 567 831', __( 'Daily, 9:00 to 10:00 am', 'academica-companion' ) ),
		'counselor' => array( 'Daniel Kowalski', __( 'Student Counsellor', 'academica-companion' ), 'student-support', 'd.kowalski@example.org', '01234 567 832', __( 'Drop-in, Tue & Thu, 12:00 to 2:00 pm', 'academica-companion' ) ),
		'business'  => array( 'Helen Park', __( 'Director of Finance', 'academica-companion' ), 'leadership', 'h.park@example.org', '01234 567 803', __( 'Mon to Fri, 9:00 am to 5:00 pm', 'academica-companion' ) ),
		'computing' => array( 'Ravi Shah', __( 'Lecturer in Computing', 'academica-companion' ), 'science-maths', 'r.shah@example.org', '01234 567 813', __( 'Thu, 3:30 to 4:30 pm', 'academica-companion' ) ),
		'languages' => array( 'Claire Dubois', __( 'Senior Lecturer in Modern Languages', 'academica-companion' ), 'humanities', 'c.dubois@example.org', '01234 567 823', __( 'Tue, 12:30 to 1:15 pm', 'academica-companion' ) ),
		'nurse'     => array( 'Grace Adeyemi', __( 'Campus Health Adviser', 'academica-companion' ), 'student-support', 'g.adeyemi@example.org', '01234 567 833', __( 'Daily, 9:00 am to 5:00 pm', 'academica-companion' ) ),
	);
}

/**
 * Sample news posts (only created when the site has fewer than three posts).
 *
 * @return array
 */
function academica_school_kit_demo_posts() {
	return array(
		'robotics' => array( __( 'Robotics Team Wins Regional Championship', 'academica-companion' ), 2, __( 'Our engineering students took first place out of 24 colleges with their autonomous recycling sorter. They now go through to the national finals in the spring.', 'academica-companion' ) ),
		'library'  => array( __( 'New Library and Study Centre Opens', 'academica-companion' ), 6, __( 'The new library brings 12,000 books, quiet study booths and a maker space together under one roof, open to students from 8:00 am until 5:30 pm.', 'academica-companion' ) ),
		'trip'     => array( __( 'Geography Students Return From Coastal Field Trip', 'academica-companion' ), 11, __( 'Forty first-year students spent three days on the coast measuring erosion and interviewing local businesses about tourism. Their findings go on display in the library next week.', 'academica-companion' ) ),
	);
}
