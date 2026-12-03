<?php
/**
 * Contacts list with filters and bulk actions.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.
// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

global $wpdb;
$status = Ufmail_Admin::q( 'status' );
$search = Ufmail_Admin::q( 's' );
$list   = (int) Ufmail_Admin::q( 'list', 0 );
$tag    = (int) Ufmail_Admin::q( 'tag', 0 );
$paged  = max( 1, (int) Ufmail_Admin::q( 'paged', 1 ) );
$counts = Ufmail_Contacts::counts();
$res    = Ufmail_Contacts::query( array( 's' => $search, 'status' => $status, 'list' => $list, 'tag' => $tag, 'paged' => $paged, 'per_page' => 25, 'orderby' => Ufmail_Admin::q( 'orderby', 'created_at' ), 'order' => Ufmail_Admin::q( 'order', 'DESC' ) ) );
$lists  = Ufmail_Lists::all();
$tags   = Ufmail_Lists::tags();
$args   = array_filter( array( 'status' => $status, 's' => $search, 'list' => $list ?: '', 'tag' => $tag ?: '' ) );

// Lists and tags for the rows shown, in two queries.
$ids   = array_map( 'intval', wp_list_pluck( $res['rows'], 'id' ) );
$mem   = array();
$tagm  = array();
if ( $ids ) {
	$marks = Ufmail_Util::placeholders( $ids );
	$list_rows = $wpdb->get_results( $wpdb->prepare( "SELECT lc.contact_id, l.name, lc.status FROM %i lc JOIN %i l ON l.id = lc.list_id WHERE lc.contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'list_contact' ), Ufmail_Install::table( 'lists' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
	foreach ( (array) $list_rows as $r ) {
		$mem[ (int) $r->contact_id ][] = $r;
	}
	$tag_rows = $wpdb->get_results( $wpdb->prepare( "SELECT tc.contact_id, t.name FROM %i tc JOIN %i t ON t.id = tc.tag_id WHERE tc.contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'tag_contact' ), Ufmail_Install::table( 'tags' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
	foreach ( (array) $tag_rows as $r ) {
		$tagm[ (int) $r->contact_id ][] = $r->name;
	}
}

$export = Ufmail_UI::form_open( 'contacts_export', 'style="display:inline"' ) . '<input type="hidden" name="s" value="' . esc_attr( $search ) . '"><input type="hidden" name="status" value="' . esc_attr( $status ) . '"><input type="hidden" name="list" value="' . (int) $list . '"><input type="hidden" name="tag" value="' . (int) $tag . '"><button class="ufmail-btn ufmail-btn--ghost">' . esc_html__( 'Export CSV', 'ufirstmail' ) . '</button></form>';
Ufmail_UI::header(
	__( 'Contacts', 'ufirstmail' ),
	__( 'Everyone who has signed up or been added.', 'ufirstmail' ),
	$export . '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import', 'ufirstmail' ) . '</a><a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'edit' ) ) ) . '">' . esc_html__( 'Add contact', 'ufirstmail' ) . '</a>'
);
?>
<div class="ufmail-filters">
	<nav class="ufmail-seg" aria-label="<?php echo esc_attr__( 'Filter by status', 'ufirstmail' ); ?>">
		<?php foreach ( array( '' => __( 'All', 'ufirstmail' ), 'subscribed' => __( 'Subscribed', 'ufirstmail' ), 'pending' => __( 'Pending', 'ufirstmail' ), 'unsubscribed' => __( 'Unsubscribed', 'ufirstmail' ), 'bounced' => __( 'Bounced', 'ufirstmail' ), 'complained' => __( 'Complained', 'ufirstmail' ) ) as $key => $label ) : ?>
			<a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-contacts', array_merge( $args, array( 'status' => $key, 'paged' => 1 ) ) ) ); ?>" class="<?php echo $status === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?><b><?php echo (int) ( '' === $key ? $counts['all'] : $counts[ $key ] ); ?></b></a>
		<?php endforeach; ?>
	</nav>
	<form method="get" style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap;">
		<input type="hidden" name="page" value="ufmail-contacts">
		<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
		<select name="list" aria-label="<?php echo esc_attr__( 'Filter by list', 'ufirstmail' ); ?>"><option value="0"><?php esc_html_e( 'All lists', 'ufirstmail' ); ?></option><?php foreach ( $lists as $l ) : ?><option value="<?php echo (int) $l->id; ?>" <?php selected( $list, (int) $l->id ); ?>><?php echo esc_html( $l->name ); ?></option><?php endforeach; ?></select>
		<select name="tag" aria-label="<?php echo esc_attr__( 'Filter by tag', 'ufirstmail' ); ?>"><option value="0"><?php esc_html_e( 'All tags', 'ufirstmail' ); ?></option><?php foreach ( $tags as $t ) : ?><option value="<?php echo (int) $t->id; ?>" <?php selected( $tag, (int) $t->id ); ?>><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></select>
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search name or email', 'ufirstmail' ); ?>">
		<button class="ufmail-btn"><?php esc_html_e( 'Filter', 'ufirstmail' ); ?></button>
	</form>
</div>

<section class="ufmail-card ufmail-card--flush">
<?php if ( $res['rows'] ) : ?>
	<?php echo wp_kses( Ufmail_UI::form_open( 'contact_bulk', 'id="ufmail-bulk-form"' ), Ufmail_UI::allowed_html() ); ?>
	<div class="ufmail-bulk">
		<select name="bulk" id="ufmail-bulk-action" aria-label="<?php echo esc_attr__( 'Bulk action', 'ufirstmail' ); ?>">
			<option value=""><?php esc_html_e( 'Bulk action…', 'ufirstmail' ); ?></option>
			<option value="add_list"><?php esc_html_e( 'Add to list', 'ufirstmail' ); ?></option><option value="remove_list"><?php esc_html_e( 'Remove from list', 'ufirstmail' ); ?></option>
			<option value="add_tag"><?php esc_html_e( 'Add tag', 'ufirstmail' ); ?></option><option value="remove_tag"><?php esc_html_e( 'Remove tag', 'ufirstmail' ); ?></option>
			<option value="unsubscribe"><?php esc_html_e( 'Unsubscribe', 'ufirstmail' ); ?></option><option value="delete"><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></option>
		</select>
		<select name="target" id="ufmail-bulk-target" class="ufmail-hide" aria-label="<?php echo esc_attr__( 'Which list or tag', 'ufirstmail' ); ?>">
			<optgroup label="Lists" data-for="list"><?php foreach ( $lists as $l ) : ?><option value="<?php echo (int) $l->id; ?>"><?php echo esc_html( $l->name ); ?></option><?php endforeach; ?></optgroup>
			<optgroup label="Tags" data-for="tag"><?php foreach ( $tags as $t ) : ?><option value="<?php echo (int) $t->id; ?>"><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></optgroup>
		</select>
		<button class="ufmail-btn ufmail-btn--small" data-confirm-bulk><?php esc_html_e( 'Apply', 'ufirstmail' ); ?></button>
		<span class="ufmail-muted" id="ufmail-bulk-count"></span>
	</div>
	<table class="ufmail-table">
		<thead><tr>
			<th class="check"><input type="checkbox" id="ufmail-check-all" aria-label="<?php echo esc_attr__( 'Select all', 'ufirstmail' ); ?>"></th>
			<th><?php esc_html_e( 'Contact', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Lists and tags', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Opens', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Joined', 'ufirstmail' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $res['rows'] as $c ) : ?>
			<tr>
				<td class="check"><input type="checkbox" name="ids[]" value="<?php echo (int) $c->id; ?>" aria-label="Select <?php echo esc_attr( $c->email ); ?>"></td>
				<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'edit', 'id' => $c->id ) ) ); ?>"><?php echo esc_html( $c->email ); ?></a><span class="sub"><?php echo esc_html( Ufmail_Contacts::full_name( $c ) ?: '-' ); ?><?php echo $c->source ? ' · ' . esc_html( /* translators: %s: where the person signed up. */ sprintf( __( 'via %s', 'ufirstmail' ), Ufmail_Util::source_label( $c->source ) ) ) : ''; ?></span></td>
				<td><?php echo wp_kses( Ufmail_UI::status_pill( $c->status ), Ufmail_UI::allowed_html() ); ?></td>
				<td>
					<?php foreach ( (array) ( $mem[ (int) $c->id ] ?? array() ) as $m ) : ?><?php echo wp_kses( Ufmail_UI::pill( $m->name . ( 'subscribed' === $m->status ? '' : ' (' . $m->status . ')' ), 'subscribed' === $m->status ? 'list' : 'muted' ), Ufmail_UI::allowed_html() ); ?><?php endforeach; ?>
					<?php foreach ( (array) ( $tagm[ (int) $c->id ] ?? array() ) as $tn ) : ?><?php echo wp_kses( Ufmail_UI::pill( $tn, 'tag' ), Ufmail_UI::allowed_html() ); ?><?php endforeach; ?>
				</td>
				<td class="num"><?php echo (int) $c->opens; ?></td><td class="num"><?php echo (int) $c->clicks; ?></td>
				<td><?php echo esc_html( Ufmail_Util::local( $c->created_at, 'j M Y' ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</form>
	<?php echo wp_kses( Ufmail_UI::pagination( $res['total'], 25, $paged, $args, 'ufmail-contacts' ), Ufmail_UI::allowed_html() ); ?>
<?php else : ?>
	<?php echo wp_kses( Ufmail_UI::empty_state( $search || $status || $list || $tag ? __( 'No contacts match', 'ufirstmail' ) : __( 'No contacts yet', 'ufirstmail' ), $search || $status || $list || $tag ? __( 'Try different filters.', 'ufirstmail' ) : __( 'Add people one by one, import a CSV, or put a signup form on your site.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'import' ) ) ) . '">' . esc_html__( 'Import contacts', 'ufirstmail' ) . '</a>' ), Ufmail_UI::allowed_html() ); ?>
<?php endif; ?>
</section>
<?php Ufmail_UI::footer(); ?>
