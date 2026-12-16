<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="advanced_tools cron_events hidden">
	<h2><?php esc_html_e('Cron events', 'ahoibackups'); ?></h2>
	<p><?php esc_html_e('The tasks which Ahoi Backups has scheduled on this site.', 'ahoibackups'); ?></p>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e('Hook name', 'ahoibackups'); ?></th>
				<th><?php esc_html_e('Interval', 'ahoibackups'); ?></th>
				<th><?php esc_html_e('Next run', 'ahoibackups'); ?></th>
			</tr>
		</thead>
		<tbody></tbody>
	</table>
</div>
