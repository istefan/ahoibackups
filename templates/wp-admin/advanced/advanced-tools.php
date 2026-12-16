<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<p><?php esc_html_e('Unless you have a problem, you can completely ignore everything here.', 'ahoibackups'); ?></p>
<ul class="subsubsub advanced_settings_menu">
	<?php
	$ahoi_tools = array(
		'site_info' => __('Site information', 'ahoibackups'),
		'total_size' => __('Site size', 'ahoibackups'),
		'db_size' => __('Database size', 'ahoibackups'),
		'cron_events' => __('Cron events', 'ahoibackups'),
		'export_settings' => __('Export / import settings', 'ahoibackups'),
		'wipe_settings' => __('Wipe settings', 'ahoibackups'),
	);
	foreach ($ahoi_tools as $ahoi_tool => $ahoi_label) {
	?>
		<li><a href="#<?php echo esc_attr($ahoi_tool); ?>" id="<?php echo esc_attr($ahoi_tool); ?>" class="advanced_tools_button<?php if ('site_info' === $ahoi_tool) echo ' current'; ?>"><?php echo esc_html($ahoi_label); ?></a><?php if ('wipe_settings' !== $ahoi_tool) echo ' |'; ?></li>
	<?php } ?>
</ul>
<div class="advanced_settings_content clear">
	<?php
	$ahoibackups_admin->include_template('wp-admin/advanced/site-info.php', false, array('site_info_data' => $site_info_data));
	$ahoibackups_admin->include_template('wp-admin/advanced/total-size.php', false, array('backupable_entities' => $ahoibackups->get_backupable_file_entities(true, true)));
	$ahoibackups_admin->include_template('wp-admin/advanced/db-size.php');
	$ahoibackups_admin->include_template('wp-admin/advanced/cron-events.php');
	$ahoibackups_admin->include_template('wp-admin/advanced/export-settings.php');
	$ahoibackups_admin->include_template('wp-admin/advanced/wipe-settings.php');
	?>
</div>
