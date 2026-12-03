<?php
/**
 * Campaign editor: details, audience, content, review and send.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$id       = (int) Ufmail_Admin::q( 'id', 0 );
$c        = $id ? Ufmail_Campaigns::get( $id ) : null;
$s        = Ufmail_Settings::all();
$locked   = $c && in_array( $c->status, array( 'sending', 'sent', 'paused', 'cancelled' ), true );
$aud      = Ufmail_Campaigns::audience_of( $c );
$lists    = Ufmail_Lists::all();
$tags     = Ufmail_Lists::tags();
$segments = Ufmail_Segments::all();
$problems = $c ? Ufmail_Campaigns::problems( $c ) : array( 'errors' => array(), 'warnings' => array() );
$me       = wp_get_current_user();
$v        = function ( $field, $default = '' ) use ( $c ) {
	return $c ? $c->$field : $default;
};

Ufmail_UI::header( $c ? __( 'Edit campaign', 'ufirstmail' ) : __( 'New campaign', 'ufirstmail' ), $c ? $c->name : __( 'Details, audience, content, then send or schedule.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns' ) ) . '">' . esc_html__( '← All campaigns', 'ufirstmail' ) . '</a>' );

if ( $id && ! $c ) {
	echo '<div class="ufmail-alert ufmail-alert--error">' . esc_html__( 'That campaign no longer exists.', 'ufirstmail' ) . '</div>';
	Ufmail_UI::footer();
	return;
}
if ( $locked ) {
	echo wp_kses( '<div class="ufmail-card"><h2 style="margin-top:0">' . esc_html__( 'This campaign is', 'ufirstmail' ) . ' ' . esc_html( strtolower( Ufmail_Campaigns::status_label( $c->status ) ) ) . '</h2><p>' . esc_html__( 'It can no longer be edited. You can see how it is doing, or make a copy to change and send again.', 'ufirstmail' ) . '</p><a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $id ) ) ) . '">' . esc_html__( 'Open the report', 'ufirstmail' ) . '</a></div>', Ufmail_UI::allowed_html() ); 
	Ufmail_UI::footer();
	return;
}
?>
<?php if ( $c && $c->follow_of ) : $parent = Ufmail_Campaigns::get( (int) $c->follow_of ); ?>
<div class="ufmail-alert"><span><?php esc_html_e( 'Follow-up to', 'ufirstmail' ); ?> <?php echo $parent ? '<a href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $parent->id ) ) ) . '"><strong>' . esc_html( $parent->name ) . '</strong></a>' : esc_html__( 'a deleted campaign', 'ufirstmail' ); ?>: <?php echo esc_html( Ufmail_Campaigns::follow_label( $c ) ); ?>.
</span></div>
<?php endif; ?>
<?php echo wp_kses( Ufmail_UI::form_open( 'campaign_save', 'id="ufmail-campaign-form"' ), Ufmail_UI::allowed_html() ); ?>
<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
<div class="ufmail-grid ufmail-grid--side">
<div>

<section class="ufmail-card">
	<header class="ufmail-card__head"><h2><?php esc_html_e( '1. Details', 'ufirstmail' ); ?></h2></header>
	<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Campaign name', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(only you see this)', 'ufirstmail' ); ?></small></span><input type="text" name="c[name]" value="<?php echo esc_attr( $v( 'name' ) ); ?>" placeholder="<?php echo esc_attr__( 'October product news', 'ufirstmail' ); ?>" required></label>
	<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Subject line', 'ufirstmail' ); ?></span><input type="text" name="c[subject]" id="ufmail-subject" value="<?php echo esc_attr( $v( 'subject' ) ); ?>" placeholder="<?php echo esc_attr__( 'What is this email about?', 'ufirstmail' ); ?>"><small><?php esc_html_e( 'Tip:', 'ufirstmail' ); ?> <code>{{first_name|there}}</code> <?php esc_html_e( 'adds their name, or "there" when you do not have it.', 'ufirstmail' ); ?></small></label>
	<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Preview text', 'ufirstmail' ); ?></span><input type="text" name="c[preheader]" value="<?php echo esc_attr( $v( 'preheader' ) ); ?>" placeholder="<?php echo esc_attr__( 'The short line shown next to the subject in the inbox', 'ufirstmail' ); ?>"></label>
	<div class="ufmail-row">
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'From name', 'ufirstmail' ); ?></span><input type="text" name="c[from_name]" value="<?php echo esc_attr( $v( 'from_name', $s['from_name'] ) ); ?>"></label>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'From email', 'ufirstmail' ); ?></span><input type="email" name="c[from_email]" value="<?php echo esc_attr( $v( 'from_email', $s['from_email'] ) ); ?>"><small><?php esc_html_e( 'Use an address on your own domain.', 'ufirstmail' ); ?></small></label>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Reply-to', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="email" name="c[reply_to]" value="<?php echo esc_attr( $v( 'reply_to' ) ); ?>"></label>
	</div>
</section>

<section class="ufmail-card">
	<header class="ufmail-card__head"><h2><?php esc_html_e( '2. Who gets it', 'ufirstmail' ); ?></h2></header>
	<div class="ufmail-field ufmail-field--wide">
		<span class="l"><?php esc_html_e( 'Send to people on these lists', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(none ticked = every subscriber)', 'ufirstmail' ); ?></small></span>
		<div class="ufmail-checklist">
			<?php foreach ( $lists as $l ) : ?>
				<label class="ufmail-chip"><input type="checkbox" name="aud[lists][]" value="<?php echo (int) $l->id; ?>" <?php checked( in_array( (int) $l->id, $aud['lists'], true ) ); ?>> <?php echo esc_html( $l->name ); ?> <span class="ufmail-muted"><?php echo (int) $l->subscribed; ?></span></label>
			<?php endforeach; ?>
			<?php if ( ! $lists ) : ?><span class="ufmail-muted"><?php esc_html_e( 'No lists yet.', 'ufirstmail' ); ?> <a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists' ) ); ?>"><?php esc_html_e( 'Create one', 'ufirstmail' ); ?></a>.</span><?php endif; ?>
		</div>
	</div>
	<details style="margin-bottom:12px;" <?php echo ( $aud['tags'] || $aud['segment_id'] || $aud['rules']['conditions'] || $aud['exclude_lists'] || $aud['exclude_tags'] ) ? 'open' : ''; ?>>
		<summary style="cursor:pointer;font-weight:700;margin-bottom:12px;"><?php esc_html_e( 'Narrow it down (tags, segments, conditions, exclusions)', 'ufirstmail' ); ?></summary>
		<?php if ( $tags ) : ?>
			<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Only people with any of these tags', 'ufirstmail' ); ?></span>
				<div class="ufmail-checklist"><?php foreach ( $tags as $t ) : ?><label class="ufmail-chip"><input type="checkbox" name="aud[tags][]" value="<?php echo (int) $t->id; ?>" <?php checked( in_array( (int) $t->id, $aud['tags'], true ) ); ?>> <?php echo esc_html( $t->name ); ?></label><?php endforeach; ?></div>
			</div>
		<?php endif; ?>
		<?php if ( $segments ) : ?>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'And match a saved segment', 'ufirstmail' ); ?></span>
				<select name="aud[segment_id]"><option value="0"><?php esc_html_e( 'Not using a segment', 'ufirstmail' ); ?></option><?php foreach ( $segments as $sg ) : ?><option value="<?php echo (int) $sg->id; ?>" <?php selected( (int) $aud['segment_id'], (int) $sg->id ); ?>><?php echo esc_html( $sg->name ); ?></option><?php endforeach; ?></select></label>
		<?php endif; ?>
		<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'And match these conditions', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::rules_builder( 'rules', $aud['rules'] ), Ufmail_UI::allowed_html() ); ?></div>
		<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Leave out people on these lists', 'ufirstmail' ); ?></span>
			<div class="ufmail-checklist"><?php foreach ( $lists as $l ) : ?><label class="ufmail-chip"><input type="checkbox" name="aud[exclude_lists][]" value="<?php echo (int) $l->id; ?>" <?php checked( in_array( (int) $l->id, $aud['exclude_lists'], true ) ); ?>> <?php echo esc_html( $l->name ); ?></label><?php endforeach; ?></div>
		</div>
		<?php if ( $tags ) : ?>
			<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Leave out people with these tags', 'ufirstmail' ); ?></span>
				<div class="ufmail-checklist"><?php foreach ( $tags as $t ) : ?><label class="ufmail-chip"><input type="checkbox" name="aud[exclude_tags][]" value="<?php echo (int) $t->id; ?>" <?php checked( in_array( (int) $t->id, $aud['exclude_tags'], true ) ); ?>> <?php echo esc_html( $t->name ); ?></label><?php endforeach; ?></div>
			</div>
		<?php endif; ?>
	</details>
	<div class="ufmail-reach" aria-live="polite"><strong id="ufmail-reach-n">…</strong><span><?php esc_html_e( 'subscribers will get this email.', 'ufirstmail' ); ?> <span class="ufmail-muted" id="ufmail-reach-sample"></span></span></div>
	<p class="ufmail-help" id="ufmail-reach-held" style="display:none;"></p>
	<p class="ufmail-help"><?php esc_html_e( 'Only people who are subscribed are ever emailed. Anyone who unsubscribed, bounced or has not confirmed is left out automatically.', 'ufirstmail' ); ?></p>
</section>

<section class="ufmail-card">
	<header class="ufmail-card__head"><h2><?php esc_html_e( '3. The email', 'ufirstmail' ); ?></h2></header>
	<?php
	/**
	 * Add-ons add tools above the email editor here (inside the campaign form, so use links, not forms).
	 *
	 * @param object|null $c The campaign, or null for a new one.
	 */
	do_action( 'ufmail_campaign_editor_content_tools', $c );
	?>
	<div class="ufmail-row">
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Layout', 'ufirstmail' ); ?></span>
			<?php echo wp_kses( Ufmail_UI::select( 'c[template]', Ufmail_Templates::choices(), $v( 'template', 'builtin:newsletter' ), 'id="ufmail-template"' ), Ufmail_UI::allowed_html() ); ?>
			<small><?php esc_html_e( 'Header, brand colour and footer.', 'ufirstmail' ); ?> <a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-templates' ) ); ?>"><?php esc_html_e( 'Manage layouts', 'ufirstmail' ); ?></a></small></label>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Insert a personal detail', 'ufirstmail' ); ?></span>
			<select id="ufmail-merge"><option value=""><?php esc_html_e( 'Choose…', 'ufirstmail' ); ?></option><?php foreach ( Ufmail_Merge::help() as $tag => $desc ) : ?><option value="<?php echo esc_attr( $tag ); ?>"><?php echo esc_html( $desc ); ?></option><?php endforeach; ?></select></label>
	</div>
	<?php
	wp_editor(
		(string) $v( 'content' ),
		'ufmail_content',
		array(
			'textarea_name' => 'c[content]',
			'editor_height' => 380,
			'media_buttons' => true,
			'teeny'         => false,
			'wpautop'       => false,
		)
	);
	?>
	<div class="ufmail-savebar" style="position:static;padding:14px 0 0;background:none;">
		<button type="button" class="ufmail-btn" id="ufmail-preview-btn"><?php esc_html_e( 'Preview', 'ufirstmail' ); ?></button>
		<input type="email" class="ufmail-input" style="max-width:260px;" id="ufmail-test-to" value="<?php echo esc_attr( $me->user_email ); ?>" aria-label="<?php echo esc_attr__( 'Send a test to', 'ufirstmail' ); ?>">
		<button type="button" class="ufmail-btn" id="ufmail-test-btn" <?php echo $c ? '' : 'disabled title="' . esc_attr__( 'Save the draft first', 'ufirstmail' ) . '"'; ?>><?php esc_html_e( 'Send a test', 'ufirstmail' ); ?></button>
		<span class="ufmail-muted" id="ufmail-test-msg" role="status"></span>
	</div>
</section>

<section class="ufmail-card">
	<header class="ufmail-card__head"><h2><?php esc_html_e( '4. Tracking and sending', 'ufirstmail' ); ?></h2></header>
	<?php echo wp_kses( Ufmail_UI::switch_field( 'c[track_opens]', $c ? $c->track_opens : $s['track_opens'], __( 'Track opens', 'ufirstmail' ), __( 'A tiny invisible image tells you who opened. Apple Mail and some others load it automatically, so open rates run high.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
	<?php
	$ufmail_conns = Ufmail_Connections::all();
	if ( count( $ufmail_conns ) > 1 ) :
		$ufmail_pick = array( '' => __( 'The default connection', 'ufirstmail' ) ) + wp_list_pluck( $ufmail_conns, 'name' );
		?>
	<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Send with', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'c[connection]', $ufmail_pick, (string) ( Ufmail_Campaigns::meta( $c )['connection'] ?? '' ) ), Ufmail_UI::allowed_html() ); ?><small><?php esc_html_e( 'Pick another saved connection for this campaign. Settings > SMTP manages them.', 'ufirstmail' ); ?></small></label>
	<?php endif; ?>
	<?php echo wp_kses( Ufmail_UI::switch_field( 'c[track_clicks]', $c ? $c->track_clicks : $s['track_clicks'], __( 'Track clicks', 'ufirstmail' ), __( 'Links go through your site first so clicks can be counted per person and per link.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
	<?php if ( (int) $s['frequency_hours'] > 0 || ( $c && $c->ignore_cap ) ) : ?>
	<?php echo wp_kses( Ufmail_UI::switch_field( 'c[ignore_cap]', $c ? $c->ignore_cap : 0, __( 'Send to everyone, even if emailed recently', 'ufirstmail' ), /* translators: %d: number of hours. */ sprintf( __( 'Your frequency limit skips anyone who got another campaign in the last %d hours. Turn this on for something urgent.', 'ufirstmail' ), (int) $s['frequency_hours'] ) ), Ufmail_UI::allowed_html() ); ?>
	<?php endif; ?>
	<div class="ufmail-field ufmail-field--wide">
		<span class="l"><?php esc_html_e( 'When to send', 'ufirstmail' ); ?></span>
		<label style="display:block;margin-bottom:6px;"><input type="radio" name="when" value="now" checked> <?php esc_html_e( 'As soon as I click "Send now"', 'ufirstmail' ); ?></label>
		<label style="display:block;"><input type="radio" name="when" value="later"> <?php esc_html_e( 'Schedule it for', 'ufirstmail' ); ?> <input type="datetime-local" class="ufmail-input" style="max-width:230px;" name="schedule_at" id="ufmail-schedule" value="<?php echo esc_attr( $c && $c->scheduled_at ? wp_date( 'Y-m-d\TH:i', strtotime( $c->scheduled_at . ' UTC' ) ) : wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS ) ); ?>"> <span class="ufmail-muted"><?php echo esc_html( /* translators: %s: timezone name. */ sprintf( __( '(%s time)', 'ufirstmail' ), wp_timezone_string() ) ); ?></span></label>
	</div>
</section>

<?php
/**
 * Add-ons add their own sections to the campaign editor here (inside the form, so the fields are posted on save).
 *
 * @param object|null $c The campaign, or null for a new one.
 */
do_action( 'ufmail_campaign_editor_sections', $c );
?>
</div>
<aside>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Before you send', 'ufirstmail' ); ?></h2></header>
		<?php if ( ! $c ) : ?>
			<p class="ufmail-muted"><?php esc_html_e( 'Save the draft to see what still needs doing.', 'ufirstmail' ); ?></p>
		<?php else : ?>
			<ul class="ufmail-checks">
				<?php foreach ( $problems['errors'] as $e ) : ?><li class="bad"><span class="dot">!</span><div><?php echo esc_html( $e ); ?></div></li><?php endforeach; ?>
				<?php foreach ( $problems['warnings'] as $w ) : ?><li class="warn"><span class="dot">!</span><div><?php echo esc_html( $w ); ?></div></li><?php endforeach; ?>
				<?php if ( ! $problems['errors'] ) : ?><li class="ok"><span class="dot">✓</span><div><strong><?php esc_html_e( 'Ready to send', 'ufirstmail' ); ?></strong><small><?php esc_html_e( 'Reaches', 'ufirstmail' ); ?> <?php echo (int) max( 0, $problems['reach'] - $problems['held'] ); ?> <?php esc_html_e( 'people', 'ufirstmail' ); ?><?php echo $problems['held'] ? esc_html( ' (' . /* translators: %d: number of people. */ sprintf( __( '%d skipped by your frequency limit', 'ufirstmail' ), (int) $problems['held'] ) . ')' ) : ''; ?>.</small></div></li><?php endif; ?>
			</ul>
		<?php endif; ?>
		<p class="ufmail-help"><?php esc_html_e( 'Every email includes your postal address and an unsubscribe link automatically.', 'ufirstmail' ); ?></p>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Merge tags', 'ufirstmail' ); ?></h2></header>
		<dl class="ufmail-facts">
			<?php foreach ( Ufmail_Merge::help() as $tag => $desc ) : ?><div><dt><code><?php echo esc_html( $tag ); ?></code></dt><dd style="font-weight:600;font-size:12px;"><?php echo esc_html( $desc ); ?></dd></div><?php endforeach; ?>
		</dl>
	</section>
</aside>
</div>

<div class="ufmail-savebar">
	<button class="ufmail-btn" name="go" value="save"><?php esc_html_e( 'Save draft', 'ufirstmail' ); ?></button>
	<button class="ufmail-btn ufmail-btn--primary" name="go" value="send_now" id="ufmail-send-now" data-confirm="Send this campaign now to everyone in the audience?"><?php esc_html_e( 'Send now', 'ufirstmail' ); ?></button>
	<button class="ufmail-btn" name="go" value="schedule" id="ufmail-schedule-btn"><?php esc_html_e( 'Schedule', 'ufirstmail' ); ?></button>
	<span class="ufmail-muted"><?php esc_html_e( 'Nothing is sent until you click Send now or Schedule.', 'ufirstmail' ); ?></span>
</div>
</form>

<div class="ufmail-modal" id="ufmail-preview-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__( 'Email preview', 'ufirstmail' ); ?>">
	<div class="ufmail-modal__box"><div class="ufmail-modal__head"><span><?php esc_html_e( 'Preview (sample contact)', 'ufirstmail' ); ?></span><button type="button" class="ufmail-btn ufmail-btn--small" data-close-modal><?php esc_html_e( 'Close', 'ufirstmail' ); ?></button></div><div class="ufmail-modal__body"><iframe class="ufmail-iframe" id="ufmail-preview-frame" sandbox="" title="<?php echo esc_attr__( 'Email preview', 'ufirstmail' ); ?>"></iframe></div></div>
</div>
<?php Ufmail_UI::footer(); ?>
