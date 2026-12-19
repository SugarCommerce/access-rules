<?php
/**
 * The registry of types.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\AccessRules\Refusal;
use SugarCommerce\AccessRules\Types;
use SugarCommerce\AccessRules\Types\Builtin;
use SugarCommerce\AccessRules\Types\Countries;
use SugarCommerce\Geo\Countries as GeoCountries;
use WP_Error;

/**
 * Which types a plugin offers and in what order, what each is called,
 * types added by filter in either shape, and reading a pasted line.
 */
final class TypesTest extends TestCase {

	public function test_the_defaults_are_every_built_in_but_the_one_box(): void {
		$types = $this->rules->types()->all();

		$this->assertSame( Builtin::DEFAULTS, array_keys( $types ) );

		foreach ( $types as $key => $type ) {
			foreach ( [ 'label', 'plural', 'choice', 'help', 'placeholder', 'invalid' ] as $word ) {
				$this->assertNotSame( '', (string) $type[ $word ], $key . ': ' . $word );
			}

			$this->assertSame( 'text', $type['field']['type'], $key );
			$this->assertSame( $key, $type['kind'] );
			$this->assertIsCallable( $type['normalize'], $key );
		}
	}

	public function test_a_plugin_chooses_orders_renames_and_relabels_its_types(): void {
		$this->engine(
			[
				'types' => [
					'email',
					'address' => [
						'kind'  => 'ip',
						'label' => 'Address',
						'icon'  => 'globe',
					],
					'country' => [
						'countries' => [
							'FR' => 'France',
							'ZZ' => 'Zedland',
						],
					],
				],
			]
		);

		$types = $this->rules->types()->all();

		$this->assertSame( [ 'email', 'address', 'country' ], array_keys( $types ) );
		$this->assertSame( 'Address', $types['address']['label'] );
		$this->assertSame( 'globe', $types['address']['icon'] );
		$this->assertSame( 'ip', $types['address']['kind'] );
		$this->assertSame( [
			'email' => 'Email address',
			'address' => 'Address',
			'country' => 'Country',
		], $this->rules->types()->options() );

		$id = $this->rule( 'address', '203.0.113.0/24' );

		$this->assertSame( $id, $this->blocked( [ 'ip' => '203.0.113.9' ] ) );

		// The plugin's own list of countries.
		$this->assertSame( $this->rule( 'country', 'zedland' ), $this->blocked( [ 'country' => 'ZZ' ] ) );
		$this->assertSame( 'test_rule_not_country', $this->refused( 'country', 'GB' ) );
	}

	public function test_a_type_added_by_filter_in_either_shape(): void {
		add_filter(
			'test_rule_types',
			static function ( array $types ): array {
				// A store's lookup: normalize and keys.
				$types['card'] = [
					'label'     => 'Card fingerprint',
					'normalize' => static fn( string $typed ) => 1 === preg_match( '/^[A-Za-z0-9]{16}$/', trim( $typed ) )
						? trim( $typed )
						: new WP_Error( 'not_a_fingerprint', 'That is not a card fingerprint.' ),
					'keys'      => static fn( array $who ): array => array_filter( [ (string) ( $who['card'] ?? '' ) ] ),
				];

				// Tried against everybody: sanitize and matches.
				$types['referrer'] = [
					'sanitize' => static fn( string $typed ): string => strtolower( trim( $typed ) ),
					'matches'  => static fn( string $value, array $who ): bool => str_contains( (string) ( $who['referrer'] ?? '' ), $value ),
				];

				// And one that cannot work, which is left out.
				$types['broken'] = [ 'label' => 'Broken' ];

				return $types;
			}
		);

		$types = $this->rules->types()->all();

		$this->assertArrayNotHasKey( 'broken', $types );
		$this->assertSame( 'Referrer', $types['referrer']['label'] );
		$this->assertSame( 'Enter a referrer.', $types['referrer']['invalid'] );

		$this->assertSame( 'not_a_fingerprint', $this->refused( 'card', 'short' ) );
		$this->assertSame( 'test_rule_empty', $this->refused( 'referrer', ' ' ) );

		$card     = $this->rule( 'card', 'AbCd1234EfGh5678' );
		$referrer = $this->rule( 'referrer', 'Spam.Example' );

		$this->assertSame( $card, $this->blocked( [ 'card' => 'AbCd1234EfGh5678' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'card' => 'ZZZZ1234EfGh5678' ] ) );
		$this->assertSame( $referrer, $this->blocked( [ 'referrer' => 'https://spam.example/page' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'referrer' => 'https://ok.example/' ] ) );
	}

	public function test_a_sanitizer_that_answers_nothing_is_refused_in_the_types_words(): void {
		add_filter(
			'test_rule_types',
			static fn( array $types ): array => $types + [
				'postcode' => [
					'label'    => 'Postcode',
					'invalid'  => 'Enter a postcode such as AB1 2CD.',
					'sanitize' => static fn( string $typed ): string => 1 === preg_match( '/^[A-Z]{1,2}\d/i', $typed ) ? strtoupper( $typed ) : '',
					'keys'     => static fn( array $who ): array => [ strtoupper( (string) ( $who['postcode'] ?? '' ) ) ],
				],
			]
		);

		$refused = $this->rules->add( [
			'type' => 'postcode',
			'value' => 'nowhere',
		] );

		$this->assertSame( 'test_rule_invalid', $refused->get_error_code() );
		$this->assertSame( 'Enter a postcode such as AB1 2CD.', $refused->get_error_message() );
		$this->assertSame( $this->rule( 'postcode', 'ab1 2cd' ), $this->blocked( [ 'postcode' => 'Ab1 2cD' ] ) );
	}

	public function test_the_pure_questions(): void {
		$ip    = $this->rules->types()->get( 'ip' );
		$email = $this->rules->types()->get( 'email' );
		$agent = $this->rules->types()->get( 'user_agent' );

		$this->assertTrue( Types::is_pattern( $ip, '203.0.113.0/24' ) );
		$this->assertFalse( Types::is_pattern( $ip, '203.0.113.9' ) );
		$this->assertFalse( Types::is_pattern( $email, 'pat@example.com' ) );
		$this->assertTrue( Types::is_pattern( $agent, 'curl' ) );
		$this->assertSame( [], Types::markers( $email ) );
		$this->assertTrue( Types::markers( $agent ) );
		$this->assertTrue( Types::applies( $email, 'order' ) );
		$this->assertFalse( Types::applies( [ 'when' => [ 'checkout' ] ], 'order' ) );
		$this->assertTrue( Types::applies( [ 'when' => [ 'checkout' ] ], '' ) );
		$this->assertSame( '.xyz', $this->rules->types()->show( 'tld', 'xyz' ) );
		$this->assertSame( 'pat@example.com', $this->rules->types()->show( 'email', 'pat@example.com' ) );
	}

	/**
	 * A pasted line is read as the type it looks like.
	 *
	 * @param string $line What was pasted.
	 * @param string $type The type it is.
	 */
	#[DataProvider( 'pasted' )]
	public function test_a_pasted_line_is_read_as_what_it_looks_like( string $line, string $type ): void {
		$this->assertSame( $type, $this->rules->types()->detect( $line ) );
	}

	/**
	 * Lines and what they are.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function pasted(): array {
		return [
			'an address'            => [ 'pat@example.com', 'email' ],
			'a provider'            => [ 'mailinator.com', 'domain' ],
			'a provider with @'     => [ '@mailinator.com', 'domain' ],
			'everyone at, starred'  => [ '*@mailinator.com', 'domain' ],
			'an ending with dot'    => [ '.xyz', 'tld' ],
			'an ending without'     => [ 'top', 'tld' ],
			'a two-part ending'     => [ '.co.uk', 'tld' ],
			'a lower-case ending'   => [ 'io', 'tld' ],
			'what a bot says'       => [ 'python-requests', 'tld' ],
			'an ipv4 address'       => [ '203.0.113.9', 'ip' ],
			'an ipv6 range'         => [ '2001:db8::/32', 'ip' ],
			'a star in the middle'  => [ '203.*.113.9', 'ip' ],
			'a from-to range'       => [ '203.0.113.1-203.0.113.50', 'ip' ],
			'everybody, as a range' => [ '0.0.0.0/0', 'ip' ],
			'this machine'          => [ '127.0.0.1', 'ip' ],
			'a country code'        => [ 'GB', 'country' ],
			'a country by name'     => [ 'France', 'country' ],
			'a country, any case'   => [ 'united kingdom', 'country' ],
			'a short form'          => [ 'USA', 'country' ],
			'another'               => [ 'UAE', 'country' ],
			'with stops'            => [ 'U.K.', 'country' ],
			'a name people use'     => [ 'Holland', 'country' ],
			'capitals, no country'  => [ 'COM', 'tld' ],
			'a short form, lower'   => [ 'usa', 'tld' ],
		];
	}

	/**
	 * A country is stored as its code, typed as the code, the name, or what
	 * people write instead ("UK", "Holland") -- but only a country the
	 * plugin's own list has.
	 */
	public function test_a_country_is_typed_as_people_write_it(): void {
		$countries = GeoCountries::all();

		$this->assertSame( 'GB', Countries::normalize( 'UK', $countries ) );
		$this->assertSame( 'GB', Countries::normalize( 'england', $countries ) );
		$this->assertSame( 'NL', Countries::normalize( 'Holland', $countries ) );
		$this->assertSame( 'US', Countries::normalize( 'U.S.A.', $countries ) );
		$this->assertSame( 'CI', Countries::normalize( 'Cote d’Ivoire', $countries ) );
		$this->assertSame( 'FR', Countries::normalize( 'fr', $countries ) );

		// The plugin's list wins: its own name for a country, and no
		// country it leaves out.
		$this->assertSame( 'ZZ', Countries::normalize( 'Zedland', [ 'ZZ' => 'Zedland' ] ) );
		$this->assertInstanceOf( Refusal::class, Countries::normalize( 'UK', [ 'FR' => 'France' ] ) );
		$this->assertInstanceOf( Refusal::class, Countries::normalize( 'Korea', $countries ) );
	}

	public function test_a_pasted_line_is_read_as_the_plugins_own_types(): void {
		$this->engine( [
			'types' => [
				'email_pattern',
				'address' => [ 'kind' => 'ip' ],
			],
		] );

		$this->assertSame( 'email_pattern', $this->rules->types()->detect( 'pat@example.com' ) );
		$this->assertSame( 'email_pattern', $this->rules->types()->detect( '.ru' ) );
		$this->assertSame( 'address', $this->rules->types()->detect( '203.0.113.9' ) );
		$this->assertSame( '', $this->rules->types()->detect( 'GB' ) );
	}

	public function test_a_username_chosen_as_an_account(): void {
		access_rules_sign_in( 12, 'sam', 'sam@example.com' );

		$type = $this->rules->types()->get( 'username' );

		$this->assertSame( 'sam', call_user_func( $type['from_field'], '12' ) );
		$this->assertSame( '', call_user_func( $type['from_field'], '99' ) );
		$this->assertSame( 12, call_user_func( $type['account'], 'sam' )?->ID );
		$this->assertNull( call_user_func( $type['account'], 'nobody' ) );
	}
}
