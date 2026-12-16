<?php
if (!defined('ABSPATH')) die('No direct access allowed');
?>

<div id="ahoi-message-modal" class="hidden" title="<?php esc_attr_e('Ahoi Backups', 'ahoibackups'); ?>">
	<div id="ahoi-message-modal-innards">
	</div>
</div>

<div id="ahoi-delete-modal" class="hidden" title="<?php esc_html_e('Delete backup set', 'ahoibackups');?>">
	<form id="ahoi_delete_form" method="post">
		<p id="ahoi_delete_question_singular">
			<?php
			/* translators: %s: Item to be removed */
			printf(esc_html__('Are you sure that you wish to remove %s from Ahoi Backups?', 'ahoibackups'), esc_html__('this backup set', 'ahoibackups'));
			?>
		</p>
		<p id="ahoi_delete_question_plural" class="hidden">
			<?php
			/* translators: %s: Item to be removed */
			printf(esc_html__('Are you sure that you wish to remove %s from Ahoi Backups?', 'ahoibackups'), esc_html__('these backup sets', 'ahoibackups'));
			?>
		</p>
		<fieldset>
			<input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('ahoibackups-credentialtest-nonce'));?>">
			<input type="hidden" name="action" value="ahoi_ajax">
			<input type="hidden" name="subaction" value="deleteset">
			<input type="hidden" name="backup_timestamp" value="0" id="ahoi_delete_timestamp">
			<input type="hidden" name="backup_nonce" value="0" id="ahoi_delete_nonce">
			<div id="ahoi-delete-remote-section">
				<input checked="checked" type="checkbox" name="delete_remote" id="ahoi_delete_remote" value="1"> <label for="ahoi_delete_remote"><?php esc_html_e('Also delete from remote storage', 'ahoibackups');?></label><br>
			</div>
		</fieldset>
	</form>
</div>

<div class="ahoi_restore_container hidden">
	<h2><?php esc_html_e('Restore backup', 'ahoibackups'); ?>: <span class="ahoi_restore_date"></span></h2>
	<div class="ahoi_restore_main">
		<ol class="ahoi-restore--stages">
			<li class="active"><?php esc_html_e('Component selection', 'ahoibackups'); ?></li>
			<li><?php esc_html_e('Verifications', 'ahoibackups'); ?></li>
			<li><?php esc_html_e('Restoration', 'ahoibackups'); ?></li>
		</ol>
		<div id="ahoi-restore-modal">

			<div id="ahoi-restore-modal-stage2">
				<p><strong><?php esc_html_e('Retrieving (if necessary) and preparing backup files...', 'ahoibackups'); ?></strong></p>
				<div id="ahoi-restore-modal-stage2a"></div>
				<div id="ahoi_downloadstatus2"></div>
			</div>

			<div id="ahoi-restore-modal-stage1">
				<p><?php esc_html_e("Restoring will replace this site's themes, plugins, uploads, database and/or other content directories (according to what is contained in the backup set, and your selection).", 'ahoibackups'); ?></p>
				<div>
					<form id="ahoi_restore_form" method="post">
						<fieldset>
							<input type="hidden" name="action" value="ahoi_restore">
							<input type="hidden" name="ahoibackups_ajax_restore" value="start_ajax_restore">
							<input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('ahoibackups-credentialtest-nonce'));?>">
							<input type="hidden" name="backup_timestamp" value="0" id="ahoi_restore_timestamp">
							<input type="hidden" name="meta_foreign" value="0" id="ahoi_restore_meta_foreign">
							<input type="hidden" name="ahoi_restorer_backup_info" value="" id="ahoi_restorer_backup_info">
							<input type="hidden" name="ahoi_restorer_restore_options" value="" id="ahoi_restorer_restore_options">
							<?php if (!$file_mods_allowed) : ?>
							<div class="notice notice-error inline"><p>
									<strong><?php esc_html_e('Restore operations are disabled', 'ahoibackups'); ?></strong><br>
									<?php
									echo wp_kses(
										sprintf(
											/* translators: %s: DISALLOW_FILE_MODS constant name, wrapped in a <code> tag */
											__('The %s constant is currently active on this site.', 'ahoibackups'),
											'<code>DISALLOW_FILE_MODS</code>'
										).' '.__('All restore operations (including database) are disabled.', 'ahoibackups'),
										array('code' => array())
									);
									?>
									<br>
									<?php
									echo wp_kses(
										sprintf(
											/* translators: %s: Filename (wp-config.php) */
											__('To restore this site, temporarily remove or set this constant to false in %s, perform the restore, then re-enable the constant.', 'ahoibackups'),
											'<code>wp-config.php</code>'
										),
										array('code' => array())
									);
									?>
							</p></div>
							<?php else : ?>
								<p><strong><?php esc_html_e('Choose the components to restore:', 'ahoibackups'); ?></strong></p>
							<?php
								foreach ($backupable_entities as $ahoi_type => $ahoi_info) {
									if (!isset($ahoi_info['restorable']) || true == $ahoi_info['restorable']) {
										$ahoi_sdescrip = isset($ahoi_info['shortdescription']) ? $ahoi_info['shortdescription'] : $ahoi_info['description'];
										echo '<div class="ahoi-restore-item"><input id="ahoi_restore_'.esc_attr($ahoi_type).'" type="checkbox" name="ahoi_restore[]" value="'.esc_attr($ahoi_type).'"> <label id="ahoi_restore_label_'.esc_attr($ahoi_type).'" for="ahoi_restore_'.esc_attr($ahoi_type).'">'.esc_html($ahoi_sdescrip).'</label><br>';
										do_action("ahoibackups_restore_form_$ahoi_type");
										echo '</div>';
									} else {
										$ahoi_sdescrip = isset($ahoi_info['shortdescription']) ? $ahoi_info['shortdescription'] : $ahoi_info['description'];
										echo "<div class=\"ahoi-restore-item cannot-restore\"><em>".
										/* translators: %s: Entity that cannot be restored */
										esc_html(sprintf(__('The following entity cannot be restored automatically: "%s".', 'ahoibackups'), $ahoi_sdescrip))." ".
										esc_html__('You will need to restore it manually.', 'ahoibackups')."</em><br>".'<input id="ahoi_restore_'.esc_attr($ahoi_type).'" type="hidden" name="ahoi_restore[]" value="'.esc_attr($ahoi_type).'">';
										echo '</div>';
									}
								}
							?>
							<div class="ahoi-restore-item">
								<input id="ahoi_restore_db" type="checkbox" name="ahoi_restore[]" value="db"> <label for="ahoi_restore_db"><?php esc_html_e('Database', 'ahoibackups'); ?></label>
								<div id="ahoi_restorer_dboptions" class="hidden"><h4>
									<?php
									echo sprintf(
										/* translators: %s: Restoration type */
										esc_html__('%s restoration options:', 'ahoibackups'),
										esc_html__('Database', 'ahoibackups')
									);
									?>
								</h4>
								<?php do_action("ahoibackups_restore_form_db"); ?>
								</div>
							</div>
							<?php endif; ?>
						</fieldset>
					</form>
				</div>
			</div>

			<p class="ahoi-restore--footer">
				<button type="button" class="button button-primary ahoi-restore--next-step"><?php esc_html_e('Next', 'ahoibackups'); ?></button>
				<button type="button" class="button ahoi-restore--cancel"><?php esc_html_e('Cancel', 'ahoibackups'); ?></button>
			</p>

		</div>
	</div>
</div>
