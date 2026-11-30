<?php
/**
 * Settings in tabs: general, SMTP, sending, subscribing, API, advanced.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$tab   = Ufmail_Admin::q( 'tab', 'general' );
$tabs  = array( 'general' => __( 'General', 'ufirstmail' ), 'smtp' => 'SMTP', 'sending' => __( 'Sending', 'ufirstmail' ), 'subscribing' => __( 'Subscribing', 'ufirstmail' ), 'api' => __( 'API & websites', 'ufirstmail' ), 'advanced' => __( 'Advanced', 'ufirstmail' ) );
/** Settings tabs: key => label. Add-ons add a tab and draw it on ufmail_settings_panel_{key}. */
$tabs  = (array) apply_filters( 'ufmail_settings_tabs', $tabs );
$tab   = isset( $tabs[ $tab ] ) ? $tab : 'general';
$s     = Ufmail_Settings::all();
$me    = wp_get_current_user();

Ufmail_UI::header( __( 'Settings', 'ufirstmail' ), __( 'Your sender details, SMTP, sending limits and connections.', 'ufirstmail' ) );
?>
<nav class="ufmail-seg" style="margin-bottom:18px;" aria-label="<?php echo esc_attr__( 'Settings sections', 'ufirstmail' ); ?>">
	<?php foreach ( $tabs as $key => $label ) : ?><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => $key ) ) ); ?>" class="<?php echo $tab === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
</nav>

<?php
if ( 'smtp' === $tab ) {
	include UFMAIL_DIR . 'admin/views/settings-connections.php';
	return;
}
if ( 'api' === $tab ) {
	include UFMAIL_DIR . 'admin/views/settings-api.php';
	Ufmail_UI::footer();
	return;
}
?>
<?php echo wp_kses( Ufmail_UI::form_open( 'settings_save', 'id="ufmail-settings-form"' ), Ufmail_UI::allowed_html() ); ?>
<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">

<?php if ( 'general' === $tab ) : ?>
	<div class="ufmail-grid ufmail-grid--side"><div>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Who emails come from', 'ufirstmail' ); ?></h2></header>
		<div class="ufmail-row">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'From name', 'ufirstmail' ); ?></span><input type="text" name="from_name" value="<?php echo esc_attr( $s['from_name'] ); ?>"></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'From email', 'ufirstmail' ); ?></span><input type="email" name="from_email" value="<?php echo esc_attr( $s['from_email'] ); ?>"><small><?php esc_html_e( 'Use an address on your own domain, like hello@yourdomain.com.', 'ufirstmail' ); ?></small></label>
		</div>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Reply-to', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="email" name="reply_to" value="<?php echo esc_attr( $s['reply_to'] ); ?>"></label>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Your business', 'ufirstmail' ); ?></h2></header>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Company name', 'ufirstmail' ); ?></span><input type="text" name="company_name" value="<?php echo esc_attr( $s['company_name'] ); ?>"></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Postal address', 'ufirstmail' ); ?></span><textarea name="address" rows="3" placeholder="<?php echo esc_attr__( '12 Example Street
Lagos, Nigeria', 'ufirstmail' ); ?>"><?php echo esc_textarea( $s['address'] ); ?></textarea><small><?php esc_html_e( 'Shown in the footer of every email. Most countries (CAN-SPAM, GDPR guidance) require a real postal address in marketing email.', 'ufirstmail' ); ?></small></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Extra footer text', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="text" name="footer_text" value="<?php echo esc_attr( $s['footer_text'] ); ?>" placeholder="<?php echo esc_attr__( 'You are receiving this because you signed up at example.com.', 'ufirstmail' ); ?>"></label>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Look', 'ufirstmail' ); ?></h2></header>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Brand colour', 'ufirstmail' ); ?></span><input type="color" name="brand_color" value="<?php echo esc_attr( $s['brand_color'] ); ?>"></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Logo address', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional, a full https:// link to an image)', 'ufirstmail' ); ?></small></span><input type="url" name="logo_url" value="<?php echo esc_attr( $s['logo_url'] ); ?>" placeholder="https://"></label>
	</section>
	</div></div>

<?php elseif ( 'smtp' === $tab ) : ?>
	<div class="ufmail-grid ufmail-grid--side"><div>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'SMTP server', 'ufirstmail' ); ?></h2><?php echo wp_kses( Ufmail_SMTP::is_smtp() ? Ufmail_UI::pill( __( 'On', 'ufirstmail' ), 'ok' ) : Ufmail_UI::pill( __( 'Off', 'ufirstmail' ), 'warn' ), Ufmail_UI::allowed_html() ); ?></header>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'smtp_enabled', $s['smtp_enabled'], __( 'Send through my SMTP server', 'ufirstmail' ), __( 'Much more reliable than your web host\'s built-in mail. Use the details from your email provider (Brevo, Amazon SES, Postmark, Mailgun, Google Workspace, your host...).', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Provider', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'smtp_provider', Ufmail_SMTP::providers(), $s['smtp_provider'], 'id="ufmail-provider"' ), Ufmail_UI::allowed_html() ); ?></label>
		<div data-provider-for="custom" class="<?php echo 'custom' === $s['smtp_provider'] ? '' : 'ufmail-hide'; ?>">
			<div class="ufmail-row">
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Host', 'ufirstmail' ); ?></span><input type="text" name="smtp_host" value="<?php echo esc_attr( $s['smtp_host'] ); ?>" placeholder="smtp.example.com" autocomplete="off"></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Port', 'ufirstmail' ); ?></span><input type="number" name="smtp_port" id="ufmail-port" value="<?php echo (int) $s['smtp_port']; ?>" style="max-width:120px"><small><?php esc_html_e( '587 (TLS), 465 (SSL), 25', 'ufirstmail' ); ?></small></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Encryption', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'smtp_encryption', array( 'tls' => __( 'TLS (STARTTLS), usually port 587', 'ufirstmail' ), 'ssl' => __( 'SSL, usually port 465', 'ufirstmail' ), 'none' => __( 'None', 'ufirstmail' ) ), $s['smtp_encryption'], 'id="ufmail-enc"' ), Ufmail_UI::allowed_html() ); ?></label>
			</div>
			<?php echo wp_kses( Ufmail_UI::switch_field( 'smtp_auth', $s['smtp_auth'], __( 'My server needs a username and password', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		</div>
		<div data-provider-for="ses" class="<?php echo 'ses' === $s['smtp_provider'] ? '' : 'ufmail-hide'; ?>">
			<div class="ufmail-row">
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'AWS region', 'ufirstmail' ); ?></span><input type="text" name="ses_region" list="ufmail-regions" value="<?php echo esc_attr( $s['ses_region'] ); ?>" autocomplete="off">
					<datalist id="ufmail-regions"><?php foreach ( array( 'us-east-1', 'us-east-2', 'us-west-1', 'us-west-2', 'ca-central-1', 'sa-east-1', 'eu-west-1', 'eu-west-2', 'eu-west-3', 'eu-central-1', 'eu-north-1', 'eu-south-1', 'af-south-1', 'me-south-1', 'il-central-1', 'ap-south-1', 'ap-northeast-1', 'ap-northeast-2', 'ap-northeast-3', 'ap-southeast-1', 'ap-southeast-2' ) as $region ) : ?><option value="<?php echo esc_attr( $region ); ?>"><?php endforeach; ?></datalist>
					<small><?php esc_html_e( 'The region where your SES account and verified sender live. Connects to', 'ufirstmail' ); ?> <code><?php echo esc_html( "email-smtp.{$s['ses_region']}.amazonaws.com" ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- shown as text, not loaded. ?></code>.</small></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Send rate limit', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(emails per second)', 'ufirstmail' ); ?></small></span><input type="number" name="ses_rate" min="0" max="1000" value="<?php echo (int) $s['ses_rate']; ?>" style="max-width:140px"><small><?php esc_html_e( 'Your SES "maximum send rate" (1 in the sandbox, often 14 once approved). 0 means no limit.', 'ufirstmail' ); ?></small></label>
			</div>
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Configuration set', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="text" name="ses_config_set" value="<?php echo esc_attr( $s['ses_config_set'] ); ?>" placeholder="my-config-set"><small><?php esc_html_e( 'Only needed if you publish delivery, open or click events to SNS or CloudWatch yourself.', 'ufirstmail' ); ?></small></label>
			<p class="ufmail-help"><?php esc_html_e( 'Use the', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'SMTP credentials', 'ufirstmail' ); ?></strong> <?php esc_html_e( 'from the SES console (SMTP settings → Create SMTP credentials), not your AWS access keys or console password. The From address (or its whole domain) must be verified in SES, and a new account starts in the sandbox where you can only email verified addresses.', 'ufirstmail' ); ?></p>
		</div>
		<div class="ufmail-row">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Username', 'ufirstmail' ); ?></span><input type="text" name="smtp_user" value="<?php echo esc_attr( $s['smtp_user'] ); ?>" autocomplete="off"></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Password', 'ufirstmail' ); ?></span><input type="password" name="smtp_pass" value="" autocomplete="new-password" placeholder="<?php echo Ufmail_Settings::has_smtp_password() ? esc_attr__( '•••••••• (saved, type to change)', 'ufirstmail' ) : ''; ?>"><small><?php esc_html_e( 'Stored encrypted. It is never shown again after saving.', 'ufirstmail' ); ?></small></label>
		</div>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'smtp_all_mail', $s['smtp_all_mail'], __( 'Use it for all WordPress email too', 'ufirstmail' ), __( 'Password resets, order emails and anything else the site sends will go through this server as well.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'smtp_force_from', $s['smtp_force_from'], __( 'Always use my From address for WordPress email', 'ufirstmail' ), __( 'Most SMTP servers reject WordPress\'s default sender (wordpress@yoursite).', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'log_all_mail', $s['log_all_mail'], __( 'Record WordPress email in the log', 'ufirstmail' ), __( 'So you can see whether password resets and similar emails were sent.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
	</section>
	<section class="ufmail-card <?php echo 'ses' === $s['smtp_provider'] ? '' : 'ufmail-hide'; ?>" data-provider-for="ses">
		<?php $ses_last = Ufmail_SES::last_event(); ?>
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Amazon SES bounce and complaint notices', 'ufirstmail' ); ?></h2><?php echo wp_kses( $ses_last ? Ufmail_UI::pill( __( 'Connected', 'ufirstmail' ), 'ok' ) : Ufmail_UI::pill( __( 'Not connected yet', 'ufirstmail' ), 'warn' ), Ufmail_UI::allowed_html() ); ?></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'SES only tells you about bounces and spam complaints afterwards, through Amazon SNS. Connecting it keeps bad addresses off your list, and Amazon watches these rates: too many bounces or complaints can get sending paused.', 'ufirstmail' ); ?></p>
		<ol class="ufmail-steps-list">
			<li><?php esc_html_e( 'In the SES console, open', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'Verified identities', 'ufirstmail' ); ?></strong><?php esc_html_e( ', pick your sending domain, and under', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'Notifications', 'ufirstmail' ); ?></strong> <?php esc_html_e( 'choose (or create) an SNS topic for', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'Bounce', 'ufirstmail' ); ?></strong> <?php esc_html_e( 'and', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'Complaint', 'ufirstmail' ); ?></strong> <?php esc_html_e( 'feedback.', 'ufirstmail' ); ?></li>
			<li><?php esc_html_e( 'In', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'Amazon SNS', 'ufirstmail' ); ?></strong><?php esc_html_e( ', open that topic and create a subscription with protocol', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'HTTPS', 'ufirstmail' ); ?></strong> <?php esc_html_e( 'and this endpoint:', 'ufirstmail' ); ?>
				<code class="ufmail-code" id="ufmail-ses-hook" style="word-break:break-all;"><?php echo esc_html( Ufmail_SES::endpoint_url() ); ?></code>
				<button type="button" class="ufmail-btn ufmail-btn--small" data-copy="#ufmail-ses-hook"><?php esc_html_e( 'Copy address', 'ufirstmail' ); ?></button></li>
			<li><?php esc_html_e( 'Amazon sends a confirmation request. It is confirmed automatically, and this card turns to', 'ufirstmail' ); ?> <strong><?php esc_html_e( 'Connected', 'ufirstmail' ); ?></strong>.</li>
		</ol>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Only accept this topic', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional, recommended)', 'ufirstmail' ); ?></small></span><input type="text" name="ses_topic_arn" value="<?php echo esc_attr( $s['ses_topic_arn'] ); ?>" placeholder="arn:aws:sns:us-east-1:123456789012:ses-feedback"><small><?php esc_html_e( 'If filled in, notices from any other SNS topic are refused.', 'ufirstmail' ); ?></small></label>
		<?php if ( $ses_last ) : ?><p class="ufmail-help"><?php esc_html_e( 'Last notice from Amazon:', 'ufirstmail' ); ?> <?php echo esc_html( $ses_last['text'] . ', ' . human_time_diff( $ses_last['time'], time() ) . ' ago' ); ?>.</p><?php endif; ?>
		<p class="ufmail-help"><?php esc_html_e( 'The endpoint must be reachable from the internet over HTTPS, so it will not work on a local test site.', 'ufirstmail' ); ?></p>
	</section>
	</div>
	<aside>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Test it', 'ufirstmail' ); ?></h2></header>
			<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Saves your SMTP details, then signs in without sending anything.', 'ufirstmail' ); ?></p>
			<button type="button" class="ufmail-btn" id="ufmail-smtp-test"><?php esc_html_e( 'Save and test the connection', 'ufirstmail' ); ?></button>
			<div id="ufmail-smtp-result" style="margin-top:12px;" role="status"></div>
			<hr style="border:0;border-top:1px solid var(--ufmail-line);margin:18px 0;">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Send a real test email to', 'ufirstmail' ); ?></span><input type="email" id="ufmail-smtp-to" value="<?php echo esc_attr( $me->user_email ); ?>"></label>
			<button type="button" class="ufmail-btn ufmail-btn--primary" id="ufmail-smtp-send"><?php esc_html_e( 'Send test email', 'ufirstmail' ); ?></button>
			<pre id="ufmail-smtp-debug" class="ufmail-code ufmail-hide" style="margin-top:12px;max-height:220px;overflow:auto;white-space:pre-wrap;"></pre>
		</section>
	</aside></div>

<?php elseif ( 'sending' === $tab ) : ?>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Sending speed', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Sending in small batches protects your sender reputation and keeps within your email provider\'s limits.', 'ufirstmail' ); ?></p>
		<div class="ufmail-row">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Emails per batch', 'ufirstmail' ); ?></span><input type="number" name="batch_size" min="1" max="500" value="<?php echo (int) $s['batch_size']; ?>"><small><?php esc_html_e( 'A batch goes out every minute.', 'ufirstmail' ); ?></small></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Maximum per hour', 'ufirstmail' ); ?></span><input type="number" name="hourly_limit" min="0" value="<?php echo (int) $s['hourly_limit']; ?>"><small><?php esc_html_e( '0 means no limit. Many providers cap this, so check yours.', 'ufirstmail' ); ?></small></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Pause between emails (ms)', 'ufirstmail' ); ?></span><input type="number" name="send_delay_ms" min="0" max="5000" value="<?php echo (int) $s['send_delay_ms']; ?>"></label>
		</div>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Frequency limit (hours)', 'ufirstmail' ); ?></span><input type="number" name="frequency_hours" min="0" max="720" value="<?php echo (int) $s['frequency_hours']; ?>" style="max-width:120px"><small><?php esc_html_e( 'Skip anyone who already received another campaign in the last this-many hours (24 is one a day, 168 is one a week). 0 turns it off. You can override it for a single campaign. Automations are not counted.', 'ufirstmail' ); ?></small></label>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Tries per email', 'ufirstmail' ); ?></span><input type="number" name="max_attempts" min="1" max="5" value="<?php echo (int) $s['max_attempts']; ?>" style="max-width:120px"><small><?php esc_html_e( 'How many times to retry when the server says "try again later".', 'ufirstmail' ); ?></small></label>
	</section>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Tracking', 'ufirstmail' ); ?></h2></header>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'track_opens', $s['track_opens'], __( 'Track opens by default', 'ufirstmail' ), __( 'You can change it for each campaign.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'track_clicks', $s['track_clicks'], __( 'Track clicks by default', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
	</section>

<?php elseif ( 'subscribing' === $tab ) : ?>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Signing up', 'ufirstmail' ); ?></h2></header>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'double_optin', $s['double_optin'], __( 'Double opt-in', 'ufirstmail' ), __( 'New subscribers get an email and must click a link before they are added. It keeps bad addresses and spam traps off your list and protects your reputation.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Default list', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'default_list', wp_list_pluck( Ufmail_Lists::all(), 'name', 'id' ), Ufmail_Integrations::default_list_id() ), Ufmail_UI::allowed_html() ); ?><small><?php esc_html_e( 'Where signups from your theme\'s newsletter forms and other plugins go.', 'ufirstmail' ); ?></small></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Confirmation email subject', 'ufirstmail' ); ?></span><input type="text" name="confirm_subject" value="<?php echo esc_attr( $s['confirm_subject'] ); ?>"></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Confirmation email message', 'ufirstmail' ); ?></span><textarea name="confirm_message" rows="3"><?php echo esc_textarea( $s['confirm_message'] ); ?></textarea><small><?php esc_html_e( 'A "Yes, subscribe me" button is added under it.', 'ufirstmail' ); ?></small></label>
	</section>

<?php elseif ( ! in_array( $tab, array( 'general', 'smtp', 'sending', 'subscribing', 'api', 'advanced' ), true ) ) : ?>
	<?php do_action( 'ufmail_settings_panel_' . $tab, $s ); ?>

<?php else : ?>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Bounce and complaint webhook', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Bounces that happen while sending are handled automatically. If your email provider can notify a URL about later bounces and spam complaints, point it here (POST', 'ufirstmail' ); ?> <code>email</code> <?php esc_html_e( 'and', 'ufirstmail' ); ?> <code>type</code> = <code>hard</code>, <code>soft</code> <?php esc_html_e( 'or', 'ufirstmail' ); ?> <code>complaint</code>):</p>
		<code class="ufmail-code" id="ufmail-hook"><?php echo esc_html( Ufmail_Util::url( 'bounce', array( 'key' => $s['bounce_key'] ) ) ); ?></code>
		<p style="margin:10px 0 0;"><button type="button" class="ufmail-btn ufmail-btn--small" data-copy="#ufmail-hook"><?php esc_html_e( 'Copy address', 'ufirstmail' ); ?></button></p>
	</section>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Housekeeping', 'ufirstmail' ); ?></h2></header>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Keep the email log for (days)', 'ufirstmail' ); ?></span><input type="number" name="log_retention_days" min="0" value="<?php echo (int) $s['log_retention_days']; ?>" style="max-width:140px"><small><?php esc_html_e( '0 keeps everything.', 'ufirstmail' ); ?></small></label>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'delete_on_uninstall', $s['delete_on_uninstall'], __( 'Delete all data when the plugin is deleted', 'ufirstmail' ), __( 'Contacts, lists, campaigns and reports. Off by default so a reinstall never loses them.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
	</section>
<?php endif; ?>

<div class="ufmail-savebar"><button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Save settings', 'ufirstmail' ); ?></button></div>
</form>

<?php Ufmail_UI::footer(); ?>
