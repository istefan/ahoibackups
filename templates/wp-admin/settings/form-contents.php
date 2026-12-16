<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<h2><?php esc_html_e('Schedule', 'ahoibackups'); ?></h2>
<table class="form-table" role="presentation">
	<?php
	$ahoi_schedules = array(
		array('label' => __('Files backup schedule', 'ahoibackups'), 'name' => 'updraft_interval', 'intervals' => $intervals, 'selected' => $selected_interval, 'retain_name' => 'updraft_retain', 'retain' => $retain),
		array('label' => __('Database backup schedule', 'ahoibackups'), 'name' => 'updraft_interval_database', 'intervals' => $intervals_db, 'selected' => $selected_interval_db, 'retain_name' => 'updraft_retain_db', 'retain' => $retain_db),
	);
	foreach ($ahoi_schedules as $ahoi_schedule) {
	?>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr($ahoi_schedule['name']); ?>"><?php echo esc_html($ahoi_schedule['label']); ?></label></th>
		<td>
			<select id="<?php echo esc_attr($ahoi_schedule['name']); ?>" class="<?php echo esc_attr($ahoi_schedule['name']); ?>" name="<?php echo esc_attr($ahoi_schedule['name']); ?>">
				<?php foreach ($ahoi_schedule['intervals'] as $ahoi_interval => $ahoi_description) { ?>
					<option value="<?php echo esc_attr($ahoi_interval); ?>" <?php selected($ahoi_interval, $ahoi_schedule['selected']); ?>><?php echo esc_html($ahoi_description); ?></option>
				<?php } ?>
			</select>
			<label><?php esc_html_e('and keep this many scheduled backups:', 'ahoibackups'); ?> <input type="number" min="1" step="1" name="<?php echo esc_attr($ahoi_schedule['retain_name']); ?>" value="<?php echo (int) $ahoi_schedule['retain']; ?>" class="small-text"></label>
		</td>
	</tr>
	<?php } ?>
</table>

<h2><?php esc_html_e('Google Drive', 'ahoibackups'); ?></h2>
<p><?php esc_html_e('Without Google Drive, backups are only stored on your web server: if the server is lost, so are the backups.', 'ahoibackups'); ?></p>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e('Remote storage', 'ahoibackups'); ?></th>
		<td><label><input type="checkbox" name="updraft_service[]" value="googledrive" <?php checked($googledrive_enabled); ?>> <?php esc_html_e('Send backups to Google Drive', 'ahoibackups'); ?></label></td>
	</tr>
	<?php
	foreach ($googledrive_instances as $ahoi_instance_id => $ahoi_options) {
		$ahoi_field = 'updraft_googledrive[settings]['.$ahoi_instance_id.']';
		$ahoi_connected = !empty($ahoi_options['token']);
		$ahoi_has_client = !empty($ahoi_options['clientid']) && !empty($ahoi_options['secret']);
	?>
	<tr>
		<th scope="row"><?php esc_html_e('Status', 'ahoibackups'); ?></th>
		<td>
			<input type="hidden" name="updraft_googledrive[version]" value="1">
			<?php if ($ahoi_connected) { ?>
				<p>
					<span class="dashicons dashicons-yes-alt ahoi-success"></span>
					<?php
					if (empty($ahoi_options['ownername'])) {
						esc_html_e('Connected.', 'ahoibackups');
					} else {
						/* translators: %s: name of the Google account */
						echo esc_html(sprintf(__('Connected to the account of %s.', 'ahoibackups'), $ahoi_options['ownername']));
					}
					?>
				</p>
				<p>
					<a class="button" href="<?php echo esc_url($googledrive->get_connect_url($ahoi_instance_id)); ?>"><?php esc_html_e('Connect again', 'ahoibackups'); ?></a>
					<a class="button" href="<?php echo esc_url($googledrive->get_disconnect_url($ahoi_instance_id)); ?>"><?php esc_html_e('Disconnect', 'ahoibackups'); ?></a>
				</p>
			<?php } elseif ($ahoi_has_client) { ?>
				<p><a class="button button-primary" href="<?php echo esc_url($googledrive->get_connect_url($ahoi_instance_id)); ?>"><?php esc_html_e('Connect to Google Drive', 'ahoibackups'); ?></a></p>
				<p class="description"><?php esc_html_e('You will be sent to Google to give your permission.', 'ahoibackups'); ?></p>
			<?php } else { ?>
				<p><?php esc_html_e('Not connected. Fill in the client ID and the client secret, and save the settings. The button for connecting will then be shown here.', 'ahoibackups'); ?></p>
			<?php } ?>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="ahoi_googledrive_clientid"><?php esc_html_e('Client ID', 'ahoibackups'); ?></label></th>
		<td><input type="text" class="regular-text" autocomplete="off" id="ahoi_googledrive_clientid" name="<?php echo esc_attr($ahoi_field.'[clientid]'); ?>" value="<?php echo esc_attr($ahoi_options['clientid']); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><label for="ahoi_googledrive_secret"><?php esc_html_e('Client secret', 'ahoibackups'); ?></label></th>
		<td><input type="password" class="regular-text" autocomplete="new-password" id="ahoi_googledrive_secret" name="<?php echo esc_attr($ahoi_field.'[secret]'); ?>" value="<?php echo esc_attr($ahoi_options['secret']); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><label for="ahoi_googledrive_folder"><?php esc_html_e('Folder', 'ahoibackups'); ?></label></th>
		<td>
			<input type="text" class="regular-text" id="ahoi_googledrive_folder" name="<?php echo esc_attr($ahoi_field.'[folder]'); ?>" value="<?php echo esc_attr(empty($ahoi_options['folder']) ? 'Ahoi Backups' : $ahoi_options['folder']); ?>">
			<p class="description"><?php esc_html_e('The folder is created in your Google Drive. The plugin can only see the files which it has created itself.', 'ahoibackups'); ?></p>
		</td>
	</tr>
	<?php } ?>
	<tr>
		<th scope="row"><label for="ahoi_googledrive_redirect"><?php esc_html_e('Authorized redirect URI', 'ahoibackups'); ?></label></th>
		<td>
			<input type="text" class="large-text code" readonly="readonly" id="ahoi_googledrive_redirect" value="<?php echo esc_attr($googledrive->redirect_uri()); ?>" onfocus="this.select();">
			<details>
				<summary><?php esc_html_e('How to get the client ID and the client secret', 'ahoibackups'); ?></summary>
				<ol>
					<li><?php echo wp_kses_post(__('In the <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud console</a>, create a project and turn on the Google Drive API.', 'ahoibackups')); ?></li>
					<li><?php esc_html_e('Set up the OAuth consent screen and publish the app ("In production"). While it is in testing, Google ends the connection after 7 days.', 'ahoibackups'); ?></li>
					<li><?php esc_html_e('Create an OAuth client ID of the type "Web application", and add the address above as an authorized redirect URI.', 'ahoibackups'); ?></li>
					<li><?php esc_html_e('Copy the client ID and the client secret into the fields above, save the settings, and press "Connect to Google Drive".', 'ahoibackups'); ?></li>
				</ol>
				<p class="description"><?php esc_html_e('Google only accepts sites with a public domain name which use https. You can use the same client for several sites: add the redirect URI of each one.', 'ahoibackups'); ?></p>
			</details>
		</td>
	</tr>
</table>

<h2><?php esc_html_e('Files', 'ahoibackups'); ?></h2>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e('Include in files backup', 'ahoibackups'); ?></th>
		<td>
			<?php $ahoibackups_admin->files_selector_widgetry('', true, true, true); ?>
			<p class="description"><?php esc_html_e('WordPress itself is not included: you can download it again from WordPress.org.', 'ahoibackups'); ?></p>
		</td>
	</tr>
</table>

<h2><?php esc_html_e('Reporting', 'ahoibackups'); ?></h2>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e('Email', 'ahoibackups'); ?></th>
		<td>
			<label>
				<input type="checkbox" id="updraft_email" name="updraft_email" value="<?php echo esc_attr(get_bloginfo('admin_email')); ?>" <?php checked(!empty($email)); ?>>
				<?php
				/* translators: %s: email address */
				echo esc_html(sprintf(__('Send a report after each backup to %s', 'ahoibackups'), get_bloginfo('admin_email')));
				?>
			</label>
		</td>
	</tr>
</table>

<h2><?php esc_html_e('Advanced settings', 'ahoibackups'); ?></h2>
<p><a class="enableexpertmode" href="#enableexpertmode"><?php esc_html_e('Show advanced settings', 'ahoibackups'); ?></a></p>
<table class="form-table expertmode hidden" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e('Debug mode', 'ahoibackups'); ?></th>
		<td><label><input type="checkbox" id="updraft_debug_mode" name="updraft_debug_mode" value="1" <?php checked(!empty($debug_mode)); ?>> <?php esc_html_e('Log more information about the backup process, and show debugging output from all plugins on this page', 'ahoibackups'); ?></label></td>
	</tr>
	<tr>
		<th scope="row"><label for="updraft_split_every"><?php esc_html_e('Split archives every', 'ahoibackups'); ?></label></th>
		<td>
			<input type="number" min="<?php echo (int) AHOIBACKUPS_SPLIT_MIN; ?>" step="1" id="updraft_split_every" name="updraft_split_every" class="small-text" value="<?php echo esc_attr($split_every_mb); ?>"> MB
			<p class="description"><?php esc_html_e('A backup is split into several archives when it gets larger than this. Larger archives need more server resources.', 'ahoibackups'); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e('Delete local backup', 'ahoibackups'); ?></th>
		<td>
			<label><input type="checkbox" id="updraft_delete_local" name="updraft_delete_local" value="1" <?php checked(!empty($delete_local)); ?>> <?php esc_html_e('Delete the files from your web server once they are in Google Drive', 'ahoibackups'); ?></label>
			<p class="description"><?php esc_html_e('This has no effect as long as backups are not sent to Google Drive.', 'ahoibackups'); ?></p>
		</td>
	</tr>
	<tr class="backupdirrow">
		<th scope="row"><label for="updraft_dir"><?php esc_html_e('Backup directory', 'ahoibackups'); ?></label></th>
		<td>
			<input type="text" name="updraft_dir" id="updraft_dir" class="regular-text code" value="<?php echo esc_attr(AhoiBackups_Manipulation_Functions::prune_ahoi_dir_prefix($ahoi_dir)); ?>">
			<p id="ahoi_writable_mess"><?php echo wp_kses_post($ahoibackups_admin->really_writable_message($really_is_writable, $ahoi_dir)); ?></p>
			<p class="description"><?php esc_html_e('This is relative to your content directory (usually wp-content). Do not place it inside your uploads or plugins directory, because backups would then contain earlier backups.', 'ahoibackups'); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e('SSL certificates', 'ahoibackups'); ?></th>
		<td>
			<fieldset>
				<label><input type="checkbox" id="updraft_ssl_useservercerts" name="updraft_ssl_useservercerts" value="1" <?php checked((bool) AhoiBackups_Options::get_ahoi_option('updraft_ssl_useservercerts')); ?>> <?php esc_html_e("Use the server's certificates instead of the ones which come with the plugin", 'ahoibackups'); ?></label><br>
				<label><input type="checkbox" id="updraft_ssl_disableverify" name="updraft_ssl_disableverify" value="1" <?php checked((bool) AhoiBackups_Options::get_ahoi_option('updraft_ssl_disableverify')); ?>> <?php esc_html_e('Do not verify certificates (not recommended: this makes the connection less secure)', 'ahoibackups'); ?></label>
			</fieldset>
		</td>
	</tr>
</table>

<p class="submit">
	<button type="submit" class="button button-primary" id="ahoibackups-settings-save"><?php esc_html_e('Save Changes'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The string exists within the WordPress core. ?></button>
	<span class="spinner ahoi-spinner"></span>
</p>
