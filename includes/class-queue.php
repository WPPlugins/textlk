<?php
/**
 * Background work. Uses Action Scheduler (bundled with WooCommerce) so order
 * notifications never slow down checkout or the admin order screen. Without
 * Action Scheduler the job simply runs inline.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Queue {

	public const GROUP = 'textlk';

	/**
	 * Queue a hook to run once in the background.
	 *
	 * @param string $hook Action hook.
	 * @param array  $args Positional args (scalars only).
	 */
	public static function push( string $hook, array $args = array() ): void {
		if ( 0 !== strpos( $hook, 'textlk_' ) ) {
			return; // Only this plugin's own jobs.
		}
		if ( function_exists( 'as_enqueue_async_action' ) && apply_filters( 'textlk_use_queue', true, $hook ) ) {
			// $unique = true: identical pending jobs (same hook + args) are not duplicated.
			as_enqueue_async_action( $hook, $args, self::GROUP, true );
			return;
		}
		do_action_ref_array( $hook, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Restricted to textlk_ hooks above.
	}

	public static function cancel_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}
}
