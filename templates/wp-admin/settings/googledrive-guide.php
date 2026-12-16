<?php if (!defined('ABSPATH')) die('No direct access allowed'); // The names of Google's buttons and pages are not translated ?>
<div class="ahoi-googledrive-guide">
	<p><?php esc_html_e('You do this only once. It is free, takes about 10 to 15 minutes, and does not need a bank card. Google sometimes changes the names of its buttons, so small differences are possible.', 'ahoibackups'); ?></p>

	<h4><?php esc_html_e('1. Create a project', 'ahoibackups'); ?></h4>
	<ol>
		<li><?php echo wp_kses_post(__('Open the <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud console</a> and log in with your Google account. On your first visit, choose your country and accept the terms. You can ignore the offer of a free trial.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('At the top, press the project selector, and then <strong>New project</strong>.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('Enter a name, e.g. "Ahoi Backups", and press <strong>Create</strong>.', 'ahoibackups')); ?></li>
		<li><?php esc_html_e('Open the project selector again and choose the new project. Its name must be shown at the top during all the next steps.', 'ahoibackups'); ?></li>
	</ol>

	<h4><?php esc_html_e('2. Turn on the Google Drive API', 'ahoibackups'); ?></h4>
	<ol>
		<li><?php esc_html_e('Type "Google Drive API" in the search box at the top, and open the result with this name.', 'ahoibackups'); ?></li>
		<li><?php echo wp_kses_post(__('Press <strong>Enable</strong> and wait for the page to load.', 'ahoibackups')); ?></li>
	</ol>

	<h4><?php esc_html_e('3. Set up the consent screen', 'ahoibackups'); ?></h4>
	<ol>
		<li><?php echo wp_kses_post(__('Search for "Google Auth Platform" (or "OAuth consent screen"), open it, and press <strong>Get started</strong>.', 'ahoibackups')); ?></li>
		<li><?php esc_html_e('Enter an app name, e.g. "Ahoi Backups", and your email address as the support email.', 'ahoibackups'); ?></li>
		<li><?php echo wp_kses_post(__('Under <strong>Audience</strong>, choose <strong>External</strong>. Enter your email address as the contact address.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('Accept the policy and press <strong>Create</strong>. Do not upload a logo, because Google may then want to verify the app.', 'ahoibackups')); ?></li>
	</ol>

	<h4><?php esc_html_e('4. Publish the app', 'ahoibackups'); ?></h4>
	<ol>
		<li><?php echo wp_kses_post(__('In the menu on the left, open <strong>Audience</strong>.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('Press <strong>Publish app</strong> and confirm. The status must change from "Testing" to "In production".', 'ahoibackups')); ?></li>
		<li><?php esc_html_e('Do not skip this: while the app is in testing, Google ends the connection after 7 days. Publishing does not give anyone access to your files.', 'ahoibackups'); ?></li>
	</ol>

	<h4><?php esc_html_e('5. Create the client', 'ahoibackups'); ?></h4>
	<ol>
		<li><?php echo wp_kses_post(__('In the menu on the left, open <strong>Clients</strong> and press <strong>Create client</strong>.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('As the application type, choose <strong>Web application</strong>. The name can be anything.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('Leave <strong>Authorized JavaScript origins</strong> empty.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('Under <strong>Authorized redirect URIs</strong>, press <strong>Add URI</strong> and paste the address shown above this guide, exactly as it is.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('Press <strong>Create</strong>, and copy the client ID and the client secret right away to a safe place. Google may not show the secret again.', 'ahoibackups')); ?></li>
	</ol>

	<h4><?php esc_html_e('6. Connect the plugin', 'ahoibackups'); ?></h4>
	<ol>
		<li><?php esc_html_e('On this page, turn on "Send backups to Google Drive", enter the client ID and the client secret, and save the changes.', 'ahoibackups'); ?></li>
		<li><?php esc_html_e('Press "Connect to Google Drive", and choose the account in which you want to keep the backups.', 'ahoibackups'); ?></li>
		<li><?php echo wp_kses_post(__('If Google says that it has not verified the app, press <strong>Advanced</strong> and continue: it is the app which you have just created.', 'ahoibackups')); ?></li>
		<li><?php echo wp_kses_post(__('If there is a checkbox for access to Google Drive, select it, and then press <strong>Continue</strong>.', 'ahoibackups')); ?></li>
		<li><?php esc_html_e('Press "Backup Now" in the first tab, and check that the backup has arrived in your Google Drive.', 'ahoibackups'); ?></li>
	</ol>

	<h4><?php esc_html_e('For another site', 'ahoibackups'); ?></h4>
	<p><?php esc_html_e('Do not repeat all the steps. Open the same client in the Google Cloud console, add the redirect URI of the other site, and use the same client ID and client secret there.', 'ahoibackups'); ?></p>
	<p><?php esc_html_e('Google only accepts sites with a public domain name which use https.', 'ahoibackups'); ?></p>

	<h4><?php esc_html_e('If there is an error', 'ahoibackups'); ?></h4>
	<ul class="ul-disc">
		<li><code>redirect_uri_mismatch</code>: <?php esc_html_e('The redirect URI in the Google Cloud console is not identical to the one above. Copy it again. A change can take a few minutes to have effect.', 'ahoibackups'); ?></li>
		<li><code>invalid_client</code>: <?php esc_html_e('The client ID or the client secret is wrong. Often there is an extra space.', 'ahoibackups'); ?></li>
		<li><code>access_denied</code>: <?php esc_html_e('The app is still in testing (step 4), or you did not give the permission.', 'ahoibackups'); ?></li>
		<li><code>accessNotConfigured</code>: <?php esc_html_e('The Google Drive API is not turned on, or it is turned on in another project (step 2).', 'ahoibackups'); ?></li>
		<li><?php esc_html_e('If the connection ends after a week, the app was in testing: publish it (step 4), and then connect again.', 'ahoibackups'); ?></li>
	</ul>
	<p><strong><?php esc_html_e('Keep the client secret private: do not send it to anyone, and do not show it in screenshots.', 'ahoibackups'); ?></strong></p>
</div>
