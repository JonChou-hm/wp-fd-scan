<?php $options = json_decode( get_option('locator_settings') ); ?>

<?php  if( !is_null( $options->mapapi_key ) && !empty( $options->mapapi_key ) && $options->mapapi_key != ""  ): ?>

<section id="locatorltr">

	<div class="input_section">
		<input type="text" name="search_filter" id="search_filter" placeholder="Search Branch By Name">
		<?php if( sizeof( $cities ) > 0 ): ?>
			<select id="city">
					<option value="0">Select A City</option>

				<?php foreach( $cities as $city ): ?>

					<option value="<?php echo $city->term_id; ?>"> <?php echo $city->name; ?> </option>

				<?php endforeach; ?>

			</select>
		<?php endif; ?>
		<?php echo wp_nonce_field( 'locatorlte-search' , 'locatorlte-search-name' ); ?>
	</div>

	<section class="map">
		<div id="map"></div>
		<div id="mapper_listing"></div>
	</section>

</section>




<!-- ****************************************************************** -->
<!--  Handle bars template for single list item => Single location row | Begin -->
<!-- ****************************************************************** -->

<script id="map_listing_item" type="text/x-handlebars-template">
  <div class="entry">
  {{#if title}}
    <h4>{{title}}</h4>
    <section class="details">	
	    {{#if desc}}
		      <p><label>Details: </label> {{desc}}</p> 
		      {{#if contact}}
			      <p><label>Contact No: </label> {{contact}}</p> 
		      {{/if}}
	    {{/if}}
	    {{#if meta}}
	    	<ul>
	    	    {{#if meta.code}}			
					<li>Branch Code: {{meta.code}}</li>
				{{/if}}	
				{{#if meta.short_address}}
					<li>Address: {{meta.short_address}}</li>
				{{/if}}		
				{{#if meta.addFields}}	
					{{#each meta.addFields}}
						<li>{{name}}: {{value}}</li>
					{{/each}}
				{{/if}}
	    	</ul>
	    {{/if}}
    </section>
  {{else}}
  	<h4> No Locations Available </h4>	  
  {{/if}}  
  </div>
</script>

<!-- ****************************************************************** -->
<!--  Handle bars template for single list item => Single location row | Ends -->
<!-- ****************************************************************** -->


<script type="text/javascript">

mapObj = {};

( function( $=jQuery ){

		mapObj = {

			elm: document.getElementById('map'),
			mapper: null,
			markers: [],
			markerCluster: null,
			source: null,
			hasKey: <?php  echo ( !is_null( $options->mapapi_key ) ) ? 'true' : 'false';  ?>,
			infoWindows: [],
			mapStyles: <?php echo ( !empty( $options->styles ) ) ? stripslashes( json_decode( $options->styles ) ) : '[{"featureType":"water","elementType":"geometry.fill","stylers":[{"color":"#d3d3d3"}]},{"featureType":"transit","stylers":[{"color":"#808080"},{"visibility":"off"}]},{"featureType":"road.highway","elementType":"geometry.stroke","stylers":[{"visibility":"on"},{"color":"#b3b3b3"}]},{"featureType":"road.highway","elementType":"geometry.fill","stylers":[{"color":"#ffffff"}]},{"featureType":"road.local","elementType":"geometry.fill","stylers":[{"visibility":"on"},{"color":"#ffffff"},{"weight":1.8}]},{"featureType":"road.local","elementType":"geometry.stroke","stylers":[{"color":"#d7d7d7"}]},{"featureType":"poi","elementType":"geometry.fill","stylers":[{"visibility":"on"},{"color":"#ebebeb"}]},{"featureType":"administrative","elementType":"geometry","stylers":[{"color":"#a7a7a7"}]},{"featureType":"road.arterial","elementType":"geometry.fill","stylers":[{"color":"#ffffff"}]},{"featureType":"road.arterial","elementType":"geometry.fill","stylers":[{"color":"#ffffff"}]},{"featureType":"landscape","elementType":"geometry.fill","stylers":[{"visibility":"on"},{"color":"#efefef"}]},{"featureType":"road","elementType":"labels.text.fill","stylers":[{"color":"#696969"}]},{"featureType":"administrative","elementType":"labels.text.fill","stylers":[{"visibility":"on"},{"color":"#737373"}]},{"featureType":"poi","elementType":"labels.icon","stylers":[{"visibility":"off"}]},{"featureType":"poi","elementType":"labels","stylers":[{"visibility":"off"}]},{"featureType":"road.arterial","elementType":"geometry.stroke","stylers":[{"color":"#d6d6d6"}]},{"featureType":"road","elementType":"labels.icon","stylers":[{"visibility":"off"}]},{},{"featureType":"poi","elementType":"geometry.fill","stylers":[{"color":"#dadada"}]}]'; ?>,

			listingContainer: document.getElementById('mapper_listing'),
			itemTemplateElm: document.getElementById("map_listing_item"),
			init: function( lati=30.3753, longi=69.3451 ){
				var location = {lat: lati, lng: longi};

				if( mapObj.hasKey ){
						mapObj.mapper = new google.maps.Map( mapObj.elm , {
						  zoom: <?php echo ( $options->zoom != "" ) ? $options->zoom : 4 ; ?>,
						  center: location,
						  styles: mapObj.mapStyles
						});
					}
				else{
					throw "Google map key is not set, Please set the key";
				}

				$('#search_filter').on('input', mapObj.fetchData );
				$('#city').on('change', mapObj.triggerChange );

				var interval = setInterval( function(){

					mapObj.triggerChange();
					clearInterval( interval );

				}, 500 );

				mapObj.markerCluster = new MarkerClusterer( mapObj.mapper, [], {imagePath: 'https://developers.google.com/maps/documentation/javascript/examples/markerclusterer/m'} );

			},

			addElementToParent: function( parent, element ){
				parent.innerHTML =  element ;
			},

			appendIfNotNull: function( str, item ){
				if( item != null && item != "" && item!=undefined )
					str += item;
			},

			createInfoWindows: function(){
				mapObj.infoWindows = [];
				for( var i=0; i< mapObj.markers.length; i++  ){
					var HTMLcontent = '<section class="window-popup"><h4>' + mapObj.source[i].title + '</h4>' 
					    		+ '<p>' + mapObj.source[i].desc + '</p>';

					if( mapObj.source[i].meta.code != null )
						   HTMLcontent +=  '<p> Branch Code: ' + mapObj.source[i].meta.code + '</p></section>';		

					var infowindow = new google.maps.InfoWindow({
					    content: HTMLcontent
					  });

					mapObj.infoWindows.push( infowindow );
				}
			},

			createInfoWindow: function( index='' ){
				mapObj.infoWindows = [];
				for( var i=0; i< 1; i++  ){
					var HTMLcontent = '<article class="window-popup"><h4>' + mapObj.source[i].title + '</h4>' + '<p>' + mapObj.source[i].desc + '</p></article>';

					var infowindow = new google.maps.InfoWindow({
					    content: HTMLcontent
					  });

					mapObj.infoWindows.push( infowindow );
				}
			},

			triggerChange: function(){
				mapObj.clearMarkers();
				$("#search_filter").autocomplete({source: []});
				$('#search_filter').trigger('input');
			},

			clusterize: function(){
				if( mapObj.markerCluster != null )
					mapObj.markerCluster.clearMarkers();


				mapObj.markerCluster.addMarkers(mapObj.markers);
				mapObj.markerCluster.redraw();

			},

			boundMap: function(){

				var bounds = new google.maps.LatLngBounds();
				for (var i = 0; i < mapObj.markers.length; i++) {
				 bounds.extend(mapObj.markers[i].getPosition());
				}
				mapObj.mapper.fitBounds(bounds);

			},

			addMarkers: function( objects ){
				mapObj.markers = [];

				if( objects.length != undefined ){
					objects.forEach( function( elm , index ){ 
						mapObj.markers.push(new google.maps.Marker({
			              map: mapObj.mapper,
			              title: elm.value,
			              index: index,
			              position: {lat: parseFloat( elm.meta.lat ), lng:parseFloat(  elm.meta.long )},
			              animation: google.maps.Animation.DROP,
			              icon: ( elm.meta.pointer[0] != null || elm.meta.pointer[0] != "" ) ? elm.meta.pointer[0] : '<?php echo plugins_url() . '/locator/assets/images/pointer_default.png' ?>'
			            }));
					});	
				}

				if( <?php echo ( $options->clustering == 'on' ) ? 'true' : 'false'; ?> ){
					mapObj.clusterize();
				}

				
				mapObj.createInfoWindow();
				mapObj.attachEventToMarkers();
			},

			openInfoWindow: function( index ){
				mapObj.closeAllInfoWindows();
				mapObj.infoWindows[ index ].open( mapObj.mapper, mapObj.markers[index] );
			},

			closeAllInfoWindows: function(){
				mapObj.infoWindows.forEach( function( infoWindow, index ){
					infoWindow.close();
				});
			},

			focusMarker: function( mar, index=-1 ){
				mapObj.focusCenter( mar.item.meta.lat[0], mar.item.meta.long[0] );
				if( index != -1 )
					mapObj.openInfoWindow( index );
			},

			clearMarkers: function(){
				mapObj.markers.forEach( function( marker, index ){
					marker.setMap( null );
				});
			},
			focusCenter: function(lat, lng){
		        var center = new google.maps.LatLng(lat, lng);
		        mapObj.mapper.panTo(center);
		        mapObj.mapper.setZoom( 12 );
			},
			aComplete: function( data ){
				$( "#search_filter" ).autocomplete({
			      minLength: 0,
			      source: data,
			      focus: function( event, ui ) {
			        return false;
			      },
			      select: function( event, ui ) {
			      	console.log( ui );
			      	mapObj.focusMarker( ui, ui.item.index );
			        return false;
			      }
			    })
			    .autocomplete( "instance" )._renderItem = function( ul, item ) {
			      return $( "<li>" )
			        .append( "<div data-position=" + item.index + ">" + item.title + "</div>" )
			        .appendTo( ul );
			    };
			},

			attachEventToMarkers: function(){
				mapObj.markers.forEach( function( marker, index ){
					marker.addListener('click', function() {
						mapObj.closeAllInfoWindows();
					  	mapObj.infoWindows[index].open( mapObj.mapper , marker );
					});
				});
			},

			attachEventToList: function(){
				$('.entry').on('click', function(e){
					var index = $('.entry').index(this);
					mapObj.addActiveAndShowDetails( $(this) );
					mapObj.focusMarker( { item: mapObj.source[ index ] } , index );
				});
			},

			addActiveAndShowDetails: function( $item ){
				$('.entry').removeClass('active');
				$item.addClass('active');
				mapObj.showDetailsOfItem( $item );
			},

			showDetailsOfItem: function( $item ){
				$('.details').slideUp();
				$( $item.find('.details') ).slideDown();
			},

			compileList: function(){
				var itemHTML = mapObj.itemTemplateElm.innerHTML,
					template = Handlebars.compile( itemHTML ),
					html    = '';

					mapObj.source.forEach( function( location, index ){
						html += template( location );
					});

				mapObj.listingContainer.innerHTML = html;

				mapObj.attachEventToList();	
			},

			fetchData: function(){
				var searchTerm = $(this).val(),
					city = $('#city').val();

		        $.ajax({
		            url: '<?php echo admin_url( 'admin-ajax.php' ); ?>',
		            type:'POST',
		            data: {
		            	ltepost: 1,
		                query : searchTerm,
		                action: 'filter_location',
		                city : city,
		                nonce: $('#locatorlte-search-name').val()
		            },
		            success: function( resp ){
		            	
		            	resp = JSON.parse( resp );

		            	mapObj.source = resp;

		            	mapObj.listingContainer.innerHTML = '';

		            	if( resp.length > 0 ){

		            		if( mapObj.hasKey ){

		            			mapObj.clearMarkers();

				            	mapObj.addMarkers( resp );
				            	
				            	mapObj.createInfoWindows();

				            	mapObj.attachEventToMarkers();

				            	mapObj.boundMap()	

		            		}

			            	mapObj.compileList();

			            	mapObj.aComplete( resp )
		            	} else{
		            		mapObj.listingContainer.innerHTML = '<label class="msg"> No Locations Found. </label>';
		            	}

		            	
		            	
		            }
		        });
			}

		};

})(); 


</script>
<script src="https://developers.google.com/maps/documentation/javascript/examples/markerclusterer/markerclusterer.js"></script>
<script async defer
    src="https://maps.googleapis.com/maps/api/js?key=<?php echo $options->mapapi_key; ?>&libraries=places&callback=mapObj.init">
    </script>


<?php else: ?>

<label> No Google Maps API Key Found </label>

<?php endif; ?>    



