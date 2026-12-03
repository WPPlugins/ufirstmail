<?php
/**
 * Subscription forms: list and editor.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

$edit  = Ufmail_Admin::q( 'edit' );
$forms = Ufmail_Forms::all();
$lists = Ufmail_Lists::all();

if ( '' !== $edit ) :
	$form = 'new' === $edit ? null : Ufmail_Forms::get( (int) $edit );
	$cfg  = $form ? $form->cfg : Ufmail_Forms::defaults( array( 'lists' => array( Ufmail_Integrations::default_list_id() ) ) );
	Ufmail_UI::header( $form ? __( 'Edit form', 'ufirstmail' ) : __( 'New form', 'ufirstmail' ), __( 'Choose what it asks for and where signups go.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-forms' ) ) . '">' . esc_html__( '← All forms', 'ufirstmail' ) . '</a>' );
	?>
	<div class="ufmail-grid ufmail-grid--side">
	<div>
	<?php echo wp_kses( Ufmail_UI::form_open( 'form_save' ), Ufmail_UI::allowed_html() ); ?>
		<input type="hidden" name="id" value="<?php echo (int) ( $form->id ?? 0 ); ?>">
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Where signups go', 'ufirstmail' ); ?></h2></header>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Form name', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(only you see this)', 'ufirstmail' ); ?></small></span><input type="text" name="name" value="<?php echo esc_attr( $form->name ?? '' ); ?>" required placeholder="<?php echo esc_attr__( 'Footer newsletter', 'ufirstmail' ); ?>"></label>
			<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Add them to', 'ufirstmail' ); ?></span><div class="ufmail-checklist"><?php foreach ( $lists as $l ) : ?><label class="ufmail-chip"><input type="checkbox" name="f[lists][]" value="<?php echo (int) $l->id; ?>" <?php checked( in_array( (int) $l->id, (array) $cfg['lists'], true ) ); ?>> <?php echo esc_html( $l->name ); ?></label><?php endforeach; ?></div></div>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Tag them as', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="text" name="f[tags]" value="<?php echo esc_attr( implode( ', ', (array) $cfg['tags'] ) ); ?>" placeholder="website"></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Confirmation', 'ufirstmail' ); ?></span>
				<?php echo wp_kses( Ufmail_UI::select( 'f[double_optin]', array( 'inherit' => __( 'Use the site setting (Settings > Subscribing)', 'ufirstmail' ), '1' => __( 'Double opt-in: email a confirmation link first', 'ufirstmail' ), '0' => __( 'Single opt-in: subscribe straight away', 'ufirstmail' ) ), (string) $cfg['double_optin'] ), Ufmail_UI::allowed_html() ); ?></label>
			<?php echo wp_kses( Ufmail_UI::switch_field( 'f[choose_lists]', $cfg['choose_lists'], __( 'Let visitors choose their lists', 'ufirstmail' ), __( 'Shows a tick box for each list above. Only useful with more than one list.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		</section>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'What it looks like', 'ufirstmail' ); ?></h2></header>
			<?php echo wp_kses( Ufmail_UI::switch_field( 'f[show_first_name]', $cfg['show_first_name'], __( 'Ask for a first name', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
			<?php echo wp_kses( Ufmail_UI::switch_field( 'f[show_last_name]', $cfg['show_last_name'], __( 'Ask for a last name', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
			<?php echo wp_kses( Ufmail_UI::switch_field( 'f[require_name]', $cfg['require_name'], __( 'Make the first name required', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
			<div class="ufmail-row">
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Intro text', 'ufirstmail' ); ?></span><input type="text" name="f[intro]" value="<?php echo esc_attr( $cfg['intro'] ); ?>" placeholder="<?php echo esc_attr__( 'Get product news and tips.', 'ufirstmail' ); ?>"></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Email placeholder', 'ufirstmail' ); ?></span><input type="text" name="f[placeholder]" value="<?php echo esc_attr( $cfg['placeholder'] ); ?>"></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Button text', 'ufirstmail' ); ?></span><input type="text" name="f[button]" value="<?php echo esc_attr( $cfg['button'] ); ?>"></label>
			</div>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Layout', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'f[style]', Ufmail_Forms::styles(), $cfg['style'] ), Ufmail_UI::allowed_html() ); ?></label>
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Consent tick box', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional, makes it required)', 'ufirstmail' ); ?></small></span><input type="text" name="f[consent_text]" value="<?php echo esc_attr( $cfg['consent_text'] ); ?>" placeholder="<?php echo esc_attr__( 'I agree to receive emails and can unsubscribe at any time.', 'ufirstmail' ); ?>"></label>
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Thank-you message', 'ufirstmail' ); ?></span><input type="text" name="f[success]" value="<?php echo esc_attr( $cfg['success'] ); ?>" placeholder="<?php echo esc_attr__( 'Leave blank for the default', 'ufirstmail' ); ?>"></label>
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Send them to a page afterwards', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="url" name="f[redirect]" value="<?php echo esc_attr( $cfg['redirect'] ); ?>" placeholder="https://"></label>
		</section>
		<?php
		/**
		 * Add-ons add their own form settings here (inside the form, so the fields are posted on save).
		 *
		 * @param object|null $form The form row, or null for a new form.
		 * @param array       $cfg  The form's settings.
		 */
		do_action( 'ufmail_form_settings_fields', $form, $cfg );
		?>
		<div class="ufmail-savebar"><button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Save form', 'ufirstmail' ); ?></button></div>
	</form>
	</div>
	<aside>
		<?php if ( $form ) : ?>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Put it on your site', 'ufirstmail' ); ?></h2></header>
			<p class="ufmail-muted" style="margin-top:0"><?php esc_html_e( 'Paste this into any page, post or widget:', 'ufirstmail' ); ?></p>
			<code class="ufmail-code" id="ufmail-sc">[ufmail_form id="<?php echo (int) $form->id; ?>"]</code>
			<p style="margin:10px 0 0;"><button type="button" class="ufmail-btn ufmail-btn--small" data-copy="#ufmail-sc"><?php esc_html_e( 'Copy shortcode', 'ufirstmail' ); ?></button></p>
		</section>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'On another website', 'ufirstmail' ); ?></h2></header>
			<p class="ufmail-muted" style="margin-top:0"><?php esc_html_e( 'Paste this into any web page. The form appears there and subscribers land in your lists here. Nothing else to set up.', 'ufirstmail' ); ?></p>
			<code class="ufmail-code" id="ufmail-embed" style="word-break:break-all;"><?php echo esc_html( Ufmail_API::embed_code( (int) $form->id ) ); ?></code>
			<p style="margin:10px 0 0;"><button type="button" class="ufmail-btn ufmail-btn--small" data-copy="#ufmail-embed"><?php esc_html_e( 'Copy code', 'ufirstmail' ); ?></button> <a class="ufmail-muted" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'api' ) ) ); ?>"><?php esc_html_e( 'Connect with the API instead', 'ufirstmail' ); ?></a></p>
		</section>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Preview', 'ufirstmail' ); ?></h2></header>
			<div style="max-width:420px;"><?php echo wp_kses( Ufmail_Forms::render( (int) $form->id ), Ufmail_UI::allowed_html() ); ?></div>
			<p class="ufmail-help"><?php esc_html_e( 'Save your changes to see them here.', 'ufirstmail' ); ?></p>
		</section>
		<?php else : ?>
		<section class="ufmail-card"><p class="ufmail-muted" style="margin:0"><?php esc_html_e( 'Save the form to get its shortcode and a live preview.', 'ufirstmail' ); ?></p></section>
		<?php endif; ?>
	</aside>
	</div>
	<?php
else :
	Ufmail_UI::header( __( 'Forms', 'ufirstmail' ), __( 'Signup forms you can put anywhere on your site.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-forms', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'New form', 'ufirstmail' ) . '</a>' );
	Ufmail_Family::forms_tip();
	?>
	<section class="ufmail-card ufmail-card--flush">
	<?php if ( $forms ) : ?>
		<table class="ufmail-table">
			<thead><tr><th><?php esc_html_e( 'Form', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Goes to', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Shortcode', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Signups', 'ufirstmail' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $forms as $f ) : $c = Ufmail_Forms::get( $f->id )->cfg; global $wpdb; $n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s', Ufmail_Install::table( 'contacts' ), 'form:' . $f->id ) ); ?>
				<tr>
					<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-forms', array( 'edit' => $f->id ) ) ); ?>"><?php echo esc_html( $f->name ); ?></a></td>
					<td><?php foreach ( Ufmail_Lists::names( (array) $c['lists'] ) as $ln ) { echo wp_kses( Ufmail_UI::pill( $ln, 'list' ), Ufmail_UI::allowed_html() ); } ?></td>
					<td><code>[ufmail_form id="<?php echo (int) $f->id; ?>"]</code></td>
					<td class="num"><?php echo (int) $n; ?></td>
					<td class="actions"><a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-forms', array( 'edit' => $f->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'ufirstmail' ); ?></a>
						<?php echo wp_kses( Ufmail_UI::form_open( 'form_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $f->id; ?>"><button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-confirm="Delete this form? Shortcodes that use it will stop showing."><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button></form></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<?php echo wp_kses( Ufmail_UI::empty_state( __( 'No forms yet', 'ufirstmail' ), __( 'A form collects email addresses from visitors and adds them to your lists.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-forms', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Create a form', 'ufirstmail' ) . '</a>' ), Ufmail_UI::allowed_html() ); ?>
	<?php endif; ?>
	</section>
	<?php
endif;
Ufmail_UI::footer();
