<?php
/**
 * Countries, as rules.
 *
 * @package SugarCommerce\AccessRules\Types
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Types;

use SugarCommerce\AccessRules\Refusal;

/**
 * The `country` type: a two-letter code, typed as the code or the name.
 *
 * Which countries there are is the plugin's list (sugarcommerce/geo's by
 * default), so a plugin that filters its countries offers the same ones
 * here. Where a visitor's country comes from -- an address they gave, a
 * header only believed from a trusted proxy -- is the plugin's too: a
 * rule matches the `country` it is handed and nothing else.
 *
 * @since 1.0.0
 */
final class Countries {

	/**
	 * A country as it is stored: its two-letter code, in capitals.
	 *
	 * Typed as the code or as the name, since somebody thinking "stop
	 * Freedonia" is not thinking in ISO 3166.
	 *
	 * @param string                $typed     What was typed.
	 * @param array<string, string> $countries Code => name.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function normalize( string $typed, array $countries ): string|Refusal {
		$typed = trim( $typed );
		$code  = strtoupper( $typed );

		if ( isset( $countries[ $code ] ) ) {
			return $code;
		}

		foreach ( $countries as $code => $name ) {
			if ( 0 === strcasecmp( $typed, (string) $name ) ) {
				return (string) $code;
			}
		}

		return new Refusal( 'not_country' );
	}

	/**
	 * The visitor's country as the one key a rule is looked up by.
	 *
	 * @param array<string, mixed> $who The visitor, with `country`.
	 *
	 * @return array<int, string> The code in capitals, or nothing.
	 * @since 1.0.0
	 */
	public static function keys( array $who ): array {
		return array_values( array_filter( [ strtoupper( trim( (string) ( $who['country'] ?? '' ) ) ) ] ) );
	}

	/**
	 * A country as it is shown: "France (FR)".
	 *
	 * @param string                $code      The stored code.
	 * @param array<string, string> $countries Code => name.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function show( string $code, array $countries ): string {
		$name = (string) ( $countries[ $code ] ?? '' );

		return '' !== $name && $name !== $code ? $name . ' (' . $code . ')' : $code;
	}
}
