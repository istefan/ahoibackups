<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div id="ahoi-upload-modal" class="hidden" title="<?php esc_attr_e('Upload backup', 'ahoibackups'); ?>">
	<p><?php esc_html_e('Select the remote storage destinations you want to upload this backup set to', 'ahoibackups'); ?>:</p>
	<form id="ahoi_upload_form" method="post">
		<input type="hidden" name="backup_timestamp" value="0" id="ahoi_upload_timestamp">
		<input type="hidden" name="backup_nonce" value="0" id="ahoi_upload_nonce">
		<?php
		foreach ($service as $ahoi_value) {
			if (!isset($ahoibackups->backup_methods[$ahoi_value])) continue;
			?>
			<p><label><input class="ahoi_remote_storage_destination" id="ahoi_remote_<?php echo esc_attr($ahoi_value); ?>" checked="checked" type="checkbox" name="ahoi_remote_storage_destination_<?php echo esc_attr($ahoi_value); ?>" value="<?php echo esc_attr($ahoi_value); ?>"> <?php echo esc_html($ahoibackups->backup_methods[$ahoi_value]); ?> <span class="hidden">(<?php esc_html_e('already uploaded', 'ahoibackups'); ?>)</span></label></p>
		<?php } ?>
	</form>
	<p id="ahoi-upload-modal-error" class="ahoi-failure"></p>
</div>
