<?php
/**
 * The admin screen: one page of cards, easiest path first. Card 1 gets the
 * tags as a container file with no Google setup at all. Card 2 is the same
 * tags built straight into the container, behind a drawer, because it needs
 * the owner's own Google keys. Then the code the site sends, and the
 * optional loader.
 *
 * Every action is its own form with its own nonce, checked together with the
 * capability before anything happens. Messages go through the settings error
 * API and are printed at the top of the page.
 *
 * @package PSMTagManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PSMTM_Admin {

	const SLUG = 'psm-cerebro';

	/** The dry run from this request, or null. */
	private static $preview = null;

	/** The build result from this request, or null. */
	private static $built = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'callback' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PSMTM_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The menu entry.
	 */
	public static function menu() {
		add_menu_page(
			__( 'PSM Cerebro', 'psm-cerebro-tag-manager' ),
			__( 'PSM Cerebro', 'psm-cerebro-tag-manager' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-tag',
			81
		);
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'psm-cerebro-tag-manager' ) . '</a>' );
		return $links;
	}

	/**
	 * The stylesheet, on this screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'psmtm-admin', PSMTM_URL . 'assets/admin.css', array(), PSMTM_VERSION );
		/* Connect Google with no keys: the shared Pods Connect script and this
		   plugin's settings for it. It also takes the pass back when the Pods
		   sign in page returns here. */
		wp_enqueue_script( 'psmtm-connect', PSMTM_URL . 'assets/pods-connect.js', array(), PSMTM_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( 'psmtm-connect', 'window.PodsConnect&&window.PodsConnect.init(' . wp_json_encode( PSMTM_Google::pods_config() ) . ');' );
	}

	/**
	 * The page's own address, with optional query arguments.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/* ---- Google's redirect back ------------------------------------------- */

	/**
	 * Google sends the person back here with a code, or with an error. The
	 * state carries a nonce made for this screen, so a code that did not start
	 * here is not trusted. Every outcome redirects, so a reload never replays
	 * a used code.
	 */
	public static function callback() {
		if ( ! isset( $_GET['page'], $_GET['psmtm_oauth'] ) || self::SLUG !== $_GET['page'] || 'callback' !== $_GET['psmtm_oauth'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the state parameter carries the nonce, verified below before the code is used.
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce itself, verified on the next line.
		if ( ! wp_verify_nonce( $state, 'psmtm_oauth' ) ) {
			wp_safe_redirect( self::url( array( 'psmtm_err' => 'bad_state' ) ) );
			exit;
		}
		if ( isset( $_GET['error'] ) ) {
			wp_safe_redirect( self::url( array( 'psmtm_err' => sanitize_key( wp_unslash( $_GET['error'] ) ) ) ) );
			exit;
		}
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		if ( '' === $code ) {
			wp_safe_redirect( self::url( array( 'psmtm_err' => 'no_token' ) ) );
			exit;
		}
		$r = PSMTM_Google::exchange_code( $code );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( self::url( array( 'psmtm_err' => sanitize_key( $r->get_error_code() ) ) ) );
			exit;
		}
		wp_safe_redirect( self::url( array( 'psmtm_msg' => 'connected' ) ) );
		exit;
	}

	/* ---- the forms --------------------------------------------------------- */

	/**
	 * Keep the choices from card 1: the GA4 ID, the kind of site and the two
	 * options. Takes values already read and sanitized by the caller, which
	 * checked the capability and the nonce first.
	 *
	 * @param array  $s       Settings.
	 * @param string $raw_ga4 GA4 measurement ID as typed.
	 * @param string $preset  Kind of site key.
	 * @param bool   $faq     Measure FAQ opens.
	 * @param bool   $skip    Build no configuration tag.
	 * @return array|WP_Error The saved settings, or why nothing was saved.
	 */
	private static function apply_site( $s, $raw_ga4, $preset, $faq, $skip ) {
		$ga4 = PSMTM_Settings::valid_ga4( $raw_ga4 );
		if ( '' !== $raw_ga4 && '' === $ga4 ) {
			return new WP_Error( 'ga4', __( 'That does not look like a GA4 measurement ID. It starts with G- and is in GA4 under Admin, Data streams.', 'psm-cerebro-tag-manager' ) );
		}
		$s['ga4_id']      = $ga4;
		$s['preset']      = PSMTM_Recipe::preset_key( $preset );
		$s['faq']         = (bool) $faq;
		$s['skip_config'] = (bool) $skip;
		PSMTM_Settings::save( $s );
		return $s;
	}

	/**
	 * Send the container file and stop. The same recipe the builder uses, for
	 * importing by hand with Merge. Nothing goes to Google.
	 *
	 * @param array $s Settings, with a valid GA4 ID.
	 */
	private static function send_file( $s ) {
		$ga4    = PSMTM_Settings::valid_ga4( $s['ga4_id'] );
		$recipe = PSMTM_Recipe::recipe(
			$ga4,
			$s['preset'],
			array(
				'faq'         => ! empty( $s['faq'] ),
				'skip_config' => ! empty( $s['skip_config'] ),
			)
		);
		$name   = 'psm-cerebro-' . PSMTM_Recipe::preset_key( $s['preset'] ) . '-' . strtolower( $ga4 ) . '.json';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo wp_json_encode( $recipe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * One handler for every form on the page. Capability and nonce first,
	 * always both.
	 */
	public static function handle() {
		if ( empty( $_POST['psmtm_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only routing: is this one of our forms at all. check_admin_referer() runs before anything is read or changed.
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'psmtm_admin' );
		$form = sanitize_key( wp_unslash( $_POST['psmtm_form'] ) );
		$s    = PSMTM_Settings::get();

		if ( 'site' === $form ) {
			$raw_ga4 = isset( $_POST['ga4_id'] ) ? sanitize_text_field( wp_unslash( $_POST['ga4_id'] ) ) : '';
			$preset  = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
			$s       = self::apply_site( $s, $raw_ga4, $preset, ! empty( $_POST['faq'] ), ! empty( $_POST['skip_config'] ) );
			if ( is_wp_error( $s ) ) {
				add_settings_error( 'psmtm', 'ga4', $s->get_error_message() );
				return;
			}
			if ( ! empty( $_POST['psmtm_download'] ) ) {
				if ( '' === PSMTM_Settings::valid_ga4( $s['ga4_id'] ) ) {
					add_settings_error( 'psmtm', 'ga4', __( 'Enter your GA4 measurement ID first. It starts with G- and is in GA4 under Admin, Data streams.', 'psm-cerebro-tag-manager' ) );
					return;
				}
				self::send_file( $s );
			}
			if ( ! empty( $_POST['psmtm_preview'] ) ) {
				self::$preview = PSMTM_GTM_API::preview(
					$s['ga4_id'],
					$s['preset'],
					array(
						'faq'         => ! empty( $s['faq'] ),
						'skip_config' => ! empty( $s['skip_config'] ),
						'live'        => PSMTM_GTM_API::live_cached( $s['container'] ),
					)
				);
				return;
			}
			add_settings_error( 'psmtm', 'site', __( 'Saved.', 'psm-cerebro-tag-manager' ), 'success' );
			return;
		}

		if ( 'keys' === $form ) {
			if ( ! PSMTM_Settings::can_encrypt() ) {
				add_settings_error( 'psmtm', 'keys', PSMTM_Settings::no_openssl_message() );
				return;
			}
			$old    = PSMTM_Google::credentials();
			$id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
			$secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';
			if ( '' === $secret && ! empty( $old['client_secret'] ) && $id === ( $old['client_id'] ?? '' ) ) {
				$secret = $old['client_secret'];
			}
			if ( '' === $id || '' === $secret ) {
				add_settings_error( 'psmtm', 'keys', __( 'Both the client ID and the client secret are needed.', 'psm-cerebro-tag-manager' ) );
				return;
			}
			/* A new client cannot use tokens another client issued. */
			if ( $id !== ( $old['client_id'] ?? '' ) && PSMTM_Google::is_connected() ) {
				PSMTM_Google::disconnect();
			}
			PSMTM_Settings::set_secret(
				'credentials',
				array(
					'client_id'     => $id,
					'client_secret' => $secret,
				)
			);
			add_settings_error( 'psmtm', 'keys', __( 'Keys saved, encrypted. Now press Connect Google.', 'psm-cerebro-tag-manager' ), 'success' );
			return;
		}

		if ( 'disconnect' === $form ) {
			$was = PSMTM_Google::connected_via();
			PSMTM_Google::disconnect();
			if ( 'pods' === $was ) {
				add_settings_error( 'psmtm', 'disconnect', __( 'Disconnected. The Google sign in was deleted from this site. Your other Pods sign ins stay as they are.', 'psm-cerebro-tag-manager' ), 'success' );
			} else {
				add_settings_error( 'psmtm', 'disconnect', __( 'Disconnected. Google was asked to forget the permission, and the connection was cleared here. Your keys are kept.', 'psm-cerebro-tag-manager' ), 'success' );
			}
			return;
		}

		if ( 'setup' === $form ) {
			if ( ! empty( $_POST['psmtm_refresh'] ) ) {
				$list = PSMTM_GTM_API::containers( true );
				if ( is_wp_error( $list ) ) {
					add_settings_error( 'psmtm', 'containers', esc_html( $list->get_error_message() ) );
				} else {
					add_settings_error( 'psmtm', 'containers', __( 'The container list was read again.', 'psm-cerebro-tag-manager' ), 'success' );
				}
				return;
			}
			$container = isset( $_POST['container'] ) ? sanitize_text_field( wp_unslash( $_POST['container'] ) ) : '';
			if ( '' !== $container && ! preg_match( '#^accounts/\d+/containers/\d+$#', $container ) ) {
				$container = '';
			}
			$s['container'] = $container;
			PSMTM_Settings::save( $s );
			add_settings_error( 'psmtm', 'setup', __( 'Saved.', 'psm-cerebro-tag-manager' ), 'success' );
			return;
		}

		if ( 'live' === $form ) {
			$snap = PSMTM_GTM_API::read_live( $s['container'] );
			if ( is_wp_error( $snap ) ) {
				add_settings_error( 'psmtm', 'live', esc_html( $snap->get_error_message() ) );
			} elseif ( ! empty( $snap['none'] ) ) {
				add_settings_error( 'psmtm', 'live', __( 'Nothing has been published in that container yet, so nothing is live.', 'psm-cerebro-tag-manager' ), 'info' );
			} else {
				/* With a Google tag for this ID already live, a configuration
				   tag would count every page view twice, so the build option
				   follows what was just learned. */
				if ( '' !== $s['ga4_id'] && PSMTM_GTM_API::live_summary( $snap, $s['ga4_id'] )['google'] ) {
					$s['skip_config'] = true;
					PSMTM_Settings::save( $s );
				}
				add_settings_error(
					'psmtm',
					'live',
					esc_html(
						sprintf(
							/* translators: 1: container version; 2: container ID; 3: how many tags are live. */
							_n( 'Read version %1$s of %2$s: %3$d live tag.', 'Read version %1$s of %2$s: %3$d live tags.', count( $snap['tags'] ), 'psm-cerebro-tag-manager' ),
							$snap['version'],
							$snap['public_id'],
							count( $snap['tags'] )
						)
					),
					'success'
				);
			}
			return;
		}

		if ( 'build' === $form ) {
			/* The build uses what card 1 saved, the same choices the file
			   download uses, so both ways give the same tags. */
			$built = PSMTM_GTM_API::build(
				$s['container'],
				$s['ga4_id'],
				$s['preset'],
				array(
					'faq'         => ! empty( $s['faq'] ),
					'skip_config' => ! empty( $s['skip_config'] ),
				)
			);
			if ( is_wp_error( $built ) ) {
				add_settings_error( 'psmtm', 'build', esc_html( $built->get_error_message() ) );
			} else {
				self::$built = $built;
			}
			return;
		}

		if ( 'loader' === $form ) {
			$raw_gtm = isset( $_POST['gtm_id'] ) ? sanitize_text_field( wp_unslash( $_POST['gtm_id'] ) ) : '';
			$gtm     = PSMTM_Settings::valid_gtm( $raw_gtm );
			if ( '' !== $raw_gtm && '' === $gtm ) {
				add_settings_error( 'psmtm', 'gtm', __( 'A container ID starts with GTM- and is shown at the top of Tag Manager.', 'psm-cerebro-tag-manager' ) );
				return;
			}
			$s['gtm_id'] = $gtm;
			$s['load']   = ! empty( $_POST['load'] ) && '' !== $gtm;
			PSMTM_Settings::save( $s );
			add_settings_error( 'psmtm', 'loader', $s['load'] ? __( 'Saved. The container now loads on every page of this site.', 'psm-cerebro-tag-manager' ) : __( 'Saved. This plugin does not load a container on your pages.', 'psm-cerebro-tag-manager' ), 'success' );
		}
	}

	/* ---- the screen -------------------------------------------------------- */

	/**
	 * A card's opening, with its state pill.
	 *
	 * @param string $title Card title.
	 * @param string $state Pill text, or ''.
	 * @param string $tone  ok, warn or off.
	 */
	private static function card_start( $title, $state = '', $tone = 'off' ) {
		echo '<section class="psmtm-card"><header class="psmtm-card-head"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $state ) {
			echo '<span class="psmtm-pill psmtm-' . esc_attr( $tone ) . '">' . esc_html( $state ) . '</span>';
		}
		echo '</header>';
	}

	/**
	 * Hidden fields every form carries.
	 *
	 * @param string $form Form name.
	 */
	private static function form_fields( $form ) {
		echo '<input type="hidden" name="psmtm_form" value="' . esc_attr( $form ) . '">';
		wp_nonce_field( 'psmtm_admin' );
	}

	/**
	 * The code a site sends for one event, matching exactly what the tags
	 * forward. Example values, to be replaced with real ones.
	 *
	 * @param string $ev Event name.
	 * @return string
	 */
	private static function snippet( $ev ) {
		if ( in_array( $ev, PSMTM_Recipe::ECOMMERCE, true ) ) {
			$extra = array(
				'purchase'         => "    transaction_id: \"T_12345\",\n",
				'add_payment_info' => "    payment_type: \"Credit card\",\n",
			);
			return "dataLayer.push({ ecommerce: null });  // clears the last one first\n"
				. "dataLayer.push({\n  event: \"" . $ev . "\",\n  ecommerce: {\n" . ( $extra[ $ev ] ?? '' )
				. "    currency: \"USD\",\n    value: 30.00,\n"
				. "    items: [{ item_id: \"SKU_123\", item_name: \"Example product\", price: 30.00, quantity: 1 }]\n  }\n});";
		}
		$examples = array(
			'sign_up'        => array( 'method' => '"email"' ),
			'login'          => array( 'method' => '"email"' ),
			'search'         => array( 'search_term' => '"what they typed"' ),
			'select_content' => array(
				'content_type' => '"faq"',
				'content_id'   => '"The question they opened"',
			),
			'share'          => array(
				'method'       => '"copy link"',
				'content_type' => '"article"',
				'item_id'      => '"the-page-slug"',
			),
			'file_download'  => array(
				'file_name'      => '"guide.pdf"',
				'file_extension' => '"pdf"',
				'link_url'       => '"https://example.com/guide.pdf"',
			),
		);
		$lines    = array( '  event: "' . $ev . '"' );
		foreach ( $examples[ $ev ] ?? array() as $k => $v ) {
			$lines[] = '  ' . $k . ': ' . $v;
		}
		return "dataLayer.push({\n" . implode( ",\n", $lines ) . "\n});";
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = PSMTM_Settings::get();
		$keys    = PSMTM_Google::has_keys();
		$conn    = PSMTM_Google::is_connected();
		$expired = ! $conn && PSMTM_Google::is_expired();
		$scope   = $conn && PSMTM_Google::has_scope();
		$blocker = PSMTM_GTM_API::blocker();
		$presets = PSMTM_Recipe::presets();
		$preset  = PSMTM_Recipe::preset_key( $s['preset'] );
		$ga4     = PSMTM_Settings::valid_ga4( $s['ga4_id'] );
		$creds   = PSMTM_Google::credentials();

		/* Messages carried across Google's redirect, by code only. */
		if ( isset( $_GET['psmtm_msg'] ) && 'connected' === $_GET['psmtm_msg'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a fixed message chosen by a fixed code; nothing is changed.
			add_settings_error( 'psmtm', 'connected', __( 'Google is connected. Pick your container in card 2.', 'psm-cerebro-tag-manager' ), 'success' );
		}
		if ( isset( $_GET['psmtm_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a fixed message chosen by a sanitized code; nothing is changed.
			add_settings_error( 'psmtm', 'oauth', esc_html( PSMTM_Google::error_message( sanitize_key( wp_unslash( $_GET['psmtm_err'] ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
		}
		?>
		<div class="wrap psmtm">
			<h1><?php esc_html_e( 'PSM Cerebro', 'psm-cerebro-tag-manager' ); ?></h1>
			<p class="psmtm-lead"><?php esc_html_e( 'GA4 event tags for Google Tag Manager, two ways. Download them as one file and import it, with no Google setup at all, or press Connect Google and let PSM Cerebro build them in a new workspace of your container after reading what is already live. Either way, nothing reaches your visitors until you press Publish yourself.', 'psm-cerebro-tag-manager' ); ?></p>
			<?php settings_errors( 'psmtm' ); ?>

			<?php
			/* ---- 1. The tags as a file: no Google keys ---- */
			$ga4_elsewhere = PSMTM_Loader::ga4_loaded_by();
			self::card_start( __( '1. Get your tags', 'psm-cerebro-tag-manager' ), '' !== $ga4 ? __( 'Ready', 'psm-cerebro-tag-manager' ) : __( 'Needs your GA4 ID', 'psm-cerebro-tag-manager' ), '' !== $ga4 ? 'ok' : 'off' );
			?>
			<p><?php esc_html_e( 'Pick your kind of site and download the tags as one container file. It needs no Google keys and sends nothing to Google.', 'psm-cerebro-tag-manager' ); ?></p>
			<form method="post">
				<?php self::form_fields( 'site' ); ?>
				<div class="psmtm-grid">
					<label><?php esc_html_e( 'GA4 measurement ID', 'psm-cerebro-tag-manager' ); ?>
						<input type="text" name="ga4_id" class="regular-text" placeholder="G-XXXXXXXXXX" value="<?php echo esc_attr( $s['ga4_id'] ); ?>">
					</label>
					<p class="psmtm-note"><?php esc_html_e( 'It starts with G- and is in GA4 under Admin, Data streams.', 'psm-cerebro-tag-manager' ); ?></p>
				</div>
				<fieldset class="psmtm-presets">
					<legend><?php esc_html_e( 'What kind of site is this?', 'psm-cerebro-tag-manager' ); ?></legend>
					<?php foreach ( $presets as $key => $p ) : ?>
						<label class="psmtm-preset">
							<input type="radio" name="preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( $preset, $key ); ?>>
							<strong><?php echo esc_html( $p['label'] ); ?></strong>
							<span><?php echo esc_html( $p['why'] ); ?></span>
							<code><?php echo esc_html( implode( ', ', $p['events'] ) ); ?></code>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<label class="psmtm-check"><input type="checkbox" name="faq" value="1" <?php checked( ! empty( $s['faq'] ) ); ?>> <?php esc_html_e( 'Measure FAQ and drop down opens (this plugin adds a small script to your pages that sends select_content)', 'psm-cerebro-tag-manager' ); ?></label>
				<label class="psmtm-check"><input type="checkbox" name="skip_config" value="1" <?php checked( ! empty( $s['skip_config'] ) ); ?>> <?php esc_html_e( 'GA4 already loads on this site another way, so build no configuration tag', 'psm-cerebro-tag-manager' ); ?></label>
				<?php if ( '' !== $ga4_elsewhere ) : ?>
					<p class="psmtm-warn">
						<?php
						/* translators: %s: the plugin that loads GA4. */
						echo esc_html( sprintf( __( '%s already places GA4 on this site. Tick the box above, or every page view counts twice.', 'psm-cerebro-tag-manager' ), $ga4_elsewhere ) );
						?>
					</p>
				<?php endif; ?>
				<p class="psmtm-actions">
					<button type="submit" class="button button-primary" name="psmtm_download" value="1"><?php esc_html_e( 'Download the container file', 'psm-cerebro-tag-manager' ); ?></button>
					<button type="submit" class="button" name="psmtm_preview" value="1"><?php esc_html_e( 'Show me what it would build', 'psm-cerebro-tag-manager' ); ?></button>
					<button type="submit" class="button" name="psmtm_save" value="1"><?php esc_html_e( 'Save my choices', 'psm-cerebro-tag-manager' ); ?></button>
				</p>
			</form>
			<?php if ( is_array( self::$preview ) ) : ?>
				<div class="psmtm-result">
					<p><strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: tags; 2: triggers; 3: variables. */
								__( 'A build would create %1$d tags, %2$d triggers and %3$d variables. Nothing was sent to Google.', 'psm-cerebro-tag-manager' ),
								(int) self::$preview['tags'],
								(int) self::$preview['triggers'],
								(int) self::$preview['variables']
							)
						);
						?>
					</strong></p>
					<ul class="psmtm-plan">
						<?php foreach ( self::$preview['plan'] as $p ) : ?>
							<li><span class="psmtm-kind"><?php echo esc_html( $p['kind'] ); ?></span> <code><?php echo esc_html( $p['name'] ); ?></code> <?php echo esc_html( $p['note'] ); ?></li>
						<?php endforeach; ?>
					</ul>
					<ul class="psmtm-warnings">
						<?php foreach ( self::$preview['warnings'] as $w ) : ?>
							<li><?php echo esc_html( $w ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<p><strong><?php esc_html_e( 'Then import it:', 'psm-cerebro-tag-manager' ); ?></strong></p>
			<ol class="psmtm-steps">
				<li><?php esc_html_e( 'In Tag Manager, go to Admin and choose Export Container. Keep that file: it is your way back.', 'psm-cerebro-tag-manager' ); ?></li>
				<li><?php esc_html_e( 'Choose Import Container, pick the downloaded file, and choose a new workspace.', 'psm-cerebro-tag-manager' ); ?></li>
				<li><?php esc_html_e( 'Choose Merge, then Rename conflicting tags, triggers and variables. Never Overwrite.', 'psm-cerebro-tag-manager' ); ?></li>
				<li><?php esc_html_e( 'Preview with your site, then publish when you are happy.', 'psm-cerebro-tag-manager' ); ?></li>
			</ol>
			</section>

			<?php
			/* ---- 2. Built in the container: Connect Google, or own keys ---- */
			$via  = PSMTM_Google::connected_via();
			$pods = PSMTM_Google::pods_session();
			if ( $scope ) {
				self::card_start( __( '2. Or build them in your container', 'psm-cerebro-tag-manager' ), 'pods' === $via ? __( 'Signed in', 'psm-cerebro-tag-manager' ) : __( 'Connected', 'psm-cerebro-tag-manager' ), 'ok' );
			} elseif ( $expired ) {
				self::card_start( __( '2. Or build them in your container', 'psm-cerebro-tag-manager' ), __( 'Sign in expired', 'psm-cerebro-tag-manager' ), 'warn' );
			} elseif ( $conn ) {
				self::card_start( __( '2. Or build them in your container', 'psm-cerebro-tag-manager' ), __( 'Connected without Tag Manager', 'psm-cerebro-tag-manager' ), 'warn' );
			} elseif ( $keys ) {
				self::card_start( __( '2. Or build them in your container', 'psm-cerebro-tag-manager' ), __( 'Keys saved', 'psm-cerebro-tag-manager' ), 'warn' );
			} else {
				self::card_start( __( '2. Or build them in your container', 'psm-cerebro-tag-manager' ), __( 'Optional', 'psm-cerebro-tag-manager' ), 'off' );
			}
			$open_drawer = $keys || $conn || $expired;
			?>
			<p><?php esc_html_e( 'Instead of importing the file, PSM Cerebro can read what is live in your container and build only what is missing, in a new workspace. Connect Google signs you in through the Pods Console app, which Google has verified, so there is nothing to set up. The sign in lasts about an hour.', 'psm-cerebro-tag-manager' ); ?></p>
			<div id="psmtm-connect" class="psmtm-actions">
				<?php if ( 'own' !== $via ) : ?>
					<button type="button" id="psmtm-pods-connect" class="button button-primary"><?php echo 'pods' === $via ? esc_html__( 'Sign in again', 'psm-cerebro-tag-manager' ) : esc_html__( 'Connect Google', 'psm-cerebro-tag-manager' ); ?></button>
				<?php endif; ?>
				<?php if ( $pods ) : ?>
					<span class="psmtm-note">
						<?php
						printf(
							/* translators: %s: the time the Google sign in runs out, in the site's time format. */
							esc_html__( 'Signed in until %s.', 'psm-cerebro-tag-manager' ),
							esc_html( wp_date( (string) get_option( 'time_format', 'g:i a' ), (int) $pods['expires'] ) )
						);
						?>
					</span>
				<?php endif; ?>
			</div>
			<?php if ( $expired ) : ?>
				<p class="psmtm-warn"><?php echo esc_html( PSMTM_Google::expired_message() ); ?></p>
			<?php endif; ?>
			<details class="psmtm-drawer"<?php echo $open_drawer ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'Build, or use your own Google keys', 'psm-cerebro-tag-manager' ); ?></summary>

				<h3><?php esc_html_e( 'Or use your own Google keys', 'psm-cerebro-tag-manager' ); ?></h3>
				<p class="psmtm-note"><?php esc_html_e( 'For a connection that renews itself instead of lasting an hour, use an OAuth client from your own Google Cloud project.', 'psm-cerebro-tag-manager' ); ?></p>
				<?php if ( ! PSMTM_Settings::can_encrypt() ) : ?>
					<p class="psmtm-warn"><?php echo esc_html( PSMTM_Settings::no_openssl_message() ); ?></p>
				<?php endif; ?>
				<form method="post" class="psmtm-grid">
					<?php self::form_fields( 'keys' ); ?>
					<label><?php esc_html_e( 'Client ID', 'psm-cerebro-tag-manager' ); ?>
						<input type="text" name="client_id" class="regular-text" autocomplete="off" value="<?php echo esc_attr( (string) ( $creds['client_id'] ?? '' ) ); ?>">
					</label>
					<label><?php esc_html_e( 'Client secret', 'psm-cerebro-tag-manager' ); ?>
						<input type="password" name="client_secret" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( ! empty( $creds['client_secret'] ) ? __( 'Saved. Leave empty to keep it.', 'psm-cerebro-tag-manager' ) : '' ); ?>">
					</label>
					<p><button type="submit" class="button"><?php esc_html_e( 'Save keys', 'psm-cerebro-tag-manager' ); ?></button></p>
				</form>
				<p class="psmtm-actions">
					<?php if ( $keys ) : ?>
						<a class="button" href="<?php echo esc_url( PSMTM_Google::auth_url() ); ?>"><?php echo 'own' === $via ? esc_html__( 'Connect again with your own keys', 'psm-cerebro-tag-manager' ) : esc_html__( 'Connect with your own keys', 'psm-cerebro-tag-manager' ); ?></a>
					<?php endif; ?>
				</p>
				<?php if ( $conn ) : ?>
					<form method="post">
						<?php self::form_fields( 'disconnect' ); ?>
						<button type="submit" class="button-link psmtm-danger"><?php esc_html_e( 'Disconnect Google', 'psm-cerebro-tag-manager' ); ?></button>
					</form>
					<?php if ( 'pods' === $via ) : ?>
						<p class="psmtm-note">
							<?php
							printf(
								/* translators: %s: a link to the third party access page of the Google Account. */
								esc_html__( 'Disconnect deletes the sign in from this site only, and it runs out within the hour anyway. To take the Pods Console app off your Google account everywhere, remove it on your %s page.', 'psm-cerebro-tag-manager' ),
								'<a href="https://myaccount.google.com/connections" target="_blank" rel="noopener">' . esc_html__( 'Google Account third party access', 'psm-cerebro-tag-manager' ) . '</a>'
							);
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
				<details class="psmtm-why">
					<summary><?php esc_html_e( 'How to get your keys', 'psm-cerebro-tag-manager' ); ?></summary>
					<ol>
						<li>
							<?php
							printf(
								/* translators: %s: a link to the Google Cloud console. */
								esc_html__( 'In the %s, create a project or open one you own.', 'psm-cerebro-tag-manager' ),
								'<a href="https://console.cloud.google.com/" target="_blank" rel="noopener">' . esc_html__( 'Google Cloud console', 'psm-cerebro-tag-manager' ) . '</a>'
							);
							?>
						</li>
						<li><?php esc_html_e( 'Under APIs and services, enable the Tag Manager API.', 'psm-cerebro-tag-manager' ); ?></li>
						<li><?php esc_html_e( 'On the OAuth consent screen (called Google Auth Platform in newer consoles), fill in the app name and your email, choose External, and under Data Access add the scope tagmanager.edit.containers. Nothing here asks for permission to publish.', 'psm-cerebro-tag-manager' ); ?></li>
						<li><?php esc_html_e( 'Under Audience, press Publish app. A project left in Testing works too, but Google ends its sign in every 7 days. Because the app is your own and unverified, Google shows a warning when you connect: choose Advanced, then continue to your app.', 'psm-cerebro-tag-manager' ); ?></li>
						<li><?php esc_html_e( 'Under Clients, or Credentials, create an OAuth client ID of type Web application, and add this exact address under Authorised redirect URIs:', 'psm-cerebro-tag-manager' ); ?><br><code><?php echo esc_html( PSMTM_Google::redirect_uri() ); ?></code></li>
						<li><?php esc_html_e( 'Copy the client ID and secret into the fields above, save, and press Connect with your own keys.', 'psm-cerebro-tag-manager' ); ?></li>
					</ol>
				</details>

				<?php
				$containers = array();
				$list_error = '';
				if ( '' === $blocker ) {
					$list = PSMTM_GTM_API::containers();
					if ( is_wp_error( $list ) ) {
						$list_error = $list->get_error_message();
					} else {
						$containers = $list;
					}
				}
				$ready_two = '' !== $ga4 && '' !== $s['container'];
				?>
				<h3><?php esc_html_e( 'Your container', 'psm-cerebro-tag-manager' ); ?></h3>
				<form method="post" class="psmtm-grid">
					<?php self::form_fields( 'setup' ); ?>
					<label><?php esc_html_e( 'Container', 'psm-cerebro-tag-manager' ); ?>
						<?php if ( '' !== $blocker ) : ?>
							<span class="psmtm-note"><?php echo esc_html( $blocker ); ?></span>
						<?php elseif ( '' !== $list_error ) : ?>
							<span class="psmtm-warn"><?php echo esc_html( $list_error ); ?></span>
						<?php elseif ( ! $containers ) : ?>
							<span class="psmtm-note"><?php esc_html_e( 'This Google account cannot edit any web container yet.', 'psm-cerebro-tag-manager' ); ?></span>
						<?php else : ?>
							<select name="container">
								<option value=""><?php esc_html_e( 'Choose a container', 'psm-cerebro-tag-manager' ); ?></option>
								<?php foreach ( $containers as $c ) : ?>
									<option value="<?php echo esc_attr( $c['path'] ); ?>" <?php selected( $s['container'], $c['path'] ); ?>><?php echo esc_html( $c['account'] . ' / ' . $c['name'] . ' (' . $c['public_id'] . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php endif; ?>
					</label>
					<?php if ( '' === $blocker ) : ?>
						<p>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'psm-cerebro-tag-manager' ); ?></button>
							<button type="submit" class="button" name="psmtm_refresh" value="1"><?php esc_html_e( 'Read the list again', 'psm-cerebro-tag-manager' ); ?></button>
						</p>
					<?php endif; ?>
				</form>
				<?php
				$live = '' !== $s['container'] ? PSMTM_GTM_API::live_cached( $s['container'] ) : array();
				if ( '' === $blocker && '' !== $s['container'] ) :
					?>
					<form method="post">
						<?php self::form_fields( 'live' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Read what is live', 'psm-cerebro-tag-manager' ); ?></button>
						<span class="psmtm-note"><?php esc_html_e( 'Reads the published version only. It changes nothing.', 'psm-cerebro-tag-manager' ); ?></span>
					</form>
					<?php
				endif;
				if ( $live && empty( $live['none'] ) && '' !== $ga4 ) :
					$sum = PSMTM_GTM_API::live_summary( $live, $ga4 );
					?>
					<ul class="psmtm-facts">
						<li>
							<?php
							echo esc_html(
								$sum['google']
									/* translators: %s: the GA4 measurement ID. */
									? sprintf( __( 'A Google tag for %s is already live, so a build adds no configuration tag.', 'psm-cerebro-tag-manager' ), $ga4 )
									/* translators: %s: the GA4 measurement ID. */
									: sprintf( __( 'No live Google tag loads %s yet, so a build adds one.', 'psm-cerebro-tag-manager' ), $ga4 )
							);
							?>
						</li>
						<li>
							<?php
							echo esc_html(
								$sum['events']
									/* translators: %s: comma separated event names. */
									? sprintf( __( 'Events your tags already send: %s. A build leaves these alone.', 'psm-cerebro-tag-manager' ), implode( ', ', $sum['events'] ) )
									: __( 'No live GA4 event tags send to this property yet.', 'psm-cerebro-tag-manager' )
							);
							?>
						</li>
						<?php if ( $sum['others'] ) : ?>
							<li>
								<?php
								$parts = array();
								foreach ( $sum['others'] as $label => $n ) {
									$parts[] = $label . ' (' . (int) $n . ')';
								}
								/* translators: %s: comma separated tag types with counts. */
								echo esc_html( sprintf( __( 'Other live tags: %s.', 'psm-cerebro-tag-manager' ), implode( ', ', $parts ) ) );
								?>
							</li>
						<?php endif; ?>
						<?php if ( $sum['paused'] ) : ?>
							<li>
								<?php
								/* translators: %d: how many tags are paused. */
								echo esc_html( sprintf( _n( '%d paused tag, which loads nothing.', '%d paused tags, which load nothing.', (int) $sum['paused'], 'psm-cerebro-tag-manager' ), (int) $sum['paused'] ) );
								?>
							</li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>

				<h3><?php esc_html_e( 'Build', 'psm-cerebro-tag-manager' ); ?></h3>
				<p class="psmtm-note">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: the kind of site; 2: the GA4 measurement ID. */
							__( 'A build uses what card 1 saved: %1$s, sending to %2$s.', 'psm-cerebro-tag-manager' ),
							$presets[ $preset ]['label'] ?? $preset,
							'' !== $ga4 ? $ga4 : __( 'no GA4 ID yet', 'psm-cerebro-tag-manager' )
						)
					);
					?>
				</p>
				<form method="post">
					<?php self::form_fields( 'build' ); ?>
					<p class="psmtm-actions">
						<button type="submit" class="button button-primary" <?php disabled( '' !== $blocker || ! $ready_two ); ?>><?php esc_html_e( 'Build in a new workspace', 'psm-cerebro-tag-manager' ); ?></button>
						<?php if ( '' === $blocker && ! $ready_two ) : ?>
							<span class="psmtm-note"><?php esc_html_e( 'Save a GA4 ID in card 1 and pick a container first.', 'psm-cerebro-tag-manager' ); ?></span>
						<?php endif; ?>
					</p>
				</form>
				<?php if ( is_array( self::$built ) ) : ?>
					<div class="psmtm-result">
						<p><strong>
							<?php
							$made = count( self::$built['tags'] ) + count( self::$built['triggers'] ) + count( self::$built['variables'] );
							echo esc_html(
								sprintf(
									/* translators: %d: how many objects were created. */
									_n( '%d object created in a new workspace. Nothing is live yet.', '%d objects created in a new workspace. Nothing is live yet.', $made, 'psm-cerebro-tag-manager' ),
									$made
								)
							);
							?>
						</strong></p>
						<p><a class="button button-primary" href="<?php echo esc_url( self::$built['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the workspace in Tag Manager', 'psm-cerebro-tag-manager' ); ?></a></p>
						<p class="psmtm-note"><?php esc_html_e( 'Look at what was built, use Preview with your site, and publish when you are happy.', 'psm-cerebro-tag-manager' ); ?></p>
						<?php if ( self::$built['kept'] ) : ?>
							<p>
								<?php
								/* translators: %s: comma separated list of what was already there. */
								echo esc_html( sprintf( __( 'Kept what your container already had, rather than building it twice: %s.', 'psm-cerebro-tag-manager' ), implode( ', ', self::$built['kept'] ) ) );
								?>
							</p>
						<?php endif; ?>
						<?php if ( self::$built['failed'] ) : ?>
							<p class="psmtm-warn"><?php esc_html_e( 'These did not build. Each line is Google\'s own reason:', 'psm-cerebro-tag-manager' ); ?></p>
							<ul class="psmtm-warnings">
								<?php foreach ( self::$built['failed'] as $f ) : ?>
									<li><?php echo esc_html( $f ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</details>
			</section>

			<?php
			/* ---- 3. The events the site sends ---- */
			self::card_start( __( '3. Send the events', 'psm-cerebro-tag-manager' ) );
			?>
			<p><?php esc_html_e( 'A tag only listens. Whichever way you got the tags, your site still has to send each event, with these exact names and fields.', 'psm-cerebro-tag-manager' ); ?></p>
			<details class="psmtm-why">
				<summary><?php esc_html_e( 'The code your site sends', 'psm-cerebro-tag-manager' ); ?></summary>
				<p><?php esc_html_e( 'Replace the example values with real ones.', 'psm-cerebro-tag-manager' ); ?></p>
				<?php foreach ( PSMTM_Recipe::build_events( $preset, ! empty( $s['faq'] ) ) as $ev ) : ?>
					<p><code><?php echo esc_html( $ev ); ?></code></p>
					<pre class="psmtm-code"><?php echo esc_html( self::snippet( $ev ) ); ?></pre>
				<?php endforeach; ?>
			</details>
			</section>

			<?php
			/* ---- 4. Loader ---- */
			$other = PSMTM_Loader::other_loader();
			$on    = ! empty( $s['load'] ) && '' !== PSMTM_Settings::valid_gtm( $s['gtm_id'] );
			if ( $on && '' !== $other ) {
				self::card_start( __( '4. Load your container on this site', 'psm-cerebro-tag-manager' ), __( 'Held back', 'psm-cerebro-tag-manager' ), 'warn' );
			} else {
				self::card_start( __( '4. Load your container on this site', 'psm-cerebro-tag-manager' ), $on ? __( 'On', 'psm-cerebro-tag-manager' ) : __( 'Off', 'psm-cerebro-tag-manager' ), $on ? 'ok' : 'off' );
			}
			?>
			<p><?php esc_html_e( 'Optional. Skip this if your container already loads, for example through a theme setting or another plugin, because two copies fire every tag twice. It never sets a consent default: a consent tool you already run keeps that job.', 'psm-cerebro-tag-manager' ); ?></p>
			<?php if ( '' !== $other ) : ?>
				<p class="psmtm-warn">
					<?php
					/* translators: %s: the plugin that already loads a container. */
					echo esc_html( sprintf( __( '%s already loads a Tag Manager container on this site, so this plugin stays silent even when switched on.', 'psm-cerebro-tag-manager' ), $other ) );
					?>
				</p>
			<?php endif; ?>
			<form method="post" class="psmtm-grid">
				<?php self::form_fields( 'loader' ); ?>
				<label><?php esc_html_e( 'Container ID', 'psm-cerebro-tag-manager' ); ?>
					<input type="text" name="gtm_id" class="regular-text" placeholder="GTM-XXXXXXX" value="<?php echo esc_attr( $s['gtm_id'] ); ?>">
				</label>
				<label class="psmtm-check"><input type="checkbox" name="load" value="1" <?php checked( ! empty( $s['load'] ) ); ?>> <?php esc_html_e( 'Load this container on every page', 'psm-cerebro-tag-manager' ); ?></label>
				<p><button type="submit" class="button"><?php esc_html_e( 'Save', 'psm-cerebro-tag-manager' ); ?></button></p>
			</form>
			</section>

			<details class="psmtm-why psmtm-card">
				<summary><?php esc_html_e( 'Why it works this way', 'psm-cerebro-tag-manager' ); ?></summary>
				<p><?php esc_html_e( 'Building a tag does not create the event. A tag waits for your site to send an event with the right name, and which events matter is a judgement about your business. The kinds of site are starting points, not verdicts.', 'psm-cerebro-tag-manager' ); ?></p>
				<p><?php esc_html_e( 'Every name is a GA4 recommended event, because a recommended name gets reporting GA4 already understands, while an invented one lives in a custom report forever.', 'psm-cerebro-tag-manager' ); ?></p>
				<p><?php esc_html_e( 'It reads before it writes. A second Google tag for the same ID counts every page view twice, and a second tag for the same event counts that event twice, so whatever your container already has is kept, not built again.', 'psm-cerebro-tag-manager' ); ?></p>
				<p><?php esc_html_e( 'It cannot publish. The connection asks Google for permission to edit containers and not to publish them, so nothing reaches your visitors until you press Publish in Tag Manager.', 'psm-cerebro-tag-manager' ); ?></p>
				<p><?php esc_html_e( 'Everything it adds is named Cerebro, with a dot, so it never collides with your own tags and you can find, review or remove it in one place.', 'psm-cerebro-tag-manager' ); ?></p>
			</details>
		</div>
		<?php
	}
}
