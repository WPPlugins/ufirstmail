<?php
/**
 * WordPress privacy tools (Tools > Export / Erase Personal Data): export what we
 * hold about an email address, and erase it on request.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Privacy {

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/** Suggested wording for the site's privacy policy page (Settings > Privacy). */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . __( 'Email subscribers', 'ufirstmail' ) . '</h2>';
		$text .= '<p class="privacy-policy-tutorial">' . __( 'UfirstMail stores the details people give when they subscribe, so you can email them. This text is a starting point: edit it to match how you use the plugin.', 'ufirstmail' ) . '</p>';
		$text .= '<p>' . __( 'When you subscribe to our emails we store your email address, your name if you give it, the lists you joined, the date, the IP address you signed up from and a record of your consent. If you confirm your subscription we also record when you did.', 'ufirstmail' ) . '</p>';
		$text .= '<p>' . __( 'When we send you an email we may record whether you opened it (using a small image) and which links you clicked, so we can understand what is useful. You can unsubscribe at any time using the link in every email.', 'ufirstmail' ) . '</p>';
		$text .= '<p>' . __( 'Our emails are delivered by the email service we have chosen (for example our own mail server or Amazon SES), which receives your email address and the content of the message in order to deliver it.', 'ufirstmail' ) . '</p>';
		wp_add_privacy_policy_content( 'UfirstMail', wp_kses_post( $text ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['ufirstmail'] = array( 'exporter_friendly_name' => 'UfirstMail', 'callback' => array( __CLASS__, 'export' ) );
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['ufirstmail'] = array( 'eraser_friendly_name' => 'UfirstMail', 'callback' => array( __CLASS__, 'erase' ) );
		return $erasers;
	}

	public static function export( $email ) {
		global $wpdb;
		$contact = Ufmail_Contacts::get_by_email( $email );
		if ( ! $contact ) {
			return array( 'data' => array(), 'done' => true );
		}
		$lists = Ufmail_Lists::names( array_keys( Ufmail_Contacts::memberships( $contact->id ) ) );
		$tags  = Ufmail_Lists::tag_names( Ufmail_Contacts::tag_ids( $contact->id ) );
		$consent = array();
		foreach ( (array) ( Ufmail_Contacts::meta( $contact )['_consent'] ?? array() ) as $c ) {
			$consent[] = ( $c['at'] ?? '' ) . ' ' . ( $c['type'] ?? '' ) . ( ! empty( $c['ip'] ) ? ' ' . /* translators: %s: IP address. */ sprintf( __( 'from %s', 'ufirstmail' ), $c['ip'] ) : '' );
		}
		$received = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE contact_id = %d AND status = 'sent'", Ufmail_Install::table( 'recipients' ), $contact->id ) );
		$items    = array(
			array( 'name' => __( 'Email', 'ufirstmail' ), 'value' => $contact->email ),
			array( 'name' => __( 'First name', 'ufirstmail' ), 'value' => $contact->first_name ),
			array( 'name' => __( 'Last name', 'ufirstmail' ), 'value' => $contact->last_name ),
			array( 'name' => __( 'Status', 'ufirstmail' ), 'value' => $contact->status ),
			array( 'name' => __( 'Signed up via', 'ufirstmail' ), 'value' => $contact->source ),
			array( 'name' => __( 'Sign-up IP address', 'ufirstmail' ), 'value' => $contact->ip ),
			array( 'name' => __( 'Joined', 'ufirstmail' ), 'value' => $contact->created_at . ' UTC' ),
			array( 'name' => __( 'Lists', 'ufirstmail' ), 'value' => implode( ', ', $lists ) ),
			array( 'name' => __( 'Tags', 'ufirstmail' ), 'value' => implode( ', ', $tags ) ),
			array( 'name' => __( 'Emails received', 'ufirstmail' ), 'value' => $received ),
			array( 'name' => __( 'Emails opened', 'ufirstmail' ), 'value' => (int) $contact->opens ),
			array( 'name' => __( 'Links clicked', 'ufirstmail' ), 'value' => (int) $contact->clicks ),
			array( 'name' => __( 'Consent record', 'ufirstmail' ), 'value' => implode( "\n", $consent ) ),
		);
		return array( 'data' => array( array( 'group_id' => 'ufirstmail', 'group_label' => __( 'Email marketing', 'ufirstmail' ), 'item_id' => 'ufmail-contact-' . $contact->id, 'data' => $items ) ), 'done' => true );
	}

	public static function erase( $email ) {
		$contact = Ufmail_Contacts::get_by_email( $email );
		if ( ! $contact ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}
		Ufmail_Contacts::delete( array( $contact->id ) );
		return array( 'items_removed' => true, 'items_retained' => false, 'messages' => array( __( 'Removed from email marketing lists. Anonymous campaign statistics are kept.', 'ufirstmail' ) ), 'done' => true );
	}
}
