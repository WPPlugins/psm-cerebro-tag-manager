<?php
/**
 * The optional container loader: the same snippet Google gives you to paste,
 * placed on every page for you. Off by default.
 *
 * It never runs beside another loader it can see, because two copies of a
 * container fire every tag twice: PSM SEO Site Console's own loader, and Site
 * Kit's Tag Manager snippet. It never prints a consent default either. A
 * consent tool that already sends the default state keeps that job, and a
 * second default would race the first.
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PSMTM_Loader {

	/**
	 * Hooks, registered from the plugin file.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'faq_listener' ) );
		add_action( 'wp_body_open', array( __CLASS__, 'body' ), 1 );
	}

	/**
	 * Another loader already placing a Tag Manager container on this site, by
	 * name, or ''.
	 *
	 * @return string
	 */
	public static function other_loader() {
		if ( function_exists( 'psconsole_settings' ) ) {
			$c = psconsole_settings();
			if ( is_array( $c ) && ! empty( $c['gtm_inject'] ) && '' !== PSMTM_Settings::valid_gtm( $c['gtm_id'] ?? '' ) ) {
				return 'PSM SEO Site Console';
			}
		}
		$sk = get_option( 'googlesitekit_tagmanager_settings' );
		if ( is_array( $sk ) && ! empty( $sk['useSnippet'] ) && ! empty( $sk['containerID'] ) ) {
			return 'Site Kit';
		}
		return '';
	}

	/**
	 * Something else loading GA4 on this site, by name, or ''. Then a GA4
	 * configuration tag in the container would count page views twice.
	 *
	 * @return string
	 */
	public static function ga4_loaded_by() {
		$sk = get_option( 'googlesitekit_analytics-4_settings' );
		if ( is_array( $sk ) && ! empty( $sk['useSnippet'] ) && ! empty( $sk['measurementID'] ) ) {
			return 'Site Kit';
		}
		return '';
	}

	/**
	 * The container ID to load on this request, or '' to stay silent.
	 *
	 * @return string
	 */
	private static function id() {
		if ( is_admin() ) {
			return '';
		}
		$s = PSMTM_Settings::get();
		if ( empty( $s['load'] ) ) {
			return '';
		}
		if ( '' !== self::other_loader() ) {
			return '';
		}
		return PSMTM_Settings::valid_gtm( $s['gtm_id'] );
	}

	/**
	 * The FAQ open listener, on the site's pages while "Measure FAQ and drop
	 * down opens" is ticked: a script file, enqueued in the footer, deferred.
	 * It only pushes select_content to the dataLayer; a Tag Manager tag sends
	 * it on, so consent applies as for every other event. Unticking the box
	 * removes it from the next page load.
	 */
	public static function faq_listener() {
		$s = PSMTM_Settings::get();
		if ( empty( $s['faq'] ) ) {
			return;
		}
		wp_enqueue_script(
			'psmtm-faq-listener',
			PSMTM_URL . 'assets/faq-listener.js',
			array(),
			PSMTM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * The container script, as early as possible in the head. The ID was
	 * validated to GTM-XXXXXXX, and the script goes out through core's own
	 * inline script helper.
	 */
	public static function head() {
		$id = self::id();
		if ( '' === $id ) {
			return;
		}
		$js = "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . $id . "');";
		wp_print_inline_script_tag( $js, array( 'id' => 'psmtm-gtm' ) );
	}

	/**
	 * The noscript frame, right after the opening body tag, for visitors with
	 * JavaScript off.
	 */
	public static function body() {
		$id = self::id();
		if ( '' === $id ) {
			return;
		}
		printf(
			'<noscript><iframe src="%s" height="0" width="0" style="display:none;visibility:hidden" title="%s"></iframe></noscript>',
			esc_url( 'https://www.googletagmanager.com/ns.html?id=' . $id ),
			esc_attr__( 'Google Tag Manager', 'psm-cerebro-tag-manager' )
		);
	}
}
