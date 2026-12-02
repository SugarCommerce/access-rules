<?php
/**
 * Whom a rule covers.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use SugarCommerce\AccessRules\Rule;
use SugarCommerce\AccessRules\Store;
use SugarCommerce\AccessRules\Stores\Memory;
use SugarCommerce\Network\Email;
use SugarCommerce\Network\IP;

/**
 * Each built-in type against the visitors it should and should not cover,
 * which rule is named when several do, and that an allow beats a block.
 */
final class MatchingTest extends TestCase {

	public function test_an_empty_list_blocks_nobody(): void {
		$this->assertNull(
			$this->rules->check(
				[
					'email'   => 'pat@example.com',
					'ip'      => '203.0.113.9',
					'country' => 'GB',
				]
			)
		);

		$this->rule( 'email', 'pat@example.com' );

		$this->assertNull( $this->rules->check( [] ) );
		$this->assertNull( $this->rules->check( [ 'email' => '' ] ) );
	}

	public function test_an_email_matches_whatever_its_case(): void {
		$id = $this->rule( 'email', '  Card.Tester@Example.COM ' );

		$this->assertSame( 'card.tester@example.com', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'email' => 'CARD.tester@example.com' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'somebody.else@example.com' ] ) );
	}

	public function test_a_tag_is_part_of_the_address_unless_the_plugin_says(): void {
		$this->rule( 'email', 'pat@example.com' );

		$this->assertSame( 0, $this->blocked( [ 'email' => 'pat+shop@example.com' ] ) );

		add_filter( 'test_rule_email_key', static fn( string $email ): string => (string) preg_replace( '/\+[^@]*@/', '@', $email ) );

		$id = $this->rule( 'email', 'sam+first@example.com' );

		$this->assertSame( 'sam@example.com', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'email' => 'sam+second@example.com' ] ) );
	}

	public function test_a_provider_covers_itself_and_what_is_under_it(): void {
		$id = $this->rule( 'domain', '@Mailinator.com' );

		$this->assertSame( 'mailinator.com', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'email' => 'a@mailinator.com' ] ) );
		$this->assertSame( $id, $this->blocked( [ 'email' => 'a@mx.eu.MAILINATOR.com' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'a@notmailinator.com' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'a@mailinator.com.example.org' ] ) );
	}

	public function test_an_ending_covers_every_address_with_it(): void {
		$id = $this->rule( 'tld', '.XYZ' );

		$this->assertSame( 'xyz', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'email' => 'a@deep.er.anything.xyz' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'a@xyz.com' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'xyz@example.com' ] ) );

		$this->rule( 'tld', 'co.zz' );

		$this->assertNotSame( 0, $this->blocked( [ 'email' => 'a@shop.co.zz' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'a@shop.zz' ] ) );
	}

	public function test_an_odd_address_is_still_looked_up(): void {
		$id = $this->rule( 'domain', 'spam.example' );

		$this->assertSame( $id, $this->blocked( [ 'email' => 'A B@Spam.Example' ] ) );

		foreach ( [ 'spam.example', '@spam.example', 'someone@' ] as $nothing ) {
			$this->assertSame( 0, $this->blocked( [ 'email' => $nothing ] ), $nothing );
		}
	}

	public function test_an_address_is_one_address_however_it_is_written(): void {
		$four = $this->rule( 'ip', ' 203.0.113.9 ' );
		$six  = $this->rule( 'ip', '2001:0DB8:0000:0000:0000:0000:0000:0001' );

		$this->assertSame( '2001:db8::1', $this->stored( $six ) );
		$this->assertSame( $six, $this->blocked( [ 'ip' => '2001:DB8:0:0:0:0:0:1' ] ) );
		$this->assertSame( $six, $this->blocked( [ 'ip' => '[2001:db8::1]' ] ) );
		$this->assertSame( $four, $this->blocked( [ 'ip' => '::ffff:203.0.113.9' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => '203.0.113.90' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => 'not an address' ] ) );
	}

	public function test_a_range_covers_what_is_inside_it(): void {
		$cidr = $this->rule( 'ip', '198.51.100.77/22' );
		$star = $this->rule( 'ip', '203.*.113.009' );
		$span = $this->rule( 'ip', ' 192.0.2.50 - 192.0.2.10 ' );
		$six  = $this->rule( 'ip', '2001:db8:abcd:12ff::9/60' );

		$this->assertSame( '198.51.100.0/22', $this->stored( $cidr ) );
		$this->assertSame( '203.*.113.9', $this->stored( $star ) );
		$this->assertSame( '192.0.2.10-192.0.2.50', $this->stored( $span ) );
		$this->assertSame( '2001:db8:abcd:12f0::/60', $this->stored( $six ) );

		$this->assertSame( $cidr, $this->blocked( [ 'ip' => '198.51.103.255' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => '198.51.104.0' ] ) );
		$this->assertSame( $star, $this->blocked( [ 'ip' => '203.255.113.9' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => '203.7.113.90' ] ) );
		$this->assertSame( $span, $this->blocked( [ 'ip' => '::ffff:192.0.2.20' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => '192.0.2.51' ] ) );
		$this->assertSame( $six, $this->blocked( [ 'ip' => '2001:db8:abcd:12f3::1' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => '2001:db8:abcd:1300::1' ] ) );
	}

	public function test_it_agrees_with_the_network_package(): void {
		$ips = [ '203.0.113.9', '203.0.113.200', '203.0.114.1', '198.51.100.7', '2001:db8::1', '2001:db8:1::9', '10.0.0.1' ];

		foreach ( [ '203.0.113.0/24', '198.51.0.0/16', '2001:db8::/32', '2001:db8::/64', '203.*.113.9', '203.0.*.200' ] as $range ) {
			foreach ( $ips as $ip ) {
				$this->assertSame( IP::is_match( $ip, [ $range ] ), $this->rules->covers( 'ip', $range, [ 'ip' => $ip ] ), $range . ' / ' . $ip );
			}
		}

		foreach ( [ 'pat@mailinator.com', 'pat@mx.mailinator.com', 'pat@notmailinator.com', 'pat@shop.xyz', 'pat@xyz.com', 'Pat@Example.COM' ] as $email ) {
			$parsed = Email::parse( $email );

			$this->assertSame( $parsed->matches_pattern( 'mailinator.com' ), $this->rules->covers( 'domain', 'mailinator.com', [ 'email' => $email ] ), $email );
			$this->assertSame( $parsed->matches_pattern( '.xyz' ), $this->rules->covers( 'tld', 'xyz', [ 'email' => $email ] ), $email );
			$this->assertSame( $parsed->matches_pattern( 'pat@example.com' ), $this->rules->covers( 'email', 'pat@example.com', [ 'email' => $email ] ), $email );
			$this->assertSame( $parsed->normalized(), $this->rules->types()->email_key( $email ) );
		}

		$this->assertFalse( $this->rules->covers( 'nothing', 'example.com', [ 'email' => 'a@b.example.com' ] ) );
	}

	public function test_the_one_box_email_pattern_matches_as_the_network_package_does(): void {
		$this->engine( [ 'types' => [ 'email_pattern' ] ] );

		$patterns = [ 'pat@example.com', '@example.com', 'example.com', '.com', '.example.com', '@sub.example.com' ];
		$emails   = [ 'pat@example.com', 'sam@example.com', 'sam@sub.example.com', 'sam@example.org', 'sam@notexample.com' ];

		foreach ( $patterns as $pattern ) {
			foreach ( $emails as $email ) {
				$this->assertSame(
					Email::parse( $email )->matches_pattern( $pattern ),
					$this->rules->covers( 'email_pattern', $pattern, [ 'email' => $email ] ),
					$pattern . ' / ' . $email
				);
			}
		}

		$id = $this->rule( 'email_pattern', '@Example.com' );

		$this->assertSame( $id, $this->blocked( [ 'email' => 'pat@example.com' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'pat@sub.example.com' ] ) );
		$this->assertSame( 'test_rule_not_email_pattern', $this->refused( 'email_pattern', 'nobody' ) );
	}

	public function test_a_country_matches_by_code(): void {
		$id = $this->rule( 'country', 'france' );

		$this->assertSame( 'FR', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'country' => 'fr' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'country' => 'DE' ] ) );
		$this->assertSame( 'France (FR)', $this->rules->types()->show( 'country', 'FR' ) );
	}

	public function test_a_username_matches_whatever_its_case(): void {
		$id = $this->rule( 'username', ' Sam ' );

		$this->assertSame( 'sam', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'login' => 'SAM' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'login' => 'samuel' ] ) );
		$this->assertSame( 'test_rule_not_username', $this->refused( 'username', '<>' ) );
	}

	public function test_a_user_agent_matches_what_contains_it(): void {
		$id = $this->rule( 'user_agent', '  Python-Requests ' );

		$this->assertSame( 'python-requests', $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'user_agent' => 'Mozilla/5.0 (compatible; PYTHON-REQUESTS)' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'user_agent' => 'python-urllib/3.11' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'user_agent' => '' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'python-requests@example.com' ] ) );
	}

	public function test_the_most_particular_rule_is_named(): void {
		$tld    = $this->rule( 'tld', 'xyz' );
		$domain = $this->rule( 'domain', 'shady.xyz' );
		$parent = $this->rule( 'domain', 'mail.shady.xyz' );

		$this->assertSame( $parent, $this->blocked( [ 'email' => 'a@mail.shady.xyz' ] ) );
		$this->assertSame( $domain, $this->blocked( [ 'email' => 'a@other.shady.xyz' ] ) );

		$email = $this->rule( 'email', 'a@mail.shady.xyz' );

		$this->assertSame( $email, $this->blocked( [ 'email' => 'a@mail.shady.xyz' ] ) );
		$this->assertSame( $tld, $this->blocked( [ 'email' => 'a@other.xyz' ] ) );

		// One address before the range it is in, and a person before a country.
		$range   = $this->rule( 'ip', '203.0.113.0/24' );
		$address = $this->rule( 'ip', '203.0.113.9' );
		$country = $this->rule( 'country', 'FR' );

		$this->assertSame( $address, $this->blocked( [ 'ip' => '203.0.113.9' ] ) );
		$this->assertSame( $range, $this->blocked( [ 'ip' => '203.0.113.10' ] ) );
		$this->assertSame(
			$email,
			$this->blocked(
				[
					'email'   => 'a@mail.shady.xyz',
					'ip'      => '203.0.113.9',
					'country' => 'FR',
				]
			)
		);
		$this->assertSame( $country, $this->blocked( [ 'country' => 'FR' ] ) );
	}

	public function test_an_allow_beats_a_block(): void {
		$block = $this->rule( 'domain', 'example.com' );

		$this->rule( 'email', 'friend@example.com', 'allow' );

		$this->assertSame( $block, $this->blocked( [ 'email' => 'stranger@example.com' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'email' => 'friend@example.com' ] ) );
		$this->assertTrue( $this->rules->allows( [ 'email' => 'Friend@Example.com' ] ) );

		// Whatever the block is: an allow on the person beats one on their address.
		$this->rule( 'ip', '203.0.113.0/24' );

		$this->assertSame( 0, $this->blocked( [
			'email' => 'friend@example.com',
			'ip' => '203.0.113.9',
		] ) );
		$this->assertNotSame( 0, $this->blocked( [
			'email' => 'other@else.test',
			'ip' => '203.0.113.9',
		] ) );

		// The match is still there to be asked for.
		$this->assertSame( $block, $this->rules->match( Rule::BLOCK, [ 'email' => 'friend@example.com' ] )?->id );
	}

	public function test_a_type_can_be_for_some_stages_only(): void {
		$this->engine( [
			'types' => [
				'email',
				'user_agent' => [ 'when' => [ 'checkout' ] ],
			],
		] );

		$id  = $this->rule( 'user_agent', 'python-requests' );
		$who = [ 'user_agent' => 'python-requests/2.31.0' ];

		$this->assertSame( $id, $this->blocked( $who, 'checkout' ) );
		$this->assertSame( 0, $this->blocked( $who, 'order' ) );
		$this->assertSame( $id, $this->blocked( $who ) );

		$email = $this->rule( 'email', 'pat@example.com' );

		$this->assertSame( $email, $this->blocked( [ 'email' => 'pat@example.com' ], 'order' ) );
	}

	public function test_a_fingerprint_is_looked_up_like_an_address(): void {
		$hash = static fn( string $ip ): string => hash_hmac( 'sha256', $ip, 'secret' );

		$this->engine( [ 'types' => [ 'ip' => [ 'fingerprint' => $hash ] ] ] );

		$print = strtoupper( $hash( '203.0.113.9' ) );
		$id    = $this->rule( 'ip', $print );

		$this->assertSame( strtolower( $print ), $this->stored( $id ) );
		$this->assertSame( $id, $this->blocked( [ 'ip' => '203.0.113.9' ] ) );
		$this->assertSame( $id, $this->blocked( [ 'ip' => '::ffff:203.0.113.9' ] ) );
		$this->assertSame( 0, $this->blocked( [ 'ip' => '203.0.113.10' ] ) );

		// Without a hash of the plugin's, a fingerprint is not an address.
		$this->engine( [] );

		$this->assertSame( 'test_rule_not_ip', $this->refused( 'ip', $print ) );
	}

	public function test_a_check_asks_the_store_once_and_tries_only_the_patterns(): void {
		$store = new class() implements Store {

			public array $asked = [];

			private Memory $memory;

			public function __construct() {
				$this->memory = new Memory();
			}

			public function find( string $action, array $keys ): array {
				$this->asked[] = [ 'find', $action, array_keys( $keys ) ];

				return $this->memory->find( $action, $keys );
			}

			public function patterns( string $action, string $type, array|bool $markers ): array {
				$this->asked[] = [ 'patterns', $action, $type ];

				return $this->memory->patterns( $action, $type, $markers );
			}

			public function get( string $action, int $id ): ?Rule {
				return $this->memory->get( $action, $id );
			}

			public function exists( string $action, string $type, string $value ): bool {
				return $this->memory->exists( $action, $type, $value );
			}

			public function add( array $row ): int {
				return $this->memory->add( $row );
			}

			public function update( int $id, array $row ): bool {
				return $this->memory->update( $id, $row );
			}

			public function remove( string $action, int $id ): bool {
				return $this->memory->remove( $action, $id );
			}
		};

		$this->engine( [], $store );
		$this->rule( 'email', 'pat@example.com' );

		$store->asked = [];

		$this->rules->match(
			Rule::BLOCK,
			[
				'email'   => 'sam@example.com',
				'ip'      => '203.0.113.9',
				'country' => 'GB',
			]
		);

		$this->assertSame(
			[
				[ 'find', 'block', [ 'email', 'domain', 'tld', 'ip', 'country' ] ],
				[ 'patterns', 'block', 'ip' ],
				[ 'patterns', 'block', 'user_agent' ],
			],
			$store->asked
		);
	}

	public function test_who_has_every_key_and_a_filter(): void {
		add_filter(
			'test_rule_who',
			static function ( array $who, string $extra ): array {
				$who['network'] = $extra;

				return $who;
			},
			10,
			2
		);

		$this->assertSame(
			[
				'ip'         => '203.0.113.9',
				'email'      => '',
				'login'      => '',
				'country'    => '',
				'user_agent' => '',
				'asn'        => '',
				'network'    => 'vpn',
			],
			$this->rules->who( [ 'ip' => '203.0.113.9' ], 'vpn' )
		);
	}
}
