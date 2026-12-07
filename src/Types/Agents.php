<?php
/**
 * Browser signatures, as rules.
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
 * The `user_agent` type: a piece of text, and anything whose user agent
 * has it in is covered.
 *
 * Every request says what made it -- `python-requests/2.31`, `curl/8.4`,
 * or the long line a real browser sends. A script rarely bothers to
 * pretend, so a rule on `python-requests` stops it whatever address it
 * turns up from next.
 *
 * It is the one kind of rule that can shut everybody out in a word. A
 * real browser's line has `Mozilla`, `AppleWebKit`, `Safari` and `Gecko` in
 * it whoever made the browser, so a rule on any of those is a rule on
 * every visitor. Anything an ordinary browser would say is therefore
 * refused, as is anything too short to be particular.
 *
 * @since 1.0.0
 */
final class Agents {

	/**
	 * The fewest characters a rule may have, unless the type says otherwise.
	 *
	 * Three letters are in most things: `bot` alone is in `Cubot`, a
	 * phone, and `Googlebot`, which is welcome to read the site.
	 *
	 * @since 1.0.0
	 */
	public const int MIN_LENGTH = 4;

	/**
	 * What ordinary visitors' browsers say.
	 *
	 * One of each kind that matters. A rule that is in any of them would
	 * stop the people the site is for.
	 *
	 * @since 1.0.0
	 */
	public const array ORDINARY = [
		'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
		'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
		'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
		'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0',
		'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
		'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
		'Mozilla/5.0 (iPad; CPU OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/131.0.0.0 Mobile/15E148 Safari/604.1',
		'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
		'Mozilla/5.0 (Linux; Android 14; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36',
		'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 OPR/116.0.0.0',
	];

	/**
	 * A rule as it is stored: lower case, with single spaces.
	 *
	 * @param string             $typed    What was typed.
	 * @param int                $min      The fewest characters it may have.
	 * @param array<int, string> $ordinary User agents it must not be in.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function normalize( string $typed, int $min = self::MIN_LENGTH, array $ordinary = self::ORDINARY ): string|Refusal {
		$value = self::spaced( $typed );

		if ( mb_strlen( $value ) < $min ) {
			return new Refusal( 'agent_short' );
		}

		foreach ( $ordinary as $agent ) {
			if ( str_contains( self::spaced( (string) $agent ), $value ) ) {
				return new Refusal( 'agent_ordinary' );
			}
		}

		return $value;
	}

	/**
	 * Whether a rule is in the visitor's user agent.
	 *
	 * @param string               $value A stored rule.
	 * @param array<string, mixed> $who   The visitor, with `user_agent`.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function matches( string $value, array $who ): bool {
		// Spaced as a rule is, so a rule of two words finds them however
		// far apart the agent put them.
		$agent = self::spaced( (string) ( $who['user_agent'] ?? '' ) );

		return '' !== $value && '' !== $agent && str_contains( $agent, $value );
	}

	/**
	 * Lower case, trimmed, every run of space one space.
	 *
	 * @param string $text Some text.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function spaced( string $text ): string {
		return strtolower( trim( (string) preg_replace( '/\s+/', ' ', $text ) ) );
	}
}
