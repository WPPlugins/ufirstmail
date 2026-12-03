<?php
/**
 * Email layouts: built-in ones to look at, your own to write.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$edit = Ufmail_Admin::q( 'edit' );

if ( '' !== $edit ) :
	$t    = 'new' === $edit ? null : Ufmail_Templates::custom_get( (int) $edit );
	$html = $t->html ?? Ufmail_Templates::shell( 'builtin:newsletter' );
	Ufmail_UI::header( $t ? __( 'Edit layout', 'ufirstmail' ) : __( 'New layout', 'ufirstmail' ), __( 'The HTML around your email text. It must contain {{content}}.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-templates' ) ) . '">' . esc_html__( '← All layouts', 'ufirstmail' ) . '</a>' );
	?>
	<div class="ufmail-grid ufmail-grid--2">
	<?php echo wp_kses( Ufmail_UI::form_open( 'template_save', 'id="ufmail-template-form"' ), Ufmail_UI::allowed_html() ); ?>
		<input type="hidden" name="id" value="<?php echo (int) ( $t->id ?? 0 ); ?>">
		<section class="ufmail-card">
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Layout name', 'ufirstmail' ); ?></span><input type="text" name="name" value="<?php echo esc_attr( $t->name ?? '' ); ?>" required></label>
			<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'HTML', 'ufirstmail' ); ?></span><textarea name="html" id="ufmail-template-html" rows="22" style="font-family:Consolas,Monaco,monospace;font-size:12.5px;" required><?php echo esc_textarea( $html ); ?></textarea>
				<small><?php esc_html_e( 'Use', 'ufirstmail' ); ?> <code>{{content}}</code> <?php esc_html_e( 'for the email text, and', 'ufirstmail' ); ?> <code>{{brand_color}}</code>, <code>{{logo_html}}</code>, <code>{{company}}</code>, <code>{{address}}</code>, <code>{{unsubscribe_url}}</code>, <code>{{preferences_url}}</code>, <code>{{view_in_browser_url}}</code><?php esc_html_e( '. Keep it table-based with inline styles so it works in Outlook and Gmail. Scripts, style blocks, forms and frames are removed when you save.', 'ufirstmail' ); ?></small></label>
			<div class="ufmail-savebar" style="position:static;padding:6px 0 0;background:none;"><button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Save layout', 'ufirstmail' ); ?></button><button type="button" class="ufmail-btn" id="ufmail-template-preview"><?php esc_html_e( 'Refresh preview', 'ufirstmail' ); ?></button></div>
		</section>
	</form>
	<section class="ufmail-card"><header class="ufmail-card__head"><h2><?php esc_html_e( 'Preview', 'ufirstmail' ); ?></h2></header><iframe class="ufmail-iframe" id="ufmail-template-frame" sandbox="" title="<?php echo esc_attr__( 'Layout preview', 'ufirstmail' ); ?>"></iframe></section>
	</div>
	<?php
else :
	Ufmail_UI::header( __( 'Layouts', 'ufirstmail' ), __( 'The look of your emails: header, colours and footer.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-templates', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'New layout', 'ufirstmail' ) . '</a>' );
	$s = Ufmail_Settings::all();
	?>
	<div class="ufmail-alert"><span><?php esc_html_e( 'Your brand colour, logo, company name and address come from', 'ufirstmail' ); ?> <a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'general' ) ) ); ?>"><?php esc_html_e( 'Settings', 'ufirstmail' ); ?></a> <?php esc_html_e( 'and are used in every layout.', 'ufirstmail' ); ?></span></div>
	<div class="ufmail-grid ufmail-grid--2">
	<?php foreach ( Ufmail_Templates::core() as $key => $label ) : ?>
		<section class="ufmail-card ufmail-card--flush">
			<header class="ufmail-card__head"><h2><?php echo esc_html( $label ); ?></h2><?php echo wp_kses( Ufmail_UI::pill( __( 'Built in', 'ufirstmail' ), 'info' ), Ufmail_UI::allowed_html() ); ?></header>
			<iframe class="ufmail-iframe" style="height:340px;border:0;border-radius:0;" sandbox="" title="<?php echo esc_attr( $label ); ?>" srcdoc="<?php echo esc_attr( Ufmail_Merge::replace( Ufmail_Templates::render( $key, '<h1>' . esc_html__( 'Your headline', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'This is how the text of your email looks in this layout, with a', 'ufirstmail' ) . ' <a href="#">' . esc_html__( 'link', 'ufirstmail' ) . '</a> ' . esc_html__( 'and everything else.', 'ufirstmail' ) . '</p><p><a class="ufmail-btn" href="#" style="display:inline-block;background:' . esc_attr( $s['brand_color'] ) . ';color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;">A button</a></p>', __( 'Preview text', 'ufirstmail' ) ), array( 'subject' => __( 'Preview', 'ufirstmail' ), 'unsubscribe_url' => '#', 'preferences_url' => '#', 'view_in_browser_url' => '#' ), true ) ); ?>"></iframe>
		</section>
	<?php endforeach; ?>
	</div>
	<?php
	/**
	 * Add-ons show their own layouts (or starter emails) on the Layouts screen here, below the built-in ones.
	 */
	do_action( 'ufmail_layouts_screen' );
	?>
	<?php $custom = Ufmail_Templates::custom_all(); if ( $custom ) : ?>
	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Your layouts', 'ufirstmail' ); ?></h2></header>
		<table class="ufmail-table"><thead><tr><th><?php esc_html_e( 'Name', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Created', 'ufirstmail' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( $custom as $t ) : ?>
				<tr><td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-templates', array( 'edit' => $t->id ) ) ); ?>"><?php echo esc_html( $t->name ); ?></a></td><td><?php echo esc_html( Ufmail_Util::local( $t->created_at, 'j M Y' ) ); ?></td>
				<td class="actions"><a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-templates', array( 'edit' => $t->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'ufirstmail' ); ?></a>
					<?php echo wp_kses( Ufmail_UI::form_open( 'template_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-confirm="Delete this layout? Campaigns that use it fall back to the Newsletter layout."><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button></form></td></tr>
			<?php endforeach; ?>
		</tbody></table>
	</section>
	<?php endif; ?>
	<?php
endif;
Ufmail_UI::footer();
