<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div id="ahoi-navtab-backups-content">
	<div class="ahoi-backups-overview">
		<div class="notice notice-warning ahoi-whitespace-warning hidden">
			<p><?php echo '<strong>'.esc_html__('Warning', 'ahoibackups').':</strong> '.esc_html__('Your WordPress installation has a problem with outputting extra whitespace.', 'ahoibackups').' '.esc_html__('This can corrupt backups that you download from here.', 'ahoibackups'); ?></p>
		</div>
		<?php
		$ahoi_bom_warning = $ahoibackups_admin->get_bom_warning_text();
		if (!empty($ahoi_bom_warning)) echo '<div class="notice notice-warning"><p>'.wp_kses_post($ahoi_bom_warning).'</p></div>';

		$ahoibackups_admin->take_backup_content();
		?>

		<h2 id="ahoi-existing-backups-heading"><?php esc_html_e('Existing backups', 'ahoibackups'); ?> <span class="ahoi_existing_backups_count">(<?php echo (int) count($backup_history); ?>)</span></h2>
		<ul class="ahoi-disk-space-actions">
			<?php echo wp_kses_post(AhoiBackups_Filesystem_Functions::web_server_disk_space()); ?>
			<li>
				<a class="ahoi_uploader_toggle" href="#ahoi-plupload-modal"><?php esc_html_e('Upload backup files', 'ahoibackups'); ?></a> |
				<a href="#" class="ahoi_rescan_local" title="<?php esc_attr_e('Look inside the backup directory on your web server for backups which you have placed there yourself.', 'ahoibackups'); ?>"><?php esc_html_e('Rescan local folder for new backup sets', 'ahoibackups'); ?></a>
				<?php if (!empty($service) && array('') !== $service) { ?>
					| <a href="#" class="ahoi_rescan_remote" title="<?php esc_attr_e('Look inside your Google Drive folder for existing backups.', 'ahoibackups'); ?>"><?php esc_html_e('Rescan remote storage', 'ahoibackups'); ?></a>
				<?php } ?>
			</li>
		</ul>

		<div id="ahoi-plupload-modal" class="hidden">
			<div id="plupload-upload-ui">
				<div id="drag-drop-area">
					<div class="drag-drop-inside">
						<p class="drag-drop-info"><?php esc_html_e('Drop your backup files', 'ahoibackups'); ?></p>
						<p><?php echo esc_html_x('or', 'Uploader: Drop files here - or - Select Files'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The string exists within the WordPress core. ?></p>
						<p class="drag-drop-buttons"><input id="plupload-browse-button" type="button" value="<?php esc_attr_e('Select Files'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The string exists within the WordPress core. ?>" class="button"></p>
					</div>
				</div>
				<div id="filelist"></div>
			</div>
			<p class="description">
				<?php
				/* translators: %s: directory */
				echo wp_kses_post(sprintf(__('You can also copy the files into %s yourself (e.g. via FTP), and then rescan the local folder.', 'ahoibackups'), '<code>'.esc_html($ahoibackups->backups_dir_location()).'</code>'));
				?>
			</p>
		</div>

		<div class="ahoi_downloadstatus"></div>
		<div class="ahoi_existing_backups">
			<?php echo AhoiBackups_Backup_History::existing_backup_table($backup_history); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped HTML. ?>
		</div>
	</div>

	<?php
	$ahoibackups_admin->include_template('wp-admin/settings/delete-and-restore-modals.php', false, array('backupable_entities' => $backupable_entities, 'file_mods_allowed' => $file_mods_allowed));
	$ahoibackups_admin->include_template('wp-admin/settings/upload-backups-modal.php', false, array('service' => $service));
	?>
</div>
