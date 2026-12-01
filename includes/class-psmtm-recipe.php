<?php
/**
 * What a Cerebro tag is: the presets, the events, the parameters each event
 * carries, and the exact shapes Tag Manager accepts.
 *
 * Ported from PSM SEO Site Console (PSConsole_Cerebro) and kept identical to
 * it and to Pods Cerebro on planetsocialmarketing.com, so a container
 * built here, one built by the console, and one imported from the website all
 * hold the same objects under the same names. Change one, change all three.
 *
 * Both the container file download and the API builder read their shapes from
 * here. Two copies would disagree within a release.
 *
 * One difference from the console and the web tool, on purpose: they put the
 * FAQ listener in the container as a Custom HTML tag, because they cannot add
 * code to a site. This plugin runs on the site, so it adds the listener to
 * the pages itself (assets/faq-listener.js, enqueued by PSMTM_Loader), and
 * the container only gets the select_content tag that listens for it.
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PSMTM_Recipe {

	/** The name every object carries, so a Merge import never collides with the owner's own. */
	const PREFIX = "Cerebro \u{00B7} ";

	/** GTM's own All Pages trigger, the same ID in every container. */
	const ALL_PAGES = '2147479553';

	/**
	 * The parameters each recommended event carries through to GA4: Google's
	 * own names for Google's own events, most with built in GA4 dimensions.
	 * E-commerce events are not listed: their details travel in the ecommerce
	 * object instead.
	 */
	const PARAMS = array(
		'select_content' => array( 'content_type', 'content_id' ),
		'search'         => array( 'search_term' ),
		'share'          => array( 'method', 'content_type', 'item_id' ),
		'sign_up'        => array( 'method' ),
		'login'          => array( 'method' ),
		'file_download'  => array( 'file_name', 'file_extension', 'link_url' ),
	);

	/**
	 * The events that read the ecommerce object. Only these ask the tag to send
	 * it: Tag Manager keeps whatever ecommerce object a page pushed last, so any
	 * other event asking for it would carry the last product viewed along.
	 */
	const ECOMMERCE = array( 'view_item', 'view_item_list', 'select_item', 'add_to_cart', 'remove_from_cart', 'view_cart', 'begin_checkout', 'add_shipping_info', 'add_payment_info', 'purchase', 'refund' );

	/**
	 * Which events suit which kind of site. Every name is one of Google's
	 * recommended events. 'auto' lists the events GA4's Enhanced Measurement
	 * already sends by itself, where a tag would count them twice.
	 *
	 * @return array
	 */
	public static function presets() {
		return array(
			'mixed'     => array(
				'label'  => __( 'A bit of everything', 'psm-cerebro-tag-manager' ),
				'why'    => __( 'Sensible if you sell something and also collect enquiries.', 'psm-cerebro-tag-manager' ),
				'events' => array( 'view_item', 'add_to_cart', 'begin_checkout', 'purchase', 'generate_lead', 'sign_up' ),
				'auto'   => array(),
			),
			'ecommerce' => array(
				'label'  => __( 'Online shop', 'psm-cerebro-tag-manager' ),
				'why'    => __( 'The full basket journey, so you can see where people leave it.', 'psm-cerebro-tag-manager' ),
				'events' => array( 'view_item', 'add_to_cart', 'remove_from_cart', 'view_cart', 'begin_checkout', 'add_payment_info', 'purchase' ),
				'auto'   => array(),
			),
			'service'   => array(
				'label'  => __( 'Services and enquiries', 'psm-cerebro-tag-manager' ),
				'why'    => __( 'For a business where the goal is somebody getting in touch rather than checking out.', 'psm-cerebro-tag-manager' ),
				'events' => array( 'generate_lead', 'sign_up', 'login', 'search' ),
				'auto'   => array(),
			),
			'content'   => array(
				'label'  => __( 'Content and publishing', 'psm-cerebro-tag-manager' ),
				'why'    => __( 'What people read, share and search for, which is the funnel when there is nothing to buy.', 'psm-cerebro-tag-manager' ),
				'events' => array( 'select_content', 'share', 'search', 'sign_up' ),
				'auto'   => array(),
			),
			'media'     => array(
				'label'  => __( 'Video and audio', 'psm-cerebro-tag-manager' ),
				'why'    => __( 'How far through people actually get, rather than how many pressed play.', 'psm-cerebro-tag-manager' ),
				'events' => array( 'video_start', 'video_progress', 'video_complete', 'share' ),
				'auto'   => array( 'video_start', 'video_progress', 'video_complete' ),
			),
			'download'  => array(
				'label'  => __( 'Downloads', 'psm-cerebro-tag-manager' ),
				'why'    => __( 'For a site where the thing you want is a file taken and an address left behind.', 'psm-cerebro-tag-manager' ),
				'events' => array( 'file_download', 'generate_lead', 'sign_up' ),
				'auto'   => array( 'file_download' ),
			),
		);
	}

	/**
	 * A preset key this plugin knows, falling back to the mixed set.
	 *
	 * @param string $id Preset key.
	 * @return string
	 */
	public static function preset_key( $id ) {
		$all = self::presets();
		return isset( $all[ (string) $id ] ) ? (string) $id : 'mixed';
	}

	/**
	 * Every event a build makes: the preset's own, plus select_content when FAQ
	 * opens are measured, since the listener sends it.
	 *
	 * @param string $preset Preset key.
	 * @param bool   $faq    Measure FAQ and drop down opens.
	 * @return string[]
	 */
	public static function build_events( $preset = '', $faq = false ) {
		$all    = self::presets();
		$events = $all[ self::preset_key( $preset ) ]['events'];
		if ( $faq && ! in_array( 'select_content', $events, true ) ) {
			$events[] = 'select_content';
		}
		return $events;
	}

	/**
	 * Every parameter a set of events forwards, once each, first seen first.
	 *
	 * @param string[] $events Event names.
	 * @return string[]
	 */
	public static function params_for_all( $events ) {
		$out = array();
		foreach ( (array) $events as $ev ) {
			foreach ( isset( self::PARAMS[ $ev ] ) ? self::PARAMS[ $ev ] : array() as $param ) {
				if ( ! in_array( $param, $out, true ) ) {
					$out[] = $param;
				}
			}
		}
		return $out;
	}

	/**
	 * The Data Layer Variable that reads one parameter.
	 *
	 * @param string $param Parameter name.
	 * @return string
	 */
	public static function variable_name( $param ) {
		return self::PREFIX . 'DLV ' . $param;
	}

	/**
	 * One Data Layer Variable's settings.
	 *
	 * @param string $param Parameter name.
	 * @return array
	 */
	public static function variable_params( $param ) {
		return array(
			array( 'type' => 'INTEGER', 'key' => 'dataLayerVersion', 'value' => '2' ),
			array( 'type' => 'BOOLEAN', 'key' => 'setDefaultValue', 'value' => 'false' ),
			array( 'type' => 'TEMPLATE', 'key' => 'name', 'value' => $param ),
		);
	}

	/**
	 * The GA4 configuration tag's settings. The measurement ID goes in tagId
	 * here and only here; leaving it empty makes Tag Manager reject an import.
	 *
	 * @param string $ga4_id Measurement ID.
	 * @return array
	 */
	public static function config_params( $ga4_id ) {
		return array(
			array( 'type' => 'TEMPLATE', 'key' => 'tagId', 'value' => $ga4_id ),
		);
	}

	/**
	 * One GA4 event tag's settings. The measurement ID goes in
	 * measurementIdOverride here, never tagId: crossing the two fails an
	 * import. Parameters live in eventSettingsTable as parameter and
	 * parameterValue pairs, the GA4 event tag's current shape.
	 *
	 * @param string $ev     Event name.
	 * @param string $ga4_id Measurement ID.
	 * @return array
	 */
	public static function event_params( $ev, $ga4_id ) {
		$out = array(
			array( 'type' => 'TEMPLATE', 'key' => 'eventName', 'value' => $ev ),
			array( 'type' => 'TEMPLATE', 'key' => 'measurementIdOverride', 'value' => $ga4_id ),
		);
		if ( in_array( $ev, self::ECOMMERCE, true ) ) {
			$out[] = array( 'type' => 'BOOLEAN', 'key' => 'sendEcommerceData', 'value' => 'true' );
			$out[] = array( 'type' => 'TEMPLATE', 'key' => 'getEcommerceDataFrom', 'value' => 'dataLayer' );
		}
		$rows = array();
		foreach ( isset( self::PARAMS[ $ev ] ) ? self::PARAMS[ $ev ] : array() as $param ) {
			$rows[] = array(
				'type' => 'MAP',
				'map'  => array(
					array( 'type' => 'TEMPLATE', 'key' => 'parameter', 'value' => $param ),
					array( 'type' => 'TEMPLATE', 'key' => 'parameterValue', 'value' => '{{' . self::variable_name( $param ) . '}}' ),
				),
			);
		}
		if ( $rows ) {
			$out[] = array( 'type' => 'LIST', 'key' => 'eventSettingsTable', 'list' => $rows );
		}
		return $out;
	}

	/**
	 * The custom event filter that fires one event tag.
	 *
	 * @param string $ev Event name.
	 * @return array
	 */
	public static function event_filter( $ev ) {
		return array(
			array(
				'type'      => 'EQUALS',
				'parameter' => array(
					array( 'type' => 'TEMPLATE', 'key' => 'arg0', 'value' => '{{_event}}' ),
					array( 'type' => 'TEMPLATE', 'key' => 'arg1', 'value' => $ev ),
				),
			),
		);
	}

	/**
	 * The container file: everything a build makes, in Tag Manager's import
	 * format (exportFormatVersion 2), for importing with Merge.
	 *
	 * @param string $ga4_id Measurement ID.
	 * @param string $preset Preset key.
	 * @param array  $opts   faq, skip_config, skip_events.
	 * @return array
	 */
	public static function recipe( $ga4_id, $preset = '', $opts = array() ) {
		$faq      = ! empty( $opts['faq'] );
		$events   = array_values( array_diff( self::build_events( $preset, $faq ), (array) ( $opts['skip_events'] ?? array() ) ) );
		$tags     = array();
		$triggers = array();
		$vars     = array();
		$tid      = 10;

		if ( empty( $opts['skip_config'] ) ) {
			$tags[] = array(
				'name'            => self::PREFIX . 'GA4 Configuration',
				'type'            => 'gaawc',
				'tagId'           => '1',
				'parameter'       => self::config_params( $ga4_id ),
				'firingTriggerId' => array( self::ALL_PAGES ),
			);
		}

		foreach ( self::params_for_all( $events ) as $i => $param ) {
			$vars[] = array(
				'name'       => self::variable_name( $param ),
				'type'       => 'v',
				'variableId' => (string) ( 200 + $i ),
				'parameter'  => self::variable_params( $param ),
			);
		}

		foreach ( $events as $i => $ev ) {
			$trig_id    = (string) ( $tid + $i );
			$triggers[] = array(
				'name'              => self::PREFIX . 'CE ' . $ev,
				'type'              => 'CUSTOM_EVENT',
				'triggerId'         => $trig_id,
				'customEventFilter' => self::event_filter( $ev ),
			);
			$tags[]     = array(
				'name'            => self::PREFIX . 'GA4 ' . $ev,
				'type'            => 'gaawe',
				'tagId'           => (string) ( 100 + $i ),
				'parameter'       => self::event_params( $ev, $ga4_id ),
				'firingTriggerId' => array( $trig_id ),
			);
		}

		return array(
			'exportFormatVersion' => 2,
			'containerVersion'    => array(
				'container'   => array(
					'name'         => 'Cerebro Event Engine',
					'usageContext' => array( 'WEB' ),
				),
				'tag'         => $tags,
				'trigger'     => $triggers,
				'variable'    => $vars,
				'fingerprint' => '0',
			),
		);
	}
}
