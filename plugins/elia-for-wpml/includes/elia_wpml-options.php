<?php
 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly      
add_action('admin_menu', 'ELIA_add_admin_menu');
//add_action('admin_init', 'ELIA_settings_init');


    

function ELIA_add_admin_menu()
{
    add_menu_page(
        'Elia for WPML Settings',
        'Elia for WPML',
        'manage_options',
        'elia_wpml',
        'ELIA_options_page',
        plugin_dir_url(__FILE__) . '/images/v-16x16.png'
    );
}
/*
function ELIA_settings_init()
{
    wp_enqueue_style('rv-style', plugin_dir_url(__FILE__) . 'css/elia_wpml-admin.css');


    add_settings_section(
        'ELIA_pluginPage_section',
        null,
        'ELIA_settings_section_callback',
        'pluginPage'
    );

    add_settings_field(
        'ELIA_API_Key',
        __('API Information', 'wordpress'),
        'ELIA_text_api_key_render',
        'pluginPage',
        'ELIA_pluginPage_section'
    );


    add_settings_section(
        'ELIA_pluginPage_section_bg',
        null,
        'ELIA_settings_section_callback_bg',
        'pluginPage'
    );

    add_settings_field(
        'ELIA_API_Key',
        __('Background color', 'wordpress'),
        'ELIA_bg_render',
        'pluginPage',
        'ELIA_pluginPage_section_bg'
    );

    $options = get_option('ELIA_settings');
    if(!$options[ 'api_id' ] || $options[ 'api_id' ] ==="" ){
        add_settings_error( 'ELIA_text_api_key', 'ELIA_text_api_key', "You have no value as the current API ID.", 'error' );
    }
    if(!$options[ 'api_key' ] || $options[ 'api_key' ] ==="" ){
        add_settings_error( 'ELIA_text_api_key', 'ELIA_text_api_key', "You have no value as the current API Key.", 'error' );
    }
}

function ELIA_text_api_key_render()
{
    $options = get_option('ELIA_settings');
    echo 'API KEY<input class="form-control" type="text" name="ELIA_settings[api_id]" value="' . $options['api_id'] . '">';
    echo 'API ID<input class="form-control" type="text" name="ELIA_settings[api_key]" value="' . $options['api_key'] . '">';
}

function ELIA_bg_render()
{
    $options = get_option('ELIA_settings');
    echo 'Backgound color: <input class="form-control" type="color" name="ELIA_settings[bg_color]" value="' . $options['bg_color'] . '">';
}

function ELIA_settings_section_callback()
{
    echo "<h6 class='text-secondary text-center mt-2 mb-2'>You will need an API Key and API id to use the service.</h6>";
}

function ELIA_settings_section_callback_bg()
{
    echo "<h6 class='text-secondary text-center mt-2 mb-2'>Set the selected text background color.</h6>";
}
*/
function ELIA_options_page()
{
    $eliaLogo = plugin_dir_url(__FILE__) . '/images/elia_W.webp';
    $puntueusLogo = plugin_dir_url(__FILE__) . '/images/Isologotipo%20positivo.webp';
    $ajaxPath = plugin_dir_url(__FILE__) . 'ajax.php';

    echo esc_html(settings_errors());

    $html = '
<style type="text/css">
    body{
        font-family: "Roboto", sans-serif;
        background-color: #E9ECEF;
        font-weight: 300;
    }

    .footer-sep{
        padding-bottom: 400px !important;
    }

    @media (max-width: 800px) {
        .footer-sep{
            padding-bottom: 1000px !important;
        }
    }
</style>
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>


<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">

  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/mdbootstrap/4.7.6/js/mdb.min.js"></script><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/mdbootstrap/4.7.6/css/mdb.min.css" />


<style type="text/css">
  html,body{
    background-color: #1A3AAB;
    background: -webkit-gradient(linear, left top, right top, from(#1A3AAB), to(#00ACA9));
    background: linear-gradient(to right, #1A3AAB, #00ACA9);
  }

.text-white {
    color: #fff !important;
}
</style>
<div id="container_eus">
      <div class="container mb-4" style="margin-top: 2rem;">
          <div class="row align-items-center">

            <div class="col-md-3 offset-md-3">
              <a href="" class="d-flex justify-content-center">
                <img src="' . esc_html($eliaLogo) . '" width="120" class="d-inline-block align-top" alt="">
              </a>        
              </div>
              <div class="col-md-3">
                  <a href="" class="d-flex justify-content-center">
                    <img src="' . esc_html($puntueusLogo) . '" width="170" class="d-inline-block align-top" alt="">
                  </a>
              </div>

          </div>
        </div>

        <section class="page-section" id="clients">
          <div class="container" style="color: #fff !important;">

            <div class="pr-lg-4 mb-7 text-center mb-5">
              <h2 class="section-heading text-white">' . __( "Zorionak!<br> Elia Wordpress plugina instalatuta duzu. Zure webgunearen edukia itzultzen hasteko, osatu azpiko eremuak." ) . '</h2>
              <p class="section-subheading text-white">' . __( "GOGORATU ELIA ERABILTZEKO EZINBESTEKOA DELA WPML INSTALATUTA ETA AKTIBATUTA IZATEA" ) . ' <a href="https://wpml.org/" style="color: white">' . __( "(https://wpml.org/)" ) . ' </a></p>              
              <p class="section-subheading text-white">' . __( "LAGUNTZA BEHAR DUZU?" ) . ' <a href="https://puntu.eus/laguntza/" style="color: white">' . __( "(https://puntu.eus/laguntza/)" ) . ' </a></p>             
              <!--<p> So anyone who registers a .eus domain and uses the WordPress platform can translate their website content with the <a href="https://wordpress.org/plugins/itzultzailea/">plugin</a>.  </p>-->

              <!--
              <p class="section-subheading text-white"><a href="https://elia.eus/register_puntueus">Register your .eus web to start using the Elia with WPML.</a> </p>

              <p class="section-subheading text-white">Contact: info@elia.eus</p>
              -->
            </div>
          </div>
        </section>


<div id="register_form" class="bg-white rounded p-4 mx-auto z-depth-1" style="max-width: 40rem;">
    <h4>Erregistroa</h4>
    <form method="POST" name="elia_wpml" class="form-login" onsubmit="return validateFormEUS()">
      <input type="hidden" name="csrfmiddlewaretoken" value="3jebDMNCCJmX5pofloidpIbloBIYSnfKMtvpRF8ZHjWeRGopGTbGtUvCGYlfQ8DY">

      <!-- User email -->
      <div class="form-group md-form mb-0 ">
        <label for="email">Helbide elektronikoa*</label>
        <input type="email" name="email" id="email" class="form-control" value="">
      </div>

      <div class="form-row">
        <div class="col">
          <div class="form-group md-form mb-0 ">
            <label for="first_name">Izena*</label>
            <input type="text" name="first_name" id="first_name" class="form-control" value="" pattern=".{1,}">
          </div>
        </div>

        <div class="col">
          <div class="form-group md-form mb-0 ">
            <label for="last_name">Abizenak*</label>
            <input type="text" name="last_name" id="last_name" class="form-control" value="" pattern=".{1,}">
          </div>
        </div>
      </div>
      

      <!-- Company -->
      <div class="form-group md-form input-group ">
        <input type="url" name="company" id="company" class="form-control" placeholder="https://xxxxxxxxxxx.eus*">
      </div>


      <div class="form-group md-form">
        <p><strong>Datuen babeserako oinarrizko informazioa</strong></p>
        <p><strong>Arduraduna:</strong> ELEKA INGENIARITZA LINGUISTIKOA SLU</p>
        <p><strong>Helburua:</strong> Erabiltzaile-kontua sortzea eta egindako eskaerak zein kontsultak kudeatzea.</p>
        <p><strong>Eskubideak:</strong> Edozein unetan baimena atzera bota, tratamenduaren aurka jo, datuak kontsultatu, zuzendu edo ezabatzeko eskubidea duzu, horretarako posta elektroniko bat bidali helbide honetara: <a href="mailto:datuensegurtasuna@elhuyar.eus" class="text-elhuyar-dark">datuensegurtasuna@elhuyar.eus</a>.</p>
        <p><strong>Informazio gehigarria:</strong> Datuak babesteari buruzko informazio gehigarria eta zehatza hemen kontsulta dezakezu: <a href="/info/pribatutasun_politika" target="_blank" class="text-elhuyar-dark">Pribatutasun-politika</a>.</p>
      </div>
      <!-- Terms of use -->
      <div class="form-check form-group">
        <input type="checkbox" class="form-check-input" id="exampleCheck1" name="terms_of_use" style="position: absolute !important; margin-top: .3rem !important; margin-left: -1.25rem !important;">
        <label class="form-check-label" for="exampleCheck1">Baldintza hauek irakurri eta onartzen ditut</label>
      </div>

      <button id="erregistratu" style="display: inline-block;" type="submit" class="btn btn-elhuyar-dark btn-block waves-effect waves-light">Erregistratu</button>
    </form>

  </div>
</div>

<style type="text/css">

/**** COLORS ****/
/* 
Main color: green
Web: #00ACA9
RGB: R 0 G 172 B 169

Main color: blue
Web: #1A3AAB
RGB: R 26 G 58 B 171

Light grey: #E9ECEF
*/


.bg-trama-elhuyar{
    background: url(/static/elhuyar/img/trama_3.svg);
    background-position: -52rem 8rem, 55rem 63rem;
    background-repeat: no-repeat;
    background-size: 80rem, 80rem;
    background-color: #E9ECEF;
}
.bg-trama-elhuyar-green{
    background: url(/static/elhuyar/img/trama_5.webp);
    background-position: -22rem 1rem, 55rem 63rem;
    background-repeat: no-repeat;
    background-size: 80rem, 80rem;
    background-color: white;
}

.bg-gradient-elhuyar{
    background: #1A3AAB;
    background: -webkit-gradient(linear, left top, right top, from(#1A3AAB), to(#00ACA9));
    background: linear-gradient(to right, #1A3AAB, #00ACA9);
}

.bg-elhuyar{
    background-color: #00ACA9 !important;
    color: white !important;
}

.bg-elhuyar-dark{
    background-color: #1A3AAB !important;
    color: white !important;
}

.navbar.header-elhuyar{
    background: white !important;
    padding: 1.5rem 3rem !important;
}

.navbar .nav-item .nav-link{
    color: #1A3AAB !important;
    font-weight: 400;
    padding-left: 2rem; 
    padding-right: 2rem;
}

.navbar .nav-item.active{
    color: #00ACA9 !important;
}
.navbar .nav-item.elhuyar-nav-item-hover:hover{
    color: #00ACA9 !important;
}

.border-bottom{
    border-bottom: 1px solid rgba(26, 58, 171, 0.2) !important;
}

td, th{
    color: #4F483C !important;
}
.dropdown-item{
    color: #4F483C !important;
}

.alert-elhuyar {
    color: white;
    background-color: #1A3AAB; 
    border-color: #1A3AAB;
}

.alert-elhuyar-dark {
    color: #4F483C;
    background-color: #CAC7C4;
    border-color: #8C8880;
}

.btn-xs{
    padding: .5rem .75rem;
}
.btn-elhuyar-min{
    background-color: transparent !important;
    color: #4F483C !important;
    border: 1px solid #4F483C;
    box-shadow: none !important;
}
.btn-elhuyar-min:hover{
    background-color: rgba(0,0,0,0.05) !important;
    color: #00ACA8 !important;
}

.btn-elhuyar{
    background-color: #00ACA9 !important;
    color: white !important;
    /*font-weight: 400 !important;*/
}
.btn-elhuyar:hover{
    background-color: rgba(0, 172, 169, 0.8) !important;
    color: white !important;
}
.btn-elhuyar-white{
    background-color: transparent !important;
    color: white !important;
    border: 1px solid white !important;
    /*font-weight: 400 !important;*/
}
.btn-elhuyar-white:hover{
    background-color: rgba(255, 255, 255, 0.1) !important;
    color: white !important;
}
.btn-elhuyar-dark{
    background-color: #1A3AAB !important;
    color: white !important;
}
.btn-elhuyar-dark:hover{
    background-color: rgba(26, 58, 171, 0.8) !important;
    color: white !important;
}
.btn-elhuyar-dark-65{
    background-color: #8C8880 !important;
    color: white !important;
}
.btn-elhuyar-dark-65:hover{
    background-color: #4F483C !important;
    color: white !important;
}

.text-elhuyar{
    color: #00ACA9 !important;
}

.text-elhuyar-dark{
    color: #1A3AAB !important;
}

.md-form input[type=date]:focus:not([readonly]), .md-form input[type=datetime-local]:focus:not([readonly]), .md-form input[type=email]:focus:not([readonly]), .md-form input[type=number]:focus:not([readonly]), .md-form input[type=password]:focus:not([readonly]), .md-form input[type=search-md]:focus:not([readonly]), .md-form input[type=search]:focus:not([readonly]), .md-form input[type=tel]:focus:not([readonly]), .md-form input[type=text]:focus:not([readonly]), .md-form input[type=time]:focus:not([readonly]), .md-form input[type=url]:focus:not([readonly]), .md-form textarea.md-textarea:focus:not([readonly]) {
    -webkit-box-shadow: 0 1px 0 0 var(--secondary-theme-color);
    box-shadow: 0 1px 0 0 var(--secondary-theme-color);
    border-bottom: 1px solid var(--secondary-theme-color);
}
.md-form input[type=date]:focus:not([readonly])+label, .md-form input[type=datetime-local]:focus:not([readonly])+label, .md-form input[type=email]:focus:not([readonly])+label, .md-form input[type=number]:focus:not([readonly])+label, .md-form input[type=password]:focus:not([readonly])+label, .md-form input[type=search-md]:focus:not([readonly])+label, .md-form input[type=search]:focus:not([readonly])+label, .md-form input[type=tel]:focus:not([readonly])+label, .md-form input[type=text]:focus:not([readonly])+label, .md-form input[type=time]:focus:not([readonly])+label, .md-form input[type=url]:focus:not([readonly])+label, .md-form textarea.md-textarea:focus:not([readonly])+label {
    color: #00ACA8 !important;
    color: var(--secondary-theme-color) !important;
}
.md-form-elhuyar-light.md-form input[type=date]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=datetime-local]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=email]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=number]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=password]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=search-md]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=search]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=tel]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=text]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=time]:focus:not([readonly]), .md-form-elhuyar-light.md-form input[type=url]:focus:not([readonly]), .md-form-elhuyar-light.md-form textarea.md-textarea:focus:not([readonly]) {
    -webkit-box-shadow: 0 1px 0 0 var(--main-theme-color);
    box-shadow: 0 1px 0 0 var(--main-theme-color);
    border-bottom: 1px solid var(--main-theme-color);
}
.md-form textarea~label.active{
    color: inherit !important;
}




/* width */
::-webkit-scrollbar {
  width: 7px !important;
}

/* Track */
::-webkit-scrollbar-track {
  /*background: var(--main-theme-color) !important; */
}
 
/* Handle */
::-webkit-scrollbar-thumb {
    background: #1A3AAB !important;
}

/* Handle on hover */
::-webkit-scrollbar-thumb:hover {
    background: rgba(26, 58, 171, 0.8) !important;
}


.pointer{
    cursor: pointer;
}

textarea.minimal, input.minimal{
    border: none !important;
    background-color: transparent !important;
    resize: none !important;
    outline: none !important;
    box-shadow: none !important;
    border-radius: 0 !important;
}

.footer-left{
    display: inline-block; 
    text-align: left;
}

.text-left{
    padding-left: 2px;
}

/*.interactive{
    padding: 0em 0.25rem 0em 0.25rem;
}*/

.interactive:hover{
    background-color: rgba(0, 0, 0, 0);
    /*background-color: #1A3AAB;
    color: rgba(255, 255, 255, 1);*/
    color: #1A3AAB;
    cursor: pointer;
    /*border-radius: 0.2rem;
    padding: 0em 0.25rem 0em 0.25rem;*/
}

.popup{
    position: absolute;
    z-index: 1;
    border-radius: 0.25rem;
    background-color: rgba(255, 255, 255, 1);
    color: black;
    padding: 0;
    box-shadow: rgba(0, 0, 0, 0.24) 0px 3px 8px;
    max-height: 75%;
    overflow: auto;
}

.popup li{
    padding: 0em 1em 0em 1em;
    border-bottom: 1px solid rgba(0,0,0,.1)
}

.popup li:hover{
    background-color: #1A3AAB;
    color: rgba(255, 255, 255, 1);
    cursor: pointer;
}

.nobull{
    list-style-type: none;
}

.glossary-marked{
    color: #00ACA9;
    padding: none;
}

.unfocus{
    color: rgba(0,0,0,0.3);
}

.flex-row{
    display: flex;
    flex-direction: row;
}

.flex-grow-auto{
    flex-basis: auto;
    flex-grow: 1;
}

.glossary-box a{
    color: inherit;
    font-weight: 400;
}

.glossary-box{
    color: #dee2e6;
}

.glossary-box:hover{
    color: #00ACA9;
}

        #spinner {
            display: inline-block;
            width: 25px;
            height: 25px;
            border: 5px solid #ccc;
            border-top: 5px solid #000;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            transform: translate(-50%, -50%);
        }

</style>

<script type="text/javascript">
function validateFormEUS() {
  $("#erregistratu").html(`<div id="spinner"></div>`);
  $("#erregistratu").prop("disabled", true);
  var errors = "";
  var email = document.forms["elia_wpml"]["email"].value;
  if (email == "" || email == null) {
    errors = errors + "Emaila bete behar da\n";
  }
  var first_name = document.forms["elia_wpml"]["first_name"].value;
  var last_name = document.forms["elia_wpml"]["last_name"].value;
  if (first_name == "" || first_name == null || last_name == "" || last_name == null) {
    errors = errors + "Izen eta abizenak bete behar dira\n";
  }
  var company = document.forms["elia_wpml"]["company"].value;
  if (company == "" || company == null) {
    errors = errors + "URLa bete behar da\n";
  }
  else if(!company.endsWith(".eus")){
    errors = errors + "Webgune hori ez da .eus webgune egokia\n";
  }
  var terms_of_use = document.forms["elia_wpml"]["terms_of_use"].checked;
  if (terms_of_use == "" || terms_of_use == null || !terms_of_use ) {
    errors = errors + "Erabilera baldintzak onartu behar dituzu\n";
  }
  if (errors !=""){
    $("#erregistratu").html(`Erregistratu`);
    $("#erregistratu").prop("disabled", false);    
    alert(errors);
    return false;
  }
  else{
    $.ajax({
        url: "' . esc_html($ajaxPath) . '",
        type: "POST",
        data: { email: email, first_name: first_name, 
            last_name: last_name, company: company, terms_of_use: terms_of_use
         },
        success: function(response) {
            obj = JSON.parse(response);
            console.log(obj);
            if(obj.success){
                $("#container_eus").html(`<div class="bg-white rounded z-depth-1 p-4 mx-auto my-5" style="max-width: 500px;"> <i class="fas fa-envelope d-block text-center fa-4x mb-3 animated swing"></i> <h5>Datuak ongi bidali dira. Orain datuak baliozkotzen ari gara. Prozesu honek egun batzuez iraun dezake. Elia erabilgarri izan bezain laster zure kredentzialak e-mail bidez jasoko dituzu. Gogoratu Elia erabiltzeko ezinbestekoa dela WPML plugina instalatuta eta aktibatuta izatea. </h5></div>`);
            }
            else{
                var errors2 = "Errore ezezaguna: info@elia.eus helbidearekin kontaktuan jarri.";
                if (obj.error){
                    errors2 = "";
                    obj2 = JSON.parse(obj.error);
                    for (let key in obj2){
                        console.log(key);
                        if (obj2.hasOwnProperty(key)) { 
                            errors2 = errors2 + obj2[key][0].message + "<br>";
                        }                    
                    }
                }
                $("#container_eus").html(`<div class="bg-white rounded z-depth-1 p-4 mx-auto my-5" style="max-width: 500px;"> <i class="fas fa-envelope d-block text-center fa-4x mb-3 animated swing"></i> <h5>ERROREA:</h5><p class="text-elhuyar">` + errors2 + `</p></div>`);

            }
            return false;
        },
        error: function(xhr, status, error) {
            //$("#container_eus").html("An error occurred: " + xhr.responseText);
                $("#container_eus").html(`<div class="bg-white rounded z-depth-1 p-4 mx-auto my-5" style="max-width: 500px;"> <i class="fas fa-envelope d-block text-center fa-4x mb-3 animated swing"></i> <h5>ERRORE EZEZAGUNA</h5> </div>`);

            return false;
        }
    });
    return false;
  }
  return false;
}
</script>
';



    echo $html;

    // Define the path to the WordPress root directory
    $wp_root_path = realpath(dirname(dirname(dirname(dirname(dirname(__FILE__))))));

    // Define the path to the wp-config.php file
    $wp_config_path = $wp_root_path . '/wp-config.php';

    //echo $wp_config_path;
    //echo '<br>';
    // If wp-config.php is not found in the current directory, check the parent directory
    if (!file_exists($wp_config_path)) {
        $wp_config_path = dirname(__FILE__) . '/wp-config.php';
        //echo $wp_config_path;
        //echo '<br>';
    }
    // If wp-config.php is not found in the current directory, check the parent directory
    if (!file_exists($wp_config_path)) {
        $wp_config_path = dirname(__FILE__, 2) . '/wp-config.php';
        //echo $wp_config_path;
        //echo '<br>';
    }
    // If wp-config.php is not found in the current directory, check the parent directory
    if (!file_exists($wp_config_path)) {
        $wp_config_path = dirname(__FILE__, 3) . '/wp-config.php';
        //echo $wp_config_path;
        //echo '<br>';
    }
    // If wp-config.php is not found in the current directory, check the parent directory
    if (!file_exists($wp_config_path)) {
        $wp_config_path = dirname(__FILE__, 4) . '/wp-config.php';
        //echo $wp_config_path;
        //echo '<br>';
    }
    // If wp-config.php is not found in the current directory, check the parent directory
    if (!file_exists($wp_config_path)) {
        $wp_config_path = dirname(__FILE__, 5) . '/wp-config.php';
        //echo $wp_config_path;
        //echo '<br>';
    }


    $activation_line = "define('WPML_TP_DEFAULT_SUID', 'a6e8dddbaf6ced47b22019044c345d52');";
    $test_line = "a6e8dddbaf6ced47b22019044c345d52";

    // Check if the wp-config.php file exists
    if (file_exists($wp_config_path)) {
        if (is_writable($wp_config_path)) {
            // Read the contents of wp-config.php into a variable
            $wp_config_contents = file_get_contents($wp_config_path);
            // Now, you can work with the contents of the wp-config.php file
            //echo esc_attr($wp_config_contents);

            if( strpos($wp_config_contents, $test_line) !== false) {
                // do stuff
            }
            else{
                //file_put_contents($wp_config_path, PHP_EOL . $activation_line . PHP_EOL, FILE_APPEND);
                $search = '$table_prefix'; // String to find
                $lines = file($wp_config_path); // Read file into array
                $output = '';

                foreach ($lines as $line) {
                    $output .= $line; // Add the current line
                    if (strpos($line, $search) !== false) {
                        $output .= $activation_line; // Insert before the matching line
                    }
                }
                // Write back to the file
                file_put_contents($wp_config_path, $output);
            }

        }
        else{
            echo "wp-config.php is not writable. Check file permissions.";
        }


    } else {
        // Handle the case where wp-config.php does not exist
        echo 'wp-config.php not found';
    }


}

