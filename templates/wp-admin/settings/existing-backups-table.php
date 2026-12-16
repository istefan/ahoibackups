<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<table class="existing-backups-table widefat striped">
	<thead>
		<tr>
			<th class="check-column">
				<label class="screen-reader-text" for="cb-select-all">
					<?php esc_html_e('Select All'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The string exists within the WordPress core. ?>
				</label>
				<input id="cb-select-all" type="checkbox">
			</th>
			<th class="backup-date"><?php esc_html_e('Backup date', 'ahoibackups');?></th>
			<th class="backup-data"><?php esc_html_e('Backup data (click to download)', 'ahoibackups');?></th>
			<th class="ahoi_backup_actions"><?php esc_html_e('Actions', 'ahoibackups');?></th>
		</tr>		
	</thead>
	<tbody>
		<?php
		
		if ($backup_count <= count($ahoi_backup_history) - 1) {
			$ahoi_backup_history = array_slice($ahoi_backup_history, 0, $backup_count, true);
			$ahoi_show_paging_actions = true;
		}
		
		foreach ($ahoi_backup_history as $ahoi_key => $ahoi_backup) {

			// https://core.trac.wordpress.org/ticket/25331 explains why the following line is wrong
			// $pretty_date = date_i18n('Y-m-d G:i',$key);
			// Convert to blog time zone
			// $pretty_date = get_date_from_gmt(gmdate('Y-m-d H:i:s', (int)$key), 'Y-m-d G:i');
			$ahoi_pretty_date = get_date_from_gmt(gmdate('Y-m-d H:i:s', (int) $ahoi_key), 'M d, Y G:i');

			$ahoi_esc_pretty_date = esc_attr($ahoi_pretty_date);
			$ahoi_entities = '';

			$ahoi_nonce = $ahoi_backup['nonce'];

			$ahoi_jobdata = isset($ahoi_backup['jobdata']) ? $ahoi_backup['jobdata'] : $ahoibackups->jobdata_getarray($ahoi_nonce);

			$ahoi_date_label = $ahoibackups_admin->date_label($ahoi_pretty_date, $ahoi_key, $ahoi_backup, $ahoi_jobdata, $ahoi_nonce);

			?>
			<tr class="ahoi_existing_backups_row ahoi_existing_backups_row_<?php echo esc_attr($ahoi_key);?>" data-key="<?php echo esc_attr($ahoi_key);?>" data-nonce="<?php echo esc_attr($ahoi_nonce);?>">
				<th scope="row" class="check-column backup-select">
					<input type="checkbox" aria-label="<?php echo esc_attr($ahoi_pretty_date); ?>">
				</th>
				<td class="ahoi_existingbackup_date " data-nonce="<?php echo esc_attr(wp_create_nonce("ahoibackups-credentialtest-nonce")); ?>" data-timestamp="<?php echo esc_attr($ahoi_key); ?>" data-label="<?php esc_attr_e('Backup date', 'ahoibackups');?>">
					<div tabindex="0" class="backup_date_label">
						<?php
							echo wp_kses_post($ahoi_date_label);
							if (!empty($ahoi_backup['always_keep'])) {
								echo '<span class="dashicons dashicons-lock"  title="'.esc_attr(__('Only allow this backup to be deleted manually (i.e. keep it even if retention limits are hit).', 'ahoibackups')).'"></span>';
							}
							if (!isset($ahoi_backup['service'])) $ahoi_backup['service'] = array();
							if (!is_array($ahoi_backup['service'])) $ahoi_backup['service'] = array($ahoi_backup['service']);
							foreach ($ahoi_backup['service'] as $ahoi_service) {
								if (!is_string($ahoi_service) || !isset($ahoibackups->backup_methods[$ahoi_service])) continue;
								/* translators: %s: Remote storage name*/
								echo '<span class="dashicons dashicons-cloud" title="'.esc_attr(sprintf(__('Remote storage: %s', 'ahoibackups'), $ahoibackups->backup_methods[$ahoi_service])).'"></span>';
							}
						?>
					</div>
				</td>
				
				<td data-label="<?php esc_attr_e('Backup data (click to download)', 'ahoibackups');?>"><?php

					if (empty($ahoi_backup['meta_foreign']) || !empty($accept[$ahoi_backup['meta_foreign']]['separatedb'])) {

						if (isset($ahoi_backup['db'])) {
							$ahoi_entities .= '/db=0/';

							$ahoibackups_admin->download_db_button('db', $ahoi_key, $ahoi_esc_pretty_date, $ahoi_backup, $accept);
						}

						// External databases
						foreach ($ahoi_backup as $ahoi_bkey => $ahoi_binfo) {
							if ('db' == $ahoi_bkey || 'db' != substr($ahoi_bkey, 0, 2) || '-size' == substr($ahoi_bkey, -5, 5)) continue;
							$ahoibackups_admin->download_db_button($ahoi_bkey, $ahoi_key, $ahoi_esc_pretty_date, $ahoi_backup);
						}

					} else {
						// Foreign without separate db
						$ahoi_entities = '/db=0/meta_foreign=1/';
					}

					if (!empty($ahoi_backup['meta_foreign']) && !empty($accept[$ahoi_backup['meta_foreign']]) && !empty($accept[$ahoi_backup['meta_foreign']]['separatedb'])) {
						$ahoi_entities .= '/meta_foreign=2/';
					}

					$ahoibackups_admin->download_buttons($ahoi_backup, $ahoi_key, $accept, $ahoi_entities, $ahoi_esc_pretty_date);

				?>
				</td>
				<td class="before-restore-button" data-label="<?php esc_attr_e('Actions', 'ahoibackups');?>">
					<?php
					$ahoibackups_admin->restore_button($ahoi_backup, $ahoi_key, $ahoi_pretty_date, $ahoi_entities);
					$ahoibackups_admin->upload_button($ahoi_key, $ahoi_nonce, $ahoi_backup, $ahoi_jobdata);
					$ahoibackups_admin->delete_button($ahoi_key, $ahoi_nonce, $ahoi_backup);
					if (empty($ahoi_backup['meta_foreign'])) $ahoibackups_admin->log_button($ahoi_backup);
					?>
				</td>
			</tr>
		<?php } ?>	

	</tbody>
	<?php if ($ahoi_show_paging_actions) : ?>
	<tfoot>
		<tr class="ahoi_existing_backups_page_actions">
			<td colspan="4">
				<a href="#" class="ahoi-load-more-backups"><?php esc_html_e('Show more backups...', 'ahoibackups');?></a> | <a href="#" class="ahoi-load-all-backups"><?php esc_html_e('Show all backups...', 'ahoibackups');?></a>
			</td>
		</tr>
	</tfoot>
	<?php endif; ?>
</table>
<div id="ahoi_massactions">
	<button type="button" class="button js--delete-selected-backups"><?php esc_html_e('Delete selected backups', 'ahoibackups'); ?></button>
</div>
<div id="ahoi-delete-waitwarning" class="hidden">
	<span class="spinner is-active"></span> <?php esc_html_e('Deleting...', 'ahoibackups'); ?> <span class="ahoi-deleting-remote"><?php esc_html_e('Please allow time for the communications with the remote storage to complete.', 'ahoibackups'); ?></span>
	<span id="ahoi-deleted-files-total"></span>
</div>
