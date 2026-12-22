<?php
/**
 * Delivery log in its own small table (never in wp_options / postmeta),
 * pruned daily. OTP bodies are never stored.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Logger {

	public const DB_VERSION = '2';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'textlk_log';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				channel varchar(20) NOT NULL DEFAULT '',
				type varchar(20) NOT NULL DEFAULT '',
				recipients text NOT NULL,
				recipient_count int(10) unsigned NOT NULL DEFAULT 0,
				message text NOT NULL,
				status varchar(20) NOT NULL DEFAULT '',
				response varchar(255) NOT NULL DEFAULT '',
				context varchar(191) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at)
			) {$charset};"
		);

		update_option( 'textlk_db_version', self::DB_VERSION, false );
	}

	public static function log( Message $message, Result $result ): void {
		if ( ! apply_filters( 'textlk_enable_log', true, $message, $result ) ) {
			return;
		}

		global $wpdb;
		$context = array();
		foreach ( $message->context as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$context[] = $k . '=' . $v;
			}
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'created_at'      => current_time( 'mysql', true ),
				'channel'         => substr( $result->channel, 0, 20 ),
				'type'            => substr( $message->type, 0, 20 ),
				'recipients'      => implode( ',', array_slice( $message->to, 0, 50 ) ) . ( count( $message->to ) > 50 ? ',…' : '' ),
				'recipient_count' => count( $message->to ),
				'message'         => $message->sensitive ? '[redacted]' : $message->text,
				'status'          => $result->ok ? 'sent' : 'failed',
				'response'        => substr( wp_strip_all_tags( $result->message ), 0, 255 ),
				'context'         => substr( implode( ' ', $context ), 0, 191 ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Record a non-message event (e.g. OTP verification results), kept on this site only.
	 *
	 * @param string $type    Event type, e.g. "verification".
	 * @param string $phone   Normalised phone.
	 * @param string $status  verified | failed | blocked.
	 * @param string $detail  Reason code.
	 * @param array  $context Extra key=value pairs.
	 */
	public static function event( string $type, string $phone, string $status, string $detail = '', array $context = array() ): void {
		if ( ! apply_filters( 'textlk_enable_log', true, null, null ) ) {
			return;
		}
		global $wpdb;
		$pairs = array();
		foreach ( $context as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$pairs[] = $k . '=' . $v;
			}
		}
		$pairs[] = 'ip=' . Rate_Limiter::client_ip();

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'created_at'      => current_time( 'mysql', true ),
				'channel'         => '',
				'type'            => substr( $type, 0, 20 ),
				'recipients'      => $phone,
				'recipient_count' => 1,
				'message'         => '',
				'status'          => substr( $status, 0, 20 ),
				'response'        => substr( $detail, 0, 255 ),
				'context'         => substr( implode( ' ', $pairs ), 0, 191 ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/** @return array<int, object> */
	public static function recent( int $limit = 100, int $offset = 0 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, $offset ) );
		return is_array( $rows ) ? $rows : array();
	}

	public static function count(): int {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/** @return array<string, string> Log types => labels (for filters). */
	public static function types(): array {
		return array(
			'otp'           => __( 'Verification code', 'textlk' ),
			'verification'  => __( 'Verification attempt', 'textlk' ),
			'transactional' => __( 'Order update', 'textlk' ),
			'campaign'      => __( 'Bulk message', 'textlk' ),
			'test'          => __( 'Test', 'textlk' ),
		);
	}

	/**
	 * A row's stored details ("purpose=signin ip=…", "order=12 status=processing") in plain words.
	 *
	 * @return array{label:string,ip:string}
	 */
	public static function context_text( string $context ): array {
		$purposes = array(
			'login'    => __( 'Login (2-step)', 'textlk' ),
			'register' => __( 'Registration', 'textlk' ),
			'checkout' => __( 'Checkout', 'textlk' ),
			'signin'   => __( 'Mobile sign-in', 'textlk' ),
			'link'     => __( 'Number confirmed in My Account', 'textlk' ),
		);
		$parts    = array();
		$ip       = '';
		foreach ( preg_split( '/\s+/', trim( $context ) ) as $pair ) {
			if ( false === strpos( $pair, '=' ) ) {
				continue;
			}
			list( $key, $value ) = explode( '=', $pair, 2 );
			switch ( $key ) {
				case 'purpose':
					$parts[] = $purposes[ $value ] ?? $value;
					break;
				case 'ip':
					$ip = $value;
					break;
				case 'order':
					/* translators: %s: order number */
					$parts[] = sprintf( __( 'Order #%s', 'textlk' ), $value );
					break;
				case 'status':
					$parts[] = function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $value ) : $value;
					break;
				case 'admin':
					$parts[] = __( 'Shop team alert', 'textlk' );
					break;
				default:
					$parts[] = $key . ': ' . $value;
			}
		}
		return array(
			'label' => implode( ' · ', $parts ),
			'ip'    => $ip,
		);
	}

	/** @return array<string, string> Statuses => labels (for filters). */
	public static function statuses(): array {
		return array(
			'sent'     => __( 'Sent', 'textlk' ),
			'failed'   => __( 'Failed', 'textlk' ),
			'verified' => __( 'Verified', 'textlk' ),
			'blocked'  => __( 'Blocked', 'textlk' ),
		);
	}

	/**
	 * Plain-language reason for a logged result code (unknown text is shown as is).
	 *
	 * For "sent" rows the gateway's reply is not shown: Text.lk answers
	 * "successfully delivered" as soon as it accepts a message, which is not
	 * proof the phone received it. Until delivery reports exist (roadmap),
	 * say exactly what we know.
	 *
	 * @param string $code   Code or API message.
	 * @param string $status Row status (sent, failed, verified, blocked).
	 */
	public static function reason( string $code, string $status = '' ): string {
		if ( 'sent' === $status ) {
			return __( 'Accepted by Text.lk for delivery', 'textlk' );
		}
		$reasons = array(
			'country'             => __( 'Country not allowed', 'textlk' ),
			'captcha_missing'     => __( 'CAPTCHA not completed', 'textlk' ),
			'captcha_failed'      => __( 'CAPTCHA check failed', 'textlk' ),
			'captcha_unavailable' => __( 'CAPTCHA service unreachable', 'textlk' ),
			'cooldown'            => __( 'Resend requested too soon', 'textlk' ),
			'rate_limited'        => __( 'Too many requests (number or IP limit)', 'textlk' ),
			'global_cap'          => __( 'Site-wide hourly limit reached', 'textlk' ),
			'expired'             => __( 'Code expired or not requested', 'textlk' ),
			'mismatch'            => __( 'Wrong code entered', 'textlk' ),
			'locked'              => __( 'Too many wrong attempts', 'textlk' ),
			'missing'             => __( 'No code entered', 'textlk' ),
			'bad_purpose'         => __( 'Invalid request', 'textlk' ),
			'not_ready'           => __( 'SMS not set up (token or sender ID missing)', 'textlk' ),
			'no_token'            => __( 'API token missing', 'textlk' ),
			'no_recipients'       => __( 'No valid recipients', 'textlk' ),
			'http_error'          => __( 'Could not reach Text.lk', 'textlk' ),
			'bad_response'        => __( 'Unexpected reply from Text.lk', 'textlk' ),
		);
		return $reasons[ $code ] ?? $code;
	}

	/**
	 * Keep only valid filter values.
	 *
	 * @param array $in Raw values (type, status, from, to, q).
	 * @return array{type?:string, status?:string, from?:string, to?:string, q?:string}
	 */
	public static function filters( array $in ): array {
		$f = array();
		if ( isset( $in['type'] ) && isset( self::types()[ $in['type'] ] ) ) {
			$f['type'] = (string) $in['type'];
		}
		if ( isset( $in['status'] ) && isset( self::statuses()[ $in['status'] ] ) ) {
			$f['status'] = (string) $in['status'];
		}
		foreach ( array( 'from', 'to' ) as $k ) {
			if ( isset( $in[ $k ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $in[ $k ] ) ) {
				$f[ $k ] = (string) $in[ $k ];
			}
		}
		$q = isset( $in['q'] ) ? substr( (string) preg_replace( '/\D+/', '', (string) $in['q'] ), 0, 15 ) : '';
		$q = ltrim( $q, '0' ); // Local format (0771…) matches stored international numbers (94771…).
		if ( '' !== $q ) {
			$f['q'] = $q;
		}
		return $f;
	}

	/**
	 * WHERE clause + values for filters (dates are the site's local days).
	 *
	 * @param array $f Output of filters().
	 * @return array{0:string, 1:array}
	 */
	private static function where( array $f ): array {
		global $wpdb;
		$sql  = array();
		$args = array();
		if ( isset( $f['type'] ) ) {
			$sql[]  = 'type = %s';
			$args[] = $f['type'];
		}
		if ( isset( $f['status'] ) ) {
			$sql[]  = 'status = %s';
			$args[] = $f['status'];
		}
		if ( isset( $f['from'] ) ) {
			$sql[]  = 'created_at >= %s';
			$args[] = get_gmt_from_date( $f['from'] . ' 00:00:00' );
		}
		if ( isset( $f['to'] ) ) {
			$sql[]  = 'created_at <= %s';
			$args[] = get_gmt_from_date( $f['to'] . ' 23:59:59' );
		}
		if ( isset( $f['q'] ) ) {
			$sql[]  = 'recipients LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $f['q'] ) . '%';
		}
		return array( $sql ? ' WHERE ' . implode( ' AND ', $sql ) : '', $args );
	}

	/**
	 * Filtered rows, newest first.
	 *
	 * @param array $f      Output of filters().
	 * @param int   $limit  Max rows.
	 * @param int   $offset Offset.
	 * @return array<int, object>
	 */
	public static function search( array $f, int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		list( $where, $args ) = self::where( $f );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only placeholders; every value is bound.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i' . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d', array_merge( array( self::table() ), $args, array( $limit, $offset ) ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/** @param array $f Output of filters(). */
	public static function total( array $f ): int {
		global $wpdb;
		list( $where, $args ) = self::where( $f );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only placeholders; every value is bound.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i' . $where, array_merge( array( self::table() ), $args ) ) );
	}

	/**
	 * Totals and SMS per day for the Logs summary, over the days the log keeps (at most 30).
	 * Days follow the site's time zone; days with nothing sent are included as 0.
	 *
	 * @return array{days:int,sms:int,failed:int,codes:int,verified:int,blocked:int,daily:array<string,int>}
	 */
	public static function summary(): array {
		global $wpdb;
		$days   = min( 30, max( 1, (int) Settings::get( 'log_days', 7 ) ) );
		$offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$today  = strtotime( gmdate( 'Y-m-d', time() + $offset ) . ' 00:00:00 UTC' ); // Local midnight, as a UTC timestamp of that date.
		$from   = gmdate( 'Y-m-d H:i:s', $today - ( $days - 1 ) * DAY_IN_SECONDS - $offset );

		$out = array(
			'days'     => $days,
			'sms'      => 0,
			'failed'   => 0,
			'codes'    => 0,
			'verified' => 0,
			'blocked'  => 0,
			'daily'    => array(),
		);
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out['daily'][ gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS ) ] = 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live admin figures.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, type, status, COUNT(*) AS n, SUM(recipient_count) AS r FROM %i WHERE created_at >= %s GROUP BY d, type, status',
				$offset,
				self::table(),
				$from
			)
		);
		foreach ( (array) $rows as $row ) {
			$n = (int) $row->n;
			if ( 'verification' === $row->type ) {
				if ( 'verified' === $row->status ) {
					$out['verified'] += $n;
				} elseif ( 'blocked' === $row->status ) {
					$out['blocked'] += $n;
				}
				continue;
			}
			if ( 'sent' === $row->status ) {
				$sms         = max( $n, (int) $row->r );
				$out['sms'] += $sms;
				if ( isset( $out['daily'][ $row->d ] ) ) {
					$out['daily'][ $row->d ] += $sms;
				}
				if ( 'otp' === $row->type ) {
					$out['codes'] += $n;
				}
			} elseif ( 'failed' === $row->status ) {
				$out['failed'] += $n;
			}
		}
		return $out;
	}

	public static function prune(): void {
		global $wpdb;
		$days  = max( 1, (int) Settings::get( 'log_days', 7 ) );
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}

	public static function clear(): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
}
