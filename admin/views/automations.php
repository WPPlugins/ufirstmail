<?php
/**
 * Sequences: a series of emails sent after something happens.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$edit     = Ufmail_Admin::q( 'edit' );
$lists    = Ufmail_Lists::all();
$tags     = Ufmail_Lists::tags();
$segments = Ufmail_Segments::all();

/**
 * One email block (also the blank template the JS clones).
 *
 * @param int|string $i     Field index.
 * @param object     $s     Step row (or an empty object for a new one).
 * @param array|null $stats Sent/opened/clicked/waiting for this step.
 */
$step_block = function ( $i, $s, $stats = null ) {
	$mins = (int) ( $s->delay ?? 0 );
	$unit = 'minutes';
	$val  = $mins;
	if ( $mins && 0 === $mins % 1440 ) {
		$unit = 'days';
		$val  = $mins / 1440;
	} elseif ( $mins && 0 === $mins % 60 ) {
		$unit = 'hours';
		$val  = $mins / 60;
	}
	$cond     = $s->cond ?? null;
	$cond_ref = $cond ? ( 'any' === $cond['ref'] ? 'any' : (string) ( (int) $cond['ref'] + 1 ) ) : 'any';
	$name     = 'steps[' . $i . ']';
	ob_start();
	?>
	<div class="ufmail-step" data-step>
		<div class="ufmail-step__head"><span class="ufmail-step__no"><?php esc_html_e( 'Email', 'ufirstmail' ); ?> <b data-n><?php echo (int) ( $s->index ?? 0 ) + 1; ?></b></span>
			<span>
			<?php if ( ! empty( $s->id ) ) : ?><button type="button" class="ufmail-btn ufmail-btn--small" data-step-test><?php esc_html_e( 'Send a test', 'ufirstmail' ); ?></button><?php endif; ?>
			<button type="button" class="ufmail-btn ufmail-btn--small ufmail-btn--danger" data-remove-step><?php esc_html_e( 'Remove', 'ufirstmail' ); ?></button></span></div>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo (int) ( $s->id ?? 0 ); ?>">
		<?php if ( $stats ) : ?>
			<p class="ufmail-help" style="margin:-4px 0 12px;"><?php
			echo esc_html( /* translators: %s: number of emails sent. */ sprintf( __( '%s sent', 'ufirstmail' ), number_format_i18n( $stats['sent'] ) ) );
			if ( $stats['sent'] ) {
				echo esc_html( ' · ' . /* translators: 1: percentage who opened, 2: percentage who clicked. */ sprintf( __( 'opened by %1$s%% · clicked by %2$s%%', 'ufirstmail' ), Ufmail_Util::pct( $stats['opens'], $stats['sent'] ), Ufmail_Util::pct( $stats['clicks'], $stats['sent'] ) ) . ( $stats['unsubs'] ? ' · ' . /* translators: %d: number of people. */ sprintf( __( '%d unsubscribed', 'ufirstmail' ), $stats['unsubs'] ) : '' ) );
			}
			echo esc_html( ' · ' . /* translators: %s: number of people. */ sprintf( __( '%s waiting to get it', 'ufirstmail' ), number_format_i18n( $stats['waiting'] ) ) );
			?></p>
		<?php endif; ?>
		<div class="ufmail-row">
			<div class="ufmail-field"><span class="l"><?php esc_html_e( 'Send it', 'ufirstmail' ); ?></span><span style="display:flex;gap:8px;align-items:center;"><input type="number" min="0" class="ufmail-input" style="width:90px" name="<?php echo esc_attr( $name ); ?>[delay_value]" value="<?php echo (int) $val; ?>"><?php echo wp_kses( Ufmail_UI::select( $name . '[delay_unit]', array( 'minutes' => 'minutes', 'hours' => 'hours', 'days' => 'days' ), $unit ), Ufmail_UI::allowed_html() ); ?> <span class="ufmail-muted" data-delay-hint><?php echo empty( $s->index ) ? esc_html__( 'after they enter', 'ufirstmail' ) : esc_html__( 'after the previous email', 'ufirstmail' ); ?></span></span></div>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Layout', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( $name . '[template]', Ufmail_Templates::choices(), $s->template ?? 'builtin:newsletter' ), Ufmail_UI::allowed_html() ); ?></label>
		</div>
		<div class="ufmail-row">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'At this time of day', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(optional,', 'ufirstmail' ); ?> <?php echo esc_html( wp_timezone_string() ); ?>)</small></span><input type="time" class="ufmail-input" style="max-width:150px" name="<?php echo esc_attr( $name ); ?>[send_time]" value="<?php echo esc_attr( $s->send_time ?? '' ); ?>"><small><?php esc_html_e( 'After the wait above, it goes out at the next time you pick.', 'ufirstmail' ); ?></small></label>
			<div class="ufmail-field"><span class="l"><?php esc_html_e( 'Days', 'ufirstmail' ); ?></span><label style="display:flex;gap:8px;align-items:center;"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[weekdays]" value="1" <?php checked( ! empty( $s->weekdays ) ); ?>> <?php esc_html_e( 'Weekdays only (Saturday and Sunday move to Monday)', 'ufirstmail' ); ?></label></div>
		</div>
		<div class="ufmail-row" data-cond-row>
			<div class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Who gets this email?', 'ufirstmail' ); ?></span>
				<span style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<select name="<?php echo esc_attr( $name ); ?>[cond_when]" data-cond-when>
						<option value=""><?php esc_html_e( 'Everyone still in the sequence', 'ufirstmail' ); ?></option>
						<?php foreach ( Ufmail_Automations::condition_options() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $cond['when'] ?? '', $k ); ?>><?php esc_html_e( 'Only people who', 'ufirstmail' ); ?> <?php echo esc_html( $label ); ?>&hellip;</option>
						<?php endforeach; ?>
					</select>
					<span data-cond-more class="<?php echo $cond ? '' : 'ufmail-hide'; ?>" style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap;">
						<select name="<?php echo esc_attr( $name ); ?>[cond_ref]" data-cond-ref data-selected="<?php echo esc_attr( $cond_ref ); ?>"><option value="any"><?php esc_html_e( 'any earlier email', 'ufirstmail' ); ?></option></select>
						<span><?php esc_html_e( 'If they did not:', 'ufirstmail' ); ?></span>
						<select name="<?php echo esc_attr( $name ); ?>[cond_else]">
							<option value="skip" <?php selected( $cond['else'] ?? 'skip', 'skip' ); ?>><?php esc_html_e( 'skip this email and carry on', 'ufirstmail' ); ?></option>
							<option value="stop" <?php selected( $cond['else'] ?? '', 'stop' ); ?>><?php esc_html_e( 'stop the sequence for them', 'ufirstmail' ); ?></option>
						</select>
					</span>
				</span>
				<small data-cond-help><?php esc_html_e( 'Example: Email 2 only to people who did not open Email 1; Email 3 only to people who clicked. People who never received the email you point at do not match.', 'ufirstmail' ); ?></small>
			</div>
		</div>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Subject', 'ufirstmail' ); ?></span><input type="text" name="<?php echo esc_attr( $name ); ?>[subject]" value="<?php echo esc_attr( $s->subject ?? '' ); ?>" placeholder="<?php echo esc_attr__( 'Welcome, {{first_name|friend}}', 'ufirstmail' ); ?>"></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Preview text', 'ufirstmail' ); ?></span><input type="text" name="<?php echo esc_attr( $name ); ?>[preheader]" value="<?php echo esc_attr( $s->preheader ?? '' ); ?>"></label>
		<label class="ufmail-field ufmail-field--wide"><span class="l"><?php esc_html_e( 'Message', 'ufirstmail' ); ?> <small style="display:inline;font-weight:400"><?php esc_html_e( '(HTML or plain text; blank lines become paragraphs)', 'ufirstmail' ); ?></small></span><textarea rows="8" name="<?php echo esc_attr( $name ); ?>[content]"><?php echo esc_textarea( $s->content ?? '' ); ?></textarea></label>
		<?php
		/**
		 * Add-ons add fields to each sequence email (inside the form, named like the fields above).
		 *
		 * @param string $name The field-name prefix for this email, e.g. steps[0].
		 * @param object $s    The email's saved settings.
		 * @param mixed  $i    Its position.
		 */
		do_action( 'ufmail_automation_step_fields', $name, $s, $i );
		?>
		<span class="ufmail-muted" data-step-test-msg role="status"></span>
	</div>
	<?php
	return ob_get_clean();
};

if ( '' !== $edit ) :
	$a      = 'new' === $edit ? null : Ufmail_Automations::get( (int) $edit );
	$steps  = $a ? Ufmail_Automations::steps( $a->id ) : array();
	$sst    = $a ? Ufmail_Automations::step_stats( $a->id ) : array();
	$stat   = $a ? Ufmail_Automations::stats( $a->id ) : null;
	$cfg    = Ufmail_Automations::settings_of( $a );
	$ttype  = $a->trigger_type ?? 'list_subscribed';
	$triggers = Ufmail_Automations::triggers();
	if ( $a && ! isset( $triggers[ $ttype ] ) ) {
		// Started by something that is not available right now (an add-on is off). Keep it selected so saving does not change it.
		/* translators: %s: the name of a trigger. */
		$triggers[ $ttype ] = sprintf( __( '%s (not available right now)', 'ufirstmail' ), $ttype );
	}
	Ufmail_UI::header( $a ? __( 'Edit sequence', 'ufirstmail' ) : __( 'New sequence', 'ufirstmail' ), __( 'Pick what starts it, write the emails, and say when people should stop.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--ghost" href="' . esc_url( Ufmail_UI::url( 'ufmail-automations' ) ) . '">' . esc_html__( '← All sequences', 'ufirstmail' ) . '</a>' );
	?>
	<?php if ( $stat ) : ?>
	<div class="ufmail-tiles">
		<?php
		echo wp_kses( Ufmail_UI::tile( __( 'In progress', 'ufirstmail' ), number_format_i18n( $stat['active'] ), __( 'people still getting emails', 'ufirstmail' ), '#3b82f6' ), Ufmail_UI::allowed_html() );
		echo wp_kses( Ufmail_UI::tile( __( 'Finished', 'ufirstmail' ), number_format_i18n( $stat['completed'] ), __( 'got every email', 'ufirstmail' ), '#16a34a' ), Ufmail_UI::allowed_html() );
		echo wp_kses( Ufmail_UI::tile( __( 'Stopped early', 'ufirstmail' ), number_format_i18n( $stat['exited'] + $stat['cancelled'] ), /* translators: %d: number of people. */ sprintf( __( '%d reached a goal or condition', 'ufirstmail' ), $stat['exited'] ), '#8b5cf6' ), Ufmail_UI::allowed_html() );
		echo wp_kses( Ufmail_UI::tile( __( 'Emails sent', 'ufirstmail' ), number_format_i18n( $stat['sent'] ), /* translators: 1: percentage who opened, 2: percentage who clicked. */ sprintf( __( '%1$s%% opened, %2$s%% clicked', 'ufirstmail' ), Ufmail_Util::pct( $stat['opens'], $stat['sent'] ), Ufmail_Util::pct( $stat['clicks'], $stat['sent'] ) ), '#ff6b1a' ), Ufmail_UI::allowed_html() );
		?>
	</div>
	<?php endif; ?>
	<?php echo wp_kses( Ufmail_UI::form_open( 'automation_save', 'id="ufmail-automation-form"' ), Ufmail_UI::allowed_html() ); ?>
	<input type="hidden" name="id" value="<?php echo (int) ( $a->id ?? 0 ); ?>">
	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'What starts it', 'ufirstmail' ); ?></h2><?php echo wp_kses( $a ? Ufmail_UI::status_pill( $a->status ) : '', Ufmail_UI::allowed_html() ); ?></header>
		<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Name', 'ufirstmail' ); ?></span><input type="text" name="a[name]" value="<?php echo esc_attr( $a->name ?? '' ); ?>" required placeholder="<?php echo esc_attr__( 'Welcome sequence', 'ufirstmail' ); ?>"></label>
		<div class="ufmail-row">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Start when', 'ufirstmail' ); ?></span><?php echo wp_kses( Ufmail_UI::select( 'a[trigger_type]', $triggers, $ttype, 'id="ufmail-trigger-type"' ), Ufmail_UI::allowed_html() ); ?></label>
			<label class="ufmail-field <?php echo 'list_subscribed' === $ttype ? '' : 'ufmail-hide'; ?>" data-trigger-for="list_subscribed"><span class="l"><?php esc_html_e( 'Which list', 'ufirstmail' ); ?></span>
				<select name="a[trigger_id]" <?php echo 'list_subscribed' === $ttype ? '' : 'disabled'; ?>><option value="0"><?php esc_html_e( 'Any list', 'ufirstmail' ); ?></option><?php foreach ( $lists as $l ) : ?><option value="<?php echo (int) $l->id; ?>" <?php selected( (int) ( $a->trigger_id ?? 0 ), (int) $l->id ); ?>><?php echo esc_html( $l->name ); ?></option><?php endforeach; ?></select></label>
			<label class="ufmail-field <?php echo 'tag_added' === $ttype ? '' : 'ufmail-hide'; ?>" data-trigger-for="tag_added"><span class="l"><?php esc_html_e( 'Which tag', 'ufirstmail' ); ?></span>
				<select name="a[trigger_id]" <?php echo 'tag_added' === $ttype ? '' : 'disabled'; ?>><option value="0"><?php esc_html_e( 'Any tag', 'ufirstmail' ); ?></option><?php foreach ( $tags as $t ) : ?><option value="<?php echo (int) $t->id; ?>" <?php selected( (int) ( $a->trigger_id ?? 0 ), (int) $t->id ); ?>><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></select></label>
			<?php foreach ( Ufmail_Automations::external_triggers() as $ext_key => $ext ) : if ( empty( $ext['choices'] ) ) { continue; } ?>
			<label class="ufmail-field <?php echo $ext_key === $ttype ? '' : 'ufmail-hide'; ?>" data-trigger-for="<?php echo esc_attr( $ext_key ); ?>"><span class="l"><?php esc_html_e( 'Which one', 'ufirstmail' ); ?></span>
				<select name="a[trigger_id]" <?php echo $ext_key === $ttype ? '' : 'disabled'; ?>><option value="0"><?php esc_html_e( 'Any', 'ufirstmail' ); ?></option><?php foreach ( $ext['choices'] as $ext_id => $ext_label ) : ?><option value="<?php echo (int) $ext_id; ?>" <?php selected( (int) ( $a->trigger_id ?? 0 ), (int) $ext_id ); ?>><?php echo esc_html( $ext_label ); ?></option><?php endforeach; ?></select></label>
			<?php endforeach; ?>
		</div>
		<?php
		/**
		 * Draw extra fields about what starts a sequence (for example rules such as "only orders over 50"). Name your inputs
		 * a[ext][your_addon][...] or read them yourself on ufmail_automation_settings.
		 *
		 * @param object|null $automation The sequence being edited (null for a new one).
		 * @param array       $cfg        Its settings, including $cfg['ext'] kept by add-ons.
		 */
		do_action( 'ufmail_automation_trigger_fields', $a, $cfg );
		/**
		 * The sentence under "What starts it" about going through a sequence once. An add-on that lets people go
		 * through it again can change it.
		 *
		 * @param string $text The sentence.
		 */
		$once_help = (string) apply_filters( 'ufmail_automation_once_help', __( 'People go through a sequence once. You can also add people who are already on your lists with "Add people now" below, whatever starts it.', 'ufirstmail' ) );
		?>
		<p class="ufmail-help"><?php echo esc_html( $once_help ); ?></p>
	</section>

	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'When people stop getting it', 'ufirstmail' ); ?></h2></header>
		<p class="ufmail-help" style="margin-top:0"><?php esc_html_e( 'Anyone who unsubscribes or bounces always stops. You can also end it early for people who reach a goal. This is checked just before each email.', 'ufirstmail' ); ?></p>
		<div class="ufmail-row">
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'They get the tag', 'ufirstmail' ); ?></span>
				<select name="a[exit_tag]"><option value="0"><?php esc_html_e( 'Do not stop for a tag', 'ufirstmail' ); ?></option><?php foreach ( $tags as $t ) : ?><option value="<?php echo (int) $t->id; ?>" <?php selected( $cfg['exit_tag'], (int) $t->id ); ?>><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></select></label>
			<label class="ufmail-field"><span class="l"><?php esc_html_e( 'They join the list', 'ufirstmail' ); ?></span>
				<select name="a[exit_list]"><option value="0"><?php esc_html_e( 'Do not stop for a list', 'ufirstmail' ); ?></option><?php foreach ( $lists as $l ) : ?><option value="<?php echo (int) $l->id; ?>" <?php selected( $cfg['exit_list'], (int) $l->id ); ?>><?php echo esc_html( $l->name ); ?></option><?php endforeach; ?></select></label>
		</div>
		<div class="ufmail-field ufmail-field--wide">
			<?php echo wp_kses( Ufmail_UI::switch_field( 'a[exit_click]', $cfg['exit_click'], __( 'They click a link in any email of this sequence', 'ufirstmail' ), __( 'Good for a sales sequence: once they click through, they stop getting the nudges.', 'ufirstmail' ) ), Ufmail_UI::allowed_html() ); ?>
		</div>
	</section>

	<section class="ufmail-card">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'The emails', 'ufirstmail' ); ?></h2></header>
		<div id="ufmail-steps"><?php foreach ( $steps as $i => $s ) { echo wp_kses( $step_block( $i, $s, $sst[ (int) $s->id ] ?? null ), Ufmail_UI::allowed_html() ); } ?></div>
		<template id="ufmail-step-template"><?php echo wp_kses( $step_block( '__i__', (object) array() ), Ufmail_UI::allowed_html() ); ?></template>
		<button type="button" class="ufmail-btn" id="ufmail-add-step"><?php esc_html_e( '+ Add an email', 'ufirstmail' ); ?></button>
		<?php if ( $a ) : ?>
			<p style="margin:14px 0 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<input type="email" class="ufmail-input" style="max-width:260px;" id="ufmail-step-test-to" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" aria-label="<?php echo esc_attr__( 'Send tests to', 'ufirstmail' ); ?>">
				<span class="ufmail-muted"><?php esc_html_e( 'Where "Send a test" goes. Save first if you changed an email\'s wording.', 'ufirstmail' ); ?></span>
			</p>
		<?php endif; ?>
	</section>
	<div class="ufmail-savebar">
		<button class="ufmail-btn"><?php esc_html_e( 'Save', 'ufirstmail' ); ?></button>
		<button class="ufmail-btn ufmail-btn--primary" name="activate" value="active"><?php esc_html_e( 'Save and turn on', 'ufirstmail' ); ?></button>
		<span class="ufmail-muted"><?php esc_html_e( 'Turning it on starts it for people who match the trigger from now on. Use "Add people now" below for people already on your lists.', 'ufirstmail' ); ?></span>
	</div>
	</form>

	<?php if ( $a ) : $people = Ufmail_Automations::people( $a->id, Ufmail_Admin::q( 'show' ), 15, max( 1, (int) Ufmail_Admin::q( 'paged', 1 ) ) ); $show = Ufmail_Admin::q( 'show' ); ?>
	<section class="ufmail-card" id="ufmail-enroll">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'Add people now', 'ufirstmail' ); ?></h2><span class="ufmail-muted"><?php esc_html_e( 'Start the sequence for people who are already subscribed', 'ufirstmail' ); ?></span></header>
		<?php echo wp_kses( Ufmail_UI::form_open( 'sequence_enroll' ), Ufmail_UI::allowed_html() ); ?>
			<input type="hidden" name="id" value="<?php echo (int) $a->id; ?>">
			<div class="ufmail-row">
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'From these lists', 'ufirstmail' ); ?></span><select name="lists[]" multiple size="4"><?php foreach ( $lists as $l ) : ?><option value="<?php echo (int) $l->id; ?>"><?php echo esc_html( $l->name ); ?></option><?php endforeach; ?></select></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'With these tags', 'ufirstmail' ); ?></span><select name="tags[]" multiple size="4"><?php foreach ( $tags as $t ) : ?><option value="<?php echo (int) $t->id; ?>"><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></select></label>
				<label class="ufmail-field"><span class="l"><?php esc_html_e( 'Or a saved segment', 'ufirstmail' ); ?></span><select name="segment_id"><option value="0"><?php esc_html_e( 'None', 'ufirstmail' ); ?></option><?php foreach ( $segments as $sg ) : ?><option value="<?php echo (int) $sg->id; ?>"><?php echo esc_html( $sg->name ); ?></option><?php endforeach; ?></select></label>
			</div>
			<label style="display:flex;gap:8px;align-items:center;margin:8px 0;"><input type="checkbox" name="everyone" value="1"> <?php esc_html_e( 'Or every subscribed contact', 'ufirstmail' ); ?></label>
			<p class="ufmail-help"><?php esc_html_e( 'People already in this sequence are skipped, and only subscribed people are added. The first email goes out after its wait time', 'ufirstmail' ); ?><?php echo 'active' === $a->status ? '' : ' ' . esc_html__( '(the sequence is not turned on yet, so they wait until you turn it on)', 'ufirstmail' ); ?>.</p>
			<button class="ufmail-btn ufmail-btn--primary" data-confirm="Add these people to the sequence now?"><?php esc_html_e( 'Add to sequence', 'ufirstmail' ); ?></button>
		</form>
	</section>

	<section class="ufmail-card ufmail-card--flush">
		<header class="ufmail-card__head"><h2><?php esc_html_e( 'People in this sequence', 'ufirstmail' ); ?></h2></header>
		<div style="padding:12px 22px;border-bottom:1px solid var(--ufmail-line)">
			<nav class="ufmail-seg" aria-label="<?php echo esc_attr__( 'Filter people', 'ufirstmail' ); ?>">
				<?php foreach ( array( '' => __( 'Everyone', 'ufirstmail' ), 'active' => __( 'In progress', 'ufirstmail' ), 'completed' => __( 'Finished', 'ufirstmail' ), 'exited' => __( 'Reached a goal', 'ufirstmail' ), 'cancelled' => __( 'Stopped', 'ufirstmail' ) ) as $key => $label ) : ?>
					<a href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-automations', array_filter( array( 'edit' => $a->id, 'show' => $key ) ) ) ); ?>" class="<?php echo $show === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php if ( $people['rows'] ) : ?>
		<table class="ufmail-table"><thead><tr><th><?php esc_html_e( 'Email', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Up next', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Note', 'ufirstmail' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( $people['rows'] as $r ) : ?>
				<tr>
					<td><?php echo wp_kses( $r->contact_id && $r->email ? '<a class="t" href="' . esc_url( Ufmail_UI::url( 'ufmail-contacts', array( 'view' => 'edit', 'id' => $r->contact_id ) ) ) . '">' . esc_html( $r->email ) . '</a>' : '<span class="ufmail-muted">' . esc_html__( 'Removed contact', 'ufirstmail' ) . '</span>', Ufmail_UI::allowed_html() ); ?></td>
					<td><?php echo wp_kses( Ufmail_UI::status_pill( 'exited' === $r->status ? 'completed' : $r->status ), Ufmail_UI::allowed_html() ); ?><?php echo wp_kses( 'exited' === $r->status ? Ufmail_UI::pill( __( 'Goal', 'ufirstmail' ), 'info' ) : '', Ufmail_UI::allowed_html() ); ?></td>
					<td><?php echo 'active' === $r->status ? esc_html( /* translators: 1: email number, 2: total emails, 3: when it is due. */ sprintf( __( 'Email %1$d of %2$d, %3$s', 'ufirstmail' ), (int) $r->step + 1, count( $steps ), strtotime( $r->next_run_at . ' UTC' ) <= time() ? __( 'due now', 'ufirstmail' ) : Ufmail_Util::local( $r->next_run_at ) ) ) : '–'; ?></td>
					<td class="ufmail-muted"><?php echo esc_html( $r->exit_reason ); ?></td>
					<td class="actions">
						<?php if ( 'active' === $r->status ) : ?>
						<?php echo wp_kses( Ufmail_UI::form_open( 'sequence_run', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $a->id; ?>"><input type="hidden" name="run" value="<?php echo (int) $r->id; ?>">
							<button class="ufmail-btn ufmail-btn--small" name="do" value="now" title="<?php echo esc_attr__( 'Send their next email at the next minute', 'ufirstmail' ); ?>"><?php esc_html_e( 'Send next now', 'ufirstmail' ); ?></button>
							<button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" name="do" value="stop" data-confirm="Stop this sequence for this person?"><?php esc_html_e( 'Stop', 'ufirstmail' ); ?></button>
						</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody></table>
		<?php echo wp_kses( Ufmail_UI::pagination( $people['total'], 15, max( 1, (int) Ufmail_Admin::q( 'paged', 1 ) ), array_filter( array( 'edit' => $a->id, 'show' => $show ) ), 'ufmail-automations' ), Ufmail_UI::allowed_html() ); ?>
		<?php else : ?>
			<div style="padding:18px 22px;" class="ufmail-muted"><?php esc_html_e( 'Nobody here yet.', 'ufirstmail' ); ?></div>
		<?php endif; ?>
	</section>
	<?php endif; ?>
	<?php
else :
	$autos = Ufmail_Automations::all();
	Ufmail_UI::header( __( 'Sequences', 'ufirstmail' ), __( 'A series of emails that sends itself, like a welcome series or a follow-up drip.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-automations', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'New sequence', 'ufirstmail' ) . '</a>' );
	?>
	<section class="ufmail-card ufmail-card--flush">
	<?php if ( $autos ) : ?>
		<table class="ufmail-table">
			<thead><tr><th><?php esc_html_e( 'Sequence', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Starts when', 'ufirstmail' ); ?></th><th><?php esc_html_e( 'Status', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Emails', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Sent', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'In progress', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Finished', 'ufirstmail' ); ?></th><th class="num"><?php esc_html_e( 'Stopped early', 'ufirstmail' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $autos as $x ) : $st = Ufmail_Automations::stats( $x->id ); $n = count( Ufmail_Automations::steps( $x->id ) ); ?>
				<tr>
					<td><a class="t" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-automations', array( 'edit' => $x->id ) ) ); ?>"><?php echo esc_html( $x->name ); ?></a></td>
					<td class="ufmail-muted"><?php echo esc_html( Ufmail_Automations::triggers()[ $x->trigger_type ] ?? $x->trigger_type ); ?></td>
					<td><?php echo wp_kses( Ufmail_UI::status_pill( $x->status ), Ufmail_UI::allowed_html() ); ?></td>
					<td class="num"><?php echo (int) $n; ?></td><td class="num"><?php echo (int) $st['sent']; ?></td><td class="num"><?php echo (int) $st['active']; ?></td><td class="num"><?php echo (int) $st['completed']; ?></td><td class="num"><?php echo (int) ( $st['exited'] + $st['cancelled'] ); ?></td>
					<td class="actions">
						<?php echo wp_kses( Ufmail_UI::form_open( 'automation_action', 'style="display:inline"' ), Ufmail_UI::allowed_html() ); ?><input type="hidden" name="id" value="<?php echo (int) $x->id; ?>">
							<?php if ( 'active' === $x->status ) : ?><button class="ufmail-btn ufmail-btn--small" name="do" value="pause"><?php esc_html_e( 'Pause', 'ufirstmail' ); ?></button><?php else : ?><button class="ufmail-btn ufmail-btn--small ufmail-btn--primary" name="do" value="activate"><?php esc_html_e( 'Turn on', 'ufirstmail' ); ?></button><?php endif; ?>
							<a class="ufmail-btn ufmail-btn--small" href="<?php echo esc_url( Ufmail_UI::url( 'ufmail-automations', array( 'edit' => $x->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'ufirstmail' ); ?></a>
							<button class="ufmail-btn ufmail-btn--small ufmail-btn--danger" name="do" value="delete" data-confirm="Delete this sequence and its emails?"><?php esc_html_e( 'Delete', 'ufirstmail' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<?php echo wp_kses( Ufmail_UI::empty_state( __( 'No sequences yet', 'ufirstmail' ), __( 'Start with a welcome sequence: one email as soon as someone joins, and another two days later. You can make later emails depend on whether they opened or clicked the earlier ones.', 'ufirstmail' ), '<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_UI::url( 'ufmail-automations', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Create a sequence', 'ufirstmail' ) . '</a>' ), Ufmail_UI::allowed_html() ); ?>
	<?php endif; ?>
	</section>
	<?php
endif;
Ufmail_UI::footer();
