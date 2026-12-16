<?php
if (!defined('ABSPATH')) die('No direct access allowed');
?>
<div class="ahoi_exclude_entity_container" data-include-backup-file="<?php echo esc_attr($key);?>">
	<?php
	if (!empty($include_exclude)) {
		$ahoibackups_include_exclude_entities = explode(',', $include_exclude);
		foreach ($ahoibackups_include_exclude_entities as $ahoibackups_include_exclude_entity) {
		?>
			<div class="ahoi_exclude_entity_wrapper">
				<input type="text" class="ahoi_exclude_entity_field" name="<?php echo esc_attr('updraft_include_'.$key.'_exclude_entity[]');?>" value="<?php echo esc_attr($ahoibackups_include_exclude_entity);?>" data-val="<?php echo esc_attr($ahoibackups_include_exclude_entity);?>" data-include-backup-file="<?php echo esc_attr($key);?>" readonly="readonly"/><a href="#" class="ahoi_exclude_entity_edit dashicons dashicons-edit" data-include-backup-file="<?php echo esc_attr($key);?>" title="<?php esc_attr_e('Edit', 'ahoibackups'); ?>"></a><a href="#" class="ahoi_exclude_entity_update dashicons dashicons-yes" data-include-backup-file="<?php echo esc_attr($key);?>" style="display: none;" title="<?php esc_attr_e('Confirm change', 'ahoibackups'); ?>"></a><a href="#" class="ahoi_exclude_entity_delete dashicons dashicons-no" data-include-backup-file="<?php echo esc_attr($key);?>" title="<?php esc_attr_e('Delete', 'ahoibackups'); ?>"></a>
			</div>
		<?php
		}
	}
	?>
</div>
<?php
/* translators: %s: Backup entity*/
$ahoibackups_exclusion_label = sprintf(__('Add an exclusion rule for %s', 'ahoibackups'), $key);
?>
<a href="#" class="ahoi_add_exclude_item ahoi_icon_link" data-include-backup-file="<?php echo esc_attr($key);?>" data-path="<?php echo esc_attr($path);?>" aria-label="<?php echo esc_attr($ahoibackups_exclusion_label);?>"><span class="dashicons dashicons-plus"></span><?php echo esc_html__('Add an exclusion rule', 'ahoibackups');?></a>
