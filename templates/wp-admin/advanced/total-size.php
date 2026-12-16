<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="advanced_tools total_size hidden">
	<h2><?php esc_html_e('Site size', 'ahoibackups'); ?></h2>
	<p><?php esc_html_e('The size of the files before they are compressed. Files which are excluded in the saved settings are not counted.', 'ahoibackups'); ?></p>
	<table class="widefat striped">
		<?php
		foreach ($backupable_entities as $ahoi_key => $ahoi_info) {
			$ahoi_sdescrip = preg_replace('/ \(.*\)$/', '', $ahoi_info['description']);
			if (strlen($ahoi_sdescrip) > 20 && isset($ahoi_info['shortdescription'])) $ahoi_sdescrip = $ahoi_info['shortdescription'];
			?>
			<tr>
				<th scope="row"><?php echo esc_html(ucfirst($ahoi_sdescrip)); ?></th>
				<td><span id="ahoi_diskspaceused_<?php echo esc_attr($ahoi_key); ?>"></span> <a href="#" class="count" data-type="<?php echo esc_attr($ahoi_key); ?>"><?php esc_html_e('count', 'ahoibackups'); ?></a></td>
			</tr>
		<?php } ?>
	</table>
</div>
