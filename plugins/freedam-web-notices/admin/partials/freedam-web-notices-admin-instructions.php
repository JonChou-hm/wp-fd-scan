<?php

/**
 * Provide a set of instructions for using the admin settings
 *
 * This file is used to markup the admin-facing section for instructions
 *
 * @link       https://github.com/freedom-software
 * @since      1.5.2
 *
 * @package    Freedam_Web_Notices
 * @subpackage Freedam_Web_Notices/admin/partials
 */

defined( 'ABSPATH' ) || exit;
?>

<h3>Activating the Plugin</h3>
<p>Activate the plugin. This will allow you to then configure the options.</p>
<img loading="lazy" alt="Demonstration of how to active the plugin" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/activate.png'; ?>" height="148" width="994"/>
<br><br>
<p>Once activated go to the setting - FreeDAM Web Notices Section</p>
<img loading="lazy" alt="Demonstration of where to find the plugin settings" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/settings.png'; ?>" height="351" width="159"/>
<hr>
<h3>Settings section</h3>
<p>Enter the API Key that you have been allocated from Freedom Software.</p>
<p>Enter the number of notices to display on a page.</p>
<p>Choose when to stop showing the notice for the past and future. This is by entering the number of days relative to today. <br>
e.g. enter 7 in the 'limit by days in the past' if you would like to not show notices that have been marked as published 1 week before the sort by date.</p>
<p>Choose if you would like notices that do not have a funeral date and time to be displayed.</p>
<p>Choose the order that the notices will be displayed.</p>
<hr>
<h3>Ensure there are some notices to display</h3>
<p>In the FreeDAM program users will have to mark some funerals as 'Publish to Website'. This is done in the 'Our website' section of FreeDAM.<br>Freedom Software can assist with this by contacting and instructing the client, if required.</p>
<img loading="lazy" alt="Demonstration of how to generate notices" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/freedam-our-website2.png'; ?>" height="319" width="500"/>
<p>The fields that are on this FreeDAM screen will self-populate from the FreeDAM data. This allows the users to adjust the data that will display on their website without changing their original data.</p>
<hr>
<h3>Adding the plugin to a page</h3>
<ul class="ul-disc">
  <li>Create a page to display the web</li>
  <li>Add a block to the page to contain the web notices (1)</li>
  <li>Search for 'Shortcode' in the add block dialog (2)</li>
  <li>Select the 'Shortcode' block (3)</li>
</ul>
<img loading="lazy" alt="Demonstration of how to add plugin output to a page" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/addtopage.png'; ?>" height="242" width="500"/>
<p>Inside the shortcode block enter [freedam-web-notices] and update the page.</p>
<img loading="lazy" alt="Demonstration of the plugin shortcode" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/shortcodeblock.png'; ?>" height="182" width="500"/>
<hr>
<h3>Date Format / Rules</h3>
<p>Choose the date and time formats that are required for the funeral, birth and death dates.</p>
<h3>Hiding data</h3>
<p>Not all fields that you use in the template may always be populated. The maiden name is an example of this.</p>
<p>You can 'hide' elements in the template by giving that element a class name that is the same as the data name.<br>If you have an element that is a label 'Maiden Name:' that would normally display the maiden name data next to it, if the deceased is a male then the data {{deceased-name-maiden}}} will come back empty. <br>In this case just attach the 'class="deceased-name-maiden"' to the label element and the plugin will hide the label element.</p>
<hr>
<h3>Notice Template</h3>
<p>This is where you can construct the layout of each notice.</p>
<p>Insert a data name inside {{double curly brackets}} to display the FreeDAM date required.</p>
<p><b>A list of the available fields is listed here in the documentation.</b></p>
<p>Standard html tags (div p h1 etc) can be used.</p>
<p>Inline styles are also able to be used here - however see the 'Adjusting the CSS' section for the preferred method.</p>
<hr>
<h3>Adjusting the CSS</h3>
<p>Once you have web notices displaying on a page, go to that page and choose 'Customise' from the top WordPress menu.</p>
<img loading="lazy" alt="Demonstration of how to customize a page" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/customise.png'; ?>" height="185" width="638"/>
<p>Choose 'Additional CSS from the menu.</p>
<img loading="lazy" alt="Demonstration of how to add CSS to the theme" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/additionalcss.png'; ?>" height="187" width="296"/>
<p>Target the elements you wish and create the appropriate CSS.</p>
<img loading="lazy" alt="Demonstration of what custom CSS for a web-notice may look like" style="border: 1px solid hsl(210deg 14% 89%);" src="<?php echo plugin_dir_url( dirname( __FILE__ ) ) . 'assets/additionalcss2.png'; ?>" height="311" width="290"/>
<p>Click 'Publish' once you are done.</p>
<p>Remember you can create a class in the notice template html and then use that class for targeting the required CSS.</p>
<hr>
<h3>Conditionally hiding elements</h3>
<p>Users have expressed a desire to hide elements of a notice's template depending on if the notice contains a particular piece of data. An example would be to only show the image of the deceased if the notice contains the URL to an image.</p>
<p>This can be achieved simply through a CSS styling.</p>
<pre>img.portrait[src=""] {display: none;}</pre>
<p>This will hide an image if there is nothing in it's src attribute value.</p>
<pre>a.stream[href=""] {display: none;}</pre>
<p>This will hide a anchor link to a stream if there is no URL.</p>
<pre>element[data-value=""] {display: none}</pre>
<p>This is a generic style to hide 'element' elements that have a 'data-x' attribute with an empty value.</p>
<p>Here is a website that can be used as reference to find how an attribute selector can be used to target elements for hiding: <a href="https://css-tricks.com/almanac/selectors/a/attribute/">CSS-Tricks attribute selectors</a></p>
<hr>
