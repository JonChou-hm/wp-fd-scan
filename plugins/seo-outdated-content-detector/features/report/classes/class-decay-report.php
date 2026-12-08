<?php
namespace SEO_OCD\features\report;

defined( 'ABSPATH' ) || exit;

class Decay_Report {

	public static function render() {
		echo '<div class="wrap">';
		echo '<h1>' . \esc_html__( 'Content Decay Report', 'seo-outdated-content-detector' ) . '</h1>';

		echo '<div id="seo-ocd-app" style="margin-top: 2em;"></div>';

		echo '<div class="seo-ocd-table-note" style="margin-top: 2em; max-width: 700px;">';
		echo '<p><strong>' . \esc_html__( 'How is the score calculated?', 'seo-outdated-content-detector' ) . '</strong><br>';
		echo \esc_html__( 'The score is calculated based on how many days have passed since the last content update. Older content gets a lower score, encouraging regular updates.', 'seo-outdated-content-detector' ) . '</p>';

		echo '<p><strong>' . \esc_html__( 'What does the premium version unlock?', 'seo-outdated-content-detector' ) . '</strong><br>';
		echo \esc_html__( 'Unlock real view counts, sort and filter by popularity, and get deeper decay insights to better prioritize content updates.', 'seo-outdated-content-detector' ) . '</p>';
		echo '</div>';

		echo '<div class="seo-ocd-table-note" style="margin-top: 2em; max-width: 700px;">';
		echo '<p><strong>' . \esc_html__( 'Early Access Preview', 'seo-outdated-content-detector' ) . '</strong><br>';
		echo \esc_html__( 'You’re currently using an early version of the Content Decay Report. We’re actively working on new features and improvements based on user feedback.', 'seo-outdated-content-detector' ) . '</p>';

		echo '<p>' . \esc_html__( 'Premium unlocks — including real view counts, advanced filtering, and actionable decay recommendations — are currently in development and will be available for purchase soon.', 'seo-outdated-content-detector' ) . '</p>';
		echo '</div>';


		echo '</div>';
	}

}
