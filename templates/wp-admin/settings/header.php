<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="wrap" id="ahoi-wrap">
	<h1><?php esc_html_e('Ahoi Backups', 'ahoibackups'); ?></h1>
	<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e('Secondary menu'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The string exists within the WordPress core. ?>">
		<?php foreach ($main_tabs as $ahoi_tab => $ahoi_label) { ?>
			<a href="<?php echo esc_url($ahoibackups_admin->page_url($ahoi_tab)); ?>" class="nav-tab<?php if ($ahoi_tab === $current_tab) echo ' nav-tab-active'; ?>"<?php if ($ahoi_tab === $current_tab) echo ' aria-current="page"'; ?>><?php echo esc_html($ahoi_label); ?></a>
		<?php } ?>
	</nav>
	<div id="ahoi-insert-admin-warning"></div>
