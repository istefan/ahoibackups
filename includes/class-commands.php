<?php

if (!defined('ABSPATH')) die('No direct access allowed');

/*
	- A container for all the remote commands implemented. Commands map exactly onto method names (and hence this class should not implement anything else, beyond the constructor, and private methods)
	- Return format is either to return data (boolean, string, array), or an WP_Error object
	Commands are not allowed to begin with an underscore. So, any private methods can be prefixed with an underscore.
	TODO: Many of these just verify input, and then call back into a relevant method in AhoiBackups_Admin. Once all commands have been ported over to go via this class, those methods in AhoiBackups_Admin can generally be folded into the relevant method in here, and removed from AhoiBackups_Admin. (Since this class is intended to become the official way of performing actions). As a bonus, we then won't need so much _load_ud(_admin) boilerplate.
*/

if (class_exists('AhoiBackups_Commands')) return;

class AhoiBackups_Commands {

	private $_uc_helper;

	/**
	 * Constructor
	 *
	 * @param Class $uc_helper The 'helper' needs to provide the method _ahoibackups_background_operation_started
	 */
	public function __construct($uc_helper) {
		$this->_uc_helper = $uc_helper;
	}

	public function get_download_status($items) {
		// load global ahoibackups and admin
		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');
	
		if (!is_array($items)) $items = array();

		return $ahoibackups_admin->get_download_statuses($items);
	
	}
	
	/**
	 * Begin a download process
	 *
	 * @param Array $downloader_params - download parameters (findex, type, timestamp, stage)
	 *
	 * @return Array - as from AhoiBackups_Admin::do_ahoi_download_backup() (with 'request' key added, with value $downloader_params)
	 */
	public function downloader($downloader_params) {

		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');
	
		$findex = $downloader_params['findex'];
		$type = $downloader_params['type'];
		$timestamp = $downloader_params['timestamp'];
		// Valid stages: 2='spool the data'|'delete'='delete local copy'|anything else='make sure it is present'
		$stage = empty($downloader_params['stage']) ? false : $downloader_params['stage'];
	
		// This may, or may not, return, depending upon whether the files are already downloaded
		// The response is usually an array with key 'result', and values deleted|downloaded|needs_download|download_failed
		$response = $ahoibackups_admin->do_ahoi_download_backup($findex, $type, $timestamp, $stage, array($this->_uc_helper, '_ahoibackups_background_operation_started'));
	
		if (is_array($response)) {
			$response['request'] = $downloader_params;
		}
	
		return $response;
	}
	
	/**
	 * Perform a backup
	 *
	 * @param Array $params
	 *
	 * @uses die()
	 *
	 * @return WP_Error - or, may die()
	 */
	public function backupnow($params) {
		
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		$background_operation_started_method_name = empty($params['background_operation_started_method_name']) ? '_ahoibackups_background_operation_started' : $params['background_operation_started_method_name'];
		$ahoibackups_admin->request_backupnow($params, array($this->_uc_helper, $background_operation_started_method_name));
		
		// Control returns when the backup finished; but, the browser connection should have been closed before
		die;
	}
	
	/**
	 * Mark a backup as "do not delete"
	 *
	 * @param array $params this is an array of parameters sent via ajax it can include the following:
	 * backup_key - Integer - backup timestamp
	 * always_keep - Boolean - "Always keep" value
	 * @return array which contains rawbackup html
	 */
	public function always_keep_this_backup($params) {
		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');
		$backup_key = $params['backup_key'];
		$backup_history = AhoiBackups_Backup_History::get_history();
		if (empty($params['always_keep'])) {
			unset($backup_history[$backup_key]['always_keep']);
		} else {
			$backup_history[$backup_key]['always_keep'] = true;
		}
		AhoiBackups_Backup_History::save_history($backup_history);
		$nonce = $backup_history[$backup_key]['nonce'];
		$rawbackup = $ahoibackups_admin->raw_backup_info($backup_history, $backup_key, $nonce);
		return array(
			'rawbackup' => html_entity_decode($rawbackup),
		);
	}

	/**
	 * Function to retrieve raw backup history given a timestamp and nonce
	 *
	 * @param Array $data - Data parameter; keys: timestamp, nonce
	 *
	 * @return Array - An array that contains the raw backup history
	 */
	public function rawbackup_history($data) {
		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');

		$history = AhoiBackups_Backup_History::get_history();

		$rawbackup = $ahoibackups_admin->raw_backup_info($history, $data['timestamp'], $data['nonce'], null);

		return array(
			'rawbackup' => html_entity_decode($rawbackup),
		);
	}

	private function _load_ud() {
		global $ahoibackups;
		return is_a($ahoibackups, 'AhoiBackups') ? $ahoibackups : false;
	}
	
	private function _load_ud_admin() {
		if (!defined('AHOIBACKUPS_DIR') || !is_file(AHOIBACKUPS_DIR.'/admin.php')) return false;
		ahoi_try_include_file('admin.php', 'include_once');
		global $ahoibackups_admin;
		return $ahoibackups_admin;
	}
	
	public function get_log($job_id = '') {

		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');
	
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		if ('' != $job_id && !preg_match("/^[0-9a-f]{12}$/", $job_id)) return new WP_Error('ahoibackups_permission_invalid_jobid');
		
		return $ahoibackups_admin->fetch_log($job_id);
	
	}
	
	public function activejobs_delete($job_id) {
	
		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');

		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		return $ahoibackups_admin->activejobs_delete((string) $job_id);

	}
	
	public function deleteset($what) {
	
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Unused variable is for future use.

		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');
	
		$results = $ahoibackups_admin->delete_set($what);
	
		$backup_history = AhoiBackups_Backup_History::get_history();
	
		$results['history'] = AhoiBackups_Backup_History::existing_backup_table($backup_history);

		$results['backupnow_file_entities'] = apply_filters('ahoibackups_backupnow_file_entities', array());
		$results['modal_afterfileoptions'] = apply_filters('ahoi_backupnow_modal_afterfileoptions', '', '');
		
		$results['count_backups'] = count($backup_history);

		return $results;
	
	}
	
	/**
	 * Slightly misnamed - this doesn't always rescan, but it does always return the history status (possibly after a rescan)
	 *
	 * @param  Array|String $data - with keys 'operation' and 'debug'; or, if a string (backwards compatibility), just the value of the 'operation' key (with debug assumed as 0)
	 *
	 * @return Array - returns an array of history statuses
	 */
	public function rescan($data) {

		if (false === ($ahoibackups_admin = $this->_load_ud_admin())) return new WP_Error('no_ahoibackups');
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');
		
		$backup_count = 0;

		if (is_array($data)) {
			$operation = empty($data['operation']) ? '' : $data['operation'];
			$debug = !empty($data['debug']);
			$backup_count = empty($data['backup_count']) ? 0 : $data['backup_count'];
		} else {
			$operation = $data;
			$debug = false;
		}
	
		$remotescan = ('remotescan' == $operation);
		$rescan = ($remotescan || 'rescan' == $operation);
		
		$history_status = $ahoibackups_admin->get_history_status($rescan, $remotescan, $debug, $backup_count);
		$history_status['backupnow_file_entities'] = apply_filters('ahoibackups_backupnow_file_entities', array());
		$history_status['modal_afterfileoptions'] = apply_filters('ahoi_backupnow_modal_afterfileoptions', '', '');

		return $history_status;
		
	}
	
	/**
	 * A handler method to call the Ahoi Backups admin save settings method. It will check if the settings passed to it are in the format of a string if so it converts it to an array otherwise just pass the array
	 *
	 * @param  String/Array $settings Settings to be saved to Ahoi Backups either in the form of a string ready to be converted to an array or already an array ready to be passed to the save settings function in Ahoi Backups.
	 * @return Array An Array response to be sent back
	 */
	public function save_settings($settings) {
	
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Unused variable is for future use.
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		if (!empty($settings)) {

			if (is_string($settings)) {
				parse_str($settings, $settings_as_array);
			} elseif (is_array($settings)) {
				$settings_as_array = $settings;
			} else {
				return new WP_Error('invalid_settings');
			}
		}
		
		$results = $ahoibackups_admin->save_settings($settings_as_array);

		return $results;
	
	}
	
	/**
	 * Get an HTML fragment
	 *
	 * @param String|Array $fragment - what fragment to fetch. If an array, the fragment identifier is in 'fragment' (and 'data' is associated data)
	 *
	 * @return Array|WP_Error
	 */
	public function get_fragment($fragment) {
	
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		if (is_array($fragment)) {
			$data = $fragment['data'];
			$fragment = $fragment['fragment'];
		}
		
		$error = false;
		
		switch ($fragment) {
		
			case 'last_backup_html':
					$output = $ahoibackups_admin->last_backup_html();
				break;
			
			case 'disk_usage':
				$output = AhoiBackups_Filesystem_Functions::get_disk_space_used($data);
				break;
			default:
				// We just return a code - translation is done on the other side
				$output = 'ahoi_get_fragment_could_not_return';
				$error = true;
				break;
		}
		
		if (!$error) {
			return array(
				'output' => $output,
			);
		} else {
			return new WP_Error('get_fragment_error', '', $output);
		}
		
	}
	
	/**
	 * This function will add some needed filters in order to be able to send a local backup to remote storage it will then boot the backup process.
	 *
	 * @param array $data - data sent from the front end, it includes the backup timestamp and nonce
	 *
	 * @return array      - the response to be sent back to the front end
	 */
	public function upload_local_backup($data) {
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');
		
		add_filter('ahoibackups_initial_jobdata', array($ahoibackups_admin, 'upload_local_backup_jobdata'), 10, 3);
		add_filter('ahoibackups_get_backup_file_basename_from_time', array($ahoibackups_admin, 'upload_local_backup_name'), 10, 3);
		
		$background_operation_started_method_name = empty($data['background_operation_started_method_name']) ? '_ahoibackups_background_operation_started' : $data['background_operation_started_method_name'];

		$msg = array(
			'nonce' => $data['use_nonce'],
			'm' => apply_filters('ahoibackups_backupnow_start_message', '<strong>'.__('Start backup', 'ahoibackups').':</strong> '.htmlspecialchars(__('OK.', 'ahoibackups').' '.__('You should soon see activity in the "Last log message" field below.', 'ahoibackups')), $data['use_nonce'])
		);

		$close_connection_callable = array($this->_uc_helper, $background_operation_started_method_name);

		if (is_callable($close_connection_callable)) {
			call_user_func($close_connection_callable, $msg);
		} else {
			$ahoibackups->close_browser_connection(json_encode($msg));
		}

		do_action('updraft_backupnow_backup_all', apply_filters('ahoi_backupnow_options', $data, array()));

		// Control returns when the backup finished; but, the browser connection should have been closed before
		die;
	}

	/**
	 * This function will get the restore resume notice
	 *
	 * @param array $params - the parameters for the call
	 *
	 * @return array|WP_Error - the response array that includes the restore resume notice
	 */
	public function get_restore_resume_notice($params) {
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Unused variable is for future use.
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		$job_id = empty($params['job_id']) ? '' : $params['job_id'];

		$response = array(
			'status' => 'success',
		);

		if (empty($job_id)) return new WP_Error('missing_parameter', 'Missing parameters.');

		$html = $ahoibackups_admin->get_restore_resume_notice($job_id);

		if (is_wp_error($html)) return $html;

		$response['html'] = $html;

		return $response;
	}

	/**
	 * This function will add updraft_dismiss_admin_warning_litespeed option to hide litespeed admin warning after dismissed
	 *
	 * @return array - an empty array
	 */
	public function dismiss_admin_warning_litespeed() {
		AhoiBackups_Options::update_ahoi_option('updraft_dismiss_admin_warning_litespeed', true);
		return array();
	}
	
	/**
	 * This function will add updraft_dismiss_admin_warning_pclzip option to hide pclzip admin warning after dismissed
	 *
	 * @return array - an empty array
	 */
	public function dismiss_admin_warning_pclzip() {
		AhoiBackups_Options::update_ahoi_option('updraft_dismiss_admin_warning_pclzip', true);
		return array();
	}

	/**
	 * This function is for importing settings via RPC
	 *
	 * @param  Array $settings - The settings data to be imported
	 * @return Array An Array response to be sent back
	 */
	public function import_settings($settings) {
		if (false === ($ahoibackups_admin = $this->_load_ud_admin()) || false === ($ahoibackups = $this->_load_ud())) return new WP_Error('no_ahoibackups');
		
		if (!AhoiBackups_Options::user_can_manage()) return new WP_Error('ahoibackups_permission_denied');

		if (empty($settings) || !is_array($settings)) {
			return new WP_Error('invalid_settings', 'Invalid settings data provided');
		}

		try {
			$result = $ahoibackups_admin->import_settings($settings, true);

			if (is_array($result)) {
				if (isset($result['saved']) && !$result['saved'] && !empty($result['error_message'])) {
					return new WP_Error('import_failed', $result['error_message']);
				}
				
				return $result;
			} else {
				return new WP_Error('unexpected_response', 'Unexpected response format from import_settings');
			}
		} catch (Exception $e) {
			return new WP_Error('import_failed', $e->getMessage());
		}
	}

}
