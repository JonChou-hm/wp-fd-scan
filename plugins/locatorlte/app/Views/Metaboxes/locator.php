<!DOCTYPE html>
<html>
  <head>
    <meta name="viewport" content="initial-scale=1.0, user-scalable=no">
    <meta charset="utf-8">
    <style>
      /* Always set the map height explicitly to define the size of the div
       * element that contains the map. */
      #map {
        height: 300px;
        width: 600px;
      }
      /* Optional: Makes the sample page fill the window. */
      html, body {
        height: 100%;
        margin: 0;
        padding: 0;
      }

      label.label_locator {
          font-weight: bolder;
          /* padding-right: 140px; */
          display: inline-block;
          width: 300px;
          text-align: right;
          padding-right: 120px;
      }

      input#pac-input {
          width: 400px;
      }

      #map{
        margin: 0 auto;        
      }
    </style>
  </head>

<?php $options = json_decode( get_option('locator_settings') ); ?>

  <body>

<?php  if( !is_null( $options->mapapi_key ) && !empty( $options->mapapi_key ) && $options->mapapi_key != ""  ): ?>

    <div>

      <label class="label_locator">Search Location: </label>
      <input type="text" id="pac-input" name="short_address" value="<?php echo ( isset( $short_address ) ) ? $short_address : ''; ?>">

      <h4>Map: </h4>
      <div id="map"></div>
    </div>

    <br>
    <hr>
    <br>

    <div>
      <label class="label_locator">Longitude: </label> 
      <input type="text" name="long"  id="longitude"  placeholder="Longitude Of Location" 
      value="<?php echo ( isset( $long ) && !empty($long) ) ? sanitize_text_field( $long ) : '';  ?>">

      <span><i> Note: Longitude Will be auto-calculated once location has been selected on above map </i> </span>

    </div>

    <br>
    <hr>
    <br>
    
    <div>  
      <label class="label_locator">Latitude: </label>
      <input type="text" name="lat"  id="latitude"  placeholder="Latitude Of Location" 
      value="<?php echo ( isset( $lat ) && !empty($lat) ) ? sanitize_text_field( $lat ) : '';  ?>">

      <span><i> Note: Latitude Will be auto-calculated once location has been selected on above map </i> </span>

    </div>

    <br>
    <hr>
    <br>

    <div>
      <label class="label_locator">Branch Code:</label>
      <input type="text" name="code" id="code" placeholder="Branch Code" value="<?php echo ( isset( $code ) ) ? sanitize_text_field( $code ) : '';  ?>">
    </div>

     <br>
    <hr>
    <br>

    <div>

      <label class="label_locator">Short Desc: </label><textarea name="short_desc"><?php echo isset( $short_desc ) ? sanitize_text_field( $short_desc ) : ''; ?></textarea>
    </div>

    <br>
    <hr>
    <br>

    <div>

      <?php $pl_url = plugins_url( 'assets/images/' , dirname( dirname( dirname( __FILE__ ) ) ) ); ?>

      <label class="label_locator">Select Icon: </label>
      <img src="<?php echo $pl_url . 'pointer_1.png'; ?>" height="30"> 
        <input type="radio" name="pointer" checked value="<?php echo $pl_url . '/pointer_1.png'; ?>"  <?php echo ( $pointer == $pl_url . '/pointer_1.png' ) ? 'checked' : '' ;  ?> >
      <img src="<?php echo $pl_url . 'pointer_2.png'; ?>" height="30"> 
        <input type="radio" name="pointer" value="<?php echo $pl_url . '/pointer_2.png'; ?>"  <?php echo ( $pointer == $pl_url . '/pointer_2.png' ) ? 'checked' : '' ;  ?> >
      <img src="<?php echo $pl_url . 'pointer_3.png'; ?>" height="30"> 
        <input type="radio" name="pointer" value="<?php echo $pl_url . '/pointer_3.png'; ?>"  <?php echo ( $pointer == $pl_url . '/pointer_3.png' ) ? 'checked' : '' ;  ?> >
      <img src="<?php echo $pl_url . 'pointer_4.png'; ?>" height="30"> 
        <input type="radio" name="pointer" value="<?php echo $pl_url . '/pointer_4.png'; ?>"  <?php echo ( $pointer == $pl_url . '/pointer_4.png' ) ? 'checked' : '' ;  ?> >
      


      <?php if( isset( $custom_pointer ) && $custom_pointer!="" ): ?>
        <img src="<?php echo $custom_pointer; ?>" height="30">
          <input type="radio" name="pointer" value="<?php echo $custom_pointer; ?>" checked >
      <?php endif; ?>

      OR Add your custom pointer: <input type="file" name="custom_pointer" placeholder="Choose Custom Icon">


    </div>

    <br>
    <hr>
    <br>

    <div>
      <label class="label_locator">Contact No: </label> <input type="text" placeholder="Contact No." name="contact" value="<?php echo ( isset( $contact ) ) ? ( $contact ) : ''; ?>">

    </div>

    <br>
    <hr>
    <br>

    <button id="add_fields" class="button">Additional Fields</button>
    <div id="fields">
      <?php if( $addFields != "" ): 
              $index = 0; ?>
      <?php foreach( $addFields as $field ): ?>
      <div>
        <input type="text" name="addFields[<?php echo $index; ?>][name]" value=" <?php echo $field->name; ?> ">
        <input type="text" name="addFields[<?php echo $index; ?>][value]" value=" <?php echo $field->value; ?> ">
      </div>
      <?php $index++; 
            endforeach;
            endif; ?>
    </div>

    <script>


    /*
     *
     * Additional Fields Addition Script
    */
      var addFieldsButton = document.getElementById('add_fields');
      addFieldsButton.addEventListener('click', function( e ){

          e.preventDefault();
          

          var name = document.createElement('input'),
              value = document.createElement('input'),
              wrap = document.createElement('div');

           console.log( childCount );     
              
            

          wrap.appendChild( name );
          wrap.appendChild( value );

          document.getElementById('fields').appendChild( wrap );

          var childCount =  document.getElementById('fields').childElementCount;

          if( childCount != 0 )
              childCount--;

          name .setAttribute( 'name' ,  'addFields[' + ( childCount ) + '][name]'  );
          value.setAttribute( 'name' ,  'addFields[' + ( childCount ) + '][value]' );  

      });



      var map;
      function initMap(lati=30.3753, longi=69.3451) {

        var location = {lat: lati, lng: longi}; 
        map = new google.maps.Map(document.getElementById('map'), {
          zoom: 4,
          center: location
        });

      }


      function initAutocomplete() {
        map = new google.maps.Map(document.getElementById('map'), {
          center: {lat: 30.3753, lng: 69.3451},
          zoom: 13
        });

        // Create the search box and link it to the UI element.
        var input = document.getElementById('pac-input');
        var searchBox = new google.maps.places.SearchBox(input);
        // map.controls[google.maps.ControlPosition.TOP_LEFT].push(input);

        // Bias the SearchBox results towards current map's viewport.
        map.addListener('bounds_changed', function() {
          searchBox.setBounds(map.getBounds());
        });

        var markers = [];
        // Listen for the event fired when the user selects a prediction and retrieve
        // more details for that place.
        searchBox.addListener('places_changed', function() {
          var places = searchBox.getPlaces();

          if (places.length == 0) {
            return;
          }

          // Clear out the old markers.
          markers.forEach(function(marker) {
            marker.setMap(null);
          });
          markers = [];

          // For each place, get the icon, name and location.
          var bounds = new google.maps.LatLngBounds();
          places.forEach(function(place) {
            if (!place.geometry) {
              console.log("Returned place contains no geometry");
              return;
            }
            var icon = {
              url: '<?php echo $pl_url; ?>pointer_default.png'
            };

            // Create a marker for each place.
            markers.push(new google.maps.Marker({
              map: map,
              icon: icon,
              title: place.name,
              position: place.geometry.location
            }));

            markers.forEach(function(marker) {
              marker.setDraggable(true);
            });

            document.getElementById('latitude').value = place.geometry.location.lat() ;
            document.getElementById('longitude').value = place.geometry.location.lng() ;

            console.log( place.geometry.location.lat() );
            console.log( place.geometry.location.lng() );

            if (place.geometry.viewport) {
              // Only geocodes have viewport.
              bounds.union(place.geometry.viewport);
            } else {
              bounds.extend(place.geometry.location);
            }
          });
          map.fitBounds(bounds);
        });
      }



      function changeCenter(lat, lng){
        var center = new google.maps.LatLng(lat, lng);
        // using global variable:
        map.panTo(center);
      }

      function addMarker(location, icon='<?php echo $pl_url; ?>pointer_default.png'  ){
        var marker = new google.maps.Marker({
          position: location,
          map: map,
          icon: icon
        });
      }



    </script>


    <!-- Google Map script, API Key Authentication required  -->

    <script async defer
    src="https://maps.googleapis.com/maps/api/js?key=<?php echo $options->mapapi_key; ?>&libraries=places&callback=initAutocomplete">
    </script>

<?php else: ?>

  <h2>Note: Please Set Google Map API key to begin using the plugin. </h2>
  <a href="<?php echo admin_url(); ?>/options-general.php?page=locatorlte-settings" target="_blank"> LocatorLTE Settings </a>

<?php endif; ?>  



  </body>
</html>