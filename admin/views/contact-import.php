<?php
/**
 * Import contacts: CSV upload with column mapping and WordPress users.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$token = Ufmail_Admin::q( 'file' );
$path  = $token ? Ufmail_Admin::import_path( $token ) : '';
$lists = Ufmail_Lists::all();

Ufmail_UI::header( __( 'Import contacts', 'ufirstmail' ), __( 'Bring people in from a spreadsheet or from your WordPress users.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts' ) ) . '">' . esc_html__( '← All contacts', 'ufirstmail' ) . '</a>' );

if ( $path && file_exists( $path ) ) :
	$peek    = Ufmail_Contacts::peek_csv( $path, 6 );
	$rows    = $peek['rows'];
	$cols    = $rows ? count( $rows[0] ) : 0;
	$first   = $rows[0] ?? array();
	$guess_h = $rows && ! array_filter( $first, function ( $v ) { return is_email( trim( (string) $v ) ); } );
	$options = array(
		''           => __( 'Do not import', 'ufirstmail' ),
		'email'      => __( 'Email address', 'ufirstmail' ),
		'first_name' => __( 'First name', 'ufirstmail' ),
		'last_name'  => __( 'Last name', 'ufirstmail' ),
		'tags'       => __( 'Tags (comma separated)', 'ufirstmail' ),
	);
	/**
	 * Columns a CSV can be mapped to: key => label. Add-ons add their own (use a key such as "cf:company"); the
	 * values are handed to the ufmail_import_extra action.
	 */
	$options = (array) apply_filters( 'ufmail_import_fields', $options );
	$guess = function ( $label ) {
		$l = strtolower( preg_replace( '/[^a-z]/i', '', (string) $label ) );
		if ( false !== strpos( $l, 'mail' ) ) {
			return 'email';
		}
		if ( in_array( $l, array( 'first', 'firstname', 'fname', 'givenname' ), true ) ) {
			return 'first_name';
		}
		if ( in_array( $l, array( 'last', 'lastname', 'lname', 'surname', 'familyname' ), true ) ) {
			return 'last_name';
		}
		return '';
	};
	?>
	<?php echo wp_kses( Ufmail_UI::form_open( 'import_run' ), Ufmail_UI::allowed_html() ); ?>
	<input type="hidden" name="file" value="<?php echo esc_attr( $token ); ?>"><input type="hidden" name="delimiter" value="<?php echo esc_attr( (string) array_search( $peek['delimiter'], Ufmail_Admin::DELIMITERS, true ) ); ?>">
	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( '1. Match your columns', 'ufirstmail' ); ?></h2><label style="font-size:13px;font-weight:600;"><input type="checkbox" name="header" value="1" <?php checked( $guess_h ); ?>> <?php esc_html_e( 'The first row is a header', 'ufirstmail' ); ?></label></header>
		<?php if ( $rows ) : ?>
		<div style="overflow-x:auto;"><table class="ufmail-table">
			<thead><tr><?php for ( $i = 0; $i < $cols; $i++ ) : ?><th><select name="map[<?php echo (int) $i; ?>]"><?php foreach ( $options as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $guess( $first[ $i ] ?? '' ), $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?><option value="meta:<?php echo esc_attr( sanitize_key( $first[ $i ] ?? 'field' . $i ) ?: 'field' . $i ); ?>"><?php esc_html_e( 'Custom field:', 'ufirstmail' ); ?> <?php echo esc_html( $first[ $i ] ?? '' ); ?></option></select></th><?php endfor; ?></tr></thead>
			<tbody><?php foreach ( array_slice( $rows, 0, 5 ) as $r ) : ?><tr><?php for ( $i = 0; $i < $cols; $i++ ) : ?><td><?php echo esc_html( $r[ $i ] ?? '' ); ?></td><?php endfor; ?></tr><?php endforeach; ?></tbody>
		</table></div>
		<?php else : ?>
			<p style="padding:18px 22px;"><?php esc_html_e( 'That file looks empty.', 'ufirstmail' ); ?></p>
		<?php endif; ?>
	</section>
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( '2. Where should they go?', 'ufirstmail' ); ?></h2></header>
		<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Add them to these lists', 'ufirstmail' ); ?></span><div class="ufmail-checklist"><?php foreach ( $lists as $l ) : ?><label class="ufmail-chip"><input type="checkbox" name="lists[]" value="<?php echo (int) $l->id; ?>"> <?php echo esc_html( $l->name ); ?></label><?php endforeach; ?></div></div>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Tag them as', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional)', 'ufirstmail' ); ?></small></span><input type="text" name="tags" placeholder="imported-oct"></label>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Status', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'status', array( 'subscribed' => __( 'Subscribed: they already agreed to get your email', 'ufirstmail' ), 'pending' => __( 'Pending: email them a confirmation link first (safest)', 'ufirstmail' ) ), 'subscribed' ), Ufmail_UI::allowed_html() ); ?></label>
		<?php echo wp_kses( Ufmail_UI::switch_field( 'update', false, __( 'Update names for people who are already contacts', 'ufirstmail' ), __( 'Off by default so a spreadsheet never overwrites what you know.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		<div class="ufmail-alert ufmail-alert--warn" style="max-width:640px;"><label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'I confirm these people agreed to receive my emails. Anyone who previously unsubscribed or bounced is skipped automatically.', 'ufirstmail' ); ?></label></div>
	</section>
	<div class="ufmail-savebar"><button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Import contacts', 'ufirstmail' ); ?></button><a class="ufmail-btn" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'import' ) ) ); ?>"><?php esc_html_e( 'Start over', 'ufirstmail' ); ?></a></div>
	</form>
<?php else : ?>
	<div class="ufmail-grid ufmail-grid--2">
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'From a CSV file', 'ufirstmail' ); ?></h2></header>
			<p class="ufmail-muted"><?php esc_html_e( 'Export your list from a spreadsheet or another email tool as CSV. You will match the columns on the next step.', 'ufirstmail' ); ?></p>
			<?php echo wp_kses( Ufmail_UI::form_open( 'import_upload', 'enctype="multipart/form-data"' ), Ufmail_UI::allowed_html() ); ?>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'CSV file', 'ufirstmail' ); ?></span><input type="file" name="csv" accept=".csv,.txt" required><small><?php esc_html_e( 'Up to 20 MB. Commas, semicolons or tabs all work.', 'ufirstmail' ); ?></small></label>
				<button class="ufmail-btn ufmail-btn--primary"><?php esc_html_e( 'Upload and continue', 'ufirstmail' ); ?></button>
			</form>
		</section>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'From your WordPress users', 'ufirstmail' ); ?></h2></header>
			<?php echo wp_kses( Ufmail_UI::form_open( 'import_users' ), Ufmail_UI::allowed_html() ); ?>
				<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Roles to import', 'ufirstmail' ); ?></span><div class="ufmail-checklist"><?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?><label class="ufmail-chip"><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $slug ); ?>"> <?php echo esc_html( translate_user_role( $name ) ); ?></label><?php endforeach; ?></div></div>
				<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Add them to', 'ufirstmail' ); ?></span><div class="ufmail-checklist"><?php foreach ( $lists as $l ) : ?><label class="ufmail-chip"><input type="checkbox" name="lists[]" value="<?php echo (int) $l->id; ?>"> <?php echo esc_html( $l->name ); ?></label><?php endforeach; ?></div></div>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Status', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'status', array( 'pending' => __( 'Pending: ask them to confirm (recommended)', 'ufirstmail' ), 'subscribed' => __( 'Subscribed', 'ufirstmail' ) ), 'pending' ), Ufmail_UI::allowed_html() ); ?></label>
				<button class="ufmail-btn" data-confirm="Import the selected users? With 'Pending' each one gets a confirmation email."><?php esc_html_e( 'Import users', 'ufirstmail' ); ?></button>
			</form>
		</section>
	</div>
<?php endif; ?>
<?php Ufmail_UI::footer(); ?>
