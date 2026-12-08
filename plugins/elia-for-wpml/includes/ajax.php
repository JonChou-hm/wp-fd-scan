<?php

require_once("../../../../wp-load.php");

    //echo json_encode(phpinfo());
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        //echo json_encode("SIUUU");
        $email = $_POST['email'];
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $company = $_POST['company'];
        $terms_of_use = $_POST['terms_of_use'];

        
        //$url = "http://localhost:8889/api/register_user";
        $url = "https://wpml.elia.eus/api/register_user";
/*
        $body = array(
            'email'    => $email,
            'first_name'   => $first_name,
            'last_name' => $last_name,
            'company' => $company,
            'terms_of_use' => $terms_of_use
        );
                
        $args = array(
            //'body'        => json_encode($body),
            'body'        => $body,
            'method'      => 'POST',
            'timeout'     => 100,
            'redirection' => 100,
            'httpversion' => '1.0',
            'blocking'    => true,
            'headers'     => array('content-type' => 'multipart/form-data'),
            'cookies'     => array()
        );







        $response = wp_remote_post( $url, $args );
        $body = json_decode(wp_remote_retrieve_body( $response ), true);
        //error_log(print_r($body, true));
        echo json_encode($body);

*/


        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => array('email' => $email,'company' => $company,'first_name' => $first_name,'last_name' => $last_name,'terms_of_use' => $terms_of_use),
        ));

        $response = curl_exec($curl);

        curl_close($curl);
        echo $response;






    } else {
        echo "Invalid request.";
    }

?>