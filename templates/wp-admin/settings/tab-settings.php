<?php if (!defined('ABSPATH')) die('No direct access allowed'); ?>
<div id="ahoi-navtab-settings-content">
	<form method="post" action="<?php echo esc_url($ahoibackups_admin->page_url('settings')); ?>">
		<?php $ahoibackups_admin->settings_formcontents(); ?>
	</form>
</div>
