<?php
/**
 * Options handling
 */
if (!defined('ABSPATH')) die('No direct access allowed');

class AhoiBackups_Options {

	/**
	 * Whether or not the current user has permission to manage Ahoi Backups
	 *
	 * @return Boolean
	 */
	public static function user_can_manage() {
		return apply_filters('ahoi_user_can_manage', current_user_can(self::capability()));
	}

	/**
	 * The capability which is needed. A backup contains the whole installation, so on multisite only those who manage the network may use it.
	 *
	 * @return String
	 */
	private static function capability() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	public static function options_table() {
		return 'options';
	}

	/**
	 * Get the URL to the dashboard admin page
	 *
	 * @return String
	 */
	public static function admin_page_url() {
		return admin_url('options-general.php');
	}

	/**
	 * Get the base-name for the dashboard admin page
	 *
	 * @return String
	 */
	public static function admin_page() {
		return 'options-general.php';
	}

	/**
	 * Extracts the last logged message from ahoibackups last process
	 *
	 * @return Mixed - Value set for the option or the default message
	 */
	public static function get_ahoi_lastmessage() {
		return AhoiBackups_Options::get_ahoi_option('updraft_lastmessage', __('(Nothing has been logged yet)', 'ahoibackups'));
	}

	/**
	 * Get the value for a specified option
	 *
	 * @param String $option  option name
	 * @param Mixed  $default default value of option
	 *
	 * @return Mixed
	 */
	public static function get_ahoi_option($option, $default = null) {
		$ret = get_option($option, $default);
		return apply_filters('ahoibackups_get_option', $ret, $option, $default);
	}

	/**
	 * Update an option
	 *
	 * @param String  $option	 specify option name
	 * @param String  $value	 specify option value
	 * @param Boolean $use_cache whether or not to use the WP options cache
	 * @param String  $autoload	 whether to autoload (only takes effect on a change of value)
	 *
	 * @return Boolean - as from update_option()
	 */
	public static function update_ahoi_option($option, $value, $use_cache = true, $autoload = 'yes') {
		return update_option($option, apply_filters('ahoibackups_update_option', $value, $option, $use_cache), $autoload);
	}

	/**
	 * Delete an option
	 *
	 * @param String $option - the option name
	 */
	public static function delete_ahoi_option($option) {
		delete_option($option);
	}

	/**
	 * Add the page under the Settings menu
	 */
	public static function add_admin_pages() {
		global $ahoibackups_admin;

		add_options_page(
			__('Ahoi Backups', 'ahoibackups'),
			__('Ahoi Backups', 'ahoibackups'),
			self::capability(),
			'ahoibackups',
			array($ahoibackups_admin, 'settings_output')
		);
	}

	/**
	 * Runs upon the WordPress action admin_init
	 */
	public static function admin_init() {

		static $already_inited = false;
		if ($already_inited) return;
		
		$already_inited = true;
	
		// If being called outside of the admin context, this may not be loaded yet
		if (!function_exists('register_setting')) include_once(ABSPATH.'wp-admin/includes/plugin.php');
	
		global $ahoibackups, $ahoibackups_admin;
		register_setting('ahoi-options-group', 'updraft_interval', array($ahoibackups, 'schedule_backup'));
		register_setting('ahoi-options-group', 'updraft_interval_database', array($ahoibackups, 'schedule_backup_database'));
		register_setting('ahoi-options-group', 'updraft_retain', array('AhoiBackups_Manipulation_Functions', 'retain_range'));
		register_setting('ahoi-options-group', 'updraft_retain_db', array('AhoiBackups_Manipulation_Functions', 'retain_range'));

		register_setting('ahoi-options-group', 'updraft_service', array($ahoibackups, 'just_one'));

		$services_to_register = array_keys($ahoibackups->backup_methods);
		foreach ($services_to_register as $service) {
			register_setting('ahoi-options-group', 'updraft_'.$service); // phpcs:ignore PluginCheck.CodeAnalysis.SettingSanitization.register_settingMissing -- Sanitize callback added below to avail two params.
			// We have to add the filter manually in order to get the second parameter passed through (register_setting() only registers with one parameter)
			add_filter('sanitize_option_updraft_'.$service, array($ahoibackups, 'storage_options_filter'), 10, 2);
		}
		
		register_setting('ahoi-options-group', 'updraft_log_syslog', 'absint');
		register_setting('ahoi-options-group', 'updraft_ssl_useservercerts', 'absint');
		register_setting('ahoi-options-group', 'updraft_ssl_disableverify', 'absint');

		register_setting('ahoi-options-group', 'updraft_split_every', array($ahoibackups_admin, 'optionfilter_split_every'));

		register_setting('ahoi-options-group', 'updraft_dir', array('AhoiBackups_Manipulation_Functions', 'prune_ahoi_dir_prefix'));

		register_setting('ahoi-options-group', 'updraft_delete_local', 'absint');
		register_setting('ahoi-options-group', 'updraft_debug_mode', 'absint');

		register_setting('ahoi-options-group', 'updraft_include_plugins', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_themes', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_uploads', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_others', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_mu-plugins', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_wpcore', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_wpcore_exclude', array('AhoiBackups_Manipulation_Functions', 'strip_dirslash'));
		register_setting('ahoi-options-group', 'updraft_include_more', 'absint');
		register_setting('ahoi-options-group', 'updraft_include_more_path', array('AhoiBackups_Manipulation_Functions', 'remove_empties'));
		register_setting('ahoi-options-group', 'updraft_include_uploads_exclude', array('AhoiBackups_Manipulation_Functions', 'strip_dirslash'));
		register_setting('ahoi-options-group', 'updraft_include_others_exclude', array('AhoiBackups_Manipulation_Functions', 'strip_dirslash'));

		register_setting('ahoi-options-group', 'updraft_starttime_files', array('AhoiBackups_Options', 'hourminute'));
		register_setting('ahoi-options-group', 'updraft_starttime_db', array('AhoiBackups_Options', 'hourminute'));

		register_setting('ahoi-options-group', 'updraft_startday_files', array('AhoiBackups_Options', 'week_or_month_day'));
		register_setting('ahoi-options-group', 'updraft_startday_db', array('AhoiBackups_Options', 'week_or_month_day'));
	}

	public static function hourminute($pot) {
		if (preg_match("/^([0-2]?[0-9]):([0-5][0-9])$/", $pot, $matches)) return sprintf("%02d:%s", $matches[1], $matches[2]);
		if ('' == $pot) return gmdate('H:i', time()+300);
		return '00:00';
	}

	public static function week_or_month_day($pot) {
		$pot = absint($pot);
		return ($pot>28) ? 1 : $pot;
	}
}

add_action('admin_init', array('AhoiBackups_Options', 'admin_init'));
add_action('admin_menu', array('AhoiBackups_Options', 'add_admin_pages'));
