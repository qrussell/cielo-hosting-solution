<?php
/**
 * PayPal Standard cannot bill several subscriptions in one order without
 * Reference Transactions. In strict mode a hosting plan is always bought on
 * its own: adding one empties the cart, other products cannot join it,
 * quantity is fixed at 1 and the customer goes straight to checkout.
 *
 * @package Cielo_Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

final class Cielo_HS_PayPal_Cart {

	/** SkyHS product types that are billed as a plan. */
	const PLAN_TYPES = array( 'skyhshoso_hosting', 'skyhshoso_wp_site' );

	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add' ), 10, 2 );
		add_filter( 'woocommerce_is_sold_individually', array( __CLASS__, 'sold_individually' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_redirect', array( __CLASS__, 'redirect_to_checkout' ), 10, 2 );
	}

	private static function enabled() {
		return (bool) Cielo_HS_Settings::get( 'paypal_strict' );
	}

	/**
	 * A SkyHS hosting or WP site product, or any SkyHS/WooCommerce subscription.
	 *
	 * @param WC_Product|int $product Product or ID.
	 */
	public static function is_plan( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( (int) $product ) : $product;
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		$ids = array_filter( array( $product->get_id(), $product->get_parent_id() ) );
		foreach ( $ids as $id ) {
			if ( in_array( get_post_meta( $id, '_skyhshoso_product_type', true ), self::PLAN_TYPES, true ) ) {
				return true;
			}
			if ( 'yes' === get_post_meta( $id, '_skyhshoso_is_subscription', true ) ) {
				return true;
			}
		}
		return $product->is_type( array( 'subscription', 'variable-subscription', 'subscription_variation' ) );
	}

	public static function validate_add( $passed, $product_id ) {
		if ( ! $passed || ! self::enabled() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $passed;
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce's own add-to-cart request.
		$variation_id = isset( $_REQUEST['variation_id'] ) ? absint( $_REQUEST['variation_id'] ) : 0;
		if ( self::is_plan( $variation_id ? $variation_id : $product_id ) ) {
			WC()->cart->empty_cart();
			return $passed;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['data'] ) && self::is_plan( $item['data'] ) ) {
				wc_add_notice( __( 'Your cart has a hosting plan, which is checked out on its own. Please complete that order first.', 'cielo-hosting-solution' ), 'error' );
				return false;
			}
		}
		return $passed;
	}

	public static function sold_individually( $individually, $product ) {
		return ( self::enabled() && self::is_plan( $product ) ) ? true : $individually;
	}

	public static function redirect_to_checkout( $url, $product = null ) {
		if ( ! self::enabled() ) {
			return $url;
		}
		if ( ! $product instanceof WC_Product ) {
			// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce's own add-to-cart request.
			$id      = isset( $_REQUEST['add-to-cart'] ) ? absint( $_REQUEST['add-to-cart'] ) : 0;
			$product = $id ? wc_get_product( $id ) : null;
		}
		return ( $product && self::is_plan( $product ) ) ? wc_get_checkout_url() : $url;
	}
}
