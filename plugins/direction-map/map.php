
<script type="text/javascript">

  var mygc = new google.maps.Geocoder();
mygc.geocode({'address' :'<?php echo  get_option('dm_address'); ?>'}, function(results, status){
    latitude = results[0].geometry.location.lat() ;
    longitude = results[0].geometry.location.lng() ;
});
var directionDisplay;
var directionsService = new google.maps.DirectionsService();


function initialize()
{
 

    directionsDisplay = new google.maps.DirectionsRenderer();
    var myOptions = {
	    zoom:<?php echo  get_option('dm_zoom'); ?>,
	    mapTypeId: google.maps.MapTypeId.<?php echo  get_option("dm_views"); ?>,
	    center: new google.maps.LatLng(latitude, longitude),
					mapTypeControl: true,
					mapTypeControlOptions: {style: google.maps.MapTypeControlStyle.DROPDOWN_MENU},
					navigationControl: true,
					navigationControlOptions: {style: google.maps.NavigationControlStyle.SMALL},
					mapTypeId: google.maps.MapTypeId.<?php echo  get_option("dm_views"); ?>
    };
    var map = new google.maps.Map(document.getElementById('map_canvas'),
    myOptions);
 var companyPos = new google.maps.LatLng(latitude, longitude);
      var companyMarker = new google.maps.Marker({
      position: companyPos,
      map: map,
      title:'<?php echo  get_option("dm_title"); ?>'
});
    directionsDisplay.setMap(map);
    directionsDisplay.setPanel(document.getElementById('directions-panel'));

    var control = document.getElementById('control');
    control.style.display = 'block';
    map.controls[google.maps.ControlPosition.TOP].push(control);
}
function calcRoute()
{
    var start = document.getElementById('start').value;
    var end = document.getElementById('end').value;
    var request = {
      origin: start,
      destination: end,
      travelMode: google.maps.DirectionsTravelMode.DRIVING 
    };
    directionsService.route(request, function(response, status){
    if (status == google.maps.DirectionsStatus.OK)
    {
        directionsDisplay.setDirections(response);
    }
    });
}
google.maps.event.addDomListener(window, 'load', initialize);
</script>