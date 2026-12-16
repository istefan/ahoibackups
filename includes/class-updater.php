<?php
/**
 * Updates from the releases in the GitHub repository of the plugin.
 *
 * WordPress calls the filter update_plugins_{hostname} for plugins whose header contains an Update URI. From there on, everything is the standard update flow (Dashboard > Updates, Plugins screen, automatic updates).
 *
 * A release has to be tagged with the version (e.g. "v1.0.1"). If it has a .zip asset, that asset is installed; otherwise the source archive is used. See .github/workflows/release.yml.
 */

if (!defined('ABSPATH')) die('No direct access allowed');

class AhoiBackups_Updater {

	const REPOSITORY = 'istefan/ahoibackups';

	const SLUG = 'ahoibackups';

	const CACHE_KEY = 'ahoibackups_latest_release';

	private $basename;

	private $version;

	/**
	 * Constructor
	 *
	 * @param String $plugin_file - the full path of the main plugin file
	 * @param String $version     - the installed version
	 */
	public function __construct($plugin_file, $version) {
		$this->basename = plugin_basename($plugin_file);
		$this->version = $version;

		add_filter('update_plugins_github.com', array($this, 'update_data'), 10, 3);
		add_filter('plugins_api', array($this, 'plugin_information'), 20, 3);
		add_filter('upgrader_source_selection', array($this, 'fix_source_folder'), 10, 4);
		add_action('upgrader_process_complete', array($this, 'purge_cache'), 10, 0);
		add_filter('plugin_row_meta', array($this, 'plugin_row_meta'), 10, 2);
		add_action('load-plugins.php', array($this, 'maybe_check_now'));
		add_action('admin_notices', array($this, 'show_check_result'));
		add_action('network_admin_notices', array($this, 'show_check_result'));
	}

	/**
	 * Get the latest release. The result is cached, also if it is a failure: GitHub only allows a limited number of requests per hour.
	 *
	 * @return Array|Boolean - keys version, package, url, notes, published; or false
	 */
	private function get_release() {

		$release = get_site_transient(self::CACHE_KEY);

		if (!is_array($release)) {

			$release = array();

			$response = wp_remote_get('https://api.github.com/repos/'.self::REPOSITORY.'/releases/latest', array(
				'timeout' => 10,
				'headers' => array('Accept' => 'application/vnd.github+json'),
				// Replaces the default of WordPress, which contains the address of the site
				'user-agent' => 'Ahoi-Backups-Updater',
			));

			if (!is_wp_error($response) && 200 === (int) wp_remote_retrieve_response_code($response)) {
				$data = json_decode(wp_remote_retrieve_body($response), true);

				if (is_array($data) && !empty($data['tag_name'])) {
					$package = isset($data['zipball_url']) ? $data['zipball_url'] : '';
					foreach (isset($data['assets']) ? (array) $data['assets'] : array() as $asset) {
						if (!empty($asset['browser_download_url']) && preg_match('/\.zip$/i', $asset['browser_download_url'])) {
							$package = $asset['browser_download_url'];
							break;
						}
					}

					$release = array(
						'version' => ltrim($data['tag_name'], 'vV'),
						'package' => $package,
						'url' => isset($data['html_url']) ? $data['html_url'] : '',
						'notes' => isset($data['body']) ? $data['body'] : '',
						'published' => isset($data['published_at']) ? $data['published_at'] : '',
					);
				}
			}

			set_site_transient(self::CACHE_KEY, $release, $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
		}

		return empty($release['version']) ? false : $release;
	}

	/**
	 * WordPress filter update_plugins_github.com. It is called for all plugins which are hosted there. WordPress itself compares the versions.
	 *
	 * @param Array|Boolean $update
	 * @param Array         $plugin_data
	 * @param String        $plugin_file
	 *
	 * @return Array|Boolean
	 */
	public function update_data($update, $plugin_data, $plugin_file) {
		if ($plugin_file !== $this->basename) return $update;

		$release = $this->get_release();
		if (!$release) return $update;

		return array(
			'id' => 'https://github.com/'.self::REPOSITORY,
			'slug' => self::SLUG,
			'version' => $release['version'],
			'url' => 'https://github.com/'.self::REPOSITORY,
			'package' => $release['package'],
			'requires' => isset($plugin_data['RequiresWP']) ? $plugin_data['RequiresWP'] : '',
			'requires_php' => isset($plugin_data['RequiresPHP']) ? $plugin_data['RequiresPHP'] : '',
		);
	}

	/**
	 * WordPress filter plugins_api: supplies the content of the "View details" window
	 *
	 * @param Boolean|Object|Array $result
	 * @param String               $action
	 * @param Object               $args
	 *
	 * @return Boolean|Object|Array
	 */
	public function plugin_information($result, $action, $args) {
		if ('plugin_information' !== $action || empty($args->slug) || self::SLUG !== $args->slug) return $result;

		$release = $this->get_release();
		$notes = $release ? $release['notes'] : '';

		return (object) array(
			'name' => 'Ahoi Backups',
			'slug' => self::SLUG,
			'version' => $release ? $release['version'] : $this->version,
			'author' => '<a href="https://www.ahoi.ro/">Stefan Iftimie</a>',
			'homepage' => 'https://github.com/'.self::REPOSITORY,
			'last_updated' => $release ? $release['published'] : '',
			'download_link' => $release ? $release['package'] : '',
			'sections' => array(
				'description' => '<p>'.esc_html__('Backs up your files and database on a schedule, stores the backups on your server and in your Google Drive, and restores them with a few clicks.', 'ahoibackups').'</p>',
				'changelog' => $notes ? wpautop(esc_html($notes)) : '<p>'.esc_html__('See the releases page on GitHub.', 'ahoibackups').'</p>',
			),
		);
	}

	/**
	 * WordPress filter upgrader_source_selection: the folder in a source archive is called owner-repository-hash. It must have the name of the installed folder, or else WordPress would install a second copy.
	 *
	 * @param String|WP_Error $source
	 * @param String          $remote_source
	 * @param Object          $upgrader
	 * @param Array           $hook_extra
	 *
	 * @return String|WP_Error
	 */
	public function fix_source_folder($source, $remote_source, $upgrader, $hook_extra = array()) {// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WordPress filter
		global $wp_filesystem;

		if (is_wp_error($source) || !isset($hook_extra['plugin']) || $hook_extra['plugin'] !== $this->basename) return $source;

		$target = trailingslashit($remote_source).dirname($this->basename);
		if (untrailingslashit($source) === $target) return $source;

		if ($wp_filesystem && $wp_filesystem->move(untrailingslashit($source), $target, true)) return trailingslashit($target);

		return new WP_Error('ahoibackups_rename_failed', __('The folder of the update could not be renamed.', 'ahoibackups'));
	}

	/**
	 * Forget the cached release
	 */
	public function purge_cache() {
		delete_site_transient(self::CACHE_KEY);
	}

	/**
	 * Add a "Check for updates" link on the Plugins screen
	 *
	 * @param Array  $links
	 * @param String $file
	 *
	 * @return Array
	 */
	public function plugin_row_meta($links, $file) {
		if ($file === $this->basename && current_user_can('update_plugins')) {
			$links[] = '<a href="'.esc_url(wp_nonce_url(self_admin_url('plugins.php?ahoibackups_check_updates=1'), 'ahoibackups_check_updates')).'">'.esc_html__('Check for updates', 'ahoibackups').'</a>';
		}
		return $links;
	}

	/**
	 * Check for an update when the link was used
	 */
	public function maybe_check_now() {
		if (!isset($_GET['ahoibackups_check_updates']) || !current_user_can('update_plugins')) return;

		check_admin_referer('ahoibackups_check_updates');
		$this->purge_cache();
		delete_site_transient('update_plugins');
		wp_update_plugins();
		wp_safe_redirect(self_admin_url('plugins.php?ahoibackups_checked=1'));
		exit;
	}

	/**
	 * Show the result after the "Check for updates" link was used
	 */
	public function show_check_result() {
		global $pagenow;
		if ('plugins.php' !== $pagenow || !isset($_GET['ahoibackups_checked']) || !current_user_can('update_plugins')) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message

		$release = $this->get_release();
		$type = 'success';

		if (!$release) {
			$type = 'warning';
			$message = __('No published release was found on GitHub.', 'ahoibackups');
		} elseif (version_compare($release['version'], $this->version, '>')) {
			$type = 'info';
			/* translators: %s: version number */
			$message = sprintf(__('Version %s is available.', 'ahoibackups'), $release['version']);
		} else {
			$message = __('You have the latest version.', 'ahoibackups');
		}

		echo '<div class="notice notice-'.esc_attr($type).' is-dismissible"><p><strong>Ahoi Backups:</strong> '.esc_html($message).'</p></div>';
	}
}
