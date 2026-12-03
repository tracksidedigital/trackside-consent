<?php
/**
 * Plugin Name:       Trackside Consent
 * Description:       Lightweight cookie consent banner with Google Consent Mode v2. No settings screen; configure with the tsc_config filter.
 * Version:           1.3.1
 * Update URI:        https://github.com/tracksidedigital/trackside-consent
 * Author:            Trackside Digital Ltd
 * Author URI:        https://tracksidedigital.uk
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Text Domain:       trackside-consent
 */

defined( 'ABSPATH' ) || exit;

define( 'TSC_VERSION', '1.3.1' );
define( 'TSC_URL', plugin_dir_url( __FILE__ ) );

/**
 * Updates from GitHub releases (tracksidedigital/trackside-consent).
 * WordPress shows "Update available" when a newer release is published.
 * For a private repo, add to wp-config.php:  define( 'TSC_GITHUB_TOKEN', 'read-only token' );
 */
require_once __DIR__ . '/vendor/plugin-update-checker/load-v6p0.php';
$tsc_updates = \YahnisElsts\PluginUpdateChecker\v6p0\PucFactory::buildUpdateChecker(
	'https://github.com/tracksidedigital/trackside-consent/',
	__FILE__,
	'trackside-consent'
);
$tsc_updates->getVcsApi()->enableReleaseAssets( '/trackside-consent\.zip$/i' );
if ( defined( 'TSC_GITHUB_TOKEN' ) && TSC_GITHUB_TOKEN ) {
	$tsc_updates->setAuthentication( TSC_GITHUB_TOKEN );
}

/**
 * Settings. Override any key per site in a code snippet:
 *
 * add_filter( 'tsc_config', function ( $c ) {
 *     $c['marketing']      = true;                       // also ask for advertising cookies
 *     $c['accept_classes'] = 'btn--accent';              // match the site's ACSS button
 *     $c['reject_classes'] = 'btn--accent btn--outline';
 *     return $c;
 * } );
 */
function tsc_config() {
	static $config = null;
	if ( null !== $config ) {
		return $config;
	}

	$defaults = array(
		'cookie_name'    => 'tsc_consent',
		'cookie_days'    => 180,
		'policy_url'     => home_url( '/policies/privacy-policy/' ),
		'marketing'      => false,
		'analytics_default' => false, // true: analytics (GA, order attribution) run until the visitor clicks Reject. Marketing still waits for Accept.
		'mailchimp'      => true, // hold back Mailchimp for WooCommerce cookies and tracking until Accept (only acts if that plugin is active)
		'order_attribution' => true, // hold back WooCommerce order attribution (sbjs_* cookies) until Accept
		'message'        => '',
		'policy_label'   => __( 'Privacy policy', 'trackside-consent' ),
		'accept_label'   => __( 'Accept', 'trackside-consent' ),
		'reject_label'   => __( 'Reject', 'trackside-consent' ),
		'accept_classes' => 'btn--primary btn--s',
		'reject_classes' => 'btn--primary btn--outline btn--s',
	);
	$filtered = apply_filters( 'tsc_config', array() );
	$config   = wp_parse_args( is_array( $filtered ) ? $filtered : array(), $defaults );

	// Sanitise everything once, here, so every output below works from clean values.
	$config['cookie_name']    = preg_replace( '/[^a-z0-9_]/i', '', (string) $config['cookie_name'] );
	$config['cookie_name']    = '' !== $config['cookie_name'] ? $config['cookie_name'] : 'tsc_consent';
	$config['cookie_days']    = min( 395, max( 1, absint( $config['cookie_days'] ) ) ); // ICO guidance: no more than 13 months.
	$config['marketing']      = (bool) $config['marketing'];
	$config['analytics_default'] = (bool) $config['analytics_default'];
	$config['mailchimp']      = (bool) $config['mailchimp'];
	$config['order_attribution'] = (bool) $config['order_attribution'];
	$config['message']        = sanitize_text_field( (string) $config['message'] );
	$config['policy_url']     = esc_url_raw( (string) $config['policy_url'] );
	$config['policy_label']   = sanitize_text_field( (string) $config['policy_label'] );
	$config['accept_label']   = sanitize_text_field( (string) $config['accept_label'] );
	$config['reject_label']   = sanitize_text_field( (string) $config['reject_label'] );
	$config['accept_classes'] = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $config['accept_classes'], -1, PREG_SPLIT_NO_EMPTY ) ) );
	$config['reject_classes'] = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $config['reject_classes'], -1, PREG_SPLIT_NO_EMPTY ) ) );

	if ( '' === $config['message'] && $config['analytics_default'] ) {
		$config['message'] = __( 'We use analytics cookies to see which pages are useful. Click Reject to switch them off. Marketing cookies stay off unless you accept.', 'trackside-consent' );
	}
	if ( '' === $config['message'] ) {
		$config['message'] = $config['marketing']
			? __( 'We use analytics and advertising cookies to see which pages are useful and to measure our ads. They stay off unless you accept.', 'trackside-consent' )
			: __( 'We use analytics cookies to see which pages are useful. They stay off unless you accept.', 'trackside-consent' );
	}
	return $config;
}

/** True when GTM4WP is already writing consent defaults, so we don't write them twice. */
function tsc_gtm4wp_handles_defaults() {
	$opts = get_option( 'gtm4wp-options' );
	return is_array( $opts ) && ! empty( $opts['integrate-consent-mode'] );
}

/**
 * Consent defaults. Runs first in <head> so it is always ahead of GTM.
 * Reads the saved choice, so returning visitors start in the right state with no flicker.
 */
add_action( 'wp_head', function () {
	if ( tsc_gtm4wp_handles_defaults() ) {
		return;
	}
	$c = tsc_config();

	// Both values are passed through wp_json_encode, so nothing reaches the script unquoted.
	$js = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
		. '(function(n,mk,ad){var m=document.cookie.match(new RegExp("(?:^|; )"+n+"=([^;]*)")),'
		. 'v=m&&m[1]==="granted"?"granted":"denied",a=mk?v:"denied",an=ad&&!(m&&m[1]==="denied")?"granted":v;'
		. 'gtag("consent","default",{analytics_storage:an,ad_storage:a,ad_user_data:a,ad_personalization:a,'
		. 'functionality_storage:"granted",security_storage:"granted",wait_for_update:500});'
		. 'gtag("set","ads_data_redaction",true);})('
		. wp_json_encode( $c['cookie_name'] ) . ',' . wp_json_encode( $c['marketing'] ) . ',' . wp_json_encode( $c['analytics_default'] ) . ');';

	// Core helper, so sites with a Content Security Policy can add a nonce via the wp_inline_script_attributes filter.
	wp_print_inline_script_tag( $js, array( 'id' => 'tsc-consent-default' ) );
}, 1 );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'tsc', TSC_URL . 'assets/tsc.css', array(), TSC_VERSION );
	wp_enqueue_script( 'tsc', TSC_URL . 'assets/tsc.js', array(), TSC_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
} );

/** Banner markup. Hidden until the script decides it's needed, so it's safe with page caching. */
add_action( 'wp_footer', function () {
	$c = tsc_config();
	?>
<div id="tsc" class="tsc" role="region" aria-label="<?php esc_attr_e( 'Cookie choices', 'trackside-consent' ); ?>" hidden
	data-cookie="<?php echo esc_attr( $c['cookie_name'] ); ?>"
	data-days="<?php echo (int) $c['cookie_days']; ?>"
	data-marketing="<?php echo $c['marketing'] ? '1' : '0'; ?>"
	data-analytics-default="<?php echo $c['analytics_default'] ? '1' : '0'; ?>">
	<p class="tsc__text"><?php echo esc_html( $c['message'] ); ?> <a href="<?php echo esc_url( $c['policy_url'] ); ?>"><?php echo esc_html( $c['policy_label'] ); ?></a></p>
	<div class="tsc__actions">
		<button type="button" class="tsc__btn <?php echo esc_attr( $c['accept_classes'] ); ?>" data-tsc="granted"><?php echo esc_html( $c['accept_label'] ); ?></button>
		<button type="button" class="tsc__btn <?php echo esc_attr( $c['reject_classes'] ); ?>" data-tsc="denied"><?php echo esc_html( $c['reject_label'] ); ?></button>
	</div>
</div>
	<?php
}, 5 );

/* -------------------------------------------------------------------------
 * Mailchimp for WooCommerce
 *
 * That plugin sets its own cookies (landing page, campaign, shopper email,
 * cart token) and loads Mailchimp's site script, which runs its tracking pixel.
 * None of these are Google tags, so Consent Mode doesn't cover them.
 * Everything below holds them back until the visitor clicks Accept.
 * ---------------------------------------------------------------------- */

/** True when this request carries an Accept choice. */
function tsc_has_consent() {
	$name = tsc_config()['cookie_name'];
	return isset( $_COOKIE[ $name ] ) && 'granted' === $_COOKIE[ $name ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared to a fixed string only.
}

/** True when Mailchimp for WooCommerce is active and this site wants it gated. */
function tsc_gates_mailchimp() {
	return tsc_config()['mailchimp'] && function_exists( 'mailchimp_get_connected_site_script_fragment' );
}

/**
 * 1. Cookies Mailchimp sets from PHP (landing site, campaign ID, shopper email).
 * Mailchimp asks this filter before setting each one: returning the name allows it,
 * false blocks it. Page-cache safe, because these are only set on requests that
 * reach PHP, and those carry the visitor's own consent cookie.
 */
add_filter( 'mailchimp_allowed_to_use_cookie', function ( $cookie ) {
	if ( ! tsc_config()['mailchimp'] ) {
		return $cookie;
	}
	return tsc_has_consent() ? $cookie : false;
}, 99 );

/**
 * 2. Cookies Mailchimp's own script sets in the browser (shopper email at checkout).
 * Its script reads mailchimp_public_data.allowed_to_set_cookies, which PHP prints
 * into the page. A cached page could carry someone else's answer, so this resets
 * it in the browser from this visitor's own consent cookie, just before that script runs.
 */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! tsc_gates_mailchimp() || ! wp_script_is( 'mailchimp-woocommerce', 'registered' ) ) {
		return;
	}
	$js = '(function(n){if(!window.mailchimp_public_data)return;'
		. 'var m=document.cookie.match(new RegExp("(?:^|; )"+n+"=([^;]*)"));'
		. 'window.mailchimp_public_data.allowed_to_set_cookies=!!(m&&m[1]==="granted");})('
		. wp_json_encode( tsc_config()['cookie_name'] ) . ');';
	wp_add_inline_script( 'mailchimp-woocommerce', $js, 'before' );
}, 20 );

/**
 * 3. Mailchimp's site script (the "connected site" snippet that loads the pixel).
 * Mailchimp prints it in the footer. We take over printing it, with its <script>
 * tags switched to type="text/plain" so the browser ignores them. tsc.js turns
 * them back on when the visitor accepts. The pixel tracking script Mailchimp also
 * loads just waits for this snippet, so it does nothing until then.
 */
add_action( 'wp', function () {
	if ( is_admin() || ! tsc_gates_mailchimp() || ! class_exists( 'MailChimp_WooCommerce_Public' ) ) {
		return;
	}
	$public = MailChimp_WooCommerce_Public::instance();
	if ( false === has_action( 'wp_footer', array( $public, 'add_inline_footer_script' ) ) ) {
		return;
	}
	remove_action( 'wp_footer', array( $public, 'add_inline_footer_script' ) );

	add_action( 'wp_footer', function () {
		$active = class_exists( 'Mailchimp_Woocommerce_DB_Helpers' )
			? (bool) Mailchimp_Woocommerce_DB_Helpers::get_option( 'mailchimp-woocommerce-code-snippet', true )
			: true;
		if ( ! $active || ! apply_filters( 'mailchimp_add_inline_footer_script', true ) ) {
			return;
		}
		$fragment = mailchimp_get_connected_site_script_fragment();
		if ( empty( $fragment ) || ! is_string( $fragment ) ) {
			return;
		}
		echo tsc_hold_scripts( $fragment ); // phpcs:ignore WordPress.Security.EscapeOutput -- Mailchimp's own stored snippet, only its type attribute is changed.
	} );
} );

/* -------------------------------------------------------------------------
 * WooCommerce order attribution
 *
 * WooCommerce records how a visitor found the site (search, email, ad...) in
 * sbjs_* cookies, starting as soon as the page loads. This makes it wait for
 * Accept. WooCommerce's own script reads params.allowTracking when it starts,
 * so we set that from the visitor's consent cookie just before it runs (safe
 * with page caching). tsc.js switches it on or off when the visitor chooses.
 * ---------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! tsc_config()['order_attribution'] || ! wp_script_is( 'wc-order-attribution', 'enqueued' ) ) {
		return;
	}
	$js = '(function(n,ad){var w=window.wc_order_attribution;if(!w||!w.params)return;'
		. 'var m=document.cookie.match(new RegExp("(?:^|; )"+n+"=([^;]*)")),v=m?m[1]:"";'
		. 'w.params.allowTracking=(v==="granted"||(ad&&v!=="denied"))&&!!w.params.allowTracking;})('
		. wp_json_encode( tsc_config()['cookie_name'] ) . ',' . wp_json_encode( tsc_config()['analytics_default'] ) . ');';
	wp_add_inline_script( 'wc-order-attribution', $js, 'before' );
}, 99 );

/** Switch every <script> tag in a snippet to type="text/plain" data-tsc-hold, so it waits for consent. */
function tsc_hold_scripts( $html ) {
	return preg_replace_callback( '/<script\b([^>]*)>/i', function ( $m ) {
		$attrs = preg_replace( '/\stype\s*=\s*(["\']).*?\1/i', '', $m[1] );
		return '<script type="text/plain" data-tsc-hold' . $attrs . '>';
	}, $html );
}

/** Warn if GTM4WP's own consent defaults are on, since this plugin does that job. */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! tsc_gtm4wp_handles_defaults() ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>Trackside Consent:</strong> GTM4WP consent mode is switched on. Turn it off (GTM4WP &rarr; Integration &rarr; Consent Mode) so the banner can set consent defaults from the visitor\'s saved choice.</p></div>';
} );
