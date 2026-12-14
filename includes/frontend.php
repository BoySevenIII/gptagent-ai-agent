<?php
/**
 * Front end: adds the gptagent chat widget script to site pages.
 *
 * The script is enqueued with wp_enqueue_script (async, in the footer). Its
 * data-* attributes follow web-widget/README.md, section "Embed". Without a
 * site key nothing is enqueued.
 *
 * @package GptagentAiAgent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues widget.js when a site key is set.
 */
function gptagent_ai_agent_enqueue_widget() {
	$settings = gptagent_ai_agent_get_settings();
	if ( '' === $settings['site_key'] ) {
		return;
	}
	wp_enqueue_script(
		'gptagent-ai-agent-widget',
		GPTAGENT_AI_AGENT_WIDGET_URL,
		array(),
		GPTAGENT_AI_AGENT_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);

	// Shop data (vc-wp-plugin-cart-settings): no personal data, safe to cache.
	// No Store API nonce and no cart contents here: cached HTML would keep
	// them stale. The widget reads both from GET /wp-json/wc/store/v1/cart.
	$shop = gptagent_ai_agent_shop_settings();
	if ( array() !== $shop ) {
		wp_add_inline_script(
			'gptagent-ai-agent-widget',
			'window.gptagentSettings = Object.assign( window.gptagentSettings || {}, ' . wp_json_encode( $shop, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ' );',
			'before'
		);
	}

	$host_settings = array();
	$identity      = gptagent_ai_agent_identity_settings();
	if ( null !== $identity ) {
		// Page with a personal signature: ask page cache plugins (WP Super
		// Cache, W3 Total Cache, WP Rocket, LiteSpeed) not to store it. They
		// already skip pages of logged-in users; this is a second guard.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		$host_settings = $identity;
	}
	if ( $settings['share_page'] ) {
		$host_settings['page'] = gptagent_ai_agent_page_context();
	}
	if ( array() !== $host_settings ) {
		wp_add_inline_script(
			'gptagent-ai-agent-widget',
			'window.gptagentSettings = Object.assign( window.gptagentSettings || {}, ' . wp_json_encode( $host_settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ' );',
			'before'
		);
	}
}

/**
 * WooCommerce data for the widget cart executor, or an empty array.
 *
 * Empty without WooCommerce. With it: platform, cart and checkout URLs, and
 * the page context (contract: chat-adapter/page_context.py) on product, cart
 * and checkout pages. cart_items is not set: the page HTML may be cached.
 *
 * @return array<string,mixed>
 */
function gptagent_ai_agent_shop_settings() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return array();
	}
	$shop = array( 'platform' => 'woocommerce' );
	if ( function_exists( 'wc_get_cart_url' ) ) {
		$shop['cartUrl'] = (string) wc_get_cart_url();
	}
	if ( function_exists( 'wc_get_checkout_url' ) ) {
		$shop['checkoutUrl'] = (string) wc_get_checkout_url();
	}
	$page = gptagent_ai_agent_shop_page();
	if ( null !== $page ) {
		$shop['page'] = $page;
	}
	return $shop;
}

/**
 * Page context of a WooCommerce page: kind and, on a product page, product.
 *
 * @return array{kind:string,product?:array{name?:string,sku?:string}}|null
 */
function gptagent_ai_agent_shop_page() {
	if ( function_exists( 'is_product' ) && is_product() ) {
		$page    = array( 'kind' => 'product' );
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
		if ( $product instanceof WC_Product ) {
			$info = array();
			$name = wp_strip_all_tags( (string) $product->get_name() );
			if ( '' !== $name ) {
				$info['name'] = mb_substr( $name, 0, 200 );
			}
			$sku = (string) $product->get_sku();
			if ( '' !== $sku ) {
				$info['sku'] = mb_substr( $sku, 0, 100 );
			}
			if ( array() !== $info ) {
				$page['product'] = $info;
			}
		}
		return $page;
	}
	if ( function_exists( 'is_cart' ) && is_cart() ) {
		return array( 'kind' => 'cart' );
	}
	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return array( 'kind' => 'checkout' );
	}
	return null;
}

/**
 * Page type for the page context (contract be-chat-page-context, PAGE_KINDS):
 * page, post, product, category, cart, checkout or other.
 *
 * @return string
 */
function gptagent_ai_agent_page_kind() {
	// WooCommerce first: its cart and checkout are WordPress pages too.
	if ( function_exists( 'is_product' ) && is_product() ) {
		return 'product';
	}
	if ( function_exists( 'is_cart' ) && is_cart() ) {
		return 'cart';
	}
	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return 'checkout';
	}
	if ( ( function_exists( 'is_shop' ) && is_shop() ) || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ) {
		return 'category';
	}
	if ( is_singular( 'post' ) ) {
		return 'post';
	}
	if ( is_page() ) {
		return 'page';
	}
	if ( is_category() || is_tag() || is_tax() ) {
		return 'category';
	}
	return 'other';
}

/**
 * One line of plain text cut to a length in characters. gptagent drops a
 * longer value whole, so the plugin cuts it here.
 *
 * @param string $text  Text.
 * @param int    $limit Maximum number of characters.
 * @return string
 */
function gptagent_ai_agent_page_text( $text, $limit ) {
	$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $text, 0, $limit, 'UTF-8' );
	}
	return substr( $text, 0, $limit );
}

/**
 * Page context for window.gptagentSettings.page (web-widget/README.md,
 * "Host settings"). No url and no title: the widget measures them itself.
 *
 * Product name and SKU come only on a WooCommerce product page. cart_items
 * (number of lines in the cart) comes only when the cart is not empty: page
 * cache plugins skip pages for visitors with a WooCommerce cart cookie, so a
 * cached page never carries another visitor's cart.
 *
 * @return array{kind:string,product?:array{sku?:string,name?:string},cart_items?:int}
 */
function gptagent_ai_agent_page_context() {
	$page = array( 'kind' => gptagent_ai_agent_page_kind() );

	if ( 'product' === $page['kind'] && function_exists( 'wc_get_product' ) ) {
		$product = wc_get_product( get_queried_object_id() );
		if ( $product ) {
			$info = array();
			$sku  = gptagent_ai_agent_page_text( $product->get_sku(), 100 );
			if ( '' !== $sku ) {
				$info['sku'] = $sku;
			}
			$name = gptagent_ai_agent_page_text( $product->get_name(), 200 );
			if ( '' !== $name ) {
				$info['name'] = $name;
			}
			if ( array() !== $info ) {
				$page['product'] = $info;
			}
		}
	}

	if ( function_exists( 'WC' ) && isset( WC()->cart ) && is_object( WC()->cart ) ) {
		$lines = count( WC()->cart->get_cart() );
		if ( $lines > 0 ) {
			$page['cart_items'] = min( $lines, 9999 );
		}
	}

	return $page;
}

/**
 * Identity of the current visitor for the widget, or null.
 *
 * Null when the "logged-in user" switch is off, for a guest, when the secret
 * is not set, or when the user has no id.
 *
 * @return array{user_id:string,user_hash:string,email?:string}|null
 */
function gptagent_ai_agent_identity_settings() {
	if ( ! gptagent_ai_agent_get_settings()['verify_visitors'] ) {
		return null;
	}
	if ( ! is_user_logged_in() ) {
		return null;
	}
	$secret = gptagent_ai_agent_get_identity_secret();
	if ( '' === $secret ) {
		return null;
	}
	$user_id = (string) get_current_user_id();
	if ( '0' === $user_id ) {
		return null;
	}
	$identity = array(
		'user_id'   => $user_id,
		'user_hash' => hash_hmac( 'sha256', $user_id, $secret ),
	);
	$user     = wp_get_current_user();
	if ( $user instanceof WP_User && '' !== (string) $user->user_email ) {
		$identity['email'] = (string) $user->user_email;
	}
	return $identity;
}

/**
 * Sends no-cache headers for pages that will carry the visitor identity, so a
 * CDN or proxy does not keep one user's signature for others.
 */
function gptagent_ai_agent_identity_nocache() {
	if ( '' === gptagent_ai_agent_get_settings()['site_key'] ) {
		return;
	}
	if ( null !== gptagent_ai_agent_identity_settings() ) {
		nocache_headers();
	}
}

/**
 * Adds the data-* attributes to the widget <script> tag.
 *
 * @param string $tag    Script tag HTML.
 * @param string $handle Script handle.
 * @return string
 */
function gptagent_ai_agent_script_tag( $tag, $handle ) {
	if ( 'gptagent-ai-agent-widget' !== $handle ) {
		return $tag;
	}
	$settings = gptagent_ai_agent_get_settings();
	if ( '' === $settings['site_key'] ) {
		return $tag;
	}

	$attrs = ' data-site-key="' . esc_attr( $settings['site_key'] ) . '"';
	if ( '' !== $settings['position'] ) {
		$attrs .= ' data-position="' . esc_attr( $settings['position'] ) . '"';
	}
	if ( '' !== $settings['lang'] ) {
		$attrs .= ' data-lang="' . esc_attr( $settings['lang'] ) . '"';
	}

	// Insert right after "<script" of this handle's tag only.
	return preg_replace( '/<script(?=[^>]*\bid=([\'"])gptagent-ai-agent-widget-js\1)/', '<script' . $attrs, $tag, 1 );
}
