<?php

if (!defined('ABSPATH')) die('No direct access allowed');

if (!class_exists('WP_Upgrader_Skin')) require_once(ABSPATH.'wp-admin/includes/class-wp-upgrader.php');

abstract class Ahoi_Restorer_Skin_Main extends WP_Upgrader_Skin {

	// @codingStandardsIgnoreStart
	public function header() {}
	public function footer() {}
	public function bulk_header() {}
	public function bulk_footer() {}
	// @codingStandardsIgnoreEnd

	/**
	 * return error
	 *
	 * @param  string $error error message
	 * @return string
	 */
	public function error($error) {
		if (!$error) return;
		global $ahoibackups;
		if (is_wp_error($error)) {
			$ahoibackups->log_wp_error($error, true);
		} elseif (is_string($error)) {
			$ahoibackups->log($error);
			$ahoibackups->log($error, 'warning-restore');
		}
	}

	protected function ahoi_feedback($string) {

		if (isset($this->upgrader->strings[$string])) {
			$string = $this->upgrader->strings[$string];
		}

		if (false !== strpos($string, '%')) {
			$args = func_get_args();
			$args = array_splice($args, 1);
			if ($args) {
				$args = array_map('strip_tags', $args);
				$args = array_map('esc_html', $args);
				$string = vsprintf($string, $args);
			}
		}
		if (empty($string)) return;

		global $ahoibackups;
		// The strings of WordPress can contain entities (e.g. &#8230;), and the output is escaped later
		$ahoibackups->log_e(html_entity_decode($string, ENT_QUOTES, 'UTF-8'));
	}
}

global $ahoibackups;
$wp_version = $ahoibackups->get_wordpress_version();

if (version_compare($wp_version, '5.3', '>=')) {
	if (!class_exists('Ahoi_Restorer_Skin')) ahoi_try_include_file('includes/ahoi-restorer-skin-compatibility.php', 'require_once');
} else {
	class Ahoi_Restorer_Skin extends Ahoi_Restorer_Skin_Main {

		public function feedback($string) {
			parent::ahoi_feedback($string);
		}
	}
}
