<?php
/**
 * Reading a pasted line as the type it looks like.
 *
 * @package SugarCommerce\AccessRules\Traits\Types
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Traits\Types;

use SugarCommerce\AccessRules\Refusal;
use SugarCommerce\AccessRules\Types\Addresses;

/**
 * For a box that takes a list -- a spreadsheet's column, an email's worth
 * of addresses -- with no type chosen for each line.
 *
 * @since 1.0.0
 */
trait Detecting {

	/**
	 * Which type a pasted line is.
	 *
	 * Read in the order that cannot be mistaken first: only an email has an
	 * `@` in the middle, and only an address parses as one. After that it
	 * is how the line was written -- two capital letters is how a country
	 * code is written and `uk` or `.uk` is how an ending is -- so `IO` is
	 * the British Indian Ocean Territory and `io` is the ending, and `USA`
	 * is a country and `usa` an ending. `AS15169` is a network.
	 *
	 * @param string $line One line, as pasted.
	 *
	 * @return string The plugin's type for it, or '' when it offers none.
	 * @since 1.0.0
	 */
	public function detect( string $line ): string {
		$line = trim( $line );
		$kind = match ( true ) {
			// "*@mailinator.com" is how everyone at a provider is written by
			// somebody used to wildcards.
			str_starts_with( $line, '*@' )                    => 'domain',
			str_contains( ltrim( $line, '@' ), '@' )          => 'email',
			str_starts_with( $line, '@' )                     => 'domain',

			// An address or a range -- or something plainly meant as one
			// and refused for what it would do, which should be said as
			// that and not as "this is not an email ending".
			self::looks_like_ip( $line )                      => 'ip',

			// A network: `AS` and a number is nothing else, and a bare
			// number is no email ending, so it is one too -- where the
			// plugin offers networks.
			1 === preg_match( '/^AS\s?\d+$/iD', $line )       => 'asn',
			ctype_digit( $line ) && '' !== $this->key_for( 'asn' ) => 'asn',
			1 === preg_match( '/^[A-Z]{2}$/', $line )         => 'country',

			// Three capitals that name one -- "USA", "UAE" -- are a country
			// as written; "COM" is not one, and is an ending.
			1 === preg_match( '/^[A-Z]{3}$/', $line ) && $this->is_country( $line ) => 'country',

			// A country by its name. No ending is spelt like one, and
			// "France" read as an ending would block nobody.
			strlen( $line ) > 3 && ! str_starts_with( $line, '.' ) && $this->is_country( $line ) => 'country',
			str_starts_with( $line, '.' ) || ! str_contains( $line, '.' ) => 'tld',
			default                                           => 'domain',
		};

		return $this->key_for( $kind );
	}

	/**
	 * Whether a line is an address or a range, or plainly meant as one.
	 *
	 * @param string $line One line.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function looks_like_ip( string $line ): bool {
		$address = Addresses::normalize( $line );

		return ! $address instanceof Refusal || 'not_ip' !== $address->reason;
	}

	/**
	 * Whether a line is a country the plugin's country type takes.
	 *
	 * @param string $line One line.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function is_country( string $line ): bool {
		$key = $this->key_for( 'country' );

		return '' !== $key && is_string( $this->normalize( $key, $line ) );
	}

	/**
	 * The plugin's type for a built-in kind.
	 *
	 * The four email kinds fall back to `email_pattern`, which takes all of
	 * them, when the plugin offers that instead.
	 *
	 * @param string $kind A built-in kind.
	 *
	 * @return string '' when the plugin offers nothing of the kind.
	 * @since 1.0.0
	 */
	private function key_for( string $kind ): string {
		$types = $this->all();

		foreach ( [ $kind, 'email_pattern' ] as $wanted ) {
			foreach ( $types as $key => $type ) {
				if ( $wanted === $type['kind'] && false !== $type['detect'] ) {
					return (string) $key;
				}
			}

			if ( ! in_array( $kind, [ 'email', 'domain', 'tld' ], true ) ) {
				break;
			}
		}

		return '';
	}
}
