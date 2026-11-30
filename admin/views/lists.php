<?php
/**
 * Lists, tags and saved segments.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$lists     = Ufmail_Lists::all();
$tags      = Ufmail_Lists::tags();
$segments  = Ufmail_Segments::all();
$edit_list = (int) Ufmail_Admin::q( 'edit_list', 0 );
$seg_param = Ufmail_Admin::q( 'segment' );
$edit_seg  = 'new' === $seg_param ? (object) array( 'id' => 0, 'name' => '', 'rules' => '' ) : ( $seg_param ? Ufmail_Segments::get( (int) $seg_param ) : null );
$el        = $edit_list ? Ufmail_Lists::get( $edit_list ) : null;

Ufmail_UI::header( __( 'Lists & segments', 'ufirstmail' ), __( 'Group people by what they signed up for, and find the right audience for each email.', 'ufirstmail' ) );
?>
<div class="ufmail-grid ufmail-grid--main">
<div>
	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Lists', 'ufirstmail' ); ?></h2></header>
		<?php if ( $lists ) : ?>
		<table class="ufmail-table">
			<thead><tr><th><?php esc_html_e( 'List', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Opt-in', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Subscribed', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Pending', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Left', 'ufirstmail' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $lists as $l ) : ?>
				<tr>
					<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'list' => $l->id ) ) ); ?>"><?php echo esc_html( $l->name ); ?></a><?php echo wp_kses( $l->description ? '<span class="sub">' . esc_html( $l->description ) . '</span>' : '', Ufmail_UI::allowed_html() ); ?></td>
					<td><?php echo wp_kses( $l->double_optin ? Ufmail_UI::pill( __( 'Double', 'ufirstmail' ), 'ok' ) : Ufmail_UI::pill( __( 'Single', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?></td>
					<td class="num"><?php echo (int) $l->subscribed; ?></td><td class="num"><?php echo (int) $l->pending; ?></td><td class="num"><?php echo (int) $l->unsub; ?></td>
					<td class="actions">
						<a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists', array( 'edit_list' => $l->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'ufirstmail' ); ?></a>
						<?php echo wp_kses( Ufmail_UI::form_open( 'list_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $l->id; ?>"><button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-confirm="Delete the list &quot;<?php echo esc_attr( $l->name ); ?>&quot;? The people on it stay in your contacts."><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button></form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php else : ?>
			<div style="padding:18px 22px;" class="ufmail-muted"><?php esc_html_e( 'No lists yet. Add your first one on the right.', 'ufirstmail' ); ?></div>
		<?php endif; ?>
	</section>

	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Segments', 'ufirstmail' ); ?></h2><a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists', array( 'segment' => 'new' ) ) ); ?>"><?php esc_html_e( '+ New segment', 'ufirstmail' ); ?></a></header>
		<p class="ufmail-muted" style="padding:0 22px;margin:0 0 12px;"><?php esc_html_e( 'A segment is a saved set of rules, like "opened an email in the last 30 days" or "has the tag vip". Use it to narrow any campaign.', 'ufirstmail' ); ?></p>
		<?php if ( $segments ) : ?>
		<table class="ufmail-table">
			<thead><tr><th><?php esc_html_e( 'Segment', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Rules', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'People now', 'ufirstmail' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $segments as $sg ) : $rules = Ufmail_Segments::rules_of( $sg ); ?>
				<tr>
					<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists', array( 'segment' => $sg->id ) ) ); ?>"><?php echo esc_html( $sg->name ); ?></a></td>
					<td class="ufmail-muted"><?php echo esc_html( /* translators: %d: number of conditions. */ sprintf( _n( '%d condition', '%d conditions', count( $rules['conditions'] ), 'ufirstmail' ), count( $rules['conditions'] ) ) . ', ' . /* translators: %s: "all" or "any". */ sprintf( __( 'match %s', 'ufirstmail' ), $rules['match'] ) ); ?></td>
					<td class="num"><?php echo (int) Ufmail_Segments::count( array( 'segment_id' => $sg->id ) ); ?></td>
					<td class="actions"><a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists', array( 'segment' => $sg->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'ufirstmail' ); ?></a>
						<?php echo wp_kses( Ufmail_UI::form_open( 'segment_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $sg->id; ?>"><button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-confirm="Delete this segment?"><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button></form></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</section>

	<?php if ( $edit_seg ) : ?>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php echo $edit_seg->id ? esc_html__( 'Edit segment', 'ufirstmail' ) : esc_html__( 'New segment', 'ufirstmail' ); ?></h2></header>
		<?php echo wp_kses( Ufmail_UI::form_open( 'segment_save' ), Ufmail_UI::allowed_html() ); ?>
			<input type="hidden" name="id" value="<?php echo (int) $edit_seg->id; ?>">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Name', 'ufirstmail' ); ?></span><input type="text" name="name" value="<?php echo esc_attr( $edit_seg->name ); ?>" required placeholder="<?php echo esc_attr__( 'Engaged in the last 30 days', 'ufirstmail' ); ?>"></label>
			<?php echo wp_kses( Ufmail_UI::rules_builder( 'rules', Ufmail_Segments::rules_of( $edit_seg ) ), Ufmail_UI::allowed_html() ); ?>
			<p style="margin-top:16px;"><button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Save segment', 'ufirstmail' ); ?></button> <a class="ufmail-btn" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-lists' ) ); ?>"><?php esc_html_e( 'Cancel', 'ufirstmail' ); ?></a></p>
		</form>
	</section>
	<?php endif; ?>
</div>

<aside>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php echo $el ? esc_html__( 'Edit list', 'ufirstmail' ) : esc_html__( 'Add a list', 'ufirstmail' ); ?></h2><?php echo wp_kses( $el ? '<a href="' . esc_url( Ufmail_UI::url( 'ufmail-lists' ) ) . '">' . esc_html__( 'Cancel', 'ufirstmail' ) . '</a>' : '', Ufmail_UI::allowed_html() ); ?></header>
		<?php echo wp_kses( Ufmail_UI::form_open( 'list_save' ), Ufmail_UI::allowed_html() ); ?>
			<input type="hidden" name="id" value="<?php echo (int) ( $el->id ?? 0 ); ?>">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Name', 'ufirstmail' ); ?></span><input type="text" name="name" value="<?php echo esc_attr( $el->name ?? '' ); ?>" required placeholder="<?php echo esc_attr__( 'Product news', 'ufirstmail' ); ?>"></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Description', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(shown to people on their preferences page)', 'ufirstmail' ); ?></small></span><textarea name="description" rows="2"><?php echo esc_textarea( $el->description ?? '' ); ?></textarea></label>
			<?php echo wp_kses( Ufmail_UI::switch_field( 'double_optin', $el->double_optin ?? 0, __( 'Ask people to confirm', 'ufirstmail' ), __( 'People who join this list by a form get an email with a link to confirm first.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
			<button class="ufmail-btn ufmail-btn--primary"><?php echo $el ? esc_html__( 'Save list', 'ufirstmail' ) : esc_html__( 'Add list', 'ufirstmail' ); ?></button>
		</form>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Tags', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-muted" style="margin-top:0"><?php esc_html_e( 'Tags are quick labels for people, like "beta-tester" or "vip".', 'ufirstmail' ); ?></p>
		<div style="margin-bottom:14px;">
		<?php foreach ( $tags as $t ) : ?>
			<span class="ufmail-pill ufmail-pill--tag" style="padding-right:4px;"><?php echo esc_html( $t->name ); ?> · <?php echo (int) $t->contacts; ?>
				<?php echo wp_kses( Ufmail_UI::form_open( 'tag_delete', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><button class="ufmail-btn ufmail-btn--small" style="min-height:20px;padding:0 7px;border:0;background:transparent;font-size:14px;" aria-label="Delete tag <?php echo esc_attr( $t->name ); ?>" data-confirm="Delete the tag &quot;<?php echo esc_attr( $t->name ); ?>&quot;?">×</button></form></span>
		<?php endforeach; ?>
		<?php if ( ! $tags ) : ?><span class="ufmail-muted"><?php esc_html_e( 'No tags yet.', 'ufirstmail' ); ?></span><?php endif; ?>
		</div>
		<?php echo wp_kses( Ufmail_UI::form_open( 'tag_save' ), Ufmail_UI::allowed_html() ); ?>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'New tags', 'ufirstmail' ); ?></span><input type="text" name="names" placeholder="<?php echo esc_attr__( 'vip, beta-tester', 'ufirstmail' ); ?>"></label>
			<button class="ufmail-btn"><?php esc_html_e( 'Add tags', 'ufirstmail' ); ?></button>
		</form>
	</section>
</aside>
</div>
<?php Ufmail_UI::footer(); ?>
