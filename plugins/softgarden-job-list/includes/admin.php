<?php

/** 
 * This function introduces a single theme menu option into the WordPress 'Plugins' 
 * menu. 
 */
 
 function sg_initialize_plugin_options() { 
 
     if( false == get_option( 'sg_plugin_config' ) ) {    
        add_option( 'sg_plugin_config' );  
    } // end if
    
    if( false == get_option( 'sg_board_display_settings' ) ) {    
        add_option( 'sg_board_display_settings' );  
    } // end if

    if( false == get_option( 'sg_joblist_info' ) ) {
        $sg_options_array = array(
                                  'sg_connect_token' => '',
                                  'sg_connect_status' => '',
                                  'sg_boards_list' => '',
                                  'sg_jobslist' => '',
                                  );
        add_option( 'sg_joblist_info', $sg_options_array);  
    } // end if
 
    // introduce settings section 
    add_settings_section( 
        'general_settings_section',         // ID used to identify this section and with which to register options 
        'Connect to Softgarden',                  // Title to be displayed on the administration page 
        'sg_connect_callback', // Callback used to render the description of the section 
        'sg_plugin_config'                           // Page on which to add this section of options 
    ); 
     
    // field for user token  
    add_settings_field(   
        'user_token',                      // ID used to identify the field throughout the theme  
        'Client ID',                           // The label to the left of the option interface element  
        'sg_user_token_callback',   // The name of the function responsible for rendering the option interface  
        'sg_plugin_config',                          // The page on which this option will be displayed  
        'general_settings_section',         // The name of the section to which this field belongs  
        array(                              // The array of arguments to pass to the callback. In this case, just a description.  
            '<p class="description">You must update this when you change your softgarden username or password.</p>'  
        )  
    );
    
     // check for whether user wants to display "company" 
    add_settings_field(   
        'company_toggle',                      // ID used to identify the field throughout the theme  
        'Display Company Name',                           // The label to the left of the option interface element  
        'sg_company_name_callback',   // The name of the function responsible for rendering the option interface  
        'sg_plugin_config',                          // The page on which this option will be displayed  
        'general_settings_section',         // The name of the section to which this field belongs
        array(                              // The array of arguments to pass to the callback. In this case, just a description.  
            '<p class="description">Use this is you are displaying jobs from more than one company</p>'  
        )  
    );  
      
      
      $connect_status = get_option('sg_joblist_info');
      $connect_status = $connect_status['sg_connect_status'];
        
        //do not display other fields until plugin is connected to softgarden
        //if ($connect_status == '1') {
            
                //select job board section
                add_settings_section( 
                    'board_select_section',         // ID used to identify this section and with which to register options 
                    'Job Boards',                  // Title to be displayed on the administration page 
                    'sg_job_boards_callback', // Callback used to render the description of the section 
                    'sg_board_display_settings'                           // Page on which to add this section of options 
                ); 
                
                add_settings_field(   
                    'job_boards',                       
                    'Job Boards',                
                    'sg_boards_select_callback',    
                    'sg_board_display_settings',                            
                    'board_select_section'
                );  

        //}//end connect_status check
      
    // Finally, we register the fields with WordPress  
      
    register_setting(  
        'sg_plugin_config',  
        'sg_plugin_config'  
    );
    register_setting(  
        'sg_board_display_settings',  
        'sg_board_display_settings'  
    );
      
} // end sg_initialize_plugin_options  
add_action('admin_init', 'sg_initialize_plugin_options');
 
 
 function sg_connect_callback($args) {  
    
    $html = '<p>Enter your client id from softgarden in order to connect the wordpress plugin to your softgarden account.</p>';   
    $html .= '<p>For detailed instructions on how to find this token, <a href="http://dev.softgarden.de/career-websites-api/authorization/how-to-create-and-obtain-client-credentials/"><strong>follow these steps to create a connection and obtain your ID</strong></a>.</p>'; 
  
    echo $html;  
  
} // end sg_user_token_callback
 
 //build user token input
function sg_user_token_callback($args) {  
  
    $options = get_option('sg_plugin_config');  
  
    $token = $options['user_token'];
      
    $html = '<input type="text" id="show_header" name="sg_plugin_config[user_token]" value="'.$token.'" />';   
    $html .=  $args[0] ;   
  
    echo $html;  
  
} // end sg_user_token_callback

function sg_company_name_callback($args) {  
  
    $options = get_option('sg_plugin_config');  
  
    $token = $options['company_toggle'];
    $html = '<input type="checkbox" id="company_toggle" name="sg_plugin_config[company_toggle]" value="1" ' . checked(1, $options['company_toggle'], false) . '/>'; 
    $html .= '<label for="company_toggle">Show company name as column in job list</label>';   
    $html .=  $args[0] ;   
  
    echo $html;  
  
} // end sg_user_token_callback
  
  
//build job boards list
function sg_boards_select_callback() {
    
        $options = get_option( 'sg_plugin_config' );
        
        $sg_joblist_info = get_option('sg_joblist_info');
        $boards = $sg_joblist_info['sg_boards_list'];
          
            foreach ($boards as $key => $value) { //for each board in array
                echo '
                                <label for="'.$boards[$key][id].'">
                                    <input name="sg_plugin_config[job_boards]" type="radio" id="'.$boards[$key][id].'" value="'.$boards[$key][id].'" ' .checked( $boards[$key][id], $options[job_boards], false ) . ' >
                                '.$boards[$key][name].' ('.$boards[$key][id].')</label></br>';
            } ;//end foreach
  
} // end sg_radio_element_callback 
  
 function sg_get_jobboards() {

    //get plugin database data
    $options = get_option('sg_plugin_config'); 
    $sg_joblist_info = get_option('sg_joblist_info');  
    
    //display connect dialogue instead of error dialogue if no user token entered
    if($options['user_token'] == "") {
        $sg_joblist_info['sg_connect_status'] = '3';
    }
    else {
            //get boards information
                
                $boards_url = 'https://api.softgarden-cloud.com/api/rest/v2/frontend/jobboards';
            
                $ch = curl_init($boards_url);
                
                $sg_user_pwd = $options['user_token'];
                
                curl_setopt($ch, CURLOPT_USERPWD, $sg_user_pwd);
                curl_setopt($ch, CURLOPT_HTTPHEADER, Array('Content-Type: application/json;charset=utf-8'));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
                $boards_output = curl_exec($ch);
                                
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code >= 400) {
                    $sg_joblist_info['sg_connect_status'] = '2';
                }
                else {
                    $sg_joblist_info['sg_connect_status'] = '1';
                }
                
                curl_close($ch);
        
                $boards = json_decode($boards_output, true);
                
                //Alter the options array appropriately
                $sg_joblist_info['sg_boards_list'] = $boards;
         
    }//end if statement to check if user-token has been entered
                
        //Update entire array
        update_option('sg_joblist_info', $sg_joblist_info);
        
 }

 
 function set_jobboard() {
    
        //if only one job board is returned, set it as active job board in the database
        $sg_boards = get_option('sg_joblist_info');
        $boards_count = count($sg_boards['sg_boards_list'], COUNT_RECURSIVE);
            if($boards_count == '4') {
                $boards = $sg_boards['sg_boards_list'];
                $active_board = $boards[0]['id'];
                    $board_selection = get_option('sg_plugin_config');
                    $board_selection['job_boards'] = $active_board;
                    //Update entire array
                    update_option('sg_plugin_config', $board_selection);
            }
    
 }
 
 
 
 

  
function sg_example_plugin_menu() {  
  
    add_plugins_page(  
        'Softgarden Job List',           // The title to be displayed in the browser window for this page.  
        'Softgarden Job List',           // The text to be displayed for this menu item  
        'manage_options',            // Which type of users can see this menu item  
        'sg_plugin_options',   // The unique ID - that is, the slug - for this menu item  
        'sg_plugin_display'    // The name of the function to call when rendering the page for this menu  
    );
  
} // end sg_example_theme_menu  
add_action('admin_menu', 'sg_example_plugin_menu');  
  
/** 
 * Renders a simple page to display for the theme menu defined above. 
 */  
function sg_plugin_display() {  
  
  ?>
  
    <?php //link to stylesheet
        wp_enqueue_style(
              'sg_joblist_styles',
              ''.plugins_url( 'sg_styles.css' , dirname(__FILE__) ).''
        );
    ?>

    <!-- Create a header in the default WordPress 'wrap' container -->  
    <div class="wrap">  
  
        <!-- Add the icon to the page -->  
        <?php screen_icon('plugins'); ?>
        <h2>Softgarden Job List Options</h2> 
        <?php sg_get_jobboards(); ?>
            
        <!-- Make a call to the WordPress function for rendering errors when settings are saved. -->  
        <?php settings_errors(); ?>  
  
        <!-- Create the form that will be used to render our options -->  
        <form method="POST" action="options.php" class="sg-config-wrap">
            
            <?php settings_fields( 'sg_plugin_config', 'sg_board_display_settings' ); ?>  
            <?php
                do_settings_sections( 'sg_plugin_config' );
                
                $sg_joblist_info = get_option('sg_joblist_info');  
                if($sg_joblist_info['sg_connect_status'] == '2') {
                                echo "<span class='sg-error'>Something went amiss. Make sure your client id is correct.</span>";
                }
                if($sg_joblist_info['sg_connect_status'] == '3') {
                                echo "<span class='sg-startup'>Connect to your softgarden account to start!</span>";
                }
            ?>
            
            <?php
                $sg_boards = get_option('sg_joblist_info');
                $connect_status = $sg_boards['sg_connect_status'];
            
                if($connect_status == '1') {
                    
                    $boards_count = count($sg_boards['sg_boards_list'], COUNT_RECURSIVE);
                    
                        if($boards_count != 0) {
                            if($boards_count != '4') {
                                do_settings_sections( 'sg_board_display_settings' );
                            }
                            else {
                                set_jobboard();
                            }
                        }
                        else {
                            echo "<span class='sg-error'>No job boards found -- make sure your client id is correct</span>";    
                        }
                        
                    echo '
                        <div class="sg-shortcode-wrap">
                            <h3>Job List Shortcode</h3>
                            <p>
                                Adding the job list to your site is as simple as copying and pasting the <strong>shortcode</strong> below to a page. Just open or create a page or post and add the shortcode where you would like the job list to appear. 
                            </p>
                            <label for="show_header">Shortcode</label>
                            <input type="text" id="softgarden_joblist_shortcode" name="softgarden_joblist_shortcode" value="[softgarden_joblist]">
                        </div><!--end of sg-shortcode-wrap-->
                    ';
                    
                }
            ?>
            
            <?php submit_button(); ?>
            
        </form>
        
        <aside class="sg-config-aside">
            <h3>Softgarden</h3>
            <p>
                Don't have an account? 
                <a href="http://softgarden.de">Try softgarden free for 30 days</a>
            </p>
            <h4>Links and Support</h4>
            <ul>
                <li><a href="http://www.softgarden.de/">Softgarden</a></li>
                <li><a href="http://www.softgarden.de/unternehmen/kontakt/">Contact Softgarden</a></li>
                <li><a href="http://dev.softgarden.de/">Developer Support</a></li>
            </ul>
            
        </aside>
    </div><!-- /.wrap -->  
<?php  
      
} // end sg_plugin_display  

?>