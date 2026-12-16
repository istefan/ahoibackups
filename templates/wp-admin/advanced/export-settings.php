<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="advanced_tools export_settings hidden">
	<h2><?php esc_html_e('Export settings', 'ahoibackups'); ?></h2>
	<p><?php echo wp_kses_post(__('Download the saved settings, for use on another site or as a backup. The file <strong>contains your Google client secret</strong>, so keep it private. The connection to Google Drive is not exported.', 'ahoibackups')); ?></p>
	<p><button type="button" class="button" id="ahoibackups-settings-export"><?php esc_html_e('Export settings', 'ahoibackups'); ?></button></p>
	<h2><?php esc_html_e('Import settings', 'ahoibackups'); ?></h2>
	<p><?php esc_html_e('Choose a file which was exported here. It replaces all your saved settings.', 'ahoibackups'); ?></p>
	<p>
		<input type="file" name="settings_file" id="import_settings" accept=".json">
		<button type="button" class="button" id="ahoibackups-settings-import"><?php esc_html_e('Import settings', 'ahoibackups'); ?></button>
		<span class="spinner ahoi-spinner"></span>
	</p>
</div>
