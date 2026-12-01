<?php
/**
 * The Google connection, two ways.
 *
 * Connect Google: the Pods sign in, through the Pods Console app, which Google
 * has verified for this permission. Google's token sign in for apps that keep
 * no secret, so the owner sets up nothing; the pass comes back through
 * planetsocialmarketing.com/pods-connect/, a page that hands it to this
 * dashboard inside the browser and never sends it to a server, and lasts
 * about an hour. Shared with PSM SEO Site Console, line for line.
 *
 * Or bring your own keys: the owner creates an OAuth client in their own
 * Google Cloud project, lists the Tag Manager permission there, and pastes the
 * client ID and secret here, for a connection that renews itself.
 *
 * One permission, tagmanager.edit.containers: create and edit inside a
 * container. NOT tagmanager.publish, deliberately, so "it cannot publish
 * without you" is a fact rather than a promise.
 *
 * Ported from PSM SEO Site Console (PSConsole_GSC_API).
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PSMTM_Google {

	/** Create and edit inside a container. Not publish. */
	const SCOPE = 'https://www.googleapis.com/auth/tagmanager.edit.containers';

	/* The Pods sign in. A client id is public by design; there is no secret
	   anywhere in this flow. */
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- an OAuth client ID, not an address: Google ends every client ID with this suffix, and nothing is ever loaded from it.
	const PODS_CLIENT = '493226643259-cqnhoevblodradg9qkq0ki02uuoiagjg.apps.googleusercontent.com';
	const PODS_RELAY  = 'https://planetsocialmarketing.com/pods-connect/';
	const PODS_AUTH   = 'https://accounts.google.com/o/oauth2/v2/auth';
	const PODS_KEY    = 'psmtm_pods_google';

	/**
	 * Registered from the plugin bootstrap.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'pods_routes' ) );
	}

	/**
	 * What the dashboard script needs to start a Pods sign in and take the
	 * pass back. The endpoints are filterable only so a test site can stand in
	 * a fake Google and a local copy of the sign in page.
	 *
	 * @return array
	 */
	public static function pods_config() {
		$ends = (array) apply_filters(
			'psmtm_pods_connect_endpoints',
			array(
				'auth'  => self::PODS_AUTH,
				'relay' => self::PODS_RELAY,
			)
		);
		return array(
			'clientId' => self::PODS_CLIENT,
			'authUrl'  => esc_url_raw( (string) ( $ends['auth'] ?? self::PODS_AUTH ) ),
			'relay'    => esc_url_raw( (string) ( $ends['relay'] ?? self::PODS_RELAY ) ),
			'scope'    => self::SCOPE,
			'rest'     => esc_url_raw( rest_url( 'psm-cerebro/v1/google/session' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'key'      => 'psmtm_pods_google',
			'button'   => 'psmtm-pods-connect',
			'card'     => 'psmtm-connect',
			'text'     => array(
				'storage' => __( 'This browser would not let the sign in start safely. Allow this site to keep data for the session, then press Connect Google again.', 'psm-cerebro-tag-manager' ),
				'notMine' => __( 'That Google sign in was not started from this dashboard, so it was ignored. Press Connect Google to sign in.', 'psm-cerebro-tag-manager' ),
				'denied'  => __( 'Google was not given access, so nothing changed.', 'psm-cerebro-tag-manager' ),
				'failed'  => __( 'Google did not finish the sign in, so nothing changed. Press Connect Google to try again.', 'psm-cerebro-tag-manager' ),
				'saving'  => __( 'Checking the sign in with Google.', 'psm-cerebro-tag-manager' ),
			),
		);
	}

	/**
	 * The one route the dashboard script hands a Pods pass to. Administrators
	 * only, and the REST nonce makes it this dashboard's own request.
	 */
	public static function pods_routes() {
		register_rest_route(
			'psm-cerebro/v1',
			'/google/session',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'pods_receive' ),
				'args'                => array(
					'access_token' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Take a pass from the dashboard, check with Google that it was made for
	 * the Pods Console app, and keep it encrypted until it runs out. Google's
	 * answer decides how long it lasts and what it may do.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function pods_receive( $r ) {
		if ( ! PSMTM_Settings::can_encrypt() ) {
			return new WP_Error( 'no_openssl', PSMTM_Settings::no_openssl_message(), array( 'status' => 500 ) );
		}
		$token = (string) $r->get_param( 'access_token' );
		if ( ! preg_match( '#^[A-Za-z0-9._~+/=-]{10,4096}$#', $token ) ) {
			return new WP_Error( 'bad_token', __( 'That was not a Google sign in, so nothing was saved.', 'psm-cerebro-tag-manager' ), array( 'status' => 400 ) );
		}
		/* The address form Google documents for checking a token. */
		$res = wp_remote_get( 'https://oauth2.googleapis.com/tokeninfo?access_token=' . rawurlencode( $token ), array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'tokeninfo', __( 'Could not reach Google to check the sign in. Try again in a moment.', 'psm-cerebro-tag-manager' ), array( 'status' => 502 ) );
		}
		$info = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$aud  = is_array( $info ) ? (string) ( $info['aud'] ?? ( $info['azp'] ?? '' ) ) : '';
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || ! hash_equals( self::PODS_CLIENT, $aud ) ) {
			return new WP_Error( 'not_pods', __( 'Google says that sign in was not made for Pods, so it was not saved. Press Connect Google to sign in again.', 'psm-cerebro-tag-manager' ), array( 'status' => 400 ) );
		}
		$life = (int) ( $info['expires_in'] ?? 0 );
		if ( $life < 120 ) {
			return new WP_Error( 'expired', __( 'That Google sign in had already run out. Press Connect Google again.', 'psm-cerebro-tag-manager' ), array( 'status' => 400 ) );
		}
		$life = min( $life, 3600 );
		set_transient(
			self::PODS_KEY,
			PSMTM_Settings::encrypt(
				wp_json_encode(
					array(
						'access_token' => $token,
						'expires'      => time() + $life,
						'scope'        => sanitize_text_field( (string) ( $info['scope'] ?? '' ) ),
					)
				)
			),
			max( 60, $life - 30 )
		);
		delete_transient( 'psmtm_containers' );
		return rest_ensure_response(
			array(
				'ok'    => true,
				'until' => time() + $life,
			)
		);
	}

	/**
	 * The live Pods pass, or null when there is none or under a minute is
	 * left. Nothing renews it: the owner presses Connect Google again.
	 *
	 * @return array|null
	 */
	public static function pods_session() {
		$blob = get_transient( self::PODS_KEY );
		if ( ! is_string( $blob ) || '' === $blob ) {
			return null;
		}
		$t = json_decode( (string) PSMTM_Settings::decrypt( $blob ), true );
		if ( ! is_array( $t ) || empty( $t['access_token'] ) || (int) ( $t['expires'] ?? 0 ) <= time() + 60 ) {
			return null;
		}
		return $t;
	}

	/**
	 * How Google is connected: 'pods', 'own' or ''.
	 *
	 * @return string
	 */
	public static function connected_via() {
		if ( null !== self::pods_session() ) {
			return 'pods';
		}
		$t = PSMTM_Settings::secret( 'tokens' );
		return empty( $t['access_token'] ) ? '' : 'own';
	}

	/**
	 * The redirect address to register on the OAuth client.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin.php?page=psm-cerebro&psmtm_oauth=callback' );
	}

	/**
	 * The saved client ID and secret.
	 *
	 * @return array{client_id?:string,client_secret?:string}
	 */
	public static function credentials() {
		return PSMTM_Settings::secret( 'credentials' );
	}

	/**
	 * Are a client ID and secret on file?
	 *
	 * @return bool
	 */
	public static function has_keys() {
		$c = self::credentials();
		return ! empty( $c['client_id'] ) && ! empty( $c['client_secret'] );
	}

	/**
	 * The consent screen address, or '' until keys are saved.
	 *
	 * @return string
	 */
	public static function auth_url() {
		$c = self::credentials();
		if ( empty( $c['client_id'] ) ) {
			return '';
		}
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
			array(
				'client_id'     => $c['client_id'],
				'redirect_uri'  => self::redirect_uri(),
				'response_type' => 'code',
				'scope'         => self::SCOPE,
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => wp_create_nonce( 'psmtm_oauth' ),
			)
		);
	}

	/**
	 * Exchange the code Google sent back for tokens, and keep them encrypted.
	 * A failure keeps Google's own error code as the WP_Error code, because
	 * that is the only thing that says what to fix.
	 *
	 * @param string $code Authorization code.
	 * @return true|WP_Error
	 */
	public static function exchange_code( $code ) {
		$c = self::credentials();
		if ( empty( $c['client_id'] ) || empty( $c['client_secret'] ) ) {
			return new WP_Error( 'no_keys', __( 'Save your Google OAuth client ID and secret first.', 'psm-cerebro-tag-manager' ) );
		}
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $c['client_id'],
					'client_secret' => $c['client_secret'],
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'network', $res->get_error_message() );
		}
		$tok = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $tok ) || empty( $tok['access_token'] ) ) {
			$err = is_array( $tok ) && isset( $tok['error'] ) ? sanitize_key( (string) $tok['error'] ) : 'no_token';
			$why = is_array( $tok ) && isset( $tok['error_description'] ) ? sanitize_text_field( (string) $tok['error_description'] ) : '';
			return new WP_Error( '' !== $err ? $err : 'no_token', $why );
		}
		$ok = PSMTM_Settings::set_secret(
			'tokens',
			array(
				'access_token'  => (string) $tok['access_token'],
				'refresh_token' => (string) ( $tok['refresh_token'] ?? '' ),
				'expires'       => time() + (int) ( $tok['expires_in'] ?? 3600 ),
				/* What Google GRANTED, which is not always what was asked for:
				   a person can untick a permission on the consent screen. */
				'scope'         => (string) ( $tok['scope'] ?? '' ),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'no_openssl', PSMTM_Settings::no_openssl_message() );
		}
		delete_transient( 'psmtm_containers' );
		return true;
	}

	/**
	 * Is Google connected (tokens on file)?
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::connected_via();
	}

	/**
	 * Did Google end the connection on its side since it was made?
	 *
	 * @return bool
	 */
	public static function is_expired() {
		$t = PSMTM_Settings::secret( 'tokens' );
		return ! empty( $t['expired'] ) && empty( $t['access_token'] );
	}

	/**
	 * What to tell the person when Google ended the connection.
	 *
	 * @return string
	 */
	public static function expired_message() {
		return __( 'Google ended the connection made with your own keys, so press Connect Google again. If it happens every week, your Google Cloud project is still in Testing, where Google ends each sign in after 7 days: on its OAuth consent screen, press Publish app to keep the connection.', 'psm-cerebro-tag-manager' );
	}

	/**
	 * Did Google grant the Tag Manager permission?
	 *
	 * @return bool
	 */
	public static function has_scope() {
		$pods = self::pods_session();
		if ( $pods ) {
			return false !== strpos( (string) ( $pods['scope'] ?? '' ), 'tagmanager.edit.containers' );
		}
		$t = PSMTM_Settings::secret( 'tokens' );
		return false !== strpos( (string) ( $t['scope'] ?? '' ), 'tagmanager.edit.containers' );
	}

	/**
	 * A valid access token, refreshed when the stored one has run out, or ''.
	 *
	 * @return string
	 */
	public static function access_token() {
		$pods = self::pods_session();
		if ( $pods ) {
			return (string) $pods['access_token'];
		}
		$t = PSMTM_Settings::secret( 'tokens' );
		if ( empty( $t['access_token'] ) ) {
			return '';
		}
		if ( (int) ( $t['expires'] ?? 0 ) > time() + 60 ) {
			return (string) $t['access_token'];
		}
		$c = self::credentials();
		if ( empty( $t['refresh_token'] ) || empty( $c['client_id'] ) || empty( $c['client_secret'] ) ) {
			return '';
		}
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'client_id'     => $c['client_id'],
					'client_secret' => $c['client_secret'],
					'refresh_token' => $t['refresh_token'],
					'grant_type'    => 'refresh_token',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return '';
		}
		$new = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $new ) || empty( $new['access_token'] ) ) {
			/* Google ended the grant: revoked in the Google account, or a Cloud
			   project left in Testing, where Google ends every sign in after 7
			   days. The dead tokens go, and a marker stays so the screen can say
			   what happened instead of still showing Connected. */
			if ( is_array( $new ) && 'invalid_grant' === ( $new['error'] ?? '' ) ) {
				PSMTM_Settings::set_secret( 'tokens', array( 'expired' => time() ) );
				delete_transient( 'psmtm_containers' );
			}
			return '';
		}
		$t['access_token'] = (string) $new['access_token'];
		$t['expires']      = time() + (int) ( $new['expires_in'] ?? 3600 );
		/* A refresh names the scopes when they have changed, which is where a
		   permission removed from the Google account later shows up. */
		if ( ! empty( $new['scope'] ) ) {
			$t['scope'] = (string) $new['scope'];
		}
		PSMTM_Settings::set_secret( 'tokens', $t );
		return $t['access_token'];
	}

	/**
	 * Release the Google link and clear the tokens here. The client ID and
	 * secret stay, so Connect Google works again straight away.
	 *
	 * A Pods sign in is only deleted, never revoked: it asks Google for every
	 * permission the account already gave the Pods Console app, and Google
	 * ends that whole grant when any token from it is revoked, which would
	 * also sign out the console and every other site the owner connected with
	 * the same account. It runs out within the hour anyway. Tokens from the
	 * owner's own keys are revoked at Google, best effort.
	 */
	public static function disconnect() {
		delete_transient( self::PODS_KEY );
		self::revoke();
		PSMTM_Settings::set_secret( 'tokens', array() );
		delete_transient( 'psmtm_containers' );
		delete_transient( 'psmtm_live' );
	}

	/**
	 * Ask Google to forget the grant. The outcome is ignored, so a network
	 * hiccup never stops a disconnect or an uninstall.
	 */
	public static function revoke() {
		$t     = PSMTM_Settings::secret( 'tokens' );
		$token = (string) ( $t['refresh_token'] ?? '' );
		if ( '' === $token ) {
			$token = (string) ( $t['access_token'] ?? '' );
		}
		if ( '' === $token ) {
			return;
		}
		wp_remote_post(
			'https://oauth2.googleapis.com/revoke',
			array(
				'timeout'  => 8,
				'blocking' => false,
				'body'     => array( 'token' => $token ),
			)
		);
	}

	/**
	 * A person readable reason for a failed sign in, from Google's error code.
	 *
	 * @param string $code Google's error code, or one of ours.
	 * @return string
	 */
	public static function error_message( $code ) {
		switch ( (string) $code ) {
			case 'access_denied':
				return __( 'Google was not given permission, so nothing changed. Press Connect Google again and approve Tag Manager when asked.', 'psm-cerebro-tag-manager' );
			case 'invalid_scope':
				return __( 'Google refused the sign in because your Cloud project does not list the Tag Manager permission. Add tagmanager.edit.containers on the OAuth consent screen in your project, then connect again.', 'psm-cerebro-tag-manager' );
			case 'redirect_uri_mismatch':
				return sprintf(
					/* translators: %s: the redirect address this site sends. */
					__( 'Google refused the sign in because the redirect address does not match your OAuth client. Add exactly this one under Authorised redirect URIs: %s', 'psm-cerebro-tag-manager' ),
					self::redirect_uri()
				);
			case 'invalid_grant':
				return __( 'That sign in code was already used or has expired, which usually means the page was reloaded. Press Connect Google once more.', 'psm-cerebro-tag-manager' );
			case 'invalid_client':
			case 'unauthorized_client':
				return __( 'Google did not recognise the client ID and secret. Copy both again from your OAuth client and save them.', 'psm-cerebro-tag-manager' );
			case 'bad_state':
				return __( 'The sign in could not be matched to this screen, so it was not trusted. Press Connect Google again from this page.', 'psm-cerebro-tag-manager' );
			case 'no_openssl':
				return PSMTM_Settings::no_openssl_message();
			default:
				return sprintf(
					/* translators: %s: Google's error code. */
					__( 'Google refused the sign in (%s). Check the client ID, the secret and the redirect address, then connect again.', 'psm-cerebro-tag-manager' ),
					'' !== (string) $code ? (string) $code : __( 'no reason given', 'psm-cerebro-tag-manager' )
				);
		}
	}
}
