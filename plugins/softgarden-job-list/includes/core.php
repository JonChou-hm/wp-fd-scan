<?php
/*
softgarden job list
*/

function set_sg_refresh() {
      $connect_status = get_option('sg_joblist_info');
      $connect_status = $connect_status['sg_connect_status'];
      
        if($connect_status == '1') {
            //set time schedule via wp-cron if connected to API
            if( !wp_next_scheduled( 'sg_joblist_refresh' ) ) {  
                wp_schedule_event( time(), 'daily', 'sg_joblist_refresh' );  
            }
            add_action( 'sg_joblist_refresh', 'sg_get_jobs' );
        }
        else {
            wp_clear_scheduled_hook( 'sg_joblist_refresh');
        }
        
}

set_sg_refresh();

 function sg_get_jobs() {
    
    $options = get_option('sg_plugin_config'); 
    $sg_joblist_info = get_option('sg_joblist_info');

        $connect_status = $sg_joblist_info['sg_connect_status'];  
       //get jobs from job board -- requires access_token and jobboard_id
           
         if($connect_status == '1') {
            
           //get saved jobboard id from db
           $sg_plugin_config = get_option('sg_plugin_config');
           $jobboard_id = $sg_plugin_config['job_boards'];
           
           $jobs_url = 'https://api.softgarden-cloud.com/api/rest/v2/frontend/jobboards/'.$jobboard_id.'/jobs';
           
                   $cf = curl_init($jobs_url);
                       
                       $sg_user_pwd = $sg_plugin_config['user_token'];
                
                       curl_setopt($cf, CURLOPT_USERPWD, $sg_user_pwd);
                       curl_setopt($cf, CURLOPT_HTTPHEADER,  Array('Content-Type: application/json;charset=utf-8'));    
                       curl_setopt($cf, CURLOPT_RETURNTRANSFER, true);
                     
                       $jobs_output = curl_exec($cf);
                       curl_close($cf);
            
                       $jobs = json_decode($jobs_output, true);
                       
                       //save jobs array to database
                        $sg_joblist_info = get_option('sg_joblist_info');
                        $sg_joblist_info['sg_jobslist'] = $jobs;
                        
                       //Update entire array
                       update_option('sg_joblist_info', $sg_joblist_info);
         }//end connect status if statement
}


    //create shortcode [softgarden_joblist]
    add_shortcode("softgarden_joblist", "sg_show_jobs");
    
    //display job from database
    function sg_show_jobs() {
        
         //link to stylesheet
        wp_enqueue_style(
              'sg_joblist_styles',
              ''.plugins_url( 'sg_styles.css' , dirname(__FILE__) ).''
        );
        wp_enqueue_script("jquery");
        wp_enqueue_script(
              'sg-jobsearch',
              ''.plugins_url( 'sg_listsearch.js' , dirname(__FILE__) ).''
        );
        //get job array from database
        $sg_joblist_info = get_option('sg_joblist_info');
        
        $sg_joblist = $sg_joblist_info['sg_jobslist'];
        
        //build a filter: see http://cdpn.io/xKkzL
        $connect_status = $sg_joblist_info['sg_connect_status'];
         
        if($sg_joblist == '') {
            $sg_joblist_string = '<span class="sg-no-jobs">no jobs found</span>';
        }
        else {
            
            $sg_plugin_config = get_option('sg_plugin_config');
            $show_company = $sg_plugin_config['company_toggle'];


                
            $sg_joblist_string = '<div class="sg-search-wrap" id="sg-search-wrap"><label for="sg-search-input">Search Jobs</label><input type="text" id="sg-search-input" placeholder="find the right position" /><span class="job-count"><strong id="sg-job-count"></strong> positions</span></div>';
                
            if($show_company == '1') {  
            $sg_joblist_string .= '<ul class="sg-jobs-list  sg-show-company" id="sg-jobs-list">';
            }
            else {
            $sg_joblist_string .= '<ul class="sg-jobs-list" id="sg-jobs-list">';
            }
            
            
                    $sg_joblist_string .= '<li class="job-item job-header"><span class="sg-name">Position</span><span class="sg-place">Location</span><span class="sg-company">Company</span><span class="sg-date">Date</span></li>';
                
                $sg_joblist = $sg_joblist['results'];
                //build list of available job boards
                foreach ($sg_joblist as $key => $value) {
                        $visibility = $sg_joblist[$key]['config']['softgardenvisibility'][0];
                        if($visibility == 'visible') {
                        
                            $job_id = $sg_joblist[$key]['jobPostingId'];
                            $job_apply_link = $sg_joblist[$key]['applyOnlineLink'];
                            $site_home_url = home_url();
                            $job_ad_link =  $site_home_url.'/wp-admin/admin-ajax.php?action=full_job_ad_page';
                            $job_name = $sg_joblist[$key]['title'];
                            $job_place = $sg_joblist[$key]['config']['ProjectLocationGerman'][0];
                            $job_company = $sg_joblist[$key]['config']['company'][0];
                            $job_date = $sg_joblist[$key]['jobStartDate'];
                            
                            
                            //translate date to human-readable date
                                $job_date = $job_date / 1000;
                                $job_date =  date("d/m/y", $job_date);
                                
                                $sg_joblist_string .= '<li class="job-item sg-job sg-in" data-id="'.$job_id.'"><a class="sg-name" target="_blank" href="'.$job_ad_link.'&sgjobid='.$job_id.'">'.$job_name.'</a><span class="sg-place"><label>Location</label>'.$job_place.'</span><span class="sg-company" title="'.$job_company.'"><label>Company</label>'.$job_company.'</span><span class="sg-date"><label>Date</label>'.$job_date.'</span></li>';
                        }
                } ;
                
                $sg_joblist_string .= '<li class="sg-empty-state" id="sg-empty-state">No jobs found.</li></ul>';
            
        }
        
        return $sg_joblist_string;
        
    }

?>