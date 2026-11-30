<?php
/**
 * Merge tags, link tracking and the final per-person email.
 *
 * "Compile" runs once per campaign: it applies the layout, makes sure there is
 * an unsubscribe link, and swaps every link for a tracking placeholder.
 * "Personalize" runs per recipient: it fills in their tracking token and merge
 * tags. Merge tags look like {{first_name}} or {{first_name|there}} (the part
 * after | is used when the value is empty).
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Merge {

	/** Tags shown in the editor's "insert" menu: tag => description. */
	public static function help() {
		return (array) apply_filters( 'ufmail_merge_help', array(
			'{{first_name|there}}'  => __( 'First name (with a fallback)', 'ufirstmail' ),
			'{{last_name}}'         => __( 'Last name', 'ufirstmail' ),
			'{{full_name}}'         => __( 'Full name', 'ufirstmail' ),
			'{{email}}'             => __( 'Email address', 'ufirstmail' ),
			'{{unsubscribe_url}}'   => __( 'Unsubscribe link', 'ufirstmail' ),
			'{{preferences_url}}'   => __( 'Email preferences link', 'ufirstmail' ),
			'{{view_in_browser_url}}' => __( 'View in browser link', 'ufirstmail' ),
			'{{site_name}}'         => __( 'Site name', 'ufirstmail' ),
			'{{current_year}}'      => __( 'Current year', 'ufirstmail' ),
		) );
	}

	/** Values for a contact (and the optional campaign/recipient). */
	public static function vars( $contact, $campaign = null, $recipient = null ) {
		$s      = Ufmail_Settings::all();
		$secret = $contact ? $contact->secret : '';
		$token  = $recipient ? $recipient->token : '';
		$args   = array( 'c' => $secret );
		if ( $token ) {
			$args['r'] = $token;
		}
		$vars = array(
			'first_name'    => $contact ? $contact->first_name : '',
			'last_name'     => $contact ? $contact->last_name : '',
			'full_name'     => $contact ? Ufmail_Contacts::full_name( $contact ) : '',
			'email'         => $contact ? $contact->email : '',
			'unsubscribe_url'     => Ufmail_Util::url( 'u', $args ),
			'preferences_url'     => Ufmail_Util::url( 'p', $args ),
			'view_in_browser_url' => $token ? Ufmail_Util::url( 'v', array( 'r' => $token ) ) : home_url( '/' ),
			'site_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'      => home_url( '/' ),
			'current_year'  => gmdate( 'Y' ),
			'company'       => $s['company_name'],
		);
		// The subject can itself contain merge tags, so fill those in before it is used as {{subject}}.
		if ( $campaign ) {
			$raw             = (string) apply_filters( 'ufmail_email_subject', $campaign->subject, $campaign, $contact, $recipient );
			$vars['subject'] = self::replace( $raw, $vars, false );
		} else {
			$vars['subject'] = '';
		}
		if ( $contact ) {
			foreach ( Ufmail_Contacts::meta( $contact ) as $k => $v ) {
				if ( '_' !== substr( (string) $k, 0, 1 ) && is_scalar( $v ) ) {
					$vars[ 'meta.' . $k ] = (string) $v;
				}
			}
		}
		// Facts about the event that started this person's run of a sequence ({{order_total}}, {{recovery_url}}...). Tags UfirstMail
		// already has are never replaced by them, so an event cannot plant a different unsubscribe link or sender.
		$context = array();
		if ( $recipient ) {
			if ( isset( $recipient->context ) && is_array( $recipient->context ) ) {
				$context = $recipient->context; // Set directly for test sends.
			} elseif ( ! empty( $recipient->run_id ) ) {
				$context = Ufmail_Automations::run_context( (int) $recipient->run_id );
			}
		}
		foreach ( $context as $k => $v ) {
			$k = strtolower( preg_replace( '/[^a-z0-9_.]/i', '', (string) $k ) );
			if ( '' !== $k && ! array_key_exists( $k, $vars ) && is_scalar( $v ) ) {
				$vars[ $k ] = (string) $v;
			}
		}
		/**
		 * Other plugins can add their own short tags (for example {{referral_link}}).
		 *
		 * @param array       $vars      Tag name => value.
		 * @param object|null $contact   The person.
		 * @param object|null $recipient The recipient row (token, variant, run_id), when there is one.
		 */
		return (array) apply_filters( 'ufmail_merge_vars', $vars, $contact, $recipient );
	}

	/**
	 * Replace {{tags}}. In HTML, URL values are made safe for an href and everything
	 * else is escaped. In plain text (the subject) values are used as they are.
	 */
	public static function replace( $text, array $vars, $html = true ) {
		return preg_replace_callback(
			'/\{\{\s*([a-z0-9_.]+)\s*(?:\|([^}]*))?\}\}/i',
			function ( $m ) use ( $vars, $html ) {
				$key = strtolower( $m[1] );
				if ( ! array_key_exists( $key, $vars ) ) {
					if ( ! isset( $m[2] ) ) {
						return $m[0]; // Not one of ours (for example {{content}} in a custom layout): leave it.
					}
					// A tag with its own fallback ({{order_total|your order}}) that this email has no value for: use the fallback,
					// so a sequence written for an event never sends raw braces to someone added another way.
					$vars[ $key ] = '';
				}
				$value = (string) $vars[ $key ];
				if ( '' === trim( $value ) && isset( $m[2] ) ) {
					$value = trim( $m[2] );
				}
				if ( ! $html ) {
					return $value;
				}
				return '_url' === substr( $key, -4 ) ? esc_url( $value ) : esc_html( $value );
			},
			(string) $text
		);
	}

	/* --------------------------------------------------------------- compile */

	/** Find or create the tracked-link row for a URL. */
	private static function link_id( $campaign_id, $url ) {
		global $wpdb;
		$hash = md5( $url );
		$t    = Ufmail_Install::table( 'links' );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE campaign_id = %d AND hash = %s', $t, $campaign_id, $hash ) );
		if ( $id ) {
			return $id;
		}
		$wpdb->insert( $t, array( 'campaign_id' => (int) $campaign_id, 'hash' => $hash, 'url' => $url ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Build the stored, recipient-independent HTML for a campaign and save it.
	 *
	 * @param object $campaign Campaign row.
	 * @return string
	 */
	public static function compile( $campaign ) {
		global $wpdb;
		$html = Ufmail_Templates::render( $campaign->template, self::autop_if_plain( (string) $campaign->content ), (string) $campaign->preheader );

		// Every email needs a working unsubscribe link.
		if ( false === strpos( $html, '{{unsubscribe_url}}' ) ) {
			$footer = '<div style="padding:18px 12px;text-align:center;font:12px/1.6 Arial,sans-serif;color:#94a3b8;"><a href="{{unsubscribe_url}}" style="color:#64748b;">' . esc_html__( 'Unsubscribe', 'ufirstmail' ) . '</a></div>';
			$html   = false !== stripos( $html, '</body>' ) ? preg_replace( '#</body>#i', $footer . '</body>', $html, 1 ) : $html . $footer;
		}

		if ( $campaign->track_clicks ) {
			$cid  = (int) $campaign->id;
			$html = preg_replace_callback(
				'/(<a\b[^>]*?\shref=)(["\'])(.*?)\2/is',
				function ( $m ) use ( $cid ) {
					$url = html_entity_decode( trim( $m[3] ), ENT_QUOTES, 'UTF-8' );
					if ( ! preg_match( '#^https?://#i', $url ) || false !== strpos( $url, '{{' ) ) {
						return $m[0]; // Merge-tag links (unsubscribe etc.), mailto:, tel:, anchors: leave alone.
					}
					return $m[1] . $m[2] . '%%Ufmail_C:' . self::link_id( $cid, $url ) . '%%' . $m[2];
				},
				$html
			);
		}
		if ( $campaign->track_opens ) {
			$pixel = '<img src="%%Ufmail_PIXEL%%" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;">';
			$html  = false !== stripos( $html, '</body>' ) ? preg_replace( '#</body>#i', $pixel . '</body>', $html, 1 ) : $html . $pixel;
		}
		$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'compiled' => $html ), array( 'id' => (int) $campaign->id ) );
		return $html;
	}

	/**
	 * Layout plus unsubscribe footer for an unsaved draft (the editor preview). Nothing
	 * is written to the database and links are left as they are.
	 */
	public static function compile_preview( $campaign ) {
		$html = Ufmail_Templates::render( $campaign->template, self::autop_if_plain( (string) $campaign->content ), (string) $campaign->preheader );
		if ( false === strpos( $html, '{{unsubscribe_url}}' ) ) {
			$footer = '<div style="padding:18px 12px;text-align:center;font:12px/1.6 Arial,sans-serif;color:#94a3b8;"><a href="{{unsubscribe_url}}" style="color:#64748b;">' . esc_html__( 'Unsubscribe', 'ufirstmail' ) . '</a></div>';
			$html   = false !== stripos( $html, '</body>' ) ? preg_replace( '#</body>#i', $footer . '</body>', $html, 1 ) : $html . $footer;
		}
		return $html;
	}

	/** Content typed without any HTML tags still gets paragraphs. */
	private static function autop_if_plain( $content ) {
		return wp_strip_all_tags( $content ) === $content ? wpautop( $content ) : $content;
	}

	/* ------------------------------------------------------------ personalize */

	/**
	 * The email for one person.
	 *
	 * @param string $compiled  From compile().
	 * @param object $campaign  Campaign row.
	 * @param object $contact   Contact row.
	 * @param object $recipient Recipient row.
	 * @return string
	 */
	public static function personalize( $compiled, $campaign, $contact, $recipient ) {
		$token = $recipient->token;
		$html  = preg_replace_callback(
			'/%%Ufmail_C:(\d+)%%/',
			function ( $m ) use ( $token ) {
				return esc_url( Ufmail_Util::url( 'c', array( 'r' => $token, 'l' => (int) $m[1] ) ) );
			},
			$compiled
		);
		$html = str_replace( '%%Ufmail_PIXEL%%', esc_url( Ufmail_Util::url( 'o', array( 'r' => $token ) ) ), $html );
		return self::replace( $html, self::vars( $contact, $campaign, $recipient ), true );
	}

	/** The subject line for one person (merge tags filled). */
	public static function subject( $campaign, $contact, $recipient ) {
		/**
		 * The subject line before merge tags are filled in. An add-on can return a different one per recipient
		 * (for example the other version in an A/B test, using $recipient->variant).
		 *
		 * @param string      $subject   The campaign's subject.
		 * @param object      $campaign  The campaign.
		 * @param object|null $contact   The person.
		 * @param object|null $recipient The recipient row (token, variant).
		 */
		$subject = (string) apply_filters( 'ufmail_email_subject', $campaign->subject, $campaign, $contact, $recipient );
		return self::replace( $subject, self::vars( $contact, $campaign, $recipient ), false );
	}
}
