<?php
/**
 * Campaign report: live progress while sending, then every number that matters.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$id = (int) Ufmail_Admin::q( 'id', 0 );
$c  = Ufmail_Campaigns::get( $id );
if ( ! $c || 'campaign' !== $c->type ) {
	Ufmail_UI::header( __( 'Report', 'ufirstmail' ), __( 'Campaign not found.', 'ufirstmail' ) );
	echo '<div class="ufmail-alert ufmail-alert--error">' . esc_html__( 'That campaign no longer exists.', 'ufirstmail' ) . '</div>';
	Ufmail_UI::footer();
	return;
}
$st      = Ufmail_Reports::campaign( $id );
$filter  = Ufmail_Admin::q( 'show', 'all' );
$paged   = max( 1, (int) Ufmail_Admin::q( 'paged', 1 ) );
$people  = Ufmail_Reports::recipients( $id, $filter, 15, $paged );
$timeline = Ufmail_Reports::timeline( $id, $c->started_at );
$links   = Ufmail_Reports::top_links( $id );
$devices = Ufmail_Reports::devices( $id );
$aud     = Ufmail_Campaigns::audience_of( $c );
$done    = (int) $c->total ? round( ( ( (int) $st['sent'] + (int) $st['failed'] + (int) $st['skipped'] ) / (int) $c->total ) * 100 ) : 0;
$in_flight = in_array( $c->status, array( 'sending', 'paused', 'scheduled' ), true );

$btn = function ( $do, $label, $class = '', $confirm = '' ) use ( $id ) {
	return Ufmail_UI::form_open( 'campaign_action', 'style="display:inline"' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><button class="ufmail-btn ' . esc_attr( $class ) . '" name="do" value="' . esc_attr( $do ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
};
$actions = '';
if ( 'sending' === $c->status ) {
	$actions .= $btn( 'pause', __( 'Pause', 'ufirstmail' ), 'ufmail-btn--ghost' );
}
if ( 'paused' === $c->status ) {
	$actions .= $btn( 'resume', __( 'Resume sending', 'ufirstmail' ), 'ufmail-btn--primary' ) . $btn( 'cancel', __( 'Cancel', 'ufirstmail' ), 'ufmail-btn--ghost', __( 'Cancel this campaign? People who have not been emailed yet will be skipped.', 'ufirstmail' ) );
}
if ( 'scheduled' === $c->status ) {
	$actions .= $btn( 'unschedule', __( 'Unschedule', 'ufirstmail' ), 'ufmail-btn--ghost' );
}
if ( in_array( $c->status, array( 'sent', 'cancelled' ), true ) ) {
	$actions .= $btn( 'duplicate', __( 'Duplicate', 'ufirstmail' ), 'ufmail-btn--ghost' );
}
if ( Ufmail_Campaigns::can_follow_up( $c ) ) {
	$actions .= '<a class="ufmail-btn ufmail-btn--primary" href="#ufmail-followup">' . esc_html__( 'Follow up', 'ufirstmail' ) . '</a>';
}
Ufmail_UI::header( $c->name, $c->subject, '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns' ) ) . '">' . esc_html__( '← All campaigns', 'ufirstmail' ) . '</a>' . $actions );
?>

<?php if ( $in_flight ) : ?>
<section class="ufmail-card" id="ufmail-run" data-campaign="<?php echo (int) $id; ?>" data-status="<?php echo esc_attr( $c->status ); ?>">
	<header class="ufmail-card__head"><h2><?php echo wp_kses( Ufmail_UI::status_pill( $c->status ), Ufmail_UI::allowed_html() ); ?> <span id="ufmail-run-title"><?php echo 'sending' === $c->status ? esc_html__( 'Sending…', 'ufirstmail' ) : ( 'scheduled' === $c->status ? esc_html( /* translators: %s: date and time. */ sprintf( __( 'Scheduled for %s', 'ufirstmail' ), Ufmail_Util::local( $c->scheduled_at ) ) ) : esc_html__( 'Paused', 'ufirstmail' ) ); ?></span></h2><span class="ufmail-muted" id="ufmail-run-count"><?php echo esc_html( /* translators: 1: emails sent so far, 2: total emails. */ sprintf( __( '%1$s of %2$s sent', 'ufirstmail' ), number_format_i18n( $st['sent'] ), number_format_i18n( (int) $c->total ) ) ); ?></span></header>
	<div class="ufmail-progress"><i id="ufmail-run-bar" style="width:<?php echo (int) $done; ?>%"></i></div>
	<p class="ufmail-help" id="ufmail-run-msg">
		<?php if ( 'sending' === $c->status ) : ?><?php esc_html_e( 'Keep this page open and it keeps sending. It also continues on its own through WordPress\'s scheduler.', 'ufirstmail' ); ?>
		<?php elseif ( 'scheduled' === $c->status ) : ?><?php esc_html_e( 'It will start by itself at the scheduled time.', 'ufirstmail' ); ?>
		<?php else : ?><?php esc_html_e( 'Sending is paused. Resume it when you are ready.', 'ufirstmail' ); ?><?php endif; ?>
	</p>
</section>
<?php endif; ?>

<?php if ( (int) $c->held_back > 0 ) : ?>
<div class="ufmail-alert"><span><?php echo esc_html( number_format_i18n( (int) $c->held_back ) ); ?> <?php esc_html_e( 'people were left out because they had already received another campaign within your frequency limit (', 'ufirstmail' ); ?><?php echo (int) Ufmail_Settings::get( 'frequency_hours' ); ?> <?php esc_html_e( 'hours).', 'ufirstmail' ); ?></span></div>
<?php endif; ?>

<div class="ufmail-tiles">
	<?php
	echo wp_kses( Ufmail_UI::tile( __( 'Sent', 'ufirstmail' ), number_format_i18n( $st['sent'] ), ( $st['failed'] ? /* translators: %d: number of emails. */ sprintf( __( '%d failed', 'ufirstmail' ), $st['failed'] ) : /* translators: %s: percentage. */ sprintf( __( '%s%% accepted', 'ufirstmail' ), $st['delivery_rate'] ) ) . ( $st['queued'] ? ', ' . /* translators: %d: number of emails. */ sprintf( __( '%d waiting', 'ufirstmail' ), $st['queued'] ) : '' ), '#16a34a' ), Ufmail_UI::allowed_html() );
	echo wp_kses( Ufmail_UI::tile( __( 'Opened', 'ufirstmail' ), $st['open_rate'] . '%', /* translators: 1: number of people, 2: number of opens. */ sprintf( __( '%1$s people, %2$s opens', 'ufirstmail' ), number_format_i18n( $st['opens_unique'] ), number_format_i18n( $st['opens_total'] ) ), '#3b82f6' ), Ufmail_UI::allowed_html() );
	echo wp_kses( Ufmail_UI::tile( __( 'Clicked', 'ufirstmail' ), $st['click_rate'] . '%', /* translators: 1: number of people, 2: number of clicks. */ sprintf( __( '%1$s people, %2$s clicks', 'ufirstmail' ), number_format_i18n( $st['clicks_unique'] ), number_format_i18n( $st['clicks_total'] ) ), '#ff6b1a' ), Ufmail_UI::allowed_html() );
	echo wp_kses( Ufmail_UI::tile( 'Click-to-open', $st['ctor'] . '%', __( 'of openers who clicked', 'ufirstmail' ), '#8b5cf6' ), Ufmail_UI::allowed_html() );
	echo wp_kses( Ufmail_UI::tile( __( 'Unsubscribed', 'ufirstmail' ), number_format_i18n( $st['unsubs'] ), /* translators: %s: percentage. */ sprintf( __( '%s%% of sent', 'ufirstmail' ), $st['unsub_rate'] ), '#94a3b8' ), Ufmail_UI::allowed_html() );
	echo wp_kses( Ufmail_UI::tile( __( 'Bounced', 'ufirstmail' ), number_format_i18n( $st['bounces'] ), ( $st['complaints'] ? /* translators: %d: number of complaints. */ sprintf( __( '%d spam complaints', 'ufirstmail' ), $st['complaints'] ) : /* translators: %s: percentage. */ sprintf( __( '%s%% of recipients', 'ufirstmail' ), $st['bounce_rate'] ) ), '#dc2626' ), Ufmail_UI::allowed_html() );
	?>
</div>
<p class="ufmail-help" style="margin-top:-6px;margin-bottom:18px;"><?php esc_html_e( '"Sent" means your mail server accepted it, which is not the same as reaching the inbox. Open rates are an estimate: some mail apps load images automatically (so opens run high) and some block them (so they run low). Clicks are the more reliable signal.', 'ufirstmail' ); ?></p>

<?php
$follow_ups = Ufmail_Campaigns::follow_ups( $id );
$parent     = $c->follow_of ? Ufmail_Campaigns::get( (int) $c->follow_of ) : null;
$can_follow = Ufmail_Campaigns::can_follow_up( $c );
?>
<?php if ( $parent ) : ?>
<div class="ufmail-alert"><span><?php esc_html_e( 'This is a follow-up to', 'ufirstmail' ); ?> <a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $parent->id ) ) ); ?>"><strong><?php echo esc_html( $parent->name ); ?></strong></a>: <?php echo esc_html( Ufmail_Campaigns::follow_label( $c ) ); ?></span></div>
<?php endif; ?>

<section class="ufmail-card" id="ufmail-followup">
	<header class="ufmail-card__head"><h2><?php esc_html_e( 'Follow up', 'ufirstmail' ); ?></h2><span class="ufmail-muted"><?php esc_html_e( 'Send another email to people who did not open this one', 'ufirstmail' ); ?></span></header>
	<?php if ( $follow_ups ) : ?>
		<table class="ufmail-table" style="margin-bottom:16px;"><thead><tr><th><?php esc_html_e( 'Follow-up', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Goes to', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Sent', 'ufirstmail' ); ?></th><th></th></tr></thead><tbody>
		<?php foreach ( $follow_ups as $f ) : $fl = in_array( $f->status, array( 'sending', 'sent', 'paused', 'cancelled' ), true ); ?>
			<tr>
				<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => $fl ? 'report' : 'edit', 'id' => $f->id ) ) ); ?>"><?php echo esc_html( $f->name ); ?></a><span class="sub"><?php echo esc_html( $f->subject ); ?></span></td>
				<td class="ufmail-muted"><?php echo esc_html( Ufmail_Campaigns::follow_label( $f ) ); ?></td>
				<td><?php echo wp_kses( Ufmail_UI::status_pill( $f->status ), Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( 'scheduled' === $f->status && $f->scheduled_at ? '<span class="sub">' . esc_html( Ufmail_Util::local( $f->scheduled_at ) ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?></td>
				<td class="num"><?php echo (int) $f->sent; ?></td>
				<td class="actions"><a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => $fl ? 'report' : 'edit', 'id' => $f->id ) ) ); ?>"><?php echo $fl ? esc_html__( 'Report', 'ufirstmail' ) : esc_html__( 'Edit', 'ufirstmail' ); ?></a></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>
	<?php if ( $can_follow ) : ?>
	<?php echo wp_kses( Ufmail_UI::form_open( 'campaign_action' ), Ufmail_UI::allowed_html() ); ?>
		<input type="hidden" name="id" value="<?php echo (int) $id; ?>"><input type="hidden" name="do" value="resend_unopened">
		<p class="ufmail-muted" style="margin-top:0;"><?php esc_html_e( 'Makes a draft copy of this email that goes only to people who were sent it, did not open it and are still subscribed. You review it before it goes.', 'ufirstmail' ); ?></p>
		<button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Resend to people who did not open', 'ufirstmail' ); ?></button>
	</form>
	<?php
	/**
	 * Add-ons add more kinds of follow-up here (inside the follow-up card).
	 *
	 * @param object $c The campaign being followed up.
	 */
	do_action( 'ufmail_campaign_follow_up_options', $c );
	?>
	<?php else : ?>
		<p class="ufmail-muted"><?php esc_html_e( 'Once this campaign has been scheduled or sent you can follow up with the people who did not open it.', 'ufirstmail' ); ?></p>
	<?php endif; ?>
</section>

<div class="ufmail-grid ufmail-grid--main">
<div>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Opens and clicks over time', 'ufirstmail' ); ?></h2><span class="ufmail-muted"><?php echo 'hour' === $timeline['unit'] ? esc_html__( 'Per hour', 'ufirstmail' ) : esc_html__( 'Per day', 'ufirstmail' ); ?></span></header>
		<?php if ( $timeline['labels'] ) : ?>
			<?php echo wp_kses( Ufmail_UI::bars( $timeline['labels'], array( 'opens' => $timeline['opens'], 'clicks' => $timeline['clicks'] ), array( 'opens' => '#3b82f6', 'clicks' => '#ff6b1a' ), 200, __( 'Opens and clicks over time', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<?php else : ?>
			<p class="ufmail-muted"><?php esc_html_e( 'Nothing yet. Opens and clicks appear here as people read the email.', 'ufirstmail' ); ?></p>
		<?php endif; ?>
	</section>

	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Links clicked', 'ufirstmail' ); ?></h2></header>
		<?php if ( $links ) : ?>
			<table class="ufmail-table"><thead><tr><th><?php esc_html_e( 'Link', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'People', 'ufirstmail' ); ?></th><th style="width:140px"></th></tr></thead><tbody>
				<?php $max = max( 1, (int) $links[0]->clicks ); foreach ( $links as $l ) : ?>
					<tr><td style="max-width:420px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><a class="t" href="<?php echo esc_url( $l->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $l->url ); ?></a></td><td class="num"><?php echo (int) $l->clicks; ?></td><td class="num"><?php echo (int) $l->people; ?></td><td><?php echo wp_kses( Ufmail_UI::meter( ( (int) $l->clicks / $max ) * 100 ), Ufmail_UI::allowed_html() ); ?></td></tr>
				<?php endforeach; ?>
			</tbody></table>
		<?php else : ?>
			<div style="padding:18px 22px;" class="ufmail-muted"><?php echo $c->track_clicks ? esc_html__( 'No links in this email, or nobody has clicked yet.', 'ufirstmail' ) : esc_html__( 'Click tracking was switched off for this campaign.', 'ufirstmail' ); ?></div>
		<?php endif; ?>
	</section>

	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'People', 'ufirstmail' ); ?></h2></header>
		<div style="padding:12px 22px;border-bottom:1px solid var(--ufmail-line)">
			<nav class="ufmail-seg" aria-label="<?php echo esc_attr__( 'Filter people', 'ufirstmail' ); ?>">
				<?php foreach ( array( 'all' => __( 'Everyone', 'ufirstmail' ), 'opened' => __( 'Opened', 'ufirstmail' ), 'clicked' => __( 'Clicked', 'ufirstmail' ), 'unopened' => __( 'Did not open', 'ufirstmail' ), 'failed' => __( 'Failed', 'ufirstmail' ), 'unsubscribed' => __( 'Unsubscribed', 'ufirstmail' ) ) as $key => $label ) : ?>
					<a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $id, 'show' => $key ) ) ); ?>" class="<?php echo $filter === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php if ( $people['rows'] ) : ?>
			<table class="ufmail-table"><thead><tr><th><?php esc_html_e( 'Email', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Opens', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Last activity', 'ufirstmail' ); ?></th></tr></thead><tbody>
				<?php foreach ( $people['rows'] as $r ) : ?>
					<tr>
						<td><?php echo wp_kses( $r->contact_id ? '<a class="t" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'edit', 'id' => $r->contact_id ) ) ) . '">' . esc_html( $r->email ) . '</a>' : '<span class="ufmail-muted">' . esc_html__( 'Removed contact', 'ufirstmail' ) . '</span>', Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( 'A' !== $r->variant ? ' ' . Ufmail_UI::pill( $r->variant, 'info' ) : '', Ufmail_UI::allowed_html() ); ?></td>
						<td><?php echo wp_kses( Ufmail_UI::status_pill( $r->status ), Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( $r->bounced ? Ufmail_UI::pill( __( 'Bounced', 'ufirstmail' ), 'bad' ) : '', Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( $r->unsubscribed ? Ufmail_UI::pill( __( 'Unsubscribed', 'ufirstmail' ), 'muted' ) : '', Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( $r->error ? '<span class="sub">' . esc_html( $r->error ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?></td>
						<td class="num"><?php echo (int) $r->opens; ?></td><td class="num"><?php echo (int) $r->clicks; ?></td>
						<td><?php echo esc_html( Ufmail_Util::ago( $r->first_click_at ?: ( $r->first_open_at ?: $r->sent_at ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody></table>
			<?php echo wp_kses( Ufmail_UI::pagination( $people['total'], 15, $paged, array( 'view' => 'report', 'id' => $id, 'show' => $filter ), 'ufmail-campaigns' ), Ufmail_UI::allowed_html() ); ?>
		<?php else : ?>
			<div style="padding:18px 22px;" class="ufmail-muted"><?php esc_html_e( 'Nobody in this group yet.', 'ufirstmail' ); ?></div>
		<?php endif; ?>
	</section>
</div>
<aside>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Opens by device', 'ufirstmail' ); ?></h2></header>
		<?php if ( $devices ) : $dsum = array_sum( $devices ); ?>
			<dl class="ufmail-facts"><?php foreach ( $devices as $name => $n ) : ?><div><dt><?php echo esc_html( ucfirst( $name ) ); ?></dt><dd><?php echo esc_html( round( $n / $dsum * 100 ) ); ?>% <span class="ufmail-muted">(<?php echo (int) $n; ?>)</span></dd></div><?php endforeach; ?></dl>
		<?php else : ?>
			<p class="ufmail-muted"><?php esc_html_e( 'No opens recorded yet.', 'ufirstmail' ); ?></p>
		<?php endif; ?>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Details', 'ufirstmail' ); ?></h2><?php if ( in_array( $c->status, array( 'sent', 'sending', 'paused', 'cancelled' ), true ) ) : ?><?php endif; ?></header>
		<dl class="ufmail-facts">
			<div><dt><?php esc_html_e( 'Status', 'ufirstmail' ); ?></dt><dd><?php echo esc_html( Ufmail_Campaigns::status_label( $c->status ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'From', 'ufirstmail' ); ?></dt><dd><?php echo esc_html( ( $c->from_name ? $c->from_name . ' ' : '' ) . '<' . $c->from_email . '>' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Started', 'ufirstmail' ); ?></dt><dd><?php echo $c->started_at ? esc_html( Ufmail_Util::local( $c->started_at ) ) : '–'; ?></dd></div>
			<div><dt><?php esc_html_e( 'Finished', 'ufirstmail' ); ?></dt><dd><?php echo $c->completed_at ? esc_html( Ufmail_Util::local( $c->completed_at ) ) : '–'; ?></dd></div>
			<div><dt><?php esc_html_e( 'Audience', 'ufirstmail' ); ?></dt><dd><?php $names = array_values( Ufmail_Lists::names( $aud['lists'] ) ); echo $names ? esc_html( implode( ', ', $names ) ) : esc_html__( 'All subscribers', 'ufirstmail' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Layout', 'ufirstmail' ); ?></dt><dd><?php echo esc_html( Ufmail_Templates::choices()[ $c->template ] ?? __( 'Newsletter', 'ufirstmail' ) ); ?></dd></div>
		</dl>
		<p style="margin:14px 0 0;display:flex;gap:8px;flex-wrap:wrap;">
			<?php echo wp_kses( $btn( 'duplicate', __( 'Make a copy', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
			<?php echo wp_kses( $btn( 'delete', __( 'Delete', 'ufirstmail' ), 'ufmail-btn--danger', __( 'Delete this campaign and its report? This cannot be undone.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		</p>
	</section>
</aside>
</div>
<?php
/**
 * Add-ons draw extra report sections here.
 *
 * @param object $c The campaign.
 */
do_action( 'ufmail_campaign_report_sections', $c );
Ufmail_UI::footer();
?>
