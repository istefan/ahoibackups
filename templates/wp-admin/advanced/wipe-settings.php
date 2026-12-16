<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div class="advanced_tools wipe_settings hidden">
	<h2><?php esc_html_e('Wipe settings', 'ahoibackups'); ?></h2>
	<p><?php esc_html_e('This puts all the settings back to their defaults, removes the connection to Google Drive, and stops backups which are in progress. Your existing backups are not deleted.', 'ahoibackups'); ?></p>
	<form method="post" action="<?php echo esc_url($ahoibackups_admin->page_url('expert')); ?>">
		<input type="hidden" name="action" value="ahoi_wipesettings">
		<input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('ahoibackups-wipe-setting-nonce')); ?>">
		<p><button type="submit" class="button" onclick="return confirm('<?php echo esc_js(__('This will delete all your Ahoi Backups settings - are you sure you want to do this?', 'ahoibackups')); ?>');"><?php esc_html_e('Wipe settings', 'ahoibackups'); ?></button></p>
	</form>
</div>
