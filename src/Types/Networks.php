<?php
/**
 * Networks, as rules: autonomous system numbers.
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
 * The `asn` type: every address on one network, by its autonomous system
 * number -- a hosting company, a VPN provider, a mobile carrier.
 *
 * Typed as `AS15169`, `as15169` or `15169` and stored one way, `AS15169`,
 * which is how IPinfo, ProxyCheck and sugarcommerce/ip-lookup's Result
 * write it. Where a visitor's network comes from -- a lookup service, a
 * header only believed from Cloudflare -- is the plugin's: a rule matches
 * the `asn` it is handed and nothing else, and no `asn` is no match.
 *
 * A number no visitor can arrive from is refused: the ones IANA's
 * special-purpose registry sets aside (private use, documentation,
 * AS_TRANS, the reserved ends of each range), and the block IANA holds
 * back between them. A rule on one would stop nobody, and is most often a
 * number copied from an internal router.
 *
 * @since 1.0.0
 */
final class Networks {

	/**
	 * The largest number there is: 32 bits (RFC 6793).
	 *
	 * @since 1.0.0
	 */
	public const int MAX = 4294967295;

	/**
	 * Numbers no public network has, first and last of each run.
	 *
	 * IANA's "Special-Purpose AS Numbers" registry and the "Reserved" rows
	 * of its AS numbers registry. AS112 (RFC 7534) is special-purpose but
	 * real -- it answers misdirected DNS -- so it is not here.
	 *
	 * @since 1.0.0
	 */
	public const array RESERVED = [
		[ 0, 0 ],                   // Reserved: RFC 7607.
		[ 23456, 23456 ],           // AS_TRANS: RFC 6793.
		[ 64496, 64511 ],           // Documentation: RFC 5398.
		[ 64512, 65534 ],           // Private use: RFC 6996.
		[ 65535, 65535 ],           // Reserved: RFC 7300.
		[ 65536, 65551 ],           // Documentation: RFC 5398.
		[ 65552, 131071 ],          // Reserved by IANA.
		[ 4200000000, 4294967294 ], // Private use: RFC 6996.
		[ 4294967295, 4294967295 ], // Reserved: RFC 7300.
	];

	/**
	 * A network as it is stored: `AS` and the number, no leading zeros.
	 *
	 * @param string $typed What was typed: `AS15169`, `as15169`, `AS 15169`
	 *                      or `15169`.
	 *
	 * @return string|Refusal `not_asn` for what is not a number in range,
	 *                        `asn_reserved` for one no network has.
	 * @since 1.0.0
	 */
	public static function normalize( string $typed ): string|Refusal {
		$number = 1 === preg_match( '/^\s*(?:AS\s?)?(\d{1,10})\s*$/iD', $typed, $match ) ? (int) $match[1] : null;

		if ( null === $number || $number > self::MAX ) {
			return new Refusal( 'not_asn' );
		}

		return self::is_reserved( $number ) ? new Refusal( 'asn_reserved' ) : 'AS' . $number;
	}

	/**
	 * The visitor's network as the one key a rule is looked up by.
	 *
	 * @param array<string, mixed> $who The visitor, with `asn`.
	 *
	 * @return array<int, string> `AS15169`, or nothing.
	 * @since 1.0.0
	 */
	public static function keys( array $who ): array {
		return array_values( array_filter( [ self::read( $who['asn'] ?? '' ) ] ) );
	}

	/**
	 * A visitor's network as a rule would hold it, read leniently: the
	 * number, `AS15169`, or an organisation line that starts with it
	 * (`AS15169 Google LLC`, as IPinfo's free plan writes it).
	 *
	 * @param mixed $asn What the plugin learnt.
	 *
	 * @return string `AS15169`, or '' for nothing a rule could hold --
	 *                unknown, malformed, private or reserved. Cloudflare
	 *                says 0 when it does not know.
	 * @since 1.0.0
	 */
	public static function read( mixed $asn ): string {
		if ( ! is_scalar( $asn ) || 1 !== preg_match( '/^\s*(?:AS\s?)?(\d{1,10})(?:\s|$)/i', (string) $asn, $match ) ) {
			return '';
		}

		$normal = self::normalize( $match[1] );

		return is_string( $normal ) ? $normal : '';
	}

	/**
	 * Whether no public network has a number.
	 *
	 * @param int $number The number.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_reserved( int $number ): bool {
		foreach ( self::RESERVED as [ $first, $last ] ) {
			if ( $number >= $first && $number <= $last ) {
				return true;
			}
		}

		return false;
	}
}
