<?php
/**
 * Adding a rule: what is refused, in which words, and what is announced.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\AccessRules\Rule;
use WP_Error;

/**
 * The checks between what somebody typed and a rule being kept.
 */
final class AddingTest extends TestCase {

	/**
	 * What is not the kind of thing it claims to be is refused, in words.
	 *
	 * @param string $type   The type.
	 * @param string $value  What was typed.
	 * @param string $reason The end of the code it is refused with.
	 */
	#[DataProvider( 'nonsense' )]
	public function test_nonsense_is_refused( string $type, string $value, string $reason ): void {
		$result = $this->rules->add(
			[
				'type'  => $type,
				'value' => $value,
			]
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'test_rule_' . $reason, $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertSame( [], $this->store->all() );
	}

	/**
	 * Lines and why each is refused.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function nonsense(): array {
		return [
			'no type'                    => [ 'postcode', 'AB1 2CD', 'bad_type' ],
			'nothing typed'              => [ 'email', '   ', 'empty' ],
			'a domain as an email'       => [ 'email', 'mailinator.com', 'not_email' ],
			'a word as an email'         => [ 'email', 'pat', 'not_email' ],
			'one person everywhere'      => [ 'email', 'pat@*', 'not_email' ],
			'an email as a domain'       => [ 'domain', 'pat@example.com', 'not_domain' ],
			'an ending as a domain'      => [ 'domain', 'xyz', 'not_domain' ],
			'a sentence as a domain'     => [ 'domain', 'bad people.com', 'not_domain' ],
			'an address as a domain'     => [ 'domain', '203.0.113.9', 'not_domain' ],
			'localhost as a domain'      => [ 'domain', '@localhost', 'not_domain' ],
			'an email as an ending'      => [ 'tld', 'pat@example.com', 'not_tld' ],
			'an address as an ending'    => [ 'tld', '203.0.113.9', 'not_tld' ],
			'a bot name as an ending'    => [ 'tld', 'python-requests', 'not_tld' ],
			'digits as an ending'        => [ 'tld', 'x1', 'not_tld' ],
			'a word as an address'       => [ 'ip', 'localhost', 'not_ip' ],
			'too many octets'            => [ 'ip', '203.0.113.9.1', 'not_ip' ],
			'an octet too large'         => [ 'ip', '203.0.113.256', 'not_ip' ],
			'a prefix too long'          => [ 'ip', '203.0.113.0/33', 'not_ip' ],
			'a prefix that is a word'    => [ 'ip', '203.0.113.0/wide', 'not_ip' ],
			'a starred part too large'   => [ 'ip', '203.*.113.256', 'not_ip' ],
			'from an address to a word'  => [ 'ip', '203.0.113.1-fifty', 'not_ip' ],
			'nothing but stars'          => [ 'ip', '*.*.*.*', 'range_too_wide' ],
			'three parts and a star'     => [ 'ip', '203.*.9', 'not_ip' ],
			'a gap between ipv6 stars'   => [ 'ip', '*::*', 'not_ip' ],
			'from ipv4 to ipv6'          => [ 'ip', '203.0.113.1-2001:db8::1', 'not_ip' ],
			'three ends'                 => [ 'ip', '203.0.113.1-203.0.113.5-203.0.113.9', 'not_ip' ],
			'everybody'                  => [ 'ip', '0.0.0.0/0', 'range_too_wide' ],
			'half the internet'          => [ 'ip', '128.0.0.0/1', 'range_too_wide' ],
			'everybody on ipv6'          => [ 'ip', '::/0', 'range_too_wide' ],
			'a star first'               => [ 'ip', '*.0.113.9', 'range_too_wide' ],
			'from-to, half the internet' => [ 'ip', '1.0.0.0-200.0.0.0', 'range_too_wide' ],
			'from-to, most of ipv6'      => [ 'ip', '2001:db8::1-2a00::1', 'range_too_wide' ],
			'this machine'               => [ 'ip', '127.0.0.1', 'local' ],
			'this machine on ipv6'       => [ 'ip', '::1', 'local' ],
			'a bot in three letters'     => [ 'user_agent', 'bot', 'agent_short' ],
			'what every browser says'    => [ 'user_agent', 'Mozilla', 'agent_ordinary' ],
			'safari'                     => [ 'user_agent', 'Safari', 'agent_ordinary' ],
			'chrome'                     => [ 'user_agent', 'chrome', 'agent_ordinary' ],
			'applewebkit'                => [ 'user_agent', 'AppleWebKit', 'agent_ordinary' ],
			'firefox'                    => [ 'user_agent', 'Firefox/', 'agent_ordinary' ],
			'gecko'                      => [ 'user_agent', 'GECKO', 'agent_ordinary' ],
			'a phone'                    => [ 'user_agent', 'iPhone', 'agent_ordinary' ],
			'windows'                    => [ 'user_agent', 'Windows NT', 'agent_ordinary' ],
			'a country that is not'      => [ 'country', 'ZZ', 'not_country' ],
			'a country misspelt'         => [ 'country', 'Freedonia', 'not_country' ],
		];
	}

	public function test_an_unknown_action_is_refused(): void {
		$result = $this->rules->add(
			[
				'action' => 'ignore',
				'type'   => 'email',
				'value'  => 'pat@example.com',
			]
		);

		$this->assertSame( 'test_rule_bad_action', $result->get_error_code() );
	}

	public function test_a_refusal_names_its_field(): void {
		$this->assertSame( 'value', $this->rules->add( [
			'type' => 'email',
			'value' => 'nope',
		] )->get_error_data()['field'] );
		$this->assertSame( 'type', $this->rules->add( [
			'type' => '',
			'value' => 'nope',
		] )->get_error_data()['field'] );
	}

	public function test_a_refusal_is_said_with_the_plugins_words_and_codes(): void {
		$this->engine(
			[
				'code_prefix' => 'shop_block_',
				'codes'       => [ 'too_long' => 'shop_block_empty' ],
				'words'       => [
					'not_ip'      => 'Not an address, friend.',
					'agent_short' => 'At least %d, please.',
				],
				'max_length'  => 20,
			]
		);

		$not_ip = $this->rules->add( [
			'type' => 'ip',
			'value' => 'nope',
		] );

		$this->assertSame( 'shop_block_not_ip', $not_ip->get_error_code() );
		$this->assertSame( 'Not an address, friend.', $not_ip->get_error_message() );
		$this->assertSame( 'At least 4, please.', $this->rules->add( [
			'type' => 'user_agent',
			'value' => 'bot',
		] )->get_error_message() );
		$this->assertSame( 'shop_block_empty', $this->refused( 'email', 'somebody.with.a.long.name@example.com' ) );

		// A word the plugin left alone is the library's.
		$this->assertStringContainsString( 'not an email ending', $this->rules->add( [
			'type' => 'tld',
			'value' => '1',
		] )->get_error_message() );
	}

	public function test_a_value_too_long_to_keep_is_refused(): void {
		$fits = str_repeat( 'a.', 71 ) . 'examples';

		$this->assertSame( 150, strlen( $fits ) );
		$this->assertSame( '', $this->refused( 'domain', $fits ) );
		$this->assertSame( '', $this->refused( 'tld', $fits ) );
		$this->assertSame( 'test_rule_not_domain', $this->refused( 'domain', 'a' . $fits ) );
		$this->assertSame( 'test_rule_not_tld', $this->refused( 'tld', 'a' . $fits ) );
		$this->assertSame( 'test_rule_too_long', $this->refused( 'user_agent', str_repeat( 'python-', 22 ) ) );
	}

	public function test_a_rule_cannot_be_added_twice_in_another_spelling(): void {
		$this->rule( 'email', 'pat@example.com' );
		$this->rule( 'ip', '203.0.113.0/24' );
		$this->rule( 'tld', 'xyz' );

		foreach ( [ [ 'email', 'PAT@example.com' ], [ 'ip', '203.0.113.200/24' ], [ 'tld', '.XYZ' ], [ 'ip', '203.0.113.*' ] ] as [ $type, $value ] ) {
			$this->assertSame( 'test_rule_exists', $this->refused( $type, $value ), $value );
		}

		$this->assertCount( 3, $this->store->all() );

		// The same word as another type, or as the other action, is another rule.
		$this->rule( 'domain', 'xyz.example' );
		$this->rule( 'email', 'pat@example.com', 'allow' );
	}

	public function test_a_type_that_only_blocks_cannot_allow(): void {
		foreach ( [
			'country' => 'FR',
			'user_agent' => 'python-requests',
		] as $type => $value ) {
			$result = $this->rules->add(
				[
					'action' => 'allow',
					'type'   => $type,
					'value'  => $value,
				]
			);

			$this->assertSame( 'test_rule_block_only', $result->get_error_code(), $type );
			$this->assertStringContainsString( 'can only be blocked', $result->get_error_message() );
			$this->rule( $type, $value );
		}

		$this->assertSame( [ 'country', 'user_agent' ], $this->rules->types()->block_only() );

		// And one the plugin says only blocks.
		$this->engine( [
			'types' => [
				'email',
				'domain' => [ 'block_only' => 'A provider is never allowed.' ],
			],
		] );

		$this->assertSame( 'A provider is never allowed.', $this->rules->add( [
			'action' => 'allow',
			'type' => 'domain',
			'value' => 'example.com',
		] )->get_error_message() );
		$this->rule( 'email', 'pat@example.com', 'allow' );
	}

	public function test_nobody_can_block_themselves(): void {
		access_rules_sign_in( 7, 'Owner', 'owner@myshop.example' );

		$_SERVER['REMOTE_ADDR']     = '198.51.100.20';
		$_SERVER['HTTP_USER_AGENT'] = 'OwnerBrowser/1.0 (special build)';

		foreach ( [
			[ 'email', 'Owner@MyShop.example', 'your own email' ],
			[ 'domain', 'myshop.example', 'your own email' ],
			[ 'tld', 'example', 'your own email' ],
			[ 'username', 'owner', 'your own account' ],
			[ 'ip', '198.51.100.20', 'the connection' ],
			[ 'ip', '198.51.100.0/24', 'the connection' ],
			[ 'user_agent', 'ownerbrowser', 'the browser' ],
		] as [ $type, $value, $said ] ) {
			$result = $this->rules->add(
				[
					'type'  => $type,
					'value' => $value,
				]
			);

			$this->assertInstanceOf( WP_Error::class, $result, $type . ': ' . $value );
			$this->assertSame( 'test_rule_self', $result->get_error_code() );
			$this->assertStringContainsString( $said, $result->get_error_message() );
		}

		$this->assertSame( [], $this->store->all() );

		// Somebody else's is theirs to add, and so is an allow of their own.
		$this->rule( 'email', 'other@myshop.test' );
		$this->rule( 'ip', '198.51.101.0/24' );
		$this->rule( 'ip', '198.51.100.20', 'allow' );

		// Once they are always allowed, a block that covers them cannot stop them.
		$this->rule( 'ip', '198.51.100.0/24' );

		// Nobody signed in is nobody to lock out: a script, an import.
		access_rules_reset();

		$this->rule( 'email', 'owner@myshop.example' );
	}

	public function test_the_plugin_says_who_is_adding(): void {
		$this->engine(
			[
				'adder' => static fn(): array => [ 'ip' => '192.0.2.44' ],
				'words' => [ 'self' => 'That would lock you out.' ],
			]
		);

		$result = $this->rules->add( [
			'type' => 'ip',
			'value' => '192.0.2.0/24',
		] );

		$this->assertSame( 'That would lock you out.', $result->get_error_message() );
		$this->assertNull( $this->rules->locks_out( 'ip', '192.0.3.0/24' ) );
		$this->assertTrue( $this->rules->would_block( 'ip', '192.0.2.0/24', [ 'ip' => '192.0.2.44' ] ) );
		$this->assertInstanceOf( WP_Error::class, $this->rules->locks_out( 'email', 'pat@example.com', [ 'email' => 'PAT@example.com' ] ) );
	}

	public function test_a_type_of_the_plugins_own_is_handed_a_whole_visitor_about_whoever_adds(): void {
		$this->engine(
			[
				'adder' => static fn(): array => [
					'ip'    => '192.0.2.44',
					'login' => 'sam',
				],
			]
		);

		// Reads `login` without asking whether it is there, as a type may:
		// who() always fills it.
		add_filter(
			'test_rule_types',
			static fn( array $types ): array => $types + [
				'login_prefix' => [
					'sanitize' => 'strtolower',
					'matches'  => static fn( string $value, array $who ): bool => '' !== $who['login'] && '' === $who['ip'] && str_starts_with( $who['login'], $value ),
				],
			]
		);

		$this->assertInstanceOf( WP_Error::class, $this->rules->locks_out( 'login_prefix', 'sa' ), 'Their own login, asked alone.' );
		$this->assertNull( $this->rules->locks_out( 'login_prefix', 'pat' ) );
		$this->rule( 'login_prefix', 'pat' );
	}

	public function test_the_filter_can_refuse_or_change_a_rule(): void {
		add_filter(
			'test_clean_rule',
			static function ( $row, array $given, array $type ) {
				if ( 'country' === $row['type'] ) {
					return new WP_Error( 'firewall_says_no', 'The firewall cannot block a country.' );
				}

				$row['note'] = trim( ( $row['note'] ?? '' ) . ' [' . $type['label'] . ', typed ' . $given['value'] . ']' );

				return $row;
			},
			10,
			3
		);

		$this->assertSame( 'firewall_says_no', $this->refused( 'country', 'FR' ) );

		$id = (int) $this->rules->add(
			[
				'type'  => 'tld',
				'value' => '.XYZ',
				'note'  => 'Spam',
			]
		);

		$this->assertSame(
			[
				'type'   => 'tld',
				'value'  => 'xyz',
				'note'   => 'Spam [Email ending, typed .XYZ]',
				'action' => 'block',
				'id'     => $id,
			],
			$this->store->all()[ $id ]
		);

		add_filter( 'test_clean_rule', static fn(): array => [] );

		$this->assertSame( 'test_rule_not_saved', $this->refused( 'tld', 'zip' ) );
	}

	public function test_adding_and_removing_are_announced_with_the_row(): void {
		$heard = [];

		foreach ( [ 'added', 'removed' ] as $what ) {
			add_action(
				'test_rule_' . $what,
				static function ( $row, Rule $rule ) use ( &$heard, $what ): void {
					$heard[] = [ $what, $row['id'], $row['value'], $rule->action ];
				},
				10,
				2
			);
		}

		$id = $this->rule( 'ip', '203.0.113.9/32' );

		// Refused, so not announced.
		$this->refused( 'ip', '203.0.113.9' );
		$this->refused( 'ip', 'nonsense' );

		$this->assertTrue( $this->rules->remove( 'block', $id ) );
		$this->assertFalse( $this->rules->remove( 'block', $id ) );
		$this->assertFalse( $this->rules->remove( 'allow', $this->rule( 'email', 'pat@example.com' ) ) );
		$this->assertFalse( $this->rules->remove( 'block', 0 ) );

		$this->assertSame(
			[
				[ 'added', $id, '203.0.113.9', 'block' ],
				[ 'removed', $id, '203.0.113.9', 'block' ],
				[ 'added', $id + 1, 'pat@example.com', 'block' ],
			],
			$heard
		);
	}

	public function test_a_hook_can_have_the_plugins_own_name(): void {
		$this->engine(
			[
				'hooks' => [
					'added' => 'shop_block_added',
					'types' => 'shop_block_types',
				],
			]
		);

		$heard = 0;

		add_action( 'shop_block_added', static function () use ( &$heard ): void {
++$heard;
} );
		add_action( 'test_rule_added', static function () use ( &$heard ): void {
$heard += 100;
} );
		add_filter( 'shop_block_types', static fn( array $types ): array => array_diff_key( $types, [ 'country' => true ] ) );

		$this->rule( 'email', 'pat@example.com' );

		$this->assertSame( 1, $heard );
		$this->assertArrayNotHasKey( 'country', $this->rules->types()->all() );
		$this->assertSame( 'test_rule_who', $this->rules->hook( 'who' ) );
	}
}
