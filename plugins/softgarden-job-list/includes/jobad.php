<?php
/*
softgarden job advertisement
*/

      $sgjobid = $_GET['sgjobid'];

      if(isset($sgjobid)) {
            sg_build_jobad();
      }
      function sg_build_jobad() {
            $sgjobid = $_GET['sgjobid'];
            
            $sg_user_pwd = get_option('sg_plugin_config');
            $sg_user_pwd = $sg_user_pwd['user_token'];
                              
            $sg_ad_url = 'https://api.softgarden-cloud.com/api/rest/v2/frontend/jobs/'.$sgjobid.'';
            
                  $cm = curl_init($sg_ad_url);
                   
                  curl_setopt($cm, CURLOPT_USERPWD, $sg_user_pwd);
                  curl_setopt($cm, CURLOPT_HTTPHEADER,  Array('Content-Type: application/json;charset=utf-8'));    
                  curl_setopt($cm, CURLOPT_RETURNTRANSFER, true);
                
                  $jobs_ad_output = curl_exec($cm);
                  $code = curl_getinfo($cm, CURLINFO_HTTP_CODE);
                  if ($code == 401) {
                          echo "Job not found";
                      }
                  else if ($code == 403) {
                          echo "Job not found";
                      }
                  else if($code == 500) {
                          echo "Job not found";
                      }
                      
                  curl_close($cm);
                  echo $jobs_ad_output;
                  

      }
      
?>