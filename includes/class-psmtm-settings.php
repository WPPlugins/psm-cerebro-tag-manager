<?php
/**
 * One option row for everything PSM Cerebro keeps, plus the encryption
 * that protects the Google keys and connection inside it.
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PSMTM_Settings {

	/** The single option row. Uninstall deletes it. */
	const OPTION = 'psmtm_settings';

	/**
	 * Every key the row can hold, with its default.
	 *
	 * credentials and tokens are encrypted JSON blobs, never plain text.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'credentials' => '',
			'tokens'      => '',
			'ga4_id'      => '',
			'gtm_id'      => '',
			'load'        => false,
			'container'   => '',
			'preset'      => 'mixed',
			'faq'         => false,
			'skip_config' => false,
		);
	}

	/**
	 * The settings, with defaults filled in.
	 *
	 * @return array
	 */
	public static function get() {
		$s = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $s ) ? $s : array() );
	}

	/**
	 * Save the settings. Keys this plugin does not know are dropped, so the row
	 * never grows anything uninstall would not recognise.
	 *
	 * @param array $s Settings.
	 */
	public static function save( $s ) {
		$clean = array_intersect_key( array_merge( self::defaults(), (array) $s ), self::defaults() );
		update_option( self::OPTION, $clean, false );
	}

	/**
	 * A GA4 measurement ID in its canonical form, or ''.
	 *
	 * @param string $raw Raw input.
	 * @return string
	 */
	public static function valid_ga4( $raw ) {
		$id = strtoupper( trim( (string) $raw ) );
		return preg_match( '/^G-[A-Z0-9]{4,}$/', $id ) ? $id : '';
	}

	/**
	 * A Tag Manager container ID in its canonical form, or ''. Strict on
	 * purpose: the loader places it inside a script.
	 *
	 * @param string $raw Raw input.
	 * @return string
	 */
	public static function valid_gtm( $raw ) {
		$id = strtoupper( trim( (string) $raw ) );
		return preg_match( '/^GTM-[A-Z0-9]{4,}$/', $id ) ? $id : '';
	}

	/* ---- encryption --------------------------------------------------------- */

	/**
	 * Whether keys and tokens can be stored encrypted on this server. It needs
	 * PHP's OpenSSL extension and its AES 256 CBC cipher.
	 *
	 * @return bool
	 */
	public static function can_encrypt() {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) || ! function_exists( 'openssl_get_cipher_methods' ) ) {
			return false;
		}
		return in_array( 'aes-256-cbc', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true );
	}

	/**
	 * Why nothing can be stored encrypted here, for the person who can fix it.
	 *
	 * @return string
	 */
	public static function no_openssl_message() {
		return __( 'This server\'s PHP is missing the OpenSSL extension, which PSM Cerebro needs to keep your Google keys and connection encrypted, so they cannot be saved here. Ask your host to enable OpenSSL. The container file download works without it.', 'psm-cerebro-tag-manager' );
	}

	/**
	 * Encrypt a string with AES 256 CBC, keyed from this site's auth salt, with
	 * a random IV per blob. Protection at rest for the options table, not a
	 * reason to share database backups.
	 *
	 * @param string $plain Plain text.
	 * @return string base64 of IV and ciphertext, or '' when it cannot.
	 */
	public static function encrypt( $plain ) {
		if ( '' === (string) $plain || ! self::can_encrypt() ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv  = random_bytes( 16 );
		$ct  = openssl_encrypt( (string) $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		return false === $ct ? '' : base64_encode( $iv . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext stored as text, not obfuscation.
	}

	/**
	 * Decrypt a blob made by encrypt().
	 *
	 * @param string $blob Encrypted blob.
	 * @return string Plain text, or '' when it cannot.
	 */
	public static function decrypt( $blob ) {
		if ( '' === (string) $blob || ! self::can_encrypt() ) {
			return '';
		}
		$raw = base64_decode( (string) $blob, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reading back the ciphertext encrypt() stored.
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $out ? '' : $out;
	}

	/**
	 * Decode an encrypted JSON field of the settings.
	 *
	 * @param string $field credentials or tokens.
	 * @return array
	 */
	public static function secret( $field ) {
		$s    = self::get();
		$data = json_decode( self::decrypt( (string) ( $s[ $field ] ?? '' ) ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Encrypt and store a JSON field of the settings. An empty array clears it.
	 *
	 * @param string $field credentials or tokens.
	 * @param array  $data  Data to keep.
	 * @return bool False when it could not be encrypted.
	 */
	public static function set_secret( $field, $data ) {
		$s = self::get();
		if ( empty( $data ) ) {
			$s[ $field ] = '';
			self::save( $s );
			return true;
		}
		$blob = self::encrypt( (string) wp_json_encode( $data ) );
		if ( '' === $blob ) {
			return false;
		}
		$s[ $field ] = $blob;
		self::save( $s );
		return true;
	}
}
