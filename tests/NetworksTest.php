<?php
/**
 * Networks: rules on an autonomous system number.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\AccessRules\Refusal;
use SugarCommerce\AccessRules\Types;
use SugarCommerce\AccessRules\Types\Builtin;
use SugarCommerce\AccessRules\Types\Networks;

/**
 * One spelling stored, the numbers no network has refused at both edges of
 * every run, a visitor's network read leniently, block only, and the
 * guard on whoever is adding one.
 */
final class NetworksTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->engine( [ 'types' => [ 'email', 'ip', 'asn', 'country' ] ] );
	}

	/**
	 * What is said about something typed as a network.
	 *
	 * @param string $typed What was typed.
	 *
	 * @return string The stored value, or the reason it was refused.
	 */
	private static function said( string $typed ): string {
		$result = Networks::normalize( $typed );

		return $result instanceof Refusal ? $result->reason : $result;
	}

	public function test_it_is_built_in_but_not_a_default(): void {
		$this->assertContains( 'asn', Builtin::KINDS );
		$this->assertNotContains( 'asn', Builtin::DEFAULTS );

		$type = $this->rules->types()->get( 'asn' );

		$this->assertSame( 'Network (ASN)', $type['label'] );
		$this->assertSame( 'A network (ASN)', $type['choice'] );
		$this->assertSame( 'AS14061', $type['placeholder'] );
		$this->assertContains( 'asn', $this->rules->types()->block_only() );
	}

	/**
	 * Every way of writing one is stored one way.
	 *
	 * @param string $typed What was typed.
	 */
	#[DataProvider( 'spellings' )]
	public function test_one_spelling_is_stored( string $typed ): void {
		$this->assertSame( 'AS15169', self::said( $typed ) );
		$this->assertSame( 'AS15169', $this->stored( $this->rule( 'asn', $typed ) ) );
	}

	/**
	 * Ways of writing AS15169.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function spellings(): array {
		return [
			'as written'       => [ 'AS15169' ],
			'lower case'       => [ 'as15169' ],
			'mixed case'       => [ 'As15169' ],
			'the number'       => [ '15169' ],
			'with a space'     => [ 'AS 15169' ],
			'padded'           => [ '  AS15169 ' ],
			'a leading zero'   => [ 'AS015169' ],
		];
	}

	public function test_the_same_network_twice_is_there_already(): void {
		$this->rule( 'asn', 'AS15169' );

		$this->assertSame( 'test_rule_exists', $this->refused( 'asn', '15169' ) );
	}

	/**
	 * What is not a network number at all.
	 *
	 * @param string $typed What was typed.
	 */
	#[DataProvider( 'nonsense' )]
	public function test_nonsense_is_refused( string $typed ): void {
		$this->assertSame( 'not_asn', self::said( $typed ) );
	}

	/**
	 * Things that are not an ASN.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function nonsense(): array {
		return [
			'words'           => [ 'Google' ],
			'a prefix only'   => [ 'AS' ],
			'negative'        => [ '-15169' ],
			'a fraction'      => [ '15169.5' ],
			'asdot'           => [ 'AS1.10' ],
			'an organisation' => [ 'AS15169 Google LLC' ],
			'two'             => [ 'AS15169,AS16509' ],
			'past 32 bits'    => [ '4294967296' ],
			'eleven digits'   => [ '10000000000' ],
			'another prefix'  => [ 'ASN15169' ],
			'an address'      => [ '203.0.113.9' ],
			'nothing'         => [ '' ],
		];
	}

	public function test_nonsense_is_refused_in_words_with_a_code(): void {
		$refused = $this->rules->add(
			[
				'type'  => 'asn',
				'value' => 'Google',
			]
		);

		$this->assertSame( 'test_rule_not_asn', $refused->get_error_code() );
		$this->assertStringContainsString( 'AS14061', $refused->get_error_message() );
		$this->assertSame( 'value', $refused->get_error_data()['field'] );
	}

	/**
	 * The edges of every run no network has, both sides of each.
	 *
	 * @param string $refused A number no network has.
	 * @param string $taken   The public one beside it, or '' at the end.
	 */
	#[DataProvider( 'reserved' )]
	public function test_private_and_reserved_numbers_are_refused( string $refused, string $taken ): void {
		$this->assertSame( 'asn_reserved', self::said( $refused ), $refused );
		$this->assertSame( 'test_rule_asn_reserved', $this->refused( 'asn', $refused ) );

		if ( '' !== $taken ) {
			$this->assertSame( 'AS' . $taken, self::said( $taken ), $taken );
		}
	}

	/**
	 * Each edge, and its public neighbour.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function reserved(): array {
		return [
			'zero (RFC 7607)'                => [ '0', '1' ],
			'AS_TRANS (RFC 6793)'            => [ '23456', '23455' ],
			'AS_TRANS, the other side'       => [ 'AS23456', '23457' ],
			'documentation starts'           => [ '64496', '64495' ],
			'documentation ends'             => [ '64511', '' ],
			'private use starts (RFC 6996)'  => [ '64512', '' ],
			'private use ends'               => [ '65534', '' ],
			'the last 16-bit (RFC 7300)'     => [ '65535', '' ],
			'32-bit documentation starts'    => [ '65536', '' ],
			'32-bit documentation ends'      => [ '65551', '' ],
			'IANA reserved starts'           => [ '65552', '' ],
			'IANA reserved ends'             => [ '131071', '131072' ],
			'32-bit private use starts'      => [ '4200000000', '4199999999' ],
			'32-bit private use ends'        => [ '4294967294', '' ],
			'the last 32-bit (RFC 7300)'     => [ '4294967295', '' ],
		];
	}

	public function test_as112_is_a_real_network(): void {
		$this->assertSame( 'AS112', self::said( '112' ) );
	}

	public function test_a_network_blocks_whoever_is_on_it_however_it_was_written(): void {
		$id = $this->rule( 'asn', '16509' );

		$this->assertSame( $id, $this->blocked( [ 'asn' => 'AS16509' ] ) );
		$this->assertSame( $id, $this->blocked( [ 'asn' => 'as16509' ] ) );
		$this->assertSame( $id, $this->blocked( [ 'asn' => '16509' ] ) );
		$this->assertSame( $id, $this->blocked( [ 'asn' => 16509 ] ) );
		$this->assertSame( $id, $this->blocked( [ 'asn' => 'AS16509 Amazon.com, Inc.' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'asn' => 'AS165090' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'asn' => 'AS1650' ] ) );
	}

	public function test_an_unknown_network_is_never_blocked(): void {
		$this->rule( 'asn', 'AS16509' );

		foreach ( [ '', null, '0', 0, 'unknown', [ 'AS16509' ], 'AS64512' ] as $unknown ) {
			$this->assertSame( 0, $this->blocked( [ 'asn' => $unknown ] ), var_export( $unknown, true ) );
		}

		$this->assertSame( 0, $this->blocked( [ 'ip' => '203.0.113.9' ] ) );
		$this->assertSame( 0, $this->blocked( $this->rules->who( [ 'ip' => '203.0.113.9' ] ) ) );
	}

	public function test_a_network_is_one_indexed_lookup(): void {
		$this->assertSame( [ 'AS15169' ], Networks::keys( [ 'asn' => '15169' ] ) );
		$this->assertSame( [], Networks::keys( [] ) );

		$type = $this->rules->types()->get( 'asn' );

		$this->assertFalse( Types::is_pattern( $type, 'AS15169' ) );
		$this->assertSame( [], Types::markers( $type ) );
	}

	public function test_a_more_particular_rule_is_named_first(): void {
		$address = $this->rule( 'ip', '203.0.113.9' );
		$network = $this->rule( 'asn', 'AS16509' );
		$country = $this->rule( 'country', 'FR' );

		$this->assertSame( $address, $this->blocked( [
			'ip' => '203.0.113.9',
			'asn' => 'AS16509',
			'country' => 'FR',
		] ) );
		$this->assertSame( $network, $this->blocked( [
			'ip' => '203.0.113.10',
			'asn' => 'AS16509',
			'country' => 'FR',
		] ) );
		$this->assertSame( $country, $this->blocked( [
			'asn' => 'AS15169',
			'country' => 'FR',
		] ) );
	}

	public function test_a_network_can_only_be_blocked(): void {
		$refused = $this->rules->add(
			[
				'action' => 'allow',
				'type'   => 'asn',
				'value'  => 'AS16509',
			]
		);

		$this->assertSame( 'test_rule_block_only', $refused->get_error_code() );
		$this->assertSame( 'action', $refused->get_error_data()['field'] );
	}

	public function test_an_allow_for_somebody_beats_their_network(): void {
		$this->rule( 'asn', 'AS16509' );
		$this->rule( 'email', 'pat@example.com', 'allow' );

		$this->assertSame( 0, $this->blocked( [
			'asn' => 'AS16509',
			'email' => 'pat@example.com',
		] ) );
	}

	public function test_nobody_blocks_the_network_they_are_on(): void {
		$this->engine(
			[
				'types' => [ 'email', 'asn' ],
				'adder' => static fn(): array => [
					'email' => 'owner@example.com',
					'asn'   => 'AS16509',
				],
			]
		);

		$refused = $this->rules->add(
			[
				'type'  => 'asn',
				'value' => '16509',
			]
		);

		$this->assertSame( 'test_rule_self', $refused->get_error_code() );
		$this->assertSame( 'That would block the network you are connected through right now.', $refused->get_error_message() );
		$this->rule( 'asn', 'AS15169' );

		// Unless they are always allowed.
		$this->rule( 'email', 'owner@example.com', 'allow' );
		$this->rule( 'asn', 'AS16509' );
	}

	public function test_a_network_is_read_from_a_pasted_line(): void {
		$this->assertSame( 'asn', $this->rules->types()->detect( 'AS15169' ) );
		$this->assertSame( 'asn', $this->rules->types()->detect( 'as 15169' ) );
		$this->assertSame( 'asn', $this->rules->types()->detect( '15169' ) );
		$this->assertSame( 'country', $this->rules->types()->detect( 'AS' ) );
		$this->assertSame( 'ip', $this->rules->types()->detect( '203.0.113.9' ) );

		// A plugin that offers no networks is not handed one.
		$this->engine( [] );

		$this->assertSame( '', $this->rules->types()->detect( 'AS15169' ) );
		$this->assertSame( 'tld', $this->rules->types()->detect( '15169' ) );
	}

	public function test_a_plugin_renames_and_relabels_it(): void {
		$this->engine(
			[
				'types' => [
					'network' => [
						'kind'  => 'asn',
						'label' => 'Network',
					],
				],
			]
		);

		$id = $this->rule( 'network', 'as14061' );

		$this->assertSame( 'AS14061', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'asn' => '14061' ] ) );
		$this->assertSame( 'network', $this->rules->types()->detect( 'AS14061' ) );
	}
}
