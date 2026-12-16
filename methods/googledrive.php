<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fgets, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.file_system_operations_fputs, WordPress.WP.AlternativeFunctions.file_system_operations_is_writeable, WordPress.WP.AlternativeFunctions.file_system_operations_chown, WordPress.WP.AlternativeFunctions.file_system_operations_chgrp, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Native PHP fileystem function is used for direct control and performance because it can bypass additional layers of abstraction so that no overhead from the WordPress filesystem API's internal handling
if (!defined('ABSPATH')) die('No direct access allowed');

// Converted to multi-options (Feb 2017-) and previous options conversion removed: Yes

if (!class_exists('AhoiBackups_BackupModule')) ahoi_try_include_file('methods/backup-module.php', 'require_once');

class AhoiBackups_BackupModule_googledrive extends AhoiBackups_BackupModule {

	/**
	 * The folder in Google Drive which is used if the user does not choose another one
	 */
	const DEFAULT_FOLDER = 'Ahoi Backups';

	const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

	const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	const SCOPE = 'https://www.googleapis.com/auth/drive.file';

	private $client;

	/**
	 * The number of seconds for which the current access token is valid
	 *
	 * @var Integer
	 */
	private $token_lifetime = 3600;

	private $ids_from_paths = array();

	private $multi_directories = array();
	
	private $registered_prune = array();

	/**
	 * Input and option field mappings with default values and supported contexts.
	 *
	 * "parentid" is deprecated since April 2014; it should not be in the default options
	 * (its presence is used to detect an upgraded-from-previous-SDK situation).
	 * For the same reason, 'folder' is also unset;
	 * which enables us to know whether new-style settings have ever been set.
	 *
	 * @var array
	 */
	protected $input_option_field_mappings = array(
		'clientid' => array(
			'default_value' => '',
			'contexts' => array('option'),
		),
		'secret' => array(
			'default_value' => '',
			'contexts' => array('option'),
		),
		'token' => array(
			'default_value' => '',
			'contexts' => array('option'),
		),
		'folder' => array(
			'default_value' => self::DEFAULT_FOLDER,
			'contexts' => array('input'),
		),
	);

	/**
	 * Handles the requests for connecting and disconnecting, and the one with which Google sends the user back. The caller has checked the user's capabilities.
	 */
	public function action_auth() {
		$state = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'state');
		$request = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'ahoibackups_googledriveauth');

		if (isset($state)) {
			$parts = explode(':', $state);
			if ('token' === $parts[0] && isset($parts[2]) && wp_verify_nonce($parts[2], 'ahoibackups_googledrive_state')) {
				$this->gdrive_auth_token();
			} elseif ('success' === $parts[0]) {
				add_action('all_admin_notices', array($this, 'show_authed_admin_success'));
			} else {
				$this->return_to_settings(__('The reply from Google could not be verified.', 'ahoibackups').' '.__('Please try to connect again.', 'ahoibackups'));
			}
		} elseif ('doit' === $request) {
			$this->action_authenticate_storage();
		} elseif ('deauth' === $request) {
			$this->action_deauthenticate_storage();
		}
	}

	/**
	 * Go back to the settings tab, and stop
	 *
	 * @param String $error - an error message to show there
	 */
	private function return_to_settings($error = '') {
		$url = AhoiBackups_Options::admin_page_url().'?page=ahoibackups&tab=settings';
		if ('' !== $error) $url .= '&error='.rawurlencode($error);
		wp_safe_redirect($url);
		exit;
	}

	/**
	 * Get the URL which starts (or repeats) the authorisation
	 *
	 * @param String $instance_id
	 *
	 * @return String
	 */
	public function get_connect_url($instance_id) {
		return $this->get_action_url($instance_id, 'doit', 'storage_auth_nonce');
	}

	/**
	 * Get the URL which revokes the authorisation
	 *
	 * @param String $instance_id
	 *
	 * @return String
	 */
	public function get_disconnect_url($instance_id) {
		return $this->get_action_url($instance_id, 'deauth', $this->get_id().'_deauth_nonce');
	}

	/**
	 * Build the URL for one of the actions handled by action_auth()
	 *
	 * @param String $instance_id
	 * @param String $request      - 'doit' or 'deauth'
	 * @param String $nonce_action
	 *
	 * @return String
	 */
	private function get_action_url($instance_id, $request, $nonce_action) {
		return add_query_arg(
			array(
				'page' => 'ahoibackups',
				'tab' => 'settings',
				'ahoibackups_googledriveauth' => $request,
				'ahoibackups_instance' => $instance_id,
				'nonce' => wp_create_nonce($nonce_action),
			),
			$this->redirect_uri()
		);
	}

	/**
	 * This method overrides the parent method and lists the supported features of this remote storage option.
	 *
	 * @return Array - an array of supported features (any features not mentioned are asuumed to not be supported)
	 */
	public function get_supported_features() {
		// This options format is handled via only accessing options via $this->get_options()
		return array('multi_options', 'multi_storage');
	}

	/**
	 * Check whether options have been set up by the user, or not
	 *
	 * @param Array $opts - the potential options
	 *
	 * @return Boolean
	 */
	public function options_exist($opts) {
		if (is_array($opts) && !empty($opts['token'])) return true;
		return false;
	}

	/**
	 * Get the Google folder ID for the root of the drive
	 *
	 * @return String|Integer
	 */
	private function root_id() {
		return $this->get_storage()->about->get()->getRootFolderId();
	}

	/**
	 * Get folder id from path
	 *
	 * @param String  $path		   folder path
	 * @param Boolean $one_only	   if false, then will be returned as a list (Google Drive allows multiple entities with the same name)
	 * @param Integer $retry_count how many times to retry upon a network failure
	 *
	 * @return Array|String|Integer|Boolean internal id of the Google Drive folder (or list of them if $one_only was false), or false upon failure
	 */
	public function id_from_path($path, $one_only = true, $retry_count = 3) {
		$storage = $this->get_storage();

		try {

			while ('/' == substr($path, 0, 1)) {
				$path = substr($path, 1);
			}

			$cache_key = empty($path) ? '/' : ($one_only ? $path : 'multi:'.$path);
			if (isset($this->ids_from_paths[$this->get_instance_id()][$cache_key])) return $this->ids_from_paths[$this->get_instance_id()][$cache_key];

			$current_parent_id = $this->root_id();
			$current_path = '/';

			if (!empty($path)) {
				$nodes = explode('/', $path);
				foreach ($nodes as $element) {
					$found = array();
					$sub_items = $this->get_subitems($current_parent_id, 'dir', $element);

					foreach ($sub_items as $item) {
						try {
							if ($item->getTitle() == $element) {
								$current_path .= $element.'/';
								$current_parent_id = $item->getId();
								$found[$current_parent_id] = strtotime($item->getCreatedDate());
							}
						} catch (Exception $e) {
							$this->log("id_from_path: exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
						}
					}
					
					if (count($found) > 1) {
						asort($found);
						reset($found);
						$current_parent_id = key($found);
					} elseif (empty($found)) {
						$ref = new Ahoi_Google_Service_Drive_ParentReference;
						$ref->setId($current_parent_id);
						$dir = new Ahoi_Google_Service_Drive_DriveFile();
						$dir->setMimeType('application/vnd.google-apps.folder');
						$dir->setParents(array($ref));
						$dir->setTitle($element);
						$this->log('creating path: '.$current_path.$element);
						$dir = $storage->files->insert(
							$dir,
							array('mimeType' => 'application/vnd.google-apps.folder')
						);
						$current_path .= $element.'/';
						$current_parent_id = $dir->getId();
					}
				}
			}

			if (empty($this->ids_from_paths[$this->get_instance_id()])) $this->ids_from_paths[$this->get_instance_id()] = array();
			$this->ids_from_paths[$this->get_instance_id()][$cache_key] = ($one_only || empty($found) || 1 == count($found)) ? $current_parent_id : $found;

			return $this->ids_from_paths[$this->get_instance_id()][$cache_key];

		} catch (Exception $e) {
			$msg = $e->getMessage();
			$this->log("id_from_path failure: exception (".get_class($e)."): ".$msg.' (line: '.$e->getLine().', file: '.$e->getFile().')');
			if (is_a($e, 'Ahoi_Google_Service_Exception') && false !== strpos($msg, 'Invalid json in service response') && function_exists('mb_strpos')) {
				// Aug 2015: saw a case where the gzip-encoding was not removed from the result
				// https://stackoverflow.com/questions/10975775/how-to-determine-if-a-string-was-compressed
				// @codingStandardsIgnoreLine
				$is_gzip = (false !== mb_strpos($msg, "\x1f\x8b\x08")); // phpcs:ignore PHPCompatibility.ParameterValues.NewIconvMbstringCharsetDefault.NotSet -- using the default encoding for the mb_strpos() function.
				if ($is_gzip) $this->log("Error: Response appears to be gzip-encoded still; something is broken in the client HTTP stack, and you should define AHOIBACKUPS_GOOGLEDRIVE_DISABLEGZIP as true in your wp-config.php to overcome this.");
			}
			$retry_count--;
			$this->log("id_from_path: retry ($retry_count)");
			if ($retry_count > 0) {
				$delay_in_seconds = defined('AHOIBACKUPS_GOOGLE_DRIVE_GET_FOLDER_ID_SECOND_RETRY_DELAY') ? AHOIBACKUPS_GOOGLE_DRIVE_GET_FOLDER_ID_SECOND_RETRY_DELAY : 5-$retry_count;
				sleep($delay_in_seconds);
				return $this->id_from_path($path, $one_only, $retry_count);
			}
			return false;
		}
	}

	/**
	 * Runs upon the WP action ahoibackups_prune_retained_backups_finished
	 */
	public function prune_retained_backups_finished() {
		if (empty($this->multi_directories[$this->get_instance_id()]) || count($this->multi_directories[$this->get_instance_id()]) < 2) return;
		$storage = $this->bootstrap();
		if (false == $storage || is_wp_error($storage)) return;
		foreach (array_keys($this->multi_directories[$this->get_instance_id()]) as $drive_id) {
			if (!isset($oldest_reference)) {// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable -- The variable is defined below.
				$oldest_id = $drive_id;
				$oldest_reference = new Ahoi_Google_Service_Drive_ParentReference;
				$oldest_reference->setId($oldest_id);
				continue;
			}

			// All found files should be moved to the oldest folder
			
			try {
				$sub_items = $this->get_subitems($drive_id, 'file');
			} catch (Exception $e) {
				$this->log('list files: failed to access chosen folder:  '.$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
			}

			$without_errors = true;
			
			foreach ($sub_items as $item) {
				$title = "(unknown)";
				try {
					$title = $item->getTitle();
					
					$this->log("Moving: $title (".$item->getId().") from duplicate folder $drive_id to $oldest_id");
					
					$file = new Ahoi_Google_Service_Drive_DriveFile();
					$file->setParents(array($oldest_reference));
					
					$storage->files->patch($item->getId(), $file);
					
				} catch (Exception $e) {
					$this->log("move: exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
					$without_errors = false;
					continue;
				}
			}
			
			if ($without_errors) {
				if (!empty($sub_items)) {
					try {
						$sub_items = $this->get_subitems($drive_id, 'file');
					} catch (Exception $e) {
						$this->log('list files: failed to access chosen folder:  '.$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
					}
				}
				if (empty($sub_items)) {
					try {
						$storage->files->delete($drive_id);
						$this->log("removed empty duplicate folder ($drive_id)");
					} catch (Exception $e) {
						$this->log("delete empty duplicate folder ($drive_id): exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
						continue;
					}
				}
			}
			
		}
	}
	
	/**
	 * Get the Google Drive internal ID
	 *
	 * @param Array	  $opts		- storage instance options
	 * @param Boolean $one_only - whether to potentially return them all if there is more than one
	 *
	 * @return String|Array
	 */
	private function get_parent_id($opts, $one_only = true) {

		$storage = $this->get_storage();

		$filtered = apply_filters('ahoibackups_googledrive_parent_id', false, $opts, $storage, $this, $one_only);
		if (!empty($filtered)) return $filtered;
		if (isset($opts['parentid'])) {
			if (empty($opts['parentid'])) {
				return $this->root_id();
			} else {
				$parent = is_array($opts['parentid']) ? $opts['parentid']['id'] : $opts['parentid'];
			}
		} else {
			$folder = !empty($opts['folder']) ? $opts['folder'] : self::DEFAULT_FOLDER;
			$parent = $this->id_from_path($folder, $one_only);
		}
		return empty($parent) ? $this->root_id() : $parent;
	}

	/**
	 * List files or folders on Google Drive.
	 *
	 * @param string $match      The file or folder name to search for (default: 'backup_').
	 * @param bool   $list_files Whether to search for files (true) or folders (false) (default: true).
	 *
	 * @return array|WP_Error  An array of results containing information about matching files or folders,
	 *                        or a WP_Error object if there are missing settings,
	 *                        or an error occurs while accessing Google Drive.
	 *                        Each result is represented as an associative array with the following keys:
	 *                        - 'name' (string): The name of the file or folder.
	 *                        - 'size' (int, optional): The size of the file in bytes (only for files).
	 *                        - 'id' (string, optional): The unique identifier of the folder (only for folders).
	 */
	public function list_files_or_folders($match = 'backup_', $list_files = true) {

		$opts = $this->get_options();

		if (!$this->options_exist($opts)) {
			/* translators: %s: Storage provider name */
			return new WP_Error('no_settings', sprintf(__('No %s settings were found', 'ahoibackups'), __('Google Drive', 'ahoibackups')));
		}

		$storage = $this->bootstrap();
		if (is_wp_error($storage) || false == $storage) return $storage;

		try {
			if ($list_files) {
				$parent_id = $this->get_parent_id($opts);
				$sub_items = $this->get_subitems($parent_id, 'file');
			} else {
				$sub_items = $this->get_subitems($match, 'dir', '');
			}

		} catch (Exception $e) {
			return new WP_Error(__('Google Drive list files: failed to access parent folder', 'ahoibackups').":  ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
		}

		$results = array();

		foreach ($sub_items as $item) {
			$title = "(unknown)";
			try {
				$title = $item->getTitle();
				if ($list_files) {
					if (0 === strpos($title, $match)) {
						$results[] = array('name' => $title, 'size' => $item->getFileSize());
					}
				} else {
					$results[] = array('name' => $title, 'id' => $item->getId());
				}
			} catch (Exception $e) {
				$this->log("list: exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
				continue;
			}
		}

		return $results;
	}

	/**
	 * List folders in Google Drive.
	 *
	 * @param string $search - The folder to search for (default: 'root').
	 * @return array $results - An array of folder information.
	 */
	public function list_folders($search = 'root') {
		return $this->list_files_or_folders($search, false);
	}

	/**
	 * List files in Google Drive.
	 *
	 * @param string $search - The files to search for (default: 'backup_').
	 * @return array $results - An array of file information.
	 */
	public function listfiles($search = 'backup_') {
		return $this->list_files_or_folders($search);
	}

	/**
	 * Whether the user has entered a Google Cloud client of their own. Otherwise, the connection service is used: it knows the secret of the shared client.
	 *
	 * @param Array $opts - storage options
	 *
	 * @return Boolean
	 */
	public function uses_own_client($opts) {
		return !empty($opts['clientid']);
	}

	/**
	 * Get the address of one of the pages of the connection service
	 *
	 * @param String $action
	 *
	 * @return String
	 */
	private function connect_service_url($action) {
		return trailingslashit(AHOIBACKUPS_CONNECT_URL).'?ahoi-connect='.$action;
	}

	/**
	 * Call the connection service from the server
	 *
	 * @param String $action - 'token' or 'refresh'
	 * @param Array  $body
	 *
	 * @return Array|WP_Error - the decoded reply, or an error for the user
	 */
	private function call_connect_service($action, $body) {
		$result = wp_remote_post($this->connect_service_url($action), array('timeout' => 30, 'redirection' => 0, 'body' => $body));

		$host = wp_parse_url(AHOIBACKUPS_CONNECT_URL, PHP_URL_HOST);
		/* translators: %s: domain name */
		$message = sprintf(__('The connection service on %s does not respond correctly.', 'ahoibackups'), $host);
		if (is_wp_error($result)) return new WP_Error('connect_service_unreachable', $message.' '.$result->get_error_message());

		$reply = json_decode(wp_remote_retrieve_body($result), true);
		if (!is_array($reply)) return new WP_Error('connect_service_unreachable', $message.' HTTP '.(int) wp_remote_retrieve_response_code($result));
		if (!empty($reply['error'])) {
			if ('invalid_grant' === $reply['error']) return new WP_Error('invalid_grant', __('Google does not accept the connection any more. Connect to Google Drive again.', 'ahoibackups'));
			return new WP_Error('connect_service_error', $message.' ('.sanitize_text_field($reply['error']).')');
		}
		return $reply;
	}

	/**
	 * Get a Google account access token using the refresh token
	 *
	 * @param Array $opts - storage options
	 *
	 * @return String|Boolean|WP_Error
	 */
	private function access_token($opts) {

		if (!$this->uses_own_client($opts)) {
			$this->log('requesting access token from the connection service');
			$reply = $this->call_connect_service('refresh', array('refresh_token' => $opts['token']));
			if (is_wp_error($reply)) return $reply;
			if (empty($reply['access_token'])) return false;
			$this->log('successfully obtained access token');
			if (!empty($reply['expires_in'])) $this->token_lifetime = (int) $reply['expires_in'];
			return $reply['access_token'];
		}

		$this->log("requesting access token: client_id=".$opts['clientid']);

		$result = wp_remote_post(self::TOKEN_URL, array(
			'timeout' => 20,
			'body' => array(
				'refresh_token' => $opts['token'],
				'client_id' => $opts['clientid'],
				'client_secret' => $opts['secret'],
				'grant_type' => 'refresh_token'
			)
		));

		if (is_wp_error($result)) {
			$this->log("error when requesting access token");
			foreach ($result->get_error_messages() as $msg) $this->log("Error message: $msg");
			return false;
		}

		$body = wp_remote_retrieve_body($result);
		$json_values = json_decode($body, true);
		if (isset($json_values['access_token'])) {
			$this->log("successfully obtained access token");
			if (!empty($json_values['expires_in'])) $this->token_lifetime = (int) $json_values['expires_in'];
			return $json_values['access_token'];
		}

		if (!empty($json_values['error']) && 'deleted_client' == $json_values['error']) {
			$this->log(__('The client has been deleted from the Google Drive API console.', 'ahoibackups').' '.__('Please create a new Google Drive project and reconnect with Ahoi Backups.', 'ahoibackups'), 'error');
		}
		$error_code = empty($json_values['error']) ? 'no error code' : $json_values['error'];
		$this->log("error ($error_code) when requesting access token: response does not contain access_token. Response: ".str_replace("\n", '', $body));
		return false;
	}

	/**
	 * The address to which Google sends the user back. It has to be entered in the user's own Google Cloud project.
	 *
	 * @return String
	 */
	public function redirect_uri() {
		return AhoiBackups_Options::admin_page_url().'?action=ahoimethod-googledrive-auth';
	}

	/**
	 * Acquire single-use authorization code from Google via OAuth 2.0
	 *
	 * @param String $instance_id - the instance id of the settings we want to authenticate
	 */
	public function do_authenticate_storage($instance_id) {
		$opts = $this->get_options();

		$state = 'token:'.$instance_id.':'.wp_create_nonce('ahoibackups_googledrive_state');

		if (!$this->uses_own_client($opts)) {
			// The service only gets the hash of the verifier. It gives the token to the server which knows the verifier itself.
			$verifier = bin2hex(random_bytes(32));
			set_transient('ahoibackups_connect_'.get_current_user_id(), $verifier, HOUR_IN_SECONDS);
			wp_redirect($this->connect_service_url('start').'&'.http_build_query(array( // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The connection service is an external host on purpose.
				'return' => $this->redirect_uri(),
				'state' => $state,
				'challenge' => hash('sha256', $verifier),
				'lang' => get_user_locale(),
			), '', '&'));
			exit;
		}

		if (empty($opts['secret'])) {
			$this->return_to_settings(__('Enter the client secret, and save the settings, before you connect to Google Drive.', 'ahoibackups'));
		}

		$params = apply_filters('ahoi_googledrive_auth_params', array(
			'response_type' => 'code',
			'client_id' => $opts['clientid'],
			'redirect_uri' => $this->redirect_uri(),
			// Only gives access to files which were created with the same Google Cloud project; that is all that is needed, also for re-scanning the storage from another site. To see files which the user uploaded by hand, add https://www.googleapis.com/auth/drive.readonly
			'scope' => apply_filters('ahoi_googledrive_scope', self::SCOPE),
			'state' => $state,
			'access_type' => 'offline',
			'prompt' => 'select_account consent',
		));

		if (headers_sent()) {
			$this->log(
				sprintf(
					/* translators: %s: Storage provider name */
					__('The %s authentication could not go ahead, because something else on your site is breaking it.', 'ahoibackups'),
					'Google Drive'
				).' '.
				__('Try disabling your other plugins and switching to a default theme.', 'ahoibackups').' ('.
				__('Specifically, you are looking for the component that sends output (most likely PHP warnings/errors) before the page begins.', 'ahoibackups').' '.
				__('Turning off any debugging settings may also help).', 'ahoibackups').')',
				'error'
			);
		} else {
			wp_redirect(self::AUTH_URL.'?'.http_build_query($params, '', '&')); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google is an external host on purpose.
			exit;
		}
	}

	/**
	 * Disconnect from Google Drive, but keep the client ID, the secret and the folder, so that it is easy to connect again
	 *
	 * @param String $instance_id - The remote storage instance id
	 */
	public function deauthenticate_storage($instance_id) {// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The caller has already selected the instance.
		$opts = $this->get_options();
		// The token is not revoked at Google, because that would also disconnect all the other sites which use the same client and the same account
		$opts['token'] = '';
		unset($opts['ownername'], $opts['owneremail']);
		$this->set_options($opts, true);
		$this->return_to_settings();
	}

	/**
	 * Get a Google account refresh token, when Google or the connection service has sent the user back
	 */
	public function gdrive_auth_token() {
		$opts = $this->get_options();

		$error = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'error');
		if (!empty($error)) $this->return_to_settings($this->get_connect_error($error));

		$opts['token'] = $this->uses_own_client($opts) ? $this->get_token_from_google($opts) : $this->get_token_from_connect_service();
		unset($opts['ownername'], $opts['owneremail'], $opts['tmp_access_token']);
		$this->set_options($opts, true);

		// Connecting only makes sense if the backups are then sent there
		AhoiBackups_Options::update_ahoi_option('updraft_service', array('googledrive'));

		// Go to a clean URL, so that the code does not stay in the address bar
		wp_safe_redirect($this->redirect_uri().'&page=ahoibackups&tab=settings&state=success:'.rawurlencode($this->get_instance_id()));
		exit;
	}

	/**
	 * Explain why the connection was not made
	 *
	 * @param String $error - the error code
	 *
	 * @return String
	 */
	private function get_connect_error($error) {
		if ('missing_permission' === $error) return __('Google Drive is not connected, because the permission was not given. Connect again and, on the page of Google, select the checkbox about the files in Google Drive.', 'ahoibackups');
		if ('access_denied' === $error) return __('Google Drive is not connected, because the permission was refused.', 'ahoibackups');
		/* translators: %s: Storage provider name */
		return sprintf(__('%s authorization failed', 'ahoibackups'), 'Google Drive').' ('.sanitize_text_field($error).')';
	}

	/**
	 * Exchange the one-time code of the connection service for the refresh token. Returns to the settings if this fails.
	 *
	 * @return String
	 */
	private function get_token_from_connect_service() {
		$transient = 'ahoibackups_connect_'.get_current_user_id();
		$verifier = get_transient($transient);
		delete_transient($transient);
		$code = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'connect_code');

		if (empty($verifier) || empty($code)) $this->return_to_settings(__('The request has expired.', 'ahoibackups').' '.__('Please try to connect again.', 'ahoibackups'));

		$reply = $this->call_connect_service('token', array('code' => $code, 'verifier' => $verifier));
		if (is_wp_error($reply)) $this->return_to_settings($reply->get_error_message());
		if (empty($reply['refresh_token'])) $this->return_to_settings(__('No refresh token was received from Google.', 'ahoibackups'));

		return $reply['refresh_token'];
	}

	/**
	 * Exchange the code from Google for the refresh token, with the user's own client. Returns to the settings if this fails.
	 *
	 * @param Array $opts - storage options
	 *
	 * @return String
	 */
	private function get_token_from_google($opts) {
		$code = AhoiBackups_Manipulation_Functions::fetch_superglobal('get', 'code');
		if (empty($code)) $this->return_to_settings($this->get_connect_error('no code'));

		$result = wp_remote_post(self::TOKEN_URL, array(
			'timeout' => 25,
			'body' => array(
				'code' => $code,
				'client_id' => $opts['clientid'],
				'client_secret' => $opts['secret'],
				'redirect_uri' => $this->redirect_uri(),
				'grant_type' => 'authorization_code'
			)
		));

		if (is_wp_error($result)) {
			foreach ($result->get_error_messages() as $message) $this->log("authentication error: ".$message);
			$this->return_to_settings(__('Bad response when contacting Google:', 'ahoibackups').' '.implode(' ', $result->get_error_messages()));
		}

		$json_values = json_decode(wp_remote_retrieve_body($result), true);

		if (empty($json_values['refresh_token'])) {
			$msg = __('No refresh token was received from Google.', 'ahoibackups').' '.__('This often means that the client secret is wrong.', 'ahoibackups').' '.__('Check it, save the settings, and then connect again.', 'ahoibackups');
			/* translators: %s: Error message */
			if (isset($json_values['error']) && is_string($json_values['error'])) $msg .= ' '.sprintf(__('Error: %s', 'ahoibackups'), sanitize_text_field($json_values['error']));
			$this->return_to_settings($msg);
		}

		// Google lets the user continue without giving the permission
		if (isset($json_values['scope']) && !preg_match('#/auth/drive(\.file)?( |$)#', $json_values['scope'])) $this->return_to_settings($this->get_connect_error('missing_permission'));

		return $json_values['refresh_token'];
	}

	/**
	 * Check a new connection, and show the result. Hooked to all_admin_notices.
	 */
	public function show_authed_admin_success() {

		global $ahoibackups_admin;

		$opts = $this->get_options();
		if (empty($opts['token'])) return;

		$error = '';
		try {
			$storage = $this->bootstrap();
			if (is_wp_error($storage)) {
				$error = $storage->get_error_message();
			} elseif (false == $storage) {
				$error = __('No access token was received from Google.', 'ahoibackups');
			} else {
				$about = $storage->about->get();
			}
		} catch (Exception $e) {
			$error = $e->getMessage();
		}

		if ('' !== $error) {
			$ahoibackups_admin->show_admin_warning(esc_html(__('Google Drive is connected, but it cannot be used:', 'ahoibackups').' '.$error), 'error');
			return;
		}

		$quota_total = max($about->getQuotaBytesTotal(), 1);
		$quota_used = $about->getQuotaBytesUsed();
		$username = $about->getName();
		$user = $about->getUser();
		$opts['ownername'] = $username;
		$opts['owneremail'] = is_object($user) ? $user->emailAddress : '';
		$this->set_options($opts, true);

		$message = __('Success', 'ahoibackups').': '.sprintf(
			/* translators: %s: Storage provider name */
			__('you have authenticated your %s account.', 'ahoibackups'),
			__('Google Drive', 'ahoibackups')
		);
		/* translators: %s: Username */
		if (!empty($username)) $message .= ' '.sprintf(__('Name: %s.', 'ahoibackups'), $username);
		if (is_numeric($quota_total) && is_numeric($quota_used)) {
			/* translators: 1: Storage provider name, 2: Percentage used, 3: Available quota in MB */
			$message .= ' '.sprintf(__('Your %1$s quota usage: %2$s %% used, %3$s available', 'ahoibackups'), 'Google Drive', round($quota_used*100/$quota_total, 1), round(($quota_total - $quota_used)/1048576, 1).' MB');
		}

		$ahoibackups_admin->show_admin_warning(esc_html($message), 'success');
	}

	/**
	 * Autoloader for the classes of the Google library which have the prefix Ahoi_. The library's own autoloader only knows the names without the prefix.
	 *
	 * @param String $class - the class name
	 */
	public static function autoload_google_class($class) {
		if (0 === strpos($class, 'Ahoi_Google_')) google_api_php_client_autoload_ahoibackups(substr($class, strlen('Ahoi_')));
	}

	/**
	 * This function just does the formalities, and off-loads the main work to upload_file
	 *
	 * @param  array $backup_array
	 */
	public function backup($backup_array) {

		global $ahoibackups;

		$storage = $this->bootstrap();
		if (false == $storage || is_wp_error($storage)) return $storage;

		$ahoi_dir = trailingslashit($ahoibackups->backups_dir_location());

		$opts = $this->get_options();

		try {
			$parent_ids = $this->get_parent_id($opts, false);
			if (is_array($parent_ids)) {
				reset($parent_ids);
				$parent_id = key($parent_ids);
				if (count($parent_ids) > 1) {
					$this->log('there appears to be more than one folder: '.implode(', ', array_keys($parent_ids)));
					if (empty($this->registered_prune[$this->get_instance_id()])) {
						$this->registered_prune[$this->get_instance_id()] = true;
						$this->multi_directories[$this->get_instance_id()] = $parent_ids;
						add_action('ahoibackups_prune_retained_backups_finished', array($this, 'prune_retained_backups_finished'));
					}
				}
			} else {
				$parent_id = $parent_ids;
			}
		} catch (Exception $e) {
			$this->log("upload: failed to access parent folder: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
			$this->log(sprintf(
				/* translators: %s: Storage provider name */
				__('Failed to upload to %s', 'ahoibackups'),
				__('Google Drive', 'ahoibackups')
			).': '.__('failed to access parent folder', 'ahoibackups').' ('.$e->getMessage().')', 'error');
			return false;
		}

		foreach ($backup_array as $file) {

			$available_quota = -1;
			
			do {
				try {
					$try_again = false;
					$about = $storage->about->get();
					$quota_total = max($about->getQuotaBytesTotal(), 1);
					$quota_used = $about->getQuotaBytesUsed();
					$available_quota = $quota_total - $quota_used;
					$message = "quota usage: used=".round($quota_used/1048576, 1)." MB, total=".round($quota_total/1048576, 1)." MB, available=".round($available_quota/1048576, 1)." MB";
					$this->log($message);
				} catch (Exception $e) {
					$msg = $e->getMessage();
					$this->log("quota usage: failed to obtain this information: ".$msg);
					
					// If the issue was a problem refreshing the OAuth2 token, bootstrap again and try again
					if (false !== strpos($msg, 'Error refreshing the OAuth2 token')) {
						$this->log("quota usage: will attempt to refresh OAuth2 token and fetch this information again");
						$this->set_storage(null);
						$storage = $this->bootstrap();
						if (false == $storage || is_wp_error($storage)) return $storage;
						
						$try_again = true;
					}
				}
			} while ($try_again);

			$file_path = $ahoi_dir.$file;
			$file_name = basename($file_path);
			$this->log("$file_name: Attempting to upload to Google Drive (into folder id: $parent_id)");

			$filesize = filesize($file_path);
			$already_failed = false;
			if (-1 != $available_quota) {
				if ($filesize > $available_quota) {
					$already_failed = true;
					$this->log("File upload expected to fail: file ($file_name) size is $filesize b, whereas available quota is only $available_quota b");
					$this->log(sprintf(
						/* translators: 1: Storage provider name, 2: Available bytes, 3: File size */
						__('Account full: your %1$s account has only %2$d bytes left, but the file to be uploaded is %3$d bytes', 'ahoibackups'),
						__('Google Drive', 'ahoibackups'),
						$available_quota,
						$filesize
					), 'error');
				}
			}

			if (!$already_failed && $filesize > 10737418240) {
				// 10GB
				$this->log("File upload expected to fail: file ($file_name) size is $filesize b (".round($filesize/1073741824, 4)." GB), whereas Google Drive's limit is 10GB (1073741824 bytes)");
				$this->log(sprintf(
					/* translators: 1: Storage provider name, 2: File size limit, 3: File size in GB, 4: File size in bytes */
					__('Upload expected to fail: the %1$s limit for any single file is %2$s, whereas this file is %3$s GB (%4$d bytes)', 'ahoibackups'),
					__('Google Drive', 'ahoibackups'),
					'10GB (1073741824)',
					round($filesize/1073741824, 4),
					$filesize
				), 'warning');
			}

			do {
				try {
					$try_again = false;
					$timer_start = microtime(true);
					if ($this->upload_file($file_path, $parent_id)) {
						$this->log('OK: Archive ' . $file_name . ' uploaded in ' . (round(microtime(true) - $timer_start, 2)) . ' seconds');
						$ahoibackups->uploaded_file($file);
					} else {
						$this->log("ERROR: $file_name: Failed to upload");
						$this->log("$file_name: ".sprintf(
							/* translators: %s: Storage provider name */
							__('Failed to upload to %s', 'ahoibackups'),
							__('Google Drive', 'ahoibackups')
						), 'error');
					}
				} catch (Exception $e) {
					$msg = $e->getMessage();
					$this->log("Upload exception (".get_class($e)."): $msg (line: ".$e->getLine().', file: '.$e->getFile().')');
					
					// If the issue was a problem refreshing the OAuth2 token, bootstrap again and try again
					if (false !== ($p = strpos($msg, 'Error refreshing the OAuth2 token'))) {
						$this->log("$file_name: will attempt to refresh OAuth2 token and upload again");
						$this->set_storage(null);
						$storage = $this->bootstrap();
						if (false == $storage || is_wp_error($storage)) return $storage;
						
						$try_again = true;
					} else {
						if (false !== ($p = strpos($msg, 'The user has exceeded their Drive storage quota'))) {
							$this->log("$file_name: ".sprintf(
								/* translators: %s: Storage provider name */
								__('Failed to upload to %s', 'ahoibackups'),
								__('Google Drive', 'ahoibackups')
							).': '.substr($msg, $p), 'error');
						} else {
							$this->log("$file_name: ".sprintf(
								/* translators: %s: Storage provider name */
								__('Failed to upload to %s', 'ahoibackups'),
								__('Google Drive', 'ahoibackups')
							), 'error');
						}
						$this->client->setDefer(false);
					}
				}
			} while ($try_again);
		}

		return null;
	}

	public function bootstrap() {
		$storage = $this->get_storage();

		if (!empty($storage) && is_object($storage) && is_a($storage, 'Ahoi_Google_Service_Drive')) return $storage;

		$opts = $this->get_options();

		$curl_exists = function_exists('curl_version') && function_exists('curl_exec');

		if (empty($opts['token']) || ($this->uses_own_client($opts) && empty($opts['secret']))) {
			$this->log('this account is not authorised');
			$this->log(__('Account is not authorized.', 'ahoibackups'), 'error', 'googledrivenotauthed');
			return new WP_Error('not_authorized', __('Account is not authorized.', 'ahoibackups').' (Google Drive)');
		}

		$access_token = $this->access_token($opts);

		// Do we have an access token?
		if (empty($access_token) || is_wp_error($access_token)) {
			$message = 'ERROR: Have not yet obtained an access token from Google (has the user authorised?)';
			$extra = '';
			if (is_wp_error($access_token)) {
				$message .= ' ('.$access_token->get_error_message().') ('.$access_token->get_error_code().')';
				$extra = ' ('.$access_token->get_error_message().') ('.$access_token->get_error_code().')';
			}
			$this->log($message);
			$this->log(__('Have not yet obtained an access token from Google - you need to authorise or re-authorise your connection to Google Drive.', 'ahoibackups').$extra, 'error');
			return $access_token;
		}

		$spl = spl_autoload_functions();
		if (is_array($spl)) {
			// Workaround for Google Drive CDN plugin's autoloader
			if (in_array('wpbgdc_autoloader', $spl)) spl_autoload_unregister('wpbgdc_autoloader');
			// http://www.wpdownloadmanager.com/download/google-drive-explorer/ - but also others, since this is the default function name used by the Google SDK
			if (in_array('google_api_php_client_autoload', $spl)) spl_autoload_unregister('google_api_php_client_autoload');
		}

		if (!function_exists('google_api_php_client_autoload_ahoibackups')) {
			ahoi_try_include_file('includes/Google/autoload.php', 'include_once');
		}
		// Registering the same autoloader again has no effect
		spl_autoload_register(array(__CLASS__, 'autoload_google_class'), true, true);

		if (!class_exists('AhoiBackups_Google_Http_MediaFileUpload')) {
			ahoi_try_include_file('includes/google-extensions.php', 'include_once');
		}

		$config = new Ahoi_Google_Config();
		$config->setClassConfig('Ahoi_Google_IO_Abstract', 'request_timeout_seconds', 60);
		// In our testing, $storage->about->get() fails if gzip is not disabled when using the stream wrapper
		if (!$curl_exists || (defined('AHOIBACKUPS_GOOGLEDRIVE_DISABLEGZIP') && AHOIBACKUPS_GOOGLEDRIVE_DISABLEGZIP)) {
			$config->setClassConfig('Ahoi_Google_Http_Request', 'disable_gzip', true);
		}

		$proxy = new WP_HTTP_Proxy();
		$client = new Ahoi_Google_Client($config);

		$is_proxy_enabled = false;
		if ($proxy->is_enabled() && $proxy->send_through_proxy($client->getBasePath())) {
			$is_proxy_enabled = true;
			if ($curl_exists && !defined('CURLOPT_PROXY')) {
				$this->log('cURL transports couldn\'t be used because a proxy is set but the installed cURL version doesn\'t support proxy connections. Stream/socket transports (Ahoi_Google_IO_Stream) are being used instead.');
				$config->setIoClass('Ahoi_Google_IO_Stream');
				// Redeclare the client to use Ahoi_Google_IO_Stream
				$client = new Ahoi_Google_Client($config);
			}
		}

		if ($this->uses_own_client($opts)) {
			$client->setClientId($opts['clientid']);
			$client->setClientSecret($opts['secret']);
		}
		// $client->setUseObjects(true);

		$client->setAccessToken(json_encode(array(
			'access_token' => $access_token,
			'refresh_token' => $opts['token'],
			'created' => time(),
			'expires_in' => $this->token_lifetime
		)));

		$io = $client->getIo();
		$setopts = array();

		if (is_a($io, 'Ahoi_Google_IO_Curl')) {
			$setopts[CURLOPT_SSL_VERIFYPEER] = AhoiBackups_Options::get_ahoi_option('updraft_ssl_disableverify') ? false : true;
			if (!AhoiBackups_Options::get_ahoi_option('updraft_ssl_useservercerts')) $setopts[CURLOPT_CAINFO] = AHOIBACKUPS_DIR.'/includes/cacert.pem';
			// Raise the timeout from the default of 15
			$setopts[CURLOPT_TIMEOUT] = 60;
			$setopts[CURLOPT_CONNECTTIMEOUT] = 15;
			if (defined('AHOIBACKUPS_IPV4_ONLY') && AHOIBACKUPS_IPV4_ONLY) $setopts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
			$setopts[CURLOPT_HTTP_VERSION] = defined('AHOIBACKUPS_GDRIVE_CURL_HTTP_VERSION') ? AHOIBACKUPS_GDRIVE_CURL_HTTP_VERSION : CURL_HTTP_VERSION_1_1;

			if ($is_proxy_enabled) {
				$port = (int) $proxy->port();
				if (empty($port)) $port = 8080;

				$setopts[CURLOPT_PROXY] = $proxy->host();
				$setopts[CURLOPT_PROXYPORT] = $port;
				$setopts[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
			}
		} elseif (is_a($io, 'Ahoi_Google_IO_Stream')) {
			$setopts['timeout'] = 60;
			// We had to modify the SDK to support this
			// https://wiki.php.net/rfc/tls-peer-verification - before PHP 5.6, there is no default CA file
			if (!AhoiBackups_Options::get_ahoi_option('updraft_ssl_useservercerts') || (version_compare(PHP_VERSION, '5.6.0', '<'))) $setopts['cafile'] = AHOIBACKUPS_DIR.'/includes/cacert.pem';
			if (AhoiBackups_Options::get_ahoi_option('updraft_ssl_disableverify')) $setopts['disable_verify_peer'] = true;

			if ($is_proxy_enabled) {
				$port = (int) $proxy->port();
				if (empty($port)) $port = 8080;

				$setopts['proxy'] = $proxy->host().':'.$port;
			}
		}

		$io->setOptions($setopts);

		$storage = new Ahoi_Google_Service_Drive($client);
		$this->client = $client;
		$this->set_storage($storage);
		
		try {
			// Get the folder name, if not previously known (this is for the legacy situation where an id, not a name, was stored)
			if (!empty($opts['parentid']) && (!is_array($opts['parentid']) || empty($opts['parentid']['name']))) {
				$rootid = $this->root_id();
				$title = '';
				$parentid = is_array($opts['parentid']) ? $opts['parentid']['id'] : $opts['parentid'];
				while ((!empty($parentid) && $parentid != $rootid)) {
					$resource = $storage->files->get($parentid);
					$title = ($title) ? $resource->getTitle().'/'.$title : $resource->getTitle();
					$parents = $resource->getParents();
					if (is_array($parents) && count($parents)>0) {
						$parent = array_shift($parents);
						$parentid = is_a($parent, 'Ahoi_Google_Service_Drive_ParentReference') ? $parent->getId() : false;
					} else {
						$parentid = false;
					}
				}
				if (!empty($title)) {
					$opts['parentid'] = array(
						'id' => (is_array($opts['parentid']) ? $opts['parentid']['id'] : $opts['parentid']),
						'name' => $title
					);
					$this->set_options($opts, true);
				}
			}
		} catch (Exception $e) {
			$this->log("failed to obtain name of parent folder: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
		}

		return $storage;

	}
	
	/**
	 * Acts as a WordPress options filter
	 *
	 * @param  Array $google - An array of Google Drive options
	 * @return Array - the returned array can either be the set of updated Google Drive settings or a WordPress error array
	 */
	public function options_filter($google) {

		// Get the current options (and possibly update them to the new format)
		$opts = AhoiBackups_Storage_Methods_Interface::update_remote_storage_options_format('googledrive');
		
		if (is_wp_error($opts)) {
			if ('recursion' !== $opts->get_error_code()) {
				$msg = "(".$opts->get_error_code()."): ".$opts->get_error_message();
				$this->log($msg);
				AhoiBackups_Manipulation_Functions::error_log("Ahoi Backups: Google Drive: $msg");
			}
			// The saved options had a problem; so, return the new ones
			return $google;
		}
		// $opts = AhoiBackups_Options::get_ahoi_option('updraft_googledrive');
		if (!is_array($google)) return $opts;

		// Remove instances that no longer exist
		foreach ($opts['settings'] as $instance_id => $storage_options) {
			if (!isset($google['settings'][$instance_id])) unset($opts['settings'][$instance_id]);
		}
		
		if (empty($google['settings'])) return $opts;

		foreach ($google['settings'] as $instance_id => $storage_options) {

			if (!is_array($storage_options)) continue;

			// The settings form never contains the token. If it is there, then this is a complete set of options from set_options(), in which keys may have been removed.
			$is_complete = array_key_exists('token', $storage_options);

			$old_client_id = empty($opts['settings'][$instance_id]['clientid']) ? '' : $opts['settings'][$instance_id]['clientid'];
			if (!$is_complete && !empty($opts['settings'][$instance_id]['token']) && isset($storage_options['clientid']) && trim($storage_options['clientid']) !== $old_client_id) {
				// A token can only be used with the client ID for which it was issued
				$opts['settings'][$instance_id]['token'] = '';
				unset($opts['settings'][$instance_id]['ownername'], $opts['settings'][$instance_id]['owneremail']);
			}

			if ($is_complete) $opts['settings'][$instance_id] = array();

			foreach ($storage_options as $key => $value) {
				// Spaces are easily added when copying and pasting
				$opts['settings'][$instance_id][$key] = in_array($key, array('clientid', 'secret')) ? trim($value) : $value;
			}

			if (isset($opts['settings'][$instance_id]['folder'])) {
				$folder = trim(sanitize_text_field($opts['settings'][$instance_id]['folder']), "/ \t");
				$opts['settings'][$instance_id]['folder'] = '' === $folder ? self::DEFAULT_FOLDER : $folder;
				unset($opts['settings'][$instance_id]['parentid']);
			}
		}
		return $opts;
	}

	/**
	 * Returns array of Ahoi_Google_Service_Drive_DriveFile objects
	 *
	 * @param  String $parent_id This is the Parent ID
	 * @param  String $type 	 This is the type of file or directory but by default it is set to 'any' unless specified
	 * @param  String $match 	 This will specify which match is used for the SQL but by default it is set to 'backup_' unless specified
	 *
	 * @return Array - list of Ahoi_Google_Service_Drive_DriveFile items
	 */
	private function get_subitems($parent_id, $type = 'any', $match = 'backup_') {

		$storage = $this->get_storage();

		$q = '"'.$parent_id.'" in parents and trashed = false';

		if ('dir' == $type) {
			$q .= ' and mimeType = "application/vnd.google-apps.folder"';
		} elseif ('file' == $type) {
			$q .= ' and mimeType != "application/vnd.google-apps.folder"';
		}
		// We used to use 'contains' in both cases, but this exposed some bug that might be in the SDK or at the Google end - a result that matched for = was not returned with contains
		if (!empty($match)) {
			if ('backup_' == $match) {
				$q .= " and title contains '$match'";
			} else {
				$q .= " and title = '$match'";
			}
		}

		$result = array();
		$page_token = null;

		do {
			try {
				// Default for maxResults is 100
				$parameters = array('q' => $q, 'maxResults' => 200);
				if ($page_token) {
					$parameters['pageToken'] = $page_token;
				}
				$files = $storage->files->listFiles($parameters);

				$result = array_merge($result, $files->getItems());
				$page_token = $files->getNextPageToken();
			} catch (Exception $e) {
				$this->log("get_subitems: An error occurred (will not fetch further): " . $e->getMessage());
				$page_token = null;
			}
		} while ($page_token);
		
		return $result;
	}

	/**
	 * Delete a single file from the service using GoogleDrive API
	 *
	 * @param Array|String $files    - array of file names to delete
	 * @param Array        $data     - unused here
	 * @param Array        $sizeinfo - unused here
	 * @return Boolean|String - either a boolean true or an error code string
	 */
	public function delete($files, $data = null, $sizeinfo = array()) {// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- $data and $sizeinfo unused

		if (is_string($files)) $files = array($files);

		$storage = $this->bootstrap();
		if (is_wp_error($storage)) {
			$this->log("delete: failed due to storage error: ".$storage->get_error_code()." (".$storage->get_error_message().")");
			return 'service_unavailable';
		}
			
		if (false == $storage) return $storage;

		$opts = $this->get_options();

		try {
			$parent_id = $this->get_parent_id($opts);
			$sub_items = $this->get_subitems($parent_id, 'file');
		} catch (Exception $e) {
			$this->log("delete: failed to access parent folder: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
			return 'container_access_error';
		}

		$ret = true;

		foreach ($sub_items as $item) {
			$title = "(unknown)";
			try {
				$title = $item->getTitle();
				if (in_array($title, $files)) {
					$storage->files->delete($item->getId());
					$this->log("$title: Deletion successful");
					if (($key = array_search($title, $files)) !== false) {
						unset($files[$key]);
					}
				}
			} catch (Exception $e) {
				$this->log("delete: exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
				$ret = 'file_delete_error';
				continue;
			}
		}

		foreach ($files as $file) {
			$this->log("$file: Deletion failed: file was not found");
		}

		return $ret;

	}

	/**
	 * Used internally to upload files
	 *
	 * @param String  $file		 - the full path to the file to upload
	 * @param String  $parent_id - the internal Google Drive folder identifier
	 * @param Boolean $try_again - whether to retry in the event of a problem
	 *
	 * @return Boolean - success or failure state
	 */
	private function upload_file($file, $parent_id, $try_again = true) {

		global $ahoibackups;
		$basename = basename($file);

		$storage = $this->get_storage();
		$client = $this->client;

		// See: https://github.com/google/google-api-php-client/blob/master/examples/fileupload.php (at time of writing, only shows how to upload in chunks, not how to resume)

		$client->setDefer(true);

		$local_size = filesize($file);

		$gdfile = new Ahoi_Google_Service_Drive_DriveFile();
		$gdfile->title  = $basename;

		$ref = new Ahoi_Google_Service_Drive_ParentReference;
		$ref->setId($parent_id);
		$gdfile->setParents(array($ref));

		$size = 0;
		$request = $storage->files->insert($gdfile);

		$chunk_size = 1048576;

		$transkey = 'resume_'.md5($file);
		// This is unset upon completion, so if it is set then we are resuming
		$possible_location = $this->jobdata_get($transkey, null, 'gd'.$transkey);

		if (is_array($possible_location)) {

			$headers = array('content-range' => "bytes */".$local_size);

			$http_request = new Ahoi_Google_Http_Request(
				$possible_location[0],
				'PUT',
				$headers,
				''
			);
			$response = $this->client->getIo()->makeRequest($http_request);
			$can_resume = false;
			
			$response_http_code = $response->getResponseHttpCode();
			
			if (200 == $response_http_code || 201 == $response_http_code) {
				$client->setDefer(false);
				$this->jobdata_delete($transkey, 'gd'.$transkey);
				$this->log("$basename: upload appears to be already complete (HTTP code: $response_http_code)");
				return true;
			}
			
			if (308 == $response_http_code) {
				$range = $response->getResponseHeader('range');
				if (!empty($range) && preg_match('/bytes=0-(\d+)$/', $range, $matches)) {
					$can_resume = true;
					$possible_location[1] = $matches[1]+1;
					$this->log("$basename: upload already began; attempting to resume from byte ".$matches[1]);
				}
			}
			if (!$can_resume) {
				$this->log("$basename: upload already began; attempt to resume did not succeed (HTTP code: ".$response_http_code.")");
			}
		}

		// AhoiBackups_Google_Http_MediaFileUpload extends Google_Http_MediaFileUpload, with a few extra methods to change private properties to public ones
		$media = new AhoiBackups_Google_Http_MediaFileUpload(
			$client,
			$request,
			(('.zip' == substr($basename, -4, 4)) ? 'application/zip' : 'application/octet-stream'),
			null,
			true,
			$chunk_size
		);
		$media->setFileSize($local_size);

		if (!empty($possible_location)) {
			// $media->resumeUri = $possible_location[0];
			// $media->progress = $possible_location[1];
			$media->ahoibackups_setResumeUri($possible_location[0]);
			$media->ahoibackups_setProgress($possible_location[1]);
			$size = $possible_location[1];
		}
		if ($size >= $local_size) return true;

		$status = false;
		if (false == ($handle = fopen($file, 'rb'))) {
			$this->log("failed to open file: $basename");
			$this->log("$basename: ".__('Error: Failed to open local file', 'ahoibackups'), 'error');
			return false;
		}
		
		if ($size > 0 && 0 != fseek($handle, $size)) {
			$this->log("failed to fseek file: $basename, $size");
			$this->log("$basename (fseek): ".__('Error: Failed to open local file', 'ahoibackups'), 'error');
			return false;
		}

		$pointer = $size;

		try {
			while (!$status && !feof($handle)) {
				$chunk = '';
				// Google requires chunks of the previous indicated size. Short reads are thus problematic. (Or does it? Was this just because the content-length header was hard-coded to the chunk size? Should be investigated, to see if we can change chunk size dynamically).
				while (strlen($chunk) < $chunk_size && !feof($handle)) {
					$chunk .= fread($handle, $chunk_size - strlen($chunk));
				}
				// Do we need any further error handling??
				$pointer += strlen($chunk);
				
				$start_time = microtime(true);
				$status = $media->nextChunk($chunk);

				unset($chunk);
				
				$extra_log = $media->getProgress();
				
				if (!$status && $chunk_size < 67108864 && microtime(true) - $start_time < 2.5 && !feof($handle) && $ahoibackups->verify_free_memory($chunk_size * 4)) {
				
					$memory_usage = round(@memory_get_usage(false)/1048576, 1);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
					$memory_usage2 = round(@memory_get_usage(true)/1048576, 1);// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- Silenced to suppress errors that may arise because of the function.
				
					$chunk_size = $chunk_size * 2;
					$extra_log .= ' - increasing chunk size to '.round($chunk_size/1024).' KB';
					$extra_log .= " - memory usage: $memory_usage / $memory_usage2";
				}
				
				$this->jobdata_set($transkey, array($media->ahoibackups_getResumeUri(), $media->getProgress()));
				$ahoibackups->record_uploaded_chunk(round(100*$pointer/$local_size, 1), $extra_log, $file);
			}
			
		} catch (Ahoi_Google_Service_Exception $e) {
			return $this->catch_upload_engine_exceptions($e, $handle, $try_again, $file, $parent_id);
		} catch (Ahoi_Google_IO_Exception $e) {
			return $this->catch_upload_engine_exceptions($e, $handle, $try_again, $file, $parent_id);
		}

		// The final value of $status will be the data from the API for the object
		// that has been uploaded.
		$result = (false != $status) ? $status : false;// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- We don't use this at this time.

		fclose($handle);
		$client->setDefer(false);
		$this->jobdata_delete($transkey, 'gd'.$transkey);

		return true;

	}

	/**
	 * This function is used to handle certain exceptions that can rise from uploading files to Google Drive when a retry is possibly desirable.
	 *
	 * @param Exception $e         - the Google exception we caught
	 * @param Resource  $handle    - a file handler object that needs closing
	 * @param Boolean   $try_again - indicates if we should try again
	 * @param String    $file      - the full file path
	 * @param String    $parent_id - the Google Drive ID for the parent folder
	 *
	 * @return Boolean
	 */
	private function catch_upload_engine_exceptions($e, $handle, $try_again, $file, $parent_id) {
		$this->log('ERROR: upload exception ('.get_class($e).'): '.$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
		$this->client->setDefer(false);
		fclose($handle);
		if (false == $try_again) throw $e;
		// Reset this counter to prevent the something_useful_happened condition's possibility being sent into the far future and potentially missed
		global $ahoibackups;
		if ($ahoibackups->current_resumption > 9) $ahoibackups->jobdata_set('uploaded_lastreset', $ahoibackups->current_resumption);
		return $this->upload_file($file, $parent_id, false);
	}
	
	/**
	 * Download method: takes a base name, and brings it back from the cloud storage into the internal directory.
	 *
	 * @param String $file The specific file to be downloaded from the Cloud Storage
	 *
	 * @return Boolean - success or failure state
	 */
	public function download($file) {

		global $ahoibackups;

		$storage = $this->bootstrap();
		if (false == $storage || is_wp_error($storage)) return false;

		global $ahoibackups;
		$opts = $this->get_options();

		try {
			$parent_id = $this->get_parent_id($opts);
			// $gdparent = $storage->files->get($parent_id);
			$sub_items = $this->get_subitems($parent_id, 'file');
		} catch (Exception $e) {
			$this->log("delete: failed to access parent folder: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
			return false;
		}

		$found = false;
		foreach ($sub_items as $item) {
			if ($found) continue;
			$title = "(unknown)";
			try {
				$title = $item->getTitle();
				if ($title == $file) {
					$gdfile = $item;
					$found = $item->getId();
					$size = $item->getFileSize();
				}
			} catch (Exception $e) {
				$this->log("download: exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
			}
		}

		if (false === $found) {
			$this->log('download: failed: file not found');
			$this->log($file.': '.__('Error', 'ahoibackups').': '.__('File not found', 'ahoibackups'), 'error');
			return false;
		}

		$download_to = $ahoibackups->backups_dir_location().'/'.$file;

		$existing_size = file_exists($download_to) ? filesize($download_to) : 0;

		if ($existing_size >= $size) {
			$this->log('download: was already downloaded ('.filesize($download_to)."/$size bytes)");
			return true;
		}

		// We only need a chunk size because the API library won't accept a file handle - otherwise, we could download the whole range. But testing (150Mb/s connection) shows that after 32MB almost all the gains have been realised.
		$chunk_size = 2097152;
		while ($ahoibackups->verify_free_memory($chunk_size * 3) && $chunk_size <= 20971520) {
			$chunk_size = $chunk_size * 2;
		}

		try {
			while ($existing_size < $size) {

				if ($this->client->isAccessTokenExpired()) {
					$this->log('the access token has expired; requesting a new one');
					$this->set_storage(null);
					$storage = $this->bootstrap();
					if (false == $storage || is_wp_error($storage)) return false;
				}

				$end = min($existing_size + $chunk_size, $size);

				if ($existing_size > 0) {
					$put_flag = FILE_APPEND;
					$headers = array('Range' => 'bytes='.$existing_size.'-'.$end);
				} else {
					$put_flag = 0;
					$headers = ($end < $size) ? array('Range' => 'bytes=0-'.$end) : array();
				}

				$pstart = round(100*$existing_size/$size, 1);
				$pend = round(100*$end/$size, 1);
				$this->log("Requesting byte range: $existing_size - $end ($pstart - $pend %)");

				$request = $this->client->getAuth()->sign(new Ahoi_Google_Http_Request($gdfile->getDownloadUrl(), 'GET', $headers, null));
				$http_request = $this->client->getIo()->makeRequest($request);
				$http_response = $http_request->getResponseHttpCode();
				if (200 == $http_response || 206 == $http_response) {
					file_put_contents($download_to, $http_request->getResponseBody(), $put_flag);
				} else {
					$this->log("download: failed: unexpected HTTP response code: ".$http_response);
					$this->log(__("download: failed: file not found", 'ahoibackups'), 'error');
					return false;
				}

				clearstatcache();
				$new_size = filesize($download_to);
				if ($new_size > $existing_size) {
					$existing_size = $new_size;
				} else {
					throw new Exception('Failed to obtain any new data at size: '.$existing_size);
				}
			}
		} catch (Exception $e) {
			$this->log("download: exception: ".$e->getMessage().' (line: '.$e->getLine().', file: '.$e->getFile().')');
		}

		return true;
	}
	}
