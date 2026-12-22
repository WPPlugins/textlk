<?php
/**
 * Admin screens. Loaded only in wp-admin; assets only on the plugin's own page.
 *
 * @package TextLK
 */

namespace TextLK\Admin;

use TextLK\Api_Client;
use TextLK\Logger;
use TextLK\Message;
use TextLK\Messenger;
use TextLK\Phone;
use TextLK\Request;
use TextLK\Settings;
use TextLK\Woo\Notifications;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const SLUG = 'textlk';

	/** @var string */
	private static $hook = '';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_icon_css' ) );
		add_action( 'admin_post_textlk_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_textlk_test', array( __CLASS__, 'test' ) );
		add_action( 'admin_post_textlk_send', array( __CLASS__, 'send' ) );
		add_action( 'admin_post_textlk_logs', array( __CLASS__, 'logs_action' ) );
		add_action( 'admin_post_textlk_logs_export', array( __CLASS__, 'logs_export' ) );
		add_action( 'admin_post_textlk_setup_dismiss', array( __CLASS__, 'setup_dismiss' ) );
		add_action( 'wp_ajax_textlk_balance', array( __CLASS__, 'ajax_balance' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TEXTLK_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
	}

	public static function capability(): string {
		return (string) apply_filters( 'textlk_capability', 'manage_options' );
	}

	public static function url( string $tab = 'general', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	public static function menu(): void {
		self::$hook = (string) add_menu_page(
			__( 'Text.lk', 'textlk' ),
			__( 'Text.lk', 'textlk' ),
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'page' ),
			TEXTLK_URL . 'assets/images/menu-icon.png',
			58
		);
		add_action( 'load-' . self::$hook, array( __CLASS__, 'load' ) );
	}

	public static function load(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Show the colour menu icon crisp (40px image at 20px) and at full opacity. One CSS rule, every admin page. */
	public static function menu_icon_css(): void {
		wp_add_inline_style( 'admin-menu', '#toplevel_page_' . self::SLUG . ' .wp-menu-image img{width:20px;height:20px;padding-top:7px;opacity:1}' );
	}

	public static function assets(): void {
		wp_enqueue_style( 'textlk-admin', TEXTLK_URL . 'assets/css/admin.css', array(), TEXTLK_VERSION );
		wp_enqueue_script(
			'textlk-admin',
			TEXTLK_URL . 'assets/js/admin.js',
			array(),
			TEXTLK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'textlk-admin',
			'textlkAdmin',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'textlk_balance' ),
				'hasKey'  => Settings::has_api_key(),
				'samples' => self::sample_placeholders(),
				'i18n'    => array(
					'connected' => __( 'Connected', 'textlk' ),
					'problem'   => __( 'Connection problem', 'textlk' ),
					'credits'   => __( 'SMS credits', 'textlk' ),
					'checking'  => __( 'Checking…', 'textlk' ),
					/* translators: 1: characters, 2: number of SMS parts */
					'parts'     => __( '%1$d characters · %2$d SMS', 'textlk' ),
					'unknown'   => __( 'Unknown placeholder (sent as typed):', 'textlk' ),
				),
			)
		);
	}

	/** Example values for template previews. */
	public static function sample_placeholders(): array {
		$store = get_bloginfo( 'name' );
		return (array) apply_filters(
			'textlk_sample_placeholders',
			array(
				'store_name'           => $store ? $store : 'My Store',
				'site_name'            => $store ? $store : 'My Store',
				'store_url'            => home_url( '/' ),
				'first_name'           => 'Nimal',
				'last_name'            => 'Perera',
				'billing_first_name'   => 'Nimal',
				'billing_last_name'    => 'Perera',
				'billing_phone'        => '0771234567',
				'billing_email'        => 'nimal@example.com',
				'order_id'             => '1024',
				'order_number'         => '1024',
				'order_status'         => __( 'Processing', 'textlk' ),
				'order_currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'LKR',
				'order_amount'         => '4,500.00',
				'order_date_created'   => date_i18n( get_option( 'date_format' ) ),
				'order_date_completed' => date_i18n( get_option( 'date_format' ) ),
				'payment_method'       => __( 'Cash on delivery', 'textlk' ),
				'shipping_method'      => __( 'Free shipping', 'textlk' ),
				'order_url'            => home_url( '/my-account/view-order/1024/' ),
				'otp'                  => '483920',
				'minutes'              => (string) (int) Settings::get( 'otp.expiry', 5 ),
			)
		);
	}

	/** @param string[] $links Links. */
	public static function action_links( $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'textlk' ) . '</a>' );
		return $links;
	}

	public static function setup_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( self::capability() ) || Messenger::is_ready() ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Text.lk is installed but not connected yet.', 'textlk' ),
			esc_url( self::url( 'setup' ) ),
			esc_html__( 'Start the setup guide', 'textlk' )
		);
	}

	public static function tabs(): array {
		return array(
			'general'     => __( 'Connection', 'textlk' ),
			'woocommerce' => __( 'WooCommerce', 'textlk' ),
			'otp'         => __( 'OTP & Login', 'textlk' ),
			'send'        => __( 'Send SMS', 'textlk' ),
			'logs'        => __( 'Logs', 'textlk' ),
		);
	}

	public static function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array_key_exists( $tab, self::tabs() ) || 'setup' === $tab ? $tab : 'general';
	}

	public static function page(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'textlk' ) );
		}
		$tab = self::current_tab();
		include TEXTLK_DIR . 'includes/admin/views/page.php';
	}

	/* ------------------------------------------------------------------ */
	/* Notices (per user, survive one redirect)                            */
	/* ------------------------------------------------------------------ */

	public static function flash( string $message, string $type = 'success' ): void {
		set_transient(
			'textlk_flash_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
	}

	public static function pull_flash(): ?array {
		$key   = 'textlk_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( $flash ) {
			delete_transient( $key );
		}
		return is_array( $flash ) ? $flash : null;
	}

	public static function guard( string $action ): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'textlk' ), 403 );
		}
		check_admin_referer( $action );
	}

	private static function back( string $tab ): void {
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Save settings                                                       */
	/* ------------------------------------------------------------------ */

	public static function save(): void {
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		self::guard( 'textlk_save_' . $tab );

		$settings  = Settings::all();
		$templates = get_option( Settings::TEMPLATES, array() );
		$templates = is_array( $templates ) ? $templates : array();

		switch ( $tab ) {
			case 'general':
				$settings['sender_id'] = self::clean_sender( Request::text( 'sender_id' ) );
				$channel               = Request::key( 'channel', 'sms' );
				$settings['channel']   = array_key_exists( $channel, Messenger::strategies() ) ? $channel : 'sms';
				$settings['log_days']  = min( 365, max( 1, Request::int( 'log_days', 7 ) ) );

				$token = trim( Request::text( 'api_key' ) );
				if ( ! Settings::api_key_from_constant() && '' !== $token ) {
					$error = self::connect_token( $token );
					if ( '' !== $error ) {
						Settings::update( $settings );
						/* translators: %s: API error */
						self::flash( sprintf( __( 'Settings saved, but the API token was rejected: %s', 'textlk' ), $error ), 'error' );
						self::back( $tab );
					}
				}
				if ( Request::bool( 'remove_api_key' ) && ! Settings::api_key_from_constant() ) {
					Settings::set_api_key( '' );
					delete_transient( 'textlk_balance' );
				}
				break;

			case 'woocommerce':
				$settings['woo']['admin_new_order'] = Request::bool( 'admin_new_order' );
				$settings['woo']['admin_phones']    = Request::text( 'admin_phones' );
				$settings['woo']['admin_sender']    = self::clean_sender( Request::text( 'admin_sender' ) );
				$templates['admin_new_order']       = self::clean_template( Request::textarea( 'tpl_admin_new_order' ) );

				$enabled  = Request::bool_map( 'status' );
				$tpls     = Request::textarea_map( 'tpl_status' );
				$statuses = array();
				foreach ( array_keys( Notifications::statuses() ) as $slug ) {
					$statuses[ $slug ] = ! empty( $enabled[ $slug ] );
					if ( isset( $tpls[ $slug ] ) ) {
						$templates[ 'status_' . $slug ] = self::clean_template( $tpls[ $slug ] );
					}
				}
				$settings['woo']['statuses'] = $statuses;
				break;

			case 'otp':
				$otp                = $settings['otp'];
				$otp['login']       = Request::bool( 'login' );
				$otp['register_wp'] = Request::bool( 'register_wp' );
				$otp['register_wc'] = Request::bool( 'register_wc' );
				$otp['checkout']    = Request::bool( 'checkout' );
				$otp['length']     = min( 8, max( 4, Request::int( 'length', 6 ) ) );
				$otp['expiry']     = min( 30, max( 1, Request::int( 'expiry', 5 ) ) );
				$otp['hourly_cap'] = min( 100000, max( 1, Request::int( 'hourly_cap', 200 ) ) );

				$roles              = Request::key_list( 'login_roles' );
				$otp['login_roles'] = array_values( array_intersect( $roles, array_keys( wp_roles()->get_names() ) ) );

				$codes            = preg_split( '/[\s,;]+/', Request::text( 'countries' ) );
				$codes            = array_values(
					array_unique(
						array_filter(
							array_map(
								static function ( $c ) {
									return preg_replace( '/\D+/', '', (string) $c );
								},
								$codes
							)
						)
					)
				);
				$otp['countries'] = $codes;

				$settings['otp'] = $otp;

				$display = array();
				foreach ( array( 'login', 'register', 'checkout' ) as $place ) {
					$display[ $place ] = 'inline' === Request::key( 'display_' . $place ) ? 'inline' : 'popup';
				}
				$settings['display'] = $display;

				$accent             = sanitize_hex_color( Request::text( 'widget_accent', '#0070d6' ) );
				$settings['widget'] = array(
					'style'  => 'branded' === Request::key( 'widget_style' ) ? 'branded' : 'theme',
					'accent' => $accent ? $accent : '#0070d6',
					'radius' => min( 24, max( 0, Request::int( 'widget_radius', 6 ) ) ),
				);

				$provider            = Request::key( 'captcha_provider' );
				$settings['captcha'] = array(
					'provider'  => array_key_exists( $provider, \TextLK\Captcha::providers() ) ? $provider : '',
					'site_key'  => substr( Request::text( 'captcha_site_key' ), 0, 200 ),
					'min_score' => min( 0.9, max( 0.1, round( (float) Request::text( 'captcha_min_score', '0.5' ), 1 ) ) ),
				);
				$secret              = Request::text( 'captcha_secret' );
				if ( '' !== $secret ) {
					\TextLK\Captcha::set_secret( substr( $secret, 0, 200 ) );
				}
				if ( '' === $settings['captcha']['provider'] ) {
					\TextLK\Captcha::set_secret( '' ); // Turning CAPTCHA off forgets the secret.
				}
				$tpl              = self::clean_template( Request::textarea( 'tpl_otp' ) );
				$templates['otp'] = false === strpos( $tpl, '[otp]' ) ? Settings::default_templates()['otp'] : $tpl;
				break;

			default:
				self::back( 'general' );
		}

		Settings::update( $settings );
		Settings::update_templates( $templates );
		self::flash( __( 'Settings saved.', 'textlk' ) );
		self::back( $tab );
	}

	private static function clean_template( $value ): string {
		return mb_substr( sanitize_textarea_field( (string) $value ), 0, 1000 );
	}

	/* ------------------------------------------------------------------ */
	/* Test message, bulk send, logs                                       */
	/* ------------------------------------------------------------------ */

	/** Checks a token against the API and saves it if it works. Returns '' on success, else the API's error. */
	public static function connect_token( string $token ): string {
		$check = ( new Api_Client( $token ) )->balance();
		if ( ! $check->ok ) {
			return '' !== $check->message ? $check->message : __( 'Text.lk did not accept this token.', 'textlk' );
		}
		Settings::set_api_key( $token );
		delete_transient( 'textlk_balance' );
		return '';
	}

	/** Sends the standard test SMS to an already-normalised number. */
	public static function send_test( string $phone ): \TextLK\Result {
		/* translators: %s: site name */
		$message = new Message( $phone, sprintf( __( 'Test message from %s via Text.lk. It works!', 'textlk' ), \TextLK\Template::site_name() ), Message::TYPE_TEST );
		$result  = Messenger::send( $message );
		delete_transient( 'textlk_balance' );
		if ( $result->ok ) {
			update_option( 'textlk_test_sent', 1, false );
		}
		return $result;
	}

	public static function test(): void {
		self::guard( 'textlk_test' );
		$phone = Phone::normalize( Request::text( 'test_phone' ) );
		if ( ! $phone ) {
			self::flash( __( 'Enter a valid mobile number for the test.', 'textlk' ), 'error' );
			self::back( 'general' );
		}

		$result = self::send_test( $phone );
		self::flash(
			$result->ok
				/* translators: %s: phone */
				? sprintf( __( 'Test message sent to %s.', 'textlk' ), $phone )
				/* translators: %s: error */
				: sprintf( __( 'Test failed: %s', 'textlk' ), $result->message ),
			$result->ok ? 'success' : 'error'
		);
		self::back( 'general' );
	}

	/** Sender IDs: letters, digits, space, dot, dash, underscore; max 20 chars. */
	public static function clean_sender( string $value ): string {
		return substr( trim( (string) preg_replace( '/[^A-Za-z0-9 ._-]/', '', $value ) ), 0, 20 );
	}

	/** Placeholders the Send SMS tab offers: the same for every recipient, filled in once before sending. */
	public static function shop_placeholders(): array {
		$name = \TextLK\Template::site_name();
		return array(
			'store_name' => $name,
			'site_name'  => $name,
			'store_url'  => home_url( '/' ),
		);
	}

	/** Fills the shop-wide placeholders only; the rest of the text is left exactly as typed. */
	public static function fill_shop_placeholders( string $text ): string {
		$pairs = array();
		foreach ( self::shop_placeholders() as $key => $value ) {
			$pairs[ '[' . $key . ']' ] = $value;
		}
		return strtr( $text, $pairs );
	}

	public static function send(): void {
		self::guard( 'textlk_send' );

		$text = mb_substr( Request::textarea( 'message' ), 0, 1600 );
		$raw  = Request::textarea( 'recipients' );

		$numbers = array();
		foreach ( preg_split( '/[\s,;]+/', $raw ) as $n ) {
			$p = Phone::normalize( (string) $n );
			if ( $p ) {
				$numbers[] = $p;
			}
		}
		if ( Request::bool( 'all_customers' ) ) {
			$numbers = array_merge( $numbers, self::customer_phones() );
		}
		$numbers = array_values( array_unique( $numbers ) );

		if ( '' === trim( $text ) || array() === $numbers ) {
			self::flash( __( 'Add a message and at least one valid mobile number.', 'textlk' ), 'error' );
			self::back( 'send' );
		}

		$fallback = mb_substr( Request::text( 'name_fallback' ), 0, 30 );
		$result   = \TextLK\Bulk::dispatch( $numbers, self::fill_shop_placeholders( $text ), $fallback );
		delete_transient( 'textlk_balance' );

		if ( ! $result->ok ) {
			/* translators: %s: error */
			self::flash( sprintf( __( 'Sending failed: %s', 'textlk' ), $result->message ), 'error' );
		} elseif ( ! empty( $result->data['queued'] ) ) {
			/* translators: %d: recipients */
			self::flash( sprintf( _n( 'Queued for %d recipient. Messages are sent in the background — see Logs.', 'Queued for %d recipients. Messages are sent in the background — see Logs.', count( $numbers ), 'textlk' ), count( $numbers ) ) );
		} elseif ( ! empty( $result->data['failed'] ) ) {
			/* translators: 1: sent count, 2: failed count */
			self::flash( sprintf( __( 'Sent to %1$d recipients; %2$d failed — see Logs for why.', 'textlk' ), (int) $result->data['sent'], (int) $result->data['failed'] ), 'error' );
		} else {
			/* translators: %d: recipients */
			self::flash( sprintf( _n( 'Message sent to %d recipient.', 'Message sent to %d recipients.', count( $numbers ), 'textlk' ), count( $numbers ) ) );
		}
		self::back( 'send' );
	}

	public static function logs_action(): void {
		self::guard( 'textlk_logs' );
		Logger::clear();
		self::flash( __( 'Logs cleared.', 'textlk' ) );
		self::back( 'logs' );
	}

	/** Log filters from the query string (Logs screen and export link). */
	public static function log_filters(): array {
		$in = array();
		foreach ( array( 'type', 'status', 'from', 'to', 'q' ) as $k ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters; validated by Logger::filters().
			$in[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		}
		return Logger::filters( $in );
	}

	/** Download the (filtered) log as CSV. */
	public static function logs_export(): void {
		self::guard( 'textlk_logs_export' );
		$filters = self::log_filters();
		$max     = (int) apply_filters( 'textlk_log_export_max', 50000 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="textlk-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel shows Sinhala/Tamil text correctly.
		echo self::csv_line( array( 'Time', 'Type', 'Channel', 'To', 'Recipients', 'Message', 'Status', 'Response', 'Details' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML.
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		for ( $offset = 0; $offset < $max; $offset += 1000 ) {
			$rows = Logger::search( $filters, min( 1000, $max - $offset ), $offset );
			foreach ( $rows as $r ) {
				$cells = array( get_date_from_gmt( $r->created_at, $format ), $r->type, $r->channel, $r->recipients, $r->recipient_count, $r->message, $r->status, Logger::reason( $r->response, (string) $r->status ), $r->context );
				echo self::csv_line( $cells ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML.
			}
			if ( count( $rows ) < 1000 ) {
				break;
			}
		}
		exit;
	}

	/**
	 * One CSV line. Cells that a spreadsheet would run as a formula get a leading quote.
	 *
	 * @param array $cells Values.
	 */
	public static function csv_line( array $cells ): string {
		$out = array();
		foreach ( $cells as $cell ) {
			$cell = (string) $cell;
			if ( '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ) {
				$cell = "'" . $cell;
			}
			$out[] = '"' . str_replace( '"', '""', $cell ) . '"';
		}
		return implode( ',', $out ) . "\r\n";
	}

	/** Distinct customer phone numbers (one indexed query on usermeta). */
	public static function customer_phones(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ('mobile_phone','billing_phone') AND meta_value <> ''" );
		$out  = array();
		foreach ( (array) $rows as $raw ) {
			$p = Phone::normalize( (string) $raw );
			if ( $p ) {
				$out[ $p ] = true;
			}
		}
		return array_keys( $out );
	}

	/** Account balance, cached 5 minutes. */
	/** Balance from cache only (never calls the API, so pages render instantly). */
	public static function cached_balance(): ?array {
		$cached = Settings::has_api_key() ? get_transient( 'textlk_balance' ) : false;
		return is_array( $cached ) ? $cached : null;
	}

	/** AJAX: balance for the header / status card. ?refresh=1 skips the 5-minute cache. */
	public static function ajax_balance(): void {
		check_ajax_referer( 'textlk_balance' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! empty( $_POST['refresh'] ) ) {
			delete_transient( 'textlk_balance' );
		}
		$balance = self::balance();
		wp_send_json_success(
			null === $balance ? array(
				'ok'    => false,
				'error' => '',
			) : $balance
		);
	}

	/**
	 * Setup checklist for new installs.
	 *
	 * @return array<string, array{label:string, done:bool, link:string}>
	 */
	public static function setup_steps(): array {
		$balance = self::cached_balance();
		$otp     = (array) Settings::get( 'otp', array() );
		$feature = ! empty( array_filter( (array) Settings::get( 'woo.statuses', array() ) ) ) || Settings::get( 'woo.admin_new_order' )
			|| ! empty( $otp['login'] ) || ! empty( $otp['register_wp'] ) || ! empty( $otp['register_wc'] ) || ! empty( $otp['checkout'] );
		return array(
			'token'   => array(
				'label' => __( 'Add your Text.lk API token', 'textlk' ),
				'done'  => Settings::has_api_key(),
				'link'  => self::url( 'general' ) . '#textlk_api_key',
			),
			'sender'  => array(
				'label' => __( 'Add your approved sender ID', 'textlk' ),
				'done'  => '' !== (string) Settings::get( 'sender_id', '' ),
				'link'  => self::url( 'general' ) . '#textlk_sender',
			),
			'connect' => array(
				'label' => __( 'Connect to Text.lk', 'textlk' ),
				'done'  => null !== $balance && ! empty( $balance['ok'] ),
				'link'  => self::url( 'general' ),
			),
			'test'    => array(
				'label' => __( 'Send yourself a test SMS', 'textlk' ),
				'done'  => Logger::total(
					array(
						'type'   => 'test',
						'status' => 'sent',
					)
				) > 0 || (bool) get_option( 'textlk_test_sent' ),
				'link'  => self::url( 'general' ) . '#textlk_test_phone',
			),
			'feature' => array(
				'label' => __( 'Turn on order updates or verification', 'textlk' ),
				'done'  => (bool) $feature,
				'link'  => self::url( class_exists( 'WooCommerce' ) ? 'woocommerce' : 'otp' ),
			),
		);
	}

	public static function show_setup(): bool {
		if ( get_option( 'textlk_setup_dismissed' ) ) {
			return false;
		}
		foreach ( self::setup_steps() as $step ) {
			if ( ! $step['done'] ) {
				return true;
			}
		}
		return false;
	}

	public static function setup_dismiss(): void {
		self::guard( 'textlk_setup_dismiss' );
		update_option( 'textlk_setup_dismissed', 1, false );
		self::back( 'general' );
	}

	public static function balance(): ?array {
		if ( ! Settings::has_api_key() ) {
			return null;
		}
		$cached = get_transient( 'textlk_balance' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = ( new Api_Client() )->balance();
		$data   = array(
			'ok'      => $result->ok,
			'balance' => $result->ok && isset( $result->data['remaining_balance'] ) ? (string) $result->data['remaining_balance'] : '',
			'expires' => $result->ok && isset( $result->data['expired_on'] ) ? (string) $result->data['expired_on'] : '',
			'error'   => $result->ok ? '' : $result->message,
		);
		set_transient( 'textlk_balance', $data, $result->ok ? 5 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS );
		return $data;
	}
}
