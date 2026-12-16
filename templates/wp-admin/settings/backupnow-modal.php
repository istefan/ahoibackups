<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<p>
	<label><input type="checkbox" id="backupnow_includedb" checked="checked"> <?php esc_html_e('Include your database in the backup', 'ahoibackups'); ?></label>
</p>
<p>
	<label id="backupnow_includefiles_label"><input type="checkbox" id="backupnow_includefiles" checked="checked"> <?php esc_html_e('Include your files in the backup', 'ahoibackups'); ?></label>
	(<a href="#" id="backupnow_includefiles_showmoreoptions"><?php esc_html_e('choose which', 'ahoibackups'); ?></a>)
</p>
<div id="backupnow_includefiles_moreoptions" class="hidden">
	<?php $ahoibackups_admin->files_selector_widgetry('backupnow_files_', false, 'sometimes', true); ?>
	<p class="description"><?php esc_html_e('Your saved settings also affect what is backed up - e.g. files excluded.', 'ahoibackups'); ?></p>
</div>
<div class="backupnow_modal_afterfileoptions"></div>
<p id="backupnow_remote_container">
	<?php echo $ahoibackups_admin->backup_now_remote_message(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped HTML. ?>
</p>
<p id="backupnow_always_keep_container">
	<label><input type="checkbox" id="always_keep"> <?php esc_html_e('Only allow this backup to be deleted manually (i.e. keep it even if retention limits are hit).', 'ahoibackups'); ?></label>
</p>
