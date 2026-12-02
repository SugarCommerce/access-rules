<?php
/**
 * Changing a rule: checked as adding one is, against every rule but itself.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use SugarCommerce\AccessRules\Rule;
use WP_Error;

/**
 * Rules::update(), Rules::clean() with a rule to leave out, and the stores'
 * update().
 */
final class UpdatingTest extends TestCase {

	public function test_what_is_not_given_keeps_what_it_was(): void {
		$id = (int) $this->rules->add(
			[
				'type'  => 'domain',
				'value' => 'mailinator.com',
				'note'  => 'Throwaway',
			]
		);

		$this->assertTrue( $this->rules->update( 'block', $id, [ 'note' => 'Throwaway addresses' ] ) );

		$this->assertSame(
			[
				'type'   => 'domain',
				'value'  => 'mailinator.com',
				'note'   => 'Throwaway addresses',
				'action' => 'block',
				'id'     => $id,
			],
			$this->store->all()[ $id ]
		);
	}

	public function test_a_new_value_is_read_as_its_type_and_refused_as_adding_would(): void {
		$id = $this->rule( 'ip', '203.0.113.9' );

		$this->assertTrue( $this->rules->update( 'block', $id, [ 'value' => '203.0.113.*' ] ) );
		$this->assertSame( '203.0.113.0/24', $this->stored( $id ) );

		foreach ( [
			[ [ 'value' => 'nonsense' ], 'test_rule_not_ip' ],
			[ [ 'value' => '0.0.0.0/0' ], 'test_rule_range_too_wide' ],
			[ [ 'value' => '' ], 'test_rule_empty' ],
			[ [ 'type' => 'postcode' ], 'test_rule_bad_type' ],
			[ [ 'action' => 'maybe' ], 'test_rule_bad_action' ],
			[ [ 'action' => 'allow', 'type' => 'country', 'value' => 'FR' ], 'test_rule_block_only' ],
		] as [ $changes, $code ] ) {
			$result = $this->rules->update( 'block', $id, $changes );

			$this->assertInstanceOf( WP_Error::class, $result, $code );
			$this->assertSame( $code, $result->get_error_code() );
			$this->assertSame( '203.0.113.0/24', $this->stored( $id ), 'Nothing is written when it is refused.' );
		}
	}

	public function test_it_is_not_there_already_because_it_is_itself(): void {
		$id    = $this->rule( 'email', 'pat@example.com' );
		$other = $this->rule( 'email', 'sam@example.com' );

		// The same value in another spelling is the same rule.
		$this->assertTrue( $this->rules->update( 'block', $id, [ 'value' => 'PAT@Example.com' ] ) );

		$result = $this->rules->update( 'block', $id, [ 'value' => 'Sam@example.com' ] );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'test_rule_exists', $result->get_error_code() );
		$this->assertSame( 'pat@example.com', $this->stored( $id ) );
		$this->assertSame( 'sam@example.com', $this->stored( $other ) );

		// And clean() is asked the same way: itself does not count.
		$this->assertIsArray( $this->rules->clean( [ 'type' => 'email', 'value' => 'pat@example.com' ], $id ) );
		$this->assertInstanceOf( WP_Error::class, $this->rules->clean( [ 'type' => 'email', 'value' => 'pat@example.com' ] ) );
	}

	public function test_a_block_can_become_an_allow_and_back(): void {
		$id = $this->rule( 'email', 'pat@example.com' );

		$this->assertSame( $id, $this->blocked( [ 'email' => 'pat@example.com' ] ) );
		$this->assertTrue( $this->rules->update( 'block', $id, [ 'action' => 'allow' ] ) );

		$this->assertSame( 0, $this->blocked( [ 'email' => 'pat@example.com' ] ) );
		$this->assertTrue( $this->rules->allows( [ 'email' => 'pat@example.com' ] ) );
		$this->assertNull( $this->store->get( 'block', $id ), 'Asked as what it was, it is not there.' );

		$this->assertTrue( $this->rules->update( 'allow', $id, [ 'action' => 'block' ] ) );
		$this->assertSame( $id, $this->blocked( [ 'email' => 'pat@example.com' ] ) );
	}

	public function test_a_rule_that_is_not_there_is_refused(): void {
		$id = $this->rule( 'email', 'pat@example.com' );

		foreach ( [ [ 'block', $id + 1 ], [ 'allow', $id ], [ 'block', 0 ] ] as [ $action, $which ] ) {
			$result = $this->rules->update( $action, $which, [ 'note' => 'x' ] );

			$this->assertInstanceOf( WP_Error::class, $result );
			$this->assertSame( 'test_rule_not_found', $result->get_error_code() );
			$this->assertNotSame( '', $result->get_error_message() );
		}
	}

	public function test_a_change_that_would_lock_out_whoever_makes_it_is_refused_unless_it_matches_what_it_did(): void {
		access_rules_reset();

		// Added by a script, before anybody signed in from that connection.
		$id = $this->rule( 'ip', '198.51.100.0/24' );

		access_rules_sign_in( 7, 'Owner', 'owner@myshop.example' );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.20';

		// Its note and anything else beside what it matches can change.
		$this->assertTrue( $this->rules->update( 'block', $id, [ 'note' => 'Card testing' ] ) );

		// What it matches cannot be made to cover them anew.
		$other = $this->rule( 'ip', '198.51.101.9' );
		$moved = $this->rules->update( 'block', $other, [ 'value' => '198.51.100.20' ] );

		$this->assertInstanceOf( WP_Error::class, $moved );
		$this->assertSame( 'test_rule_self', $moved->get_error_code() );
		$this->assertSame( '198.51.101.9', $this->stored( $other ) );
	}

	public function test_the_filter_is_asked_with_which_rule_and_can_refuse(): void {
		$given = [];

		add_filter(
			'test_clean_rule',
			static function ( $row, array $rule ) use ( &$given ) {
				$given[] = $rule['id'] ?? 0;

				return 'refuse' === ( $row['note'] ?? '' ) ? new WP_Error( 'mirror_says_no', 'No.' ) : $row;
			},
			10,
			2
		);

		$id = $this->rule( 'tld', 'xyz' );

		$this->assertSame( 'mirror_says_no', $this->rules->update( 'block', $id, [ 'note' => 'refuse' ] )->get_error_code() );
		$this->assertTrue( $this->rules->update( 'block', $id, [ 'note' => 'fine' ] ) );
		$this->assertSame( [ 0, $id, $id ], $given );
		$this->assertSame( 'fine', $this->store->all()[ $id ]['note'] );
	}

	public function test_a_change_is_announced_with_the_rule_before_and_after(): void {
		$heard = [];

		add_action(
			'test_rule_updated',
			static function ( $row, Rule $rule, Rule $before ) use ( &$heard ): void {
				$heard[] = [ $row['value'], $rule->action, $before->value, $before->action, $before->row()['value'] ];
			},
			10,
			3
		);

		$id = $this->rule( 'email', 'pat@example.com' );

		$this->rules->update( 'block', $id, [ 'value' => 'nonsense' ] );
		$this->rules->update( 'block', $id, [ 'value' => 'sam@example.com', 'action' => 'allow' ] );

		$this->assertSame( [ [ 'sam@example.com', 'allow', 'pat@example.com', 'block', 'pat@example.com' ] ], $heard );
		$this->assertSame( 'test_rule_updated', $this->rules->hook( 'updated' ) );
	}

	public function test_the_memory_store_refuses_what_a_unique_index_would(): void {
		$id    = $this->rule( 'email', 'pat@example.com' );
		$other = $this->rule( 'email', 'sam@example.com' );

		$this->assertFalse(
			$this->store->update(
				$other,
				[
					'action' => 'block',
					'type'   => 'email',
					'value'  => 'pat@example.com',
				]
			)
		);
		$this->assertFalse( $this->store->update( 99, [ 'note' => 'x' ] ) );
		$this->assertTrue( $this->store->update( $id, [ 'note' => 'x' ] ) );
		$this->assertSame( 'x', $this->store->all()[ $id ]['note'] );
	}
}
