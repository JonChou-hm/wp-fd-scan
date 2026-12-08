<?php
defined("ABSPATH") or exit;

echo esc_attr__('Hi', 'relay-affiliate-marketing') . ' {{affiliate_name}},' . "\n\n";

echo esc_html__("We appreciate your interest in joining our Affiliate Program and the time you've invested in your application", 'relay-affiliate-marketing') . ".\n\n";

echo esc_html__("After careful review, we've had to make the tough decision not to proceed with your application at this time. This decision doesn't reflect the quality of your work but rather the fit and alignment with our current program needs and capacities", 'relay-affiliate-marketing') . ".\n\n";

echo esc_html__("We encourage you to keep in touch and consider applying again in the future, as our needs and opportunities evolve. Thank you again for considering us, and we wish you the best of luck in your future endeavors. Please don't hesitate to reach out if you have any questions or if there's another way we might collaborate in the future", 'relay-affiliate-marketing') . ".\n\n";

echo esc_html__("Warm regards", 'relay-affiliate-marketing') . ",\n";
echo esc_attr__('Team', 'relay-affiliate-marketing') . " {{store_name}}\n";
