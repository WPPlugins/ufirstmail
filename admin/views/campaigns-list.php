<?php
/**
 * Campaign list.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$status = Ufmail_Admin::q( 'status' );
$search = Ufmail_Admin::q( 's' );
$paged  = max( 1, (int) Ufmail_Admin::q( 'paged', 1 ) );
$counts = Ufmail_Campaigns::counts();
$res    = Ufmail_Campaigns::query( array( 'status' => $status, 's' => $search, 'paged' => $paged, 'per_page' => 20 ) );

Ufmail_UI::header( __( 'Campaigns', 'ufirstmail' ), __( 'Write, schedule and send emails to your subscribers.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'edit' ) ) ) . '">' . esc_html__( 'New campaign', 'ufirstmail' ) . '</a>' );
?>
<div class="ufmail-filters">
	<nav class="ufmail-seg" aria-label="<?php echo esc_attr__( 'Filter by status', 'ufirstmail' ); ?>">
		<?php foreach ( array( '' => __( 'All', 'ufirstmail' ), 'draft' => __( 'Drafts', 'ufirstmail' ), 'scheduled' => __( 'Scheduled', 'ufirstmail' ), 'sending' => __( 'Sending', 'ufirstmail' ), 'paused' => __( 'Paused', 'ufirstmail' ), 'sent' => __( 'Sent', 'ufirstmail' ) ) as $key => $label ) : ?>
			<a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', $key ? array( 'status' => $key ) : array() ) ); ?>" class="<?php echo $status === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?><b><?php echo (int) ( '' === $key ? $counts['all'] : $counts[ $key ] ); ?></b></a>
		<?php endforeach; ?>
	</nav>
	<form method="get" style="margin-left:auto;display:flex;gap:8px;">
		<input type="hidden" name="page" value="ufmail-campaigns">
		<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search campaigns', 'ufirstmail' ); ?>">
		<button class="ufmail-btn"><?php esc_html_e( 'Search', 'ufirstmail' ); ?></button>
	</form>
</div>

<section class="ufmail-card ufmail-card--flush">
<?php if ( $res['rows'] ) : ?>
	<table class="ufmail-table">
		<thead><tr><th><?php esc_html_e( 'Campaign', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Recipients', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Opens', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'When', 'ufirstmail' ); ?></th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $res['rows'] as $c ) : ?>
			<?php
			$st     = Ufmail_Reports::campaign( $c->id );
			$live   = in_array( $c->status, array( 'sending', 'sent', 'paused', 'cancelled' ), true );
			$target = $live ? 'report' : 'edit';
			$when   = $c->completed_at ?: ( $c->started_at ?: $c->scheduled_at );
			?>
			<tr>
				<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => $target, 'id' => $c->id ) ) ); ?>"><?php echo esc_html( $c->name ); ?></a><span class="sub"><?php echo esc_html( $c->subject ?: __( 'No subject yet', 'ufirstmail' ) ); ?></span><?php if ( $c->follow_of ) : ?><span class="sub"><?php esc_html_e( 'Follow-up', 'ufirstmail' ); ?>: <?php echo esc_html( Ufmail_Campaigns::follow_label( $c ) ); ?></span><?php endif; ?></td>
				<td><?php echo wp_kses( Ufmail_UI::status_pill( $c->status ), Ufmail_UI::allowed_html() ); ?></td>
				<td class="num"><?php echo $live ? esc_html( number_format_i18n( $st['sent'] ) . ' / ' . number_format_i18n( $st['total'] ) ) : '–'; ?></td>
				<td class="num"><?php echo $st['sent'] ? esc_html( $st['open_rate'] . '%' ) : '–'; ?></td>
				<td class="num"><?php echo $st['sent'] ? esc_html( $st['click_rate'] . '%' ) : '–'; ?></td>
				<td><?php echo wp_kses( $when ? esc_html( Ufmail_Util::local( $when ) ) : '<span class="ufmail-muted">' . esc_html__( 'Not scheduled', 'ufirstmail' ) . '</span>', Ufmail_UI::allowed_html() ); ?></td>
				<td class="actions">
					<a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => $target, 'id' => $c->id ) ) ); ?>"><?php echo $live ? esc_html__( 'Report', 'ufirstmail' ) : esc_html__( 'Edit', 'ufirstmail' ); ?></a>
					<?php echo wp_kses( Ufmail_UI::form_open( 'campaign_action', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?>
						<input type="hidden" name="id" value="<?php echo (int) $c->id; ?>">
						<button class="ufmail-btn ufmail-btn--small" name="do" value="duplicate" title="<?php echo esc_attr__( 'Make a copy', 'ufirstmail' ); ?>"><?php esc_html_e( 'Copy', 'ufirstmail' ); ?></button>
						<button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" name="do" value="delete" data-confirm="Delete this campaign and its report? This cannot be undone."><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php echo wp_kses( Ufmail_UI::pagination( $res['total'], 20, $paged, array_filter( array( 'status' => $status, 's' => $search ) ), 'ufmail-campaigns' ), Ufmail_UI::allowed_html() ); ?>
<?php else : ?>
	<?php echo wp_kses( Ufmail_UI::empty_state( $search || $status ? __( 'Nothing matches', 'ufirstmail' ) : __( 'No campaigns yet', 'ufirstmail' ), $search || $status ? __( 'Try a different filter or search.', 'ufirstmail' ) : __( 'Your first campaign takes about five minutes: write it, pick who gets it, and send.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-campaigns', array( 'view' => 'edit' ) ) ) . '">' . esc_html__( 'Create a campaign', 'ufirstmail' ) . '</a>' ), Ufmail_UI::allowed_html() ); ?>
<?php endif; ?>
</section>
<?php Ufmail_UI::footer(); ?>
