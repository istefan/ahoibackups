<?php
if (!defined('ABSPATH')) die('No direct access allowed');
?>
<div id="ahoi_exclude_modal" class="hidden" title="<?php esc_html_e('Exclude files/directories', 'ahoibackups');?>">
	<input type="hidden" id="ahoi_exclude_modal_for" value=""/>
	<input type="hidden" id="ahoi_exclude_modal_path" value=""/>
	<div id="ahoi_exclude_modal_main">
		<p><?php esc_html_e("Select a way to exclude files or directories from the backup", 'ahoibackups');?>:</p>		
		<ol class="ahoi_exclude_actions_list">
			<li>
				<a href="#" class="ahoi-exclude-link" data-panel="file-dir"><?php esc_html_e('File/directory', 'ahoibackups');?></a>
			</li>
			<li>
				<a href="#" class="ahoi-exclude-link" data-panel="extension"><?php esc_html_e('All files with this extension', 'ahoibackups');?></a>
			</li>
			<li>
				<a href="#" class="ahoi-exclude-link" data-panel="begin-with"><?php esc_html_e('All files beginning with given characters', 'ahoibackups');?></a>
			</li>
			<li>
				<a href="#" class="ahoi-exclude-link" data-panel="contain-clause"><?php esc_html_e('Files/Directories containing the given characters in their names', 'ahoibackups');?></a>
			</li>
		</ol>
	</div>
	<?php $ahoibackups_panel = 'file-dir';?>
	<div class="ahoi-exclude-panel hidden" data-panel="<?php echo esc_attr($ahoibackups_panel);?>">
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-heading.php', false, array('title' => __('File/directory', 'ahoibackups')));
		?>
		<div class="ahoi-add-dir-file-cont">
			<div id="ahoi_exclude_jstree_info_container" class="ahoi-jstree-info-container">
				<p>
					<span id="ahoi_exclude_jstree_path_text">
						<?php esc_html_e('Select a file/folder which you would like to exclude', 'ahoibackups'); ?>
					</span>
				</p>
			</div>
			<div id="ahoi_exclude_files_jstree_container">
				<div id="ahoi_exclude_files_folders_jstree" class="ahoi_jstree"></div>
			</div>
			<?php
			$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-submit.php', false, array('panel' => $ahoibackups_panel));
			?>
		</div>
	</div>
	
	<?php $ahoibackups_panel = 'extension';?>
	<div class="ahoi-exclude-panel hidden" data-panel="<?php echo esc_attr($ahoibackups_panel);?>">
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-heading.php', false, array('title' => __('All files with this extension', 'ahoibackups')));
		?>
		<label for="ahoi_exclude_extension_field"><?php esc_html_e('All files with this extension', 'ahoibackups');?>: </label>
		<input type="text" name="ahoi_exclude_extension_field" id="ahoi_exclude_extension_field" size="25" placeholder="<?php esc_html_e('Type an extension like zip', 'ahoibackups');?>" />
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-submit.php', false, array('panel' => $ahoibackups_panel));
		?>
	</div>
	
	<?php $ahoibackups_panel = 'begin-with';?>
	<div class="ahoi-exclude-panel hidden" data-panel="<?php echo esc_attr($ahoibackups_panel);?>">
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-heading.php', false, array('title' => __('All files beginning with these characters', 'ahoibackups')));
		?>
		<label for="ahoi_exclude_prefix_field"><?php esc_html_e('All files beginning with these characters', 'ahoibackups');?>: </label>
		<input type="text" name="ahoi_exclude_prefix_field" id="ahoi_exclude_prefix_field" size="25" placeholder="<?php esc_html_e('Type a file prefix', 'ahoibackups');?>" />
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-submit.php', false, array('panel' => $ahoibackups_panel));
		?>
	</div>

	<?php $ahoibackups_panel = 'contain-clause';?>
	<div class="ahoi-exclude-panel hidden" data-panel="<?php echo esc_attr($ahoibackups_panel);?>">
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-heading.php', false, array('title' => __('All files/directories containing the given characters in their names', 'ahoibackups')));
		?>
		<div id="ahoi_exclude_jstree_info_container" class="ahoi-jstree-info-container">
			<p>
				<span id="ahoi_exclude_jstree_path_text">
					<?php esc_html_e('Select the folder in which the files or sub-directories you would like to exclude are located', 'ahoibackups'); ?>
				</span>
			</p>
		</div>
		<div id="ahoi_exclude_files_jstree_container">
				<div id="ahoi_exclude_files_folders_wildcards_jstree" class="ahoi_jstree"></div>
		</div>
		<label for="ahoi_exclude_prefix_field" class="contain-clause-sub-label"><?php esc_html_e('All files/directories containing ', 'ahoibackups');?></label>
		<div class="clause-input-container">
			<input class="wildcards-input" type="text" size="25" placeholder="<?php esc_html_e('these characters', 'ahoibackups');?>" />
			<select class="clause-options wildcards-input">
				<option value="beginning"><?php esc_html_e('at the beginning of their names', 'ahoibackups');?></option>
				<option value="middle"><?php esc_html_e('anywhere in their names', 'ahoibackups');?></option>
				<option value="end"><?php esc_html_e('at the end of their names', 'ahoibackups');?></option>
			</select>
		</div>
		<?php
		$ahoibackups_admin->include_template('wp-admin/settings/exclude-settings-modal/exclude-panel-submit.php', false, array('panel' => $ahoibackups_panel, 'text_button' => __('Add exclusion rule', 'ahoibackups')));
		?>
	</div>
</div>
