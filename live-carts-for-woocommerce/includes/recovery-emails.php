<?php

namespace BerryPress\LiveCarts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BerryPress\LiveCarts\LiveCarts;

/**
 * Class RecoveryEmails
 * 
 * Handles cart recovery email functionality for abandoned carts.
 */
class RecoveryEmails {

	const POST_TYPE = 'lc_recovery_email';
	const META_TIME_VALUE = '_lc_recovery_time_value';
	const META_TIME_UNIT = '_lc_recovery_time_unit';
	const OPTION_COOLDOWN_HOURS = 'phplugins_carts_recovery_cooldown_hours';
	const DEFAULT_COOLDOWN_HOURS = 24;

	private static $instance;

	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - registers hooks for recovery email features.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'registerPostType' ) );
		add_action( 'admin_init', array( $this, 'handleManualSend' ) );
		// Lets WordPress strip the result notice from the address bar after load (like trashed/untrashed/deleted), so it
		// doesn't reappear in the filter and pagination links.
		add_filter( 'removable_query_args', array( $this, 'addRemovableQueryArgs' ) );
		add_action( 'phplugins_live_carts_admin_cart_details', array( $this, 'renderCartModal' ) );
	}

	/**
	 * Registers the recovery email custom post type.
	 * This is used for data storage but UI is handled in the Live Carts admin page.
	 */
	public function registerPostType() {
		$args = array(
			'labels'                => array( 'name' => __( 'Recovery Emails', 'live-carts-for-woocommerce' ) ),
			'public'                => false,
			'publicly_queryable'    => false,
			'show_ui'               => false, // Hide from admin menu
			'show_in_menu'          => false,
			'show_in_nav_menus'     => false,
			'show_in_admin_bar'     => false,
			'query_var'             => false,
			'rewrite'               => false,
			'capability_type'       => 'post',
			'capabilities'          => array(
				'edit_post'          => LiveCarts::ADMIN_CAPABILITY,
				'read_post'          => LiveCarts::ADMIN_CAPABILITY,
				'delete_post'        => LiveCarts::ADMIN_CAPABILITY,
				'edit_posts'         => LiveCarts::ADMIN_CAPABILITY,
				'edit_others_posts'  => LiveCarts::ADMIN_CAPABILITY,
				'delete_posts'       => LiveCarts::ADMIN_CAPABILITY,
				'publish_posts'      => LiveCarts::ADMIN_CAPABILITY,
				'read_private_posts' => LiveCarts::ADMIN_CAPABILITY,
			),
			'has_archive'           => false,
			'hierarchical'          => false,
			'supports'              => array( 'title', 'editor' ),
		);

		register_post_type( self::POST_TYPE, $args );
	}

	/**
	 * Gets formatted time interval string.
	 *
	 * @param int $post_id Post ID.
	 * @return string Formatted time interval.
	 */
	public static function getTimeIntervalString( $post_id ) {
		$time_value = get_post_meta( $post_id, self::META_TIME_VALUE, true );
		$time_unit = get_post_meta( $post_id, self::META_TIME_UNIT, true );
		
		if ( $time_value && $time_unit ) {
			$unit_labels = array(
				'minutes' => _n( 'minute', 'minutes', $time_value, 'live-carts-for-woocommerce' ),
				'hours'   => _n( 'hour', 'hours', $time_value, 'live-carts-for-woocommerce' ),
				'days'    => _n( 'day', 'days', $time_value, 'live-carts-for-woocommerce' ),
			);
			
			return $time_value . ' ' . $unit_labels[ $time_unit ];
		}
		
		return '—';
	}

	/**
	 * Checks for carts that need recovery emails and sends them.
	 */
	public function checkAndSendRecoveryEmails() {
		global $wpdb;

		// Get all published recovery emails
		$recovery_emails = self::getPublishedEmails();

		if ( empty( $recovery_emails ) ) {
			return;
		}

		foreach ( $recovery_emails as $email_post ) {
			$time_value = get_post_meta( $email_post->ID, self::META_TIME_VALUE, true );
			$time_unit = get_post_meta( $email_post->ID, self::META_TIME_UNIT, true );

			if ( empty( $time_value ) || empty( $time_unit ) ) {
				continue;
			}

			// Calculate the threshold timestamp
			$seconds = $this->convertToSeconds( $time_value, $time_unit );
			$threshold_time = wp_date( 'Y-m-d H:i:s', time() - $seconds, new \DateTimeZone( 'UTC' ) );

			// Don't send to carts whose send time (last seen + this email's delay) was before the email was created
			// (see sendRecoveryEmail()). Also filtering them out here keeps them from using up this run's sends.
			$oldest_last_seen = max(
				time() - ( $seconds + WEEK_IN_SECONDS ), // Don't send to very old carts
				strtotime( $email_post->post_date_gmt . ' UTC' ) - $seconds
			);

			// Find carts that match this threshold and haven't received this email yet, 50 at a time.
			// Carts that were skipped without being recorded as sent stay in the results,
			// so they're stepped over with $offset (they must not use up the 50 sends, or hide later carts).
			$attempted          = 0;
			$triggeredCartIds = [0];
			
			while ( $attempted < 50 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the NOT IN list is only %d placeholders, filled by prepare()
				$carts = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT c.cart_id, c.user_id, c.email, c.recovery_key, c.last_seen
						FROM {$wpdb->prefix}phplugins_carts c
						LEFT JOIN {$wpdb->prefix}phplugins_recovery_emails_sent s
							ON c.cart_id = s.cart_id AND s.email_id = %d
						WHERE c.status != 'converted'
							AND trashed = 0
							AND archived = 0
							AND c.type = %s
							AND c.last_seen <= %s
							AND c.last_seen >= %s
							AND s.sent_id IS NULL"
							// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- just inserting a dynamic number of placeholders
							.' AND c.cart_id NOT IN ('.substr(str_repeat('%d,', count($triggeredCartIds)), 0, -1).")
						ORDER BY c.cart_id
						LIMIT 50",
						$email_post->ID,
						ShopperLists::TYPE_CART,
						$threshold_time,
						wp_date( 'Y-m-d H:i:s', $oldest_last_seen, new \DateTimeZone( 'UTC' ) ),
						...$triggeredCartIds
					)
				);
				if ( empty( $carts ) ) {
					break;
				}

				$stayed = 0;
				foreach ( $carts as $cart ) {
					if ( $attempted >= 50 ) {
						break;
					}
					++$attempted;
					try {
						// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
						set_time_limit(120);
						$triggeredCartIds[] = $cart->cart_id;
						$result = $this->sendRecoveryEmail( $email_post, $cart );
						if ( is_wp_error( $result ) && 'recently_contacted' === $result->get_error_code()) {
							--$attempted; // don't count this attempt
						}
					} catch (\Throwable $ex) {
						$stayed++;
					}
				}
			}
		}
	}

	/**
	 * Hours within which an address that was sent a recovery email, or placed an order, is not sent the same
	 * recovery email again (see hasRecentContact()). 0 turns the check off.
	 *
	 * @return int
	 */
	public static function getContactCooldownHours() {
		$hours = get_option( self::OPTION_COOLDOWN_HOURS, self::DEFAULT_COOLDOWN_HOURS );
		return is_numeric( $hours ) ? max( 0, (int) $hours ) : self::DEFAULT_COOLDOWN_HOURS;
	}

	/**
	 * Whether an address was sent this same recovery email, or has an order with that billing email, within the
	 * cool-down period (the "Do not send ... within X hours" setting).
	 *
	 * Sends before the recipient was recorded are matched by their cart's email.
	 *
	 * @param string $email   Recipient address.
	 * @param int    $emailId Recovery email post ID.
	 * @return bool
	 */
	public static function hasRecentContact( $email, $emailId ) {
		global $wpdb;

		$hours = self::getContactCooldownHours();
		$email = strtolower( trim( (string) $email ) );
		if ( $hours < 1 || '' === $email ) {
			return false;
		}

		$since = time() - $hours * HOUR_IN_SECONDS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sent = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT s.sent_id
				FROM {$wpdb->prefix}phplugins_recovery_emails_sent s
				WHERE s.email_id = %d
					AND s.sent_at >= %s
					AND s.recipient = %s
				LIMIT 1",
				(int) $emailId,
				gmdate( 'Y-m-d H:i:s', $since ),
				$email
			)
		);
		if ( $sent ) {
			return true;
		}

		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'billing_email' => $email,
					'status'        => LiveCarts::instance()->getConversionOrderStatusConfiguration()['statuses'] ?? array(),
					'date_created'  => '>=' . $since,
					'limit'         => 1,
					'return'        => 'ids',
				)
			);
			if ( ! empty( $orders ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sends a recovery email for a specific cart.
	 *
	 * @param \WP_Post $email_post Recovery email post object.
	 * @param object   $cart       Cart data.
	 * @param bool     $manual     True when an admin triggered the send (see sendManually()). Automatic sends are
	 *                             always recorded (even if wp_mail failed) to avoid retry loops and honour the
	 *                             `phplugins_live_carts_should_send_recovery_email` rules; manual sends are only recorded
	 *                             when the email actually went out and ignore those rules (the admin has decided).
	 * @param string   $testRecipient When set, a test copy: sent to this address (the admin's own) with "[Test]" in
	 *                             the subject, rendered with this cart's data, and not recorded for the cart.
	 * @return true|\WP_Error
	 */
	private function sendRecoveryEmail( $email_post, $cart, $manual = false, $testRecipient = '' ) {
		global $wpdb;
		
		if (!class_exists('WC_Emails')) {
			return new \WP_Error( 'no_woocommerce' );
		}

		$email = '' !== $testRecipient ? $testRecipient : self::resolveRecipient( $cart );
		if ( empty( $email ) ) {
			return new \WP_Error( 'no_email' );
		}

		// Get user data
		$user_data = array_merge( $this->getUserData( $cart->user_id ), [ 'email' => $email ] );
		
		// Get cart contents
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$contents_id = $wpdb->get_var( 
			$wpdb->prepare( 
				"SELECT contents_id FROM {$wpdb->prefix}phplugins_cart_contents WHERE cart_id = %d ORDER BY contents_id DESC LIMIT 1", 
				$cart->cart_id 
			) 
		);
		
		$cart_contents = LiveCarts::getCartContentsArray( $contents_id );
		
		// Skip if cart is empty
		if ( empty( $cart_contents ) ) {
			return new \WP_Error( 'empty_cart' );
		}
		
		// Allow hooks to skip this email (automatic sending only: an admin who sends manually has decided)
		if ( ! $manual && ! apply_filters( 'phplugins_live_carts_should_send_recovery_email', true, $cart, $email_post ) ) {
			return new \WP_Error( 'skipped' );
		}

		$to = $user_data['email'];
		$to = apply_filters( 'phplugins_live_carts_recovery_email_to', $to, $cart, $email_post );
		if ( !is_string( $to ) ) {
			return new \WP_Error( 'invalid_email' );
		}
		
		// Don't email an address that was just sent this email, or just placed an order (automatic sending only)
		if ( ! $manual && self::hasRecentContact( $to, $email_post->ID ) ) {
			return new \WP_Error( 'recently_contacted' );
		}

		// Get recovery URL
		if ( empty( $cart->recovery_key ) ) {
			$cart->recovery_key = LiveCarts::generateCartRecoveryKey($cart->cart_id);
		}
		
		$recovery_url = add_query_arg( 'recover_cart', $cart->recovery_key, wc_get_cart_url() );
		
		// Prepare shortcode replacements
		$replacements = array(
			'[first_name]'    => $user_data['first_name'],
			'[cart_contents]' => $this->formatCartContents( $cart_contents ),
			'[cart_url]'      => $recovery_url,
		);
		
		// Allow filtering of replacements
		$replacements = apply_filters( 'phplugins_live_carts_recovery_email_shortcode_replacements', $replacements, $cart, $email_post );
		
		// Process subject and body
		$subject = str_replace( array_keys( $replacements ), array_values( $replacements ), $email_post->post_title );
		$body = str_replace( array_keys( $replacements ), array_values( $replacements ), wpautop( $email_post->post_content ) );
		
		// Send email
		$senderName  = get_option( 'phplugins_carts_recovery_sender_name', '' ) ?: \WC_Emails::instance()->get_from_name();
		$senderEmail = get_option( 'phplugins_carts_recovery_sender_email', '' ) ?: \WC_Emails::instance()->get_from_address();
		// Header injection is not possible here: sanitize_text_field() strips \n/\r on save,
		// sanitize_email() enforces RFC-valid chars, and PHPMailer validates headers internally.
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $senderName . ' <' . $senderEmail . '>',
		);
		
		// Allow filtering of email parameters
		$subject = apply_filters( 'phplugins_live_carts_recovery_email_subject', $subject, $cart, $email_post );
		$body    = apply_filters( 'phplugins_live_carts_recovery_email_body', $body, $cart, $email_post );
		$headers = apply_filters( 'phplugins_live_carts_recovery_email_headers', $headers, $cart, $email_post );

		// Wrap in WooCommerce email template.
		$body = WC()->mailer()->wrap_message( $subject, $body );

		// Inline CSS from email-styles.php — wrap_message() does not do this on its own.
		// WC_Email::send() calls style_inline() before applying the woocommerce_mail_content filter;
		// since we bypass WC_Email::send(), we borrow any initialised WC_Email instance.
		// Style settings come from store options, not from the specific email type, so any instance works.
		$wc_emails = WC()->mailer()->get_emails();
		$wc_email  = ! empty( $wc_emails ) ? reset( $wc_emails ) : null;
		if ( $wc_email instanceof \WC_Email && method_exists( $wc_email, 'style_inline' ) ) {
			$body = $wc_email->style_inline( $body );
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter, applied like WooCommerce emails do
		$body = apply_filters( 'woocommerce_mail_content', $body );

		if ( '' !== $testRecipient ) {
			/* translators: prefix of the subject line of a test copy of a recovery email */
			$subject = __( '[Test]', 'live-carts-for-woocommerce' ) . ' ' . $subject;
		}

		$sent = wp_mail( $to, $subject, $body, $headers );

		// A test copy leaves no trace on the cart: nothing recorded, no "sent" action.
		if ( '' !== $testRecipient ) {
			return $sent ? true : new \WP_Error( 'send_failed' );
		}
		
		if ( ! $manual || $sent ) {
			// Record that we sent this email (even if failed, to avoid retry loops)
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$wpdb->prefix . 'phplugins_recovery_emails_sent',
				array(
					'cart_id'     => $cart->cart_id,
					'email_id'    => $email_post->ID,
					'sent_at'     => current_time( 'mysql', true ),
					'user_id'     => $manual ? get_current_user_id() : null,
					'recipient'       => strtolower( $to )
				),
				array( '%d', '%d', '%s', '%d', '%s' )
			);
		}

		if ( $sent ) {
			do_action( 'phplugins_live_carts_recovery_email_sent', $cart->cart_id, $email_post->ID );
			return true;
		}

		return new \WP_Error( 'send_failed' );
	}

	/**
	 * Every recovery email sent for a cart, oldest first, as entries for the cart history (see
	 * LiveCarts::getCartContentsHistory()): [ sent_at (GMT), [ [ 'recovery-email', title, email_id, manual, sent_by ] ] ].
	 *
	 * Sends that exist only in the de-duplication table (recorded before the log, or if its table is missing) are
	 * included as automatic ones, so nothing disappears from the history.
	 *
	 * @param int $cartId
	 * @return array[]
	 */
	public static function getHistoryEntries( $cartId ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$logged = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.email_id, s.sent_at, s.user_id, s.recipient, p.post_title
				FROM {$wpdb->prefix}phplugins_recovery_emails_sent s
				LEFT JOIN {$wpdb->posts} p ON p.ID = s.email_id AND p.post_type = %s
				WHERE s.cart_id = %d
				ORDER BY s.sent_at ASC",
				self::POST_TYPE,
				(int) $cartId
			)
		);

		$rows   = array();
		$inLog  = array();
		foreach ( (array) $logged as $row ) {
			$inLog[ (int) $row->email_id ] = true;
			$rows[] = $row;
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return strcmp( (string) $a->sent_at, (string) $b->sent_at );
			}
		);

		$entries = array();
		foreach ( $rows as $row ) {
			$sentBy = '';
			if ( ! empty( $row->user_id ) ) {
				$user   = get_userdata( (int) $row->user_id );
				$sentBy = $user ? (string) $user->display_name : '';
			}
			$entries[] = array(
				$row->sent_at,
				array(
					array(
						'recovery-email',
						isset( $row->post_title ) ? (string) $row->post_title : '',
						(int) $row->email_id,
						! empty( $row->user_id ),
						$sentBy,
						$row->recipient
					),
				),
			);
		}
		return $entries;
	}

	/**
	 * Address a recovery email goes to: the tracked cart email first, then the account email of a logged-in user.
	 *
	 * @param object $cart Cart row (needs `email` and/or `user_id`).
	 * @return string Empty string when there is no address.
	 */
	public static function resolveRecipient( $cart ) {
		$email = isset( $cart->email ) ? (string) $cart->email : '';
		if ( '' === $email && ! empty( $cart->user_id ) ) {
			$user  = get_userdata( (int) $cart->user_id );
			$email = $user ? sanitize_email(get_user_meta($user->ID, 'billing_email', true) ?: ((string) $user->user_email)) : '';
		}
		return $email;
	}

	/**
	 * Published recovery emails, in sending order.
	 *
	 * @return \WP_Post[]
	 */
	public static function getPublishedEmails() {
		return get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
		) );
	}

	/**
	 * When recovery emails were last sent for the given carts (two queries: the first send and the log's latest).
	 *
	 * @param int[] $cartIds
	 * @return array<int,array<int,string>> [ cart_id => [ email_id => sent_at (GMT mysql datetime) ] ]
	 */
	public static function getSentMap( array $cartIds ) {
		global $wpdb;

		$cartIds = array_values( array_unique( array_filter( array_map( 'absint', $cartIds ) ) ) );
		if ( ! $cartIds ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $cartIds ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built from a count
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT cart_id, email_id, MAX(sent_at) AS last_sent_at FROM {$wpdb->prefix}phplugins_recovery_emails_sent WHERE cart_id IN ($placeholders) GROUP BY cart_id, email_id ORDER BY last_sent_at ASC", $cartIds ) );

		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row->cart_id ][ (int) $row->email_id ] = $row->last_sent_at;
		}
		
		return $map;
	}

	/**
	 * How many times each recovery email was sent to the given carts, automatic and manual sends alike ("Send again"
	 * adds one; a test copy to the admin is not logged, so it does not count).
	 *
	 * @param int[] $cartIds
	 * @return array<int,array<int,int>> [ cart_id => [ email_id => number of sends ] ]
	 */
	public static function getSentCounts( array $cartIds ) {
		global $wpdb;

		$cartIds = array_values( array_unique( array_filter( array_map( 'absint', $cartIds ) ) ) );
		if ( ! $cartIds ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $cartIds ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built from a count
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT cart_id, email_id, COUNT(*) AS sends FROM {$wpdb->prefix}phplugins_recovery_emails_sent WHERE cart_id IN ($placeholders) GROUP BY cart_id, email_id", $cartIds ) );

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row->cart_id ][ (int) $row->email_id ] = (int) $row->sends;
		}

		return $counts;
	}

	/**
	 * Why a recovery email can't be sent for this cart at all (before choosing which email).
	 *
	 * @param object $cart Cart row (needs `status`, `trashed`, `email`, `user_id`).
	 * @return string Error code, or '' when the cart is eligible.
	 */
	public static function getSendBlockReason( $cart ) {
		if ( ! empty( $cart->trashed ) ) {
			return 'cart_trashed';
		}
		if ( ! empty( $cart->archived ) ) {
			return 'cart_archived';
		}
		if ( 'converted' === ( $cart->status ?? '' ) ) {
			return 'cart_converted';
		}
		if ( '' === self::resolveRecipient( $cart ) ) {
			return 'no_email';
		}
		return '';
	}

	/**
	 * Short reason (for a tooltip) why "Send recovery email" is unavailable.
	 *
	 * @param string $code cart_converted, cart_trashed, no_email or no_recovery_emails.
	 */
	public static function getUnavailableMessage( $code ) {
		$messages = array(
			'cart_converted'     => __( 'This cart was already converted to an order', 'live-carts-for-woocommerce' ),
			'cart_trashed'       => __( 'This cart is in the Trash', 'live-carts-for-woocommerce' ),
			'no_email'           => __( 'This cart has no email address', 'live-carts-for-woocommerce' ),
			'no_recovery_emails' => __( 'There are no published recovery emails', 'live-carts-for-woocommerce' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Not available for this cart', 'live-carts-for-woocommerce' );
	}

	/**
	 * Sends one recovery email for one cart on behalf of an admin.
	 *
	 * An email that was already sent for the cart is refused unless $force is set. The
	 * `phplugins_live_carts_should_send_recovery_email` rules (e.g. Pro's "coupon already used" check) only apply
	 * to automatic sending: an admin sending manually has decided, so they are not consulted here.
	 *
	 * @param int  $cartId
	 * @param int  $emailId Recovery email post ID.
	 * @param bool $force   Send again although this email was already sent for the cart.
	 * @return true|\WP_Error Error codes: invalid_cart, cart_trashed, cart_converted, invalid_email, already_sent,
	 *                        no_email, empty_cart, send_failed, no_woocommerce.
	 */
	public function sendManually( $cartId, $emailId, $force = false ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cart = $wpdb->get_row( $wpdb->prepare( "SELECT cart_id, user_id, email, recovery_key, last_seen, status, trashed, archived, type FROM {$wpdb->prefix}phplugins_carts WHERE cart_id = %d", (int) $cartId ) );
		if ( ! $cart || ! ShopperLists::isCartType( $cart->type ?? '' ) ) {
			return new \WP_Error( 'invalid_cart' );
		}

		$reason = self::getSendBlockReason( $cart );
		if ( $reason && 'no_email' !== $reason ) {
			return new \WP_Error( $reason );
		}
		
		try {
			$email_post = $this->getEmailPost( $emailId );
		} catch (\Exception $ex) {
			return new \WP_Error( 'invalid_email' );
		}


		$sent = self::getSentMap( array( (int) $cartId ) );
		if ( ! $force && isset( $sent[ (int) $cartId ][ (int) $email_post->ID ] ) ) {
			return new \WP_Error( 'already_sent' );
		}

		return $this->sendRecoveryEmail( $email_post, $cart, true );
	}
	
	public function getEmailPost( $emailId ) {
		$email_post = get_post( (int) $emailId );
		if ( ! $email_post || self::POST_TYPE !== $email_post->post_type || 'publish' !== $email_post->post_status ) {
			throw new \Exception();
		}
		return $email_post;
	}

	/**
	 * Sends a test copy of one recovery email, rendered with one cart's data, to the current admin's own address.
	 * Not recorded for the cart and not subject to the "already sent" check.
	 *
	 * @param int $cartId
	 * @param int $emailId Recovery email post ID.
	 * @return true|\WP_Error Error codes: invalid_cart, invalid_email, no_admin_email, empty_cart, send_failed, no_woocommerce.
	 */
	public function sendTestCopy( $cartId, $emailId ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cart = $wpdb->get_row( $wpdb->prepare( "SELECT cart_id, user_id, email, recovery_key, last_seen, status, trashed, type FROM {$wpdb->prefix}phplugins_carts WHERE cart_id = %d", (int) $cartId ) );
		if ( ! $cart || ! ShopperLists::isCartType( $cart->type ?? '' ) ) {
			return new \WP_Error( 'invalid_cart' );
		}

		try {
			$email_post = $this->getEmailPost( $emailId );
		} catch (\Exception $ex) {
			return new \WP_Error( 'invalid_email' );
		}

		$to = (string) wp_get_current_user()->user_email;
		if ( '' === $to ) {
			return new \WP_Error( 'no_admin_email' );
		}

		return $this->sendRecoveryEmail( $email_post, $cart, true, $to );
	}

	/**
	 * "A test copy was sent to <your address>."
	 */
	private static function getTestSentMessage() {
		$address = (string) wp_get_current_user()->user_email;
		if ( '' === $address ) {
			return __( 'A test copy was sent to your own email address.', 'live-carts-for-woocommerce' );
		}
		/* translators: %s: the email address of the admin who sent the test copy */
		return sprintf( __( 'A test copy was sent to %s.', 'live-carts-for-woocommerce' ), $address );
	}

	/**
	 * Admin-facing text for the result of a manual send (an error code from sendManually(), or 'sent').
	 */
	public static function getResultMessage( $code ) {
		$messages = array(
			'sent'           => __( 'Recovery email sent.', 'live-carts-for-woocommerce' ),
			// Shown to the admin who sent it, so their own address is worked out here (never put in the redirect URL).
			'test_sent'      => self::getTestSentMessage(),
			'no_admin_email' => __( 'The test copy was not sent: your user account has no email address.', 'live-carts-for-woocommerce' ),
			'already_sent'   => __( 'This recovery email was already sent for this cart. Tick "Send again" to send it anyway.', 'live-carts-for-woocommerce' ),
			'no_email'       => __( 'The recovery email was not sent: this cart has no email address.', 'live-carts-for-woocommerce' ),
			'empty_cart'     => __( 'The recovery email was not sent: the cart is empty.', 'live-carts-for-woocommerce' ),
			'cart_converted' => __( 'The recovery email was not sent: this cart has already been converted to an order.', 'live-carts-for-woocommerce' ),
			'cart_trashed'   => __( 'The recovery email was not sent: this cart is in the Trash.', 'live-carts-for-woocommerce' ),
			'cart_archived'   => __( 'The recovery email was not sent: this cart is archived.', 'live-carts-for-woocommerce' ),
			'invalid_cart'   => __( 'The recovery email was not sent: the cart was not found.', 'live-carts-for-woocommerce' ),
			'invalid_email'  => __( 'The recovery email was not sent: please choose a published recovery email.', 'live-carts-for-woocommerce' ),
			'send_failed'    => __( 'WordPress could not send the email. Please check your site\'s email settings.', 'live-carts-for-woocommerce' ),
			'no_woocommerce' => __( 'The recovery email was not sent: WooCommerce emails are not available.', 'live-carts-for-woocommerce' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'The recovery email could not be sent.', 'live-carts-for-woocommerce' );
	}

	/**
	 * @param string[] $args Query args WordPress removes from the URL after the page loads.
	 * @return string[]
	 */
	public function addRemovableQueryArgs( $args ) {
		$args[] = 'phplugins_lc_recovery';
		return $args;
	}

	/**
	 * Handles the send modal's form, then redirects back with the result.
	 */
	// lc-hook-safety: skip — admin only function
	public function handleManualSend() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only detects our action; the nonce is checked below
		if ( empty( $_POST['phplugins_lc_send_recovery'] ) ) {
			return;
		}

		if ( ! current_user_can( LiveCarts::ADMIN_CAPABILITY ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is checked on the next line
		$cartId = isset( $_POST['cart_id'] ) ? absint( wp_unslash( $_POST['cart_id'] ) ) : 0;
		check_admin_referer( 'phplugins_lc_send_recovery_' . $cartId ); // reads _wpnonce from $_REQUEST, which includes $_POST

		$emailId = isset( $_POST['phplugins_lc_recovery_email_id'] ) ? (int) $_POST['phplugins_lc_recovery_email_id'] : 0;
		$force   = ! empty( $_POST['phplugins_lc_recovery_force'] );

		if ( ! empty( $_POST['phplugins_lc_recovery_test'] ) ) {
			$result = $this->sendTestCopy( $cartId, $emailId );
			$code   = is_wp_error( $result ) ? $result->get_error_code() : 'test_sent';
		} else {
			$result = $this->sendManually( $cartId, $emailId, $force );
			$code   = is_wp_error( $result ) ? $result->get_error_code() : 'sent';
		}

		// The modal sends the page it was opened on (cart details or list, with its filters) as phplugins_lc_back.
		$back = '';
		if ( ! empty( $_POST['phplugins_lc_back'] ) ) {
			$back = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['phplugins_lc_back'] ) ), '' );
		}
		if ( ! $back ) {
			$back = wp_get_referer();
		}
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=live-carts-for-woocommerce' );
		}
		$back = remove_query_arg( array_merge( wp_removable_query_args(), array( 'phplugins_lc_send_recovery', 'phplugins_lc_recovery_email_id', 'phplugins_lc_recovery_force', 'phplugins_lc_back', '_wpnonce' ) ), $back );
		wp_safe_redirect( add_query_arg( 'phplugins_lc_recovery', $code, $back ) );
		exit;
	}

	/**
	 * Escaped data-* attributes that make an element open the "Send recovery email" modal for $cart:
	 * the cart, its nonce, the recipient and which emails were already sent (email ID => formatted time).
	 *
	 * @param object                    $cart Cart row (cart_id, email, user_id).
	 * @param array<int,string>|null    $sent [ email_id => sent_at (GMT) ] for this cart; looked up when null.
	 * @return string Attribute string, starting with a space.
	 */
	public static function getModalTriggerAttributes( $cart, $sent = null ) {
		if ( null === $sent ) {
			$map  = self::getSentMap( array( (int) $cart->cart_id ) );
			$sent = isset( $map[ (int) $cart->cart_id ] ) ? $map[ (int) $cart->cart_id ] : array();
		}

		$formatted = array();
		foreach ( $sent as $emailId => $sentAt ) {
			$formatted[ (int) $emailId ] = LiveCarts::instance()->formatGmtDatetime( $sentAt );
		}

		return ' data-lc-open-modal="phplugins-lc-recovery-modal"'
			. ' data-cart-id="' . (int) $cart->cart_id . '"'
			. ' data-nonce="' . esc_attr( wp_create_nonce( 'phplugins_lc_send_recovery_' . (int) $cart->cart_id ) ) . '"'
			. ' data-recipient="' . esc_attr( self::resolveRecipient( $cart ) ) . '"'
			. ' data-sent="' . esc_attr( wp_json_encode( (object) $formatted ) ) . '"';
	}

	/**
	 * Envelope icon button for the cart details header (next to "Move to Trash") that opens the send modal.
	 * Nothing is output when no email can be sent for this cart.
	 *
	 * @param object $cart Cart row.
	 */
	public function renderHeaderButton( $cart ) {
		if ( ! $cart || ! ShopperLists::isCartType( $cart->type ?? '' ) || self::getSendBlockReason( $cart ) || ! self::getPublishedEmails() ) {
			return;
		}
		$label = __( 'Send recovery email', 'live-carts-for-woocommerce' );
		?>
		<button type="button" class="berrypress-btn berrypress-btn-icon phplugins-lc-send-recovery"
				title="<?php echo esc_attr( $label ); ?>"
				aria-label="<?php echo esc_attr( $label ); ?>"
				aria-haspopup="dialog"<?php echo self::getModalTriggerAttributes( $cart ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes are escaped in getModalTriggerAttributes() ?>>
			<i class="berrypress-icon-email" aria-hidden="true"></i>
		</button>
		<?php
	}

	/**
	 * Hook callback for the cart details page: prints the send modal for carts (not shopper lists).
	 *
	 * @param int $cartId
	 */
	public function renderCartModal( $cartId ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$type = $wpdb->get_var( $wpdb->prepare( "SELECT type FROM {$wpdb->prefix}phplugins_carts WHERE cart_id = %d", (int) $cartId ) );
		if ( null === $type || ! ShopperLists::isCartType( (string) $type ) ) {
			return;
		}
		$this->renderModal();
	}

	/**
	 * The "Send recovery email" modal. One per page: the cart, nonce, recipient and "already sent" labels are filled
	 * in by admin.js from the data-* attributes of whichever button opened it (see getModalTriggerAttributes()),
	 * so the same markup serves the cart details page and the cart list.
	 */
	public function renderModal() {
		if ( ! current_user_can( LiveCarts::ADMIN_CAPABILITY ) ) {
			return;
		}
		$emails = self::getPublishedEmails();
		if ( ! $emails ) {
			return;
		}

		?>
		<div id="phplugins-lc-recovery-modal" class="berrypress-modal phplugins-lc-recovery-modal" role="dialog" aria-modal="true" aria-labelledby="phplugins-lc-recovery-modal-title">
			<h3 id="phplugins-lc-recovery-modal-title"><?php esc_html_e( 'Send recovery email', 'live-carts-for-woocommerce' ); ?></h3>

			<button type="button" class="berrypress-modal-close berrypress-modal-close-top berrypress-btn-reset" aria-label="<?php esc_attr_e( 'Close Dialog', 'live-carts-for-woocommerce' ); ?>">
				<i class="berrypress-icon-close" aria-hidden="true"></i>
			</button>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=live-carts-for-woocommerce' ) ); ?>">
				<input type="hidden" name="phplugins_lc_send_recovery" value="1">
				<input type="hidden" name="cart_id" value="">
				<input type="hidden" name="_wpnonce" value="">
				<input type="hidden" name="phplugins_lc_back" value="<?php echo esc_url( remove_query_arg( wp_removable_query_args() ) ); ?>">

				<p class="description phplugins-lc-recovery-recipient">
					<?php esc_html_e( 'Recipient:', 'live-carts-for-woocommerce' ); ?>
					<strong class="phplugins-lc-recipient"></strong>
				</p>

				<div class="berrypress-field berrypress-field-label-fixed berrypress-align-items-center berrypress-mb-3">
					<label for="phplugins_lc_recovery_email_id"><?php esc_html_e( 'Email', 'live-carts-for-woocommerce' ); ?></label>
					<select name="phplugins_lc_recovery_email_id" id="phplugins_lc_recovery_email_id">
						<?php foreach ( $emails as $email ) { ?>
							<option value="<?php echo (int) $email->ID; ?>" data-title="<?php echo esc_attr( $email->post_title ); ?>"><?php echo esc_html( $email->post_title ); ?></option>
						<?php } ?>
					</select>
				</div>

				<?php // Only offered when the selected email was already sent (admin.js shows it). ?>
				<div class="berrypress-field berrypress-mb-3 berrypress-hidden phplugins-lc-force-row">
					<input type="checkbox" name="phplugins_lc_recovery_force" id="phplugins_lc_recovery_force" value="1">
					<label for="phplugins_lc_recovery_force"><?php esc_html_e( 'Send again even though this email was already sent', 'live-carts-for-woocommerce' ); ?></label>
				</div>

				<p class="phplugins-lc-recovery-test">
					<button type="submit" name="phplugins_lc_recovery_test" value="1" class="phplugins-lc-link-button" title="<?php esc_attr_e( 'Sends this email to your own address, with this cart\'s data. Nothing is recorded for the cart.', 'live-carts-for-woocommerce' ); ?>"><?php esc_html_e( 'Send a test copy to me', 'live-carts-for-woocommerce' ); ?></button>
				</p>

				<div class="berrypress-modal-buttons">
					<button type="submit" class="berrypress-btn berrypress-btn-primary"><?php esc_html_e( 'Send now', 'live-carts-for-woocommerce' ); ?></button>
					<button type="button" class="berrypress-btn berrypress-btn-secondary berrypress-modal-close"><?php esc_html_e( 'Cancel', 'live-carts-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Gets user data for email personalization.
	 *
	 * @param int $user_id User ID.
	 * @return array|false User data or false if no email available.
	 */
	private function getUserData( $user_id ) {
		$data = array(
			'first_name' => '',
		);

		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$data['first_name'] = get_user_meta( $user_id, 'first_name', true );
				
				if ( empty( $data['first_name'] ) ) {
					$data['first_name'] = $user->display_name;
				}
				
				// Try billing first name as fallback
				if ( empty( $data['first_name'] ) ) {
					$data['first_name'] = get_user_meta( $user_id, 'billing_first_name', true );
				}
			}
		}

		// Fallback to generic greeting if no first name
		if ( empty( $data['first_name'] ) ) {
			$data['first_name'] = __( 'Customer', 'live-carts-for-woocommerce' );
		}

		return $data;
	}

	/**
	 * Formats cart contents as HTML list.
	 *
	 * @param array $cart_contents Cart contents array.
	 * @return string Formatted HTML.
	 */
	private function formatCartContents( $cart_contents ) {
		if ( empty( $cart_contents ) ) {
			return '';
		}

		$output = '<ul style="list-style-type: none; padding: 0; margin: 20px 0;">';
		
		foreach ( $cart_contents as $item ) {
			$product = wc_get_product( $item['variation_id'] ?: $item['product_id'] );
			
			if ( ! $product ) {
				continue;
			}

			$product_name = $product->get_name();
			$quantity = $item['quantity'];
			$price = isset( $item['line_total'] ) ? wc_price( $item['line_total'] ) : wc_price( $product->get_price() * $quantity );
			
			// Get product image
			$image_id = $product->get_image_id();
			$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );

			$item_html = sprintf(
				'<li style="list-style-type: none; margin-bottom: 15px; padding: 10px; background: #f7f7f7; border-radius: 4px;">
					<table style="width: 100%%; border-collapse: collapse;">
						<tr>
							<td style="width: 60px; vertical-align: top;">
								<img src="%s" alt="%s" style="width: 60px; height: auto; border-radius: 4px;">
							</td>
							<td style="padding-left: 12px; vertical-align: top;">
								<strong style="font-size: 14px;">%s</strong><br>
								<span style="color: #999; font-size: 13px;">%s × %d</span>
							</td>
							<td style="text-align: right; vertical-align: top;">
								<strong style="color: #333;">%s</strong>
							</td>
						</tr>
					</table>
				</li>',
				esc_url( $image_url ),
				esc_attr( $product_name ),
				esc_html( $product_name ),
				esc_html__( 'Quantity:', 'live-carts-for-woocommerce' ),
				(int) $quantity,
				$price // Already escaped by wc_price
			);
			
			// Allow filtering of individual item HTML
			$item_html = apply_filters( 'phplugins_live_carts_recovery_email_item_html', $item_html, $item, $product );
			
			$output .= $item_html;
		}
		
		$output .= '</ul>';
		
		// Allow filtering of entire cart contents HTML
		return apply_filters( 'phplugins_live_carts_recovery_email_cart_contents_html', $output, $cart_contents );
	}

	/**
	 * Converts time value and unit to seconds.
	 *
	 * @param int    $value Time value.
	 * @param string $unit  Time unit (minutes, hours, days).
	 * @return int Seconds.
	 */
	private function convertToSeconds( $value, $unit ) {
		switch ( $unit ) {
			case 'minutes':
				return $value * 60;
			case 'hours':
				return $value * 3600;
			case 'days':
				return $value * 86400;
			default:
				return $value * 3600; // Default to hours
		}
	}
}
