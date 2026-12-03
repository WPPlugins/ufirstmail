<?php
/**
 * Add or edit one contact, with their history.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

global $wpdb;
$id    = (int) Ufmail_Admin::q( 'id', 0 );
$c     = $id ? Ufmail_Contacts::get( $id ) : null;
$lists = Ufmail_Lists::all();
$mem   = $c ? Ufmail_Contacts::memberships( $id ) : array();
$tags  = $c ? array_values( Ufmail_Lists::tag_names( Ufmail_Contacts::tag_ids( $id ) ) ) : array();
$meta  = $c ? Ufmail_Contacts::meta( $c ) : array();
$custom = '';
foreach ( $meta as $k => $val ) {
	if ( '_' !== $k[0] && is_scalar( $val ) ) {
		$custom .= $k . ': ' . $val . "\n";
	}
}

Ufmail_UI::header( $c ? $c->email : __( 'Add a contact', 'ufirstmail' ), $c ? /* translators: %s: date. */ sprintf( __( 'Joined %s', 'ufirstmail' ), Ufmail_Util::local( $c->created_at, 'j M Y' ) ) . ( $c->source ? ' ' . /* translators: %s: where the person signed up. */ sprintf( __( 'via %s', 'ufirstmail' ), Ufmail_Util::source_label( $c->source ) ) : '' ) : __( 'Add one person by hand.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts' ) ) . '">' . esc_html__( '← All contacts', 'ufirstmail' ) . '</a>' );
if ( $id && ! $c ) {
	echo '<div class="ufmail-alert ufmail-alert--error">' . esc_html__( 'That contact no longer exists.', 'ufirstmail' ) . '</div>';
	Ufmail_UI::footer();
	return;
}
?>
<div class="ufmail-grid ufmail-grid--side">
<div>
<?php echo wp_kses( Ufmail_UI::form_open( 'contact_save' ), Ufmail_UI::allowed_html() ); ?>
<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
<section class="ufmail-card">
	<header class="ufmail-card__head"><h2><?php esc_html_e( 'Details', 'ufirstmail' ); ?></h2><?php echo wp_kses( $c ? Ufmail_UI::status_pill( $c->status ) : '', Ufmail_UI::allowed_html() ); ?></header>
	<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Email address', 'ufirstmail' ); ?></span><input type="email" name="email" value="<?php echo esc_attr( $c->email ?? '' ); ?>" required></label>
	<div class="ufmail-row">
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'First name', 'ufirstmail' ); ?></span><input type="text" name="first_name" value="<?php echo esc_attr( $c->first_name ?? '' ); ?>"></label>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Last name', 'ufirstmail' ); ?></span><input type="text" name="last_name" value="<?php echo esc_attr( $c->last_name ?? '' ); ?>"></label>
	</div>
	<?php if ( $c ) : ?>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Status', 'ufirstmail' ); ?></span>
			<?php echo wp_kses( Ufmail_UI::select( 'status', array_combine( Ufmail_Contacts::STATUSES, array_map( 'ucfirst', Ufmail_Contacts::STATUSES ) ), $c->status ), Ufmail_UI::allowed_html() ); ?>
			<small><?php esc_html_e( 'Only set someone to "subscribed" if they asked to hear from you.', 'ufirstmail' ); ?> <label style="display:block;margin-top:6px;"><input type="checkbox" name="restore_lists" value="1"> <?php esc_html_e( 'When re-subscribing, also put them back on the lists they left', 'ufirstmail' ); ?></label></small></label>
	<?php else : ?>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Status', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'status', array( 'subscribed' => __( 'Subscribed (they agreed to receive email)', 'ufirstmail' ), 'pending' => __( 'Pending (they have not confirmed yet)', 'ufirstmail' ) ), 'subscribed' ), Ufmail_UI::allowed_html() ); ?></label>
	<?php endif; ?>
	<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Lists', 'ufirstmail' ); ?></span>
		<div class="ufmail-checklist"><?php foreach ( $lists as $l ) : $on = isset( $mem[ (int) $l->id ] ); ?>
			<label class="ufmail-chip"><input type="checkbox" name="lists[]" value="<?php echo (int) $l->id; ?>" <?php checked( $on ); ?>> <?php echo esc_html( $l->name ); ?><?php echo wp_kses( $on && 'subscribed' !== $mem[ (int) $l->id ] ? ' <span class="ufmail-muted">(' . esc_html( $mem[ (int) $l->id ] ) . ')</span>' : '', Ufmail_UI::allowed_html() ); ?></label>
		<?php endforeach; ?><?php if ( ! $lists ) : ?><span class="ufmail-muted"><?php esc_html_e( 'No lists yet.', 'ufirstmail' ); ?></span><?php endif; ?></div>
	</div>
	<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Tags', 'ufirstmail' ); ?></span><input type="text" name="tags" value="<?php echo esc_attr( implode( ', ', $tags ) ); ?>" placeholder="vip, beta-tester"><small><?php esc_html_e( 'Separate with commas.', 'ufirstmail' ); ?></small></label>
	<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Custom fields', 'ufirstmail' ); ?></span><textarea name="meta" rows="3" placeholder="<?php echo esc_attr__( 'company: Acme
plan: pro', 'ufirstmail' ); ?>"><?php echo esc_textarea( $custom ); ?></textarea><small><?php esc_html_e( 'One per line as', 'ufirstmail' ); ?> <code>name: value</code><?php esc_html_e( '. Use them in emails as', 'ufirstmail' ); ?> <code>{{meta.company}}</code>.</small></label>
</section>
<?php
/**
 * Add-ons add their own fields to the contact form here (inside the form, so the fields are posted on save).
 *
 * @param object|null $c The contact, or null when adding a new one.
 */
do_action( 'ufmail_contact_edit_fields', $c );
?>
<div class="ufmail-savebar"><button class="ufmail-btn ufmail-btn--primary"><?php echo $c ? esc_html__( 'Save contact', 'ufirstmail' ) : esc_html__( 'Add contact', 'ufirstmail' ); ?></button></div>
</form>
</div>

<aside>
<?php if ( $c ) : ?>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Engagement', 'ufirstmail' ); ?></h2></header>
		<dl class="ufmail-facts">
			<div><dt><?php esc_html_e( 'Emails opened', 'ufirstmail' ); ?></dt><dd><?php echo (int) $c->opens; ?></dd></div>
			<div><dt><?php esc_html_e( 'Links clicked', 'ufirstmail' ); ?></dt><dd><?php echo (int) $c->clicks; ?></dd></div>
			<div><dt><?php esc_html_e( 'Last opened', 'ufirstmail' ); ?></dt><dd><?php echo $c->last_open_at ? esc_html( Ufmail_Util::ago( $c->last_open_at ) ) : '–'; ?></dd></div>
			<div><dt><?php esc_html_e( 'Last clicked', 'ufirstmail' ); ?></dt><dd><?php echo $c->last_click_at ? esc_html( Ufmail_Util::ago( $c->last_click_at ) ) : '–'; ?></dd></div>
			<div><dt><?php esc_html_e( 'Confirmed', 'ufirstmail' ); ?></dt><dd><?php echo $c->confirmed_at ? esc_html( Ufmail_Util::local( $c->confirmed_at, 'j M Y' ) ) : '–'; ?></dd></div>
			<?php if ( $c->unsubscribed_at ) : ?><div><dt><?php esc_html_e( 'Left', 'ufirstmail' ); ?></dt><dd><?php echo esc_html( Ufmail_Util::local( $c->unsubscribed_at, 'j M Y' ) ); ?></dd></div><?php endif; ?>
		</dl>
		<p style="margin:14px 0 0;display:flex;gap:8px;flex-wrap:wrap;">
			<?php
			echo wp_kses( Ufmail_UI::form_open( 'contact_action', 'style="display:inline"' ) . '<input type="hidden" name="id" value="' . (int) $id . '">', Ufmail_UI::allowed_html() );
			if ( 'pending' === $c->status ) {
				echo '<button class="ufmail-btn ufmail-btn--small" name="do" value="confirmation">' . esc_html__( 'Resend confirmation email', 'ufirstmail' ) . '</button> ';
			}
			if ( 'subscribed' === $c->status ) {
				echo '<button class="ufmail-btn ufmail-btn--small" name="do" value="unsubscribe" data-confirm="' . esc_attr__( 'Unsubscribe this person from all email?', 'ufirstmail' ) . '">' . esc_html__( 'Unsubscribe', 'ufirstmail' ) . '</button> ';
			}
			echo '<button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" name="do" value="delete" data-confirm="' . esc_attr__( 'Delete this contact? Their personal details are removed. Campaign statistics are kept without their name.', 'ufirstmail' ) . '">' . esc_html__( 'Delete', 'ufirstmail' ) . '</button></form>';
			?>
		</p>
	</section>
	<?php
	$consent = array_reverse( (array) ( $meta['_consent'] ?? array() ) );
	if ( $consent ) :
		?>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Consent record', 'ufirstmail' ); ?></h2></header>
		<ul class="ufmail-timeline">
			<?php foreach ( $consent as $e ) : ?>
				<li><time><?php echo esc_html( Ufmail_Util::local( $e['at'] ?? '', 'j M Y H:i' ) ); ?></time><div><strong><?php echo esc_html( str_replace( '-', ' ', $e['type'] ?? '' ) ); ?></strong><?php echo wp_kses( ! empty( $e['source'] ) ? '<br><span class="ufmail-muted">' . esc_html( $e['source'] ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( ! empty( $e['ip'] ) ? '<br><span class="ufmail-muted">' . esc_html__( 'IP', 'ufirstmail' ) . ' ' . esc_html( $e['ip'] ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?></div></li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>
	<?php
	$activity = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT e.type, e.created_at, c.name, l.url FROM %i e LEFT JOIN %i c ON c.id = e.campaign_id LEFT JOIN %i l ON l.id = e.link_id WHERE e.contact_id = %d ORDER BY e.id DESC LIMIT 15', Ufmail_Install::table( 'events' ), Ufmail_Install::table( 'campaigns' ), Ufmail_Install::table( 'links' ), $id ) );
	?>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Recent activity', 'ufirstmail' ); ?></h2></header>
		<?php if ( $activity ) : ?>
			<ul class="ufmail-timeline">
				<?php foreach ( $activity as $a ) : ?>
					<li><time><?php echo esc_html( Ufmail_Util::ago( $a->created_at ) ); ?></time><div><?php echo esc_html( array( 'open' => __( 'Opened', 'ufirstmail' ), 'click' => __( 'Clicked a link in', 'ufirstmail' ), 'unsub' => __( 'Unsubscribed from', 'ufirstmail' ), 'bounce' => __( 'Bounced on', 'ufirstmail' ), 'complaint' => __( 'Marked as spam:', 'ufirstmail' ) )[ $a->type ] ?? $a->type ); ?> <strong><?php echo esc_html( $a->name ?: __( 'a campaign', 'ufirstmail' ) ); ?></strong><?php echo wp_kses( $a->url ? '<br><span class="ufmail-muted">' . esc_html( $a->url ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?></div></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="ufmail-muted"><?php esc_html_e( 'Nothing yet.', 'ufirstmail' ); ?></p>
		<?php endif; ?>
	</section>
<?php else : ?>
	<section class="ufmail-card"><p class="ufmail-muted" style="margin:0"><?php esc_html_e( 'Only add people who agreed to hear from you. For lots of people at once, use Import.', 'ufirstmail' ); ?></p></section>
<?php endif; ?>
</aside>
</div>
<?php
/**
 * Add-ons draw extra sections on a contact's page here.
 *
 * @param object|null $c The contact, or null when adding a new one.
 */
do_action( 'ufmail_contact_edit_sections', $c );
Ufmail_UI::footer();
?>
