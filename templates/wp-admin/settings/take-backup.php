<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<noscript>
	<div class="notice notice-error"><p><?php esc_html_e('You need to turn on JavaScript in your browser to use this page.', 'ahoibackups'); ?></p></div>
</noscript>

<?php
if ($backup_disabled) {
	$ahoibackups_admin->show_admin_warning(esc_html__("The 'Backup Now' button is disabled as your backup directory is not writable (go to the 'Settings' tab and find the relevant option).", 'ahoibackups'), 'error');
}
?>

<h2><?php esc_html_e('Next scheduled backups', 'ahoibackups'); ?></h2>
<table class="form-table ahoi-schedule-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e('Files', 'ahoibackups'); ?></th>
		<td id="ahoi-next-files-backup-inner"><?php $ahoibackups_admin->next_scheduled_files_backups_output(); ?></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e('Database', 'ahoibackups'); ?></th>
		<td id="ahoi-next-database-backup-inner"><?php $ahoibackups_admin->next_scheduled_database_backups_output(); ?></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e('Time now', 'ahoibackups'); ?></th>
		<td class="ahoi_time_now_wrapper"><span class="ahoi_time_now"><?php echo esc_html($current_time); ?></span></td>
	</tr>
</table>
<p>
	<button id="ahoi-backupnow-button" type="button" class="button button-primary" <?php disabled((bool) $backup_disabled); ?> onclick="ahoi_backup_dialog_open(); return false;"><?php esc_html_e('Backup Now', 'ahoibackups'); ?></button>
</p>

<div id="ahoi_backup_started"></div>
<div id="ahoi_activejobs_table">
	<div id="ahoi_activejobsrow"<?php if ('' === trim($active_jobs)) echo ' class="hidden"'; ?>>
		<?php echo $active_jobs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped HTML. ?>
	</div>
</div>

<p id="ahoi_lastlogmessagerow">
	<strong><?php esc_html_e('Last log message', 'ahoibackups'); ?>:</strong>
	<span id="ahoi_lastlogcontainer"><?php echo wp_kses_post(AhoiBackups_Options::get_ahoi_lastmessage()); ?></span>
	<?php $ahoibackups_admin->most_recently_modified_log_link(); ?>
</p>

<div id="ahoi-backupnow-modal" class="hidden" title="<?php esc_attr_e('Take a new backup', 'ahoibackups'); ?>">
	<?php $ahoibackups_admin->include_template('wp-admin/settings/backupnow-modal.php'); ?>
</div>
