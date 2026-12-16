<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div id="ahoi-navtab-about-content">
	<h2><?php esc_html_e('What this plugin does', 'ahoibackups'); ?></h2>
	<p><?php esc_html_e('Ahoi Backups saves a copy of your website (the database, plugins, themes, uploads and the other files in wp-content) and can put that copy back when something goes wrong.', 'ahoibackups'); ?></p>
	<ul class="ul-disc">
		<li><?php echo wp_kses_post(__('<strong>Scheduled backups.</strong> By default, a backup runs every week and the last 2 are kept. You can change both in the Settings tab.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('<strong>Manual backups.</strong> Press "Backup Now" before you update plugins or make larger changes.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('<strong>Google Drive.</strong> Connect your account in the Settings tab, and your backups are stored away from your web server.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('<strong>Restore.</strong> Choose a backup in the list and press "Restore". You can restore everything, or only some components.', 'ahoibackups')); ?></li>
	</ul>
	<p><?php esc_html_e('WordPress itself is not part of a backup: you can download it again at any time from WordPress.org. The wp-config.php file is not included either, so keep a copy of it.', 'ahoibackups'); ?></p>
	<h2><?php esc_html_e('About', 'ahoibackups'); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e('Version', 'ahoibackups'); ?></th>
			<td><?php echo esc_html($ahoibackups->version); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e('Author', 'ahoibackups'); ?></th>
			<td><a href="https://www.ahoi.ro/">Stefan Iftimie</a></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e('Plugin page', 'ahoibackups'); ?></th>
			<td><a href="https://github.com/istefan/ahoibackups">github.com/istefan/ahoibackups</a></td>
		</tr>
	</table>
</div>
