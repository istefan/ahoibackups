<?php
/*
Plugin Name: Ahoi Backups
Plugin URI: https://github.com/istefan/ahoibackups
Description: Backs up your files and database on a schedule, stores the backups on your server and in your Google Drive, and restores them with a few clicks.
Version: 1.1.0
Requires at least: 6.5
Requires PHP: 7.4
Author: Stefan Iftimie
Author URI: https://www.ahoi.ro/
License: GPL-3.0+
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Update URI: https://github.com/istefan/ahoibackups
Text Domain: ahoibackups
Domain Path: /languages

------------------------------------------------------------------------
Ahoi Backups is a fork of UpdraftPlus 1.26.17. It is not affiliated with, or endorsed by, the authors of UpdraftPlus.

Portions copyright 2011-26 David Anderson / TeamUpdraft
Portions copyright 2010 Paul Kehrer
Modifications copyright 2026 Stefan Iftimie
Other portions copyright as indicated by authors in the relevant files

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see https://www.gnu.org/licenses/.
*/

if (!defined('ABSPATH')) die('No direct access allowed');

if (defined('AHOIBACKUPS_DIR')) return;

define('AHOIBACKUPS_VERSION', '1.1.0');
define('AHOIBACKUPS_DIR', dirname(__FILE__));
define('AHOIBACKUPS_URL', plugins_url('', __FILE__));
define('AHOIBACKUPS_PLUGIN_SLUG', plugin_basename(__FILE__));

// The site with the Ahoi Connect plugin, which connects this site to Google Drive. Not used if the user enters a Google Cloud client of their own.
if (!defined('AHOIBACKUPS_CONNECT_URL')) define('AHOIBACKUPS_CONNECT_URL', 'https://www.ahoi.ro/');
define('AHOI_DEFAULT_OTHERS_EXCLUDE', 'upgrade,cache,ahoi-backups,updraft,backup*,*backups,mysql.sql,debug.log');
define('AHOI_DEFAULT_UPLOADS_EXCLUDE', 'backup*,*backups,backwpup*,wp-clone,snapshots,wp-staging');
// The directory inside wp-content in which the backups are created, unless the user sets another one
define('AHOIBACKUPS_DEFAULT_DIR', 'ahoi-backups');

register_activation_hook(__FILE__, 'ahoibackups_activate');
register_deactivation_hook(__FILE__, 'ahoibackups_deactivate');

/**
 * The settings of a new installation
 *
 * @return Array
 */
function ahoibackups_default_settings() {
	return array(
		'updraft_interval' => 'weekly',
		'updraft_interval_database' => 'weekly',
		'updraft_retain' => 2,
		'updraft_retain_db' => 2,
		'updraft_include_plugins' => 1,
		'updraft_include_themes' => 1,
		'updraft_include_uploads' => 1,
		'updraft_include_others' => 1,
		'updraft_include_mu-plugins' => 1,
		'updraft_delete_local' => 1,
	);
}

/**
 * Save the default settings which do not exist yet, and schedule the backups
 */
function ahoibackups_set_up_settings() {
	global $ahoibackups;

	foreach (ahoibackups_default_settings() as $option => $value) {
		if (false === get_option($option)) add_option($option, $value);
	}

	if (is_object($ahoibackups)) {
		$ahoibackups->schedule_backup(get_option('updraft_interval'));
		$ahoibackups->schedule_backup_database(get_option('updraft_interval_database'));
	}
}

/**
 * Runs when the plugin is activated
 */
function ahoibackups_activate() {
	if (!ahoibackups_is_updraftplus_active()) ahoibackups_set_up_settings();
}

/**
 * Runs when the plugin is deactivated. The settings and the backups are kept.
 */
function ahoibackups_deactivate() {
	if (ahoibackups_is_updraftplus_active()) return;
	foreach (array('updraft_backup', 'updraft_backup_database', 'updraftplus_clean_temporary_files') as $hook) {
		wp_clear_scheduled_hook($hook);
	}
	wp_unschedule_hook('updraft_backup_resume');
}

/**
 * The settings and the backup history are stored under the same names as those of UpdraftPlus. The two must not run at the same time, because each would then change the data of the other.
 *
 * @return Boolean
 */
function ahoibackups_is_updraftplus_active() {
	if (class_exists('UpdraftPlus', false)) return true;
	$plugin = 'updraftplus/updraftplus.php';
	if (in_array($plugin, (array) get_option('active_plugins', array()), true)) return true;
	return is_multisite() && array_key_exists($plugin, (array) get_site_option('active_sitewide_plugins', array()));
}

if (ahoibackups_is_updraftplus_active()) {
	/**
	 * Explain why the plugin does nothing
	 */
	function ahoibackups_conflict_notice() {
		if (!current_user_can('activate_plugins')) return;
		echo '<div class="notice notice-error"><p><strong>Ahoi Backups:</strong> '.esc_html__('UpdraftPlus is also active, and both plugins use the same settings and backup history.', 'ahoibackups').' '.esc_html__('Deactivate UpdraftPlus to use Ahoi Backups.', 'ahoibackups').'</p></div>';
	}
	add_action('all_admin_notices', 'ahoibackups_conflict_notice');
	return;
}

// The following can go in your wp-config.php
// Tables whose data can be skipped without significant loss, if (and only if) the attempt to back them up fails (e.g. bwps_log, from WordPress Better Security, is log data; but individual entries can be huge and cause out-of-memory fatal errors on low-resource environments). Comma-separate the table names (without the WordPress table prefix).
if (!defined('AHOIBACKUPS_DATA_OPTIONAL_TABLES')) define('AHOIBACKUPS_DATA_OPTIONAL_TABLES', 'bwps_log,statpress,slim_stats,redirection_logs,Counterize,Counterize_Referers,Counterize_UserAgents,wbz404_logs,wbz404_redirects,tts_trafficstats,tts_referrer_stats,wponlinebackup_generations,svisitor_stat,simple_feed_stats,itsec_log,relevanssi_log,blc_instances,wysija_email_user_stat,woocommerce_sessions,et_bloom_stats,redirection_404,lbakut_activity_log,stream_meta,wfFileMods,wffilemods,wfBlockedIPLog,wfblockediplog,page_visit_history,strack_st');
if (!defined('AHOIBACKUPS_ZIP_EXECUTABLE')) define('AHOIBACKUPS_ZIP_EXECUTABLE', "/usr/bin/zip,/bin/zip,/usr/local/bin/zip,/usr/sfw/bin/zip,/usr/xdg4/bin/zip,/opt/bin/zip");
if (!defined('AHOIBACKUPS_MYSQLDUMP_EXECUTABLE')) define('AHOIBACKUPS_MYSQLDUMP_EXECUTABLE', ahoibackups_build_mysqldump_list());
// If any individual file size is greater than this, then a warning is given
if (!defined('AHOIBACKUPS_WARN_FILE_SIZE')) define('AHOIBACKUPS_WARN_FILE_SIZE', 1024*1024*250);
// On a test on a Pentium laptop, 100,000 rows needed ~ 1 minute to write out - so 150,000 is around the CPanel default of 90 seconds execution time.
if (!defined('AHOIBACKUPS_WARN_DB_ROWS')) define('AHOIBACKUPS_WARN_DB_ROWS', 150000);

// The smallest value (in megabytes) that the "split zip files at" setting is allowed to be set to
if (!defined('AHOIBACKUPS_SPLIT_MIN')) define('AHOIBACKUPS_SPLIT_MIN', 25);

// The maximum number of files to batch at one time when writing to the backup archive. You'd only be likely to want to raise (not lower) this.
if (!defined('AHOIBACKUPS_MAXBATCHFILES')) define('AHOIBACKUPS_MAXBATCHFILES', 1000);

// If any individual email attachment is greater than this, then a warning is given (and then removed if the email actually succeeds)
if (!defined('AHOIBACKUPS_WARN_EMAIL_SIZE')) define('AHOIBACKUPS_WARN_EMAIL_SIZE', 20*1048576);

// Filetypes that should be stored inside the zip without any attempt at further compression. By default, we mark several extensions that refer to filetypes that are already compressed as not needing further compression - which saves time/resources. This option only applies to zip engines that support varying the compression method. Specify in lower-case, and upper-case variants (and for some zip engines, all variants) will automatically be included.
if (!defined('AHOIBACKUPS_ZIP_NOCOMPRESS')) define('AHOIBACKUPS_ZIP_NOCOMPRESS', '.jpg,.jpeg,.png,.gif,.zip,.gz,.bz2,.xz,.rar,.mp3,.mp4,.mpeg,.avi,.mov');

// This is passed to set_time_limit() at various points, to try to maximise run-time. (UD resumes if it gets killed, but more in one stretch always helps). The effect of this varies according to the hosting setup - it can't necessarily always be controlled.
if (!defined('AHOIBACKUPS_SET_TIME_LIMIT')) define('AHOIBACKUPS_SET_TIME_LIMIT', 900);

// Options to pass to the zip binary (if that method happens to be used). By default, we mark the extensions specified in AHOIBACKUPS_ZIP_NOCOMPRESS for non-compression via the -n flag
if (!defined('AHOIBACKUPS_BINZIP_OPTS')) {
	$ahoibackups_zip_nocompress = array_map('trim', explode(',', AHOIBACKUPS_ZIP_NOCOMPRESS));
	$ahoibackups_zip_binzip_opts = '';
	foreach ($ahoibackups_zip_nocompress as $ahoibackups_ext) {
		if (empty($ahoibackups_zip_binzip_opts)) {
			$ahoibackups_zip_binzip_opts = "-n $ahoibackups_ext:".strtoupper($ahoibackups_ext);
		} else {
			$ahoibackups_zip_binzip_opts .= ':'.$ahoibackups_ext.':'.strtoupper($ahoibackups_ext);
		}
	}
	define('AHOIBACKUPS_BINZIP_OPTS', $ahoibackups_zip_binzip_opts);
}

/**
 * A wrapper for (require|include)(_once)? that will first check for existence, and direct the user what to do (since the traditional PHP error messages aren't clear enough for all users)
 *
 * @param String $path   the file path to check
 * @param String $method the method to load the file
 */
function ahoi_try_include_file($path, $method = 'include') {

	$file_to_include = AHOIBACKUPS_DIR.'/'.$path;

	if (!file_exists($file_to_include)) {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Error message to be printed when it is caught.
		trigger_error(
			sprintf(
				/* translators: %s: File along with full path. */
				__('The expected file %s is missing from your Ahoi Backups installation.', 'ahoibackups').' '.
				__('Most likely, WordPress did not correctly unpack the plugin when installing it.', 'ahoibackups').' '.__('You should de-install and then re-install the plugin (your settings and data will be retained).', 'ahoibackups'),
				$file_to_include
			),
			E_USER_WARNING
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DevelopmentFunctions.error_log_trigger_error
	}

	if ('include' === $method) {
		include($file_to_include);
	} elseif ('include_once' === $method) {
		include_once($file_to_include);
	} elseif ('require' === $method) {
		require($file_to_include); // phpcs:ignore PEAR.Files.IncludingFile.UseInclude -- File required intentionally.
	} else {
		require_once($file_to_include);
	}
	
}

/**
 * Get cron schedules list of our own
 * DEVELOPER NOTES: Intervals should be presented in chronological order of time because we also use this list for ordering purpose especially when merging WP default intervals to ours
 *
 * @return Boolean The list of our own schedules
 */
function ahoibackups_list_cron_schedules() {
	global $wp_current_filter;
	// To prevent "_load_textdomain_just_in_time was called incorrectly" warning
	if (((function_exists('doing_action') && !doing_action('after_setup_theme')) || !in_array('after_setup_theme', $wp_current_filter, true)) && !did_action('after_setup_theme')) {
		$every_particular_hour_label = 'Every %s hours';
		$every_hour = 'Every hour';
		$daily = 'Daily';
		$weekly = 'Weekly';
		$fortnightly = 'Fortnightly';
		$monthly = 'Monthly';
	} else {
		/* translators: %s: Number of Hours. */
		$every_particular_hour_label = __('Every %s hours', 'ahoibackups');
		$every_hour = __('Every hour', 'ahoibackups');
		$daily = __('Daily', 'ahoibackups');
		$weekly = __('Weekly', 'ahoibackups');
		$fortnightly = __('Fortnightly', 'ahoibackups');
		$monthly = __('Monthly', 'ahoibackups');
	}

	return array(
		'everyhour' => array(
			'interval' => 3600,
			'display' => apply_filters('ahoibackups_cron_schedule_description', $every_hour, 'everyhour'),
		),
		'every2hours' => array(
			'interval' => 7200,
			'display' => apply_filters('ahoibackups_cron_schedule_description', sprintf($every_particular_hour_label, '2'), 'every2hours'),
		),
		'every4hours' => array(
			'interval' => 14400,
			'display' => apply_filters('ahoibackups_cron_schedule_description', sprintf($every_particular_hour_label, '4'), 'every4hours'),
		),
		'every8hours' => array(
			'interval' => 28800,
			'display' => apply_filters('ahoibackups_cron_schedule_description', sprintf($every_particular_hour_label, '8'), 'every8hours'),
		),
		'twicedaily' => array(
			'interval' => 43200,
			'display'  => apply_filters('ahoibackups_cron_schedule_description', sprintf($every_particular_hour_label, '12'), 'twicedaily'),
		),
		'daily' => array(
			'interval' => 86400,
			'display'  => apply_filters('ahoibackups_cron_schedule_description', $daily, 'daily'),
		),
		'weekly' => array(
			'interval' => 604800,
			'display' => apply_filters('ahoibackups_cron_schedule_description', $weekly, 'weekly'),
		),
		'fortnightly' => array(
			'interval' => 1209600,
			'display' => apply_filters('ahoibackups_cron_schedule_description', $fortnightly, 'fortnightly'),
		),
		'monthly' => array(
			'interval' => gmdate('t')*86400, // Calculate the monthly interval based on the total days of the current month.
			'display' => apply_filters('ahoibackups_cron_schedule_description', $monthly, 'monthly'),
		),
	);
}

/**
 * wp-cron only has hourly, daily and twicedaily, so we need to add some of our own
 *
 * @param  array $schedules an array of schedule types
 * @return array cron schedules which contains schedules of our own
 */
function ahoibackups_modify_cron_schedules($schedules) {
	return array_merge($schedules, ahoibackups_list_cron_schedules());
}
// http://codex.wordpress.org/Plugin_API/Filter_Reference/cron_schedules. Raised priority because some plugins wrongly over-write all prior schedule changes (including BackupBuddy!)
add_filter('cron_schedules', 'ahoibackups_modify_cron_schedules', 30);

// The checks here before loading are for performance only - unless one of those conditions is met, then none of the hooks will ever be used
if (!is_admin() && (!defined('DOING_CRON') || !DOING_CRON) && (!defined('WP_CLI') || !WP_CLI) && empty($_SERVER['SHELL'])) {
	// There is no good way to work out if the cron event is likely to be called under the ALTERNATE_WP_CRON system, other than re-running the calculation
	// If ALTERNATE_WP_CRON is not active (and a few other things), then we are done
	if (!defined('ALTERNATE_WP_CRON') || !ALTERNATE_WP_CRON || !empty($_POST) || defined('DOING_AJAX') || isset($_GET['doing_wp_cron'])) return; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- False positive: nonce verification not required here.

	// The check below is the one used by spawn_cron() to decide whether cron events should be run
	$ahoibackups_gmt_time = microtime(true);
	$ahoibackups_lock = get_transient('doing_cron');
	if ($ahoibackups_lock > $ahoibackups_gmt_time + 10 * 60) $ahoibackups_lock = 0;
	if ((defined('WP_CRON_LOCK_TIMEOUT') && $ahoibackups_lock + WP_CRON_LOCK_TIMEOUT > $ahoibackups_gmt_time) || (!defined('WP_CRON_LOCK_TIMEOUT') && $ahoibackups_lock + 60 > $ahoibackups_gmt_time)) return;
	if (function_exists('_get_cron_array')) {
		$ahoibackups_crons = _get_cron_array();
	} else {
		$ahoibackups_crons = get_option('cron');
	}
	if (!is_array($ahoibackups_crons)) return;

	$ahoibackups_keys = array_keys($ahoibackups_crons);
	if (isset($ahoibackups_keys[0]) && $ahoibackups_keys[0] > $ahoibackups_gmt_time) return;
	// If we got this far, then cron is going to be fired, so we do want to load all our hooks
}

if (!file_exists(AHOIBACKUPS_DIR.'/class-ahoibackups.php') || !file_exists(AHOIBACKUPS_DIR.'/options.php')) {
	/**
	 * Warn if they've not got the whole plugin - can happen if WP crashes (e.g. out of disk space) when upgrading the plugin
	 */
	function ahoibackups_incomplete_install_warning() {
		echo '<div class="notice notice-error"><p><strong>'.esc_html__('Error', 'ahoibackups').':</strong> '.esc_html(__('You do not have Ahoi Backups completely installed - please de-install and install it again.', 'ahoibackups').' '.__('Most likely, WordPress malfunctioned when copying the plugin files.', 'ahoibackups')).'</p></div>';
	}
	add_action('all_admin_notices', 'ahoibackups_incomplete_install_warning');
	return;
}

ahoi_try_include_file('options.php', 'require_once');
ahoi_try_include_file('class-ahoibackups.php', 'include_once');
$ahoibackups = new AhoiBackups();
$GLOBALS['ahoibackups'] = $ahoibackups;

ahoi_try_include_file('includes/class-updater.php', 'include_once');
new AhoiBackups_Updater(__FILE__, AHOIBACKUPS_VERSION);

if (!$ahoibackups->memory_check(192)) {
	// Experience appears to show that the memory limit is only likely to be hit (unless it is very low) by single files that are larger than available memory (when compressed)
	// Add sanity checks - found someone who'd set WP_MAX_MEMORY_LIMIT to 256K !
	if (!$ahoibackups->memory_check($ahoibackups->memory_check_current(WP_MAX_MEMORY_LIMIT))) {
		$ahoibackups_new = absint($ahoibackups->memory_check_current(WP_MAX_MEMORY_LIMIT));
		if ($ahoibackups_new>32 && $ahoibackups_new<100000) {
			@ini_set('memory_limit', $ahoibackups_new.'M');// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- Silenced to suppress errors that may arise because of the function. Safely using discouraged function ini_set().
		}
	}
}

// Blocking updates during restore; placed here so that it still runs e.g. under WP-CLI
$ahoibackups->block_updates_during_restore_progress();

// Ubuntu bug - https://bugs.launchpad.net/ubuntu/+source/php5/+bug/1315888
if (!function_exists('gzopen') && function_exists('gzopen64')) {
	function gzopen($filename, $mode, $use_include_path = 0) {
		return gzopen64($filename, $mode, $use_include_path);
	}
}

/**
 * For finding mysqldump. Added to include Windows locations.
 */
function ahoibackups_build_mysqldump_list() {
	if ('win' == strtolower(substr(PHP_OS, 0, 3)) && function_exists('glob')) {
		$drives = array('C', 'D', 'E');
		
		if (!empty($_SERVER['DOCUMENT_ROOT'])) {
			// Get the drive that this is running on
			$current_drive = strtoupper(substr($_SERVER['DOCUMENT_ROOT'], 0, 1)); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitization not needed as we are extracting only first letter and using it.
			if (!in_array($current_drive, $drives)) array_unshift($drives, $current_drive);
		}
		
		$directories = array();
		
		foreach ($drives as $drive_letter) {
			$dir = glob("$drive_letter:\\{Program Files\\MySQL\\{,MySQL*,etc}{,\\bin,\\?},mysqldump}\\mysqldump*", GLOB_BRACE);
			if (is_array($dir)) $directories = array_merge($directories, $dir);
		}
		
		$drive_string = implode(',', $directories);
		return $drive_string;
		
	} else {
		return "/usr/bin/mariadb-dump,/bin/mariadb-dump,/usr/local/bin/mariadb-dump,/usr/bin/mysqldump,/bin/mysqldump,/usr/local/bin/mysqldump,/usr/sfw/bin/mysqldump,/usr/xdg4/bin/mysqldump,/opt/bin/mariadb-dump,/opt/bin/mysqldump";
	}
}
