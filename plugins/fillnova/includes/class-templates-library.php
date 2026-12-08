<?php
/**
 * Extended template library: compact definitions turned into full templates.
 *
 * Every template here uses free field types only, so they all work without Pro.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Templates_Library
 */
class Fillnova_Templates_Library {

	/**
	 * Build one field from a compact spec: array( type, label, extra ).
	 *
	 * @param array $spec Spec.
	 * @return array
	 */
	protected static function field( $spec ) {
		$extra = isset( $spec[2] ) ? $spec[2] : array();
		if ( isset( $extra['opts'] ) ) {
			$extra['options'] = Fillnova_Templates::o( $extra['opts'] );
			unset( $extra['opts'] );
		}
		if ( ! empty( $extra['req'] ) ) {
			$extra['required'] = true;
		}
		unset( $extra['req'] );
		if ( ! empty( $extra['half'] ) ) {
			$extra['width'] = 'half';
		}
		unset( $extra['half'] );
		return Fillnova_Templates::f( $spec[0], $spec[1], $extra );
	}

	/**
	 * Extra templates.
	 *
	 * @return array
	 */
	public static function templates() {
		$yes = array( 'req' => true );
		$h   = array( 'half' => true );
		$hr  = array( 'half' => true, 'req' => true );
		$lib = array(
			'quote'           => array( __( 'Quote Request', 'fillnova' ), 'business', 'money-alt', __( 'Collect project details for an accurate estimate.', 'fillnova' ), 'multistep', __( 'Get my quote', 'fillnova' ), array(
				array( 'name', __( 'Your name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'phone', __( 'Phone', 'fillnova' ), $h ),
				array( 'pagebreak', __( 'Your project', 'fillnova' ) ),
				array( 'select', __( 'Service needed', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Website design', 'fillnova' ), __( 'Online shop', 'fillnova' ), __( 'SEO', 'fillnova' ), __( 'Branding', 'fillnova' ), __( 'Other', 'fillnova' ) ) ) ),
				array( 'radio', __( 'Budget', 'fillnova' ), array( 'opts' => array( '< $1,000', '$1,000 – $5,000', '$5,000 – $15,000', '$15,000+' ) ) ),
				array( 'date', __( 'Ideal deadline', 'fillnova' ) ),
				array( 'textarea', __( 'Tell us about the project', 'fillnova' ), $yes ),
				array( 'file', __( 'Brief or examples (optional)', 'fillnova' ), array( 'accept' => 'pdf,doc,docx,jpg,png', 'max_files' => 3 ) ),
			) ),
			'callback'        => array( __( 'Call Back Request', 'fillnova' ), 'business', 'phone', __( 'Short form for visitors who prefer a phone call.', 'fillnova' ), 'standard', __( 'Call me back', 'fillnova' ), array(
				array( 'text', __( 'Your name', 'fillnova' ), $yes ),
				array( 'phone', __( 'Phone number', 'fillnova' ), $yes ),
				array( 'radio', __( 'Best time to call', 'fillnova' ), array( 'opts' => array( __( 'Morning', 'fillnova' ), __( 'Afternoon', 'fillnova' ), __( 'Evening', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'text', __( 'What is it about?', 'fillnova' ) ),
			) ),
			'restaurant'      => array( __( 'Restaurant Reservation', 'fillnova' ), 'business', 'food', __( 'Table bookings with guests, date and time.', 'fillnova' ), 'standard', __( 'Reserve a table', 'fillnova' ), array(
				array( 'name', __( 'Name', 'fillnova' ), $yes ),
				array( 'phone', __( 'Phone', 'fillnova' ), $hr ),
				array( 'email', __( 'Email', 'fillnova' ), $h ),
				array( 'date', __( 'Date', 'fillnova' ), $hr ),
				array( 'time', __( 'Time', 'fillnova' ), $hr ),
				array( 'number', __( 'Number of guests', 'fillnova' ), array( 'req' => true, 'min' => 1, 'max' => 30, 'default' => '2' ) ),
				array( 'radio', __( 'Seating', 'fillnova' ), array( 'opts' => array( __( 'Inside', 'fillnova' ), __( 'Terrace', 'fillnova' ), __( 'No preference', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'textarea', __( 'Special requests (allergies, occasion…)', 'fillnova' ), array( 'rows' => 3 ) ),
			) ),
			'real-estate'     => array( __( 'Property Inquiry', 'fillnova' ), 'business', 'admin-home', __( 'Leads for agents: buy, sell or rent.', 'fillnova' ), 'standard', __( 'Send inquiry', 'fillnova' ), array(
				array( 'name', __( 'Name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'phone', __( 'Phone', 'fillnova' ), $h ),
				array( 'radio', __( 'I want to', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Buy', 'fillnova' ), __( 'Sell', 'fillnova' ), __( 'Rent', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'select', __( 'Property type', 'fillnova' ), array( 'opts' => array( __( 'Apartment', 'fillnova' ), __( 'House', 'fillnova' ), __( 'Land', 'fillnova' ), __( 'Commercial', 'fillnova' ) ) ) ),
				array( 'text', __( 'Preferred area', 'fillnova' ) ),
				array( 'range', __( 'Budget (thousands)', 'fillnova' ), array( 'min' => 50, 'max' => 2000, 'step' => 50, 'default' => '300' ) ),
				array( 'textarea', __( 'Anything else?', 'fillnova' ), array( 'rows' => 3 ) ),
			) ),
			'webinar'         => array( __( 'Webinar Registration', 'fillnova' ), 'marketing', 'video-alt2', __( 'Sign people up for a live online session.', 'fillnova' ), 'standard', __( 'Save my seat', 'fillnova' ), array(
				array( 'text', __( 'First name', 'fillnova' ), $hr ),
				array( 'text', __( 'Last name', 'fillnova' ), $h ),
				array( 'email', __( 'Work email', 'fillnova' ), $yes ),
				array( 'text', __( 'Company', 'fillnova' ), $h ),
				array( 'text', __( 'Job title', 'fillnova' ), $h ),
				array( 'radio', __( 'Which session?', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Live session', 'fillnova' ), __( 'Send me the recording', 'fillnova' ) ) ) ),
				array( 'consent', __( 'Consent', 'fillnova' ), array( 'consent_text' => __( 'Send me reminders and related content.', 'fillnova' ) ) ),
			) ),
			'giveaway'        => array( __( 'Giveaway Entry', 'fillnova' ), 'marketing', 'awards', __( 'Run a contest and grow your list.', 'fillnova' ), 'conversational', __( 'Enter the giveaway', 'fillnova' ), array(
				array( 'text', __( 'What’s your first name?', 'fillnova' ), $yes ),
				array( 'email', __( 'Where should we send the prize news?', 'fillnova' ), array( 'req' => true, 'unique' => true ) ),
				array( 'radio', __( 'How did you hear about us?', 'fillnova' ), array( 'opts' => array( 'Instagram', 'TikTok', 'Facebook', __( 'A friend', 'fillnova' ), __( 'Other', 'fillnova' ) ) ) ),
				array( 'consent', __( 'Rules', 'fillnova' ), array( 'req' => true, 'consent_text' => __( 'I accept the giveaway rules.', 'fillnova' ) ) ),
			) ),
			'download'        => array( __( 'Ebook / Download Request', 'fillnova' ), 'marketing', 'download', __( 'Gate a guide or checklist behind a short form.', 'fillnova' ), 'standard', __( 'Get the free guide', 'fillnova' ), array(
				array( 'text', __( 'First name', 'fillnova' ), $h ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'select', __( 'Your role', 'fillnova' ), array( 'opts' => array( __( 'Owner', 'fillnova' ), __( 'Marketing', 'fillnova' ), __( 'Sales', 'fillnova' ), __( 'Other', 'fillnova' ) ) ) ),
				array( 'consent', __( 'Consent', 'fillnova' ), array( 'req' => true, 'consent_text' => __( 'Email me the guide and occasional tips.', 'fillnova' ) ) ),
			) ),
			'nps-survey'      => array( __( 'Customer Satisfaction Survey', 'fillnova' ), 'feedback', 'star-filled', __( 'Measure satisfaction with ratings and follow-ups.', 'fillnova' ), 'conversational', __( 'Send feedback', 'fillnova' ), array(
				array( 'rating', __( 'How would you rate our product?', 'fillnova' ), $yes ),
				array( 'rating', __( 'How would you rate our customer service?', 'fillnova' ) ),
				array( 'range', __( 'How likely are you to recommend us? (0–10)', 'fillnova' ), array( 'min' => 0, 'max' => 10, 'step' => 1, 'default' => '8' ) ),
				array( 'textarea', __( 'What is one thing we could do better?', 'fillnova' ) ),
			) ),
			'employee'        => array( __( 'Employee Satisfaction Survey', 'fillnova' ), 'feedback', 'businessperson', __( 'Anonymous pulse check for your team.', 'fillnova' ), 'multistep', __( 'Submit survey', 'fillnova' ), array(
				array( 'select', __( 'Department', 'fillnova' ), array( 'opts' => array( __( 'Sales', 'fillnova' ), __( 'Marketing', 'fillnova' ), __( 'Engineering', 'fillnova' ), __( 'Operations', 'fillnova' ), __( 'Other', 'fillnova' ) ) ) ),
				array( 'rating', __( 'How happy are you at work?', 'fillnova' ), $yes ),
				array( 'pagebreak', __( 'Your work', 'fillnova' ) ),
				array( 'radio', __( 'Do you have the tools you need?', 'fillnova' ), array( 'opts' => array( __( 'Always', 'fillnova' ), __( 'Mostly', 'fillnova' ), __( 'Sometimes', 'fillnova' ), __( 'Rarely', 'fillnova' ) ) ) ),
				array( 'radio', __( 'Do you feel recognised for your work?', 'fillnova' ), array( 'opts' => array( __( 'Yes', 'fillnova' ), __( 'Somewhat', 'fillnova' ), __( 'No', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'textarea', __( 'What would make your work better?', 'fillnova' ) ),
			) ),
			'cancellation'    => array( __( 'Cancellation Survey', 'fillnova' ), 'feedback', 'dismiss', __( 'Learn why customers leave.', 'fillnova' ), 'standard', __( 'Send', 'fillnova' ), array(
				array( 'radio', __( 'Why are you cancelling?', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Too expensive', 'fillnova' ), __( 'Missing features', 'fillnova' ), __( 'Switched to another product', 'fillnova' ), __( 'Not using it enough', 'fillnova' ), __( 'Other', 'fillnova' ) ) ) ),
				array( 'textarea', __( 'Tell us more', 'fillnova' ) ),
				array( 'yesno', __( 'Would you come back if we fixed this?', 'fillnova' ) ),
			) ),
			'poll'            => array( __( 'Quick Poll', 'fillnova' ), 'feedback', 'chart-bar', __( 'One question, instant answers.', 'fillnova' ), 'standard', __( 'Vote', 'fillnova' ), array(
				array( 'radio', __( 'Which feature should we build next?', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Dark mode', 'fillnova' ), __( 'Mobile app', 'fillnova' ), __( 'Integrations', 'fillnova' ), __( 'Reports', 'fillnova' ) ) ) ),
				array( 'email', __( 'Email (optional, for updates)', 'fillnova' ) ),
			) ),
			'testimonial'     => array( __( 'Testimonial Request', 'fillnova' ), 'feedback', 'format-quote', __( 'Collect reviews you can publish.', 'fillnova' ), 'standard', __( 'Share my review', 'fillnova' ), array(
				array( 'name', __( 'Your name', 'fillnova' ), $yes ),
				array( 'text', __( 'Company / role', 'fillnova' ) ),
				array( 'rating', __( 'Your rating', 'fillnova' ), $yes ),
				array( 'textarea', __( 'Your review', 'fillnova' ), $yes ),
				array( 'file', __( 'Photo (optional)', 'fillnova' ), array( 'accept' => 'jpg,jpeg,png' ) ),
				array( 'consent', __( 'Permission', 'fillnova' ), array( 'req' => true, 'consent_text' => __( 'You may publish my review on your website.', 'fillnova' ) ) ),
			) ),
			'signup'          => array( __( 'Membership Signup', 'fillnova' ), 'registration', 'groups', __( 'Join a club, community or association.', 'fillnova' ), 'multistep', __( 'Join now', 'fillnova' ), array(
				array( 'name', __( 'Full name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), array( 'req' => true, 'unique' => true, 'half' => true ) ),
				array( 'phone', __( 'Phone', 'fillnova' ), $h ),
				array( 'date', __( 'Date of birth', 'fillnova' ) ),
				array( 'pagebreak', __( 'Membership', 'fillnova' ) ),
				array( 'radio', __( 'Membership type', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Standard', 'fillnova' ), __( 'Family', 'fillnova' ), __( 'Student', 'fillnova' ) ) ) ),
				array( 'address', __( 'Address', 'fillnova' ) ),
				array( 'consent', __( 'Terms', 'fillnova' ), array( 'req' => true, 'consent_text' => __( 'I agree to the membership terms.', 'fillnova' ) ) ),
			) ),
			'class-register'  => array( __( 'Class / Course Registration', 'fillnova' ), 'education', 'welcome-learn-more', __( 'Enrol students in classes or courses.', 'fillnova' ), 'standard', __( 'Enrol', 'fillnova' ), array(
				array( 'name', __( 'Student name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'phone', __( 'Phone', 'fillnova' ), $h ),
				array( 'select', __( 'Course', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Beginner', 'fillnova' ), __( 'Intermediate', 'fillnova' ), __( 'Advanced', 'fillnova' ) ) ) ),
				array( 'checkbox', __( 'Preferred days', 'fillnova' ), array( 'opts' => array( __( 'Mon', 'fillnova' ), __( 'Tue', 'fillnova' ), __( 'Wed', 'fillnova' ), __( 'Thu', 'fillnova' ), __( 'Fri', 'fillnova' ), __( 'Sat', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'textarea', __( 'Previous experience', 'fillnova' ), array( 'rows' => 3 ) ),
			) ),
			'student-feedback' => array( __( 'Course Evaluation', 'fillnova' ), 'education', 'book', __( 'End-of-course feedback from students.', 'fillnova' ), 'standard', __( 'Submit evaluation', 'fillnova' ), array(
				array( 'text', __( 'Course name', 'fillnova' ), $yes ),
				array( 'rating', __( 'Overall rating', 'fillnova' ), $yes ),
				array( 'rating', __( 'Instructor', 'fillnova' ) ),
				array( 'radio', __( 'Was the pace right?', 'fillnova' ), array( 'opts' => array( __( 'Too slow', 'fillnova' ), __( 'Just right', 'fillnova' ), __( 'Too fast', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'textarea', __( 'What should we improve?', 'fillnova' ) ),
			) ),
			'parent-consent'  => array( __( 'Field Trip Permission', 'fillnova' ), 'education', 'yes-alt', __( 'Parent permission slip for school trips.', 'fillnova' ), 'standard', __( 'Give permission', 'fillnova' ), array(
				array( 'text', __( 'Student name', 'fillnova' ), $hr ),
				array( 'text', __( 'Class', 'fillnova' ), $h ),
				array( 'name', __( 'Parent / guardian name', 'fillnova' ), $yes ),
				array( 'phone', __( 'Emergency phone', 'fillnova' ), $yes ),
				array( 'textarea', __( 'Allergies or medical notes', 'fillnova' ), array( 'rows' => 3 ) ),
				array( 'consent', __( 'Permission', 'fillnova' ), array( 'req' => true, 'consent_text' => __( 'I give permission for my child to attend.', 'fillnova' ) ) ),
			) ),
			'patient-intake'  => array( __( 'Patient Intake Form', 'fillnova' ), 'health', 'heart', __( 'New patient details before the first visit.', 'fillnova' ), 'multistep', __( 'Submit', 'fillnova' ), array(
				array( 'name', __( 'Full name', 'fillnova' ), $yes ),
				array( 'date', __( 'Date of birth', 'fillnova' ), $hr ),
				array( 'phone', __( 'Phone', 'fillnova' ), $hr ),
				array( 'email', __( 'Email', 'fillnova' ) ),
				array( 'pagebreak', __( 'Health', 'fillnova' ) ),
				array( 'textarea', __( 'Reason for visit', 'fillnova' ), $yes ),
				array( 'textarea', __( 'Current medications', 'fillnova' ), array( 'rows' => 2 ) ),
				array( 'checkbox', __( 'Do you have any of these?', 'fillnova' ), array( 'opts' => array( __( 'Allergies', 'fillnova' ), __( 'Diabetes', 'fillnova' ), __( 'Heart condition', 'fillnova' ), __( 'Asthma', 'fillnova' ), __( 'None', 'fillnova' ) ) ) ),
				array( 'consent', __( 'Consent', 'fillnova' ), array( 'req' => true, 'consent_text' => __( 'I confirm this information is correct.', 'fillnova' ) ) ),
			) ),
			'fitness'         => array( __( 'Fitness Assessment', 'fillnova' ), 'health', 'universal-access', __( 'Goals and history for personal trainers and gyms.', 'fillnova' ), 'conversational', __( 'Send', 'fillnova' ), array(
				array( 'text', __( 'What’s your name?', 'fillnova' ), $yes ),
				array( 'radio', __( 'What is your main goal?', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Lose weight', 'fillnova' ), __( 'Build muscle', 'fillnova' ), __( 'Get fitter', 'fillnova' ), __( 'Recover from injury', 'fillnova' ) ) ) ),
				array( 'radio', __( 'How often do you train now?', 'fillnova' ), array( 'opts' => array( __( 'Never', 'fillnova' ), __( '1–2× a week', 'fillnova' ), __( '3–4× a week', 'fillnova' ), __( '5+ times', 'fillnova' ) ) ) ),
				array( 'textarea', __( 'Any injuries we should know about?', 'fillnova' ) ),
				array( 'email', __( 'Where should we send your plan?', 'fillnova' ), $yes ),
			) ),
			'volunteer'       => array( __( 'Volunteer Application', 'fillnova' ), 'nonprofit', 'heart', __( 'Recruit volunteers for your cause or event.', 'fillnova' ), 'standard', __( 'Apply to volunteer', 'fillnova' ), array(
				array( 'name', __( 'Name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'phone', __( 'Phone', 'fillnova' ), $h ),
				array( 'checkbox', __( 'Areas of interest', 'fillnova' ), array( 'opts' => array( __( 'Events', 'fillnova' ), __( 'Fundraising', 'fillnova' ), __( 'Social media', 'fillnova' ), __( 'Admin', 'fillnova' ), __( 'Mentoring', 'fillnova' ) ) ) ),
				array( 'checkbox', __( 'Availability', 'fillnova' ), array( 'opts' => array( __( 'Weekdays', 'fillnova' ), __( 'Evenings', 'fillnova' ), __( 'Weekends', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'textarea', __( 'Why do you want to volunteer?', 'fillnova' ) ),
			) ),
			'donation-pledge' => array( __( 'Donation Pledge', 'fillnova' ), 'nonprofit', 'money', __( 'Collect pledges (add PayPal or Stripe with Pro).', 'fillnova' ), 'standard', __( 'Make my pledge', 'fillnova' ), array(
				array( 'name', __( 'Name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $yes ),
				array( 'radio', __( 'Amount', 'fillnova' ), array( 'req' => true, 'opts' => array( '$10', '$25', '$50', '$100', __( 'Other', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'radio', __( 'Frequency', 'fillnova' ), array( 'opts' => array( __( 'One time', 'fillnova' ), __( 'Monthly', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'yesno', __( 'Show my name on the supporters page?', 'fillnova' ) ),
			) ),
			'rsvp'            => array( __( 'Wedding / Party RSVP', 'fillnova' ), 'events', 'heart', __( 'Guests confirm attendance, plus-one and meals.', 'fillnova' ), 'standard', __( 'Send RSVP', 'fillnova' ), array(
				array( 'name', __( 'Your name', 'fillnova' ), $yes ),
				array( 'radio', __( 'Will you attend?', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Joyfully accept', 'fillnova' ), __( 'Regretfully decline', 'fillnova' ) ) ) ),
				array( 'number', __( 'Number of guests (including you)', 'fillnova' ), array( 'min' => 1, 'max' => 6, 'default' => '1' ) ),
				array( 'select', __( 'Meal choice', 'fillnova' ), array( 'opts' => array( __( 'Meat', 'fillnova' ), __( 'Fish', 'fillnova' ), __( 'Vegetarian', 'fillnova' ), __( 'Vegan', 'fillnova' ) ) ) ),
				array( 'textarea', __( 'A note for the hosts', 'fillnova' ), array( 'rows' => 3 ) ),
			) ),
			'sports-signup'   => array( __( 'Sports League Registration', 'fillnova' ), 'events', 'flag', __( 'Register players for a team or season.', 'fillnova' ), 'multistep', __( 'Register player', 'fillnova' ), array(
				array( 'name', __( 'Player name', 'fillnova' ), $yes ),
				array( 'date', __( 'Date of birth', 'fillnova' ), $hr ),
				array( 'select', __( 'Shirt size', 'fillnova' ), array( 'half' => true, 'opts' => array( 'XS', 'S', 'M', 'L', 'XL' ) ) ),
				array( 'radio', __( 'Position', 'fillnova' ), array( 'opts' => array( __( 'Goalkeeper', 'fillnova' ), __( 'Defender', 'fillnova' ), __( 'Midfielder', 'fillnova' ), __( 'Forward', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'pagebreak', __( 'Parent / emergency contact', 'fillnova' ) ),
				array( 'name', __( 'Contact name', 'fillnova' ), $yes ),
				array( 'phone', __( 'Emergency phone', 'fillnova' ), $yes ),
				array( 'textarea', __( 'Medical notes', 'fillnova' ), array( 'rows' => 2 ) ),
			) ),
			'internship'      => array( __( 'Internship Application', 'fillnova' ), 'hr', 'portfolio', __( 'Students apply with school, skills and CV.', 'fillnova' ), 'multistep', __( 'Apply', 'fillnova' ), array(
				array( 'name', __( 'Full name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'phone', __( 'Phone', 'fillnova' ), $h ),
				array( 'pagebreak', __( 'Education', 'fillnova' ) ),
				array( 'text', __( 'School / university', 'fillnova' ), $yes ),
				array( 'text', __( 'Field of study', 'fillnova' ), $h ),
				array( 'select', __( 'Year', 'fillnova' ), array( 'half' => true, 'opts' => array( '1', '2', '3', '4', __( 'Graduate', 'fillnova' ) ) ) ),
				array( 'file', __( 'CV', 'fillnova' ), array( 'req' => true, 'accept' => 'pdf,doc,docx' ) ),
				array( 'textarea', __( 'Why this internship?', 'fillnova' ) ),
			) ),
			'exit-interview'  => array( __( 'Exit Interview', 'fillnova' ), 'hr', 'migrate', __( 'Understand why employees leave.', 'fillnova' ), 'standard', __( 'Submit', 'fillnova' ), array(
				array( 'select', __( 'Main reason for leaving', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Career growth', 'fillnova' ), __( 'Salary', 'fillnova' ), __( 'Management', 'fillnova' ), __( 'Work-life balance', 'fillnova' ), __( 'Relocation', 'fillnova' ), __( 'Other', 'fillnova' ) ) ) ),
				array( 'rating', __( 'Overall experience', 'fillnova' ) ),
				array( 'yesno', __( 'Would you recommend us as an employer?', 'fillnova' ) ),
				array( 'textarea', __( 'What could we have done better?', 'fillnova' ) ),
			) ),
			'bug-report'      => array( __( 'Bug Report', 'fillnova' ), 'support', 'warning', __( 'Clear, reproducible bug reports from users.', 'fillnova' ), 'standard', __( 'Report bug', 'fillnova' ), array(
				array( 'email', __( 'Your email', 'fillnova' ), $yes ),
				array( 'text', __( 'Short summary', 'fillnova' ), $yes ),
				array( 'textarea', __( 'Steps to reproduce', 'fillnova' ), $yes ),
				array( 'textarea', __( 'What did you expect to happen?', 'fillnova' ), array( 'rows' => 3 ) ),
				array( 'select', __( 'Browser', 'fillnova' ), array( 'half' => true, 'opts' => array( 'Chrome', 'Safari', 'Firefox', 'Edge', __( 'Other', 'fillnova' ) ) ) ),
				array( 'select', __( 'Device', 'fillnova' ), array( 'half' => true, 'opts' => array( __( 'Desktop', 'fillnova' ), __( 'Phone', 'fillnova' ), __( 'Tablet', 'fillnova' ) ) ) ),
				array( 'file', __( 'Screenshot', 'fillnova' ), array( 'accept' => 'jpg,jpeg,png,gif' ) ),
			) ),
			'return-request'  => array( __( 'Return / Refund Request', 'fillnova' ), 'support', 'undo', __( 'Handle product returns for online shops.', 'fillnova' ), 'standard', __( 'Request return', 'fillnova' ), array(
				array( 'name', __( 'Name', 'fillnova' ), $yes ),
				array( 'email', __( 'Email', 'fillnova' ), $hr ),
				array( 'text', __( 'Order number', 'fillnova' ), $hr ),
				array( 'select', __( 'Reason', 'fillnova' ), array( 'req' => true, 'opts' => array( __( 'Damaged', 'fillnova' ), __( 'Wrong item', 'fillnova' ), __( 'Doesn’t fit', 'fillnova' ), __( 'Changed my mind', 'fillnova' ) ) ) ),
				array( 'radio', __( 'I would like', 'fillnova' ), array( 'opts' => array( __( 'A refund', 'fillnova' ), __( 'An exchange', 'fillnova' ), __( 'Store credit', 'fillnova' ) ), 'layout' => 'inline' ) ),
				array( 'file', __( 'Photos', 'fillnova' ), array( 'accept' => 'jpg,jpeg,png', 'max_files' => 3 ) ),
			) ),
		);

		$out = array();
		foreach ( $lib as $id => $d ) {
			$out[ $id ] = array(
				'name'        => $d[0],
				'category'    => $d[1],
				'icon'        => $d[2],
				'description' => $d[3],
				'settings'    => array(
					'mode'        => $d[4],
					'submit_text' => $d[5],
				),
				'fields'      => array_map( array( __CLASS__, 'field' ), $d[6] ),
			);
		}
		return $out;
	}
}
