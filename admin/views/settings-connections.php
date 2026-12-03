<?php
/**
 * Settings > SMTP: the saved sending connections, one of them the default.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$conns     = Ufmail_Connections::all();
$providers = Ufmail_Providers::all();
$edit      = isset( $_GET['conn'] ) ? sanitize_text_field( wp_unslash( $_GET['conn'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which screen to show.
$pick      = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$back      = Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'smtp' ) );
$me        = wp_get_current_user();
$groups    = array(
	'api'  => __( 'Sending services (recommended)', 'ufirstmail' ),
	'smtp' => __( 'SMTP', 'ufirstmail' ),
	'mail' => __( 'This server', 'ufirstmail' ),
);

// A form for one connection: new (with a provider) or existing.
if ( '' !== $edit && ( 'new' !== $edit || isset( $providers[ $pick ] ) ) && ( 'new' === $edit || isset( $conns[ $edit ] ) ) ) :
	$existing = 'new' === $edit ? null : Ufmail_Connections::get( $edit );
	$slug     = $existing ? $existing['provider'] : $pick;
	$p        = $providers[ $slug ];
	$saved    = $existing ? $existing['cfg'] : array();
	?>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php echo esc_html( $existing ? $existing['name'] : $p['label'] ); ?></h2><a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to connections', 'ufirstmail' ); ?></a></header>
		<?php if ( ! empty( $p['help'] ) ) : ?><p class="ufmail-muted" style="margin-top:0;"><?php echo esc_html( $p['help'] ); ?></p><?php endif; ?>
		<?php echo wp_kses( Ufmail_UI::form_open( 'conn_save' ), Ufmail_UI::allowed_html() ); ?>
			<input type="hidden" name="provider" value="<?php echo esc_attr( $slug ); ?>">
			<input type="hidden" name="id" value="<?php echo esc_attr( $existing ? $existing['id'] : '' ); ?>">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Name', 'ufirstmail' ); ?></span><input type="text" name="name" maxlength="60" value="<?php echo esc_attr( $existing ? $existing['name'] : $p['label'] ); ?>"></label>
			<div class="ufmail-row">
			<?php foreach ( $p['fields'] as $f ) : ?>
				<?php $val = $saved[ $f['key'] ] ?? $f['default']; ?>
				<label class="ufmail-field"><span class="l"><?php echo esc_html( $f['label'] ); ?><?php echo $f['required'] ? ' *' : ''; ?></span>
					<?php if ( $f['options'] ) : ?>
						<?php echo wp_kses( Ufmail_UI::select( 'fields[' . $f['key'] . ']', $f['options'], $val ), Ufmail_UI::allowed_html() ); ?>
					<?php elseif ( $f['secret'] ) : ?>
						<input type="password" name="fields[<?php echo esc_attr( $f['key'] ); ?>]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== ( $saved[ $f['key'] ] ?? '' ) ? __( 'Saved. Leave blank to keep it.', 'ufirstmail' ) : '' ); ?>">
					<?php else : ?>
						<input type="text" name="fields[<?php echo esc_attr( $f['key'] ); ?>]" value="<?php echo esc_attr( $val ); ?>" placeholder="<?php echo esc_attr( $f['placeholder'] ); ?>" autocomplete="off">
					<?php endif; ?>
					<?php if ( '' !== $f['help'] ) : ?><small><?php echo esc_html( $f['help'] ); ?></small><?php endif; ?>
				</label>
			<?php endforeach; ?>
			</div>
			<?php if ( 'api' === $p['type'] ) : ?><p class="ufmail-help"><?php esc_html_e( 'Secrets are stored encrypted and are never shown again.', 'ufirstmail' ); ?></p><?php endif; ?>
			<button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Save connection', 'ufirstmail' ); ?></button>
		</form>
	</section>
	<?php
	Ufmail_UI::footer();
	return;
endif;

// Choosing a provider for a new connection.
if ( 'new' === $edit ) :
	?>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Choose your email service', 'ufirstmail' ); ?></h2><a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to connections', 'ufirstmail' ); ?></a></header>
		<?php foreach ( $groups as $gtype => $glabel ) : ?>
			<?php $in_group = array_filter( $providers, function ( $p ) use ( $gtype ) { return $gtype === $p['type']; } ); ?>
			<?php if ( $in_group ) : ?>
				<h3 class="ufmail-tiles-head"><?php echo esc_html( $glabel ); ?></h3>
				<div class="ufmail-tiles">
					<?php foreach ( $in_group as $slug => $p ) : ?>
						<a class="ufmail-tile" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'smtp', 'conn' => 'new', 'provider' => $slug ) ) ); ?>"><span class="ufmail-tile__mark" aria-hidden="true"><?php echo esc_html( strtoupper( substr( wp_strip_all_tags( $p['label'] ), 0, 1 ) ) ); ?></span><span class="ufmail-tile__name"><?php echo esc_html( $p['label'] ); ?></span></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	</section>
	<?php
	Ufmail_UI::footer();
	return;
endif;

// The list.
$default = Ufmail_Connections::default_id();
?>
<div class="ufmail-grid ufmail-grid--side"><div>
	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Sending connections', 'ufirstmail' ); ?></h2><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'smtp', 'conn' => 'new' ) ) ); ?>">+ <?php esc_html_e( 'Add connection', 'ufirstmail' ); ?></a></header>
		<?php if ( ! $conns ) : ?>
			<p class="ufmail-muted" style="padding:6px 22px 18px;margin:0;"><?php echo esc_html( Ufmail_SMTP::is_smtp() ? __( 'Email is sent through the SMTP details you saved earlier. Add a connection to choose a different service or to keep several.', 'ufirstmail' ) : __( 'No connection yet, so email goes out through this server\'s own mail function, which often lands in spam. Add a connection to send through a proper email service.', 'ufirstmail' ) ); ?></p>
		<?php else : ?>
			<table class="ufmail-table"><thead><tr><th><?php esc_html_e( 'Connection', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Service', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( $conns as $id => $c ) : ?>
				<tr>
					<td><strong class="t"><?php echo esc_html( $c['name'] ); ?></strong>
						<?php echo wp_kses( $c['default'] ? Ufmail_UI::pill( __( 'Default', 'ufirstmail' ), 'ok' ) : '', Ufmail_UI::allowed_html() ); ?>
						<?php echo wp_kses( $c['fallback'] ? Ufmail_UI::pill( __( 'Spare', 'ufirstmail' ), 'info' ) : '', Ufmail_UI::allowed_html() ); ?></td>
					<td><?php echo esc_html( $c['label'] ); ?> <span class="sub"><?php echo esc_html( 'api' === $c['type'] ? __( 'API', 'ufirstmail' ) : ( 'smtp' === $c['type'] ? 'SMTP' : '' ) ); ?></span></td>
					<td>
						<?php if ( ! empty( $c['tested']['at'] ) ) : ?>
							<?php echo wp_kses( ! empty( $c['tested']['ok'] ) ? Ufmail_UI::pill( __( 'Test passed', 'ufirstmail' ), 'ok' ) : Ufmail_UI::pill( __( 'Test failed', 'ufirstmail' ), 'bad' ), Ufmail_UI::allowed_html() ); ?>
							<span class="sub" title="<?php echo esc_attr( (string) ( $c['tested']['message'] ?? '' ) ); ?>"><?php echo esc_html( /* translators: %s: a time span such as "5 minutes". */ sprintf( __( '%s ago', 'ufirstmail' ), human_time_diff( (int) $c['tested']['at'], time() ) ) ); ?></span>
						<?php else : ?><span class="ufmail-muted"><?php esc_html_e( 'Not tested yet', 'ufirstmail' ); ?></span><?php endif; ?>
					</td>
					<td style="white-space:nowrap;text-align:right;">
						<a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'smtp', 'conn' => $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'ufirstmail' ); ?></a>
						<?php if ( ! $c['default'] ) : ?>
							<?php echo wp_kses( Ufmail_UI::form_open( 'conn_default', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><button class="ufmail-btn ufmail-btn--small"><?php esc_html_e( 'Make default', 'ufirstmail' ); ?></button></form>
						<?php endif; ?>
						<?php echo wp_kses( Ufmail_UI::form_open( 'conn_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-confirm="<?php esc_attr_e( 'Delete this connection?', 'ufirstmail' ); ?>"><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button></form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</section>

	<?php
	$imports = Ufmail_Import_SMTP::found();
	$skipped = Ufmail_Import_SMTP::skipped();
	if ( $imports || $skipped ) :
		$my_from = (string) Ufmail_Settings::get( 'from_email' );
		?>
	<section class="ufmail-card" style="max-width:760px;" id="ufmail-import-smtp">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Import from another plugin', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'These sending settings are saved by another SMTP plugin on this site. Importing copies them into a new connection here. The other plugin\'s settings are not changed.', 'ufirstmail' ); ?></p>
		<?php foreach ( $imports as $ikey => $imp ) : ?>
			<?php
			$iprov = $providers[ $imp['provider'] ];
			$added = Ufmail_Import_SMTP::already_added( $imp );
			?>
			<div style="border-top:1px solid var(--ufmail-line, #e5e7eb);padding:14px 0;">
				<?php echo wp_kses( Ufmail_UI::form_open( 'conn_import' ), Ufmail_UI::allowed_html() ); ?>
					<input type="hidden" name="key" value="<?php echo esc_attr( $ikey ); ?>">
					<p style="margin:0 0 6px;"><strong><?php echo esc_html( $imp['label'] ); ?></strong>
						<span class="ufmail-muted"><?php echo esc_html( /* translators: %s: a plugin name such as "WP Mail SMTP". */ sprintf( __( 'from %s', 'ufirstmail' ), $imp['source'] ) ); ?></span>
						<?php echo wp_kses( $added ? Ufmail_UI::pill( __( 'Already added', 'ufirstmail' ), 'muted' ) : '', Ufmail_UI::allowed_html() ); ?>
						<?php if ( '' !== $imp['summary'] ) : ?><br><span class="ufmail-muted"><?php echo esc_html( $imp['summary'] ); ?></span><?php endif; ?>
					</p>
					<?php foreach ( $iprov['fields'] as $f ) : ?>
						<?php if ( in_array( $f['key'], $imp['missing'], true ) ) : ?>
							<label class="ufmail-field"><span class="l"><?php echo esc_html( $f['label'] ); ?></span>
								<input type="password" name="secret[<?php echo esc_attr( $f['key'] ); ?>]" value="" autocomplete="new-password">
								<small><?php echo esc_html( ! empty( $imp['note'] ) ? $imp['note'] : /* translators: %s: a plugin name such as "WP Mail SMTP". */ sprintf( __( 'UfirstMail could not read this from %s. Type it here.', 'ufirstmail' ), $imp['source'] ) ); ?></small>
							</label>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if ( is_email( $imp['from_email'] ) && strtolower( $imp['from_email'] ) !== strtolower( $my_from ) ) : ?>
						<label style="display:flex;gap:8px;align-items:center;margin:0 0 10px;"><input type="checkbox" name="use_from" value="1">
							<?php echo esc_html( /* translators: %s: a sender such as "Shop <hello@example.com>". */ sprintf( __( 'Also send from %s', 'ufirstmail' ), trim( $imp['from_name'] . ' <' . $imp['from_email'] . '>' ) ) ); ?></label>
					<?php endif; ?>
					<button class="ufmail-btn ufmail-btn--small<?php echo $added ? '' : ' ufmail-btn--primary'; ?>"><?php echo esc_html( $added ? __( 'Import again', 'ufirstmail' ) : __( 'Import', 'ufirstmail' ) ); ?></button>
				</form>
			</div>
		<?php endforeach; ?>
		<?php foreach ( $skipped as $skip ) : ?>
			<p class="ufmail-muted" style="border-top:1px solid var(--ufmail-line, #e5e7eb);padding-top:12px;margin:0 0 4px;"><strong><?php echo esc_html( $skip['source'] ); ?>:</strong> <?php echo esc_html( $skip['reason'] ); ?></p>
		<?php endforeach; ?>
	</section>
	<?php endif; ?>

	<?php if ( count( $conns ) > 1 ) : ?>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'If the default connection fails', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Pick a spare connection. When the default one cannot send because of a problem with the service (sign-in, outage), UfirstMail tries the spare once. A bad address or a "slow down" message from the service does not trigger it.', 'ufirstmail' ); ?></p>
		<?php echo wp_kses( Ufmail_UI::form_open( 'conn_fallback' ), Ufmail_UI::allowed_html() ); ?>
			<?php
			$opts = array( '' => __( 'No spare connection', 'ufirstmail' ) );
			foreach ( $conns as $id => $c ) {
				if ( $id !== $default ) {
					$opts[ $id ] = $c['name'];
				}
			}
			echo wp_kses( Ufmail_UI::select( 'id', $opts, Ufmail_Connections::fallback_id() ), Ufmail_UI::allowed_html() );
			?>
			<button class="ufmail-btn"><?php esc_html_e( 'Save', 'ufirstmail' ); ?></button>
		</form>
	</section>
	<?php endif; ?>

	<?php echo wp_kses( Ufmail_UI::form_open( 'settings_save' ), Ufmail_UI::allowed_html() ); ?>
	<input type="hidden" name="tab" value="smtp">
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'WordPress email', 'ufirstmail' ); ?></h2></header>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'smtp_all_mail', Ufmail_Settings::get( 'smtp_all_mail' ), __( 'Use the default connection for all WordPress email too', 'ufirstmail' ), __( 'Password resets, order emails and anything else the site sends will go through it as well.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'smtp_force_from', Ufmail_Settings::get( 'smtp_force_from' ), __( 'Always use my From address for WordPress email', 'ufirstmail' ), __( 'Most services reject WordPress\'s default sender (wordpress@yoursite). Your From address is set in General.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'log_all_mail', Ufmail_Settings::get( 'log_all_mail' ), __( 'Record WordPress email in the log', 'ufirstmail' ), __( 'So you can see whether password resets and similar emails were sent.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Save', 'ufirstmail' ); ?></button>
	</section>
	</form>

	<?php
	$dc     = Ufmail_Connections::default_connection();
	$format = $dc ? Ufmail_Providers::webhook_format( $dc['provider'] ) : '';
	if ( $dc && '' !== $format && 'ses' !== $format ) :
		$hook = Ufmail_Util::url( 'bounce', array( 'key' => Ufmail_Settings::get( 'bounce_key' ), 'provider' => $format ) );
		?>
	<section class="ufmail-card" style="max-width:760px;">
		<header class="ufmail-card__head"><h2><?php echo esc_html( /* translators: %s: the name of a sending service. */ sprintf( __( '%s bounce and complaint notices', 'ufirstmail' ), $providers[ $dc['provider'] ]['label'] ) ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Add this address as a webhook in your account for bounces and spam complaints. UfirstMail then stops emailing those people. The address must be reachable from the internet over HTTPS, so it will not work on a local test site.', 'ufirstmail' ); ?></p>
		<code class="ufmail-code" id="ufmail-bounce-hook" style="word-break:break-all;display:block;"><?php echo esc_html( $hook ); ?></code>
		<button type="button" class="ufmail-btn ufmail-btn--small" data-copy="#ufmail-bounce-hook"><?php esc_html_e( 'Copy address', 'ufirstmail' ); ?></button>
	</section>
	<?php endif; ?>
</div>
<aside>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Test a connection', 'ufirstmail' ); ?></h2></header>
		<?php if ( ! $conns ) : ?>
			<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Add a connection first.', 'ufirstmail' ); ?></p>
		<?php else : ?>
			<?php echo wp_kses( Ufmail_UI::form_open( 'conn_test' ), Ufmail_UI::allowed_html() ); ?>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Connection', 'ufirstmail' ); ?></span>
					<?php echo wp_kses( Ufmail_UI::select( 'id', wp_list_pluck( $conns, 'name' ), $default ), Ufmail_UI::allowed_html() ); ?></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Send a real test email to', 'ufirstmail' ); ?></span><input type="email" name="to" value="<?php echo esc_attr( $me->user_email ); ?>"></label>
				<button class="ufmail-btn ufmail-btn--primary" name="mode" value="send"><?php esc_html_e( 'Send test email', 'ufirstmail' ); ?></button>
				<button class="ufmail-btn" name="mode" value="connect"><?php esc_html_e( 'Test sign-in only (SMTP)', 'ufirstmail' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
</aside></div>
<?php Ufmail_UI::footer(); ?>
