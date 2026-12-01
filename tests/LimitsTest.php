<?php
/**
 * The guards, at their edges.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use PHPUnit\Framework\TestCase as Base;
use SugarCommerce\AccessRules\Refusal;
use SugarCommerce\AccessRules\Types\Addresses;
use SugarCommerce\AccessRules\Types\Agents;

/**
 * Reading an address is the network package's. What a rule adds is where
 * it says no: a range too wide to be meant, the server itself, a browser
 * signature too short or too ordinary. Each limit is tried on both sides
 * of itself, because a limit that moved by one would pass every other test.
 */
final class LimitsTest extends Base {

	/**
	 * What is said about something typed as an address.
	 *
	 * @param string $typed What was typed.
	 *
	 * @return string The stored value, or the reason it was refused.
	 */
	private static function said( string $typed ): string {
		$result = Addresses::normalize( $typed );

		return $result instanceof Refusal ? $result->reason : $result;
	}

	public function test_the_widest_ipv4_prefix(): void {
		$this->assertSame( '10.0.0.0/8', self::said( '10.1.2.3/8' ) );
		$this->assertSame( 'range_too_wide', self::said( '10.1.2.3/7' ) );
		$this->assertSame( 'range_too_wide', self::said( '10.1.2.3/0' ) );
		$this->assertSame( '10.0.0.0/8', self::said( '10.*.*.*' ) );
	}

	public function test_the_widest_ipv6_prefix(): void {
		$this->assertSame( '2001::/16', self::said( '2001:db8::1/16' ) );
		$this->assertSame( 'range_too_wide', self::said( '2001:db8::1/15' ) );
		$this->assertSame( 'range_too_wide', self::said( '::/0' ) );
	}

	public function test_the_widest_span(): void {
		$this->assertSame( '1.0.0.0-1.255.255.255', self::said( '1.0.0.0-1.255.255.255' ) );
		$this->assertSame( 16777216, Addresses::size( '1.0.0.0-1.255.255.255' ) );
		$this->assertSame( 'range_too_wide', self::said( '1.0.0.0-2.0.0.0' ) );
		$this->assertSame( 'range_too_wide', self::said( '0.255.255.255-1.255.255.255' ) );
		$this->assertSame( '2001::-2001:ffff:ffff:ffff:ffff:ffff:ffff:ffff', self::said( '2001::-2001:ffff:ffff:ffff:ffff:ffff:ffff:ffff' ) );
		$this->assertSame( 'range_too_wide', self::said( '2001:ffff::-2002::' ) );
	}

	public function test_stars(): void {
		$this->assertSame( '203.*.*.9', self::said( '203.*.*.9' ) );
		$this->assertSame( 65536, Addresses::size( '203.*.*.9' ) );
		$this->assertSame( 'range_too_wide', self::said( '*.0.113.9' ) );
		$this->assertSame( 'range_too_wide', self::said( '*.*.*.*' ) );
		$this->assertSame( 'range_too_wide', self::said( ' *.999.1.1 ' ) );
		$this->assertSame( 'not_ip', self::said( '*.1.2' ) );
	}

	public function test_the_server_itself(): void {
		foreach ( [ '127.0.0.1', '127.9.9.9', '::1', '0:0:0:0:0:0:0:1', '[::1]', '::', '0.0.0.0', '::ffff:127.0.0.1', '127.0.0.1/32', '::1/128', '127.0.0.1-127.0.0.1' ] as $typed ) {
			$this->assertSame( 'local', self::said( $typed ), $typed );
		}

		// A range with the server inside it, however it is written.
		foreach ( [ '127.0.0.1/8', '127.0.0.*', '127.0.0.1-127.0.0.9', '0.0.0.0/8', '::1/127', '::/112' ] as $typed ) {
			$this->assertSame( 'local', self::said( $typed ), $typed );
		}

		// Its neighbours are not the server.
		$this->assertSame( '128.0.0.0/8', self::said( '128.0.0.1/8' ) );
		$this->assertSame( '126.255.255.255', self::said( '126.255.255.255' ) );
		$this->assertSame( '::2', self::said( '::2' ) );
	}

	public function test_a_wide_but_plausible_range_is_taken(): void {
		$this->assertSame( '45.0.0.0/8', self::said( '45.0.0.0/8' ) );
		$this->assertSame( '2001:db8::/32', self::said( '2001:db8::/32' ) );
		$this->assertSame( '10.20.0.0/16', self::said( '10.20.0.0/16' ) );
		$this->assertSame( '203.0.113.9', self::said( '203.0.113.9/32' ) );
		$this->assertSame( '192.0.2.7', self::said( '192.0.2.7-192.0.2.7' ) );
	}

	public function test_a_range_has_a_size_only_in_ipv4(): void {
		$this->assertTrue( Addresses::is_range( '2001:db8::/32' ) );
		$this->assertSame( 0, Addresses::size( '2001:db8::/32' ) );
		$this->assertSame( 0, Addresses::size( '2001:db8::1-2001:db8::ff' ) );
		$this->assertSame( 0, Addresses::size( '203.0.113.9' ) );
		$this->assertSame( 0, Addresses::size( 'nonsense' ) );
		$this->assertSame( 256, Addresses::size( '203.0.113.0/24' ) );
		$this->assertFalse( Addresses::is_range( '203.0.113.9' ) );
	}

	public function test_the_shortest_browser_signature(): void {
		$this->assertSame( 'curl', Agents::normalize( ' CURL ' ) );
		$this->assertSame( 'agent_short', Agents::normalize( 'cur' )->reason );
		$this->assertSame( 'cur', Agents::normalize( 'cur', 3 ) );
		$this->assertSame( 'agent_short', Agents::normalize( 'cu', 3 )->reason );
	}

	public function test_what_an_ordinary_browser_says(): void {
		foreach ( [ 'Mozilla', 'chrome', 'Safari', 'AppleWebKit', 'Firefox/', 'iPhone', 'Windows NT', 'like gecko' ] as $typed ) {
			$this->assertSame( 'agent_ordinary', Agents::normalize( $typed )->reason, $typed );
		}

		$this->assertSame( 'python-requests', Agents::normalize( 'Python-Requests' ) );
		$this->assertSame( 'chrome', Agents::normalize( 'chrome', 4, [] ) );
	}

	public function test_a_signature_is_found_however_it_is_spaced(): void {
		$this->assertTrue( Agents::matches( 'go http', [ 'user_agent' => "Go  HTTP\tclient" ] ) );
		$this->assertFalse( Agents::matches( 'go http', [ 'user_agent' => 'go-http-client' ] ) );
		$this->assertFalse( Agents::matches( '', [ 'user_agent' => 'anything' ] ) );
	}
}
