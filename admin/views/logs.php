<?php
/**
 * Email log: every message sent through the plugin, and any errors.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

global $wpdb;
$t       = Ufmail_Install::table( 'log' );
$status  = Ufmail_Admin::q( 'status' );
$context = Ufmail_Admin::q( 'context' );
$search  = Ufmail_Admin::q( 's' );
$paged   = max( 1, (int) Ufmail_Admin::q( 'paged', 1 ) );
// Each filter is a value: an empty one matches everything, so the query itself never changes.
$status  = in_array( $status, array( 'sent', 'failed' ), true ) ? $status : '';
$context = in_array( $context, array( 'campaign', 'automation', 'system', 'test', 'wp' ), true ) ? $context : '';
$like    = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
$total   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE (%s = \'\' OR status = %s) AND (%s = \'\' OR context = %s) AND (%s = \'\' OR to_email LIKE %s OR subject LIKE %s)', $t, $status, $status, $context, $context, $like, $like, $like ) );
$rows    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE (%s = \'\' OR status = %s) AND (%s = \'\' OR context = %s) AND (%s = \'\' OR to_email LIKE %s OR subject LIKE %s) ORDER BY id DESC LIMIT 25 OFFSET %d', $t, $status, $status, $context, $context, $like, $like, $like, ( $paged - 1 ) * 25 ) );
$failed24 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'failed' AND created_at >= %s", $t, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
$labels   = array( 'campaign' => __( 'Campaign', 'ufirstmail' ), 'automation' => __( 'Automation', 'ufirstmail' ), 'system' => __( 'Confirmation', 'ufirstmail' ), 'test' => __( 'Test', 'ufirstmail' ), 'wp' => 'WordPress' );

Ufmail_UI::header( __( 'Email log', 'ufirstmail' ), __( 'Everything sent through UfirstMail, so you can see what happened.', 'ufirstmail' ), Ufmail_UI::form_open( 'logs_clear', 'style="display:inline"' ) . '<button class="ufmail-btn ufmail-btn--ghost" data-confirm="' . esc_attr__( 'Clear the whole email log?', 'ufirstmail' ) . '">' . esc_html__( 'Clear log', 'ufirstmail' ) . '</button></form>' );
?>
<?php if ( $failed24 ) : ?><div class="ufmail-alert ufmail-alert--warn"><span><?php echo (int) $failed24; ?> <?php esc_html_e( 'email', 'ufirstmail' ); ?><?php echo 1 === $failed24 ? '' : 's'; ?> <?php esc_html_e( 'failed in the last 24 hours. Check the SMTP settings if many are failing.', 'ufirstmail' ); ?></span><a class="ufmail-alert__x" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-logs', array( 'status' => 'failed' ) ) ); ?>"><?php esc_html_e( 'Show failures', 'ufirstmail' ); ?></a></div><?php endif; ?>
<div class="ufmail-filters">
	<nav class="ufmail-seg" aria-label="<?php echo esc_attr__( 'Filter by result', 'ufirstmail' ); ?>">
		<?php foreach ( array( '' => __( 'All', 'ufirstmail' ), 'sent' => __( 'Sent', 'ufirstmail' ), 'failed' => __( 'Failed', 'ufirstmail' ) ) as $key => $label ) : ?><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-logs', array_filter( array( 'status' => $key, 'context' => $context ) ) ) ); ?>" class="<?php echo $status === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
	</nav>
	<form method="get" style="margin-left:auto;display:flex;gap:8px;"><input type="hidden" name="page" value="ufmail-logs"><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
		<select name="context" aria-label="<?php echo esc_attr__( 'Type', 'ufirstmail' ); ?>"><option value=""><?php esc_html_e( 'All types', 'ufirstmail' ); ?></option><?php foreach ( $labels as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $context, $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search address or subject', 'ufirstmail' ); ?>"><button class="ufmail-btn"><?php esc_html_e( 'Filter', 'ufirstmail' ); ?></button></form>
</div>
<section class="ufmail-card ufmail-card--flush">
<?php if ( $rows ) : ?>
	<table class="ufmail-table"><thead><tr><th><?php esc_html_e( 'When', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'To', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Subject', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Type', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Result', 'ufirstmail' ); ?></th></tr></thead><tbody>
	<?php foreach ( $rows as $r ) : ?>
		<tr>
			<td style="white-space:nowrap"><?php echo esc_html( Ufmail_Util::local( $r->created_at, 'j M, H:i:s' ) ); ?></td>
			<td><?php echo esc_html( $r->to_email ); ?></td>
			<td style="max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo esc_html( $r->subject ); ?></td>
			<td><?php echo wp_kses( Ufmail_UI::pill( $labels[ $r->context ] ?? $r->context ), Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( $r->campaign_id ? ' <a class="ufmail-muted" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $r->campaign_id ) ) ) . '">' . esc_html__( 'report', 'ufirstmail' ) . '</a>' : '', Ufmail_UI::allowed_html() ); ?></td>
			<td><?php echo wp_kses( Ufmail_UI::status_pill( $r->status ), Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( $r->error ? '<span class="sub">' . esc_html( $r->error ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody></table>
	<?php echo wp_kses( Ufmail_UI::pagination( $total, 25, $paged, array_filter( array( 'status' => $status, 'context' => $context, 's' => $search ) ), 'ufmail-logs' ), Ufmail_UI::allowed_html() ); ?>
<?php else : ?>
	<?php echo wp_kses( Ufmail_UI::empty_state( __( 'Nothing logged yet', 'ufirstmail' ), __( 'Emails sent by campaigns, automations, confirmations and tests appear here.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
<?php endif; ?>
</section>
<?php Ufmail_UI::footer(); ?>
