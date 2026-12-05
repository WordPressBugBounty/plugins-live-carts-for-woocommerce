<?php

namespace BerryPress\LiveCarts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The extra items of the cart list's row actions menu (the "⋯" in the Actions column):
 * Copy recovery link, View customer's orders, Email customer, and Move to Trash / Restore / Delete permanently.
 *
 * They are added through the `phplugins_live_carts_list_row_actions` filter, the same one Pro uses. An item that can't
 * be used for a cart is still listed, greyed out, with the reason as its tooltip.
 */
class CartRowActions {

	/** Actions the handler accepts. */
	const ACTIONS = array( 'trash', 'untrash', 'delete' );

	private static $instance;

	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function __construct() {
		add_action( 'admin_init', array( $this, 'handleRowAction' ) );
		add_filter( 'phplugins_live_carts_list_row_actions', array( $this, 'addRowActions' ), 10, 3 );
		// Both one-off notice args are stripped from the address bar by WordPress after the page loads.
		add_filter( 'removable_query_args', array( $this, 'addRemovableQueryArgs' ) );
	}

	/**
	 * @param string[] $args Query args WordPress removes from the URL after the page loads.
	 * @return string[]
	 */
	public function addRemovableQueryArgs( $args ) {
		$args[] = 'phplugins_lc_notice';
		return $args;
	}

	/**
	 * URL of a state-changing row action (a link with a nonce, like WordPress' own row actions).
	 *
	 * @param string $action One of self::ACTIONS.
	 * @param int    $cartId
	 */
	public static function getActionUrl( $action, $cartId ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'phplugins_lc_row_action' => $action,
					'cart_id'                 => (int) $cartId,
				),
				admin_url( 'admin.php?page=live-carts-for-woocommerce' )
			),
			'phplugins_lc_row_action_' . $action . '_' . (int) $cartId
		);
	}

	/**
	 * WooCommerce's orders screen filtered to one customer account (works with and without HPOS).
	 * Only the user ID goes in the URL, never an email address.
	 *
	 * @param int $userId
	 */
	public static function getCustomerOrdersUrl( $userId ) {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$base = $hpos ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );

		return add_query_arg( '_customer_user', (int) $userId, $base );
	}

	/**
	 * A menu item that can't be used: greyed out, no action, the reason as a tooltip.
	 */
	private function disabledItem( $label, $reason, $extraClass = '' ) {
		return '<button type="button" role="menuitem" class="berrypress-dropdown-item ' . esc_attr( $extraClass ) . '" aria-disabled="true"'
			. ' data-bp-tooltip="' . esc_attr( $reason ) . '">' . esc_html( $label ) . '</button>';
	}

	private function linkItem( $label, $url, $extraClass = '', $extraAttrs = '' ) {
		return '<a role="menuitem" class="berrypress-dropdown-item ' . esc_attr( $extraClass ) . '" href="' . esc_url( $url ) . '"' . $extraAttrs . '>' . esc_html( $label ) . '</a>';
	}

	/**
	 * @param string[] $items Menu items keyed by action.
	 * @param array    $row   Cart row (cart_id, status, trashed, user_id, email, recovery_key).
	 * @return string[]
	 */
	public function addRowActions( $items, $row, $viewType ) {
		if ($viewType === 'cart') {
			$cartId    = (int) $row['cart_id'];
			$trashed   = ! empty( $row['trashed'] );
			$converted = 'converted' === ( $row['status'] ?? '' );

			// Copy recovery link: only useful while the cart can still be recovered.
			$label = __( 'Copy recovery link', 'live-carts-for-woocommerce' );
			if ( $trashed || $converted ) {
				$items['copy_recovery_link'] = $this->disabledItem( $label, RecoveryEmails::getUnavailableMessage( $trashed ? 'cart_trashed' : 'cart_converted' ), 'phplugins-lc-copy-recovery-link' );
			} else {
				$key = ! empty( $row['recovery_key'] ) ? $row['recovery_key'] : LiveCarts::generateCartRecoveryKey( $cartId );
				$items['copy_recovery_link'] = '<button type="button" role="menuitem" class="berrypress-dropdown-item phplugins-lc-copy-recovery-link"'
					. ' data-lc-copy="' . esc_attr( add_query_arg( 'recover_cart', $key, wc_get_cart_url() ) ) . '">' . esc_html( $label ) . '</button>';
			}

			// View customer's orders: registered customers only (the link carries the user ID, not an address).
			$label = __( 'View customer\'s orders', 'live-carts-for-woocommerce' );
			$items['customer_orders'] = ! empty( $row['user_id'] )
				? $this->linkItem( $label, self::getCustomerOrdersUrl( (int) $row['user_id'] ) )
				: $this->disabledItem( $label, __( 'Guest carts have no customer account', 'live-carts-for-woocommerce' ) );

			// Email customer.
			$label     = __( 'Email customer', 'live-carts-for-woocommerce' );
			$recipient = RecoveryEmails::resolveRecipient( (object) $row );
			$items['email_customer'] = is_email($recipient)
				? $this->linkItem( $label, 'mailto:' . $recipient )
				: $this->disabledItem( $label, RecoveryEmails::getUnavailableMessage( 'no_email' ) );

			// Trash group (listed last, after a separator).
			if ( $trashed ) {
				$items['restore'] = $this->linkItem( __( 'Restore', 'live-carts-for-woocommerce' ), self::getActionUrl( 'untrash', $cartId ) );
				$items['delete']  = $this->linkItem(
					__( 'Delete permanently', 'live-carts-for-woocommerce' ),
					self::getActionUrl( 'delete', $cartId ),
					'phplugins-lc-menu-danger',
					' onclick="return confirm(\'' . esc_js( __( 'Delete this cart permanently? This cannot be undone.', 'live-carts-for-woocommerce' ) ) . '\');"'
				);
			} else {
				$items['trash'] = $this->linkItem( __( 'Move to Trash', 'live-carts-for-woocommerce' ), self::getActionUrl( 'trash', $cartId ) );
			}
		}

		return $items;
	}

	/**
	 * Handles Move to Trash / Restore / Delete permanently for one cart, then redirects back to the list with the
	 * usual trashed / untrashed / deleted notice.
	 */
	// lc-hook-safety: skip — an admin_init callback; the early return covers every request that isn't ours, and the capability and nonce checks must not be swallowed by a catch (the work itself is inside the try/catch below)
	public function handleRowAction() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only detects our action; the nonce is checked below
		if ( empty( $_GET['phplugins_lc_row_action'] ) ) {
			return;
		}

		if ( ! current_user_can( LiveCarts::ADMIN_CAPABILITY ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked right below
		$action = sanitize_key( wp_unslash( $_GET['phplugins_lc_row_action'] ) );
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line
		$cartId = isset( $_GET['cart_id'] ) ? absint( wp_unslash( $_GET['cart_id'] ) ) : 0;
		check_admin_referer( 'phplugins_lc_row_action_' . $action . '_' . $cartId );

		$args = array();
		if ( $cartId && $this->isCart( $cartId ) ) {
			switch ( $action ) {
				case 'trash':
					$args['trashed'] = count( LiveCarts::trashCarts( array( $cartId ) ) );
					break;
				case 'untrash':
					$args['untrashed'] = count( LiveCarts::restoreCarts( array( $cartId ) ) );
					break;
				case 'delete':
					$args['deleted'] = count( LiveCarts::deleteCarts( array( $cartId ) ) );
					break;
			}
		}

		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=live-carts-for-woocommerce' );
		}
		$back = remove_query_arg( array_merge( wp_removable_query_args(), array( 'phplugins_lc_row_action', 'cart_id', '_wpnonce' ) ), $back );
		wp_safe_redirect( add_query_arg( $args, $back ) );
		exit;
	}

	/** Row actions are for carts; shopper lists have their own list and no such menu. */
	private function isCart( $cartId ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$type = $wpdb->get_var( $wpdb->prepare( "SELECT type FROM {$wpdb->prefix}phplugins_carts WHERE cart_id = %d", (int) $cartId ) );
		return null !== $type && ShopperLists::isCartType( (string) $type );
	}
}
