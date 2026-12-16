<?php
/**
 * Runs when Ahoi Backups is deleted.
 *
 * The backups, their history and the settings are kept on purpose: they are what is needed after reinstalling. The settings can be deleted with "Wipe settings", in the Advanced Tools tab, before the plugin is deleted.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

delete_site_transient('ahoibackups_latest_release');

// The hooks have the same names as those of UpdraftPlus, so leave them alone if that is in use
if (!in_array('updraftplus/updraftplus.php', (array) get_option('active_plugins', array()), true)) {
	foreach (array('updraft_backup', 'updraft_backup_database', 'updraftplus_clean_temporary_files') as $ahoibackups_hook) {
		wp_clear_scheduled_hook($ahoibackups_hook);
	}
	wp_unschedule_hook('updraft_backup_resume');
}
