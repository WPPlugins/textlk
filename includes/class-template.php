<?php
/**
 * Replaces [placeholders] in message templates.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Template {

	/**
	 * @param string $template Text containing [placeholders].
	 * @param array  $vars     placeholder => value (without brackets).
	 */
	public static function render( string $template, array $vars ): string {
		$pairs = array();
		foreach ( $vars as $key => $value ) {
			$pairs[ '[' . $key . ']' ] = is_scalar( $value ) ? (string) $value : '';
		}
		$text = strtr( $template, $pairs );
		// Collapse whitespace left by empty placeholders.
		return trim( preg_replace( '/[ \t]{2,}/', ' ', $text ) );
	}

	/** Site name decoded for plain-text use. */
	public static function site_name(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
