<?php
/**
 * Other plugins by UfirstDEV. A static list written into UfirstMail: nothing is fetched to show it, and
 * plugins are only installed through WordPress's own plugin window, when an administrator clicks Install.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Template: these variables are local to Ufmail_Admin::view(), a method, so no WordPress global is touched.

$can_install  = current_user_can( 'install_plugins' );
$can_activate = current_user_can( 'activate_plugins' );

Ufmail_UI::header( __( 'More from UfirstDEV', 'ufirstmail' ), __( 'Other plugins made by the team behind UfirstMail.', 'ufirstmail' ) );
?>
<div class="ufmail-grid ufmail-grid--3 ufmail-family">
	<?php
	foreach ( Ufmail_Family::products() as $key => $p ) :
		list( $state, $file ) = Ufmail_Family::status( $p );
		?>
		<section class="ufmail-card ufmail-family__item">
			<header class="ufmail-family__head">
				<span class="ufmail-family__mark ufmail-family__mark--<?php echo esc_attr( $key ); ?>" aria-hidden="true"><?php echo esc_html( substr( $p['name'], 0, 1 ) ); ?></span>
				<div>
					<h2><?php echo esc_html( $p['name'] ); ?></h2>
					<p class="ufmail-muted"><?php echo esc_html( $p['tagline'] ); ?></p>
				</div>
			</header>
			<p><?php echo esc_html( $p['text'] ); ?></p>
			<?php if ( '' !== $p['works'] ) : ?>
				<p class="ufmail-family__works"><?php echo esc_html( $p['works'] ); ?></p>
			<?php endif; ?>
			<p class="ufmail-family__meta">
				<?php
				if ( 'active' === $state ) {
					echo wp_kses( Ufmail_UI::pill( __( 'Active', 'ufirstmail' ), 'ok' ), Ufmail_UI::allowed_html() );
				} elseif ( 'installed' === $state ) {
					echo wp_kses( Ufmail_UI::pill( __( 'Installed, not active', 'ufirstmail' ), 'warn' ), Ufmail_UI::allowed_html() );
				}
				echo wp_kses( Ufmail_UI::pill( '' !== $p['slug'] ? __( 'Free on WordPress.org', 'ufirstmail' ) : __( 'Sold on its own website', 'ufirstmail' ), 'muted' ), Ufmail_UI::allowed_html() );
				?>
			</p>
			<div class="ufmail-family__actions">
				<?php if ( 'active' === $state && '' !== $p['page'] ) : ?>
					<a class="ufmail-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $p['page'] ) ); ?>">
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Open %s', 'ufirstmail' ), $p['name'] ) );
						?>
					</a>
				<?php elseif ( 'installed' === $state && $can_activate ) : ?>
					<a class="ufmail-btn ufmail-btn--primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file ) ); ?>"><?php esc_html_e( 'Activate', 'ufirstmail' ); ?></a>
				<?php elseif ( 'missing' === $state && '' !== $p['slug'] && $can_install ) : ?>
					<a class="ufmail-btn ufmail-btn--primary thickbox open-plugin-details-modal" href="<?php echo esc_url( Ufmail_Family::details_url( $p['slug'] ) ); ?>" aria-label="<?php /* translators: %s: plugin name. */ echo esc_attr( sprintf( __( 'More information about %s', 'ufirstmail' ), $p['name'] ) ); ?>" data-title="<?php echo esc_attr( $p['name'] ); ?>"><?php esc_html_e( 'Details and install', 'ufirstmail' ); ?></a>
				<?php endif; ?>
				<?php if ( 'missing' === $state && ( '' === $p['slug'] || ! $can_install ) ) : ?>
					<a class="ufmail-btn" href="<?php echo esc_url( $p['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( '' !== $p['slug'] ? __( 'View on WordPress.org', 'ufirstmail' ) : __( 'Visit website', 'ufirstmail' ) ); ?></a>
				<?php endif; ?>
			</div>
		</section>
	<?php endforeach; ?>
</div>

<section class="ufmail-card">
	<p class="ufmail-muted" style="margin:0;"><?php esc_html_e( 'This list is part of UfirstMail. Nothing is loaded from the internet to show it and nothing is counted or tracked. A plugin is only installed when you click Install in the WordPress plugin window, and UfirstMail works the same whether or not you use any of them.', 'ufirstmail' ); ?></p>
</section>
<?php
Ufmail_UI::footer();
