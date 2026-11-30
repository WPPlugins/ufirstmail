<?php
/**
 * Settings → API & websites: keys for other sites, and how to use them.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$keys     = Ufmail_API::keys();
$lists    = Ufmail_Lists::all();
$forms    = Ufmail_Forms::all();
$base     = Ufmail_API::base_url();
$new_key  = get_transient( 'ufmail_newkey_' . get_current_user_id() );
$list_ids = wp_list_pluck( $lists, 'name', 'id' );
if ( $new_key ) {
	delete_transient( 'ufmail_newkey_' . get_current_user_id() );
}
?>
<?php if ( $new_key ) : ?>
	<section class="ufmail-card" style="border-color:var(--ufmail-brand);">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Copy your new API key now', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'This is the only time it is shown. Only a scrambled version is stored, so it cannot be looked up later. If you lose it, delete the key and make a new one.', 'ufirstmail' ); ?></p>
		<code class="ufmail-code" id="ufmail-newkey" style="word-break:break-all;"><?php echo esc_html( $new_key ); ?></code>
		<p style="margin:10px 0 0;"><button type="button" class="ufmail-btn ufmail-btn--small ufmail-btn--primary" data-copy="#ufmail-newkey"><?php esc_html_e( 'Copy key', 'ufirstmail' ); ?></button></p>
	</section>
<?php endif; ?>

<div class="ufmail-grid ufmail-grid--side"><div>
	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'API keys', 'ufirstmail' ); ?></h2></header>
		<?php if ( $keys ) : ?>
		<table class="ufmail-table">
			<thead><tr><th><?php esc_html_e( 'Name', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Can do', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Allowed from', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Last used', 'ufirstmail' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $keys as $k ) : ?>
				<tr>
					<td><strong class="t"><?php echo esc_html( $k['name'] ); ?></strong><span class="sub"><code><?php echo esc_html( $k['prefix'] ); ?>…</code></span></td>
					<td><?php echo wp_kses( 'subscribe' === $k['scope'] ? Ufmail_UI::pill( __( 'Subscribe only', 'ufirstmail' ), 'ok' ) : Ufmail_UI::pill( $k['scope'], 'warn' ), Ufmail_UI::allowed_html() ); ?>
						<?php if ( ! array_key_exists( $k['scope'], Ufmail_API::scopes() ) ) : ?><span class="sub"><?php echo esc_html( Ufmail_API::scope_label( $k['scope'] ) ); ?></span><?php endif; ?>
						<?php if ( ! empty( $k['lists'] ) ) : ?><span class="sub"><?php esc_html_e( 'Lists:', 'ufirstmail' ); ?> <?php echo esc_html( implode( ', ', array_map( function ( $id ) use ( $list_ids ) { return $list_ids[ $id ] ?? '#' . $id; }, $k['lists'] ) ) ); ?></span><?php endif; ?></td>
					<td class="ufmail-muted"><?php echo $k['origins'] ? esc_html( implode( ', ', $k['origins'] ) ) : esc_html__( 'Anywhere', 'ufirstmail' ); ?></td>
					<td class="ufmail-muted"><?php echo $k['last_used'] ? esc_html( /* translators: %s: a time span such as "5 minutes". */ sprintf( __( '%s ago', 'ufirstmail' ), human_time_diff( $k['last_used'], time() ) ) ) : esc_html__( 'Never', 'ufirstmail' ); ?></td>
					<td class="actions"><?php echo wp_kses( Ufmail_UI::form_open( 'api_key_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo esc_attr( $k['id'] ); ?>"><button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-confirm="Delete this key? Any website using it will stop working straight away."><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button></form></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php else : ?>
			<?php echo wp_kses( Ufmail_UI::empty_state( __( 'No API keys yet', 'ufirstmail' ), __( 'Make a key to let another website add subscribers here, or to read your numbers from your own tools.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php endif; ?>
	</section>

	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Make a key', 'ufirstmail' ); ?></h2></header>
		<?php echo wp_kses( Ufmail_UI::form_open( 'api_key_create' ), Ufmail_UI::allowed_html() ); ?>
			<div class="ufmail-row">
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'What is it for?', 'ufirstmail' ); ?></span><input type="text" name="name" placeholder="<?php echo esc_attr__( 'Docs website', 'ufirstmail' ); ?>" required></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'What can it do?', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'scope', Ufmail_API::scopes(), 'subscribe' ), Ufmail_UI::allowed_html() ); ?></label>
			</div>
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Only allow it from these websites', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional, one per line)', 'ufirstmail' ); ?></small></span><textarea name="origins" rows="2" placeholder="<?php echo esc_attr__( 'https://docs.example.com', 'ufirstmail' ); ?>"></textarea><small><?php esc_html_e( 'Browsers on any other website are refused. This does not stop someone calling it from their own server, so never give a full-access key to a web page.', 'ufirstmail' ); ?></small></label>
			<?php if ( $lists ) : ?>
			<fieldset class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Only let it add people to', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional, none ticked means any list)', 'ufirstmail' ); ?></small></span>
				<?php foreach ( $lists as $l ) : ?><label style="display:inline-flex;gap:6px;margin:4px 14px 0 0;"><input type="checkbox" name="lists[]" value="<?php echo (int) $l->id; ?>"> <?php echo esc_html( $l->name ); ?></label><?php endforeach; ?>
			</fieldset>
			<?php endif; ?>
			<button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Create key', 'ufirstmail' ); ?></button>
		</form>
	</section>

	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Examples', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Add a subscriber from a server (use', 'ufirstmail' ); ?> <code>lists</code> <?php esc_html_e( 'by number or name-slug; leave it out for your default list):', 'ufirstmail' ); ?></p>
		<pre class="ufmail-code" style="white-space:pre-wrap;overflow:auto;">curl -X POST <?php echo esc_html( $base ); ?>subscribe \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email":"jane@example.com","first_name":"Jane","lists":["newsletter"],"tags":["docs-site"]}'</pre>
		<p class="ufmail-muted"><?php esc_html_e( 'From JavaScript on another website (use a subscribe-only key locked to that site):', 'ufirstmail' ); ?></p>
		<pre class="ufmail-code" style="white-space:pre-wrap;overflow:auto;">fetch("<?php echo esc_html( $base ); ?>subscribe", {
  method: "POST",
  headers: { "Authorization": "Bearer YOUR_API_KEY", "Content-Type": "application/json" },
  body: JSON.stringify({ email: email, first_name: name })
}).then(r =&gt; r.json()).then(console.log);</pre>
		<p class="ufmail-muted"><?php esc_html_e( 'From another WordPress site:', 'ufirstmail' ); ?></p>
		<pre class="ufmail-code" style="white-space:pre-wrap;overflow:auto;">wp_remote_post( '<?php echo esc_html( $base ); ?>subscribe', array(
  'headers' =&gt; array( 'Authorization' =&gt; 'Bearer YOUR_API_KEY' ),
  'body'    =&gt; array( 'email' =&gt; $email, 'first_name' =&gt; $name, 'ip' =&gt; $visitor_ip ),
) );</pre>
	</section>
</div>
<aside>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Connection', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'API address', 'ufirstmail' ); ?></p>
		<code class="ufmail-code" id="ufmail-api-base" style="word-break:break-all;"><?php echo esc_html( $base ); ?></code>
		<p style="margin:10px 0 0;"><button type="button" class="ufmail-btn ufmail-btn--small" data-copy="#ufmail-api-base"><?php esc_html_e( 'Copy address', 'ufirstmail' ); ?></button></p>
		<p class="ufmail-help"><?php esc_html_e( 'Send your key as', 'ufirstmail' ); ?> <code>Authorization: Bearer …</code><?php esc_html_e( '. If your host strips that header, send it as', 'ufirstmail' ); ?> <code>X-Ufmail-Key</code> <?php esc_html_e( 'instead.', 'ufirstmail' ); ?></p>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'What it can do', 'ufirstmail' ); ?></h2></header>
		<dl class="ufmail-facts" style="font-size:13px;">
			<div><dt><code>GET /ping</code></dt><dd><?php esc_html_e( 'Check the key', 'ufirstmail' ); ?></dd></div>
			<div><dt><code>GET /lists</code></dt><dd><?php esc_html_e( 'Your lists', 'ufirstmail' ); ?></dd></div>
			<div><dt><code>POST /subscribe</code></dt><dd><?php esc_html_e( 'Add a subscriber', 'ufirstmail' ); ?></dd></div>
			<?php
			/**
			 * Add-ons list their own endpoints here, as <div><dt><code>METHOD /path</code></dt><dd>what it does</dd></div>.
			 */
			do_action( 'ufmail_api_docs' );
			?>
		</dl>
		<p class="ufmail-help"><?php esc_html_e( 'Limits: 120 requests a minute for each key, and 20 sign-ups a minute from one visitor address. As on the forms, signing up never reveals whether an address was already on a list, and people who unsubscribed or bounced are not quietly re-added.', 'ufirstmail' ); ?></p>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'No code? Embed a form', 'ufirstmail' ); ?></h2></header>
		<?php if ( $forms ) : ?>
			<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Paste a form\'s code into any website. No key needed.', 'ufirstmail' ); ?></p>
			<ul style="margin:0;padding-left:18px;">
				<?php foreach ( $forms as $f ) : ?><li><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-forms', array( 'edit' => $f->id ) ) ); ?>"><?php echo esc_html( $f->name ); ?></a></li><?php endforeach; ?>
			</ul>
			<p class="ufmail-help"><?php esc_html_e( 'Open a form to copy its embed code.', 'ufirstmail' ); ?></p>
		<?php else : ?>
			<p class="ufmail-muted" style="margin:0;"><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-forms', array( 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'Create a form', 'ufirstmail' ); ?></a> <?php esc_html_e( 'and its embed code appears next to it.', 'ufirstmail' ); ?></p>
		<?php endif; ?>
	</section>
</aside></div>
