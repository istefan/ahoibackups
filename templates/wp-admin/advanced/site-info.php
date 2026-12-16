<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="advanced_tools site_info">
	<h2><?php esc_html_e('Site information', 'ahoibackups'); ?></h2>
	<table class="widefat striped">
		<?php foreach ($site_info_data as $ahoi_info) { ?>
			<tr>
				<th scope="row"><?php echo esc_html(rtrim($ahoi_info['label'], ':')); ?></th>
				<td><?php echo wp_kses_post($ahoi_info['value']); ?></td>
			</tr>
		<?php } ?>
	</table>
</div>
