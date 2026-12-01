<?php
/**
 * Tag Manager: read what is live, build what is missing, and let a person
 * publish it.
 *
 * IT CREATES A WORKSPACE AND STOPS THERE, on purpose. Publishing is what makes
 * tags live on somebody's site, and a person should look at what was built
 * and press publish themselves. That is also why the connection asks for
 * tagmanager.edit.containers and NOT tagmanager.publish.
 *
 * IT NEVER CHANGES WHAT IS ALREADY THERE. Everything it writes is named with
 * the Cerebro prefix, it only ever creates, and before building it reads the
 * new workspace (a copy of the live container) so it can leave alone what is
 * already there: a second Google tag for the same ID counts every page view
 * twice, and a second tag for the same event counts that event twice.
 *
 * Ported from PSM SEO Site Console (PSConsole_GTM_API). The shapes come from
 * PSMTM_Recipe, which the container file download reads too.
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PSMTM_GTM_API {

	const API = 'https://tagmanager.googleapis.com/tagmanager/v2/';

	/** What is live in each container, read when asked and kept a day. */
	const LIVE = 'psmtm_live';

	/** The containers the account can reach, kept ten minutes. */
	const CONTAINERS = 'psmtm_containers';

	/**
	 * Why the builder cannot run, or '' when it can.
	 *
	 * @return string
	 */
	public static function blocker() {
		if ( ! PSMTM_Google::is_connected() ) {
			return PSMTM_Google::is_expired() ? PSMTM_Google::expired_message() : __( 'Google is not connected yet. Press Connect Google.', 'psm-cerebro-tag-manager' );
		}
		if ( ! PSMTM_Google::has_scope() ) {
			return __( 'Your Google connection does not include Tag Manager. Press Connect Google again and approve it when asked.', 'psm-cerebro-tag-manager' );
		}
		return '';
	}

	/**
	 * A name Tag Manager will accept. A colon is refused outright; control
	 * characters and angle brackets go on principle. The middle dot in the
	 * prefix stays: it is the namespace keeping these apart from the owner's
	 * own tags, and the file download uses it too.
	 *
	 * @param string $name Proposed name.
	 * @return string
	 */
	public static function safe_name( $name ) {
		$name = preg_replace( '/[:<>\x00-\x1F\x7F]+/u', ' ', (string) $name );
		$name = trim( (string) preg_replace( '/\s+/u', ' ', (string) $name ) );
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 );
		return '' === $name ? 'Cerebro tag' : $name;
	}

	/* ---- transport --------------------------------------------------------- */

	/**
	 * One call to the Tag Manager API.
	 *
	 * @param string     $path   Path after the API root, or a resource path.
	 * @param string     $method GET or POST.
	 * @param array|null $body   Body for POST.
	 * @return array|WP_Error
	 */
	private static function call( $path, $method = 'GET', $body = null ) {
		$token = PSMTM_Google::access_token();
		if ( '' === $token ) {
			return new WP_Error( 'no_token', PSMTM_Google::is_expired() ? PSMTM_Google::expired_message() : __( 'The Google session could not be refreshed. Press Connect Google again.', 'psm-cerebro-tag-manager' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 25,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::API . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			$msg = is_array( $data ) ? (string) ( $data['error']['message'] ?? '' ) : '';
			if ( 401 === $code || 403 === $code ) {
				if ( false !== stripos( $msg, 'scope' ) || false !== stripos( $msg, 'insufficient' ) ) {
					return new WP_Error( 'scope', __( 'The Google connection does not include Tag Manager. Connect again and approve it.', 'psm-cerebro-tag-manager' ) );
				}
				return new WP_Error( 'forbidden', '' !== $msg ? $msg : __( 'Google refused the request. Check that this Google account can edit the container.', 'psm-cerebro-tag-manager' ) );
			}
			/* Google's own words, kept: the failures here are almost always a
			   field Tag Manager did not accept, and only its message says which. */
			return new WP_Error(
				'http',
				'' !== $msg ? $msg : sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Tag Manager answered HTTP %d.', 'psm-cerebro-tag-manager' ),
					$code
				),
				array( 'status' => $code )
			);
		}
		return is_array( $data ) ? $data : array();
	}

	/* ---- what the account has ---------------------------------------------- */

	/**
	 * Every web container the connected account can reach, kept ten minutes.
	 *
	 * @param bool $fresh Ask Google again instead of using what was kept.
	 * @return array|WP_Error List of array{path,name,account,public_id}.
	 */
	public static function containers( $fresh = false ) {
		if ( ! $fresh ) {
			$kept = get_transient( self::CONTAINERS );
			if ( is_array( $kept ) ) {
				return $kept;
			}
		}
		$accounts = self::call( 'accounts' );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}
		$out = array();
		foreach ( (array) ( $accounts['account'] ?? array() ) as $acct ) {
			if ( empty( $acct['path'] ) ) {
				continue;
			}
			$list = self::call( $acct['path'] . '/containers' );
			if ( is_wp_error( $list ) ) {
				continue;
			}
			foreach ( (array) ( $list['container'] ?? array() ) as $c ) {
				/* Web only: a server or mobile container cannot hold these tags. */
				$ctx = array();
				foreach ( (array) ( $c['usageContext'] ?? array() ) as $use ) {
					$ctx[] = strtolower( self::text( $use ) );
				}
				if ( ! in_array( 'web', $ctx, true ) ) {
					continue;
				}
				$out[] = array(
					'path'      => sanitize_text_field( self::text( $c['path'] ?? '' ) ),
					'name'      => sanitize_text_field( self::text( $c['name'] ?? '' ) ),
					'account'   => sanitize_text_field( self::text( $acct['name'] ?? '' ) ),
					'public_id' => sanitize_text_field( self::text( $c['publicId'] ?? '' ) ),
				);
			}
		}
		set_transient( self::CONTAINERS, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Text from a Tag Manager answer: a string or a number as PHP prints it,
	 * anything else (a list, an object, true or false) as empty. Google sends
	 * text in these fields; a malformed answer must neither print a PHP
	 * warning nor reach the screen as the word Array. gtm-api.js in the Pods
	 * Cerebro extension has the same rule, so the two stay identical.
	 *
	 * @param mixed $v A value from a decoded answer.
	 * @return string
	 */
	private static function text( $v ) {
		return ( is_string( $v ) || is_int( $v ) || is_float( $v ) ) ? (string) $v : '';
	}

	/* ---- building ---------------------------------------------------------- */

	/**
	 * The API spells enums differently from the export format: CUSTOM_EVENT
	 * becomes customEvent, EQUALS equals, TEMPLATE template. One place converts.
	 *
	 * @param string $v Export style value.
	 * @return string
	 */
	private static function api_enum( $v ) {
		$map = array(
			'CUSTOM_EVENT' => 'customEvent',
			'EQUALS'       => 'equals',
			'TEMPLATE'     => 'template',
			'BOOLEAN'      => 'boolean',
			'INTEGER'      => 'integer',
			'LIST'         => 'list',
			'MAP'          => 'map',
		);
		return $map[ $v ] ?? $v;
	}

	/**
	 * Re spell a parameter list for the API.
	 *
	 * @param array $params Export style parameters.
	 * @return array
	 */
	private static function api_params( $params ) {
		$out = array();
		foreach ( (array) $params as $p ) {
			$out[] = self::api_param( (array) $p );
		}
		return $out;
	}

	/**
	 * Re spell one parameter and whatever it holds. A list holds maps and a
	 * map holds plain parameters; entries inside a list have no key of their
	 * own, so a key is sent only where the export has one.
	 *
	 * @param array $p Export style parameter.
	 * @return array
	 */
	private static function api_param( $p ) {
		$q = array( 'type' => self::api_enum( $p['type'] ?? 'TEMPLATE' ) );
		if ( isset( $p['key'] ) ) {
			$q['key'] = (string) $p['key'];
		}
		if ( isset( $p['list'] ) || isset( $p['map'] ) ) {
			$field       = isset( $p['list'] ) ? 'list' : 'map';
			$q[ $field ] = array();
			foreach ( (array) $p[ $field ] as $inner ) {
				$q[ $field ][] = self::api_param( (array) $inner );
			}
		} else {
			$q['value'] = (string) ( $p['value'] ?? '' );
		}
		return $q;
	}

	/**
	 * Everything a build would make, without making any of it: the single list
	 * that the preview shows and the build reads its names from.
	 *
	 * @param string $ga4_id Measurement ID.
	 * @param string $preset Preset key.
	 * @param array  $opts   faq, skip_config.
	 * @return array[] Each: kind, event, name, note.
	 */
	public static function plan( $ga4_id, $preset = '', $opts = array() ) {
		$faq    = ! empty( $opts['faq'] );
		$events = PSMTM_Recipe::build_events( $preset, $faq );
		$out    = array();
		if ( empty( $opts['skip_config'] ) ) {
			$out[] = array(
				'kind'  => 'tag',
				'event' => '',
				'name'  => self::safe_name( PSMTM_Recipe::PREFIX . 'GA4 Configuration' ),
				'note'  => sprintf(
					/* translators: %s: the GA4 measurement ID. */
					__( 'Sets %s on every page. Everything else reports through it.', 'psm-cerebro-tag-manager' ),
					(string) $ga4_id
				),
			);
		}
		foreach ( PSMTM_Recipe::params_for_all( $events ) as $param ) {
			$out[] = array(
				'kind'  => 'variable',
				'event' => 'var:' . $param,
				'name'  => self::safe_name( PSMTM_Recipe::variable_name( $param ) ),
				'note'  => sprintf(
					/* translators: %s: the event parameter name. */
					__( 'Reads %s from the dataLayer, so the event tags can send it on to GA4.', 'psm-cerebro-tag-manager' ),
					$param
				),
			);
		}
		foreach ( $events as $ev ) {
			$out[] = array(
				'kind'  => 'trigger',
				'event' => $ev,
				'name'  => self::safe_name( PSMTM_Recipe::PREFIX . 'CE ' . $ev ),
				'note'  => sprintf(
					/* translators: %s: the dataLayer event name. */
					__( 'Fires when your site pushes %s to the dataLayer.', 'psm-cerebro-tag-manager' ),
					$ev
				),
			);
			$out[] = array(
				'kind'  => 'tag',
				'event' => $ev,
				'name'  => self::safe_name( PSMTM_Recipe::PREFIX . 'GA4 ' . $ev ),
				'note'  => sprintf(
					/* translators: %s: the GA4 event name. */
					__( 'Sends %s to GA4 with its parameters.', 'psm-cerebro-tag-manager' ),
					$ev
				),
			);
		}
		return $out;
	}

	/**
	 * The dry run. Nothing is sent to Google and nothing is created.
	 *
	 * @param string $ga4_id Measurement ID.
	 * @param string $preset Preset key.
	 * @param array  $opts   faq, skip_config, live (a read_live() snapshot).
	 * @return array plan, tags, triggers, variables, warnings.
	 */
	public static function preview( $ga4_id, $preset = '', $opts = array() ) {
		$plan     = self::plan( $ga4_id, $preset, $opts );
		$sum      = ( ! empty( $opts['live']['tags'] ) && empty( $opts['live']['none'] ) ) ? self::live_summary( $opts['live'], $ga4_id ) : null;
		$live_out = array();
		if ( $sum ) {
			$kept = array();
			foreach ( $plan as $p ) {
				if ( 'tag' === $p['kind'] && '' === $p['event'] && $sum['google'] ) {
					continue;
				}
				if ( in_array( $p['kind'], array( 'tag', 'trigger' ), true ) && in_array( $p['event'], $sum['events'], true ) ) {
					if ( 'tag' === $p['kind'] ) {
						$live_out[] = $p['event'];
					}
					continue;
				}
				$kept[] = $p;
			}
			$plan = $kept;
		}

		$counts = array(
			'tag'      => 0,
			'trigger'  => 0,
			'variable' => 0,
		);
		foreach ( $plan as $p ) {
			++$counts[ $p['kind'] ];
		}

		$warnings = array();
		if ( $live_out ) {
			$warnings[] = sprintf(
				/* translators: %s: comma separated event names. */
				__( 'Already live in your container, so a build leaves these to your own tags: %s.', 'psm-cerebro-tag-manager' ),
				implode( ', ', $live_out )
			);
		}
		if ( $sum && $sum['google'] && empty( $opts['skip_config'] ) ) {
			$warnings[] = sprintf(
				/* translators: %s: the GA4 measurement ID. */
				__( 'No configuration tag either: the live container already has a Google tag for %s, and a second one would count every page view twice.', 'psm-cerebro-tag-manager' ),
				(string) $ga4_id
			);
		}
		if ( ! empty( $opts['skip_config'] ) ) {
			$warnings[] = __( 'No GA4 configuration tag: GA4 already loads on this site, and a second copy would count every page view twice. The event tags send straight to your measurement ID instead.', 'psm-cerebro-tag-manager' );
		}
		if ( ! empty( $opts['faq'] ) ) {
			$warnings[] = __( 'FAQ opens are sent by a small script this plugin adds to your pages, so the container gets the select_content tag and no code of its own. Every other tag waits for your site to push its event.', 'psm-cerebro-tag-manager' );
		}
		$presets = PSMTM_Recipe::presets();
		$auto    = (array) $presets[ PSMTM_Recipe::preset_key( $preset ) ]['auto'];
		if ( $auto ) {
			$warnings[] = sprintf(
				/* translators: %s: comma separated event names. */
				__( 'GA4 already measures these by itself through Enhanced Measurement: %s. A tag for one of those counts it twice, so either skip the tag or turn that measurement off in GA4.', 'psm-cerebro-tag-manager' ),
				implode( ', ', $auto )
			);
		}
		$warnings[] = __( 'Building a tag does not create the event. Your site still has to push it to the dataLayer, and which events matter is a decision about your business that no plugin can make for you.', 'psm-cerebro-tag-manager' );
		$warnings[] = __( 'Nothing is published. A build puts these in a new workspace and stops, and you decide whether to publish it.', 'psm-cerebro-tag-manager' );

		return array(
			'plan'      => $plan,
			'tags'      => $counts['tag'],
			'triggers'  => $counts['trigger'],
			'variables' => $counts['variable'],
			'warnings'  => $warnings,
		);
	}

	/**
	 * Create the workspace, then its variables, triggers and tags, in that
	 * order: a tag names variables and points at trigger IDs Tag Manager
	 * assigns, so those must exist first. Nothing is published.
	 *
	 * @param string $container Container resource path.
	 * @param string $ga4_id    Measurement ID.
	 * @param string $preset    Preset key.
	 * @param array  $opts      faq, skip_config.
	 * @return array|WP_Error tags, triggers, variables, kept, failed, workspace, url.
	 */
	public static function build( $container, $ga4_id, $preset = '', $opts = array() ) {
		$why = self::blocker();
		if ( '' !== $why ) {
			return new WP_Error( 'not_ready', $why );
		}
		$container = trim( (string) $container );
		if ( ! preg_match( '#^accounts/\d+/containers/\d+$#', $container ) ) {
			return new WP_Error( 'bad_container', __( 'Choose a container first.', 'psm-cerebro-tag-manager' ) );
		}
		$ga4_id = PSMTM_Settings::valid_ga4( $ga4_id );
		if ( '' === $ga4_id ) {
			return new WP_Error( 'bad_ga4', __( 'Save your GA4 measurement ID first. It looks like G-XXXXXXX.', 'psm-cerebro-tag-manager' ) );
		}

		/* NOT H:i: Tag Manager rejects a colon in a name, and the workspace is
		   the first call, so a colon stopped whole builds. 14h32 survives. */
		$ws = self::call(
			$container . '/workspaces',
			'POST',
			array(
				'name'        => self::safe_name( 'Cerebro ' . gmdate( 'Y-m-d H\hi' ) ),
				'description' => 'Built by PSM Cerebro. Review these tags and publish when you are happy with them. Nothing here is live until you do.',
			)
		);
		if ( is_wp_error( $ws ) ) {
			return $ws;
		}
		$ws_path = (string) ( $ws['path'] ?? '' );
		if ( '' === $ws_path ) {
			return new WP_Error( 'no_workspace', __( 'Tag Manager did not return the new workspace, so nothing was built.', 'psm-cerebro-tag-manager' ) );
		}

		$made = array(
			'triggers'  => array(),
			'tags'      => array(),
			'variables' => array(),
			'kept'      => array(),
			'failed'    => array(),
		);
		$faq  = ! empty( $opts['faq'] );

		$names = array();
		foreach ( self::plan( $ga4_id, $preset, $opts ) as $p ) {
			$names[ $p['kind'] . ':' . $p['event'] ] = $p['name'];
		}

		/* If the new workspace cannot be read, nothing is built: building blind
		   is exactly how doubles get made. */
		$have = self::existing( $ws_path );
		if ( is_wp_error( $have ) ) {
			return new WP_Error( 'read_failed', __( 'The new workspace could not be read, so nothing was added to it in case it would duplicate a tag you already have. Delete the empty Cerebro workspace in Tag Manager and try again.', 'psm-cerebro-tag-manager' ) . ' ' . $have->get_error_message() );
		}
		$have_names = array(
			'tags'      => wp_list_pluck( $have['tags'], 'name' ),
			'triggers'  => wp_list_pluck( $have['triggers'], 'name', 'triggerId' ),
			'variables' => wp_list_pluck( $have['variables'], 'name' ),
		);
		$already    = self::events_already_sent( $have['tags'], $ga4_id );

		if ( isset( $names['tag:'] ) ) {
			if ( self::container_has_google_tag( $have['tags'], $ga4_id ) ) {
				$made['kept'][] = sprintf(
					/* translators: %s: the GA4 measurement ID. */
					__( 'your Google tag for %s', 'psm-cerebro-tag-manager' ),
					$ga4_id
				);
			} elseif ( in_array( $names['tag:'], $have_names['tags'], true ) ) {
				$made['kept'][] = $names['tag:'];
			} else {
				$cfg = self::call(
					$ws_path . '/tags',
					'POST',
					array(
						'name'            => $names['tag:'],
						'type'            => 'gaawc',
						'parameter'       => self::api_params( PSMTM_Recipe::config_params( $ga4_id ) ),
						'firingTriggerId' => array( PSMTM_Recipe::ALL_PAGES ),
					)
				);
				if ( is_wp_error( $cfg ) ) {
					$made['failed'][] = 'GA4 Configuration: ' . $cfg->get_error_message();
				} else {
					$made['tags'][] = $names['tag:'];
				}
			}
		}

		$events = PSMTM_Recipe::build_events( $preset, $faq );
		foreach ( PSMTM_Recipe::params_for_all( $events ) as $param ) {
			$vname = $names[ 'variable:var:' . $param ];
			if ( in_array( $vname, $have_names['variables'], true ) ) {
				$made['kept'][] = $vname;
				continue;
			}
			$var = self::call(
				$ws_path . '/variables',
				'POST',
				array(
					'name'      => $vname,
					'type'      => 'v',
					'parameter' => self::api_params( PSMTM_Recipe::variable_params( $param ) ),
				)
			);
			if ( is_wp_error( $var ) ) {
				$made['failed'][] = 'variable ' . $param . ': ' . $var->get_error_message();
			} else {
				$made['variables'][] = $vname;
			}
		}

		foreach ( $events as $ev ) {
			if ( in_array( $ev, $already, true ) ) {
				$made['kept'][] = sprintf(
					/* translators: %s: the GA4 event name. */
					__( 'your GA4 tag already sending %s', 'psm-cerebro-tag-manager' ),
					$ev
				);
				continue;
			}
			if ( in_array( $names[ 'tag:' . $ev ], $have_names['tags'], true ) ) {
				$made['kept'][] = $names[ 'tag:' . $ev ];
				continue;
			}
			/* A trigger by this name from an earlier build is used again. */
			$trig_id = (string) array_search( $names[ 'trigger:' . $ev ], $have_names['triggers'], true );
			if ( '' !== $trig_id ) {
				$made['kept'][] = $names[ 'trigger:' . $ev ];
			} else {
				$filter = PSMTM_Recipe::event_filter( $ev );
				foreach ( $filter as $i => $f ) {
					$filter[ $i ]['type']      = self::api_enum( $f['type'] ?? 'EQUALS' );
					$filter[ $i ]['parameter'] = self::api_params( $f['parameter'] ?? array() );
				}
				$trig = self::call(
					$ws_path . '/triggers',
					'POST',
					array(
						'name'              => $names[ 'trigger:' . $ev ],
						'type'              => self::api_enum( 'CUSTOM_EVENT' ),
						'customEventFilter' => $filter,
					)
				);
				if ( is_wp_error( $trig ) ) {
					$made['failed'][] = 'trigger ' . $ev . ': ' . $trig->get_error_message();
					continue;
				}
				$trig_id            = (string) ( $trig['triggerId'] ?? '' );
				$made['triggers'][] = $names[ 'trigger:' . $ev ];
			}
			$tag = self::call(
				$ws_path . '/tags',
				'POST',
				array(
					'name'            => $names[ 'tag:' . $ev ],
					'type'            => 'gaawe',
					'parameter'       => self::api_params( PSMTM_Recipe::event_params( $ev, $ga4_id ) ),
					'firingTriggerId' => array( $trig_id ),
				)
			);
			if ( is_wp_error( $tag ) ) {
				$made['failed'][] = 'tag ' . $ev . ': ' . $tag->get_error_message();
				continue;
			}
			$made['tags'][] = $names[ 'tag:' . $ev ];
		}

		$made['workspace'] = $ws_path;
		$made['url']       = 'https://tagmanager.google.com/#/container/' . rawurlencode( $ws_path );
		return $made;
	}

	/* ---- reading what is already there ------------------------------------ */

	/**
	 * Read the published version of a container: the tags visitors' pages run
	 * right now. Read only, only when someone asks, kept a day. Only each tag's
	 * name, type, paused state, event name and measurement ID are kept; a
	 * Custom HTML tag's code has no business in this site's database.
	 *
	 * @param string $container Container resource path.
	 * @return array|WP_Error
	 */
	public static function read_live( $container ) {
		$why = self::blocker();
		if ( '' !== $why ) {
			return new WP_Error( 'not_ready', $why );
		}
		$container = trim( (string) $container );
		if ( ! preg_match( '#^accounts/\d+/containers/\d+$#', $container ) ) {
			return new WP_Error( 'bad_container', __( 'Choose a container first.', 'psm-cerebro-tag-manager' ) );
		}
		$snap = array(
			'container' => $container,
			'public_id' => '',
			'at'        => time(),
			'none'      => false,
			'version'   => '',
			'name'      => '',
			'tags'      => array(),
		);
		$res  = self::call( $container . '/versions:live' );
		if ( is_wp_error( $res ) ) {
			$data = $res->get_error_data();
			/* A container nobody has published has no live version, and Tag
			   Manager answers that with a 404. That is an answer, not a fault. */
			if ( ! is_array( $data ) || 404 !== (int) ( $data['status'] ?? 0 ) ) {
				return $res;
			}
			$snap['none'] = true;
		} else {
			$snap['public_id'] = sanitize_text_field( (string) ( $res['container']['publicId'] ?? '' ) );
			$snap['version']   = sanitize_text_field( (string) ( $res['containerVersionId'] ?? '' ) );
			$snap['name']      = sanitize_text_field( (string) ( $res['name'] ?? '' ) );
			foreach ( (array) ( $res['tag'] ?? array() ) as $t ) {
				$params = array();
				foreach ( (array) ( $t['parameter'] ?? array() ) as $p ) {
					$key = (string) ( $p['key'] ?? '' );
					if ( in_array( $key, array( 'eventName', 'measurementIdOverride', 'tagId', 'measurementId' ), true ) ) {
						$params[] = array(
							'key'   => $key,
							'value' => sanitize_text_field( (string) ( $p['value'] ?? '' ) ),
						);
					}
				}
				$snap['tags'][] = array(
					'name'      => sanitize_text_field( (string) ( $t['name'] ?? '' ) ),
					'type'      => sanitize_key( (string) ( $t['type'] ?? '' ) ),
					'paused'    => ! empty( $t['paused'] ),
					'parameter' => $params,
				);
			}
		}
		$all               = get_transient( self::LIVE );
		$all               = is_array( $all ) ? $all : array();
		$all[ $container ] = $snap;
		set_transient( self::LIVE, $all, DAY_IN_SECONDS );
		return $snap;
	}

	/**
	 * What was last read for a container, or nothing. Never calls Google.
	 *
	 * @param string $container Container resource path.
	 * @return array
	 */
	public static function live_cached( $container ) {
		$all = get_transient( self::LIVE );
		return ( is_array( $all ) && isset( $all[ $container ] ) && is_array( $all[ $container ] ) ) ? $all[ $container ] : array();
	}

	/**
	 * What a live version means for one GA4 property.
	 *
	 * @param array  $snap   From read_live().
	 * @param string $ga4_id Measurement ID.
	 * @return array google, google_ids, events, patterns, others, paused.
	 */
	public static function live_summary( $snap, $ga4_id ) {
		$tags       = (array) ( $snap['tags'] ?? array() );
		$google_ids = array();
		$patterns   = array();
		$others     = array();
		$paused     = 0;
		foreach ( $tags as $t ) {
			if ( ! empty( $t['paused'] ) ) {
				++$paused;
				continue;
			}
			$type = (string) ( $t['type'] ?? '' );
			if ( in_array( $type, array( 'googtag', 'gaawc' ), true ) ) {
				$id = self::param_value( $t, 'tagId' );
				if ( '' === $id ) {
					$id = self::param_value( $t, 'measurementId' );
				}
				if ( '' !== $id ) {
					$google_ids[] = $id;
				}
				continue;
			}
			if ( 'gaawe' === $type ) {
				/* An event name from a variable forwards many events, which no
				   list of names can describe, so it is named on its own. */
				if ( false !== strpos( self::param_value( $t, 'eventName' ), '{{' ) ) {
					$patterns[] = (string) ( $t['name'] ?? '' );
				}
				continue;
			}
			$label            = self::type_label( $type );
			$others[ $label ] = ( $others[ $label ] ?? 0 ) + 1;
		}
		return array(
			'google'     => self::container_has_google_tag( $tags, $ga4_id ),
			'google_ids' => array_values( array_unique( $google_ids ) ),
			'events'     => self::events_already_sent( $tags, $ga4_id ),
			'patterns'   => $patterns,
			'others'     => $others,
			'paused'     => $paused,
		);
	}

	/**
	 * A tag type, in words.
	 *
	 * @param string $type Tag Manager's type key.
	 * @return string
	 */
	private static function type_label( $type ) {
		$labels = array(
			'html'   => __( 'Custom HTML', 'psm-cerebro-tag-manager' ),
			'img'    => __( 'Custom Image', 'psm-cerebro-tag-manager' ),
			'gclidw' => __( 'Conversion Linker', 'psm-cerebro-tag-manager' ),
			'awct'   => __( 'Google Ads conversion', 'psm-cerebro-tag-manager' ),
			'sp'     => __( 'Google Ads remarketing', 'psm-cerebro-tag-manager' ),
			'flc'    => __( 'Floodlight counter', 'psm-cerebro-tag-manager' ),
			'fls'    => __( 'Floodlight sales', 'psm-cerebro-tag-manager' ),
			'ua'     => __( 'Universal Analytics, which Google has retired', 'psm-cerebro-tag-manager' ),
			'baut'   => __( 'Microsoft Ads', 'psm-cerebro-tag-manager' ),
		);
		if ( isset( $labels[ $type ] ) ) {
			return $labels[ $type ];
		}
		return 0 === strpos( $type, 'cvt_' ) ? __( 'template', 'psm-cerebro-tag-manager' ) : __( 'other', 'psm-cerebro-tag-manager' );
	}

	/**
	 * Every tag, trigger and variable in a workspace, following page tokens.
	 *
	 * @param string $ws_path Workspace resource path.
	 * @return array|WP_Error tags, triggers, variables.
	 */
	private static function existing( $ws_path ) {
		$out = array(
			'tags'      => array(),
			'triggers'  => array(),
			'variables' => array(),
		);
		foreach ( array(
			'tags'      => 'tag',
			'triggers'  => 'trigger',
			'variables' => 'variable',
		) as $path => $field ) {
			$token = '';
			for ( $page = 0; $page < 20; $page++ ) {
				$res = self::call( $ws_path . '/' . $path . ( '' === $token ? '' : '?pageToken=' . rawurlencode( $token ) ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				foreach ( (array) ( $res[ $field ] ?? array() ) as $item ) {
					/* Every item gets a text name, so listing names never warns, and
					   a trigger ID that is not a plain value counts as missing, so it
					   can never be used as a key (a PHP 8 TypeError). */
					$item         = (array) $item;
					$item['name'] = self::text( $item['name'] ?? '' );
					if ( isset( $item['triggerId'] ) && ! is_scalar( $item['triggerId'] ) ) {
						unset( $item['triggerId'] );
					}
					$out[ $path ][] = $item;
				}
				$token = (string) ( $res['nextPageToken'] ?? '' );
				if ( '' === $token ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * One plain parameter of a tag, by key.
	 *
	 * @param array  $item Tag as the API returns it.
	 * @param string $key  Parameter key.
	 * @return string
	 */
	private static function param_value( $item, $key ) {
		foreach ( (array) ( $item['parameter'] ?? array() ) as $p ) {
			if ( ( $p['key'] ?? '' ) === $key ) {
				return (string) ( $p['value'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * Does an active Google tag (googtag, or the older gaawc) already load this
	 * measurement ID? A paused tag loads nothing.
	 *
	 * @param array  $tags   Tags as the API returns them.
	 * @param string $ga4_id Measurement ID.
	 * @return bool
	 */
	public static function container_has_google_tag( $tags, $ga4_id ) {
		foreach ( (array) $tags as $t ) {
			if ( ! empty( $t['paused'] ) || ! in_array( $t['type'] ?? '', array( 'googtag', 'gaawc' ), true ) ) {
				continue;
			}
			$id = self::param_value( $t, 'tagId' );
			if ( '' === $id ) {
				$id = self::param_value( $t, 'measurementId' );
			}
			if ( 0 === strcasecmp( trim( $id ), (string) $ga4_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The events active GA4 event tags already send to this property, by name.
	 * Only a literal name counts; a tag sending to another measurement ID is
	 * someone else's property and does not count.
	 *
	 * @param array  $tags   Tags as the API returns them.
	 * @param string $ga4_id Measurement ID.
	 * @return string[]
	 */
	public static function events_already_sent( $tags, $ga4_id ) {
		$out = array();
		foreach ( (array) $tags as $t ) {
			if ( ! empty( $t['paused'] ) || 'gaawe' !== ( $t['type'] ?? '' ) ) {
				continue;
			}
			$ev = trim( self::param_value( $t, 'eventName' ) );
			if ( '' === $ev || false !== strpos( $ev, '{{' ) ) {
				continue;
			}
			$to = trim( self::param_value( $t, 'measurementIdOverride' ) );
			if ( '' !== $to && false === strpos( $to, '{{' ) && 0 !== strcasecmp( $to, (string) $ga4_id ) ) {
				continue;
			}
			$out[] = $ev;
		}
		return array_values( array_unique( $out ) );
	}
}
