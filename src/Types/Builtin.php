<?php
/**
 * The kinds of rule that come with the library.
 *
 * @package SugarCommerce\AccessRules\Types
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Types;

use SugarCommerce\AccessRules\Types;
use SugarCommerce\Geo\Countries as GeoCountries;
use SugarCommerce\Network\Email;

/**
 * Each built-in kind as a type definition, its words in the `sugarcommerce`
 * domain and its readers wired to the plugin's settings.
 *
 * In the order a match asks them, which runs from one person to a whole
 * network and then a country: the most particular rule that covers
 * somebody is the one named.
 *
 * @since 1.0.0
 */
final class Builtin {

	/**
	 * Every built-in kind, most particular first.
	 *
	 * `email_pattern` is not among the defaults: it is the four email kinds
	 * in one box, for a plugin that would rather offer that. Nor is `asn`:
	 * a visitor's network has to come from somewhere -- a lookup service, a
	 * header from a CDN -- and only a plugin that has one should offer it.
	 *
	 * @since 1.0.0
	 */
	public const array KINDS = [ 'email', 'username', 'domain', 'tld', 'email_pattern', 'ip', 'asn', 'country', 'user_agent' ];

	/**
	 * The kinds a plugin gets when it names none.
	 *
	 * @since 1.0.0
	 */
	public const array DEFAULTS = [ 'email', 'username', 'domain', 'tld', 'ip', 'country', 'user_agent' ];

	/**
	 * One kind's definition.
	 *
	 * @param string               $kind     One of KINDS.
	 * @param Types                $types    The registry, for the email key
	 *                                       and the plugin's hooks.
	 * @param array<string, mixed> $settings What the plugin set for this
	 *                                       type: `min_length` and
	 *                                       `ordinary` for user agents,
	 *                                       `countries`, `fingerprint` and
	 *                                       `is_fingerprint` for addresses.
	 *
	 * @return array<string, mixed>|null Null for a kind that is not built in.
	 * @since 1.0.0
	 */
	public static function definition( string $kind, Types $types, array $settings = [] ): ?array {
		$max = $types->max_length();

		return match ( $kind ) {
			'email'         => [
				'label'       => __( 'Email address', 'sugarcommerce' ),
				'plural'      => __( 'Email addresses', 'sugarcommerce' ),
				'choice'      => __( 'An email address', 'sugarcommerce' ),
				'help'        => __( 'One person, for example pat@example.com.', 'sugarcommerce' ),
				'placeholder' => 'pat@example.com',
				'normalize'   => static fn( string $typed ) => Emails::email( $typed, [ $types, 'email_key' ] ),
				'keys'        => static fn( array $who ): array => array_filter( [ $types->lookup( (string) ( $who['email'] ?? '' ) ) ] ),
			],
			'username'      => [
				'label'       => __( 'Username', 'sugarcommerce' ),
				'plural'      => __( 'Usernames', 'sugarcommerce' ),
				'choice'      => __( 'An account', 'sugarcommerce' ),
				'help'        => __( 'One account, by its username.', 'sugarcommerce' ),
				'placeholder' => __( 'username', 'sugarcommerce' ),
				'normalize'   => [ Usernames::class, 'normalize' ],
				'keys'        => [ Usernames::class, 'keys' ],
				'from_field'  => [ Usernames::class, 'from_field' ],
				'account'     => [ Usernames::class, 'account' ],
			],
			'domain'        => [
				'label'       => __( 'Email provider', 'sugarcommerce' ),
				'plural'      => __( 'Email providers', 'sugarcommerce' ),
				'choice'      => __( 'Everyone at an email provider', 'sugarcommerce' ),
				'help'        => __( 'Everyone at this provider and anything under it, for example mailinator.com.', 'sugarcommerce' ),
				'placeholder' => 'mailinator.com',
				'normalize'   => static fn( string $typed ) => Emails::domain( $typed, $max ),
				'keys'        => static fn( array $who ): array => Emails::domains( $types->lookup( (string) ( $who['email'] ?? '' ) ) ),
			],
			'tld'           => [
				'label'       => __( 'Email ending', 'sugarcommerce' ),
				'plural'      => __( 'Email endings', 'sugarcommerce' ),
				'choice'      => __( 'Every address with an ending', 'sugarcommerce' ),
				'help'        => __( 'Every email address with this ending, for example .xyz.', 'sugarcommerce' ),
				'placeholder' => '.xyz',
				'normalize'   => static fn( string $typed ) => Emails::tld( $typed, $max ),
				'keys'        => static fn( array $who ): array => Emails::endings( $types->lookup( (string) ( $who['email'] ?? '' ) ) ),
				'show'        => static fn( string $value ): string => '.' . $value,
			],
			'email_pattern' => [
				'label'       => __( 'Email', 'sugarcommerce' ),
				'plural'      => __( 'Emails', 'sugarcommerce' ),
				'choice'      => __( 'An email address or domain', 'sugarcommerce' ),
				'help'        => __( 'An address, a domain (@example.com, or example.com with its subdomains) or an ending such as .ru.', 'sugarcommerce' ),
				'placeholder' => '@example.com',
				'normalize'   => [ Emails::class, 'pattern' ],
				'keys'        => static fn( array $who ): array => Emails::pattern_keys( (string) ( $who['email'] ?? '' ) ),
				'matches'     => static fn( string $value, array $who ): bool => (bool) Email::parse( trim( (string) ( $who['email'] ?? '' ) ) )?->matches_pattern( $value ),
			],
			'ip'            => self::ip( $settings ),
			'asn'           => [
				'label'       => __( 'Network (ASN)', 'sugarcommerce' ),
				'plural'      => __( 'Networks (ASN)', 'sugarcommerce' ),
				'choice'      => __( 'A network (ASN)', 'sugarcommerce' ),
				'help'        => __( 'Every address on one network, such as a hosting company, by its number: AS14061 or 14061.', 'sugarcommerce' ),
				'placeholder' => 'AS14061',
				'normalize'   => [ Networks::class, 'normalize' ],
				'keys'        => [ Networks::class, 'keys' ],

				// An allow beats every block, and whatever else a plugin lets
				// an allow past -- lockouts, country rules. A whole network is
				// a hosting company anyone can rent a server from, or a
				// carrier with millions on it.
				'block_only'  => __( 'A network can only be blocked, never always allowed: everybody on it, and anybody who rents a server there, would be let in.', 'sugarcommerce' ),
			],
			'country'       => self::country( $settings ),
			'user_agent'    => [
				'label'       => __( 'Browser signature', 'sugarcommerce' ),
				'plural'      => __( 'Browser signatures', 'sugarcommerce' ),
				'choice'      => __( 'A browser signature', 'sugarcommerce' ),
				'help'        => __( 'Any visitor whose browser or script names itself with this text, for example python-requests or curl/.', 'sugarcommerce' ),
				'placeholder' => 'python-requests',
				'normalize'   => static fn( string $typed ) => Agents::normalize(
					$typed,
					(int) ( $settings['min_length'] ?? Agents::MIN_LENGTH ),
					$types->ordinary_agents( (array) ( $settings['ordinary'] ?? Agents::ORDINARY ) )
				),

				// Nothing to look up: a rule is a piece of a user agent, not
				// the whole of one. Every rule of this kind is tried.
				'pattern'     => true,
				'matches'     => [ Agents::class, 'matches' ],
				'block_only'  => __( 'A browser signature can only be blocked: any script can send one.', 'sugarcommerce' ),

				// Never guessed from a pasted line: it has to be chosen.
				'detect'      => false,
			],
			default         => null,
		};
	}

	/**
	 * The `ip` kind: an address, a range, a wildcard -- and, when the
	 * plugin keeps addresses as fingerprints, a fingerprint.
	 *
	 * A fingerprint is an address put through the plugin's keyed hash, for
	 * a rule made from a record that kept no address. It is looked up like
	 * an address, by hashing the visitor's the same way, so it costs the
	 * check nothing more.
	 *
	 * @param array<string, mixed> $settings `fingerprint`: `( string $ip ):
	 *                                       string`, the plugin's hash of a
	 *                                       canonical address; and
	 *                                       optionally `is_fingerprint`:
	 *                                       `( string $value ): bool`.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private static function ip( array $settings ): array {
		$hash = is_callable( $settings['fingerprint'] ?? null ) ? $settings['fingerprint'] : null;
		$is   = is_callable( $settings['is_fingerprint'] ?? null )
			? $settings['is_fingerprint']
			: static fn( string $value ): bool => 1 === preg_match( '/^[a-f0-9]{32,128}$/i', $value );

		return [
			'label'       => __( 'IP address', 'sugarcommerce' ),
			'plural'      => __( 'IP addresses', 'sugarcommerce' ),
			'choice'      => __( 'An IP address or range', 'sugarcommerce' ),
			'help'        => __( 'A single address like 203.0.113.9, or a range like 203.0.113.0/24, 203.0.113.* or 203.0.113.1-203.0.113.50.', 'sugarcommerce' ),
			'placeholder' => '203.0.113.9',
			'normalize'   => static function ( string $typed ) use ( $hash, $is ) {
				$typed = trim( $typed );

				return null !== $hash && $is( $typed ) ? strtolower( $typed ) : Addresses::normalize( $typed );
			},
			'keys'        => static function ( array $who ) use ( $hash ): array {
				$ip = Addresses::address( (string) ( $who['ip'] ?? '' ) );

				return '' === $ip ? [] : array_values( array_filter( [ $ip, null !== $hash ? strtolower( (string) $hash( $ip ) ) : '' ] ) );
			},

			// A range holds no address a lookup could ask for, so the
			// ranges are read as a list and each is tried.
			'pattern'     => Addresses::MARKERS,
			'matches'     => [ Addresses::class, 'in_range' ],
		];
	}

	/**
	 * The `country` kind, over the plugin's list of countries.
	 *
	 * @param array<string, mixed> $settings `countries`: code => name, or a
	 *                                       callable that answers it.
	 *                                       sugarcommerce/geo's by default.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private static function country( array $settings ): array {
		$list = static function () use ( $settings ): array {
			$countries = $settings['countries'] ?? [ GeoCountries::class, 'all' ];

			return is_callable( $countries ) ? (array) $countries() : (array) $countries;
		};

		return [
			'label'       => __( 'Country', 'sugarcommerce' ),
			'plural'      => __( 'Countries', 'sugarcommerce' ),
			'choice'      => __( 'A country', 'sugarcommerce' ),
			'help'        => __( 'Everyone in this country. Enter its name or two-letter code, for example GB.', 'sugarcommerce' ),
			'placeholder' => 'GB',
			'normalize'   => static fn( string $typed ) => Countries::normalize( $typed, $list() ),
			'keys'        => [ Countries::class, 'keys' ],
			'show'        => static fn( string $code ): string => Countries::show( $code, $list() ),
			'block_only'  => __( 'A country can only be blocked, never always allowed.', 'sugarcommerce' ),
		];
	}
}
