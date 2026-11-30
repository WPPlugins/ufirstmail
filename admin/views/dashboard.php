<?php
/**
 * Dashboard: the numbers that matter, what needs attention, recent campaigns.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

global $wpdb;
$counts   = Ufmail_Contacts::counts();
$avg      = Ufmail_Reports::averages( 90 );
$growth   = Ufmail_Reports::growth( 30 );
$daily    = Ufmail_Reports::daily( 14 );
$recent   = Ufmail_Campaigns::query( array( 'per_page' => 6 ) )['rows'];
$joined30 = array_sum( array_column( $growth, 'joined' ) );
$left30   = array_sum( array_column( $growth, 'left' ) );
$sent30   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'sent' AND context IN ('campaign','automation') AND created_at >= %s", Ufmail_Install::table( 'log' ), gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
$s        = Ufmail_Settings::all();
$last_run = (int) get_option( 'ufmail_last_run', 0 );
$cron_off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
$paused   = Ufmail_Campaigns::counts()['paused'];

$checks = array();
$checks[] = Ufmail_SMTP::is_ready()
	? array( 'ok', Ufmail_Connections::setup_label(), esc_html( Ufmail_Connections::setup_detail() ) )
	: array( 'warn', __( 'SMTP is not set up', 'ufirstmail' ), esc_html__( 'Email goes out through this server\'s own mail function, which often lands in spam.', 'ufirstmail' ) . ' <a href="' . esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'smtp' ) ) ) . '">' . esc_html__( 'Set up SMTP', 'ufirstmail' ) . '</a>.' );
if ( Ufmail_SMTP::is_smtp() && Ufmail_SMTP::is_ses() ) {
	$ses_last = Ufmail_SES::last_event();
	$checks[] = $ses_last
		? array( 'ok', __( 'Amazon SES bounces are connected', 'ufirstmail' ), esc_html( $ses_last['text'] ) . ', ' . esc_html( /* translators: %s: a time span such as "5 minutes". */ sprintf( __( '%s ago.', 'ufirstmail' ), human_time_diff( $ses_last['time'], time() ) ) ) )
		: array( 'warn', __( 'Connect Amazon SES bounce notices', 'ufirstmail' ), esc_html__( 'Without them, addresses that bounce later or report spam stay on your list, and Amazon may pause your account.', 'ufirstmail' ) . ' <a href="' . esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'smtp' ) ) ) . '">' . esc_html__( 'See how', 'ufirstmail' ) . '</a>.' );
}
$checks[] = '' !== trim( $s['address'] )
	? array( 'ok', __( 'Postal address added', 'ufirstmail' ), __( 'It appears in every email footer, as most countries require.', 'ufirstmail' ) )
	: array( 'bad', __( 'Add your postal address', 'ufirstmail' ), esc_html__( 'Marketing email needs one, and campaigns cannot be scheduled without it.', 'ufirstmail' ) . ' <a href="' . esc_url( Ufmail_UI::url( 'ufmail-settings', array( 'tab' => 'general' ) ) ) . '">' . esc_html__( 'Add it', 'ufirstmail' ) . '</a>.' );
if ( $cron_off ) {
	$checks[] = array( 'warn', __( 'WP-Cron is switched off on this site', 'ufirstmail' ), esc_html__( 'Make sure a server cron job calls', 'ufirstmail' ) . ' <code>wp-cron.php</code> ' . esc_html__( 'every minute, or scheduled campaigns will not start by themselves.', 'ufirstmail' ) );
} elseif ( $last_run && time() - $last_run < 15 * MINUTE_IN_SECONDS ) {
	$checks[] = array( 'ok', __( 'The sending queue is running', 'ufirstmail' ), esc_html( /* translators: %s: a time span such as "5 minutes". */ sprintf( __( 'Last checked %s ago.', 'ufirstmail' ), human_time_diff( $last_run, time() ) ) ) );
} else {
	$checks[] = array( 'warn', __( 'The sending queue has not run recently', 'ufirstmail' ), __( 'WordPress runs it when someone visits the site. On a quiet site, open a campaign\'s report page to send while you watch, or set up a server cron.', 'ufirstmail' ) );
}
if ( $paused ) {
	$checks[] = array( 'bad', /* translators: %d: number of campaigns. */ sprintf( _n( '%d campaign is paused', '%d campaigns are paused', $paused, 'ufirstmail' ), $paused ), '<a href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'status' => 'paused' ) ) ) . '">' . esc_html__( 'Review them', 'ufirstmail' ) . '</a>.' );
}
/** Health-check rows for the dashboard: each is array( 'ok'|'warn'|'bad', title, detail HTML ). */
$checks = (array) apply_filters( 'ufmail_dashboard_checks', $checks );
$checks[] = array( 'ok', $s['double_optin'] ? __( 'Double opt-in is on', 'ufirstmail' ) : __( 'Single opt-in', 'ufirstmail' ), $s['double_optin'] ? __( 'New subscribers confirm by email first, which protects your sender reputation.', 'ufirstmail' ) : __( 'People are subscribed as soon as they sign up. Double opt-in is safer.', 'ufirstmail' ) );
$checks[] = array( 'ok', __( 'Set up SPF, DKIM and DMARC', 'ufirstmail' ), __( 'Ask your email or hosting provider to add these for your sending domain. They matter more than anything else for reaching the inbox.', 'ufirstmail' ) );

Ufmail_UI::header(
	__( 'Dashboard', 'ufirstmail' ),
	__( 'How your email marketing is doing.', 'ufirstmail' ),
	'<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import contacts', 'ufirstmail' ) . '</a><a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'edit' ) ) ) . '">' . esc_html__( 'New campaign', 'ufirstmail' ) . '</a>'
);

Ufmail_UI::pro_hint();
echo '<div class="ufmail-tiles">';
echo wp_kses( Ufmail_UI::tile( __( 'Subscribers', 'ufirstmail' ), number_format_i18n( $counts['subscribed'] ), /* translators: %s: number of people, or "No". */ sprintf( __( '%s joined in 30 days', 'ufirstmail' ), $joined30 ? '+' . $joined30 : __( 'No', 'ufirstmail' ) ) . ( $left30 ? ', ' . /* translators: %d: number of people. */ sprintf( __( '%d left', 'ufirstmail' ), $left30 ) : '' ), '#ff6b1a', Ufmail_UI::url( 'ufmail-contacts', array( 'status' => 'subscribed' ) ) ), Ufmail_UI::allowed_html() );
echo wp_kses( Ufmail_UI::tile( __( 'Average open rate', 'ufirstmail' ), $avg['sent'] ? $avg['open_rate'] . '%' : '–', __( 'last 90 days', 'ufirstmail' ) . ( $avg['campaigns'] ? ', ' . /* translators: %d: number of campaigns. */ sprintf( _n( '%d campaign', '%d campaigns', (int) $avg['campaigns'], 'ufirstmail' ), $avg['campaigns'] ) : '' ), '#3b82f6' ), Ufmail_UI::allowed_html() );
echo wp_kses( Ufmail_UI::tile( __( 'Average click rate', 'ufirstmail' ), $avg['sent'] ? $avg['click_rate'] . '%' : '–', __( 'last 90 days', 'ufirstmail' ), '#8b5cf6' ), Ufmail_UI::allowed_html() );
echo wp_kses( Ufmail_UI::tile( __( 'Emails sent', 'ufirstmail' ), number_format_i18n( $sent30 ), __( 'last 30 days', 'ufirstmail' ), '#16a34a' ), Ufmail_UI::allowed_html() );
echo wp_kses( Ufmail_UI::tile( __( 'Waiting to confirm', 'ufirstmail' ), number_format_i18n( $counts['pending'] ), __( 'double opt-in', 'ufirstmail' ), '#f59e0b', Ufmail_UI::url( 'ufmail-contacts', array( 'status' => 'pending' ) ) ), Ufmail_UI::allowed_html() );
echo '</div>';
?>
<div class="ufmail-grid ufmail-grid--main">
	<div>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Subscriber growth', 'ufirstmail' ); ?></h2><span class="ufmail-muted"><?php esc_html_e( 'Last 30 days', 'ufirstmail' ); ?></span></header>
			<?php
			$labels = array();
			foreach ( array_keys( $growth ) as $d ) {
				$labels[] = wp_date( 'j M', strtotime( $d ) );
			}
			echo wp_kses( Ufmail_UI::bars( $labels, array( 'joined' => array_column( $growth, 'joined' ), 'left' => array_column( $growth, 'left' ) ), array( 'joined' => '#ff6b1a', 'left' => '#94a3b8' ), 190, __( 'New and departing subscribers per day', 'ufirstmail' ) ), Ufmail_UI::allowed_html() );
			?>
		</section>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Email activity', 'ufirstmail' ); ?></h2><span class="ufmail-muted"><?php esc_html_e( 'Last 14 days', 'ufirstmail' ); ?></span></header>
			<?php
			$labels = array();
			foreach ( array_keys( $daily ) as $d ) {
				$labels[] = wp_date( 'j M', strtotime( $d ) );
			}
			echo wp_kses( Ufmail_UI::bars( $labels, array( 'sent' => array_column( $daily, 'sent' ), 'opens' => array_column( $daily, 'opens' ), 'clicks' => array_column( $daily, 'clicks' ) ), array( 'sent' => '#cbd5e1', 'opens' => '#3b82f6', 'clicks' => '#ff6b1a' ), 190, __( 'Emails sent, opened and clicked per day', 'ufirstmail' ) ), Ufmail_UI::allowed_html() );
			?>
		</section>
	</div>
	<div>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Health check', 'ufirstmail' ); ?></h2></header>
			<ul class="ufmail-checks">
				<?php foreach ( $checks as $c ) : ?>
					<li class="<?php echo esc_attr( $c[0] ); ?>"><span class="dot"><?php echo 'ok' === $c[0] ? '✓' : '!'; ?></span><div><strong><?php echo esc_html( $c[1] ); ?></strong><small><?php echo wp_kses( $c[2], array( 'a' => array( 'href' => array() ), 'code' => array() ) ); ?></small></div></li>
				<?php endforeach; ?>
			</ul>
		</section>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'Lists', 'ufirstmail' ); ?></h2><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists' ) ); ?>"><?php esc_html_e( 'Manage', 'ufirstmail' ); ?></a></header>
			<?php $lists = Ufmail_Lists::all(); ?>
			<?php if ( $lists ) : ?>
				<dl class="ufmail-facts">
					<?php foreach ( array_slice( $lists, 0, 6 ) as $l ) : ?>
						<div><dt><?php echo esc_html( $l->name ); ?></dt><dd><?php echo esc_html( number_format_i18n( $l->subscribed ) ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			<?php else : ?>
				<p class="ufmail-muted"><?php esc_html_e( 'No lists yet.', 'ufirstmail' ); ?></p>
			<?php endif; ?>
		</section>
	</div>
</div>

<section class="ufmail-card ufmail-card--flush">
	<header class="ufmail-card__head"><h2><?php esc_html_e( 'Recent campaigns', 'ufirstmail' ); ?></h2><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns' ) ); ?>"><?php esc_html_e( 'All campaigns', 'ufirstmail' ); ?></a></header>
	<?php if ( $recent ) : ?>
		<table class="ufmail-table">
			<thead><tr><th><?php esc_html_e( 'Campaign', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Sent', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Opens', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'ufirstmail' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $recent as $c ) : ?>
				<?php $st = Ufmail_Reports::campaign( $c->id ); ?>
				<tr>
					<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => in_array( $c->status, array( 'draft', 'scheduled' ), true ) ? 'edit' : 'report', 'id' => $c->id ) ) ); ?>"><?php echo esc_html( $c->name ); ?></a><span class="sub"><?php echo esc_html( $c->subject ); ?></span></td>
					<td><?php echo wp_kses( Ufmail_UI::status_pill( $c->status ), Ufmail_UI::allowed_html() ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $st['sent'] ) ); ?></td>
					<td class="num"><?php echo $st['sent'] ? esc_html( $st['open_rate'] . '%' ) : '–'; ?></td>
					<td class="num"><?php echo $st['sent'] ? esc_html( $st['click_rate'] . '%' ) : '–'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<?php echo wp_kses( Ufmail_UI::empty_state( __( 'Send your first campaign', 'ufirstmail' ), __( 'Write an email, choose who gets it, and send or schedule it. Everything is tracked.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'edit' ) ) ) . '">' . esc_html__( 'Create a campaign', 'ufirstmail' ) . '</a>' ), Ufmail_UI::allowed_html() ); ?>
	<?php endif; ?>
</section>
<?php
/** Add-ons draw their own cards on the dashboard here. */
do_action( 'ufmail_dashboard_cards' );
Ufmail_UI::footer();
?>
