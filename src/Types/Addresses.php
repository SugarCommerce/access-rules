<?php
/**
 * IP addresses and ranges of them, as rules.
 *
 * @package SugarCommerce\AccessRules\Types
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Types;

use SugarCommerce\AccessRules\Refusal;
use SugarCommerce\Network\IP;
use SugarCommerce\Network\Range;

/**
 * The `ip` type's reading, guards and matching.
 *
 * Reading an address or a range, giving it one spelling, and saying
 * whether a range holds an address are sugarcommerce/network's
 * (`IP::canonical()`, `Range`): a prefix, stars, or one address to another,
 * in either family, with an IPv4 address carried in an IPv6 one read as
 * itself.
 *
 * What is here is what a rule adds. A range too wide to be meant is
 * refused, and so is the server's own address; and how a stored value is
 * recognised as a range (MARKERS), so the store can keep the ranges apart
 * from the addresses it looks up.
 *
 * @since 1.0.0
 */
final class Addresses {

	/**
	 * The narrowest prefix a range may have, IPv4 and IPv6, and the most
	 * IPv4 addresses one written with a dash may span.
	 *
	 * A /8 is sixteen million addresses, which is already a whole network
	 * operator, and a /16 is the same order of mistake in IPv6. Anything
	 * wider is a slip of the finger -- /0 is everybody -- and a slip here
	 * shuts everybody out.
	 *
	 * @since 1.0.0
	 */
	public const int MIN_PREFIX_V4 = 8;

	/**
	 * The narrowest IPv6 prefix a range may have: see MIN_PREFIX_V4.
	 */
	public const int MIN_PREFIX_V6 = 16;

	/**
	 * The most IPv4 addresses a dashed range may span -- a /8's worth.
	 */
	public const int MAX_SPAN_V4 = 16777216;

	/**
	 * What marks a stored value as a range: a prefix, a star, or a dash.
	 *
	 * @since 1.0.0
	 */
	public const array MARKERS = [ '/', '*', '-' ];

	/**
	 * An IP address or a range of them, as stored, or why it is refused.
	 *
	 * @param string $typed What was typed: `203.0.113.9`, `203.0.113.0/24`,
	 *                      `203.0.113.*` or `203.0.113.1-203.0.113.50`.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function normalize( string $typed ): string|Refusal {
		$range = Range::normalize( $typed );

		// A star first is every network there is, and is said as that.
		if ( 1 === preg_match( '/^\*(?:\.(?:\d{1,3}|\*)){3}$/', trim( $typed ) ) ) {
			return new Refusal( 'range_too_wide' );
		}

		if ( null === $range ) {
			return new Refusal( 'not_ip' );
		}

		// The server itself, as an address or inside a range: blocking
		// 127.0.0.0/8 blocks WordPress's own requests to itself as surely
		// as 127.0.0.1 does.
		if ( IP::is_loopback( $range ) || IP::is_unspecified( $range ) ) {
			return new Refusal( 'local' );
		}

		// Too wide is the answer for half the internet, though the server
		// is in it too.
		if ( self::is_too_wide( $range ) ) {
			return new Refusal( 'range_too_wide' );
		}

		return self::takes_in_the_server( $range ) ? new Refusal( 'local' ) : $range;
	}

	/**
	 * Whether a range takes in a loopback or unspecified address.
	 *
	 * @param string $range A range in Range's spelling.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function takes_in_the_server( string $range ): bool {
		if ( ! Range::is_range( $range ) ) {
			return false;
		}

		foreach ( [ '127.0.0.1', '0.0.0.0', '::1', '::' ] as $local ) {
			if ( Range::contains( $range, $local ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a range, as stored, takes in too much of the internet.
	 *
	 * @param string $range A range in Range's spelling.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_too_wide( string $range ): bool {
		return match ( true ) {
			6 === Range::version( $range ) => Range::prefix( $range ) < self::MIN_PREFIX_V6,
			str_contains( $range, '/' )    => Range::prefix( $range ) < self::MIN_PREFIX_V4,
			default                        => Range::size( $range ) > self::MAX_SPAN_V4,
		};
	}

	/**
	 * Whether a stored value is a range and not one address.
	 *
	 * @param string $value A stored value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_range( string $value ): bool {
		return Range::is_range( $value );
	}

	/**
	 * How many addresses a stored IPv4 range covers.
	 *
	 * @param string $value A stored value.
	 *
	 * @return int Nought when it is not a range, and for an IPv6 one,
	 *             whose size is a number that tells nobody anything.
	 * @since 1.0.0
	 */
	public static function size( string $value ): int {
		return Range::is_range( $value ) ? (int) Range::size( $value ) : 0;
	}

	/**
	 * Whether a stored range holds the visitor's address.
	 *
	 * @param string               $range A stored range.
	 * @param array<string, mixed> $who   The visitor, with `ip`.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function in_range( string $range, array $who ): bool {
		return Range::is_range( $range ) && Range::contains( $range, (string) ( $who['ip'] ?? '' ) );
	}

	/**
	 * An IP address in its standard spelling, or '' when it is not one.
	 *
	 * @param string $ip What might be an address.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function address( string $ip ): string {
		return (string) IP::canonical( $ip );
	}
}
