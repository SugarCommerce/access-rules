<?php
/**
 * Email addresses, providers and endings, as rules.
 *
 * @package SugarCommerce\AccessRules\Types
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Types;

use SugarCommerce\AccessRules\Refusal;
use SugarCommerce\Network\Email;
use SugarCommerce\Network\Host;

/**
 * The `email`, `domain`, `tld` and `email_pattern` types' reading and keys.
 *
 * An address is parsed by sugarcommerce/network (`Email`), which also takes
 * its domain apart (`Host::parents()`, `suffixes()`, `from()`,
 * `is_hostname()`). The rules are the network package's: `@name` is a
 * provider and `.name` an ending, and a provider covers its subdomains.
 *
 * What is here is what a rule list needs beyond them. The network package
 * answers "does this address match this pattern", one pattern at a time; a
 * check cannot walk every rule, so each type says which stored values would
 * cover a visitor (every provider an address is at, every ending it has)
 * and the store is asked for those. And a lookup is lenient where a rule is
 * strict: an address too odd to parse still has its provider checked.
 *
 * @since 1.0.0
 */
final class Emails {

	/**
	 * An address as a rule holds it, or '' when it is not one.
	 *
	 * Lower case and nothing else. A `+tag` is left alone: `pat+x@` and
	 * `pat@` are one inbox at some providers and two people at others, and
	 * a rule that guessed would cover somebody nobody named.
	 *
	 * @param string $email An email address.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function key( string $email ): string {
		$parsed = '' !== trim( $email ) ? Email::parse( trim( $email ) ) : null;

		return null === $parsed ? '' : $parsed->normalized();
	}

	/**
	 * A visitor's address as it is looked up.
	 *
	 * Lenient where a rule is strict. What is stored was checked; what is
	 * looked up is whatever arrived, and an address too odd to pass --
	 * `a..b@spam.example` -- is still lower-cased and looked up, and its
	 * provider and ending still match. Refusing to look it up would let
	 * exactly the strangest addresses through. Only something with no `@`
	 * between two parts is nothing.
	 *
	 * @param string   $email What the visitor gave.
	 * @param callable $key   The strict reading: `( string ): string`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function lookup( string $email, callable $key ): string {
		$strict = (string) $key( $email );

		if ( '' !== $strict ) {
			return $strict;
		}

		$plain = strtolower( trim( $email ) );
		$at    = strrpos( $plain, '@' );

		return false !== $at && $at > 0 && $at < strlen( $plain ) - 1 ? $plain : '';
	}

	/**
	 * One person's address, as stored.
	 *
	 * @param string   $typed What was typed.
	 * @param callable $key   The strict reading: `( string ): string`.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function email( string $typed, callable $key ): string|Refusal {
		$email = (string) $key( $typed );

		if ( '' !== $email ) {
			return $email;
		}

		// The mistake worth a sentence of its own: a provider typed where
		// one person's address goes.
		return is_string( self::domain( $typed ) )
			? new Refusal( 'not_email', 'email_is_domain' )
			: new Refusal( 'not_email' );
	}

	/**
	 * An email provider as it is stored: `mailinator.com`.
	 *
	 * Typed with an `@` or `*@` in front or without, or pasted from an
	 * address bar. A whole address is refused rather than trimmed to its
	 * provider, because the two are very different sizes of rule and it
	 * should not be this that chooses.
	 *
	 * @param string $typed What was typed.
	 * @param int    $max   The longest a stored value may be.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function domain( string $typed, int $max = 150 ): string|Refusal {
		$domain = ltrim( trim( $typed ), '*@' );

		if ( str_contains( $domain, '@' ) ) {
			return new Refusal( 'not_domain', 'domain_is_email' );
		}

		// The network package takes off a scheme, a path and a port, which
		// are not part of the name.
		$domain = Host::from( $domain );

		// At least two parts, the last beginning with a letter: one part is
		// an ending, and a last part of digits is an IP address.
		if ( ! str_contains( $domain, '.' ) || ! self::is_hostname( $domain, $max ) || 1 !== preg_match( '/\.[a-z][a-z0-9-]*$/', $domain ) ) {
			return new Refusal( 'not_domain' );
		}

		return $domain;
	}

	/**
	 * An ending as it is stored: `xyz`, without its dot.
	 *
	 * @param string $typed What was typed.
	 * @param int    $max   The longest a stored value may be.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function tld( string $typed, int $max = 150 ): string|Refusal {
		$tld = trim( strtolower( trim( $typed ) ), '.' );

		// Its last part begins with a letter, which is what every real
		// ending does and what stops an IP address being taken for one.
		// And that last part is letters, or an internationalised ending in
		// its xn-- form. No ending has a hyphen in it otherwise, and without
		// this `python-requests` -- what a bot calls itself, typed into the
		// wrong kind of rule -- would be a rule that stops nobody.
		if ( ! self::is_hostname( $tld, $max ) || 1 !== preg_match( '/(^|\.)([a-z]+|xn--[a-z0-9-]+)$/', $tld ) ) {
			return new Refusal( 'not_tld' );
		}

		return $tld;
	}

	/**
	 * The providers an address is at: its own, and each one above it.
	 *
	 * `pat@mail.shady.example` is at `mail.shady.example` and at
	 * `shady.example`, so a rule on the second covers the first without
	 * anybody having to know which subdomain was used this time.
	 *
	 * @param string $email An address, already read by lookup().
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public static function domains( string $email ): array {
		return str_contains( $email, '@' ) ? Host::parents( $email ) : [];
	}

	/**
	 * The endings an address has, shortest first: `uk`, then `co.uk`.
	 *
	 * @param string $email An address, already read by lookup().
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public static function endings( string $email ): array {
		return str_contains( $email, '@' ) ? Host::suffixes( $email ) : [];
	}

	/**
	 * A pattern of any of the network package's four shapes, as stored:
	 * an address, `@domain` (that domain alone), `domain` (with its
	 * subdomains) or `.ending`.
	 *
	 * The `email_pattern` type, for a plugin that offers one box for all
	 * four rather than a type each.
	 *
	 * @param string $typed What was typed.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function pattern( string $typed ): string|Refusal {
		$pattern = Email::sanitize_pattern( trim( $typed ) );

		return null === $pattern || '' === $pattern ? new Refusal( 'not_email_pattern' ) : $pattern;
	}

	/**
	 * Every pattern of the four shapes that would cover an address: the
	 * address, `@` and its domain, each provider it is at, and each ending
	 * with its dot.
	 *
	 * The same answer `Email::matches_pattern()` gives one pattern at a
	 * time, as keys a store can look up at once.
	 *
	 * @param string $email An address.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public static function pattern_keys( string $email ): array {
		$parsed = '' !== trim( $email ) ? Email::parse( trim( $email ) ) : null;

		if ( null === $parsed || ! $parsed->valid() ) {
			return [];
		}

		$address = $parsed->normalized();

		return array_values(
			array_unique(
				array_merge(
					[ $address, '@' . $parsed->domain() ],
					Host::parents( $address ),
					array_map( static fn( string $ending ): string => '.' . $ending, Host::suffixes( $address ) )
				)
			)
		);
	}

	/**
	 * Whether a string is a host name a rule can hold.
	 *
	 * @param string $name What might be one.
	 * @param int    $max  The longest a stored value may be.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_hostname( string $name, int $max ): bool {
		return strlen( $name ) <= $max && Host::is_hostname( $name );
	}
}
