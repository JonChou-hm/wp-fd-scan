<!DOCTYPE html>

<div class="wp-clearfix">
	<div class="col-left">
		<div class="postbox-container">
			<div class="meta-box-sortables ui-sortable">
				<div class="postbox">
					<h2 class="hndle ui-sortable-handle">
						<span>
							<?php esc_attr_e( 'XML Files', 'kintpv-connect' ); ?>
						</span>
					</h2>

					<span id="xml_files_loading">
						<i class="load-spinner"></i>
					</span>
				</div> <!-- div.postbox -->
			</div> <!-- div.meta-box-sortables -->
		</div>
	</div>
</div>

<script type="text/javascript">
	document.addEventListener("DOMContentLoaded", (event) => {
		fetchXMLFiles();
	});

	function fetchXMLFiles()
	{
		
	}
</script>