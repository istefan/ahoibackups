<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="advanced_tools db_size hidden">
	<h2><?php esc_html_e('Database size', 'ahoibackups'); ?></h2>
	<p><?php esc_html_e('Total size', 'ahoibackups'); ?>: <strong class="total-size"></strong></p>
	<p>
		<input type="search" class="db-search" placeholder="<?php esc_attr_e('Search for table', 'ahoibackups'); ?>" aria-label="<?php esc_attr_e('Search for table', 'ahoibackups'); ?>">
		<button type="button" class="button db-search-clear"><?php esc_html_e('Clear', 'ahoibackups'); ?></button>
		<button type="button" class="button db-size-refresh"><?php esc_html_e('Refresh', 'ahoibackups'); ?></button>
	</p>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e('Table name', 'ahoibackups'); ?></th>
				<th><?php esc_html_e('Records', 'ahoibackups'); ?></th>
				<th><?php esc_html_e('Data size', 'ahoibackups'); ?></th>
				<th><?php esc_html_e('Index size', 'ahoibackups'); ?></th>
				<th><?php esc_html_e('Type', 'ahoibackups'); ?></th>
			</tr>
		</thead>
		<tbody class="db-size-content"></tbody>
	</table>
</div>
