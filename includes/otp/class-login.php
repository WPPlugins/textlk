<?php
/**
 * SMS two-step login for wp-login.php and the WooCommerce My Account form.
 *
 * Popup flow (default, needs JavaScript): login.js sends the login form to
 * POST textlk/v1/login/start, which runs one ordinary wp_signon(): WordPress
 * resolves the account and checks the password (login-limit and login-CAPTCHA
 * plugins work as usual). If that account needs a code, the login is suspended
 * on `wp_login` exactly as in the page flow below, the code is entered in a
 * popup (login/verify), and only then does the login complete.
 *
 * Every login this plugin completes goes through core's wp_signon(): see
 * finish(). WordPress sets the cookie and fires `wp_login` itself, and every
 * `authenticate` check from other plugins (lockouts, blocked users) still runs.
 *
 * Page flow (setting "Separate page", or no JavaScript): the password is
 * checked by WordPress as usual. On `wp_login` we cancel the session that was
 * just created, send a code and redirect to wp-login.php?action=textlk_otp.
 *
 * Users without a phone number log in normally (filterable).
 *
 * @package TextLK
 */

namespace TextLK\Otp;

use TextLK\Otp_Service;
use TextLK\Phone;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

final class Login {

	private const ACTION    = 'textlk_otp';
	private const TTL       = 15 * MINUTE_IN_SECONDS;
	private const MAX_TRIES = 10;

	/** @var bool Set while we issue the real login, so we don't intercept ourselves. */
	private static $bypass = false;

	/** @var string Session token created by the password login, to be destroyed. */
	private static $pending_token = '';

	/**
	 * One-time credential for the wp_signon() call in finish(), after an SMS code was verified.
	 * It exists only in memory, for the length of that one call: never stored, sent or reusable.
	 *
	 * @var array{user:int,secret:string}|null
	 */
	private static $ticket = null;

	/** @var array{remember:bool,redirect:string,woo:bool}|null Set while rest_start() runs its wp_signon(). */
	private static $rest_state = null;

	/** @var array{token:string,phone:string,sent:\TextLK\Result}|null What intercept() did during rest_start(). */
	private static $captured = null;

	public static function init(): void {
		add_action( 'set_logged_in_cookie', array( __CLASS__, 'capture_token' ), 10, 6 );
		add_filter( 'authenticate', array( __CLASS__, 'authenticate_ticket' ), 30, 3 );
		add_action( 'wp_login', array( __CLASS__, 'intercept' ), 1, 2 );
		add_action( 'login_form_' . self::ACTION, array( __CLASS__, 'screen' ) );
		add_filter( 'wp_login_errors', array( __CLASS__, 'expired_notice' ) );

		if ( 'popup' === Widget::mode( 'login' ) ) {
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue_popup' ) );
			add_action( 'woocommerce_login_form_start', array( __CLASS__, 'enqueue_popup' ) );
		}
	}

	/* ---------------- Popup flow ---------------- */

	public static function enqueue_popup(): void {
		if ( is_user_logged_in() || wp_script_is( 'textlk-login', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'textlk-otp', TEXTLK_URL . 'assets/css/otp.css', array(), TEXTLK_VERSION );
		wp_enqueue_script(
			'textlk-login',
			TEXTLK_URL . 'assets/js/login.js',
			array(),
			TEXTLK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'textlk-login',
			'textlkLogin',
			array(
				'endpoint' => esc_url_raw( rest_url( Rest::NS . '/' ) ),
				'nonce'    => wp_create_nonce( Rest::NONCE_ACTION ),
				'length'   => min( 8, max( 4, (int) Settings::get( 'otp.length', 6 ) ) ),
				'cls'      => Widget::css_class(),
				'i18n'     => array(
					'title'   => __( 'Verify it’s you', 'textlk' ),
					/* translators: %s: masked phone number */
					'sentTo'  => __( 'Enter the code we sent by SMS to %s.', 'textlk' ),
					'code'    => __( 'Verification code', 'textlk' ),
					'resend'  => __( 'Resend code', 'textlk' ),
					/* translators: %s: seconds placeholder, keep "%s" */
					'wait'    => __( 'Resend in %ss', 'textlk' ),
					'close'   => __( 'Close', 'textlk' ),
					'working' => __( 'Checking…', 'textlk' ),
					'done'    => __( 'Verified. Logging you in…', 'textlk' ),
					'error'   => __( 'Something went wrong. Please try again.', 'textlk' ),
				),
			)
		);
	}

	public static function routes(): void {
		$common = array(
			'methods'             => 'POST',
			'permission_callback' => array( __CLASS__, 'rest_permission' ),
		);
		register_rest_route( Rest::NS, '/login/start', $common + array( 'callback' => array( __CLASS__, 'rest_start' ) ) );
		register_rest_route(
			Rest::NS,
			'/login/verify',
			$common + array(
				'callback' => array( __CLASS__, 'rest_verify' ),
				'args'     => array(
					'token' => array(
						'type'     => 'string',
						'required' => true,
					),
					'code'  => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 8,
					),
				),
			)
		);
		register_rest_route(
			Rest::NS,
			'/login/resend',
			$common + array(
				'callback' => array( __CLASS__, 'rest_resend' ),
				'args'     => array(
					'token' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function rest_permission( $request ) {
		if ( ! wp_verify_nonce( (string) $request->get_param( '_tlk' ), Rest::NONCE_ACTION ) ) {
			return new \WP_Error( 'textlk_nonce', __( 'Your session has expired. Please refresh the page.', 'textlk' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Check the password once; log in, or send a code and ask for it.
	 *
	 * The body is the login form itself (multipart), so other plugins' login
	 * fields (e.g. a login CAPTCHA) are in $_POST exactly as on a normal submit.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function rest_start( $request ) {
		$woo      = null !== $request->get_param( 'username' );
		$login    = sanitize_user( (string) ( $woo ? $request->get_param( 'username' ) : $request->get_param( 'log' ) ) );
		$password = (string) ( $woo ? $request->get_param( 'password' ) : $request->get_param( 'pwd' ) ); // Never sanitised: passwords are taken as typed, like core.
		$remember = (bool) $request->get_param( 'rememberme' );
		$redirect = esc_url_raw( (string) ( $woo ? $request->get_param( 'redirect' ) : $request->get_param( 'redirect_to' ) ) );

		// One normal core login. WordPress decides which account the details belong to (username or email)
		// and checks the password; if that account needs a code, intercept() suspends the login on
		// `wp_login`, sends the code and leaves its details in self::$captured instead of redirecting.
		self::$rest_state = array(
			'remember' => $remember,
			'redirect' => $redirect,
			'woo'      => $woo,
		);
		self::$captured   = null;
		try {
			$signed = wp_signon(
				array(
					'user_login'    => $login,
					'user_password' => $password,
					'remember'      => $remember,
				)
			);
		} catch ( \RuntimeException $e ) {
			if ( null === self::$captured ) {
				self::$rest_state = null;
				throw $e; // Not ours.
			}
			$signed = null;
		}
		$captured         = self::$captured;
		self::$rest_state = null;
		self::$captured   = null;

		if ( is_wp_error( $signed ) ) {
			$message = $signed->get_error_message();
			return self::rest_reply( false, array( 'message' => '' !== $message ? wp_strip_all_tags( $message ) : __( 'Unknown username or password.', 'textlk' ) ), 400 );
		}
		if ( null === $captured ) {
			// No code needed for this account: the login WordPress just made stands.
			return self::rest_reply(
				true,
				array(
					'redirect' => self::redirect_for(
						$signed,
						array(
							'redirect' => $redirect,
							'woo'      => $woo,
						)
					),
				)
			);
		}

		$sent = $captured['sent'];
		return self::rest_reply(
			true,
			array(
				'need_code'    => true,
				'token'        => $captured['token'],
				'to'           => Phone::mask( $captured['phone'] ),
				// A code sent moments ago is still valid: say so calmly instead of showing an error.
				'note'         => ! $sent->ok && 'cooldown' === $sent->code ? __( 'We sent you a code a moment ago. Enter it below.', 'textlk' ) : '',
				'message'      => $sent->ok || 'cooldown' === $sent->code ? '' : $sent->message,
				'resend_after' => Otp_Service::RESEND_SECONDS,
			)
		);
	}

	/** @param \WP_REST_Request $request Request. */
	public static function rest_verify( $request ) {
		$token = self::clean_token( (string) $request->get_param( 'token' ) );
		$state = self::state( $token );
		$user  = $state ? get_userdata( (int) $state['user'] ) : false;
		$phone = $user ? self::user_phone( $user->ID ) : null;
		if ( ! $state || ! $user || ! $phone ) {
			return self::rest_reply(
				false,
				array(
					'message' => __( 'Your verification session expired. Please log in again.', 'textlk' ),
					'expired' => true,
				),
				400
			);
		}
		if ( ++$state['tries'] > self::MAX_TRIES ) {
			delete_transient( self::key( $token ) );
			return self::rest_reply(
				false,
				array(
					'message' => __( 'Too many attempts. Please log in again.', 'textlk' ),
					'expired' => true,
				),
				429
			);
		}
		set_transient( self::key( $token ), $state, self::TTL );

		$result = Otp_Service::verify( 'login', $phone, (string) $request->get_param( 'code' ) );
		if ( ! $result->ok ) {
			return self::rest_reply( false, array( 'message' => $result->message ), 400 );
		}
		delete_transient( self::key( $token ) );
		$url = self::finish( $user, $state );
		if ( is_wp_error( $url ) ) {
			return self::rest_reply(
				false,
				array(
					'message' => wp_strip_all_tags( $url->get_error_message() ),
					'expired' => true,
				),
				403
			);
		}
		return self::rest_reply( true, array( 'redirect' => $url ) );
	}

	/** @param \WP_REST_Request $request Request. */
	public static function rest_resend( $request ) {
		$token = self::clean_token( (string) $request->get_param( 'token' ) );
		$state = self::state( $token );
		$phone = $state ? self::user_phone( (int) $state['user'] ) : null;
		if ( ! $state || ! $phone ) {
			return self::rest_reply(
				false,
				array(
					'message' => __( 'Your verification session expired. Please log in again.', 'textlk' ),
					'expired' => true,
				),
				400
			);
		}
		if ( ++$state['tries'] > self::MAX_TRIES ) {
			delete_transient( self::key( $token ) );
			return self::rest_reply(
				false,
				array(
					'message' => __( 'Too many attempts. Please log in again.', 'textlk' ),
					'expired' => true,
				),
				429
			);
		}
		set_transient( self::key( $token ), $state, self::TTL );
		$sent = Otp_Service::send( 'login', $phone );
		return self::rest_reply( $sent->ok, array( 'message' => $sent->ok ? __( 'A new code is on its way.', 'textlk' ) : $sent->message ), $sent->ok ? 200 : 429 );
	}

	private static function rest_reply( bool $ok, array $data, int $status = 200 ): \WP_REST_Response {
		$response = new \WP_REST_Response( array( 'ok' => $ok ) + $data, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/** @return array|null */
	private static function state( string $token ) {
		$state = '' !== $token ? get_transient( self::key( $token ) ) : false;
		return is_array( $state ) && ! empty( $state['user'] ) ? $state : null;
	}

	private static function clean_token( string $token ): string {
		return (string) preg_replace( '/[^A-Za-z0-9]/', '', $token );
	}

	/**
	 * @param \WP_Error $errors Login screen errors.
	 * @return \WP_Error
	 */
	public static function expired_notice( $errors ) {
		if ( isset( $_GET['textlk_expired'] ) && $errors instanceof \WP_Error ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$errors->add( 'textlk_expired', esc_html__( 'Your verification session expired. Please log in again.', 'textlk' ) );
		}
		return $errors;
	}

	/** @param string $cookie Cookie. */
	public static function capture_token( $cookie, $expire = 0, $expiration = 0, $user_id = 0, $scheme = '', $token = '' ): void {
		self::$pending_token = (string) $token;
	}

	/**
	 * @param string   $login Username.
	 * @param \WP_User $user  User.
	 */
	public static function intercept( $login, $user ): void {
		if ( self::$bypass || ! $user instanceof \WP_User || ! self::required_for( $user ) ) {
			return;
		}

		$phone = self::user_phone( $user->ID );
		if ( ! $phone ) {
			return; // No phone on file: normal login (see textlk_login_requires_otp to enforce).
		}

		// Undo the login that just happened.
		if ( '' !== self::$pending_token ) {
			\WP_Session_Tokens::get_instance( $user->ID )->destroy( self::$pending_token );
		}
		wp_clear_auth_cookie();
		wp_set_current_user( 0 );

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Login form already processed by core/Woo.
		$redirect = '';
		if ( null !== self::$rest_state ) {
			$redirect = self::$rest_state['redirect'];
		} elseif ( ! empty( $_REQUEST['redirect_to'] ) ) {
			$redirect = esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) );
		} elseif ( ! empty( $_POST['redirect'] ) ) {
			$redirect = esc_url_raw( wp_unslash( $_POST['redirect'] ) ); // WooCommerce form.
		} elseif ( isset( $_POST['woocommerce-login-nonce'] ) && function_exists( 'wc_get_page_permalink' ) ) {
			$redirect = wc_get_page_permalink( 'myaccount' );
		}
		$remember = null !== self::$rest_state ? self::$rest_state['remember'] : ! empty( $_POST['rememberme'] );
		$woo      = null !== self::$rest_state ? self::$rest_state['woo'] : isset( $_POST['woocommerce-login-nonce'] );
		// phpcs:enable

		$token = wp_generate_password( 40, false );
		set_transient(
			self::key( $token ),
			array(
				'user'     => $user->ID,
				'remember' => $remember,
				'redirect' => $redirect,
				'woo'      => $woo,
				'tries'    => 0,
			),
			self::TTL
		);

		$sent = Otp_Service::send( 'login', $phone );
		if ( null !== self::$rest_state ) {
			// Popup flow: rest_start() answers with the code step itself. Stop here like the page flow's
			// exit below, so no later `wp_login` handler treats this half-finished login as done.
			self::$captured = array(
				'token' => $token,
				'phone' => $phone,
				'sent'  => $sent,
			);
			throw new \RuntimeException( 'textlk_login_suspended' );
		}
		$args = array(
			'action' => self::ACTION,
			'tlk'    => $token,
		);
		if ( ! $sent->ok ) {
			$args['tlk_err'] = $sent->code;
		}

		wp_safe_redirect( add_query_arg( $args, wp_login_url() ) );
		exit;
	}

	/** Renders and handles wp-login.php?action=textlk_otp. */
	public static function screen(): void {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );

		// The token is a random bearer value, not a form submission; it is checked against a stored transient.
		$token = isset( $_REQUEST['tlk'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['tlk'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = (string) preg_replace( '/[^A-Za-z0-9]/', '', $token );
		$state = '' !== $token ? get_transient( self::key( $token ) ) : false;

		if ( ! is_array( $state ) || empty( $state['user'] ) ) {
			wp_safe_redirect( add_query_arg( 'textlk_expired', '1', wp_login_url() ) );
			exit;
		}

		$user  = get_userdata( (int) $state['user'] );
		$phone = $user ? self::user_phone( $user->ID ) : null;
		if ( ! $user || ! $phone ) {
			delete_transient( self::key( $token ) );
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$error  = '';
		$notice = '';

		$send_error = isset( $_GET['tlk_err'] ) ? sanitize_key( wp_unslash( $_GET['tlk_err'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag.
		if ( '' !== $send_error ) {
			$error = 'cooldown' === $send_error
				? __( 'A code was sent recently. Please use that code or wait a minute to resend.', 'textlk' )
				: __( 'We could not send a code right now. Try "Resend code" in a moment.', 'textlk' );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method ) {
			check_admin_referer( 'textlk_otp_' . $token );

			if ( ++$state['tries'] > self::MAX_TRIES ) {
				delete_transient( self::key( $token ) );
				wp_safe_redirect( add_query_arg( 'textlk_expired', '1', wp_login_url() ) );
				exit;
			}
			set_transient( self::key( $token ), $state, self::TTL );

			if ( isset( $_POST['textlk_resend'] ) ) {
				$sent   = Otp_Service::send( 'login', $phone );
				$error  = $sent->ok ? '' : $sent->message;
				$notice = $sent->ok ? __( 'A new code is on its way.', 'textlk' ) : '';
			} else {
				$code   = isset( $_POST['textlk_code'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_code'] ) ) : '';
				$result = Otp_Service::verify( 'login', $phone, $code );
				if ( $result->ok ) {
					self::complete( $user, $state, $token );
				}
				$error = $result->message;
			}
		}

		self::render( $token, $phone, $error, $notice );
		exit;
	}

	/** Required for this user's role? */
	public static function required_for( \WP_User $user ): bool {
		$roles    = array_filter( (array) Settings::get( 'otp.login_roles', array() ) );
		$required = array() === $roles || (bool) array_intersect( $roles, (array) $user->roles );
		return (bool) apply_filters( 'textlk_login_requires_otp', $required, $user );
	}

	public static function user_phone( int $user_id ): ?string {
		$raw = (string) get_user_meta( $user_id, Registration::META_PHONE, true );
		if ( '' === $raw ) {
			$raw = (string) get_user_meta( $user_id, 'billing_phone', true );
		}
		if ( '' === $raw ) {
			return null;
		}
		$country = (string) get_user_meta( $user_id, 'billing_country', true );
		return Phone::normalize( $raw, Phone::calling_code_for_country( $country ) );
	}

	private static function complete( \WP_User $user, array $state, string $token ): void {
		delete_transient( self::key( $token ) );
		$url = self::finish( $user, $state );
		if ( is_wp_error( $url ) ) {
			// Another plugin refused the login (for example a lockout): show its reason on the login screen.
			login_header( __( 'Log In', 'textlk' ), '', $url );
			login_footer();
			exit;
		}
		wp_safe_redirect( $url );
		exit;
	}


	/**
	 * Lets the wp_signon() call in finish() through, and nothing else.
	 *
	 * Runs after core's password check (priority 20), which fails for the one-time secret with
	 * "incorrect_password". Only that error is replaced: any other refusal from WordPress or another
	 * plugin (blocked user, spam account, lockout) is kept, and checks at a later priority still run.
	 *
	 * @param \WP_User|\WP_Error|null $user     Result so far.
	 * @param string                  $username Username.
	 * @param string                  $password Password.
	 * @return \WP_User|\WP_Error|null
	 */
	public static function authenticate_ticket( $user, $username, $password ) {
		if ( null === self::$ticket || $user instanceof \WP_User ) {
			return $user;
		}
		if ( is_wp_error( $user ) && array( 'incorrect_password' ) !== $user->get_error_codes() ) {
			return $user;
		}
		$owner = get_userdata( self::$ticket['user'] );
		if ( ! $owner || (string) $username !== $owner->user_login || ! hash_equals( self::$ticket['secret'], (string) $password ) ) {
			return $user;
		}
		return $owner;
	}

	/**
	 * Complete a login after its SMS code was verified, through core's wp_signon().
	 *
	 * The credential is a random one-time secret that only authenticate_ticket() accepts, and only
	 * during this call. WordPress itself checks the account (other plugins' `authenticate` and
	 * `wp_authenticate_user` checks included), sets the cookie and fires `wp_login`, so other plugins
	 * see a normal login: WooCommerce restores the saved cart, activity logs record it.
	 *
	 * @return string|\WP_Error Where to go next, or why the login was refused.
	 */
	public static function finish( \WP_User $user, array $state ) {
		self::$bypass = true;
		self::$ticket = array(
			'user'   => (int) $user->ID,
			'secret' => wp_generate_password( 64, false ),
		);
		$signed       = wp_signon(
			array(
				'user_login'    => $user->user_login,
				'user_password' => self::$ticket['secret'],
				'remember'      => ! empty( $state['remember'] ),
			)
		);
		self::$ticket = null;
		self::$bypass = false;
		if ( is_wp_error( $signed ) ) {
			return $signed;
		}
		do_action( 'textlk_login_verified', $signed );
		return self::redirect_for( $signed, $state );
	}

	/** Where to send a user who just logged in: the requested page, through the same redirect filters as core and WooCommerce. */
	private static function redirect_for( \WP_User $user, array $state ): string {
		$requested = isset( $state['redirect'] ) ? (string) $state['redirect'] : '';
		$fallback  = user_can( $user, 'read' ) && ! ( class_exists( 'WooCommerce' ) && in_array( 'customer', (array) $user->roles, true ) )
			? admin_url()
			: ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' ) );

		if ( ! empty( $state['woo'] ) ) {
			$redirect = apply_filters( 'woocommerce_login_redirect', '' !== $requested ? $requested : $fallback, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook, respected on purpose.
		} else {
			$redirect = apply_filters( 'login_redirect', '' !== $requested ? $requested : $fallback, $requested, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, respected on purpose.
		}
		return wp_validate_redirect( (string) $redirect, $fallback );
	}

	private static function render( string $token, string $phone, string $error, string $notice ): void {
		$wp_error = new \WP_Error();
		if ( '' !== $error ) {
			$wp_error->add( 'textlk', esc_html( $error ) );
		}
		if ( '' !== $notice ) {
			$wp_error->add( 'textlk_notice', esc_html( $notice ), 'message' );
		}

		wp_add_inline_style( 'login', '.textlk-resend{margin-top:12px;text-align:center}' );
		login_header( __( 'Verify it’s you', 'textlk' ), '', $wp_error );
		$action = add_query_arg(
			array(
				'action' => self::ACTION,
				'tlk'    => $token,
			),
			wp_login_url()
		);
		?>
		<form name="textlk_otp" id="loginform" action="<?php echo esc_url( $action ); ?>" method="post" autocomplete="off">
			<p class="message">
				<?php
				/* translators: %s: masked phone number */
				echo esc_html( sprintf( __( 'Enter the code we sent by SMS to %s.', 'textlk' ), Phone::mask( $phone ) ) );
				?>
			</p>
			<p>
				<label for="textlk_code"><?php esc_html_e( 'Verification code', 'textlk' ); ?></label>
				<input type="text" name="textlk_code" id="textlk_code" class="input" inputmode="numeric" pattern="[0-9]*"
					autocomplete="one-time-code" maxlength="8" autofocus required />
			</p>
			<?php wp_nonce_field( 'textlk_otp_' . $token ); ?>
			<p class="submit">
				<input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify and log in', 'textlk' ); ?>" />
			</p>
		</form>
		<form action="<?php echo esc_url( $action ); ?>" method="post" class="textlk-resend">
			<?php wp_nonce_field( 'textlk_otp_' . $token ); ?>
			<button type="submit" name="textlk_resend" value="1" class="button-link"><?php esc_html_e( 'Resend code', 'textlk' ); ?></button>
		</form>
		<?php
		login_footer( 'textlk_code' );
	}

	private static function key( string $token ): string {
		return 'textlk_2fa_' . hash( 'sha256', $token );
	}
}
