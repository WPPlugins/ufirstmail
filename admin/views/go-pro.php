<?php
/**
 * A plain, static page that says what UfirstMail Pro adds. Nothing on it is locked or counted down, and it
 * sends nothing anywhere: the one button is an ordinary link to the Pro web page.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$pro_features = array(
	array( __( 'A/B subject line tests', 'ufirstmail' ), __( 'Try two subject lines on half your audience each, and see which one gets opened more, with a clear winner once the numbers are big enough.', 'ufirstmail' ) ),
	array( __( 'Smart follow-ups', 'ufirstmail' ), __( 'Follow up with people who opened, clicked, or clicked a link you choose, by hand or automatically a set time after the first campaign finishes.', 'ufirstmail' ) ),
	array( __( 'Behaviour segments', 'ufirstmail' ), __( 'Build audiences from what people did: who opened or clicked, who has gone quiet, who clicked a particular link.', 'ufirstmail' ) ),
	array( __( 'Custom fields', 'ufirstmail' ), __( 'Keep typed details about each person (text, numbers, dates, choices) and use them on contacts, signup forms, imports, emails and segments.', 'ufirstmail' ) ),
	array( __( 'Full REST API', 'ufirstmail' ), __( 'A server-side API key to read and manage contacts, tags, sequences, campaigns and statistics from your own tools.', 'ufirstmail' ) ),
	array( __( 'Connections', 'ufirstmail' ), __( 'Let events from other plugins, such as WooCommerce orders, abandoned carts and form-plugin submissions, start and stop your sequences, with rules like "only orders over 50".', 'ufirstmail' ) ),
	array( __( 'Insights', 'ufirstmail' ), __( 'See what your emails earn: sales credited to each campaign and sequence email, side-by-side comparisons, best time to send, audience health and exports.', 'ufirstmail' ) ),
	array( __( 'Outgoing webhooks', 'ufirstmail' ), __( 'Signed notifications to other systems when people subscribe, unsubscribe, open, click, or a campaign finishes.', 'ufirstmail' ) ),
	array( __( 'WP-CLI commands', 'ufirstmail' ), __( 'Manage contacts, import and export, and run the sending queue from the command line, for large lists and scripts.', 'ufirstmail' ) ),
);

Ufmail_UI::header(
	__( 'UfirstMail Pro', 'ufirstmail' ),
	__( 'What the separate Pro plugin adds on top of what you already have.', 'ufirstmail' ),
	'<a class="ufmail-btn ufmail-btn--primary" href="' . esc_url( Ufmail_Util::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'See UfirstMail Pro', 'ufirstmail' ) . '</a>'
);
?>
<section class="ufmail-card">
	<header class="ufmail-card__head"><h2><?php esc_html_e( 'You are not missing anything you need to send email', 'ufirstmail' ); ?></h2></header>
	<p style="margin-top:0;"><?php esc_html_e( 'UfirstMail is complete on its own: signup forms with double opt-in, lists and tags, campaigns with scheduling, sequences, open and click tracking, SMTP and Amazon SES, and a subscribe API. There are no subscriber limits, no time limits and no locked screens. Pro is for when you want to go further.', 'ufirstmail' ); ?></p>
</section>

<div class="ufmail-grid ufmail-grid--main">
	<div>
		<section class="ufmail-card ufmail-card--flush">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'What Pro adds', 'ufirstmail' ); ?></h2></header>
			<table class="ufmail-table"><tbody>
				<?php foreach ( $pro_features as $f ) : ?>
					<tr><td style="width:34%;"><strong class="t"><?php echo esc_html( $f[0] ); ?></strong></td><td class="ufmail-muted"><?php echo esc_html( $f[1] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody></table>
		</section>
	</div>
	<aside>
		<section class="ufmail-card">
			<header class="ufmail-card__head"><h2><?php esc_html_e( 'How it works', 'ufirstmail' ); ?></h2></header>
			<ul style="margin:0;padding-left:18px;">
				<li><?php esc_html_e( 'Pro is a separate plugin. It needs UfirstMail (this plugin) and adds to it.', 'ufirstmail' ); ?></li>
				<li><?php esc_html_e( 'Your contacts, campaigns and reports stay exactly where they are.', 'ufirstmail' ); ?></li>
				<li><?php esc_html_e( 'If you ever stop using Pro, UfirstMail keeps working and your data stays.', 'ufirstmail' ); ?></li>
				<li><?php esc_html_e( 'Pro is sold and updated on its own website, not from here. UfirstMail itself never contacts it.', 'ufirstmail' ); ?></li>
			</ul>
			<p style="margin:14px 0 0;"><a class="ufmail-btn ufmail-btn--primary" href="<?php echo esc_url( Ufmail_Util::pro_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See UfirstMail Pro', 'ufirstmail' ); ?></a></p>
		</section>
	</aside>
</div>
<?php Ufmail_UI::footer(); ?>
