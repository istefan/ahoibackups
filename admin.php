<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- we try to reduce overhead by bypassing WP APIs and other extra layers; Some custom complex queries tailored specifically to our needs, giving us full control over the SQL commands and data manipulation
// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename -- rename() usage is intentional and safe within this context
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fgets, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.file_system_operations_fputs, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chown, WordPress.WP.AlternativeFunctions.file_system_operations_chgrp, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Native PHP fileystem function is used for direct control and performance because it can bypass additional layers of abstraction so that no overhead from the WordPress filesystem API's internal handling
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_print_r -- print_r is intentionally used to convert an array into a readable string for controlled logging/debug purposes
// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt_array, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo, WordPress.WP.AlternativeFunctions.curl_curl_multi_init, WordPress.WP.AlternativeFunctions.curl_curl_multi_add_handle, WordPress.WP.AlternativeFunctions.curl_curl_multi_exec, WordPress.WP.AlternativeFunctions.curl_curl_multi_select, WordPress.WP.AlternativeFunctions.curl_curl_multi_getcontent, WordPress.WP.AlternativeFunctions.curl_curl_multi_remove_handle, WordPress.WP.AlternativeFunctions.curl_curl_multi_close, WordPress.WP.AlternativeFunctions.curl_curl_error, WordPress.WP.AlternativeFunctions.curl_curl_close -- Direct cURL usage is intentional to leverage specific low-level options not available via the WordPress HTTP API.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- some query operations need to always receive the most up-to-date or actual data directly from the database, reducing the risk of serving stale information.
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- we use the set_error_handler() function to provide a flexible way of handling PHP errors according to our needs; we centralises error handling in one place and customises certain errors based on their severity and context.
// phpcs:disable Squiz.PHP.DiscouragedFunctions.Discouraged -- some functions, like set_time_limit() and ini_set(), are used to temporarily change PHP configuration values based on the script's needs (e.g., processing large datasets or performing long operations).
if (!defined('ABSPATH')) die('No direct access allowed');

// Admin-area code lives here. This gets called in admin_menu, earlier than admin_init

global $ahoibackups_admin;
if (!is_a($ahoibackups_admin, 'AhoiBackups_Admin')) $ahoibackups_admin = new AhoiBackups_Admin();

class AhoiBackups_Admin {

	public $logged = array();

	private $template_directories;

	private $backups_instance_ids;

	private $storage_module_option_errors = '';
	
	private $restore_in_progress_jobdata = array();
	
	private $entities_to_restore = array();

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->admin_init();
	}
	
	/**
	 * Get the path to the UI templates directory
	 *
	 * @return String - a filesystem directory path
	 */
	public function get_templates_dir() {
		return apply_filters('ahoibackups_templates_dir', AhoiBackups_Manipulation_Functions::wp_normalize_path(AHOIBACKUPS_DIR.'/templates'));
	}
	
	/**
	 * Initialises self::$template_directories
	 */
	private function register_template_directories() {

		$template_directories = array();

		$templates_dir = $this->get_templates_dir();

		if ($dh = opendir($templates_dir)) {
			while (($file = readdir($dh)) !== false) {
				if ('.' == $file || '..' == $file) continue;
				if (is_dir($templates_dir.'/'.$file)) {
					$template_directories[$file] = $templates_dir.'/'.$file;
				}
			}
			closedir($dh);
		}

		// This is the optimal hook for most extensions to hook into
		$this->template_directories = apply_filters('ahoibackups_template_directories', $template_directories);

	}

	/**
	 * Output, or return, the results of running a template (from the 'templates' directory, unless a filter over-rides it). Templates are run with $ahoibackups, $ahoibackups_admin and $wpdb set.
	 *
	 * @param String  $path					  - path to the template
	 * @param Boolean $return_instead_of_echo - by default, the template is echo-ed; set this to instead return it
	 * @param Array	  $extract_these		  - variables to inject into the template's run context
	 *
	 * @return Void|String
	 */
	public function include_template($path, $return_instead_of_echo = false, $extract_these = array()) {
		if ($return_instead_of_echo) ob_start();

		if (preg_match('#^([^/]+)/(.*)$#', $path, $matches)) {
			$prefix = $matches[1];
			$suffix = $matches[2];
			if (isset($this->template_directories[$prefix])) {
				$template_file = $this->template_directories[$prefix].'/'.$suffix;
			}
		}

		if (!isset($template_file)) $template_file = AHOIBACKUPS_DIR.'/templates/'.$path;

		$template_file = apply_filters('ahoibackups_template', $template_file, $path);

		do_action('ahoibackups_before_template', $path, $template_file, $return_instead_of_echo, $extract_these);

		if (!file_exists($template_file)) {
			AhoiBackups_Manipulation_Functions::error_log("Ahoi Backups: template not found: $template_file");
			echo esc_html(__('Error:', 'ahoibackups').' '.__('template not found', 'ahoibackups').' ('.$path.')');
		} else {
			extract($extract_these);
			global $ahoibackups, $wpdb;// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Passed though to template file.
			$ahoibackups_admin = $this;// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Passed though to template file.
			include $template_file;
		}

		do_action('ahoibackups_after_template', $path, $template_file, $return_instead_of_echo, $extract_these);

		if ($return_instead_of_echo) return ob_get_clean();
	}
	
	/**
	 * Add actions for the notices which can appear outside of the plugin's own page
	 */
	private function setup_all_admin_notices_global() {

		global $ahoibackups, $pagenow;

		if (in_array('googledrive', $ahoibackups->get_canonical_service_list())) {

			$settings = AhoiBackups_Storage_Methods_Interface::update_remote_storage_options_format('googledrive');

			if (is_wp_error($settings)) {
				$this->storage_module_option_errors .= 'Google Drive ('.$settings->get_error_code().'): '.$settings->get_error_message();
				add_action('all_admin_notices', array($this, 'show_admin_warning_multiple_storage_options'));
				$ahoibackups->log_wp_error($settings, true, true);
			} elseif ($this->is_plugin_page() || 'index.php' === $pagenow) {
				$connected = false;
				foreach (empty($settings['settings']) ? array() : $settings['settings'] as $storage_options) {
					if (!empty($storage_options['token'])) $connected = true;
				}
				if (!$connected) add_action('all_admin_notices', array($this, 'show_admin_warning_googledrive'));
			}
		}

		if (($this->is_plugin_page() || 'index.php' === $pagenow) && false === $this->disk_space_check(1048576*35)) add_action('all_admin_notices', array($this, 'show_admin_warning_diskspace'));
	}

	/**
	 * Whether the request is for the plugin's own page
	 *
	 * @return Boolean
	 */
	private function is_plugin_page() {
		global $pagenow;
		return AhoiBackups_Options::admin_page() === $pagenow && 'ahoibackups' === AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'page');
	}
	
	/**
	 * Add actions for notices that only appear on the plugin's own page
	 */
	private function setup_all_admin_notices_udonly() {
		global $ahoibackups;

		if (AhoiBackups_Options::get_ahoi_option('updraft_debug_mode')) {
			@ini_set('display_errors', 1);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged, PluginCheck.CodeAnalysis.PHPErrorReporting.IniDirectiveDisplay_errors -- Silenced to suppress errors that may arise because of the function. This only runs when the user has explicitly enabled the updraft_debug_mode option, so it is an opt-in diagnostic switch, not an unconditional production change.
			if (defined('E_DEPRECATED')) {
				@error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged, PHPCompatibility.Constants.NewConstants.e_deprecatedFound, WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- Silenced to suppress errors that may arise because of the function. The error_reporting() function is used to display PHP errors when debug mode is enabled.
			} else {
				@error_reporting(E_ALL & ~E_NOTICE);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- Silenced to suppress errors that may arise because of the function. The error_reporting() function is used to display PHP errors when debug mode is enabled.
			}
			add_action('all_admin_notices', array($this, 'show_admin_debug_warning'));
		}

		// Avoid false positives, by attempting to raise the limit (as happens when we actually do a backup)
		if (function_exists('set_time_limit')) @set_time_limit(AHOIBACKUPS_SET_TIME_LIMIT);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
		$max_execution_time = (int) ini_get('max_execution_time');
		if ($max_execution_time>0 && $max_execution_time<20) {
			add_action('all_admin_notices', array($this, 'show_admin_warning_execution_time'));
		}

		// LiteSpeed has a generic problem with terminating cron jobs
		$server_software = AhoiBackups_Manipulation_Functions::fetch_superglobal('server', 'SERVER_SOFTWARE', '', false, 'string', null);
		if (false == AhoiBackups_Options::get_ahoi_option('updraft_dismiss_admin_warning_litespeed') && isset($server_software) && strpos($server_software, 'LiteSpeed') !== false) {
			if (!is_file(ABSPATH.'.htaccess') || !preg_match('/noabort/i', file_get_contents(ABSPATH.'.htaccess'))) {
				add_action('all_admin_notices', array($this, 'show_admin_warning_litespeed'));
			}
		}

		$binzip = $ahoibackups->find_working_bin_zip();

		if (false == AhoiBackups_Options::get_ahoi_option('updraft_dismiss_admin_warning_pclzip') && empty($binzip) && ((defined('AHOIBACKUPS_PREFERPCLZIP') && AHOIBACKUPS_PREFERPCLZIP == true) || !class_exists('ZipArchive') || (!extension_loaded('zip') && !method_exists('ZipArchive', 'AddFile')))) {
			add_action('all_admin_notices', array($this, 'show_admin_warning_pclzip'));
		}

	}
	
	/**
	 * Used to output the information for the next scheduled backup.
	 * moved to function for the ajax saves
	 */
	public function next_scheduled_backups_output() {
		// UNIX timestamp
		$next_scheduled_backup = wp_next_scheduled('updraft_backup');
		if ($next_scheduled_backup) {
			// Convert to GMT
			$next_scheduled_backup_gmt = gmdate('Y-m-d H:i:s', $next_scheduled_backup);
			// Convert to blog time zone
			$next_scheduled_backup = get_date_from_gmt($next_scheduled_backup_gmt, 'D, F j, Y H:i');
			// $next_scheduled_backup = date_i18n('D, F j, Y H:i', $next_scheduled_backup);
		} else {
			$next_scheduled_backup = __('Nothing currently scheduled', 'ahoibackups');
			$files_not_scheduled = true;
		}
		
		$next_scheduled_backup_database = wp_next_scheduled('updraft_backup_database');
		if (AhoiBackups_Options::get_ahoi_option('updraft_interval_database', AhoiBackups_Options::get_ahoi_option('updraft_interval')) == AhoiBackups_Options::get_ahoi_option('updraft_interval')) {
			if (isset($files_not_scheduled)) {
				$next_scheduled_backup_database = $next_scheduled_backup;
				$database_not_scheduled = true;
			} else {
				$next_scheduled_backup_database = __("At the same time as the files backup", 'ahoibackups');
				$next_scheduled_backup_database_same_time = true;
			}
		} else {
			if ($next_scheduled_backup_database) {
				// Convert to GMT
				$next_scheduled_backup_database_gmt = gmdate('Y-m-d H:i:s', $next_scheduled_backup_database);
				// Convert to blog time zone
				$next_scheduled_backup_database = get_date_from_gmt($next_scheduled_backup_database_gmt, 'D, F j, Y H:i');
				// $next_scheduled_backup_database = date_i18n('D, F j, Y H:i', $next_scheduled_backup_database);
			} else {
				$next_scheduled_backup_database = __('Nothing currently scheduled', 'ahoibackups');
				$database_not_scheduled = true;
			}
		}
		
		if (isset($files_not_scheduled) && isset($database_not_scheduled)) {
		?>
			<span class="not-scheduled"><?php esc_html_e('Nothing currently scheduled', 'ahoibackups'); ?></span>
		<?php
		} else {
			echo empty($next_scheduled_backup_database_same_time) ? esc_html__('Files', 'ahoibackups') : esc_html__('Files and database', 'ahoibackups');
			?>
			: 
			<span class="ahoi_all-files">
				<?php
					echo esc_html($next_scheduled_backup);
				?>
			</span>
			<?php
			if (empty($next_scheduled_backup_database_same_time)) {
				esc_html_e('Database', 'ahoibackups');
			?>
			: 
			<span class="ahoi_all-files">
				<?php
				echo esc_html($next_scheduled_backup_database);
				?>
			</span>
			<?php
			}
		}
		
	}
	
	/**
	 * Used to output the information for the next scheduled  file backup.
	 * moved to function for the ajax saves
	 *
	 * @param Boolean $return_instead_of_echo Whether to return or echo the results. N.B. More than just the results to echo will be returned
	 * @return Void|String If $return_instead_of_echo parameter is true, It returns html string
	 */
	public function next_scheduled_files_backups_output($return_instead_of_echo = false) {
		if ($return_instead_of_echo) ob_start();
		// UNIX timestamp
		$next_scheduled_backup = wp_next_scheduled('updraft_backup');
		if ($next_scheduled_backup) {
			// Convert to blog time zone. wp_date() (WP 5.3+) also performs locale translation.
			$next_scheduled_backup = function_exists('wp_date') ? wp_date('D, F j, Y H:i', $next_scheduled_backup) : get_date_from_gmt(gmdate('Y-m-d H:i:s', $next_scheduled_backup), 'D, F j, Y H:i');// phpcs:ignore wp_function_not_compatible_with_requires_wp -- False positive: we've already checked whether the 'wp_date()' function exists using 'function_exists()' before calling it.
			$files_not_scheduled = false;
		} else {
			$next_scheduled_backup = __('Nothing currently scheduled', 'ahoibackups');
			$files_not_scheduled = true;
		}
		
		if ($files_not_scheduled) {
			echo '<span>'.esc_html($next_scheduled_backup).'</span>';
		} else {
			echo '<span class="ahoi_next_scheduled_date_time">'.esc_html($next_scheduled_backup).'</span>';
		}
		
		if ($return_instead_of_echo) return ob_get_clean();
	}
	
	/**
	 * Used to output the information for the next scheduled database backup.
	 * moved to function for the ajax saves
	 *
	 * @param Boolean $return_instead_of_echo Whether to return or echo the results. N.B. More than just the results to echo will be returned
	 * @return Void|String If $return_instead_of_echo parameter is true, It returns html string
	 */
	public function next_scheduled_database_backups_output($return_instead_of_echo = false) {
		if ($return_instead_of_echo) ob_start();
		
		$next_scheduled_backup_database = wp_next_scheduled('updraft_backup_database');
		if ($next_scheduled_backup_database) {
			// Convert to GMT
			$next_scheduled_backup_database_gmt = gmdate('Y-m-d H:i:s', $next_scheduled_backup_database);
			// Convert to blog time zone. wp_date() (WP 5.3+) also performs locale translation.
			$next_scheduled_backup_database = function_exists('wp_date') ? wp_date('D, F j, Y H:i', $next_scheduled_backup_database) : get_date_from_gmt($next_scheduled_backup_database_gmt, 'D, F j, Y H:i');// phpcs:ignore wp_function_not_compatible_with_requires_wp -- False positive: we've already checked whether the 'wp_date()' function exists using 'function_exists()' before calling it.
			$database_not_scheduled = false;
		} else {
			$next_scheduled_backup_database = __('Nothing currently scheduled', 'ahoibackups');
			$database_not_scheduled = true;
		}
		
		if ($database_not_scheduled) {
			echo '<span>'.esc_html($next_scheduled_backup_database).'</span>';
		} else {
			echo '<span class="ahoi_next_scheduled_date_time">'.esc_html($next_scheduled_backup_database).'</span>';
		}
		
		if ($return_instead_of_echo) return ob_get_clean();
	}
	
	/**
	 * Run upon the WP admin_init action
	 */
	private function admin_init() {

		add_action('admin_init', array($this, 'maybe_download_backup_from_email'));

		add_action('admin_head', array($this, 'admin_head'));
		add_filter((is_multisite() ? 'network_admin_' : '').'plugin_action_links', array($this, 'plugin_action_links'), 10, 2);
		add_action('wp_ajax_ahoi_download_backup', array($this, 'ahoi_download_backup'));
		add_action('wp_ajax_ahoi_ajax', array($this, 'ahoi_ajax_handler'));
		add_action('wp_ajax_ahoi_ajaxrestore', array($this, 'ahoi_ajaxrestore'));
		add_action('wp_ajax_nopriv_ahoi_ajaxrestore', array($this, 'ahoi_ajaxrestore'));
		add_action('wp_ajax_ahoi_ajaxrestore_continue', array($this, 'ahoi_ajaxrestore'));
		add_action('wp_ajax_nopriv_ahoi_ajaxrestore_continue', array($this, 'ahoi_ajaxrestore'));
		
		add_action('wp_ajax_ahoi_plupload_action', array($this, 'plupload_action'));

		// Add a new Ajax action for saving settings
		add_action('wp_ajax_ahoi_savesettings', array($this, 'ahoi_ajax_savesettings'));
		
		// Ajax for settings import and export
		add_action('wp_ajax_ahoi_importsettings', array($this, 'ahoi_ajax_importsettings'));

		add_filter('heartbeat_received', array($this, 'process_status_in_heartbeat'), 10, 2);

		// Ahoi Backups templates
		$this->register_template_directories();
		
		global $ahoibackups, $pagenow;
		add_filter('ahoibackups_dirlist_others', array($ahoibackups, 'backup_others_dirlist'));
		add_filter('ahoibackups_dirlist_uploads', array($ahoibackups, 'backup_uploads_dirlist'));

		// First, the checks that are on all (admin) pages:

		if (AhoiBackups_Options::user_can_manage()) {

			$this->print_restore_in_progress_box_if_needed();

			// Moved out for use with Ajax saving
			$this->setup_all_admin_notices_global();
		}
		
		$ahoi_saved_version = AhoiBackups_Options::get_ahoi_option('updraftplus_version');
		if (!$ahoi_saved_version || $ahoi_saved_version != $ahoibackups->version) {
			if (!$ahoi_saved_version) {
				// the plugin was newly installed, or upgraded from an older version
				do_action('ahoibackups_newly_installed', $ahoibackups->version);
			} else {
				// the plugin was updated or downgraded
				do_action('ahoibackups_version_changed', $ahoi_saved_version, $ahoibackups->version);
			}
			AhoiBackups_Options::update_ahoi_option('updraftplus_version', $ahoibackups->version);
		}

		if (AhoiBackups_Options::admin_page() != $pagenow || empty($_REQUEST['page']) || 'ahoibackups' != $_REQUEST['page']) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only used to find out which page is being displayed.

		// Next, the actions that only come on the Ahoi Backups page
		$this->setup_all_admin_notices_udonly();

		add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'), 99999);
		$post_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'nonce');
		if (isset($_POST['action']) && 'ahoi_wipesettings' === $_POST['action'] && isset($post_nonce) && AhoiBackups_Options::user_can_manage()) {
			if (wp_verify_nonce($post_nonce, 'ahoibackups-wipe-setting-nonce')) {
				$this->wipe_settings();
				wp_safe_redirect(add_query_arg('ahoi_wiped', 1, $this->page_url('expert')));
				exit;
			}
		}
	}

	/**
	 * Called via the ajax_restore actions to prepare the restore over AJAX
	 *
	 * @return void
	 */
	public function ahoi_ajaxrestore() {
		$request_action = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'action');
		$request_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'nonce');
		if ('ahoi_ajaxrestore' === $request_action && (empty($request_nonce) || !wp_verify_nonce($request_nonce, 'ahoibackups-credentialtest-nonce'))) die('Security Check');
		$this->prepare_restore();
		die();
	}

	/**
	 * This is also called directly from the auto-backup add-on
	 */
	public function admin_enqueue_scripts() {

		global $ahoibackups, $wp_locale;

		// This should not happen, but is an extra protection in case it does.
		if (!AhoiBackups_Options::user_can_manage()) return;

		$enqueue_version = $ahoibackups->use_unminified_scripts() ? $ahoibackups->version.'.'.time() : $ahoibackups->version;
		$min_or_not = $ahoibackups->use_unminified_scripts() ? '' : '.min';

		// Everything visual comes from WordPress itself; our own stylesheet only contains what core does not provide
		wp_enqueue_style('ahoi-admin-css', AHOIBACKUPS_URL.'/assets/css/ahoibackups-admin.css', array('dashicons', 'wp-jquery-ui-dialog'), $enqueue_version);

		$this->enqueue_jstree();
		wp_enqueue_script('jquery-ui.dialog.extended', AHOIBACKUPS_URL.'/includes/jquery-ui.dialog.extended/jquery-ui.dialog.extended.js', array('jquery', 'jquery-ui-core', 'jquery-ui-widget', 'jquery-ui-dialog'), '1.0.4', false);
		wp_enqueue_script('ahoi-admin-common', AHOIBACKUPS_URL.'/includes/ahoi-admin-common.js', array('jquery', 'jquery-ui-dialog', 'jquery-ui-core', 'plupload-all'), $enqueue_version, false);

		$day_selector = '';
		for ($day_index = 0; $day_index <= 6; $day_index++) {
			// $selected = ($opt == $day_index) ? 'selected="selected"' : '';
			$selected = '';
			$day_selector .= "\n\t<option value='" . $day_index . "' $selected>" . $wp_locale->get_weekday($day_index) . '</option>';
		}

		$mday_selector = '';
		for ($mday_index = 1; $mday_index <= 28; $mday_index++) {
			// $selected = ($opt == $mday_index) ? 'selected="selected"' : '';
			$selected = '';
			$mday_selector .= "\n\t<option value='" . $mday_index . "' $selected>" . $mday_index . '</option>';
		}
		do_action('ahoibackups_admin_enqueue_scripts');
		$ahoil10n = array(
			'tab' => $this->get_current_tab(),
			'page_url' => AhoiBackups_Options::admin_page_url().'?page=ahoibackups',
			'rescanning' => __('Rescanning (looking for backups that you have uploaded manually into the internal backup store)...', 'ahoibackups'),
			'rescanningremote' => __('Rescanning remote and local storage for backup sets...', 'ahoibackups'),
			'excludedeverything' => __('If you exclude both the database and the files, then you have excluded everything!', 'ahoibackups'),
			'nofileschosen' => __('You have chosen to backup files, but no file entities have been selected', 'ahoibackups'),
			'restore_proceeding' => __('The restore operation has begun.', 'ahoibackups').' '.__('Do not close your browser until it reports itself as having finished.', 'ahoibackups'),
			'unexpectedresponse' => __('Unexpected response:', 'ahoibackups'),
			'servererrorcode' => __('The web server returned an error code (try again, or check your web server logs)', 'ahoibackups'),
			'calculating' => __('calculating...', 'ahoibackups'),
			'begunlooking' => __('Begun looking for this entity', 'ahoibackups'),
			'stilldownloading' => __('Some files are still downloading or being processed - please wait.', 'ahoibackups'),
			'emptyresponse' => __('Error: the server sent an empty response.', 'ahoibackups'),
			'warnings' => __('Warnings:', 'ahoibackups'),
			'errors' => __('Errors:', 'ahoibackups'),
			'jsonnotunderstood' => __('Error: the server sent us a response which we did not understand.', 'ahoibackups'),
			'errordata' => __('Error data:', 'ahoibackups'),
			'error' => __('Error:', 'ahoibackups'),
			'existing_backups' => __('Existing backups', 'ahoibackups'),
			'no_backups' => __('You have not yet made any backups.', 'ahoibackups'),
			'fileready' => __('File ready.', 'ahoibackups'),
			'actions' => __('Actions', 'ahoibackups'),
			'deletefromserver' => __('Delete from your web server', 'ahoibackups'),
			'downloadtocomputer' => __('Download to your computer', 'ahoibackups'),
			'browse_contents' => __('Browse contents', 'ahoibackups'),
			'requeststart' => __('Requesting start of backup...', 'ahoibackups'),
			'phpinfo' => __('PHP information', 'ahoibackups'),
			'raw' => __('Raw backup history', 'ahoibackups'),
			'notarchive' => __('This file is not an Ahoi Backups backup archive (such files are .zip or .gz files which have a name like: backup_(time)_(site name)_(code)_(type).(zip|gz)).', 'ahoibackups').' '.__('However, Ahoi Backups archives are standard zip/SQL files - so if you are sure that your file has the right format, then you can rename it to match that pattern.', 'ahoibackups'),
			'notarchive2' => '<p>'.__('This file is not an Ahoi Backups backup archive (such files are .zip or .gz files which have a name like: backup_(time)_(site name)_(code)_(type).(zip|gz)).', 'ahoibackups').'</p>',
			'makesure' => __('(make sure that you were trying to upload a zip file previously created by Ahoi Backups)', 'ahoibackups'),
			'uploaderror' => __('Upload error:', 'ahoibackups'),
			'uploaderr' => __('Upload error', 'ahoibackups'),
			// One of the translators has erroneously changed "Backup" into "Back up" (which means, "reverse" !)
			'backupnow' => str_ireplace('Back Up', 'Backup', __('Backup Now', 'ahoibackups')),
			'cancel' => __('Cancel', 'ahoibackups'),
			'deletebutton' => __('Delete', 'ahoibackups'),
			'uploadbutton' => __('Upload', 'ahoibackups'),
			'youdidnotselectany' => __('You did not select any components to restore.', 'ahoibackups').' '.__('Please select at least one, and then try again.', 'ahoibackups'),
			'close' => __('Close', 'ahoibackups'),
			'restore' => __('Restore', 'ahoibackups'),
			'downloadlogfile' => __('Download log file', 'ahoibackups'),
			'unsavedsettings' => __('You have made changes to your settings, and not saved.', 'ahoibackups'),
			'download' => _x('Download', '(verb)', 'ahoibackups'),
			'unsavedsettingsbackup' => __('You have made changes to your settings, and not saved.', 'ahoibackups')."\n".__('You should save your changes to ensure that they are used for making your backup.', 'ahoibackups'),
			'reload_page' => __('Reload the page and try again.', 'ahoibackups'),
			'loading' => __('Loading...', 'ahoibackups'),
			'pleasefillinrequired' => __('Please fill in the required information.', 'ahoibackups'),
			'nothing_yet_logged' => __('Nothing yet logged', 'ahoibackups'),
			'import_select_file' => __('You have not yet selected a file to import.', 'ahoibackups'),
			'import_invalid_json_file' => __('Error: The chosen file is corrupt.', 'ahoibackups').' '.__('Please choose a valid Ahoi Backups export file.', 'ahoibackups'),
			'ahoi_settings_url' => AhoiBackups_Options::admin_page_url().'?page=ahoibackups',
			'network_site_url' => network_site_url(),
			'importing_data_from' => __('This will import data from:', 'ahoibackups'),
			'exported_on' => __('Which was exported on:', 'ahoibackups'),
			'continue_import' => __('Do you want to carry out the import?', 'ahoibackups'),
			'complete' => __('Complete', 'ahoibackups'),
			'backup_complete' => __('The backup has finished running', 'ahoibackups'),
			'backup_aborted' => __('The backup was aborted', 'ahoibackups'),
			'remote_delete_limit' => defined('AHOIBACKUPS_REMOTE_DELETE_LIMIT') ? AHOIBACKUPS_REMOTE_DELETE_LIMIT : 25, // this used to be number of files but now the value of this constant is in seconds
			'remote_files_deleted' => __('remote files deleted', 'ahoibackups'),
			'http_code' => __('HTTP code:', 'ahoibackups'),
			'makesure2' => __('The file failed to upload.', 'ahoibackups').' '.__('Please check the following:', 'ahoibackups')."\n\n - ".__('Any settings in your .htaccess or web.config file that affects the maximum upload or post size.', 'ahoibackups')."\n - ".__('The available memory on the server.', 'ahoibackups')."\n - ".__('That you are attempting to upload a zip file previously created by Ahoi Backups.', 'ahoibackups')."\n\n".__('Further information may be found in the browser JavaScript console, and the server PHP error logs.', 'ahoibackups'),
			'zip_file_contents' => __('Browsing zip file', 'ahoibackups'),
			'zip_file_contents_info' => __('Select a file to view information about it', 'ahoibackups'),
			'search' => __('Search', 'ahoibackups'),
			'loading_log_file' => __('Loading log file', 'ahoibackups'),
			'ahoibackups_version' => $ahoibackups->version,
			'export_settings_file_name' => 'ahoibackups-settings-'.sanitize_title(get_bloginfo('name')).'.json',
			'local_upload_started' => __('Local backup upload has started; please check the log file to see the upload progress', 'ahoibackups'),
			'local_upload_error' => __('You must select at least one remote storage destination to upload this backup set to.', 'ahoibackups'),
			'exclude_rule_remove_conformation_msg' => __('Are you sure you want to remove this exclusion rule?', 'ahoibackups'),
			'exclude_select_file_or_folder_msg' => __('Please select a file/folder which you would like to exclude', 'ahoibackups'),
			'exclude_select_folder_wildcards_msg' => __('Please select a folder in which the files/directories you would like to exclude are located', 'ahoibackups'),
			'exclude_type_ext_msg' => __('Please enter a file extension, like zip', 'ahoibackups'),
			'exclude_ext_error_msg' => __('Please enter a valid file extension', 'ahoibackups'),
			'exclude_type_prefix_msg' => __('Please enter characters that begin the filename which you would like to exclude', 'ahoibackups'),
			'exclude_prefix_error_msg' => __('Please enter a valid file name prefix', 'ahoibackups'),
			'exclude_contain_error_msg' => __('Please enter part of the file name', 'ahoibackups'),
			'duplicate_exclude_rule_error_msg' => __('The exclusion rule which you are trying to add already exists', 'ahoibackups'),
			'ajax_restore_invalid_response' => __('HTML was detected in the response.', 'ahoibackups').' '.__('You may have a security module on your webserver blocking the restoration operation.', 'ahoibackups'),
			'emptyrestorepath' => __('You have not selected a restore path for your chosen backups', 'ahoibackups'),
			/* translators: %d: Seconds ago */
			'last_activity' => __('last activity: %d seconds ago', 'ahoibackups'),
			/* translators: %d: Seconds until resumption */
			'no_recent_activity' => __('no recent activity; will offer resumption after: %d seconds', 'ahoibackups'),
			/* translators: 1: the total number of files already restored, 2: the total number of files to be restored */
			'restore_files_progress' => __('Restoring %1$s files out of %2$s', 'ahoibackups'),
			/* translators: %s: Database table name */
			'restore_db_table_progress' => __('Restoring table: %s', 'ahoibackups'),
			/* translators: %s: Stored routine name */
			'restore_db_stored_routine_progress' => __('Restoring stored routine: %s', 'ahoibackups'),
			'finished' => __('Finished', 'ahoibackups'),
			'begun' => __('Begun', 'ahoibackups'),
			'maybe_downloading_entities' => __('Downloading backup files if needed', 'ahoibackups'),
			'preparing_backup_files' => __('Preparing backup files', 'ahoibackups'),
			'ajax_restore_contact_failed' => __('Attempts by the browser to contact the website failed.', 'ahoibackups'),
			'ajax_restore_error' => __('Restore error:', 'ahoibackups'),
			'ajax_restore_404_detected' => '<div class="notice notice-warning inline"><p><span class="dashicons dashicons-warning"></span> <strong>'. __('Warning:', 'ahoibackups') . '</strong></p><p>' . __('Attempts by the browser to access some pages have returned a "not found (404)" error.', 'ahoibackups').' '.__('This could mean that your .htaccess file has incorrect contents, is missing, or that your webserver is missing an equivalent mechanism.', 'ahoibackups'). '</p><p>'.__('Missing pages:', 'ahoibackups').'</p><ul class="ahoi_missing_pages"></ul><p>'.__('Saving the permalinks again, in Settings > Permalinks, usually solves this.', 'ahoibackups').'</p></div>',
			'delete_error_log_prompt' => __('Please check the error log for more details', 'ahoibackups'),
			'existing_backups_limit' => defined('AHOIBACKUPS_EXISTING_BACKUPS_LIMIT') ? AHOIBACKUPS_EXISTING_BACKUPS_LIMIT : 100,
			'remote_scan_warning' => __('Warning: if you continue, you will add all backups stored in the configured remote storage directory (whichever site they were created by).', 'ahoibackups'),
			'php_max_input_vars_detected_warning' => __('The number of restore options that will be sent exceeds the configured maximum in your PHP configuration (max_input_vars).', 'ahoibackups').' '.__('If you proceed with the restoration then some of the restore options will be lost and you may get unexpected results.', 'ahoibackups').' '.__('See the browser console log for more information.', 'ahoibackups'),
			'expired_tokens' => __('This is usually caused by your dashboard page having been open a long time, and the included security tokens having since expired.', 'ahoibackups'),
			'reload_page'  => __('Therefore, please reload the page.', 'ahoibackups'),
			'save_changes'  => __('Save Changes', 'ahoibackups'),
		);
		wp_localize_script('ahoi-admin-common', 'ahoilion', $ahoil10n);
	}
	
	/**
	 * Run upon the WP admin_head action
	 */
	public function admin_head() {

		global $pagenow;

		$page = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'page');
		if (AhoiBackups_Options::admin_page() != $pagenow || !isset($page) || 'ahoibackups' != $page || !AhoiBackups_Options::user_can_manage()) return;

		$chunk_size = min(wp_max_upload_size()-1024, 1048576*2);

		// The multiple_queues argument is ignored in plupload 2.x (WP3.9+) - http://make.wordpress.org/core/2014/04/11/plupload-2-x-in-wordpress-3-9/
		// max_file_size is also in filters as of plupload 2.x, but in its default position is still supported for backwards-compatibility. Likewise, our use of filters.extensions below is supported by a backwards-compatibility option (the current way is filters.mime-types.extensions

		$plupload_init = array(
			'runtimes' => 'html5,flash,silverlight,html4',
			'browse_button' => 'plupload-browse-button',
			'container' => 'plupload-upload-ui',
			'drop_element' => 'ahoi-navtab-backups-content',
			'file_data_name' => 'async-upload',
			'multiple_queues' => true,
			'max_file_size' => '100Gb',
			'chunk_size' => $chunk_size.'b',
			'url' => admin_url('admin-ajax.php', 'relative'),
			'multipart' => true,
			'multi_selection' => true,
			'urlstream_upload' => true,
			// additional post data to send to our ajax hook
			'multipart_params' => array(
				'_ajax_nonce' => wp_create_nonce('ahoi-uploader'),
				'action' => 'ahoi_plupload_action'
			)
		);

		// WP 3.9 updated to plupload 2.0 - https://core.trac.wordpress.org/ticket/25663
		if (is_file(ABSPATH.WPINC.'/js/plupload/Moxie.swf')) {
			$plupload_init['flash_swf_url'] = includes_url('js/plupload/Moxie.swf');
		} else {
			$plupload_init['flash_swf_url'] = includes_url('js/plupload/plupload.flash.swf');
		}

		if (is_file(ABSPATH.WPINC.'/js/plupload/Moxie.xap')) {
			$plupload_init['silverlight_xap_url'] = includes_url('js/plupload/Moxie.xap');
		} else {
			$plupload_init['silverlight_xap_url'] = includes_url('js/plupload/plupload.silverlight.swf');
		}

		?><script>
			var ahoi_credentialtest_nonce = '<?php echo esc_js(wp_create_nonce('ahoibackups-credentialtest-nonce'));?>';
			var ahoibackups_settings_nonce = '<?php echo esc_js(wp_create_nonce('ahoibackups-settings-nonce'));?>';
			var ahoi_siteurl = '<?php echo esc_js(site_url('', 'relative'));?>';
			var ahoi_plupload_config = <?php echo json_encode($plupload_init); ?>;
			var ahoi_download_nonce = '<?php echo esc_js(wp_create_nonce('ahoibackups_download'));?>';
			var ahoi_accept_archivename = <?php echo esc_js(apply_filters('ahoibackups_accept_archivename_js', "[]"));?>;
			<?php
				$overdue = $this->howmany_overdue_crons();
				if ($overdue >= 4) {
					?>
					jQuery(function() {
						setTimeout(function(){ ahoi_check_overduecrons(); }, 11000);
					});
				<?php } ?>
		</script>
		<?php
	}

	/**
	 * Check if available disk space is at least the specified number of bytes
	 *
	 * @param Integer $space - number of bytes
	 *
	 * @return Integer|Boolean - true or false to indicate if available; of -1 if the result is unknown
	 */
	private function disk_space_check($space) {
		// Allow checking by some other means (user request)
		if (null !== ($filtered_result = apply_filters('ahoibackups_disk_space_check', null, $space))) return $filtered_result;
		global $ahoibackups;
		$ahoi_dir = $ahoibackups->backups_dir_location();
		$disk_free_space = function_exists('disk_free_space') ? @disk_free_space($ahoi_dir) : false;// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
		if (false == $disk_free_space) return -1;
		return ($disk_free_space > $space) ? true : false;
	}

	/**
	 * Adds the settings link under the plugin on the plugin screen.
	 *
	 * @param  Array  $links Set of links for the plugin, before being filtered
	 * @param  String $file  File name (relative to the plugin directory)
	 * @return Array filtered results
	 */
	public function plugin_action_links($links, $file) {
		if (is_array($links) && AHOIBACKUPS_PLUGIN_SLUG == $file) {
			$settings_link = '<a href="'.esc_url(AhoiBackups_Options::admin_page_url()).'?page=ahoibackups" class="js-ahoibackups-settings">'.__("Settings", "ahoibackups").'</a>';
			array_unshift($links, $settings_link);
		}
		return $links;
	}

	/**
	 * Output a standard WordPress admin notice
	 *
	 * @param String $message - the HTML for the message (already escaped)
	 * @param String $class	  - 'updated' (default), 'error', or 'success'; further classes can be added
	 */
	public function show_admin_warning($message, $class = 'updated') {
		echo '<div class="ahoimessage '.esc_attr($this->notice_class($class)).'"><p>'.$message.'</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- As the docblock says, the $message param should be already escaped before passing it to this method
	}

	/**
	 * Translate a legacy notice class into the ones used by WordPress nowadays
	 *
	 * @param String $class - the class(es)
	 *
	 * @return String
	 */
	private function notice_class($class) {
		$classes = explode(' ', $class);
		$type = 'notice-warning';
		if (in_array('error', $classes)) $type = 'notice-error';
		if (in_array('success', $classes)) $type = 'notice-success';
		return trim('notice '.$type.' '.implode(' ', array_diff($classes, array('updated', 'error', 'success', 'notice'))));
	}

	public function show_admin_warning_multiple_storage_options() {
		$this->show_admin_warning('<strong>Ahoi Backups:</strong> '.__('An error occurred when fetching storage module options: ', 'ahoibackups').htmlspecialchars($this->storage_module_option_errors), 'error');
	}

	public function show_admin_warning_unwritable() {
		// One of the translators has erroneously changed "Backup" into "Back up" (which means, "reverse" !)
		$unwritable_mess = htmlspecialchars(str_ireplace('Back Up', 'Backup', __("The 'Backup Now' button is disabled as your backup directory is not writable (go to the 'Settings' tab and find the relevant option).", 'ahoibackups')));
		$this->show_admin_warning($unwritable_mess, "error");
	}
	
	public function show_admin_warning_execution_time() {
		$this->show_admin_warning(
			'<strong>'.__('Warning', 'ahoibackups').':</strong> '.
			/* translators: 1: Max execution time, 2: Recommended value */
			sprintf(__('The amount of time allowed for WordPress plugins to run is very low (%1$s seconds) - you should increase it to avoid backup failures due to time-outs (consult your web hosting company for more help - it is the max_execution_time PHP setting; the recommended value is %2$s seconds or more)', 'ahoibackups'), (int) @ini_get('max_execution_time'), 90)// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
		);
	}

	public function show_admin_warning_disabledcron() {
		$ret = '<div class="notice notice-warning"><p>';
		$ret .= '<strong>'.__('Warning', 'ahoibackups').':</strong> '.__('The scheduler is disabled in your WordPress install, via the DISABLE_WP_CRON setting.', 'ahoibackups').' '.__('No backups can run (even &quot;Backup Now&quot;) unless either you have set up a facility to call the scheduler manually, or until it is enabled.', 'ahoibackups');
		$ret .= '</p></div>';
		return $ret;
	}

	public function show_admin_warning_diskspace() {
		$this->show_admin_warning(
			'<strong>'.__('Warning', 'ahoibackups').':</strong> '.
			/* translators: %s: Free disk space */
			sprintf(__('You have less than %s of free disk space on the disk which Ahoi Backups is configured to use to create backups.', 'ahoibackups'), '35 MB').' '.
			__('Ahoi Backups could well run out of space.', 'ahoibackups').' '.
			__('Contact the operator of your server (e.g. your web hosting company) to resolve this issue.', 'ahoibackups')
		);
	}

	public function show_admin_warning_litespeed() {
		$this->show_admin_warning(
			'<strong>'.__('Warning', 'ahoibackups').':</strong> '.
			/* translators: %s: Web server name */
			sprintf(__('Your website is hosted using the %s web server.', 'ahoibackups'), 'LiteSpeed'),
			'updated admin-warning-litespeed notice is-dismissible'
		);
	}

	public function show_admin_warning_pclzip() {
		$this->show_admin_warning('<strong>'.__('Warning', 'ahoibackups').':</strong> '.__('Neither the PHP zip module nor a zip executable are available on your webserver.', 'ahoibackups').' '.__('Consequently, Ahoi Backups will use a built-in zip module (PclZip); this is significantly slower.', 'ahoibackups').' '.__('To get faster backups, ask your web hosting provider how to turn on the PHP zip module on your hosting.', 'ahoibackups'), 'updated admin-warning-pclzip notice is-dismissible');
	}

	public function show_admin_debug_warning() {
		$this->show_admin_warning('<strong>'.__('Notice', 'ahoibackups').':</strong> '.__('Ahoi Backups\'s debug mode is on.', 'ahoibackups').' '.__('You may see debugging notices on this page not just from Ahoi Backups, but from any other plugin installed.', 'ahoibackups').' '.__('It can be switched off in the expert settings.', 'ahoibackups'));
	}

	/**
	 * Return an admin warning notice
	 *
	 * @param Integer $howmany
	 *
	 * @return String
	 */
	public function show_admin_warning_overdue_crons($howmany) {
		$ret = '<div class="notice notice-warning"><p>';
		$ret .= '<strong>'.__('Warning', 'ahoibackups').':</strong> '.
		/* translators: %d: Number of overdue scheduled tasks */
		sprintf(__('WordPress has a number (%d) of scheduled tasks which are overdue.', 'ahoibackups'), $howmany).' '.
		__('Unless this is a development site, this means that the scheduler in your WordPress install is not working properly.', 'ahoibackups');
		$ret .= '</p></div>';
		return $ret;
	}

	/**
	 * Show that backups will not reach Google Drive
	 */
	public function show_admin_warning_googledrive() {
		$this->show_admin_warning('<strong>Ahoi Backups:</strong> '.esc_html__('Sending backups to Google Drive is turned on, but Google Drive is not connected.', 'ahoibackups').' <a href="'.esc_url($this->page_url('settings')).'">'.esc_html__('Connect Google Drive', 'ahoibackups').'</a>');
	}

	/**
	 * Get the address of a tab of the plugin's page
	 *
	 * @param String $tab - the tab
	 *
	 * @return String
	 */
	public function page_url($tab = 'backups') {
		return add_query_arg(array('page' => 'ahoibackups', 'tab' => $tab), AhoiBackups_Options::admin_page_url());
	}

	/**
	 * Start a download of a backup. This method is called via the AJAX action ahoi_download_backup. May die instead of returning depending upon the mode in which it is called.
	 */
	public function ahoi_download_backup() {
		
		if (!AhoiBackups_Options::user_can_manage()) die('Unauthorised.');
		
		try {
			$global_wp_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', '_wpnonce');
			if (empty($global_wp_nonce) || !wp_verify_nonce($global_wp_nonce, 'ahoibackups_download')) die('Unauthorised.');
	
			if (empty($_REQUEST['timestamp']) || !is_numeric($_REQUEST['timestamp']) || empty($_REQUEST['type'])) die;
			$findex = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'findex');
			$findexes = empty($findex) ? array(0) : $findex;
			$stage = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'stage', '', false, 'string', 'sanitize_text_field');
			$file_path = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'filepath', '', false, 'string', null);
			
			$type = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'type', '', false, 'string', null);
			// This call may not actually return, depending upon what mode it is called in
			$result = $this->do_ahoi_download_backup($findexes, $type, (int) $_REQUEST['timestamp'], $stage, false, $file_path);
			
			// In theory, if a response was already sent, then Connection: close has been issued, and a Content-Length. However, some browsers ignores both of these, and then picks up the second output and complains.
			if (empty($result['already_closed'])) echo json_encode($result);
		} catch (Exception $e) {
			$log_message = 'PHP Fatal Exception error ('.get_class($e).') has occurred during download backup. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			echo json_encode(array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			));
		} catch (Error $e) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.errorFound -- The Error class does not exist in PHP below 5.6.
			$log_message = 'PHP Fatal error ('.get_class($e).') has occurred during download backup. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			echo json_encode(array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			));
		}
		die();
	}
	
	/**
	 * Ensure that a specified backup is present, downloading if necessary (or delete it, if the parameters so indicate). N.B. This function may die(), depending on the request being made in $stage
	 *
	 * @param Array            $findexes                  - the index number of the backup archive requested
	 * @param String           $type                      - the entity type (e.g. 'plugins') being requested
	 * @param Integer          $timestamp                 - identifier for the backup being requested (UNIX epoch time)
	 * @param Mixed            $stage                     - the stage; valid values include (have not audited for other possibilities) at least 'delete' and 2.
	 * @param Callable|Boolean $close_connection_callable - function used to close the connection to the caller; an array of data to return is passed. If false, then AhoiBackups::close_browser_connection is called with a JSON version of the data.
	 * @param String           $file_path                 - an over-ride for where to download the file to (basename only)
	 *
	 * @return Array - summary of the results. May also just die.
	 */
	public function do_ahoi_download_backup($findexes, $type, $timestamp, $stage, $close_connection_callable = false, $file_path = '') {

		if (function_exists('set_time_limit')) @set_time_limit(AHOIBACKUPS_SET_TIME_LIMIT);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.

		global $ahoibackups;
		
		if (!is_array($findexes)) $findexes = array($findexes);

		$connection_closed = false;

		// Check that it is a known entity type; if not, die
		if ('db' != substr($type, 0, 2)) {
			$backupable_entities = $ahoibackups->get_backupable_file_entities(true);
			foreach ($backupable_entities as $t => $info) {
				if ($type == $t) $type_match = true;
			}
			if (empty($type_match)) return array('result' => 'error', 'code' => 'no_such_type');
		}

		$debug_mode = AhoiBackups_Options::get_ahoi_option('updraft_debug_mode');

		// Retrieve the information from our backup history
		$backup_history = AhoiBackups_Backup_History::get_history();

		foreach ($findexes as $findex) {
			// This is a bit ugly; these variables get placed back into $_POST (where they may possibly have come from), so that AhoiBackups::log() can detect exactly where to log the download status.
			$_POST['findex'] = $findex;
			$_POST['type'] = $type;
			$_POST['timestamp'] = (int) $timestamp;

			// We already know that no possible entities have an MD5 clash (even after 2 characters)
			// Also, there's nothing enforcing a requirement that nonces are hexadecimal
			$job_nonce = dechex($timestamp).$findex.substr(md5($type), 0, 3);

			// You need a nonce before you can set job data. And we certainly don't yet have one.
			$ahoibackups->backup_time_nonce($job_nonce);

			// Set the job type before logging, as there can be different logging destinations
			$ahoibackups->jobdata_set('job_type', 'download');
			$ahoibackups->jobdata_set('job_time_ms', $ahoibackups->job_time_ms);

			// Base name
			$file = $backup_history[$timestamp][$type];

			// Deal with multi-archive sets
			if (is_array($file)) $file = $file[$findex];

			if (false !== strpos($file_path, '..')) {
				AhoiBackups_Manipulation_Functions::error_log("AhoiBackups_Admin::do_ahoi_download_backup : invalid file_path: $file_path");
				return array('result' => __('Error: invalid path', 'ahoibackups'));
			}

			if (!empty($file_path)) $file = $file_path;

			// Where it should end up being downloaded to
			$fullpath = $ahoibackups->backups_dir_location().'/'.$file;

			if (!empty($file_path) && strpos(realpath($fullpath), realpath($ahoibackups->backups_dir_location())) === false) {
				AhoiBackups_Manipulation_Functions::error_log("AhoiBackups_Admin::do_ahoi_download_backup : invalid fullpath: $fullpath");
				return array('result' => __('Error: invalid path', 'ahoibackups'));
			}

			if (2 == $stage) {
				$ahoibackups->spool_file($fullpath);
				// We only want to remove if it was a temp file from the zip browser
				if (!empty($file_path)) @unlink($fullpath);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
				// Do not return - we do not want the caller to add any output
				die;
			}

			if ('delete' == $stage) {
				@unlink($fullpath);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
				$ahoibackups->log("The file has been deleted ($file)");
				return array('result' => 'deleted');
			}

			// TODO: FIXME: Failed downloads may leave log files forever (though they are small)
			if ($debug_mode) $ahoibackups->logfile_open($ahoibackups->nonce);

			$error_levels = version_compare(PHP_VERSION, '8.4.0', '>=') ? E_ALL : E_ALL & ~E_STRICT;
			set_error_handler(array($ahoibackups, 'php_error'), $error_levels);

			$ahoibackups->log("Requested to obtain file: timestamp=$timestamp, type=$type, index=$findex");

			$itext = empty($findex) ? '' : $findex;
			$known_size = isset($backup_history[$timestamp][$type.$itext.'-size']) ? $backup_history[$timestamp][$type.$itext.'-size'] : 0;

			$services = isset($backup_history[$timestamp]['service']) ? $backup_history[$timestamp]['service'] : false;
			
			$services = $ahoibackups->get_canonical_service_list($services);
			
			$ahoibackups->jobdata_set('service', $services);

			// Fetch it from the cloud, if we have not already got it

			$needs_downloading = false;

			if (!file_exists($fullpath) && empty($services)) {
				$ahoibackups->log('This file does not exist locally, and there is no remote storage for this file.');
			} elseif (!file_exists($fullpath)) {
				// If the file doesn't exist and they're using one of the cloud options, fetch it down from the cloud.
				$needs_downloading = true;
				$ahoibackups->log('File does not yet exist locally - needs downloading');
			} elseif (is_array($services) && 1 == count($services) && 'email' == $services[0]) {
				$ahoibackups->log(__('The email protocol does not allow a remote backup to be retrieved from an email that has been sent.', 'ahoibackups').' '.__('Therefore, please download the attachment from the original backup email and upload it using the "Upload backup files" facility in the "Existing Backups" tab.', 'ahoibackups'), 'error');
				$ahoibackups->jobdata_set('dlfile_'.$timestamp.'_'.$type.'_'.$findex, 'failed');
				$ahoibackups->jobdata_set('dlerrors_'.$timestamp.'_'.$type.'_'.$findex, $ahoibackups->errors);
				return array('result' => 'error', 'code' => 'no_email_download');
			} elseif ($known_size > 0 && filesize($fullpath) < $known_size) {
				$ahoibackups->log("The file was found locally (".filesize($fullpath).") but did not match the size in the backup history ($known_size) - will resume downloading");
				$needs_downloading = true;
			} elseif ($known_size > 0 && filesize($fullpath) > $known_size) {
				$ahoibackups->log("The file was found locally (".filesize($fullpath).") but the size is larger than what is recorded in the backup history ($known_size) - will try to continue but if errors are encountered then check that the backup is correct");
			} elseif ($known_size > 0) {
				$ahoibackups->log('The file was found locally and matched the recorded size from the backup history ('.round($known_size/1024, 1).' KB)');
			} else {
				$ahoibackups->log('No file size was found recorded in the backup history. We will assume the local one is complete.');
				$known_size = filesize($fullpath);
			}
			
			// The AJAX responder that updates on progress wants to see this
			$ahoibackups->jobdata_set('dlfile_'.$timestamp.'_'.$type.'_'.$findex, "downloading:$known_size:$fullpath");

			if ($needs_downloading) {

				// Update the "last modified" time to dissuade any other instances from thinking that no downloaders are active
				@touch($fullpath);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.

				$msg = array(
					'result' => 'needs_download',
					'request' => array(
						'type' => $type,
						'timestamp' => $timestamp,
						'findex' => $findex
					)
				);
			
				if ($close_connection_callable && is_callable($close_connection_callable) && !$connection_closed) {
					$connection_closed = true;
					call_user_func($close_connection_callable, $msg);
				} elseif (!$connection_closed) {
					$connection_closed = true;
					$ahoibackups->close_browser_connection(json_encode($msg));
				}
				AhoiBackups_Storage_Methods_Interface::get_remote_file($services, $file, $timestamp);
				$needs_downloading = false;
			}

			// Now, be ready to spool the thing to the browser
			if (is_file($fullpath) && is_readable($fullpath) && !$needs_downloading) {

				// That message is then picked up by the AJAX listener
				$ahoibackups->jobdata_set('dlfile_'.$timestamp.'_'.$type.'_'.$findex, 'downloaded:'.filesize($fullpath).":$fullpath");

				$result = 'downloaded';
				
			} elseif ($needs_downloading) {

				$ahoibackups->jobdata_set('dlfile_'.$timestamp.'_'.$type.'_'.$findex, 'failed');
				$ahoibackups->jobdata_set('dlerrors_'.$timestamp.'_'.$type.'_'.$findex, $ahoibackups->errors);
				$ahoibackups->log('Remote fetch failed. File '.$fullpath.' did not exist or was unreadable. If you delete local backups then remote retrieval may have failed.');
				
				$result = 'download_failed';
			} else {
				$result = 'no_local_file';
			}

			restore_error_handler();

			if ($debug_mode) @fclose($ahoibackups->logfile_handle);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
			if (!$debug_mode) @unlink($ahoibackups->logfile_name);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
		}

		// The browser connection was possibly already closed, but not necessarily
		return array('result' => $result, 'already_closed' => $connection_closed);
	}

	/**
	 * This is used as a callback
	 *
	 * @param  Mixed $msg The data to be JSON encoded and sent back
	 */
	public function _ahoibackups_background_operation_started($msg) {
		global $ahoibackups;
		// The extra spaces are because of a bug seen on one server in handling of non-ASCII characters; see HS#11739
		$ahoibackups->close_browser_connection(json_encode($msg).'        ');
	}
	
	public function ahoi_ajax_handler() {
		$request_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'nonce');
		$subaction = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'subaction');

		$nonce = empty($request_nonce) ? '' : $request_nonce;

		if (!wp_verify_nonce($nonce, 'ahoibackups-credentialtest-nonce') || empty($subaction)) die('Security check');

		// Mitigation in case the nonce leaked to an unauthorised user
		if (!AhoiBackups_Options::user_can_manage()) return;
		
		// All others use _POST
		$data_in_get = array('get_log', 'get_fragment');
		
		// AhoiBackups_WPAdmin_Commands extends AhoiBackups_Commands - i.e. all commands are in there
		if (!class_exists('AhoiBackups_WPAdmin_Commands')) ahoi_try_include_file('includes/class-wpadmin-commands.php', 'include_once');
		$commands = new AhoiBackups_WPAdmin_Commands($this);
		
		if (method_exists($commands, $subaction)) {

			$data = in_array($subaction, $data_in_get) ? $_GET : $_POST;
			
			// Undo WP's slashing of GET/POST data
			$data = AhoiBackups_Manipulation_Functions::wp_unslash($data);
			
			// TODO: Once all commands come through here and through ahoi_send_command(), the data should always come from this attribute (once ahoi_send_command() is modified appropriately).
			if (isset($data['action_data'])) $data = $data['action_data'];
			try {
				$results = call_user_func(array($commands, $subaction), $data);
			} catch (Exception $e) {
				$log_message = 'PHP Fatal Exception error ('.get_class($e).') has occurred during '.$subaction.' subaction. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
				AhoiBackups_Manipulation_Functions::error_log($log_message);
				echo json_encode(array(
					'fatal_error' => true,
					'fatal_error_message' => $log_message
				));
				die;
			} catch (Error $e) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.errorFound -- The Error class does not exist in PHP below 5.6.
				$log_message = 'PHP Fatal error ('.get_class($e).') has occurred during '.$subaction.' subaction. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
				AhoiBackups_Manipulation_Functions::error_log($log_message);
				echo json_encode(array(
					'fatal_error' => true,
					'fatal_error_message' => $log_message
				));
				die;
			}
			if (is_wp_error($results)) {
				$results = array(
					'result' => false,
					'error_code' => $results->get_error_code(),
					'error_message' => $results->get_error_message(),
					'error_data' => $results->get_error_data(),
				);
			}
			
			if (is_string($results)) {
				// A handful of legacy methods, and some which are directly the source for iframes, for which JSON is not appropriate.
				echo $results; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped --the escaping should take place at the time the caller of this ajax handler receives a response from its request possibly after calling wp_remote_*() or JS jQuery.ajax()
			} else {
				echo json_encode($results);
			}
			die;
		}
		
		// Below are all the commands not ported over into class-commands.php or class-wpadmin-commands.php
		if ('activejobs_list' == $subaction) {
			try {
				// N.B. Also called from autobackup.php
				// TODO: This should go into AhoiBackups_Commands, once the add-ons have been ported to use ahoi_send_command()
				echo json_encode($this->get_activejobs_list(AhoiBackups_Manipulation_Functions::wp_unslash($_GET)));
			} catch (Exception $e) {
				$log_message = 'PHP Fatal Exception error ('.get_class($e).') has occurred during get active job list. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
				AhoiBackups_Manipulation_Functions::error_log($log_message);
				echo json_encode(array(
					'fatal_error' => true,
					'fatal_error_message' => $log_message
				));
			} catch (Error $e) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.errorFound -- The Error class does not exist in PHP below 5.6.
				$log_message = 'PHP Fatal error ('.get_class($e).') has occurred during get active job list. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
				AhoiBackups_Manipulation_Functions::error_log($log_message);
				echo json_encode(array(
					'fatal_error' => true,
					'fatal_error_message' => $log_message
				));
			}
			
		}

		die;

	}
	
	/**
	 * Delete a backup set, whilst respecting limits on how much to delete in one go
	 *
	 * @uses remove_backup_set_cleanup()
	 * @param Array $opts - deletion options; with keys backup_timestamp, delete_remote, [remote_delete_limit]
	 * @return Array - as from remove_backup_set_cleanup()
	 */
	public function delete_set($opts) {
		
		global $ahoibackups;

		if (function_exists('set_time_limit')) @set_time_limit(AHOIBACKUPS_SET_TIME_LIMIT);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
		
		$backups = AhoiBackups_Backup_History::get_history();
		$timestamps = (string) $opts['backup_timestamp'];

		$remote_delete_limit = (isset($opts['remote_delete_limit']) && $opts['remote_delete_limit'] > 0) ? (int) $opts['remote_delete_limit'] : PHP_INT_MAX;
		$processed_instance_ids = !empty($opts['processed_instance_ids']) && is_array($opts['processed_instance_ids']) ? $opts['processed_instance_ids'] : array();
		$is_continuation = $opts['is_continuation'];
		
		$timestamps = explode(',', $timestamps);
		$deleted_timestamps = '';
		$delete_remote = empty($opts['delete_remote']) ? false : true;

		// You need a nonce before you can set job data. And we certainly don't yet have one.
		$ahoibackups->backup_time_nonce();
		// Set the job type before logging, as there can be different logging destinations
		$ahoibackups->jobdata_set('job_type', 'delete');
		$ahoibackups->jobdata_set('job_time_ms', $ahoibackups->job_time_ms);

		if (AhoiBackups_Options::get_ahoi_option('updraft_debug_mode')) {
			$ahoibackups->logfile_open($ahoibackups->nonce);
			$error_levels = version_compare(PHP_VERSION, '8.4.0', '>=') ? E_ALL : E_ALL & ~E_STRICT;
			set_error_handler(array($ahoibackups, 'php_error'), $error_levels);
		}

		$ahoi_dir = $ahoibackups->backups_dir_location();
		$backupable_entities = $ahoibackups->get_backupable_file_entities(true, true);

		$local_deleted = 0;
		$remote_deleted = 0;
		$sets_removed = 0;
		
		$deletion_errors = array();
		$timestamps_list = implode(',', $timestamps);

		if (!$is_continuation) {
			foreach ($timestamps as $i => $timestamp) {
				unset($backups[$timestamp]['instance_file_deletions_error']);
			}
		}

		foreach ($timestamps as $i => $timestamp) {

			if (!isset($backups[$timestamp])) {
				return array('result' => 'error', 'message' => __('Backup set not found', 'ahoibackups'));
			}

			$nonce = isset($backups[$timestamp]['nonce']) ? $backups[$timestamp]['nonce'] : '';

			$delete_from_service = array();

			if ($delete_remote) {
				// Locate backup set
				if (isset($backups[$timestamp]['service'])) {
					// Convert to an array so that there is no uncertainty about how to process it
					$services = is_string($backups[$timestamp]['service']) ? array($backups[$timestamp]['service']) : $backups[$timestamp]['service'];
					if (is_array($services)) {
						foreach ($services as $service) {
							if (is_string($service) && 'none' != $service && 'email' != $service) $delete_from_service[] = $service;
						}
					}
				}
			}

			$delete_from_service = array_unique($delete_from_service); // it's possible that the same service was added more than one thus deleting already-done files over and over, we've seen a case when using SFTP service with two instance IDs and when rescanning remote storage will make two SFTP services appearing in the associated raw backup history

			$files_to_delete = array();
			foreach ($backupable_entities as $key => $ent) {
				if (isset($backups[$timestamp][$key])) {
					$files_to_delete[$key] = $backups[$timestamp][$key];
				}
			}
			// Delete DB
			foreach ($backups[$timestamp] as $key => $value) {
				if ('db' == strtolower(substr($key, 0, 2)) && '-size' != substr($key, -5, 5)) {
					$files_to_delete[$key] = $backups[$timestamp][$key];
				}
			}

			// Also delete the log
			if ($nonce && !AhoiBackups_Options::get_ahoi_option('updraft_debug_mode')) {
				$files_to_delete['log'] = "log.$nonce.txt";
			}
			
			$ahoibackups->register_wp_http_option_hooks();

			$start_time_for_file_deletions = microtime(true);

			foreach ($files_to_delete as $key => $files) {

				if (is_string($files)) $files = array($files);

				foreach ($files as $file) {
					if (is_file($ahoi_dir.'/'.$file) && @unlink($ahoi_dir.'/'.$file)) $local_deleted++;// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
				}

				if ('log' != $key && count($delete_from_service) > 0) {

					$entity_total_files = count($files);
					$entity_total_instances = 0;
					$entity_remote_deleted = 0;

					$storage_objects_and_ids = AhoiBackups_Storage_Methods_Interface::get_storage_objects_and_ids($delete_from_service);

					foreach ($delete_from_service as $service) {
					
						if ('email' == $service || 'none' == $service || !$service) continue;

						$deleted = -1;

						$remote_obj = $storage_objects_and_ids[$service]['object'];

						$instance_settings = $storage_objects_and_ids[$service]['instance_settings'];
						$this->backups_instance_ids = empty($backups[$timestamp]['service_instance_ids'][$service]) ? array() : $backups[$timestamp]['service_instance_ids'][$service];

						if (empty($instance_settings)) continue;
						
						uksort($instance_settings, array($this, 'instance_ids_sort'));

						foreach ($instance_settings as $instance_id => $options) {

							if (in_array($timestamp.'-'.$instance_id.'-'.$key, $processed_instance_ids)) continue; // see the unset($backups[$timestamp]['instance_file_deletions_error']); few lines below to see why we use this

							$entity_total_instances++;

							$remote_obj->set_options($options, false, $instance_id);

							foreach ($files as $file) {
								$hashed_file = md5($instance_id.$file);
								if (isset($backups[$timestamp]['instance_file_deletions_done']) && in_array($hashed_file, $backups[$timestamp]['instance_file_deletions_done'])) continue;
								if ($is_continuation && isset($backups[$timestamp]['instance_file_deletions_error']) && in_array($hashed_file, $backups[$timestamp]['instance_file_deletions_error'])) continue; // if it's a continuation then we don't want to retry deleting the same file over and over
								$deleted = $remote_obj->delete($file);
								
								if (true === $deleted) {
									$backups[$timestamp]['instance_file_deletions_done'][] = $hashed_file;
									$remote_deleted++;
									$entity_remote_deleted++;
								} else {
									// Handle abstracted error codes/return fail status. Including handle array/objects returned
									if (is_object($deleted) || is_array($deleted)) $deleted = false;
									
									if (!array_key_exists($instance_id, $deletion_errors)) {
										$deletion_errors[$instance_id] = array('error_code' => $deleted, 'service' => $service);
									}
									$backups[$timestamp]['instance_file_deletions_error'][] = $hashed_file;
								}
								if (floor(microtime(true)-$start_time_for_file_deletions) >= $remote_delete_limit) {
									return $this->remove_backup_set_cleanup(false, $backups, $local_deleted, $remote_deleted, $sets_removed, $timestamps_list, $deleted_timestamps, $deletion_errors, $processed_instance_ids);
								}
							}
							$processed_instance_ids[] = $timestamp.'-'.$instance_id.'-'.$key;
						}
					}
					if ($entity_total_files * $entity_total_instances === $entity_remote_deleted) {
						unset($backups[$timestamp][$key]);
						for ($file_index=1; $file_index < $entity_total_files; $file_index++) {
							unset($backups[$timestamp][$key.$file_index.'-size']);
							if (isset($backups[$timestamp]['checksums']) && is_array($backups[$timestamp]['checksums'])) {
								foreach (array_keys($backups[$timestamp]['checksums']) as $algo) {
									unset($backups[$timestamp]['checksums'][$algo][$key.$file_index]);
								}
							}
						}
						unset($backups[$timestamp][$key.'-size']);
						if (isset($backups[$timestamp]['checksums']) && is_array($backups[$timestamp]['checksums'])) {
							foreach (array_keys($backups[$timestamp]['checksums']) as $algo) {
								unset($backups[$timestamp]['checksums'][$algo][$key."0"]);
							}
						}
					}
				}
			}

			if (empty($backups[$timestamp]['instance_file_deletions_error'])) {
				unset($backups[$timestamp]);
				unset($timestamps[$i]);
				if ('' != $deleted_timestamps) $deleted_timestamps .= ',';
				$deleted_timestamps .= $timestamp;
				$timestamps_list = implode(',', $timestamps);
				$sets_removed++;
			} else {
				// we already have $processed_instance_ids variable that stores all already-done instances and it's going to be used during the continuation as long as it gets returned to the JS caller
				// so we unset the instance_file_deletions_error variable to prevent backup history from swelling
				unset($backups[$timestamp]['instance_file_deletions_error']);
			}
		}

		return $this->remove_backup_set_cleanup(true, $backups, $local_deleted, $remote_deleted, $sets_removed, $timestamps_list, $deleted_timestamps, $deletion_errors);

	}

	/**
	 * This function sorts the array of instance ids currently saved so that any instance id that is in both the saved settings and the backup history move to the top of the array, as these are likely to work. Then values that don't appear in the backup history move to the bottom.
	 *
	 * @param  String $a - the first instance id
	 * @param  String $b - the second instance id
	 * @return Integer   - returns an integer to indicate what position the $b value should be moved in
	 */
	public function instance_ids_sort($a, $b) {
		if (in_array($a, $this->backups_instance_ids)) {
			if (in_array($b, $this->backups_instance_ids)) return 0;
			return -1;
		}
		return in_array($b, $this->backups_instance_ids) ? 1 : 0;
	}

	/**
	 * Called by self::delete_set() to finish up before returning (whether the complete deletion is finished or not)
	 *
	 * @param Boolean $delete_complete        - whether the whole set is now gone (i.e. last round)
	 * @param Array	  $backups                - the backup history
	 * @param Integer $local_deleted          - how many backup archives were deleted from local storage
	 * @param Integer $remote_deleted         - how many backup archives were deleted from remote storage
	 * @param Integer $sets_removed           - how many complete sets were removed
	 * @param String  $timestamps             - a csv of remaining timestamps
	 * @param String  $deleted_timestamps     - a csv of deleted timestamps
	 * @param Array   $deletion_errors        - an array of abstracted deletion errors, consisting of [error_code, service, instance]. For user notification purposes only, main error logging occurs at service.
	 * @param Array   $processed_instance_ids - a list of processed instance IDs prefixed with their corresponding timestamp
	 *
	 * @return Array - information on the status, suitable for returning to the UI
	 */
	public function remove_backup_set_cleanup($delete_complete, $backups, $local_deleted, $remote_deleted, $sets_removed, $timestamps, $deleted_timestamps, $deletion_errors = array(), $processed_instance_ids = array()) {// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- $deletion_errors was used below but the code has been commented out.  Can both be removed?

		global $ahoibackups;

		$ahoibackups->register_wp_http_option_hooks(false);

		AhoiBackups_Backup_History::save_history($backups);

		$ahoibackups->log("Local files deleted: $local_deleted. Remote files deleted: $remote_deleted");
		
		$error_message_string = '';

		if ($delete_complete) {
			$set_message = __('Backup sets removed:', 'ahoibackups');
			$local_message = __('Local files deleted:', 'ahoibackups');
			$remote_message = __('Remote files deleted:', 'ahoibackups');

			if (AhoiBackups_Options::get_ahoi_option('updraft_debug_mode')) {
				restore_error_handler();
			}
			
			return array('result' => 'success', 'set_message' => $set_message, 'local_message' => $local_message, 'remote_message' => $remote_message, 'backup_sets' => $sets_removed, 'backup_local' => $local_deleted, 'backup_remote' => $remote_deleted, 'deleted_timestamps' => $deleted_timestamps, 'error_messages' => $error_message_string);
		} else {
		
			return array('result' => 'continue', 'backup_local' => $local_deleted, 'backup_remote' => $remote_deleted, 'backup_sets' => $sets_removed, 'timestamps' => $timestamps, 'deleted_timestamps' => $deleted_timestamps, 'error_messages' => $error_message_string, 'processed_instance_ids' => $processed_instance_ids);
		}
	}

	/**
	 * Get the history status HTML and other information
	 *
	 * @param Boolean $rescan       - whether to rescan local storage
	 * @param Boolean $remotescan   - whether to also rescan remote storage
	 * @param Boolean $debug        - whether to return debugging information also
	 * @param Integer $backup_count - a count of the total backups we want to display on the front end for use by AhoiBackups_Backup_History::existing_backup_table()
	 *
	 * @return Array - the information requested
	 */
	public function get_history_status($rescan, $remotescan, $debug = false, $backup_count = 0) {
	
		global $ahoibackups;

		if (function_exists('set_time_limit')) @set_time_limit(AHOIBACKUPS_SET_TIME_LIMIT); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
	
		if ($rescan) $messages = AhoiBackups_Backup_History::rebuild($remotescan, false, $debug);
		$backup_history = AhoiBackups_Backup_History::get_history();
		$output = AhoiBackups_Backup_History::existing_backup_table($backup_history, $backup_count);
		
		$data = array();

		if (!empty($messages) && is_array($messages)) {
			$noutput = '';
			foreach ($messages as $msg) {
				if (is_string($msg)) {
					$noutput .= '<li><em>'.$msg.'</em></li>';
				} else {
					if (empty($msg['code']) || 'file-listing' != $msg['code']) {
						$noutput .= '<li>'.(empty($msg['desc']) ? '' : $msg['desc'].': ').'<em>'.$msg['message'].'</em></li>';
					}
					if (!empty($msg['data'])) {
						$key = $msg['method'].'-'.$msg['service_instance_id'];
						$data[$key] = $msg['data'];
					}
				}
			}
			if ($noutput) {
				$output = '<ul class="ul-disc">'.$noutput.'</ul>'.$output;
			}
		}
		
		$logs_exist = (false !== strpos($output, 'downloadlog'));
		if (!$logs_exist) {
			list($mod_time, $log_file, $nonce) = $ahoibackups->last_modified_log();// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Unused parameter is present because the method returns an array.
			if ($mod_time) $logs_exist = true;
		}
		
		return apply_filters('ahoibackups_get_history_status_result', array(
			'n' => __('Existing backups', 'ahoibackups').' <span class="ahoi_existing_backups_count">('.count($backup_history).')</span>',
			't' => $output,  // table
			'data' => $data,
			'cksum' => md5($output),
			'logs_exist' => $logs_exist,
			'web_server_disk_space' => AhoiBackups_Filesystem_Functions::web_server_disk_space(true),
		));
	}
	
	/**
	 * Stop an active backup job
	 *
	 * @param String $job_id - job ID of the job to stop
	 *
	 * @return Array - information on the outcome of the attempt
	 */
	public function activejobs_delete($job_id) {
			
		if (preg_match("/^[0-9a-f]{12}$/", $job_id)) {
		
			global $ahoibackups;
			$cron = get_option('cron', array());

			$jobdata = $ahoibackups->jobdata_getarray($job_id);
			
			$ahoi_dir = $ahoibackups->backups_dir_location();
			if (file_exists($ahoi_dir.'/log.'.$job_id.'.txt')) touch($ahoi_dir.'/deleteflag-'.$job_id.'.txt');
			
			foreach ($cron as $time => $job) {
				if (!isset($job['updraft_backup_resume'])) continue;
				foreach ($job['updraft_backup_resume'] as $hook => $info) {
					if (isset($info['args'][1]) && $info['args'][1] == $job_id) {
						$args = $cron[$time]['updraft_backup_resume'][$hook]['args'];
						wp_unschedule_event($time, 'updraft_backup_resume', $args);

						if (!class_exists('Ahoi_Semaphore_3_0')) ahoi_try_include_file('includes/class-ahoi-semaphore.php', 'include_once');
						
						$ahoibackups_semaphore = new Ahoi_Semaphore_3_0('ahoi_backupjob_'.$job_id);
						$ahoibackups_semaphore->delete();
						
						return array('ok' => 'Y', 'c' => 'deleted', 'm' => __('Job deleted', 'ahoibackups'));
					}
				}
			}
		}

		return array('ok' => 'N', 'c' => 'not_found', 'm' => __('Could not find that job - perhaps it has already finished?', 'ahoibackups'));

	}

	/**
	 * Input: an array of items
	 * Each item is in the format: <base>,<timestamp>,<type>(,<findex>)
	 * The 'base' is not for us: we just pass it straight back
	 *
	 * @param  array $downloaders Array of Items to download
	 * @return array
	 */
	public function get_download_statuses($downloaders) {
		global $ahoibackups;
		$download_status = array();
		foreach ($downloaders as $downloader) {
			// prefix, timestamp, entity, index
			if (preg_match('/^([^,]+),(\d+),([-a-z]+|db[0-9]+),(\d+)$/', $downloader, $matches)) {
				$findex = (empty($matches[4])) ? '0' : $matches[4];
				$ahoibackups->nonce = dechex($matches[2]).$findex.substr(md5($matches[3]), 0, 3);
				$ahoibackups->jobdata_reset();
				$status = $this->download_status($matches[2], $matches[3], $matches[4]);
				if (is_array($status)) {
					$status['base'] = $matches[1];
					$status['timestamp'] = $matches[2];
					$status['what'] = $matches[3];
					$status['findex'] = $findex;
					$download_status[] = $status;
				}
			}
		}
		return $download_status;
	}
	
	/**
	 * Get, as HTML output, a list of active jobs
	 *
	 * @param Array $request - details on the request being made (e.g. extra info to include)
	 *
	 * @return String
	 */
	public function get_activejobs_list($request) {

		global $ahoibackups;
	
		$download_status = empty($request['downloaders']) ? array() : $this->get_download_statuses(explode(':', $request['downloaders']));

		if (!empty($request['oneshot'])) {
			$job_id = get_site_option('updraft_oneshotnonce', false);
			// print_active_job() for one-shot jobs that aren't in cron
			$active_jobs = (false === $job_id) ? '' : $this->print_active_job($job_id, true);
		} elseif (!empty($request['thisjobonly'])) {
			// print_active_jobs() is for resumable jobs where we want the cron info to be included in the output
			$active_jobs = $this->print_active_jobs($request['thisjobonly']);
		} else {
			$active_jobs = $this->print_active_jobs();
		}
		$logupdate_array = array();
		if (!empty($request['log_fetch'])) {
			if (isset($request['log_nonce'])) {
				$log_nonce = $request['log_nonce'];
				$log_pointer = isset($request['log_pointer']) ? absint($request['log_pointer']) : 0;
				$logupdate_array = $this->fetch_log($log_nonce, $log_pointer);
			}
		}
		$res = array(
			// We allow the front-end to decide what to do if there's nothing logged - we used to (up to 1.11.29) send a pre-defined message
			'l' => htmlspecialchars(AhoiBackups_Options::get_ahoi_lastmessage()),
			'j' => $active_jobs,
			'ds' => $download_status,
			'u' => $logupdate_array
		);

		return $res;
	}
	
	/**
	 * Start a new backup
	 *
	 * @param Array			   $request
	 * @param Boolean|Callable $close_connection_callable
	 */
	public function request_backupnow($request, $close_connection_callable = false) {
		global $ahoibackups;

		$backupnow_nocloud = !empty($request['backupnow_nocloud']);
		

		$entities = !empty($request['onlythisfileentity']) ? explode(',', $request['onlythisfileentity']) : array();

		$remote_storage_instances = array();

		// if only_these_cloud_services is not an array then all connected remote storage locations are being backed up to and we don't need to do this
		if (!empty($request['only_these_cloud_services']) && is_array($request['only_these_cloud_services'])) {
			$remote_storage_locations = $request['only_these_cloud_services'];
			
			foreach ($remote_storage_locations as $key => $value) {
				/*
					This name key inside the value array is the remote storage method name prefixed by 28 characters (ahoi_include_remote_service_) so we need to remove them to get the actual name, then the value key inside the value array has the instance id.
				*/
				$remote_storage_instances[substr($value['name'], strlen('ahoi_include_remote_service_'))][$key] = $value['value'];
			}
		}


		// The call to backup_time_nonce() allows us to know the nonce in advance, and return it
		$nonce = $ahoibackups->backup_time_nonce();

		$msg = array(
			'nonce' => $nonce,
			'm' => apply_filters('ahoibackups_backupnow_start_message', '<strong>'.__('Start backup', 'ahoibackups').':</strong> '.htmlspecialchars(__('OK.', 'ahoibackups').' '.__('You should soon see activity in the "Last log message" field below.', 'ahoibackups')), $nonce)
		);

		if (!empty($request['backup_nonce']) && 'current' != $request['backup_nonce']) $msg['nonce'] = $request['backup_nonce'];

		if ($close_connection_callable && is_callable($close_connection_callable)) {
			call_user_func($close_connection_callable, $msg);
		} else {
			$ahoibackups->close_browser_connection(json_encode($msg));
		}

		
		$options = array('nocloud' => $backupnow_nocloud, 'use_nonce' => $nonce);
		if (!empty($request['onlythisfileentity']) && is_string($request['onlythisfileentity'])) {
			// Something to see in the 'last log' field when it first appears, before the backup actually starts
			$ahoibackups->log(__('Start backup', 'ahoibackups'));
			$options['restrict_files_to_override'] = explode(',', $request['onlythisfileentity']);
		}

		if (!empty($request['extradata'])) $options['extradata'] = $request['extradata'];

		if (!empty($remote_storage_instances)) $options['remote_storage_instances'] = $remote_storage_instances;
		
		$options['always_keep'] = !empty($request['always_keep']);

		$event = empty($request['backupnow_nofiles']) ? (empty($request['backupnow_nodb']) ? 'updraft_backupnow_backup_all' : 'updraft_backupnow_backup') : 'updraft_backupnow_backup_database';

		do_action($event, apply_filters('ahoi_backupnow_options', $options, $request)); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- $event is always one of the 3 literal, already-prefixed strings assigned immediately above.
	}
	
	/**
	 * Get the contents of a log file
	 *
	 * @param String  $backup_nonce	 - the backup id; or empty, for the most recently modified
	 * @param Integer $log_pointer	 - the byte count to fetch from
	 * @param String  $output_format - the format to return in; allowed as 'html' (which will escape HTML entities in what is returned) and 'raw'
	 *
	 * @return String
	 */
	public function fetch_log($backup_nonce = '', $log_pointer = 0, $output_format = 'html') {
		global $ahoibackups;

		if (empty($backup_nonce)) {
			list($mod_time, $log_file, $nonce) = $ahoibackups->last_modified_log();// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Unused parameter is present because the method returns an array.
		} else {
			$nonce = $backup_nonce;
		}

		if (!preg_match('/^[0-9a-f]+$/', $nonce)) die('Security check');
		
		$log_content = '';
		$new_pointer = $log_pointer;
		
		if (!empty($nonce)) {
			$ahoi_dir = $ahoibackups->backups_dir_location();

			$potential_log_file = $ahoi_dir."/log.".$nonce.".txt";

			if (is_readable($potential_log_file)) {
				
				$templog_array = array();
				$log_file = fopen($potential_log_file, "r");
				if ($log_pointer > 0) fseek($log_file, $log_pointer);
				
				while (($buffer = fgets($log_file, 4096)) !== false) {
					$templog_array[] = $buffer;
				}
				if (!feof($log_file)) {
					$templog_array[] = __('Error: unexpected file read fail', 'ahoibackups');
				}
				
				$new_pointer = ftell($log_file);
				$log_content = implode("", $templog_array);

				
			} else {
				$log_content .= __('The log file could not be read.', 'ahoibackups');
			}

		} else {
			$log_content .= __('The log file could not be read.', 'ahoibackups');
		}
		
		if ('html' == $output_format) $log_content = htmlspecialchars($log_content);
		
		$ret_array = array(
			'log' => $log_content,
			'nonce' => $nonce,
			'pointer' => $new_pointer
		);
		
		return $ret_array;
	}

	/**
	 * Get a count for the number of overdue cron jobs
	 *
	 * @return Integer - how many cron jobs are overdue
	 */
	public function howmany_overdue_crons() {
		$how_many_overdue = 0;
		if (function_exists('_get_cron_array') || (is_file(ABSPATH.WPINC.'/cron.php') && include_once(ABSPATH.WPINC.'/cron.php') && function_exists('_get_cron_array'))) {
			$crons = _get_cron_array();
			if (is_array($crons)) {
				$timenow = time();
				foreach ($crons as $jt => $job) {
					if ($jt < $timenow) $how_many_overdue++;
				}
			}
		}
		return $how_many_overdue;
	}

	public function get_php_errors($errno, $errstr, $errfile, $errline) {
		global $ahoibackups;
		if (0 == error_reporting()) return true; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- The error_reporting() function is used to get the current PHP error level.
		$logline = $ahoibackups->php_error_to_logline($errno, $errstr, $errfile, $errline);
		if (false !== $logline) $this->logged[] = $logline;
		// Don't pass it up the chain (since it's going to be output to the user always)
		return true;
	}

	private function download_status($timestamp, $type, $findex) {
		global $ahoibackups;
		$response = array('m' => $ahoibackups->jobdata_get('dlmessage_'.$timestamp.'_'.$type.'_'.$findex).'<br>');
		if ($file = $ahoibackups->jobdata_get('dlfile_'.$timestamp.'_'.$type.'_'.$findex)) {
			if ('failed' == $file) {
				$response['e'] = __('Download failed', 'ahoibackups').'<br>';
				$response['failed'] = true;
				$errs = $ahoibackups->jobdata_get('dlerrors_'.$timestamp.'_'.$type.'_'.$findex);
				if (is_array($errs) && !empty($errs)) {
					$response['e'] .= '<ul class="disc">';
					foreach ($errs as $err) {
						if (is_array($err)) {
							$response['e'] .= '<li>'.htmlspecialchars($err['message']).'</li>';
						} else {
							$response['e'] .= '<li>'.htmlspecialchars($err).'</li>';
						}
					}
					$response['e'] .= '</ul>';
				}
			} elseif (preg_match('/^downloaded:(\d+):(.*)$/', $file, $matches) && file_exists($matches[2])) {
				$response['p'] = 100;
				$response['f'] = $matches[2];
				$response['s'] = (int) $matches[1];
				$response['t'] = (int) $matches[1];
				$response['m'] = __('File ready.', 'ahoibackups');
				if ('db' != substr($type, 0, 2)) $response['can_show_contents'] = true;
			} elseif (preg_match('/^downloading:(\d+):(.*)$/', $file, $matches) && file_exists($matches[2])) {
				// Convert to bytes
				$response['f'] = $matches[2];
				$total_size = (int) max($matches[1], 1);
				$cur_size = filesize($matches[2]);
				$response['s'] = $cur_size;
				$file_age = time() - filemtime($matches[2]);
				if ($file_age > 20) $response['a'] = time() - filemtime($matches[2]);
				$response['t'] = $total_size;
				$response['m'] .= __("Download in progress", 'ahoibackups').' ('.round($cur_size/1024).' / '.round(($total_size/1024)).' KB)';
				$response['p'] = round(100*$cur_size/$total_size);
			} else {
				$response['m'] .= __('No local copy present.', 'ahoibackups');
				$response['p'] = 0;
				$response['s'] = 0;
				$response['t'] = 1;
			}
		}
		return $response;
	}

	/**
	 * Used with the WP filter upload_dir to adjust where uploads go to when uploading a backup
	 *
	 * @param Array $uploads - pre-filter array
	 *
	 * @return Array - filtered array
	 */
	public function upload_dir($uploads) {
		global $ahoibackups;
		$ahoi_dir = $ahoibackups->backups_dir_location();
		if (is_writable($ahoi_dir)) $uploads['path'] = $ahoi_dir;
		return $uploads;
	}

	/**
	 * We do actually want to over-write
	 *
	 * @param  String $dir  Directory
	 * @param  String $name Name
	 * @param  String $ext  File extension
	 *
	 * @return String
	 */
	public function unique_filename_callback($dir, $name, $ext) {// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter use
		return $name.$ext;
	}

	public function sanitize_file_name($filename) {
		// WordPress 3.4.2 on multisite (at least) adds in an unwanted underscore
		return preg_replace('/-db(.*)\.gz_\.crypt$/', '-db$1.gz.crypt', $filename);
	}

	/**
	 * Runs upon the WordPress action plupload_action
	 */
	public function plupload_action() {

		global $ahoibackups;
		if (function_exists('set_time_limit')) @set_time_limit(AHOIBACKUPS_SET_TIME_LIMIT);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.

		if (!AhoiBackups_Options::user_can_manage()) return;
		check_ajax_referer('ahoi-uploader');

		$ahoi_dir = $ahoibackups->backups_dir_location();
		if (!@AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir)) {// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the method.
			echo json_encode(
				array(
					'e' => sprintf(
						/* translators: %s: Backup directory path */
						__("Backup directory (%s) is not writable, or does not exist.", 'ahoibackups'),
						$ahoi_dir
					).' '.__('You will find more information about this in the Settings section.', 'ahoibackups')
				)
			);
			exit;
		}
		
		add_filter('upload_dir', array($this, 'upload_dir'));
		add_filter('sanitize_file_name', array($this, 'sanitize_file_name'));
		// handle file upload

		$farray = array('test_form' => true, 'action' => 'ahoi_plupload_action');

		$farray['test_type'] = false;
		$farray['ext'] = 'x-gzip';
		$farray['type'] = 'application/octet-stream';

		if (!isset($_POST['chunks'])) {
			$farray['unique_filename_callback'] = array($this, 'unique_filename_callback');
		}
		$file = AhoiBackups_Manipulation_Functions::fetch_superglobal('files', 'async-upload', array(), false, 'array');
		$status = wp_handle_upload($file, $farray);
		remove_filter('upload_dir', array($this, 'upload_dir'));
		remove_filter('sanitize_file_name', array($this, 'sanitize_file_name'));
		$post_name = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'name');
		$final_file = isset($post_name) ? basename($post_name) : basename($status['file']);

		if (isset($status['error'])) {
			echo json_encode(array('e' => $status['error']));
			exit;
		}

		// If this was the chunk, then we should instead be concatenating onto the final file
		$chunk = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'chunk');
		if (isset($_POST['chunks']) && isset($chunk) && preg_match('/^[0-9]+$/', $chunk)) {
			
			if (!rename($status['file'], $ahoi_dir.'/'.$final_file.'.'.$chunk.'.zip.tmp')) {
				@unlink($status['file']);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
				echo json_encode(
					array(
						'e' => sprintf(
							/* translators: %s: Error message */
							__('Error: %s', 'ahoibackups'),
							__('This file could not be uploaded', 'ahoibackups')
						)
					)
				);
				exit;
			}
			
			$status['file'] = $ahoi_dir.'/'.$final_file.'.'.$chunk.'.zip.tmp';

		}

		$response = array();
		if (!isset($_POST['chunks']) || (isset($chunk) && preg_match('/^[0-9]+$/', $chunk) && $chunk == $_POST['chunks']-1) && isset($final_file)) {
			if (!preg_match('/^log\.[a-f0-9]{12}\.txt/i', $final_file) && !preg_match('/^backup_([\-0-9]{15})_.*_([0-9a-f]{12})-([\-a-z]+)([0-9]+)?(\.(zip|gz|gz\.crypt))?$/i', $final_file, $matches)) {
				$accept = apply_filters('ahoibackups_accept_archivename', array());
				if (is_array($accept)) {
					foreach ($accept as $acc) {
						if (preg_match('/'.$acc['pattern'].'/i', $final_file)) {
							/* translators: %s: Backup tool name */
							$response['dm'] = sprintf(__('This backup was created by %s, and can be imported.', 'ahoibackups'), $acc['desc']);
						}
					}
				}
				if (empty($response['dm'])) {
					if (isset($status['file'])) @unlink($status['file']);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
					echo json_encode(
						array(
							'e' => sprintf(
								/* translators: %s: Error message */
								__('Error: %s', 'ahoibackups'),
								__('Bad filename format - this does not look like a file created by Ahoi Backups', 'ahoibackups')
							)
						)
					);
					exit;
				}
			} else {
				$backupable_entities = $ahoibackups->get_backupable_file_entities(true);
				$type = isset($matches[3]) ? $matches[3] : '';
				if (!preg_match('/^log\.[a-f0-9]{12}\.txt/', $final_file) && 'db' != $type && !isset($backupable_entities[$type])) {
					if (isset($status['file'])) @unlink($status['file']);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
					echo json_encode(
						array(
							'e' => sprintf(
								/* translators: %s: Error message */
								__('Error: %s', 'ahoibackups'),
								sprintf(
									/* translators: %s: Object type */
									__('This looks like a file created by Ahoi Backups, but this install does not know about this type of object: %s.', 'ahoibackups'),
									htmlspecialchars($type)
								)
							)
						)
					);
					exit;
				}
			}
			
			// Final chunk? If so, then stich it all back together
			if (isset($_POST['chunk']) && $_POST['chunk'] == $_POST['chunks']-1 && !empty($final_file)) {
				if ($wh = fopen($ahoi_dir.'/'.$final_file, 'wb')) {
					for ($i = 0; $i < $_POST['chunks']; $i++) {
						$rf = $ahoi_dir.'/'.$final_file.'.'.$i.'.zip.tmp';
						if ($rh = fopen($rf, 'rb+')) {

							// April 1st 2020 - Due to a bug during uploads to Dropbox some backups had string "null" appended to the end which caused warnings, this removes the string "null" from these backups
							fseek($rh, -4, SEEK_END);
							$data = fgets($rh, 5);
							
							if ("null" === $data) {
								ftruncate($rh, filesize($rf) - 4);
							}

							fseek($rh, 0, SEEK_SET);
							
							while ($line = fread($rh, 524288)) {
								fwrite($wh, $line);
							}
							fclose($rh);
							@unlink($rf);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise if the file doesn't exist.
						}
					}
					fclose($wh);
					$status['file'] = $ahoi_dir.'/'.$final_file;
					if ('.tar' == substr($final_file, -4, 4)) {
						if (file_exists($status['file'].'.gz')) unlink($status['file'].'.gz');
						if (file_exists($status['file'].'.bz2')) unlink($status['file'].'.bz2');
					} elseif ('.tar.gz' == substr($final_file, -7, 7)) {
						if (file_exists(substr($status['file'], 0, strlen($status['file'])-3))) unlink(substr($status['file'], 0, strlen($status['file'])-3));
						if (file_exists(substr($status['file'], 0, strlen($status['file'])-3).'.bz2')) unlink(substr($status['file'], 0, strlen($status['file'])-3).'.bz2');
					} elseif ('.tar.bz2' == substr($final_file, -8, 8)) {
						if (file_exists(substr($status['file'], 0, strlen($status['file'])-4))) unlink(substr($status['file'], 0, strlen($status['file'])-4));
						if (file_exists(substr($status['file'], 0, strlen($status['file'])-4).'.gz')) unlink(substr($status['file'], 0, strlen($status['file'])-3).'.gz');
					}
				}
			}
			
		}

		// send the uploaded file url in response
		$response['m'] = $status['url'];
		echo json_encode($response);
		exit;
	}

	/**
	 * Output the settings page content. Will also run a restore if $_REQUEST so indicates.
	 */
	public function settings_output() {

		if (!AhoiBackups_Options::user_can_manage()) wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'ahoibackups'));

		global $ahoibackups;

		/**
		 * We use request here because the initial restore is triggered by a POSTed form. we then may need to obtain credential for the WP_Filesystem. to do this WP outputs a form, but we don't pass our parameters via that. So the values are passed back in as GET parameters.
		 */
		if (isset($_REQUEST['action']) && (('ahoi_restore' == $_REQUEST['action'] && isset($_REQUEST['backup_timestamp'])) || ('ahoi_restore_continue' == $_REQUEST['action'] && !empty($_REQUEST['job_id'])))) {
			$request_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'nonce');
			if (empty($request_nonce) || !wp_verify_nonce($request_nonce, 'ahoibackups-credentialtest-nonce')) die('Security Check');
			$this->prepare_restore();
			return;
		}

		if (isset($_REQUEST['action']) && 'ahoi_delete_old_dirs' == $_REQUEST['action']) {
			$delete_old_dirs_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'ahoi_delete_old_dirs_nonce');
			$nonce = empty($delete_old_dirs_nonce) ? '' : $delete_old_dirs_nonce;
			if (!wp_verify_nonce($nonce, 'ahoibackups-credentialtest-nonce')) die('Security check');
			$this->delete_old_dirs_go();
			return;
		}

		$tab = $this->get_current_tab();

		$this->include_template('wp-admin/settings/header.php', false, array('main_tabs' => $this->get_main_tabs_array(), 'current_tab' => $tab));

		$this->print_page_notices();

		$this->include_template('wp-admin/settings/tab-'.$tab.'.php', false, $this->get_tab_variables($tab));

		$this->include_template('wp-admin/settings/footer.php');
	}

	/**
	 * Output the notices which depend upon the current request
	 */
	private function print_page_notices() {

		global $ahoibackups;

		$error = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'error');
		$error_description = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'error_description');
		if (!empty($error)) $this->show_admin_warning(empty($error_description) ? esc_html($error) : esc_html($error_description).' ('.esc_html($error).')', 'error');

		if (isset($_GET['ahoi_saved'])) $this->show_admin_warning(esc_html__('Settings saved.'), 'success is-dismissible'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain, WordPress.Security.NonceVerification.Recommended -- The string exists within the WordPress core; the parameter only leads to a notice being shown.
		if (isset($_GET['ahoi_wiped'])) $this->show_admin_warning(esc_html__('Your settings have been wiped.', 'ahoibackups'), 'success is-dismissible'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The parameter only leads to a notice being shown.

		$nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'nonce');
		if (isset($_GET['action']) && 'ahoi_create_backup_dir' == $_GET['action'] && isset($nonce) && wp_verify_nonce($nonce, 'create_backup_dir')) {
			$created = $this->create_backup_dir();
			if (is_wp_error($created)) {
				$this->show_admin_warning(esc_html__('Backup directory could not be created', 'ahoibackups').': '.esc_html(implode(' ', $created->get_error_messages())), 'error');
			} elseif (false !== $created) {
				$this->show_admin_warning(esc_html__('Backup directory successfully created.', 'ahoibackups'), 'success');
			}
		}

		if (isset($_GET['ahoi_restore_success'])) $this->show_admin_warning('<strong>'.esc_html__('Your backup has been restored.', 'ahoibackups').'</strong>', 'success'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The parameter only leads to a notice being shown.

		if ($this->scan_old_dirs(true)) $this->print_delete_old_dirs_form();

		if (!$ahoibackups->memory_check(64)) {
			$memory_check_current = $ahoibackups->memory_check_current();
			if ($memory_check_current > 0) {
				$this->show_admin_warning(esc_html(__('Your PHP memory limit (set by your web hosting company) is very low.', 'ahoibackups').' '.__('Ahoi Backups attempted to raise it but was unsuccessful.', 'ahoibackups').' '.__('Current limit is:', 'ahoibackups').' '.$memory_check_current.' MB'));
			}
		}

		if (!empty($ahoibackups->errors)) {
			echo '<div class="notice notice-error ahoi_list_errors">';
			$ahoibackups->list_errors();
			echo '</div>';
		}
	}

	/**
	 * Get the variables that the template of a tab needs
	 *
	 * @param String $tab - the tab
	 *
	 * @return Array
	 */
	private function get_tab_variables($tab) {

		global $ahoibackups;

		if ('backups' === $tab) {
			$backup_history = AhoiBackups_Backup_History::get_history();
			if (empty($backup_history)) {
				AhoiBackups_Backup_History::rebuild();
				$backup_history = AhoiBackups_Backup_History::get_history();
			}
			return array(
				'backup_history' => $backup_history,
				'service' => (array) $ahoibackups->just_one($ahoibackups->get_canonical_service_list()),
				'backupable_entities' => $ahoibackups->get_backupable_file_entities(true, true),
				'file_mods_allowed' => !defined('DISALLOW_FILE_MODS') || !DISALLOW_FILE_MODS
			);
		}

		return array();
	}

	/**
	 * Get main tabs array
	 *
	 * @return Array Array which have key as a tab key and value as tab label
	 */
	private function get_main_tabs_array() {
		return apply_filters(
			'ahoibackups_main_tabs',
			array(
				'backups' => __('Backup / Restore', 'ahoibackups'),
				'settings' => __('Settings', 'ahoibackups'),
				'expert' => __('Advanced Tools', 'ahoibackups'),
				'about' => __('About', 'ahoibackups'),
			)
		);
	}

	/**
	 * Get the tab being displayed
	 *
	 * @return String
	 */
	public function get_current_tab() {
		$tab = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'tab');
		return (is_string($tab) && array_key_exists($tab, $this->get_main_tabs_array())) ? $tab : 'backups';
	}

	/**
	 * Potentially register an action for showing restore progress
	 */
	private function print_restore_in_progress_box_if_needed() {
		global $ahoibackups;
		$check_restore_progress = $ahoibackups->check_restore_progress();
		// Check to see if the restore is still in progress
		if (is_array($check_restore_progress) && true == $check_restore_progress['status']) {

			$restore_jobdata = $check_restore_progress['restore_jobdata'];
			$restore_jobdata['jobid'] = $check_restore_progress['restore_in_progress'];
			$this->restore_in_progress_jobdata = $restore_jobdata;

			add_action('all_admin_notices', array($this, 'show_admin_restore_in_progress_notice'));
			add_action('admin_print_footer_scripts', array($this, 'print_unfinished_restoration_dialog_scripts'));
		}
	}

	/**
	 * This function is called via the command class, it will get the resume restore notice to be shown when a restore is taking place over AJAX
	 *
	 * @param string $job_id - the id of the job
	 *
	 * @return WP_Error|string - can return a string containing html or a WP_Error
	 */
	public function get_restore_resume_notice($job_id) {
		global $ahoibackups;

		if (empty($job_id)) return new WP_Error('missing_parameter', 'Missing parameters.');
		
		$restore_jobdata = $ahoibackups->jobdata_getarray($job_id);

		if (!is_array($restore_jobdata) || empty($restore_jobdata)) return new WP_Error('missing_jobdata', 'Job data not found.');

		$restore_jobdata['jobid'] = $job_id;
		$this->restore_in_progress_jobdata = $restore_jobdata;

		$html = $this->show_admin_restore_in_progress_notice(true);

		if (empty($html)) return new WP_Error('job_aborted', 'Job aborted.');

		return $html;
	}

	/**
	 * If added, then runs upon the WP action all_admin_notices, or can be called via get_restore_resume_notice() for when a restore is running over AJAX
	 *
	 * @param Boolean $return_instead_of_echo - indicates if we want to add the tfa UI
	 * @param Boolean $exclude_js             - indicates if we want to exclude the js in the returned html
	 *
	 * @return void|string - can return a string containing html or echo the html to page
	 */
	public function show_admin_restore_in_progress_notice($return_instead_of_echo = false) {

		$action = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'action');
		$job_id = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'job_id');
	
		if (isset($action) && 'ahoi_restore_abort' === $action && !empty($job_id) && is_string($job_id)) {
			
			if (empty($this->restore_in_progress_jobdata) || !is_array($this->restore_in_progress_jobdata) || !isset($this->restore_in_progress_jobdata['jobid']) || $this->restore_in_progress_jobdata['jobid'] != $job_id) {
				$html = 'Job ID not found.<br>';
			} else {
				$html = '';
				delete_site_option('updraft_restore_in_progress');
			}
			if ($return_instead_of_echo) return $html;
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $html only ever holds the hardcoded string 'Job ID not found.<br>' or an empty string set above; it contains no user input.
			return;
		}
	
		$restore_jobdata = $this->restore_in_progress_jobdata;
		$seconds_ago = time() - (int) $restore_jobdata['job_time_ms'];
		$minutes_ago = floor($seconds_ago/60);
		$seconds_ago = $seconds_ago - $minutes_ago*60;
		/* translators: 1: Minutes, 2: Seconds */
		$time_ago = sprintf(__('%1$s minutes, %2$s seconds', 'ahoibackups'), $minutes_ago, $seconds_ago);

		$html = '<div class="notice notice-warning show_admin_restore_in_progress_notice"><div class="ahoi_admin_restore_dialog">';
		$html .= '<p><strong>Ahoi Backups: '.__('Unfinished restoration', 'ahoibackups').'</strong></p>';
		/* translators: %s: Time ago */
		$html .= '<p>'.sprintf(__('You have an unfinished restoration operation, begun %s ago.', 'ahoibackups'), $time_ago).'</p>';
		$html .= '<form method="post" action="'.esc_url(AhoiBackups_Options::admin_page_url()).'?page=ahoibackups">';
		$html .= wp_nonce_field('ahoibackups-credentialtest-nonce', 'nonce');
		$html .= '<input id="ahoi_restore_continue_action" type="hidden" name="action" value="ahoi_restore_continue">';
		$html .= '<input type="hidden" name="ahoibackups_ajax_restore" value="continue_ajax_restore">';
		$html .= '<input type="hidden" name="job_id" value="'.esc_attr($restore_jobdata['jobid']).'">';
		$html .= '<p><button id="ahoi_restore_resume" type="submit" class="button button-primary">'.__('Continue restoration', 'ahoibackups').'</button> ';
		$html .= '<button id="ahoi_restore_abort" class="button">'.__('Dismiss', 'ahoibackups').'</button></p>';
		$html .= '</form></div></div>';

		if ($return_instead_of_echo) return $html;

		add_filter('wp_kses_allowed_html', array($this, 'kses_allow_input_tags_on_unfinished_restoration_dialog'));
		echo wp_kses_post($html);
		remove_filter('wp_kses_allowed_html', array($this, 'kses_allow_input_tags_on_unfinished_restoration_dialog'));
	}
	
	/**
	 * Output directly a link allowing download of the most recently modified log file
	 */
	private function most_recently_modified_log_link() {

		global $ahoibackups;
		list($mod_time, $log_file, $nonce) = $ahoibackups->last_modified_log();// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Unused parameter is present because the method returns an array.
		
		?>
			<a href="?page=ahoibackups&amp;action=downloadlatestmodlog&amp;wpnonce=<?php echo esc_attr(wp_create_nonce('ahoibackups_download')); ?>" class="ahoi-log-link<?php if (!$mod_time) echo ' hidden'; ?>" onclick="event.preventDefault(); ahoi_popuplog('');"><?php esc_html_e('Download most recently modified log file', 'ahoibackups');?></a>
		<?php
	}
		
	/**
	 * Renders take backup content
	 */
	public function take_backup_content() {
		global $ahoibackups;
		$ahoi_dir = $ahoibackups->backups_dir_location();
		$backup_disabled = AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir) ? '' : 'disabled="disabled"';
		// wp_date() is WP 5.3+, but performs translation into the site locale
		$current_time = function_exists('wp_date') ? wp_date('D, F j, Y H:i') : get_date_from_gmt(gmdate('Y-m-d H:i:s'), 'D, F j, Y H:i');
		$this->include_template('wp-admin/settings/take-backup.php', false, array(
			'backup_disabled' => $backup_disabled,
			'current_time' => $current_time,
			'active_jobs' => $this->print_active_jobs(),
		));
	}

	/**
	 * Get site information data for advanced tools
	 *
	 * @return array Site information data
	 */
	public function get_site_info_data() {
		global $ahoibackups, $wpdb;
		
		$site_info_data = array();
		
		// Server information
		if (function_exists('php_uname')) {
			// It appears (Mar 2015) that some mod_security distributions block the output of the string el6.x86_64 in PHP output, on the silly assumption that only hackers are interested in knowing what environment PHP is running on.
			$uname_info = @php_uname('s').' '.@php_uname('n').' ';// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.

			$release_name = @php_uname('r');// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
			if (preg_match('/^(.*)\.(x86_64|[3456]86)$/', $release_name, $matches)) {
				$release_name = $matches[1].' ';
			} else {
				$release_name = '';
			}

			// In case someone does something similar with just the processor type string
			$mtype = @php_uname('m');// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
			if ('x86_64' == $mtype) {
				$mtype = '64-bit';
			} elseif (preg_match('/^i([3456]86)$/', $mtype, $matches)) {
				$mtype = $matches[1];
			}

			$uname_info .= $release_name.$mtype.' '.@php_uname('v');// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
		} else {
			$uname_info = PHP_OS;
		}
		
		$web_server = AhoiBackups_Manipulation_Functions::fetch_superglobal('server', 'SERVER_SOFTWARE', '');
		$site_info_data['web_server'] = array(
			'label' => __('Web server:', 'ahoibackups'),
			'value' => htmlspecialchars($web_server).' ('.htmlspecialchars($uname_info).')'
		);

		// WordPress paths
		$site_info_data['abspath'] = array(
			'label' => 'ABSPATH:',
			'value' => htmlspecialchars(ABSPATH)
		);
		$site_info_data['wp_content_dir'] = array(
			'label' => 'WP_CONTENT_DIR:',
			'value' => htmlspecialchars(WP_CONTENT_DIR)
		);
		$site_info_data['wp_plugin_dir'] = array(
			'label' => 'WP_PLUGIN_DIR:',
			'value' => htmlspecialchars(WP_PLUGIN_DIR)
		);
		$site_info_data['table_prefix'] = array(
			'label' => __('Table prefix:', 'ahoibackups'),
			'value' => htmlspecialchars($ahoibackups->get_table_prefix())
		);
		
		// Disk space
		$site_info_data['disk_space'] = array(
			'label' => __('Web-server disk space in use by Ahoi Backups', 'ahoibackups').':',
			'value' => '<span class="ahoi_diskspaceused">'.AhoiBackups_Filesystem_Functions::get_disk_space_used('ahoi').'</span> <a class="ahoi_diskspaceused_update" href="'.esc_url(AhoiBackups::get_current_clean_url()).'">'.__('refresh', 'ahoibackups').'</a>',
			'is_html' => true
		);

		// Memory usage
		$peak_memory_usage = memory_get_peak_usage(true)/1048576;
		$memory_usage = memory_get_usage(true)/1048576;
		$site_info_data['peak_memory'] = array(
			'label' => __('Peak memory usage', 'ahoibackups').':',
			'value' => $peak_memory_usage.' MB'
		);
		$site_info_data['current_memory'] = array(
			'label' => __('Current memory usage', 'ahoibackups').':',
			'value' => $memory_usage.' MB'
		);
		$site_info_data['memory_limit'] = array(
			'label' => __('Memory limit', 'ahoibackups').':',
			'value' => htmlspecialchars(ini_get('memory_limit'))
		);
		
		// PHP version
		$site_info_data['php_version'] = array(
			/* translators: %s: String 'PHP' */
			'label' => sprintf(__('%s version:', 'ahoibackups'), 'PHP'),
			'value' => htmlspecialchars(phpversion()).' - <a href="admin-ajax.php?page=ahoibackups&amp;action=ahoi_ajax&amp;subaction=phpinfo&amp;nonce='.wp_create_nonce('ahoibackups-credentialtest-nonce').'" id="ahoibackups-phpinfo">'.__('show PHP information (phpinfo)', 'ahoibackups').'</a>',
			'is_html' => true
		);
		
		// Database version
		$db_version = $wpdb->get_var('SELECT VERSION()');
		// WPDB::db_version() uses mysqli_get_server_info() ; see: https://github.com/joomla/joomla-cms/issues/9062
		if ('' == $db_version) $db_version = $wpdb->db_version();
		
		$site_info_data['mysql_version'] = array(
			/* translators: %s: String 'MySQL' */
			'label' => sprintf(__('%s version:', 'ahoibackups'), 'MySQL'),
			'value' => htmlspecialchars($db_version)
		);
		
		// Database packet size
		$mysql_max_packet_size = round($ahoibackups->max_packet_size(false, false)/1048576, 1);
		$site_info_data['mysql_max_packet'] = array(
			'label' => __('Database maximum packet size:', 'ahoibackups'),
			'value' => $mysql_max_packet_size.' MB'
		);
		
		// SQL mode
		$sql_mode = $wpdb->get_var('SELECT @@GLOBAL.sql_mode');
		$sql_mode = !empty($sql_mode) ? htmlspecialchars($sql_mode) : '-';
		$site_info_data['sql_mode'] = array(
			'label' => __('Current SQL mode:', 'ahoibackups'),
			'value' => $sql_mode
		);
		
		// Curl version
		if (function_exists('curl_version') && function_exists('curl_exec')) {
			$cv = curl_version();
			$cvs = $cv['version'].' / SSL: '.$cv['ssl_version'].' / libz: '.$cv['libz_version'];
		} else {
			$cvs = __('Not installed', 'ahoibackups').' ('.__('required for some remote storage providers', 'ahoibackups').')';
		}
		$site_info_data['curl_version'] = array(
			/* translators: %s: String 'Curl' */
			'label' => sprintf(__('%s version:', 'ahoibackups'), 'Curl'),
			'value' => htmlspecialchars($cvs)
		);
		
		// OpenSSL version
		$site_info_data['openssl_version'] = array(
			/* translators: %s: String 'OpenSSL' */
			'label' => sprintf(__('%s version:', 'ahoibackups'), 'OpenSSL'),
			'value' => defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : '-'
		);
		
		// ZipArchive
		if (version_compare(PHP_VERSION, '5.2.0', '>=') && extension_loaded('zip')) {
			$ziparchive_exists = __('Yes', 'ahoibackups');
		} else {
			// First do class_exists, because method_exists still sometimes segfaults due to a rare PHP bug
			$ziparchive_exists = (class_exists('ZipArchive') && method_exists('ZipArchive', 'addFile')) ? __('Yes', 'ahoibackups') : __('No', 'ahoibackups');
		}
		$site_info_data['ziparchive'] = array(
			'label' => 'ZipArchive::addFile:',
			'value' => $ziparchive_exists
		);
		
		// Zip executable
		$binzip = $ahoibackups->find_working_bin_zip(false, false);
		$site_info_data['zip_executable'] = array(
			'label' => __('zip executable found:', 'ahoibackups'),
			'value' => ((is_string($binzip)) ? __('Yes').': '.$binzip : __('No')) // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The string exists within the WordPress core.
		);
		
		// Free disk space
		$hosting_bytes_free = $ahoibackups->get_hosting_disk_quota_free();
		if (is_array($hosting_bytes_free)) {
			$perc = round(100*$hosting_bytes_free[1]/(max($hosting_bytes_free[2], 1)), 1);
			$site_info_data['free_disk_space'] = array(
				'label' => __('Free disk space in account:', 'ahoibackups'),
				/* translators: 1: String 'Free disk space MB', 2: Free disk space in percentage */
				'value' => sprintf(__('%1$s (%2$s used)', 'ahoibackups'), round($hosting_bytes_free[3]/1048576, 1)." MB", "$perc %")
			);
		}
		
		// Apache modules
		if (function_exists('apache_get_modules')) {
			$apache_info = '';
			$apache_modules = apache_get_modules();
			if (is_array($apache_modules)) {
				sort($apache_modules, SORT_STRING);
				foreach ($apache_modules as $mod) {
					if (0 === strpos($mod, 'mod_')) {
						$apache_info .= ', '.substr($mod, 4);
					} else {
						$apache_info .= ', '.$mod;
					}
				}
			}
			$apache_info = substr($apache_info, 2);
			$site_info_data['apache_modules'] = array(
				'label' => __('Apache modules', 'ahoibackups').':',
				'value' => $apache_info
			);
		}
		
		// Raw backup history and rescan
		$site_info_data['raw_backup'] = array(
			'label' => __('Backup history:', 'ahoibackups'),
			'value' => '<a href="admin-ajax.php?page=ahoibackups&amp;action=ahoi_ajax&amp;subaction=backuphistoryraw&amp;nonce='.wp_create_nonce('ahoibackups-credentialtest-nonce').'" id="ahoibackups-rawbackuphistory">'.__('Show raw backup and file list', 'ahoibackups').'</a>',
			'is_html' => true
		);

		return $site_info_data;
	}

	/**
	 * Paint the notice with the form for deleting old directories
	 */
	public function print_delete_old_dirs_form() {
		?>
		<div id="ahoi_delete_old_dirs_pagediv" class="notice notice-info delete-old-directories">
			<p><?php echo esc_html(__('Your WordPress install has old folders from its state before you restored a backup (technical information: these are suffixed with -old).', 'ahoibackups').' '.__('You should press this button to delete them as soon as you have verified that the restoration worked.', 'ahoibackups')); ?></p>
			<form method="post" action="<?php echo esc_url(AhoiBackups_Options::admin_page_url().'?page=ahoibackups'); ?>">
				<?php wp_nonce_field('ahoibackups-credentialtest-nonce', 'ahoi_delete_old_dirs_nonce'); ?>
				<input type="hidden" name="action" value="ahoi_delete_old_dirs">
				<p><input type="submit" class="button button-primary" value="<?php echo esc_attr(__('Delete old folders', 'ahoibackups')); ?>"></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Return cron status information about a specified in-progress job
	 *
	 * @param Boolean|String $job_id - the job to get information about; or, if not specified, all jobs
	 *
	 * @return Array|Boolean - the requested information, or false if it was not found. Format differs depending on whether info on all jobs, or a single job, was requested.
	 */
	public function get_cron($job_id = false) {
	
		$cron = get_option('cron');
		if (!is_array($cron)) $cron = array();
		if (false === $job_id) return $cron;

		foreach ($cron as $time => $job) {
			if (!isset($job['updraft_backup_resume'])) continue;
			foreach ($job['updraft_backup_resume'] as $info) {
				if (isset($info['args'][1]) && $job_id == $info['args'][1]) {
					global $ahoibackups;
					$jobdata = $ahoibackups->jobdata_getarray($job_id);
					return is_array($jobdata) ? array($time, $jobdata) : false;
				}
			}
		}
	}

	/**
	 * Gets HTML describing the active jobs
	 *
	 * @param  Boolean $this_job_only A value for $this_job_only also causes something non-empty to always be returned (to allow detection of the job having started on the front-end)
	 *
	 * @return String - the HTML
	 */
	private function print_active_jobs($this_job_only = false) {
		$cron = $this->get_cron();
		$ret = '';

		foreach ($cron as $time => $job) {
			if (!isset($job['updraft_backup_resume'])) continue;
			foreach ($job['updraft_backup_resume'] as $info) {
				if (isset($info['args'][1])) {
					$job_id = $info['args'][1];
					if (false === $this_job_only || $job_id == $this_job_only) {
						$ret .= $this->print_active_job($job_id, false, $time, $info['args'][0]);
					}
				}
			}
		}
		// A value for $this_job_only implies that output is required
		if (false !== $this_job_only && !$ret) {
			$ret = $this->print_active_job($this_job_only);
			if ('' == $ret) {
				global $ahoibackups;
				$log_file = $ahoibackups->get_logfile_name($this_job_only);
				// if the file exists, the backup was booted. Check if the information about completion is found in the log, or if it was modified at least 2 minutes ago.
				if (file_exists($log_file) && ($ahoibackups->found_backup_complete_in_logfile($this_job_only) || (time() - filemtime($log_file)) > 120)) {
					// The presence of the exact ID matters to the front-end - indicates that the backup job has at least begun
					$ret = '<div class="active-jobs ahoi_finished" id="ahoi-jobid-'.$this_job_only.'"><em>'.__('The backup has finished running', 'ahoibackups').'</em> - <a class="ahoi-log-link" data-jobid="'.$this_job_only.'">'.__('View Log', 'ahoibackups').'</a></div>';
				}
			}
		}

		return $ret;
	}

	/**
	 * Print the HTML for a particular job
	 *
	 * @param String		  $job_id		   - the job identifier/nonce
	 * @param Boolean		  $is_oneshot	   - whether this backup should be 'one shot', i.e. no resumptions
	 * @param Boolean|Integer $time
	 * @param Integer		  $next_resumption
	 *
	 * @return String
	 */
	private function print_active_job($job_id, $is_oneshot = false, $time = false, $next_resumption = false) {

		$ret = '';
		
		global $ahoibackups;
		$jobdata = $ahoibackups->jobdata_getarray($job_id);

		if (false == apply_filters('ahoibackups_print_active_job_continue', true, $is_oneshot, $next_resumption, $jobdata)) return '';

		if (!isset($jobdata['backup_time'])) return '';

		$backupable_entities = $ahoibackups->get_backupable_file_entities(true, true);

		$began_at = isset($jobdata['backup_time']) ? get_date_from_gmt(gmdate('Y-m-d H:i:s', (int) $jobdata['backup_time']), 'D, F j, Y H:i') : '?';

		$backup_label = !empty($jobdata['label']) ? $jobdata['label'] : '';

		$jobstatus = empty($jobdata['jobstatus']) ? 'unknown' : $jobdata['jobstatus'];
		$stage = 0;
		switch ($jobstatus) {
			// Stage 0
			case 'begun':
			$curstage = __('Backup begun', 'ahoibackups');
				break;
			// Stage 1
			case 'filescreating':
			$stage = 1;
			$curstage = __('Creating file backup zips', 'ahoibackups');
			if (!empty($jobdata['filecreating_substatus']) && isset($backupable_entities[$jobdata['filecreating_substatus']['e']]['description'])) {
			
				$sdescrip = preg_replace('/ \(.*\)$/', '', $backupable_entities[$jobdata['filecreating_substatus']['e']]['description']);
				if (strlen($sdescrip) > 20 && isset($jobdata['filecreating_substatus']['e']) && is_array($jobdata['filecreating_substatus']['e']) && isset($backupable_entities[$jobdata['filecreating_substatus']['e']]['shortdescription'])) $sdescrip = $backupable_entities[$jobdata['filecreating_substatus']['e']]['shortdescription'];
				$curstage .= ' ('.$sdescrip.')';
				if (isset($jobdata['filecreating_substatus']['i']) && isset($jobdata['filecreating_substatus']['t'])) {
					$stage = min(2, 1 + ($jobdata['filecreating_substatus']['i']/max($jobdata['filecreating_substatus']['t'], 1)));
				}
			}
				break;
			case 'filescreated':
			$stage = 2;
			$curstage = __('Created file backup zips', 'ahoibackups');
				break;
			// Stage 4
			case 'partialclouduploading':
			case 'clouduploading':
				$stage = 'clouduploading' == $jobstatus ? 4 : 2;
				$curstage = __('Uploading files to remote storage', 'ahoibackups');
				if (isset($jobdata['uploading_substatus']['t']) && isset($jobdata['uploading_substatus']['i'])) {
					$t = max((int) $jobdata['uploading_substatus']['t'], 1);
					$i = min($jobdata['uploading_substatus']['i']/$t, 1);
					$p = min($jobdata['uploading_substatus']['p'], 1);
					$pd = $i + $p/$t;
					$stage = 'clouduploading' == $jobstatus ? $stage + $pd : $stage;
					/* translators: 1: File number, 2: Total files */
					$curstage .= ' ('.floor(100*$pd).'%, '.sprintf(__('file %1$d of %2$d', 'ahoibackups'), (int) $jobdata['uploading_substatus']['i']+1, $t).')';
				}
				break;
			case 'pruning':
			$stage = 5;
			$curstage = __('Pruning old backup sets', 'ahoibackups');
				break;
			case 'resumingforerrors':
			$stage = -1;
			$curstage = __('Waiting until scheduled time to retry because of errors', 'ahoibackups');
				break;
			// Stage 6
			case 'finished':
			$stage = 6;
			$curstage = __('Backup finished', 'ahoibackups');
				break;
			default:
			// Database creation occupies the space from 2 to 4
			if ('dbcreated' == substr($jobstatus, 0, 9)) {
				$jobstatus = 'dbcreated';
				$whichdb = substr($jobstatus, 9);
				if (!is_numeric($whichdb)) $whichdb = 0;
				$howmanydbs = max((empty($jobdata['backup_database']) || !is_array($jobdata['backup_database'])) ? 1 : count($jobdata['backup_database']), 1);
				$perdbspace = 2/$howmanydbs;

				$stage = min(4, 2 + ($whichdb+2)*$perdbspace);

				$curstage = __('Created database backup', 'ahoibackups');

			} elseif ('dbcreating' == substr($jobstatus, 0, 10)) {
				$whichdb = substr($jobstatus, 10);
				if (!is_numeric($whichdb)) $whichdb = 0;
				$howmanydbs = (empty($jobdata['backup_database']) || !is_array($jobdata['backup_database'])) ? 1 : count($jobdata['backup_database']);
				$perdbspace = 2/$howmanydbs;
				$jobstatus = 'dbcreating';

				$stage = min(4, 2 + $whichdb*$perdbspace);

				$curstage = __('Creating database backup', 'ahoibackups');
				if (!empty($jobdata['dbcreating_substatus']['t'])) {
					/* translators: %s: Table name */
					$curstage .= ' ('.sprintf(__('table: %s', 'ahoibackups'), $jobdata['dbcreating_substatus']['t']).')';
					if (!empty($jobdata['dbcreating_substatus']['i']) && !empty($jobdata['dbcreating_substatus']['a'])) {
						$substage = max(0.001, ($jobdata['dbcreating_substatus']['i'] / max($jobdata['dbcreating_substatus']['a'], 1)));
						$stage += $substage * $perdbspace * 0.5;
					}
				}
			} else {
				$curstage = __('Unknown', 'ahoibackups');
			}
		}

		$runs_started = empty($jobdata['runs_started']) ? array() : $jobdata['runs_started'];
		$time_passed = empty($jobdata['run_times']) ? array() : $jobdata['run_times'];
		$last_checkin_ago = -1;
		if (is_array($time_passed)) {
			foreach ($time_passed as $run => $passed) {
				if (isset($runs_started[$run])) {
					$time_ago = microtime(true) - ($runs_started[$run] + $time_passed[$run]);
					if ($time_ago < $last_checkin_ago || -1 == $last_checkin_ago) $last_checkin_ago = $time_ago;
				}
			}
		}

		$next_res_after = (int) $time-time();
		if ($is_oneshot) {
			$next_res_txt = '';
		} else {
			/* translators: %d: Resumption count */
			$next_res_txt = sprintf(__('next resumption: %d', 'ahoibackups'), $next_resumption).
							/* translators: %s: Seconds until resumption */
							($next_resumption ? ' '.sprintf(__('(after %ss)', 'ahoibackups'), $next_res_after) : '').' ';
		}

		/* translators: %s: Last activity */
		$last_activity_txt = ($last_checkin_ago >= 0) ? sprintf(__('last activity: %ss ago', 'ahoibackups'), floor($last_checkin_ago)).' ' : '';

		if (($last_checkin_ago < 50 && $next_res_after>30) || $is_oneshot) {
			$show_inline_info = $last_activity_txt;
			$title_info = $next_res_txt;
		} else {
			$show_inline_info = $next_res_txt;
			$title_info = $last_activity_txt;
		}
		
		$ret .= '<div class="ahoi_row">';
		
		$ret .= '<div class="ahoi_col"><div class="ahoi_jobtimings next-resumption';

		if (!empty($jobdata['is_autobackup'])) $ret .= ' isautobackup';

		/* translators: %s: Job ID */
		$ret .= '" data-jobid="'.$job_id.'" data-lastactivity="'.(int) $last_checkin_ago.'" data-nextresumption="'.$next_resumption.'" data-nextresumptionafter="'.$next_res_after.'" title="'.esc_attr(sprintf(__('Job ID: %s', 'ahoibackups'), $job_id).' '.$title_info).'">'.(!empty($backup_label) ? esc_html($backup_label) : $began_at).
		'</div></div>';

		$ret .= '<div class="ahoi_col ahoi_progress_container">';
			// Existence of the 'ahoi-jobid-(id)' id is checked for in other places, so do not modify this
			$ret .= '<div class="job-id" id="ahoi-jobid-'.$job_id.'">';

			$ret .= apply_filters('ahoi_printjob_beforewarnings', '', $jobdata, $job_id);
	
			if (!empty($jobdata['warnings']) && is_array($jobdata['warnings'])) {
				$ret .= '<ul class="disc">';
				foreach ($jobdata['warnings'] as $warning) {
					/* translators: %s: Warning message */
					$ret .= '<li>'.sprintf(__('Warning: %s', 'ahoibackups'), make_clickable(htmlspecialchars($warning))).'</li>';
				}
				$ret .= '</ul>';
			}
	
			$ret .= '<div class="curstage">';
			// $ret .= '<span class="curstage-info">'.htmlspecialchars($curstage).'</span>';
			$ret .= htmlspecialchars($curstage);
			$ret .= '<div class="ahoi_percentage" data-info="'.esc_attr($curstage).'" data-progress="'.(($stage>0) ? (ceil((100/6)*$stage)) : '0').'" style="width:'.(($stage>0) ? (ceil((100/6)*$stage)) : '0').'%"></div>';
			$ret .= '</div></div>';
	
			$ret .= '<div class="ahoi_last_activity">';
			
			$ret .= $show_inline_info;
			if (!empty($show_inline_info)) $ret .= ' - ';

			$file_nonce = empty($jobdata['file_nonce']) ? $job_id : $jobdata['file_nonce'];
			
			$ret .= '<a data-fileid="'.$file_nonce.'" data-jobid="'.$job_id.'" href="'.AhoiBackups_Options::admin_page_url().'?page=ahoibackups&action=downloadlog&ahoibackups_backup_nonce='.$file_nonce.'" class="ahoi-log-link">'.__('show log', 'ahoibackups').'</a>';
				if (!$is_oneshot) $ret .=' - <a href="#" data-jobid="'.$job_id.'" title="'.esc_attr(__('Note: the progress bar below is based on stages, NOT time.', 'ahoibackups').' '.__('Do not stop the backup simply because it seems to have remained in the same place for a while - that is normal.', 'ahoibackups')).'" class="ahoi_jobinfo_delete">'.__('stop', 'ahoibackups').'</a>';
			$ret .= '</div>';
		
		$ret .= '</div></div>';

		return $ret;

	}

	private function delete_old_dirs_go($show_return = true) {
		echo $show_return ? '<h1>Ahoi Backups - '.esc_html__('Remove old folders', 'ahoibackups').'</h1>' : '<h2>'.esc_html__('Remove old directories', 'ahoibackups').'</h2>';

		if ($this->delete_old_dirs()) {
			echo '<p>'.esc_html__('Old folders successfully removed.', 'ahoibackups').'</p><br>';
		} else {
			echo '<p>'.esc_html__('Old folder removal failed for some reason.', 'ahoibackups').' '.esc_html__('You may want to do this manually.', 'ahoibackups').'</p><br>';
		}
		if ($show_return) echo '<b>'.esc_html__('Actions', 'ahoibackups').':</b> <a href="'.esc_url(AhoiBackups_Options::admin_page_url()).'?page=ahoibackups">'.esc_html__('Return to Ahoi Backups configuration', 'ahoibackups').'</a>';
	}

	/**
	 * Deletes the -old directories and wp-config-pre-ahoi-restore-backup.php that are created when a backup is restored.
	 *
	 * @return Boolean. Can also exit (something we ought to probably review)
	 */
	private function delete_old_dirs() {
		global $wp_filesystem, $ahoibackups;
		$credentials = request_filesystem_credentials(wp_nonce_url(AhoiBackups_Options::admin_page_url()."?page=ahoibackups&action=ahoi_delete_old_dirs", 'ahoibackups-credentialtest-nonce', 'ahoi_delete_old_dirs_nonce'));
		$wpfs = WP_Filesystem($credentials);
		if (!empty($wp_filesystem->errors) && $wp_filesystem->errors->get_error_code()) {
			foreach ($wp_filesystem->errors->get_error_messages() as $message) show_message($message);
			exit;
		}
		if (!$wpfs) exit;
		
		// From WP_CONTENT_DIR - which contains 'themes'
		$ret = $this->delete_old_dirs_dir($wp_filesystem->wp_content_dir());

		$ahoi_dir = $ahoibackups->backups_dir_location();
		if ($ahoi_dir) {
			$ret4 = $ahoi_dir ? $this->delete_old_dirs_dir($ahoi_dir, false) : true;
		} else {
			$ret4 = true;
		}

		$plugs = untrailingslashit($wp_filesystem->wp_plugins_dir());
		if ($wp_filesystem->is_dir($plugs.'-old')) {
			echo "<strong>".esc_html__('Delete', 'ahoibackups').": </strong>plugins-old: ";
			if (!$wp_filesystem->delete($plugs.'-old', true)) {
				$ret3 = false;
				echo "<strong>".esc_html__('Failed', 'ahoibackups')."</strong><br>";
				echo esc_html($ahoibackups->log_permission_failure_message($wp_filesystem->wp_content_dir(), 'Delete '.$plugs.'-old'));
			} else {
				$ret3 = true;
				echo "<strong>".esc_html__('OK', 'ahoibackups')."</strong><br>";
			}
		} else {
			$ret3 = true;
		}

		$ret2 = true;
		if ($wp_filesystem->is_file(ABSPATH.'wp-config-pre-ahoi-restore-backup.php')) {
			echo "<strong>".esc_html__('Delete', 'ahoibackups').": </strong>wp-config-pre-ahoi-restore-backup.php: ";

			if ($wp_filesystem->delete(ABSPATH.'wp-config-pre-ahoi-restore-backup.php')) {
				echo "<strong>".esc_html__('OK', 'ahoibackups')."</strong><br>";
			} else {
				$ret2 = false;
				echo "<strong>".esc_html__('Failed', 'ahoibackups')."</strong><br>";
			}
		}


		return $ret && $ret2 && $ret3 && $ret4;
	}

	private function delete_old_dirs_dir($dir, $wpfs = true) {

		$dir = trailingslashit($dir);

		global $wp_filesystem, $ahoibackups;

		if ($wpfs) {
			$list = $wp_filesystem->dirlist($dir);
		} else {
			$list = scandir($dir);
		}
		if (!is_array($list)) return false;

		$ret = true;
		foreach ($list as $item) {
			$name = (is_array($item)) ? $item['name'] : $item;
			if ("-old" == substr($name, -4, 4)) {
				// recursively delete
				print "<strong>".esc_html__('Delete', 'ahoibackups').": </strong>".esc_html(basename($dir).'/'.$name).": ";

				if ($wpfs) {
					if (!$wp_filesystem->delete($dir.$name, true)) {
						$ret = false;
						echo "<strong>".esc_html__('Failed', 'ahoibackups')."</strong><br>";
						echo wp_kses_post($ahoibackups->log_permission_failure_message($dir, 'Delete '.$dir.$name));
					} else {
						echo "<strong>".esc_html__('OK', 'ahoibackups')."</strong><br>";
					}
				} else {
					if (AhoiBackups_Filesystem_Functions::remove_local_directory($dir.$name)) {
						echo "<strong>".esc_html__('OK', 'ahoibackups')."</strong><br>";
					} else {
						$ret = false;
						echo "<strong>".esc_html__('Failed', 'ahoibackups')."</strong><br>";
						echo wp_kses_post($ahoibackups->log_permission_failure_message($dir, 'Delete '.$dir.$name));
					}
				}
			}
		}
		return $ret;
	}

	/**
	 * The aim is to get a directory that is writable by the webserver, because that's the only way we can create zip files
	 *
	 * @return Boolean|WP_Error true if successful, otherwise false or a WP_Error
	 */
	private function create_backup_dir() {

		global $wp_filesystem, $ahoibackups;

		if (false === ($credentials = request_filesystem_credentials(AhoiBackups_Options::admin_page().'?page=ahoibackups&action=ahoi_create_backup_dir&nonce='.wp_create_nonce('create_backup_dir')))) {
			return false;
		}

		if (!WP_Filesystem($credentials)) {
			// our credentials were no good, ask the user for them again
			request_filesystem_credentials(AhoiBackups_Options::admin_page().'?page=ahoibackups&action=ahoi_create_backup_dir&nonce='.wp_create_nonce('create_backup_dir'), '', true);
			return false;
		}

		$ahoi_dir = $ahoibackups->backups_dir_location();

		$default_backup_dir = $wp_filesystem->find_folder(dirname($ahoi_dir)).basename($ahoi_dir);

		$ahoi_dir = ($ahoi_dir) ? $wp_filesystem->find_folder(dirname($ahoi_dir)).basename($ahoi_dir) : $default_backup_dir;

		if (!$wp_filesystem->is_dir($default_backup_dir) && !$wp_filesystem->mkdir($default_backup_dir, 0775)) {
			$wperr = new WP_Error;
			if ($wp_filesystem->errors->get_error_code()) {
				foreach ($wp_filesystem->errors->get_error_messages() as $message) {
					$wperr->add('mkdir_error', $message);
				}
				return $wperr;
			} else {
				return new WP_Error('mkdir_error', __('The request to the filesystem to create the directory failed.', 'ahoibackups'));
			}
		}

		if ($wp_filesystem->is_dir($default_backup_dir)) {

			if (AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir)) return true;

			@$wp_filesystem->chmod($default_backup_dir, 0775);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the method.
			if (AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir)) return true;

			@$wp_filesystem->chmod($default_backup_dir, 0777);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the method.

			if (AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir)) {
				echo '<p>'.esc_html__('The folder was created, but we had to change its file permissions to 777 (world-writable) to be able to write to it.', 'ahoibackups').' '.esc_html__('You should check with your hosting provider that this will not cause any problems', 'ahoibackups').'</p>';
				return true;
			} else {
				@$wp_filesystem->chmod($default_backup_dir, 0775);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the method.
				$show_dir = (0 === strpos($default_backup_dir, ABSPATH)) ? substr($default_backup_dir, strlen(ABSPATH)) : $default_backup_dir;
				return new WP_Error('writable_error', __('The folder exists, but your webserver does not have permission to write to it.', 'ahoibackups').' '.__('You will need to consult with your web hosting provider to find out how to set permissions for a WordPress plugin to write to the directory.', 'ahoibackups').' ('.$show_dir.')');
			}
		}

		return true;
	}

	/**
	 * scans the content dir to see if any -old dirs are present
	 *
	 * @param  Boolean $print_as_comment Echo information in an HTML comment
	 * @return Boolean
	 */
	private function scan_old_dirs($print_as_comment = false) {
		global $ahoibackups;
		$dirs = scandir(untrailingslashit(WP_CONTENT_DIR));
		if (!is_array($dirs)) $dirs = array();
		foreach ($dirs as $dir) {
			if (preg_match('/-old$/', $dir)) {
				if ($print_as_comment) echo '<!--'.esc_html($dir).'-->';
				return true;
			}
		}
		$backups_dir_location = $ahoibackups->backups_dir_location();
		$dirs = @scandir($backups_dir_location);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
		if (!is_array($dirs)) $dirs = array();
		foreach ($dirs as $dir) {
			if (preg_match('/-old$/', $dir)) {
				if ($print_as_comment) echo '<!--'.esc_html($dir).'-->';
				return true;
			}
		}
		// No need to scan ABSPATH - we don't backup there
		if (is_dir(untrailingslashit(WP_PLUGIN_DIR).'-old')) {
			if ($print_as_comment) echo '<!--'.esc_html(untrailingslashit(WP_PLUGIN_DIR).'-old').'-->';
			return true;
		}

		if (is_file(ABSPATH.'wp-config-pre-ahoi-restore-backup.php')) {
			if ($print_as_comment) echo '<!--'.esc_html(ABSPATH.'wp-config-pre-ahoi-restore-backup.php').'-->';
			return true;
		}

		return false;
	}
	
	/**
	 * Get HTML suitable for the admin area for the status of the last backup
	 *
	 * @return String
	 */
	public function last_backup_html() {

		global $ahoibackups;

		$ahoi_last_backup = AhoiBackups_Options::get_ahoi_option('updraft_last_backup');

		if ($ahoi_last_backup) {

			// Convert to GMT, then to blog time
			$backup_time = (int) $ahoi_last_backup['backup_time'];

			$print_time = get_date_from_gmt(gmdate('Y-m-d H:i:s', $backup_time), 'D, F j, Y H:i');

			$last_backup_text = '<span class="'.($ahoi_last_backup['success'] ? 'ahoi-success' : 'ahoi-failure').'">'.$print_time.'</span>';

			$last_backup_text .= '<br>';

			// Show errors + warnings
			if (is_array($ahoi_last_backup['errors'])) {
				foreach ($ahoi_last_backup['errors'] as $err) {
					$level = (is_array($err)) ? $err['level'] : 'error';
					$message = (is_array($err)) ? $err['message'] : $err;
					$last_backup_text .= ('warning' == $level) ? '<span class="ahoi-warning">' : '<span class="ahoi-failure">';
					if ('warning' == $level) {
						/* translators: %s: Warning message. */
						$message = sprintf(__("Warning: %s", 'ahoibackups'), make_clickable(htmlspecialchars($message)));
					} else {
						$message = htmlspecialchars($message);
					}
					$last_backup_text .= $message;
					$last_backup_text .= '</span><br>';
				}
			}

			// Link log
			if (!empty($ahoi_last_backup['backup_nonce'])) {
				$ahoi_dir = $ahoibackups->backups_dir_location();

				$potential_log_file = $ahoi_dir."/log.".$ahoi_last_backup['backup_nonce'].".txt";
				if (is_readable($potential_log_file)) $last_backup_text .= "<a href=\"?page=ahoibackups&action=downloadlog&ahoibackups_backup_nonce=".$ahoi_last_backup['backup_nonce']."\" class=\"ahoi-log-link\" onclick=\"event.preventDefault(); ahoi_popuplog('".$ahoi_last_backup['backup_nonce']."');\">".__('Download log file', 'ahoibackups')."</a>";
			}

		} else {
			$last_backup_text = __('No backup has been completed', 'ahoibackups');
		}

		return $last_backup_text;

	}

	/**
	 * Get a list of backup intervals
	 *
	 * @param String $what_for - 'files' or 'db'
	 *
	 * @return Array - keys are used as identifiers in the UI drop-down; values are user-displayed text describing the interval
	 */
	public function get_intervals($what_for = 'db') {
		$intervals = wp_get_schedules();

		if ('db' != $what_for) unset($intervals['everyhour']);

		$intervals = array_intersect_key(ahoibackups_list_cron_schedules(), $intervals); // update schedule descriptions for the UI of the backup schedule drop-down and rearrange schedule order

		foreach ($intervals as $interval => $data) {
			$intervals[$interval] = $data['display'];
		}

		$intervals = array('manual' => _x('Manual', 'i.e. Non-automatic', 'ahoibackups')) + $intervals;

		return apply_filters('ahoibackups_backup_intervals', $intervals, $what_for);
	}
	
	public function really_writable_message($really_is_writable, $ahoi_dir) {
		if ($really_is_writable) {
			$dir_info = '<span class="ahoi-success">'.__('The backup directory is writable.', 'ahoibackups').'</span>';
		} else {
			$dir_info = '<span class="ahoi-failure">';
			if (!is_dir($ahoi_dir)) {
				$dir_info .= __('Backup directory specified does not exist.', 'ahoibackups');
			} else {
				$dir_info .= __('Backup directory specified exists, but is not writable.', 'ahoibackups');
			}
			$dir_info .= '<span class="ahoi-directory-not-writable-blurb"><span class="directory-permissions"><a class="ahoi_create_backup_dir" href="'.AhoiBackups_Options::admin_page_url().'?page=ahoibackups&action=ahoi_create_backup_dir&nonce='.wp_create_nonce('create_backup_dir').'">'.__('Follow this link to attempt to create the directory and set the permissions', 'ahoibackups').'</a></span>, '.__('or, to reset this option', 'ahoibackups').' <a href="'.esc_url(AhoiBackups::get_current_clean_url()).'" class="ahoi_backup_dir_reset">'.__('press here', 'ahoibackups').'</a>. '.__('If that is unsuccessful check the permissions on your server or change it to another directory that is writable by your web server process.', 'ahoibackups').'</span>';
		}
		return $dir_info;
	}

	/**
	 * Output the settings form
	 */
	public function settings_formcontents() {
		global $ahoibackups;

		$ahoi_dir = $ahoibackups->backups_dir_location();

		$split_every_mb = AhoiBackups_Options::get_ahoi_option('updraft_split_every', 400);
		if (!is_numeric($split_every_mb)) $split_every_mb = 400;

		$storage = AhoiBackups_Storage_Methods_Interface::get_storage_objects_and_ids(array('googledrive'));
		$selected_interval = AhoiBackups_Options::get_ahoi_option('updraft_interval', 'weekly');

		$this->include_template('wp-admin/settings/form-contents.php', false, array(
			'ahoi_dir' => $ahoi_dir,
			'really_is_writable' => AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir),
			'intervals' => $this->get_intervals('files'),
			'intervals_db' => $this->get_intervals('db'),
			'selected_interval' => $selected_interval,
			'selected_interval_db' => AhoiBackups_Options::get_ahoi_option('updraft_interval_database', $selected_interval),
			'retain' => max((int) AhoiBackups_Options::get_ahoi_option('updraft_retain', 2), 1),
			'retain_db' => max((int) AhoiBackups_Options::get_ahoi_option('updraft_retain_db', AhoiBackups_Options::get_ahoi_option('updraft_retain', 2)), 1),
			'googledrive' => $storage['googledrive']['object'],
			'googledrive_instances' => $storage['googledrive']['instance_settings'],
			'googledrive_enabled' => in_array('googledrive', $ahoibackups->get_canonical_service_list()),
			'email' => $ahoibackups->just_one_email(AhoiBackups_Options::get_ahoi_option('updraft_email')),
			'debug_mode' => AhoiBackups_Options::get_ahoi_option('updraft_debug_mode'),
			'delete_local' => AhoiBackups_Options::get_ahoi_option('updraft_delete_local', 1),
			'split_every_mb' => max($split_every_mb, AHOIBACKUPS_SPLIT_MIN),
		));

		$this->include_template('wp-admin/settings/exclude-modal.php', false);
	}
	
	/**
	 * Return or display the HTML for the files selector widget
	 *
	 * @param  String		  $prefix                 Prefix for the ID
	 * @param  Boolean		  $show_exclusion_options True or False for exclusion options
	 * @param  Boolean|String $include_more           $include_more can be (bool) or (string)"sometimes"
	 * @param  Boolean        $echo_instead_of_return Pass true to display instead of return.
	 *
	 * @return String
	 */
	public function files_selector_widgetry($prefix = '', $show_exclusion_options = true, $include_more = true, $echo_instead_of_return = false) {

		if (!$echo_instead_of_return) ob_start();
		global $ahoibackups;
		$backupable_entities = $ahoibackups->get_backupable_file_entities(true, true);

		if (!function_exists('get_mu_plugins')) include_once(ABSPATH.'wp-admin/includes/plugin.php');
		$mu_plugins = get_mu_plugins();

		// The true (default value if non-existent) here has the effect of forcing a default of on.
		$include_more_paths = AhoiBackups_Options::get_ahoi_option('updraft_include_more_path');
		foreach ($backupable_entities as $key => $info) {
			$included = (AhoiBackups_Options::get_ahoi_option("updraft_include_$key", apply_filters("ahoibackups_defaultoption_include_".$key, true))) ? 'checked="checked"' : "";
			if ('others' == $key || 'uploads' == $key) {

				$data_toggle_exclude_field = $show_exclusion_options ? 'data-toggle_exclude_field="'.$key.'"' : '';
			
				/* translators: %s: Server path. */
				echo '<label '.(('others' == $key) ? 'title="'.esc_attr(sprintf(__('Your wp-content directory server path: %s', 'ahoibackups'), WP_CONTENT_DIR)).'" ' : '').' for="'.esc_attr($prefix.'updraft_include_'.$key).'" class="ahoi_checkbox"><input class="ahoi_include_entity" id="'.esc_attr($prefix.'updraft_include_'.$key).'" '.wp_kses($data_toggle_exclude_field, array()).' type="checkbox" name="updraft_include_'.esc_attr($key).'" value="1" '.wp_kses($included, array()).'> '.
							esc_html(('others' == $key) ? __('Any other directories found inside wp-content', 'ahoibackups') : $info['description']).
						'</label>';
				
				if ($show_exclusion_options) {
					$include_exclude = AhoiBackups_Options::get_ahoi_option('updraft_include_'.$key.'_exclude', ('others' == $key) ? AHOI_DEFAULT_OTHERS_EXCLUDE : AHOI_DEFAULT_UPLOADS_EXCLUDE);

					$display = ($included) ? 'class="ahoi_exclude_container"' : 'class="hidden ahoi_exclude_container"';
					$exclude_container_class = $prefix.'updraft_include_'.$key.'_exclude_container';

					echo '<div id="'.esc_attr($exclude_container_class).'" '.wp_kses($display, array()).">";

					echo '<label class="ahoi-exclude-label" for="'.esc_attr($prefix.'updraft_include_'.$key.'_exclude').'">'.esc_html(__('Exclude these from', 'ahoibackups').' '.$info['description']).':</label> <span class="ahoi-fs-italic">'.esc_html__('(the asterisk character matches zero or more characters)', 'ahoibackups').'</span>';

					echo '<input type="hidden" id="'.esc_attr($prefix.'updraft_include_'.$key.'_exclude').'" name="'.esc_attr('updraft_include_'.$key.'_exclude').'" value="'.esc_attr($include_exclude).'" />';

					$backupable_file_entities = $ahoibackups->get_backupable_file_entities();
					
					if ('uploads' == $key) {
						$path = AhoiBackups_Manipulation_Functions::wp_normalize_path($backupable_file_entities['uploads']);
					} elseif ('others' == $key) {
						$path = AhoiBackups_Manipulation_Functions::wp_normalize_path($backupable_file_entities['others']);
					}
					// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped HTML.
					echo $this->include_template('wp-admin/settings/file-backup-exclude.php', true, array(
						'key' => $key,
						'include_exclude' => $include_exclude,
						'path' => $path,
						'show_exclusion_options' => $show_exclusion_options,
					));
					// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '</div>';
				}

			} else {

				if ('more' != $key || true === $include_more || ('sometimes' === $include_more && !empty($include_more_paths))) {
				
					$data_toggle_exclude_field = $show_exclusion_options ? 'data-toggle_exclude_field="'.$key.'"' : '';
					
					$force_disabled = '';
					if ('mu-plugins' == $key && !$mu_plugins) {
						$force_disabled = 'data-force_disabled="1"';
						$info['description'] .= ' ('.__('none present', 'ahoibackups').')';
					}
				
					echo '<label for="'.esc_attr($prefix.'updraft_include_'.$key).'" '.((isset($info['htmltitle'])) ? ' title="'.esc_attr($info['htmltitle']).'"' : '').' class="ahoi_checkbox"><input class="ahoi_include_entity" '.wp_kses($data_toggle_exclude_field, array()).' id="'.esc_attr($prefix.'updraft_include_'.$key).'" type="checkbox" name="'.esc_attr('updraft_include_'.$key).'" value="1" '.wp_kses($included.' '.$force_disabled, array()).'>'.esc_html($info['description']);

					echo '</label>';
					// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped HTML.
					echo apply_filters("ahoibackups_config_option_include_$key", '', $prefix);
					// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}

		if (!$echo_instead_of_return) return ob_get_clean();
	}

	public function optionfilter_split_every($value) {
		return max(absint($value), AHOIBACKUPS_SPLIT_MIN);
	}

	/**
	 * Get backup information in HTML format for a specific backup
	 *
	 * @param Array		 $backup_history all backups history
	 * @param String	 $key		     backup timestamp
	 * @param String	 $nonce			 backup nonce (job ID)
	 * @param Array|Null $job_data		 if an array, then use this as the job data (if null, then it will be fetched directly)
	 *
	 * @return string HTML-formatted backup information
	 */
	public function raw_backup_info($backup_history, $key, $nonce, $job_data = null) {

		global $ahoibackups;

		$backup = $backup_history[$key];

		$pretty_date = get_date_from_gmt(gmdate('Y-m-d H:i:s', (int) $key), 'M d, Y G:i');

		$rawbackup = "<h2 title=\"$key\">$pretty_date</h2>";

		if (!empty($backup['label'])) $rawbackup .= '<span class="raw-backup-info">'.$backup['label'].'</span>';

		if (null === $job_data) $job_data = empty($nonce) ? array() : $ahoibackups->jobdata_getarray($nonce);
		
		$rawbackup .= '<hr>';
		$rawbackup .= '<input type="checkbox" name="always_keep_this_backup" id="always_keep_this_backup" data-backup_key="'.$key.'" '.(empty($backup['always_keep']) ? '' : 'checked ').'><label for="always_keep_this_backup">'.__('Only allow this backup to be deleted manually (i.e. keep it even if retention limits are hit).', 'ahoibackups').'</label>';

		$rawbackup .= '<hr><p>';

		$backupable_entities = $ahoibackups->get_backupable_file_entities(true, true);

		$checksums = $ahoibackups->which_checksums();

		foreach ($backupable_entities as $type => $info) {
			if (!isset($backup[$type])) continue;

			$rawbackup .= $ahoibackups->printfile($info['description'], $backup, $type, $checksums, $job_data, true);
		}

		$total_size = 0;
		foreach ($backup as $ekey => $files) {
			if ('db' == strtolower(substr($ekey, 0, 2)) && '-size' != substr($ekey, -5, 5)) {
				$rawbackup .= $ahoibackups->printfile(__('Database', 'ahoibackups'), $backup, $ekey, $checksums, $job_data, true);
			}
			if (!isset($backupable_entities[$ekey]) && ('db' != substr($ekey, 0, 2) || '-size' == substr($ekey, -5, 5))) continue;
			if (is_string($files)) $files = array($files);
			foreach ($files as $findex => $file) {
				$size_key = (0 == $findex) ? $ekey.'-size' : $ekey.$findex.'-size';
				$total_size = (false === $total_size || !isset($backup[$size_key]) || !is_numeric($backup[$size_key])) ? false : $total_size + $backup[$size_key];
			}
		}

		$services = empty($backup['service']) ? array('none') : $backup['service'];
		if (!is_array($services)) $services = array('none');

		$rawbackup .= '<strong>'.__('Uploaded to:', 'ahoibackups').'</strong> ';

		$show_services = '';
		foreach ($services as $serv) {
			if ('none' == $serv || '' == $serv) {
				$add_none = true;
			} elseif (isset($ahoibackups->backup_methods[$serv])) {
				$show_services .= $show_services ? ', '.$ahoibackups->backup_methods[$serv] : $ahoibackups->backup_methods[$serv];
			} else {
				$show_services .= $show_services ? ', '.$serv : $serv;
			}
		}
		if ('' == $show_services && $add_none) $show_services .= __('None', 'ahoibackups');

		$rawbackup .= $show_services;

		if (false !== $total_size) {
			$rawbackup .= '</p><strong>'.__('Total backup size:', 'ahoibackups').'</strong> '.AhoiBackups_Manipulation_Functions::convert_numeric_size_to_text($total_size).'<p>';
		}
		
		$rawbackup .= '</p><hr><p><pre>'.print_r($backup, true).'</pre></p>';

		if (!empty($job_data) && is_array($job_data)) {
			$rawbackup .= '<p><pre>'.htmlspecialchars(print_r($job_data, true)).'</pre></p>';
		}

		return esc_attr($rawbackup);
	}

	/**
	 * Display button to download the DB backup in the existing backups table.
	 *
	 * @param string $bkey            Backup type.
	 * @param string $key             Backup timestamp (epoch time).
	 * @param string $esc_pretty_date Escaped pretty date.
	 * @param array  $backup          Backup Instance.
	 * @param array  $accept          Accepted archive names.
	 * @return void - Display download button for DB backup.
	 */
	private function download_db_button($bkey, $key, $esc_pretty_date, $backup, $accept = array()) {

		if (!empty($backup['meta_foreign']) && isset($accept[$backup['meta_foreign']])) {
			$desc_source = $accept[$backup['meta_foreign']]['desc'];
		} else {
			$desc_source = __('unknown source', 'ahoibackups');
		}

		if ('db' == $bkey) {
			if (empty($backup['meta_foreign'])) {
				$dbt = esc_attr(__('Database', 'ahoibackups'));
			} else {
				/* translators: %s: Database Source. */
				$dbt = esc_attr(sprintf(__('Database (created by %s)', 'ahoibackups'), $desc_source));
			}
		} else {
			$dbt = __('External database', 'ahoibackups').' ('.substr($bkey, 2).')';
		}

		$this->download_button($bkey, $key, 0, null, '', $dbt, $esc_pretty_date, '0');
	}

	/**
	 * Go through each of the file entities
	 *
	 * @param Array   $backup          An array of meta information
	 * @param Integer $key             Backup timestamp (epoch time)
	 * @param Array   $accept          An array of values to be accepted from values within $backup
	 * @param String  $entities        Entities to be added
	 * @param String  $esc_pretty_date Escaped pretty date
	 * @return Void - Display download buttons in existing backups table
	 */
	public function download_buttons($backup, $key, $accept, &$entities, $esc_pretty_date) {
		global $ahoibackups;
		$backupable_entities = $ahoibackups->get_backupable_file_entities(true, true);

		$first_entity = true;// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- template

		foreach ($backupable_entities as $type => $info) {
			if (!empty($backup['meta_foreign']) && 'wpcore' != $type) continue;

			$ide = '';
			
			if (empty($backup['meta_foreign'])) {
				$sdescrip = preg_replace('/ \(.*\)$/', '', $info['description']);
				if (strlen($sdescrip) > 20 && isset($info['shortdescription'])) $sdescrip = $info['shortdescription'];
			} else {
				$info['description'] = 'WordPress';

				if (isset($accept[$backup['meta_foreign']])) {
					$desc_source = $accept[$backup['meta_foreign']]['desc'];
					/* translators: %s: Backup Source. */
					$ide .= sprintf(__('Backup created by: %s.', 'ahoibackups'), $accept[$backup['meta_foreign']]['desc']).' ';
				} else {
					$desc_source = __('unknown source', 'ahoibackups');
					/* translators: %s: Unknown Source. */
					$ide .= __('Backup created by unknown source (%s) - cannot be restored.', 'ahoibackups').' ';
				}

				/* translators: %s: Backup Source. */
				$sdescrip = (empty($accept[$backup['meta_foreign']]['separatedb'])) ? sprintf(__('Files and database WordPress backup (created by %s)', 'ahoibackups'), $desc_source) : sprintf(__('Files backup (created by %s)', 'ahoibackups'), $desc_source);
			}
			if (isset($backup[$type])) {
				if (!is_array($backup[$type])) $backup[$type] = array($backup[$type]);
				$howmanyinset = count($backup[$type]);
				$expected_index = 0;
				$index_missing = false;
				$set_contents = '';
				$entities .= "/$type=";
				$whatfiles = $backup[$type];
				ksort($whatfiles);
				$total_file_size = 0;
				foreach ($whatfiles as $findex => $bfile) {
					$set_contents .= ('' == $set_contents) ? $findex : ",$findex";
					if ($findex != $expected_index) $index_missing = true;
					$expected_index++;

					if ($howmanyinset > 0) {
						if (!empty($backup[$type.(($findex > 0) ? $findex : '')."-size"]) && $findex < $howmanyinset) $total_file_size += $backup[$type.(($findex > 0) ? $findex : '')."-size"];
					}
				}

				$ide .= __('Press here to download or browse', 'ahoibackups').' '.strtolower($info['description']);
				/* translators: 1: Archive count, 2: Total size.*/
				$ide .= ' '.sprintf(__('(%1$d archive(s) in set, total %2$s).', 'ahoibackups'), $howmanyinset, AhoiBackups_Manipulation_Functions::convert_numeric_size_to_text($total_file_size));
				if ($index_missing) $ide .= ' '.__('You are missing one or more archives from this multi-archive set.', 'ahoibackups');

				$entities .= $set_contents.'/';
				if (!empty($backup['meta_foreign'])) {
					$entities .= '/plugins=0//themes=0//uploads=0//others=0/';
				}

				$this->download_button($type, $key, 0, null, $ide, $sdescrip, $esc_pretty_date, $set_contents);
			}
		}
	}

	/**
	 * Return HTML for 'Backup date' column in existing backups data table.
	 *
	 * @param string $pretty_date   Pretty date.
	 * @param string $key           Backup timestamp (epoch time).
	 * @param array  $backup        Backup instance.
	 * @param array  $jobdata       Job data.
	 * @param string $nonce         Nonce.
	 * @param bool   $simple_format Whether to display simple format or not. Default false.
	 * @return string - Return HTML for date label.
	 */
	public function date_label($pretty_date, $key, $backup, $jobdata, $nonce, $simple_format = false) {

		$pretty_date = $simple_format ? $pretty_date : '<div class="clear-right">'.$pretty_date.'</div>';

		$ret = apply_filters('ahoibackups_showbackup_date', $pretty_date, $backup, $jobdata, (int) $key, $simple_format);
		if (is_array($jobdata) && !empty($jobdata['resume_interval']) && (empty($jobdata['jobstatus']) || 'finished' != $jobdata['jobstatus'])) {
			if ($simple_format) {
				$ret .= ' '.__('(Not finished)', 'ahoibackups');
			} else {
				$ret .= apply_filters('ahoibackups_msg_unfinishedbackup', "<br><span title=\"".esc_attr(__('If you are seeing more backups than you expect, then it is probably because the deletion of old backup sets does not happen until a fresh backup completes.', 'ahoibackups'))."\">".__('(Not finished)', 'ahoibackups').'</span>', $jobdata, $nonce);
			}
		}
		return $ret;
	}

	/**
	 * Display download button for backups in existing backups table.
	 *
	 * @param string $type             Backup type.
	 * @param string $backup_timestamp Backup timestamp (epoch time).
	 * @param int    $findex           File index.
	 * @param string $info             Additional Info.
	 * @param string $title            Title attribute contents.
	 * @param string $pdescrip         Button text.
	 * @param string $esc_pretty_date  Escaped pretty date.
	 * @param string $set_contents     Custom data attribute called set.
	 * @return void - Display download button for backups.
	 */
	public function download_button($type, $backup_timestamp, $findex, $info, $title, $pdescrip, $esc_pretty_date, $set_contents) {// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter use
	
		$wp_nonce = wp_create_nonce('ahoibackups_download');
		
		// ahoi_downloader(base, backup_timestamp, what, whicharea, set_contents, prettydate, async)
		echo '<button data-wp_nonce="'.esc_attr($wp_nonce).'" data-backup_timestamp="'.esc_attr($backup_timestamp).'" data-what="'.esc_attr($type).'" data-set_contents="'.esc_attr($set_contents).'" data-prettydate="'.esc_attr($esc_pretty_date).'" type="button" class="button ahoi_download_button '.esc_attr("uddownloadform_{$type}_{$backup_timestamp}_{$findex}").'" title="'.esc_attr($title).'">'.esc_html($pdescrip).'</button>';
		// onclick="'."return ahoi_downloader('uddlstatus_', '$backup_timestamp', '$type', '.ahoi_downloadstatus', '$set_contents', '$esc_pretty_date', true)".'"
		
	}

	/**
	 * Display 'Restore' button for backup in existing backups table.
	 *
	 * @param array  $backup      Backup instance.
	 * @param string $key         Backup timestamp (epoch time).
	 * @param string $pretty_date Pretty date.
	 * @param string $entities    Entities backed-up in this backup.
	 * @return void - Display 'Restore' button.
	 */
	public function restore_button($backup, $key, $pretty_date, $entities = '') {
		?>
		<div class="restore-button">
		<?php

		if ($entities) {
			$show_data = $pretty_date;
			if (isset($backup['native']) && false == $backup['native']) {
				$show_data .= ' '.__('(backup set imported from remote location)', 'ahoibackups');
			}
			?>
			<button data-showdata="<?php echo esc_attr($show_data);?>" data-backup_timestamp="<?php echo esc_attr($key);?>" data-entities="<?php echo esc_attr($entities);?>" title="<?php esc_attr_e('After pressing this button, you will be given the option to choose which components you wish to restore', 'ahoibackups');?>" type="button" class="button button-primary choose-components-button">
				<?php esc_html_e('Restore', 'ahoibackups');?>
			</button>
			<?php
		}
		?>
		</div>
		<?php
	}

	/**
	 * Display HTML for the 'Upload' button for a particular backup in the 'Existing backups' tab
	 *
	 * @param Integer	 $backup_time - backup timestamp (epoch time)
	 * @param String	 $nonce       - backup nonce
	 * @param Array		 $backup      - backup information array
	 * @param Null|Array $jobdata	  - if not null, then use as the job data instead of fetching
	 *
	 * @return Void - Display 'Upload' button in existing backup table.
	 */
	public function upload_button($backup_time, $nonce, $backup, $jobdata = null) {
		global $ahoibackups;

		// Check the job is not still running.
		if (null === $jobdata) $jobdata = $ahoibackups->jobdata_getarray($nonce);
		
		if (!empty($jobdata) && 'finished' != $jobdata['jobstatus']) return '';

		// Check that the user has remote storage setup.
		$services = (array) $ahoibackups->just_one($ahoibackups->get_canonical_service_list());
		if (empty($services)) return '';

		$show_upload = false;

		// Check that the backup has not already been sent to remote storage before.
		if (empty($backup['service']) || array('none') == $backup['service'] || array('') == $backup['service'] || 'none' == $backup['service']) {
			$show_upload = true;
		// If it has been uploaded then check if there are any new remote storage options that it has not yet been sent to.
		} elseif (!empty($backup['service']) && array('none') != $backup['service'] && array('') != $backup['service'] && 'none' != $backup['service']) {
			
			foreach ($services as $key => $value) {
				if (is_string($backup['service'])) $backup['service'] = array($backup['service']);
				if (in_array($value, $backup['service'])) unset($services[$key]);
			}

			if (!empty($services)) $show_upload = true;
		}

		if ($show_upload) {
			
			$backup_local = $this->is_backup_local($backup);

			if ($backup_local) {
				$service_list = '';
				$service_list_display = '';
				$is_first_service = true;
				
				foreach ($services as $key => $service) {
					if (!$is_first_service) {
						$service_list .= ',';
						$service_list_display .= ', ';
					}
					$service_list .= $service;
					$service_list_display .= $ahoibackups->backup_methods[$service];

					$is_first_service = false;
				}

				?>
				<div class="ahoibackups-upload">
					<button data-nonce="<?php echo esc_attr($nonce);?>" data-key="<?php echo esc_attr($backup_time);?>" data-services="<?php echo esc_attr($service_list);?>" title="<?php echo esc_attr(__('After pressing this button, you can select where to upload your backup from a list of your currently saved remote storage locations', 'ahoibackups').' ('.$service_list_display.')');?>" type="button" class="button button-primary ahoi-upload-link">
						<?php esc_html_e('Upload', 'ahoibackups');?>
					</button>
				</div>
				<?php
			}

			return;
		}
	}

	/**
	 * Display HTML for the 'Delete' button for a particular backup in the 'Existing backups' tab
	 *
	 * @param Integer $backup_time - backup timestamp (epoch time)
	 * @param String  $nonce	   - backup nonce
	 * @param Array	  $backup	   - backup information array
	 *
	 * @return Void - Display delete button for backup.
	 */
	public function delete_button($backup_time, $nonce, $backup) {
		global $ahoibackups;
		$services = $ahoibackups->get_canonical_service_list($backup['service']);
		$sval = $services ? 1 : 0;
		?>
		<div class="ahoibackups-remove" data-hasremote="<?php echo esc_attr($sval);?>">
			<a data-hasremote="<?php echo esc_attr($sval);?>" data-nonce="<?php echo esc_attr($nonce);?>" data-key="<?php echo esc_attr($backup_time);?>" class="button ahoi-delete-link" href="<?php echo esc_url(AhoiBackups::get_current_clean_url());?>" title="<?php esc_attr_e('Delete this backup set', 'ahoibackups');?>">
				<?php esc_html_e('Delete', 'ahoibackups');?>
			</a>
		</div>
		<?php
	}

	/**
	 * Display 'View Log' button in existing backups table.
	 *
	 * @param array $backup Backup instance.
	 * @return void - Display 'View Log' button.
	 */
	public function log_button($backup) {
		global $ahoibackups;
		$ahoi_dir = $ahoibackups->backups_dir_location();
		if (isset($backup['nonce']) && preg_match("/^[0-9a-f]{12}$/", $backup['nonce']) && is_readable($ahoi_dir.'/log.'.$backup['nonce'].'.txt')) {
			$nval = $backup['nonce'];
			$url = AhoiBackups_Options::admin_page()."?page=ahoibackups&action=downloadlog&amp;ahoibackups_backup_nonce=$nval";
			?>
			<div class="ahoi-viewlogdiv">
					<a class="button ahoi-log-link" href="<?php echo esc_attr($url);?>" data-jobid="<?php echo esc_attr($nval);?>">
						<?php esc_html_e('View Log', 'ahoibackups');?>
					</a>
			</div>
			<?php
		}
	}

	/**
	 * Check that all the files of a backup are present on this server
	 *
	 * @param Array $backup - the backup
	 *
	 * @return Boolean
	 */
	private function is_backup_local($backup) {

		global $ahoibackups;

		$ahoi_dir = trailingslashit($ahoibackups->backups_dir_location());
		$entities = array_merge(array('db'), array_keys($ahoibackups->get_backupable_file_entities(true, true)));
		$found = false;

		foreach ($entities as $type) {
			if (empty($backup[$type])) continue;
			foreach ((array) $backup[$type] as $file) {
				if (!file_exists($ahoi_dir.$file)) return false;
				$found = true;
			}
		}

		return $found;
	}

	/**
	 * This function will set up the backup job data for when we are uploading a local backup to remote storage. It changes the initial jobdata so that Ahoi Backups knows about what files it's uploading and so that it skips directly to the upload stage.
	 *
	 * @param array $jobdata - the initial job data that we want to change
	 * @param array $options - options sent from the front end includes backup timestamp and nonce
	 *
	 * @return array         - the modified jobdata
	 */
	public function upload_local_backup_jobdata($jobdata, $options) {
		global $ahoibackups;

		if (!is_array($jobdata)) return $jobdata;
		
		$backup_history = AhoiBackups_Backup_History::get_history();
		$services = !empty($options['services']) ? $options['services'] : array();
		$backup = $backup_history[$options['use_timestamp']];

		/*
			The initial job data is not set up in a key value array instead it is set up so key "x" is the name of the key and then key "y" is the value.
			e.g array[0] = 'backup_name' array[1] = 'my_backup'
		*/
		$jobstatus_key = array_search('jobstatus', $jobdata) + 1;
		$backup_time_key = array_search('backup_time', $jobdata) + 1;
		$backup_database_key = array_search('backup_database', $jobdata) + 1;
		$backup_files_key = array_search('backup_files', $jobdata) + 1;
		$service_key = array_search('service', $jobdata) + 1;

		$db_backups = $jobdata[$backup_database_key];
		$db_backup_info = $ahoibackups->update_database_jobdata($db_backups, $backup);
		$file_backups = $ahoibackups->update_files_jobdata($backup);
		
		// Next we need to build the services array using the remote storage destinations the user has selected to upload this backup set to
		$selected_services = array();
		if (is_array($services)) {
			foreach ($services as $storage_info) {
				$selected_services[] = $storage_info['value'];
			}
		} else {
			$selected_services = array($services);
		}
		
		$jobdata[$jobstatus_key] = 'clouduploading';
		$jobdata[$backup_time_key] = $options['use_timestamp'];
		$jobdata[$backup_files_key] = 'finished';
		$jobdata[] = 'backup_files_array';
		$jobdata[] = $file_backups;
		$jobdata[] = 'blog_name';
		$jobdata[] = $db_backup_info['blog_name'];
		$jobdata[$backup_database_key] = $db_backup_info['db_backups'];
		$jobdata[] = 'local_upload';
		$jobdata[] = true;
		if (!empty($selected_services)) $jobdata[$service_key] = $selected_services;
		
		
		return $jobdata;
	}

	/**
	 * This function allows us to change the backup name, this is needed when uploading a local database backup to remote storage when the backup has come from another site.
	 *
	 * @param string $backup_name - the current name of the backup file
	 * @param string $use_time    - the current timestamp we are using
	 * @param string $blog_name   - the blog name of the current site
	 *
	 * @return string             - the new filename or the original if the blog name from the job data is not set
	 */
	public function upload_local_backup_name($backup_name, $use_time, $blog_name) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter use
		global $ahoibackups;

		$backup_blog_name = $ahoibackups->jobdata_get('blog_name', '');

		if ('' != $blog_name && '' != $backup_blog_name) {
			return str_replace($blog_name, $backup_blog_name, $backup_name);
		}

		return $backup_name;
	}

	/**
	 * This function starts the ahoibackups restore process it processes $_REQUEST
	 * (keys: ahoi_*, meta_foreign, backup_timestamp and job_id)
	 *
	 * @return void
	 */
	public function prepare_restore() {

		global $ahoibackups;
		$request_job_id = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'job_id');
		// on restore start job_id is empty but if we needed file system permissions or this is a resumption then we have already started a job so reuse it
		$restore_job_id = empty($request_job_id) ? false : stripslashes($request_job_id);
		
		if (false !== $restore_job_id && !preg_match('/^[0-9a-f]+$/', $restore_job_id)) die('Invalid request (restore_job_id).');
		$action = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'action');
		if (isset($action) && 'ahoi_ajaxrestore_continue' === $action) { // unlike ahoi_ajaxrestore which requires nonce to start a new restoration, ahoi_ajaxrestore_continue doesn't require nonces at all so additional checks are required
			$restore_in_progress = get_site_option('updraft_restore_in_progress');
			if (empty($restore_in_progress) || !$restore_job_id || $restore_job_id !== $restore_in_progress) die; // continuation requires a job ID, and if it's not presented then just abort without showing anything
		}

		// Set up nonces, log files etc.
		$ahoibackups->initiate_restore_job($restore_job_id);
		
		// If this is the start of a restore then get the restore data from the posted data and put it into jobdata.
		if (isset($action) && 'ahoi_restore' == $action) {
			
			if (empty($restore_job_id)) {
				$jobdata_to_save = array();
				foreach ($_REQUEST as $key => $value) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This block only runs when $action is exactly 'ahoi_restore', which is only reachable via settings_output(), and that method already verifies the nonce (see its wp_verify_nonce() check) before calling prepare_restore().
					if (0 === strpos($key, 'ahoi_') || 'backup_timestamp' == $key || 'meta_foreign' == $key) {
						if ('ahoi_restorer_restore_options' == $key) parse_str(stripslashes($value), $value);
						$jobdata_to_save[$key] = $value;
					}
				}

				$selective_restore_types = array(
					'tables',
					'plugins',
					'themes',
				);

				foreach ($selective_restore_types as $type) {
					if (isset($jobdata_to_save['ahoi_restorer_restore_options']['ahoi_restore_'.$type.'_options']) && !empty($jobdata_to_save['ahoi_restorer_restore_options']['ahoi_restore_'.$type.'_options'])) {
					
						$restore_entities_options = $jobdata_to_save['ahoi_restorer_restore_options']['ahoi_restore_'.$type.'_options'];
						
						$include_unspecified_entities = false;
						$entities_to_restore = array();
						$entities_to_skip = array();
	
						foreach ($restore_entities_options as $entity) {
							if ('ahoi_all_other_'.$type == $entity) {
								$include_unspecified_entities = true;
							} elseif (substr($entity, 0, strlen('ahoi-skip-'.$type)) == 'ahoi-skip-'.$type) {
								$entities_to_skip[] = substr($entity, strlen('ahoi-skip-'.$type) + 1);
							} else {
								$entities_to_restore[] = $entity;
							}
						}
	
						$jobdata_to_save['ahoi_restorer_restore_options']['include_unspecified_'.$type] = $include_unspecified_entities;
						$jobdata_to_save['ahoi_restorer_restore_options'][$type.'_to_restore'] = $entities_to_restore;
						$jobdata_to_save['ahoi_restorer_restore_options'][$type.'_to_skip'] = $entities_to_skip;
						unset($jobdata_to_save['ahoi_restorer_restore_options']['ahoi_restore_'.$type.'_options']);
					}
				}

				$ahoibackups->jobdata_set_multi($jobdata_to_save);

				// Use a site option, as otherwise on multisite when all the array of options is updated via AhoiBackups_Options::update_site_option(), it will over-write any restored UD options from the backup
				update_site_option('updraft_restore_in_progress', $ahoibackups->nonce);
			}
		}

		// If this is the start of an ajax restore then end execution here so it can then be booted over ajax
		$ahoibackups_ajax_restore = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'ahoibackups_ajax_restore');
		if (isset($ahoibackups_ajax_restore) && 'start_ajax_restore' == $ahoibackups_ajax_restore) {
			// return to prevent any more code from running
			return $this->prepare_ajax_restore();

		} elseif (isset($ahoibackups_ajax_restore) && 'continue_ajax_restore' == $ahoibackups_ajax_restore) {
			// If we enter here then in order to restore we needed to require the filesystem credentials we should save these before returning back to the browser and load them back after the AJAX call, this prevents us asking for the filesystem credentials again
			$filesystem_credentials = array(
				'hostname' => '',
				'username' => '',
				'password' => '',
				'connection_type' => '',
				'upgrade' => '',
			);

			$credentials_found = false;

			foreach ($_REQUEST as $key => $value) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- For the nopriv 'ahoi_ajaxrestore_continue' action, nonce verification is intentionally skipped (see comment above) in favour of matching $restore_job_id against the stored 'updraft_restore_in_progress' option as a one-time token; other entry points already verify the nonce in their caller.
				if (array_key_exists($key, $filesystem_credentials)) {
					$filesystem_credentials[$key] = stripslashes($value);
					$credentials_found = true;
				}
			}

			if ($credentials_found) $ahoibackups->jobdata_set('filesystem_credentials', $filesystem_credentials);

			// return to prevent any more code from running
			return $this->prepare_ajax_restore();
		}

		if (!empty($ahoibackups_ajax_restore)) add_filter('ahoibackups_logline', array($this, 'ahoibackups_logline'), 10, 5);
		
		$is_continuation = ('ahoi_ajaxrestore_continue' == $action) ? true : false;

		if ($is_continuation) {
			$restore_in_progress = get_site_option('updraft_restore_in_progress');
			if ($restore_in_progress != $request_job_id) {
				$abort_restore_already = true;
				$ahoibackups->log(__('Sufficient information about the in-progress restoration operation could not be found.', 'ahoibackups') . ' (job_id_mismatch)', 'error', 'job_id_mismatch');
			} else {
				$restore_jobdata = $ahoibackups->jobdata_getarray($restore_in_progress);
				if (is_array($restore_jobdata) && isset($restore_jobdata['job_type']) && 'restore' == $restore_jobdata['job_type'] && isset($restore_jobdata['second_loop_entities']) && !empty($restore_jobdata['second_loop_entities']) && isset($restore_jobdata['job_time_ms']) && isset($restore_jobdata['backup_timestamp'])) {
					$backup_timestamp = $restore_jobdata['backup_timestamp'];
					$continuation_data = $restore_jobdata;
					$continuation_data['ahoibackups_ajax_restore'] = 'continue_ajax_restore';
				} else {
					$abort_restore_already = true;
					$ahoibackups->log(__('Sufficient information about the in-progress restoration operation could not be found.', 'ahoibackups') . ' (job_id_nojobdata)', 'error', 'job_id_nojobdata');
				}
			}
		} elseif (isset($ahoibackups_ajax_restore) && 'do_ajax_restore' == $ahoibackups_ajax_restore) {
			$backup_timestamp = $ahoibackups->jobdata_get('backup_timestamp');
			$continuation_data = array('ahoibackups_ajax_restore' => 'do_ajax_restore');
			$abort_restore_already = !AhoiBackups_Options::user_can_manage();
			if ($abort_restore_already) $ahoibackups->log_e('Restoration initiation failed. You do not have sufficient permissions or capabilities to initiate the restoration process.');
		} else {
			$backup_timestamp = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'backup_timestamp', 0, false, 'integer', 'intval');
			$continuation_data = null;
		}

		$filesystem_credentials = $ahoibackups->jobdata_get('filesystem_credentials', array());

		if (!empty($filesystem_credentials)) {
			$continuation_data['ahoibackups_ajax_restore'] = 'continue_ajax_restore';
			// If the filesystem credentials are not empty then we now need to load these back into $_POST so that WP_Filesystem can access them
			foreach ($filesystem_credentials as $key => $value) {
				$_POST[$key] = $value;
			}
		}

		if (empty($abort_restore_already)) {
			$backup_success = $this->restore_backup($backup_timestamp, $continuation_data);
		} else {
			$backup_success = false;
		}

		if (empty($ahoibackups->errors) && true === $backup_success) {
			// TODO: Deal with the case of some of the work having been deferred
			echo '<p class="ahoi_restore_successful"><strong>';
			$ahoibackups->log_e('Restore successful!');
			echo '</strong></p>';
			$ahoibackups->log('Restore successful');
			$s_val = 1;
			if (!empty($this->entities_to_restore) && is_array($this->entities_to_restore)) {
				foreach ($this->entities_to_restore as $v) {
					if ('db' != $v) $s_val = 2;
				}
			}

			echo '<strong>'.esc_html__('Actions', 'ahoibackups').':</strong> <a href="'.esc_url(AhoiBackups_Options::admin_page_url().'?page=ahoibackups&ahoi_restore_success='.$s_val).'">'.esc_html__('Return to Ahoi Backups configuration', 'ahoibackups').'</a>';
			return;

		} elseif (is_wp_error($backup_success)) {
			echo '<p class="ahoi_restore_error">';
			$ahoibackups->log_e('Restore failed...');
			echo '</p>';
			$ahoibackups->log_wp_error($backup_success);
			$ahoibackups->log('Restore failed');
			echo '<div class="ahoi_restore_errors">';
			$ahoibackups->list_errors();
			echo '</div>';
			echo '<strong>'.esc_html__('Actions', 'ahoibackups').':</strong> <a href="'.esc_url(AhoiBackups_Options::admin_page_url().'?page=ahoibackups').'">'.esc_html__('Return to Ahoi Backups configuration', 'ahoibackups').'</a>';
			return;
		} elseif (false === $backup_success) {
			// This means, "not yet - but stay on the page because we may be able to do it later, e.g. if the user types in the requested information"
			echo '<p class="ahoi_restore_error">';
			$ahoibackups->log_e('Restore failed...');
			echo '</p>';
			$ahoibackups->log("Restore failed");
			echo '<div class="ahoi_restore_errors">';
			$ahoibackups->list_errors();
			echo '</div>';
			echo '<strong>' . esc_html__('Actions', 'ahoibackups') . ':</strong> <a href="' . esc_url(AhoiBackups_Options::admin_page_url()) . '?page=ahoibackups">' . esc_html__('Return to Ahoi Backups configuration', 'ahoibackups') . '</a>';
			return;
		}
	}

	/**
	 * This function will load the required ajax and output any relevant html for the ajax restore
	 *
	 * @return void
	 */
	private function prepare_ajax_restore() {
		global $ahoibackups;

		$debug = $ahoibackups->use_unminified_scripts();
		$enqueue_version = $debug ? $ahoibackups->version . '.' . time() : $ahoibackups->version;
		$request_action = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'action');
		$ahoibackups_ajax_restore = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'ahoibackups_ajax_restore');
		$ajax_action = isset($ahoibackups_ajax_restore) && 'continue_ajax_restore' == $ahoibackups_ajax_restore && 'ahoi_restore' != $request_action ? 'ahoi_ajaxrestore_continue' : 'ahoi_ajaxrestore';

		// get the entities info
		$jobdata = $ahoibackups->jobdata_getarray($ahoibackups->nonce);
		$restore_components = $jobdata['ahoi_restore'];
		usort($restore_components, array('AhoiBackups_Manipulation_Functions', 'sort_restoration_entities'));

		$backupable_entities = $ahoibackups->get_backupable_file_entities(true, true);
		$pretty_date = get_date_from_gmt(gmdate('Y-m-d H:i:s', (int) $jobdata['backup_timestamp']), 'M d, Y G:i');

		wp_enqueue_script('ahoi-admin-restore', AHOIBACKUPS_URL . '/js/ahoi-admin-restore.js', array(), $enqueue_version, false);

		$ahoibackups->log("Restore setup, now closing connection and starting restore over AJAX.");

		echo '<div class="ahoi_restore_container">';
		echo '<div class="notice notice-error inline" id="ahoi-restore-hidethis">';
		echo '<p><strong>'.esc_html__('Warning: If you can still read these words after the page finishes loading, then there is a JavaScript or jQuery problem in the site.', 'ahoibackups').' '.esc_html__('This may prevent the restore procedure from being able to proceed.', 'ahoibackups').'</strong>';
		echo '</p>';
		echo '</div>';
		echo '<h2>'.esc_html__('Restore backup', 'ahoibackups').': '.esc_html($pretty_date).'</h2>';
		echo '<div class="ahoi_restore_main">';
		echo '<ol class="ahoi-restore--stages"><li>'.esc_html__('Component selection', 'ahoibackups').'</li><li>'.esc_html__('Verifications', 'ahoibackups').'</li><li class="active">'.esc_html__('Restoration', 'ahoibackups').'</li></ol>';

		if ($debug) echo '<input type="hidden" id="ahoibackups_ajax_restore_debug" name="ahoibackups_ajax_restore_debug" value="1">';
		echo '<input type="hidden" id="ahoibackups_ajax_restore_job_id" name="ahoibackups_restore_job_id" value="' . esc_attr($ahoibackups->nonce) . '">';
		echo '<input type="hidden" id="ahoibackups_ajax_restore_action" name="ahoibackups_restore_action" value="' . esc_attr($ajax_action) . '">';
		echo '<div id="ahoibackups_ajax_restore_progress" style="display: none;"></div>';

		echo '<div class="ahoi_restore_main--components">';
		/* translators: %s: Operation nonce */
		echo '<p>'.esc_html(sprintf(__('The restore operation has begun (%s).', 'ahoibackups'), $ahoibackups->nonce)).' '.
		esc_html__('Do not close this page until it reports itself as having finished.', 'ahoibackups').'</p>';
		echo '<h3>'.esc_html__('Restoration progress:', 'ahoibackups').'</h3>';
		echo '	<div class="ahoi_restore_result notice inline hidden"><span class="dashicons"></span><span class="ahoi_restore_result--text"></span></div>';
		echo '	<ul class="ahoi_restore_components_list">';
		echo '<li data-component="verifying" class="active"><span class="ahoi_component--description">'.esc_html__('Verifying', 'ahoibackups').'</span><span class="ahoi_component--progress"></span></li>';
		foreach ($restore_components as $restore_component) {
			// Set Database description
			if ('db' == $restore_component && !isset($backupable_entities[$restore_component]['description'])) $backupable_entities[$restore_component]['description'] = __('Database', 'ahoibackups');
			if (!isset($backupable_entities[$restore_component])) {
				die('Abort: invalid data');
			}
			echo '<li data-component="'.esc_attr($restore_component).'"><span class="ahoi_component--description">'.(isset($backupable_entities[$restore_component]['description']) ? esc_html($backupable_entities[$restore_component]['description']) : esc_html($restore_component)).'</span><span class="ahoi_component--progress"></span></li>';
		}
		echo '<li data-component="cleaning"><span class="ahoi_component--description">'.esc_html__('Cleaning', 'ahoibackups').'</span><span class="ahoi_component--progress"></span></li>';
		echo '<li data-component="finished"><span class="ahoi_component--description">'.esc_html__('Finished', 'ahoibackups').'</span><span class="ahoi_component--progress"></span></li>';
		echo '	</ul>'; // end ul.ahoi_restore_components_list
		// Provide download link for the log file
		echo '<p><a target="_blank" href="?action=downloadlog&page=ahoibackups&ahoibackups_backup_nonce='.esc_attr($ahoibackups->nonce).'">'.esc_html__('Follow this link to download the log file for this restoration.', 'ahoibackups').'</a></p>';
		echo '</div>'; // end .ahoi_restore_main--components
		echo '<div class="ahoi_restore_main--activity">';
		echo '<h3>'.esc_html__('Activity log', 'ahoibackups').' <span id="ahoibackups_ajax_restore_last_activity" class="description"></span></h3>';
		echo '	<div id="ahoibackups_ajax_restore_output"></div>';
		echo '</div>'; // end .ahoi_restore_main--activity
		echo '</div>'; // end .ahoi_restore_main
		echo '</div>'; // end .ahoi_restore_container
	}

	/**
	 * Processes the jobdata to build an array of entities to restore.
	 *
	 * @param Array $backup_set - information on the backup to restore
	 *
	 * @return Array - the entities to restore built from the restore jobdata
	 */
	private function get_entities_to_restore_from_jobdata($backup_set) {

		global $ahoibackups;

		$ahoi_restore = $ahoibackups->jobdata_get('ahoi_restore');

		if (empty($ahoi_restore) || (!is_array($ahoi_restore))) $ahoi_restore = array();

		$entities_to_restore = array();
		$foreign_known = apply_filters('ahoibackups_accept_archivename', array());

		foreach ($ahoi_restore as $entity) {
			if (empty($backup_set['meta_foreign'])) {
				$entities_to_restore[$entity] = $entity;
			} else {
				if ('db' == $entity && !empty($foreign_known[$backup_set['meta_foreign']]) && !empty($foreign_known[$backup_set['meta_foreign']]['separatedb'])) {
					$entities_to_restore[$entity] = 'db';
				} else {
					$entities_to_restore[$entity] = 'wpcore';
				}
			}
		}

		return $entities_to_restore;
	}
	
	/**
	 * Processes the jobdata to build an array of restoration options
	 *
	 * @return Array - the restore options built from the restore jobdata
	 */
	private function get_restore_options_from_jobdata() {
	
		global $ahoibackups;

		$restore_options = $ahoibackups->jobdata_get('ahoi_restorer_restore_options');
		$include_wpconfig = $ahoibackups->jobdata_get('ahoi_restorer_wpcore_includewpconfig');

		$restore_options['ahoi_restorer_wpcore_includewpconfig'] = !empty($include_wpconfig);
		
		$restore_options['ahoi_incremental_restore_point'] = empty($restore_options['ahoi_incremental_restore_point']) ? -1 : (int) $restore_options['ahoi_incremental_restore_point'];
		
		return $restore_options;
	}
	
	/**
	 * Carry out the restore process within the WP admin dashboard, using data from $_POST
	 *
	 * @param  Integer	  $timestamp         Identifying the backup to be restored
	 * @param  Array|null $continuation_data For continuing a multi-stage restore; this is the saved jobdata for the job; in this method the keys used are second_loop_entities, restore_options; but it is also passed on to Ahoi_Restorer::perform_restore()
	 * @return Boolean|WP_Error - a WP_Error indicates a terminal failure; false indicates not-yet complete (not necessarily terminal); true indicates complete.
	 */
	private function restore_backup($timestamp, $continuation_data = null) {

		global $ahoibackups, $ahoibackups_restorer;

		$second_loop_entities = empty($continuation_data['second_loop_entities']) ? array() : $continuation_data['second_loop_entities'];

		// If this is a resumption and we still need to restore the database we should rebuild the backup history to ensure the database is in there.
		if (!empty($second_loop_entities['db'])) AhoiBackups_Backup_History::rebuild();
		
		$backup_set = AhoiBackups_Backup_History::get_history($timestamp);

		if (empty($backup_set)) {
			echo '<p>'.esc_html__('This backup does not exist in the backup history - restoration aborted.', 'ahoibackups').' '.esc_html__('Timestamp:', 'ahoibackups').' '.esc_html($timestamp).'</p><br>';
			return new WP_Error('does_not_exist', __('Backup does not exist in the backup history', 'ahoibackups')." ($timestamp)");
		}

		$backup_set['timestamp'] = $timestamp;

		$url_parameters = array(
			'backup_timestamp' => $timestamp,
			'job_id' => $ahoibackups->nonce
		);

		if (!empty($continuation_data['ahoibackups_ajax_restore'])) {
			$url_parameters['ahoibackups_ajax_restore'] = 'continue_ajax_restore';
			$ahoibackups->output_to_browser(''); // Start timer
			// Force output buffering off so that we get log lines sent to the browser as they come not all at once at the end of the ajax restore
			// zlib creates an output buffer, and waits for the entire page to be generated before it can send it to the client try to turn it off
			@ini_set("zlib.output_compression", '0');// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
			// Turn off PHP output buffering for NGINX
			header('X-Accel-Buffering: no');
			header('Content-Encoding: none');
			while (ob_get_level()) {
				ob_end_flush();
			}
			if (version_compare(PHP_VERSION, '8.0.0', '>=')) {
				$flush = true; // PHP 8.0.0 or newer, use bool
			} else {
				$flush = 1; // PHP older than 8.0.0, use int
			}
			ob_implicit_flush($flush);
		}

		$ahoibackups->log("Ensuring WP_Filesystem is setup for a restore");
		
		// This will print HTML and die() if necessary
		AhoiBackups_Filesystem_Functions::ensure_wp_filesystem_set_up_for_restore($url_parameters);

		$ahoibackups->log("WP_Filesystem is setup and ready for a restore");

		$entities_to_restore = $this->get_entities_to_restore_from_jobdata($backup_set);

		if (empty($entities_to_restore)) {
			$restore_jobdata = $ahoibackups->jobdata_getarray($ahoibackups->nonce);
			echo '<p>'.esc_html__('ABORT: Could not find the information on which entities to restore.', 'ahoibackups').'</p><p>'.esc_html__('If making a request for support, please include this information:', 'ahoibackups').' '.count($restore_jobdata).' : '.esc_html(serialize($restore_jobdata)).'</p>';
			return new WP_Error('missing_info', 'Backup information not found');
		}

		// This is used in painting the admin page after a successful restore
		$this->entities_to_restore = $entities_to_restore;

		$error_levels = version_compare(PHP_VERSION, '8.4.0', '>=') ? E_ALL : E_ALL & ~E_STRICT;
		// This will be removed by Ahoi_Restorer::post_restore_clean_up()
		set_error_handler(array($ahoibackups, 'php_error'), $error_levels);

		// Set $restore_options, either from the continuation data, or from $_POST
		if (!empty($continuation_data['restore_options'])) {
			$restore_options = $continuation_data['restore_options'];
		} else {
			// Gather the restore options into one place - code after here should read the options
			$restore_options = $this->get_restore_options_from_jobdata();
			$ahoibackups->jobdata_set('restore_options', $restore_options);
		}
			
		add_action('ahoibackups_restoration_title', array($this, 'restoration_title'));

		$ahoibackups->log_restore_update(array('type' => 'state', 'stage' => 'started', 'data' => array()));
		
		// We use a single object for each entity, because we want to store information about the backup set
		$ahoibackups_restorer = new Ahoi_Restorer(new Ahoi_Restorer_Skin, $backup_set, false, $restore_options, $continuation_data);
		
		$restore_result = $ahoibackups_restorer->perform_restore($entities_to_restore, $restore_options);
		
		$ahoibackups_restorer->post_restore_clean_up($restore_result);
		
		$sval = (true === $restore_result) ? 1 : 0;

		$pages = get_pages(array('number' => 2));
		$page_urls = array(
			'home' => get_home_url(),
		);

		foreach ($pages as $page_info) {
			$page_urls[$page_info->post_name] = get_page_link($page_info->ID);
		}

		$ahoibackups->log_restore_update(
			array(
				'type' => 'state',
				'stage' => 'finished',
				'data' => array(
					'actions' => array(
						__('Return to Ahoi Backups configuration', 'ahoibackups') => AhoiBackups_Options::admin_page_url() . '?page=ahoibackups&ahoi_restore_success=' . $sval
					),
					'urls' => $page_urls,
				)
			)
		);

		return $restore_result;
	}
	
	/**
	 * Called when the restore process wants to print a title
	 *
	 * @param String $title - title
	 */
	public function restoration_title($title) {
		echo '<h2>'.esc_html($title).'</h2>';
	}

	/**
	 * Logs a line from the restore process, being called from AhoiBackups::log().
	 * Hooks the WordPress filter ahoibackups_logline
	 * In future, this can get more sophisticated. For now, things are funnelled through here, giving the future possibility.
	 *
	 * @param String         $line        - the line to be logged
	 * @param String         $nonce       - the job ID of the restore job
	 * @param String         $level       - the level of the log notice
	 * @param String|Boolean $uniq_id     - a unique ID for the log if it should only be logged once; or false otherwise
	 * @param String         $destination - the type of job ongoing. If it is not 'restore', then we will skip the logging.
	 *
	 * @return String|Boolean - the filtered value. If set to false, then AhoiBackups::log() will stop processing the log line.
	 */
	public function ahoibackups_logline($line, $nonce, $level, $uniq_id, $destination) {// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Unused parameter is present because the method is used as a WP filter.
	
		if ('progress' != $destination || (defined('WP_CLI') && WP_CLI) || false === $line || false === strpos($line, 'RINFO:')) return $line;

		global $ahoibackups;

		$ahoibackups->output_to_browser($line);

		// Indicate that we have completely handled all logging needed
		return false;
	}
		
	/**
	 * Called upon the WP action wp_ajax_ahoi_savesettings. Will die().
	 */
	public function ahoi_ajax_savesettings() {
		try {
			$post_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'nonce');
			if (empty($_POST) || empty($_POST['subaction']) || 'savesettings' != $_POST['subaction'] || !isset($post_nonce) || !is_user_logged_in() || !AhoiBackups_Options::user_can_manage() || !wp_verify_nonce($post_nonce, 'ahoibackups-settings-nonce')) die('Security check');
			$post_settings = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'settings');
			if (empty($post_settings) || !is_string($post_settings)) die('Invalid data');
	
			parse_str(stripslashes($post_settings), $posted_settings);
			// We now have $posted_settings as an array
			$ahoibackups_version = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'ahoibackups_version');
			if (!empty($ahoibackups_version)) $posted_settings['ahoibackups_version'] = $ahoibackups_version;
			
			echo json_encode($this->save_settings($posted_settings));
		} catch (Exception $e) {
			$log_message = 'PHP Fatal Exception error ('.get_class($e).') has occurred during save settings. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			echo json_encode(array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			));
		} catch (Error $e) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.errorFound -- The Error class does not exist in PHP below 5.6.
			$log_message = 'PHP Fatal error ('.get_class($e).') has occurred during save settings. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			echo json_encode(array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			));
		}
		die;
	}
	
	public function ahoi_ajax_importsettings() {
		try {
			$post_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('post', 'nonce');
			if (empty($_POST) || empty($_POST['subaction']) || 'importsettings' != $_POST['subaction'] || !isset($post_nonce) || !is_user_logged_in() || !AhoiBackups_Options::user_can_manage() || !wp_verify_nonce($post_nonce, 'ahoibackups-settings-nonce')) die('Security check');
			 
			if (empty($_POST['settings']) || !is_string($_POST['settings'])) die('Invalid data');
	
			$this->import_settings($_POST);
		} catch (Exception $e) {
			$log_message = 'PHP Fatal Exception error ('.get_class($e).') has occurred during import settings. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			echo json_encode(array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			));
		} catch (Error $e) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.errorFound -- The Error class does not exist in PHP below 5.6.
			$log_message = 'PHP Fatal error ('.get_class($e).') has occurred during import settings. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			echo json_encode(array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			));
		}
	}
	
	/**
	 * This method handles the imported json settings it will convert them into a readable format for the existing save settings function, it will also update some of the options to match the new remote storage options format (Apr 2017)
	 *
	 * @param  Array $settings               - The settings from the imported json file
	 * @param  Bool  $return_instead_of_echo - Whether to return the result instead of echoing it
	 */
	public function import_settings($settings, $return_instead_of_echo = false) {
		// A bug in UD releases around 1.12.40 - 1.13.3 meant that it was saved in URL-string format, instead of JSON
		$perhaps_not_yet_parsed = json_decode(stripslashes($settings['settings']), true);

		if (!is_array($perhaps_not_yet_parsed)) {
			parse_str($perhaps_not_yet_parsed, $posted_settings);
		} else {
			$posted_settings = $perhaps_not_yet_parsed;
		}

		if (!empty($settings['ahoibackups_version'])) $posted_settings['ahoibackups_version'] = $settings['ahoibackups_version'];

		if (isset($posted_settings['updraft_googledrive']) && empty($posted_settings['updraft_googledrive']['settings'])) $posted_settings['updraft_googledrive'] = AhoiBackups_Storage_Methods_Interface::wrap_remote_storage_options($posted_settings['updraft_googledrive']);

		if ($return_instead_of_echo) {
			return $this->save_settings($posted_settings);
		} else {
			echo json_encode($this->save_settings($posted_settings));
			die;
		}
	}
	
	/**
	 * Get the part of the 'Backup Now' dialog about Google Drive
	 *
	 * @return String - HTML
	 */
	private function backup_now_remote_message() {
		if (!$this->get_active_remote_storages()) {
			/* translators: %s: link to the Settings tab */
			return sprintf(__('This backup will only be stored on your web server. You can connect Google Drive in the %s.', 'ahoibackups'), '<a href="'.esc_url($this->page_url('settings')).'">'.__('settings', 'ahoibackups').'</a>');
		}

		return '<label><input type="checkbox" id="backupnow_includecloud" checked="checked"> '.__('Send this backup to Google Drive', 'ahoibackups').'</label>';
	}

	/**
	 * This function will get a list of remote storage methods with valid connection details.
	 *
	 * @return array - List of configured remote storages.
	 */
	public function get_active_remote_storages() {
		global $ahoibackups;

		$active_instances = array();
		$services = (array) $ahoibackups->just_one($ahoibackups->get_canonical_service_list());
		$all_services = AhoiBackups_Storage_Methods_Interface::get_storage_objects_and_ids($services);

		foreach ($all_services as $method => $sinfo) {
			if (empty($sinfo['object']) || empty($sinfo['instance_settings']) || !is_callable(array($sinfo['object'], 'options_exist'))) {
				continue;
			}

			$instance_count = 1;
			foreach ($sinfo['instance_settings'] as $instance => $opt) {
				if ($sinfo['object']->options_exist($opt)) {
					$instance_count_label = (1 == $instance_count) ? '' : ' ('.$instance_count.')';
					$label = empty($opt['instance_label']) ? $sinfo['object']->get_description() . $instance_count_label : $opt['instance_label'];
					if (!isset($opt['instance_enabled'])) $opt['instance_enabled'] = 1;
					$active_instances[$instance] = array(
						'label' => $label,
						'method' => $method,
						'enabled' => !empty($opt['instance_enabled']),
					);
					$instance_count++;
				}
			}
		}

		return $active_instances;
	}
	
	/**
	 * This method works through the passed in settings array and saves the settings to the database clearing old data and setting up a return array with content to update the page via ajax
	 *
	 * @param  array $settings An array of settings taking from the admin page ready to be saved to the database
	 * @return array           An array response containing the status of the update along with content to be used to update the admin page.
	 */
	public function save_settings($settings) {

		global $ahoibackups;

		// Make sure that settings filters are registered
		AhoiBackups_Options::admin_init();

		if (isset($settings['ahoibackups_version']) && $ahoibackups->version == $settings['ahoibackups_version']) {

			$return_array = array('saved' => true);

			$relevant_keys = $ahoibackups->get_settings_keys();

			foreach ($settings as $key => $value) {

				if (in_array($key, $relevant_keys)) {
					if ('updraft_service' == $key && is_array($value)) {
						foreach ($value as $subkey => $subvalue) {
							if ('0' == $subvalue) unset($value[$subkey]);
						}
					}

					// This flag indicates that either the stored database option was changed, or that the supplied option was changed before being stored. It isn't comprehensive - it's only used to update some UI elements with invalid input.
					$updated = is_string($value) && AhoiBackups_Options::get_ahoi_option($key) != $value;

					AhoiBackups_Options::update_ahoi_option($key, $value);

					// Add information on what has changed to array to loop through to update links etc.
					// Restricting to strings for now, to prevent any unintended leakage (since this is just used for UI updating)
					if ($updated) {
						$value = AhoiBackups_Options::get_ahoi_option($key);
						if (is_string($value)) $return_array['changed'][$key] = $value;
					}
				}
			}
		} else {
			$return_array = array(
				'saved' => false,
				'error_message' => sprintf(
					/* translators: %s: Ahoi Backups version */
					__('Ahoi Backups seems to have been updated to version (%s), which is different to the version running when this settings page was loaded.', 'ahoibackups'),
					$ahoibackups->version
				).' '.__('Please reload the settings page before trying to save settings.', 'ahoibackups')
			);
		}

		// Checking for various possible messages
		$ahoi_dir = $ahoibackups->backups_dir_location(false);
		$really_is_writable = AhoiBackups_Filesystem_Functions::really_is_writable($ahoi_dir);
		$dir_info = $this->really_writable_message($really_is_writable, $ahoi_dir);
		$button_title = esc_attr(__('This button is disabled because your backup directory is not writable (see the settings).', 'ahoibackups'));

		$return_array['backup_now_message'] = $this->backup_now_remote_message();

		$return_array['backup_dir'] = array('writable' => $really_is_writable, 'message' => $dir_info, 'button_title' => $button_title);

		// Because of the single AJAX call, we need to remove the existing UD messages from the 'all_admin_notices' action
		remove_all_actions('all_admin_notices');

		// Moving from 2 to 1 ajax call
		ob_start();

		$this->setup_all_admin_notices_global();
		$this->setup_all_admin_notices_udonly();

		do_action('all_admin_notices'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- False positive: this is a core WordPress hook.

		if (!$really_is_writable) { // Check if writable
			$this->show_admin_warning_unwritable();
		}

		if ($return_array['saved']) { //
			$this->show_admin_warning(__('Your settings have been saved.', 'ahoibackups'), 'success');
		} else {
			if (isset($return_array['error_message'])) {
				$this->show_admin_warning($return_array['error_message'], 'error');
			} else {
				$this->show_admin_warning(__('Your settings failed to save.', 'ahoibackups').' '.__('Please refresh the settings page and try again', 'ahoibackups'), 'error');
			}
		}

		$messages_output = ob_get_contents();

		ob_clean();

		// Backup schedule output
		$this->next_scheduled_backups_output('line');

		$scheduled_output = ob_get_clean();

		$return_array['messages'] = $messages_output;
		$return_array['scheduled'] = $scheduled_output;
		$return_array['files_scheduled'] = $this->next_scheduled_files_backups_output(true);
		$return_array['database_scheduled'] = $this->next_scheduled_database_backups_output(true);


		// Add the updated options to the return message, so we can update on screen
		return $return_array;

	}

	/**
	 * A method to remove Ahoi Backups settings from the options table.
	 *
	 * The default settings are put back in place.
	 */
	public function wipe_settings() {
		
		global $ahoibackups;

		$settings = $ahoibackups->get_settings_keys();

		foreach ($settings as $s) AhoiBackups_Options::delete_ahoi_option($s);

		if (is_multisite()) $ahoibackups->wipe_state_data(true, 'sitemeta');
		$ahoibackups->wipe_state_data(true);

		$site_options = array('updraft_oneshotnonce');
		foreach ($site_options as $s) delete_site_option($s);

		ahoibackups_set_up_settings();
	}

	/**
	 * This will return all the details for raw backup and file list, in HTML format
	 *
	 * @param Boolean $no_pre_tags - if set, then <pre></pre> tags will be removed from the output
	 *
	 * @return String
	 */
	public function show_raw_backups($no_pre_tags = false) {
		global $ahoibackups;
		
		$response = array();
		
		$response['html'] = '<h3 id="ahoi-debuginfo-rawbackups">'.__('Known backups (raw)', 'ahoibackups').'</h3><pre>';
		ob_start();
		$history = AhoiBackups_Backup_History::get_history();
		var_dump($history); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_dump -- we use the var_dump() to show the raw backup list in the advanced tools.
		$response["html"] .= ob_get_clean();
		$response['html'] .= '</pre>';

		$response['html'] .= '<h3 id="ahoi-debuginfo-files">'.__('Files', 'ahoibackups').'</h3><pre>';
		$ahoi_dir = $ahoibackups->backups_dir_location();
		$raw_output = array();
		$d = dir($ahoi_dir);
		while (false !== ($entry = $d->read())) {
			$fp = $ahoi_dir.'/'.$entry;
			$mtime = filemtime($fp);
			if (is_dir($fp)) {
				$size = '       d';
			} elseif (is_link($fp)) {
				$size = '       l';
			} elseif (is_file($fp)) {
				$size = sprintf("%8.1f", round(filesize($fp)/1024, 1)).' '.gmdate('r', $mtime);
			} else {
				$size = '       ?';
			}
			if (preg_match('/^log\.(.*)\.txt$/', $entry, $lmatch)) $entry = '<a target="_top" href="?action=downloadlog&amp;page=ahoibackups&amp;ahoibackups_backup_nonce='.htmlspecialchars($lmatch[1]).'">'.$entry.'</a>';
			$raw_output[$mtime] = empty($raw_output[$mtime]) ? sprintf("%s %s\n", $size, $entry) : $raw_output[$mtime].sprintf("%s %s\n", $size, $entry);
		}
		@$d->close();// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the method.
		krsort($raw_output, SORT_NUMERIC);

		foreach ($raw_output as $line) {
			$response['html'] .= $line;
		}

		$response['html'] .= '</pre>';

		$response['html'] .= '<h3 id="ahoi-debuginfo-options">'.__('Options (raw)', 'ahoibackups').'</h3>';
		$opts = $ahoibackups->get_settings_keys();
		asort($opts);
		// <tr><th>'.__('Key', 'ahoibackups').'</th><th>'.__('Value', 'ahoibackups').'</th></tr>
		$response['html'] .= '<table><thead></thead><tbody>';
		foreach ($opts as $opt) {
			$response['html'] .= '<tr><td>'.htmlspecialchars($opt).'</td><td>'.htmlspecialchars(print_r('updraft_googledrive' === $opt ? '***' : AhoiBackups_Options::get_ahoi_option($opt), true)).'</td></tr>';
		}
		
		$response['html'] .= '</tbody></table>';

		ob_start();
		do_action('ahoibackups_showrawinfo');
		$response['html'] .= ob_get_clean();

		if (true == $no_pre_tags) {
			$response['html'] = str_replace('<pre>', '', $response['html']);
			$response['html'] = str_replace('</pre>', '', $response['html']);
		}

		return $response;
	}

	/**
	 * Enqueue JSTree JavaScript and CSS, taking into account whether it is already enqueued, and current debug settings
	 */
	public function enqueue_jstree() {
		global $ahoibackups;

		static $already_enqueued = false;
		if ($already_enqueued) return;
		
		$already_enqueued = true;
		$jstree_enqueue_version = $ahoibackups->use_unminified_scripts() ? '3.3.12-rc.0'.'.'.time() : '3.3.12-rc.0';
		$min_or_not = $ahoibackups->use_unminified_scripts() ? '' : '.min';
		
		wp_enqueue_script('jstree', AHOIBACKUPS_URL.'/includes/jstree/jstree'.$min_or_not.'.js', array('jquery'), $jstree_enqueue_version, false);
		wp_enqueue_style('jstree', AHOIBACKUPS_URL.'/includes/jstree/themes/default/style'.$min_or_not.'.css', array(), $jstree_enqueue_version);
	}
	
	/**
	 * Detects byte-order mark at the start of common files and change waning message texts
	 *
	 * @return string|boolean BOM warning text or false if not bom characters detected
	 */
	public function get_bom_warning_text() {
		$files_to_check = array(
			ABSPATH.'wp-config.php',
			get_template_directory().DIRECTORY_SEPARATOR.'functions.php',
		);
		if (is_child_theme()) {
			$files_to_check[] = get_stylesheet_directory().DIRECTORY_SEPARATOR.'functions.php';
		}
		$corrupted_files = array();
		foreach ($files_to_check as $file) {
			if (!file_exists($file)) continue;
			if (false === ($fp = fopen($file, 'r'))) continue;
			if (false === ($file_data = fread($fp, 8192)));
			fclose($fp);
			$substr_file_data = array();
			for ($substr_length = 2; $substr_length <= 5; $substr_length++) {
				$substr_file_data[$substr_length] = substr($file_data, 0, $substr_length);
			}
			// Detect UTF-7, UTF-8, UTF-16 (BE), UTF-16 (LE), UTF-32 (BE) & UTF-32 (LE) Byte order marks (BOM)
			$bom_decimal_representations = array(
				array(43, 47, 118, 56), // UTF-7 (Hexadecimal: 2B 2F 76 38)
				array(43, 47, 118, 57), // UTF-7 (Hexadecimal: 2B 2F 76 39)
				array(43, 47, 118, 43), // UTF-7 (Hexadecimal: 2B 2F 76 2B)
				array(43, 47, 118, 47), // UTF-7 (Hexadecimal: 2B 2F 76 2F)
				array(43, 47, 118, 56, 45), // UTF-7 (Hexadecimal: 2B 2F 76 38 2D)
				array(239, 187, 191), // UTF-8 (Hexadecimal: 2B 2F 76 38 2D)
				array(254, 255), // UTF-16 (BE) (Hexadecimal: FE FF)
				array(255, 254), // UTF-16 (LE) (Hexadecimal: FF FE)
				array(0, 0, 254, 255), // UTF-32 (BE) (Hexadecimal: 00 00 FE FF)
				array(255, 254, 0, 0), // UTF-32 (LE) (Hexadecimal: FF FE 00 00)
			);
			foreach ($bom_decimal_representations as $bom_decimal_representation) {
				$no_of_chars = count($bom_decimal_representation);
				array_unshift($bom_decimal_representation, 'C*');
				$binary = call_user_func_array('pack', $bom_decimal_representation);
				if ($binary == $substr_file_data[$no_of_chars]) {
					$corrupted_files[] = $file;
					break;
				}
			}
		}
		if (empty($corrupted_files)) {
			return false;
		} else {
			$corrupted_files_count = count($corrupted_files);
			return '<strong>'.__('Warning', 'ahoibackups').':</strong> '.
			/* translators: %s: List of corrupted files */
			sprintf(_n('The file %s has a "byte order mark" (BOM) at its beginning.', 'The files %s have a "byte order mark" (BOM) at their beginning.', $corrupted_files_count, 'ahoibackups'), '<strong>'.implode('</strong>, <strong>', $corrupted_files).'</strong>');
		}
	}

	/**
	 * Receive Heartbeat data and respond.
	 *
	 * Processes data received via a Heartbeat request, and returns additional data to pass back to the front end.
	 *
	 * @param array $response - Heartbeat response data to pass back to front end.
	 * @param array $data     - Data received from the front end (unslashed).
	 */
	public function process_status_in_heartbeat($response, $data) {
		
		if (!AhoiBackups_Options::user_can_manage() || !is_array($response) || empty($data['ahoibackups'])) return $response;
		
		try {
			$response['ahoibackups'] = $this->get_activejobs_list(AhoiBackups_Manipulation_Functions::wp_unslash($data['ahoibackups']));
		} catch (Exception $e) {
			$log_message = 'PHP Fatal Exception error ('.get_class($e).') has occurred during get active job list. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			$response['ahoibackups'] = array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			);
		} catch (Error $e) { // phpcs:ignore PHPCompatibility.Classes.NewClasses.errorFound -- The Error class does not exist in PHP below 5.6.
			$log_message = 'PHP Fatal error ('.get_class($e).') has occurred during get active job list. Error Message: '.$e->getMessage().' (Code: '.$e->getCode().', line '.$e->getLine().' in '.$e->getFile().')';
			AhoiBackups_Manipulation_Functions::error_log($log_message);
			$response['ahoibackups'] = array(
				'fatal_error' => true,
				'fatal_error_message' => $log_message
			);
		}

		if (isset($data['ahoibackups']['ahoi_credentialtest_nonce'])) {
			if (!wp_verify_nonce($data['ahoibackups']['ahoi_credentialtest_nonce'], 'ahoibackups-credentialtest-nonce')) {
				$response['ahoibackups']['ahoi_credentialtest_nonce'] = wp_create_nonce('ahoibackups-credentialtest-nonce');
			}
		}

		$response['ahoibackups']['time_now'] = get_date_from_gmt(gmdate('Y-m-d H:i:s'), 'D, F j, Y H:i');

		return $response;
	}

	/**
	 * Find out if the current request is a backup download request, and proceed with the download if it is
	 */
	public function maybe_download_backup_from_email() {
		global $pagenow;
		$page = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'page');
		$action = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'action');
		if (AhoiBackups_Options::user_can_manage() && (!defined('DOING_AJAX') || !DOING_AJAX) && AhoiBackups_Options::admin_page() === $pagenow && isset($page) && 'ahoibackups' === $page && isset($action) && 'ahoi_download_backup' === $action) {
			$findex = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'findex');
			$findexes = empty($findex) ? array(0) : $findex;
			$request_timestamp = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'timestamp');
			$timestamp = empty($request_timestamp) ? '' : $request_timestamp;
			$request_nonce = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'nonce');
			$nonce = empty($request_nonce) ? '' : $request_nonce;
			$request_type = AhoiBackups_Manipulation_Functions::fetch_superglobal('request', 'type');
			$type = empty($request_type) ? '' : $request_type;
			if (empty($timestamp) || empty($nonce) || empty($type)) wp_die(esc_html__('The download link is broken, you may have clicked the link from untrusted source', 'ahoibackups'), '', array('back_link' => true));
			$backup_history = AhoiBackups_Backup_History::get_history();
			if (!isset($backup_history[$timestamp]['nonce']) || $backup_history[$timestamp]['nonce'] !== $nonce) wp_die(esc_html__("The download link is broken or the backup file is no longer available", 'ahoibackups'), '', array('back_link' => true));
			$this->do_ahoi_download_backup($findexes, $type, $timestamp, 2, false, '');
			exit; // we don't need anything else but an exit
		}
	}

	/**
	 * Allow HTML input elements on the unfinished restoration dialog ensuring the HTML form element doesn't get stripped during the call of wp_kses_post
	 *
	 * @param Array $allowed_html Allowed HTML elements
	 * @return Array The filtered allowed HTML elements
	 */
	public function kses_allow_input_tags_on_unfinished_restoration_dialog($allowed_html) {
		if (!isset($allowed_html['input'])) $allowed_html['input'] = array();
		$allowed_html['input']['type'] = true;
		$allowed_html['input']['name'] = true;
		$allowed_html['input']['value'] = true;
		$allowed_html['input']['id'] = true;
		return $allowed_html;
	}

	/**
	 * Returns an array of allowed HTML tags and their attributes for sanitization purposes.
	 *
	 * This function defines a set of HTML tags and attributes that are considered safe
	 * and can be used in specific contexts. The attributes are defined for each tag
	 * to ensure only the intended attributes are allowed.
	 *
	 * @return array<string, array<string, bool>> An associative array where the keys are HTML tag names
	 *                                            and the values are arrays of allowed attributes for
	 *                                            each tag. The attribute arrays use attribute names
	 *                                            as keys and `true` as the value to indicate the attribute
	 *                                            is allowed.
	 */
	public function kses_allow_tags() {
		return array(
			'div' => array(
				'id' => true,
				'class' => true,
				'style' => true,
			),
			'h3' => array(
				'style' => true,
			),
			'input' => array(
				'id' => true,
				'class' => true,
				'type' => true,
				'name' => true,
				'value' => true,
				'checked' => true,
				'style' => true,
				'min' => true,
				'step' => true,
				'title' => true,
				'id' => true,
				'placeholder' => true,
				'disabled' => true,
				'readonly' => true,
				'required' => true,
				'maxlength' => true,
				'max' => true,
				'pattern' => true,
				'size' => true,
				'data-*' => true,
				'tabindex' => true,
				'autocomplete' => true,
				'autofocus' => true,
				'width' => true,
				'height' => true,
			),
			'select' => array(
				'id' => true,
				'class' => true,
				'name' => true,
				'value' => true,
				'style' => true,
			),
			'option' => array(
				'value' => true,
				'selected' => true,
			),
			'label' => array(
				'id' => true,
				'class' => true,
				'style' => true,
				'for' => true,
			),
			'br' => array(),
			'em' => array(),
			'strong' => array(),
			'a' => array(
				'id' => true,
				'class' => true,
				'style' => true,
				'href' => true,
				'target' => true,
				'onclick' => true,
				'data-type' => true,
				'data-incremental' => true,
			),
			'span' => array(
				'id' => true,
				'class' => true,
				'style' => true,
			),
			'img' => array(
				'id' => true,
				'class' => true,
				'style' => true,
				'src' => true,
				'width' => true,
				'height' => true,
				'alt' => true,
			),
			'p' => array(
				'id' => true,
				'class' => true,
				'style' => true,
			),
		);
	}

	/**
	 * Print the unfinished restoration dialog scripts
	 */
	public function print_unfinished_restoration_dialog_scripts() {
		?>
	<script>
		jQuery(function($) {
			$('.show_admin_restore_in_progress_notice').on('click', 'button#ahoi_restore_abort', function(e) {
				e.preventDefault();
				jQuery('#ahoi_restore_continue_action').val('ahoi_restore_abort');
				jQuery(this).parent('form').trigger('submit');
			});
		});
	</script>
		<?php
	}

}
