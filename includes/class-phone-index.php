<?php
/**
 * Fast, unique "mobile number → user" lookup.
 *
 * One small table, one row per user, with a UNIQUE index on the number, so a
 * number can belong to one account only and a lookup is a single indexed read
 * (user-meta queries scan wp_usermeta and get slow on large stores).
 *
 * The user meta "mobile_phone" (plugin 1.x key) is kept as a mirror, so
 * exports and other plugins still see the number. Writes from other code to
 * that meta are picked up by the hooks below.
 *
 * "verified" means the number was proven by an SMS code (registration, or
 * later the sign-in / My Account flows). Numbers imported from 1.x or typed by
 * an admin are not verified.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Phone_Index {

	public const DB_VERSION   = '1';
	public const DB_OPTION    = 'textlk_phones_db';
	public const META         = 'mobile_phone';
	public const JOB_BACKFILL = 'textlk_phone_backfill';
	public const CURSOR       = 'textlk_phone_backfill_cursor'; // Last user ID done; option removed when finished.
	public const CONFLICTS    = 'textlk_phone_conflicts';       // [ number => [ user IDs ] ].

	private const BATCH = 500;

	/** @var bool Set while this class writes the meta itself, so the meta hooks don't echo it back. */
	private static $writing = false;

	/** Users are network-wide on multisite, so the table is too. */
	public static function table(): string {
		global $wpdb;
		return $wpdb->base_prefix . 'textlk_phones';
	}

	public static function init(): void {
		add_action( 'added_user_meta', array( __CLASS__, 'on_meta_change' ), 10, 4 );
		add_action( 'updated_user_meta', array( __CLASS__, 'on_meta_change' ), 10, 4 );
		add_action( 'deleted_user_meta', array( __CLASS__, 'on_meta_delete' ), 10, 3 );
		add_action( 'deleted_user', array( __CLASS__, 'remove' ), 10, 1 );
		add_action( self::JOB_BACKFILL, array( __CLASS__, 'backfill' ) );
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				user_id bigint(20) unsigned NOT NULL,
				phone varchar(20) NOT NULL,
				verified tinyint(1) unsigned NOT NULL DEFAULT 0,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (user_id),
				UNIQUE KEY phone (phone)
			) {$charset};"
		);

		$first = false === get_option( self::DB_OPTION );
		update_option( self::DB_OPTION, self::DB_VERSION, false );

		if ( $first ) {
			update_option( self::CURSOR, 0, false );
			self::schedule_backfill();
		}
	}

	/* ---------------- Reads ---------------- */

	/**
	 * The account that owns a number.
	 *
	 * @param string $phone         Normalised number (digits, with country code).
	 * @param bool   $verified_only Only numbers proven by an SMS code.
	 */
	public static function owner( string $phone, bool $verified_only = false ): ?int {
		global $wpdb;
		$phone = self::clean( $phone );
		if ( '' === $phone ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, single indexed read.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, verified FROM %i WHERE phone = %s', self::table(), $phone ) );
		if ( ! $row || ( $verified_only && ! (int) $row->verified ) ) {
			return null;
		}
		return (int) $row->user_id;
	}

	/**
	 * A user's indexed number.
	 *
	 * @param int $user_id User.
	 * @return array{phone:string,verified:bool}|null
	 */
	public static function of_user( int $user_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, primary-key read.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT phone, verified FROM %i WHERE user_id = %d', self::table(), $user_id ) );
		return $row ? array(
			'phone'    => (string) $row->phone,
			'verified' => (bool) (int) $row->verified,
		) : null;
	}

	/* ---------------- Writes ---------------- */

	/**
	 * Give a user a number.
	 *
	 * @param int    $user_id  User.
	 * @param string $phone    Normalised number.
	 * @param bool   $verified Proven by an SMS code in this request.
	 * @return string 'ok', 'taken' (another account has it) or 'invalid'.
	 */
	public static function set( int $user_id, string $phone, bool $verified ): string {
		$status = self::write_row( $user_id, $phone, $verified );
		if ( 'ok' === $status ) {
			self::$writing = true;
			update_user_meta( $user_id, self::META, self::clean( $phone ) );
			self::$writing = false;
		}
		return $status;
	}

	/** @param int $user_id User (also hooked to "deleted_user"). */
	public static function remove( $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
	}

	/**
	 * Insert or update one row. The database's UNIQUE index is the final
	 * judge, so two requests racing for one number can't both win.
	 */
	private static function write_row( int $user_id, string $phone, bool $verified ): string {
		global $wpdb;
		$phone = self::clean( $phone );
		if ( $user_id <= 0 || '' === $phone ) {
			return 'invalid';
		}

		$owner = self::owner( $phone );
		if ( null !== $owner && $owner !== $user_id ) {
			return 'taken';
		}

		$current = self::of_user( $user_id );
		// Re-saving the same number never loses an earlier verification.
		$keep_verified = $current && $current['phone'] === $phone && $current['verified'];
		$data          = array(
			'user_id'    => $user_id,
			'phone'      => $phone,
			'verified'   => ( $verified || $keep_verified ) ? 1 : 0,
			'updated_at' => current_time( 'mysql', true ),
		);

		$suppress = $wpdb->suppress_errors( true );
		if ( $current ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$done = $wpdb->update( self::table(), $data, array( 'user_id' => $user_id ), array( '%d', '%s', '%d', '%s' ), array( '%d' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$done = $wpdb->insert( self::table(), $data, array( '%d', '%s', '%d', '%s' ) );
		}
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );

		if ( false === $done ) {
			return false !== stripos( $error, 'duplicate' ) ? 'taken' : 'invalid';
		}
		return 'ok';
	}

	/* ---------------- Keeping in step with the meta ---------------- */

	/**
	 * Another plugin (or an admin screen) changed "mobile_phone".
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $user_id    User.
	 * @param string $meta_key   Key.
	 * @param mixed  $meta_value Value.
	 */
	public static function on_meta_change( $meta_id, $user_id, $meta_key, $meta_value ): void {
		if ( self::META !== $meta_key || self::$writing ) {
			return;
		}
		$phone = is_scalar( $meta_value ) ? Phone::normalize( (string) $meta_value ) : null;
		if ( ! $phone ) {
			self::remove( (int) $user_id );
			return;
		}
		if ( 'taken' === self::write_row( (int) $user_id, $phone, false ) ) {
			self::add_conflict( $phone, (int) $user_id );
		}
	}

	/**
	 * @param int[]  $meta_ids Meta IDs.
	 * @param int    $user_id  User.
	 * @param string $meta_key Key.
	 */
	public static function on_meta_delete( $meta_ids, $user_id, $meta_key ): void {
		if ( self::META === $meta_key && ! self::$writing ) {
			self::remove( (int) $user_id );
		}
	}

	/* ---------------- Backfill (existing users) ---------------- */

	/**
	 * Index existing numbers in batches. Runs in the background (Action
	 * Scheduler, or WP-Cron without WooCommerce), resumes where it stopped,
	 * and never blocks a page load.
	 */
	public static function backfill(): void {
		global $wpdb;
		$cursor = get_option( self::CURSOR );
		if ( false === $cursor ) {
			return; // Finished.
		}
		$cursor = (int) $cursor;
		$start  = microtime( true );

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off batched import; meta_key is indexed.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id > %d ORDER BY user_id ASC LIMIT %d", self::META, $cursor, self::BATCH ) );

			$got = count( (array) $rows );
			foreach ( (array) $rows as $row ) {
				$cursor = (int) $row->user_id;
				$phone  = Phone::normalize( (string) $row->meta_value );
				if ( $phone && 'taken' === self::write_row( $cursor, $phone, false ) ) {
					self::add_conflict( $phone, $cursor );
				}
			}
			update_option( self::CURSOR, $cursor, false );
		} while ( self::BATCH === $got && microtime( true ) - $start < 20 );

		if ( self::BATCH === $got ) {
			self::schedule_backfill(); // More to do: next run.
		} else {
			delete_option( self::CURSOR );
		}
	}

	public static function backfill_pending(): bool {
		return false !== get_option( self::CURSOR );
	}

	private static function schedule_backfill(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			Queue::push( self::JOB_BACKFILL );
		} elseif ( ! wp_next_scheduled( self::JOB_BACKFILL ) ) {
			wp_schedule_single_event( time() + 10, self::JOB_BACKFILL );
		}
	}

	/* ---------------- Duplicates (shown to the admin, never merged) ---------------- */

	private static function add_conflict( string $phone, int $user_id ): void {
		$all   = (array) get_option( self::CONFLICTS, array() );
		$users = isset( $all[ $phone ] ) ? (array) $all[ $phone ] : array();
		$owner = self::owner( $phone );
		foreach ( array( $owner, $user_id ) as $id ) {
			if ( $id && ! in_array( (int) $id, $users, true ) ) {
				$users[] = (int) $id;
			}
		}
		$all[ $phone ] = $users;
		update_option( self::CONFLICTS, $all, false );
	}

	/**
	 * Numbers that more than one account still has, re-checked on every call so
	 * fixed ones drop off by themselves.
	 *
	 * @return array<string,int[]>
	 */
	public static function conflicts(): array {
		$all = (array) get_option( self::CONFLICTS, array() );
		if ( ! $all ) {
			return array();
		}
		$still = array();
		foreach ( $all as $phone => $ids ) {
			$left = array();
			foreach ( (array) $ids as $id ) {
				$meta = Phone::normalize( (string) get_user_meta( (int) $id, self::META, true ) );
				if ( (string) $phone === (string) $meta ) {
					$left[] = (int) $id;
				}
			}
			if ( count( $left ) > 1 ) {
				$still[ (string) $phone ] = $left;
			} elseif ( 1 === count( $left ) && self::owner( (string) $phone ) !== $left[0] ) {
				self::write_row( $left[0], (string) $phone, false ); // The one account left gets the number.
			}
		}
		if ( $still !== $all ) {
			if ( $still ) {
				update_option( self::CONFLICTS, $still, false );
			} else {
				delete_option( self::CONFLICTS );
			}
		}
		return $still;
	}

	private static function clean( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone );
		return ( strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ) ? $digits : '';
	}
}
