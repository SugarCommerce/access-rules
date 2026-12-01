<?php
/**
 * What every test of the engine starts from.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Tests;

use PHPUnit\Framework\TestCase as Base;
use SugarCommerce\AccessRules\Rules;
use SugarCommerce\AccessRules\Store;
use SugarCommerce\AccessRules\Stores\Memory;
use WP_Error;

/**
 * Nobody signed in, no hooks, an empty Memory store, and the engine over
 * it under the context `test`.
 */
abstract class TestCase extends Base {

	/**
	 * The store the engine was made over.
	 *
	 * @var Memory
	 */
	protected Memory $store;

	/**
	 * The engine.
	 *
	 * @var Rules
	 */
	protected Rules $rules;

	protected function setUp(): void {
		parent::setUp();

		access_rules_reset();

		$this->store = new Memory();
		$this->rules = new Rules( 'test', $this->store );
	}

	protected function tearDown(): void {
		access_rules_reset();

		parent::tearDown();
	}

	/**
	 * A fresh engine with settings, over a fresh store.
	 *
	 * @param array<string, mixed> $config The settings.
	 * @param Store|null           $store  A store of the test's own.
	 *
	 * @return Rules
	 */
	protected function engine( array $config, ?Store $store = null ): Rules {
		$this->store = $store instanceof Memory ? $store : new Memory();
		$this->rules = new Rules( 'test', $store ?? $this->store, $config );

		return $this->rules;
	}

	/**
	 * Add a rule and insist it was taken.
	 *
	 * @param string $type   The type.
	 * @param string $value  What was typed.
	 * @param string $action `block` or `allow`.
	 *
	 * @return int The rule's id.
	 */
	protected function rule( string $type, string $value, string $action = 'block' ): int {
		$id = $this->rules->add(
			[
				'action' => $action,
				'type'   => $type,
				'value'  => $value,
			]
		);

		$this->assertIsInt( $id, $id instanceof WP_Error ? $id->get_error_code() . ': ' . $id->get_error_message() : '' );

		return $id;
	}

	/**
	 * The stored value of a rule.
	 *
	 * @param int $id The rule.
	 *
	 * @return string
	 */
	protected function stored( int $id ): string {
		return (string) ( $this->store->all()[ $id ]['value'] ?? '' );
	}

	/**
	 * The id of the rule that blocks somebody, or 0.
	 *
	 * @param array<string, mixed> $who   The visitor.
	 * @param string               $stage The stage.
	 *
	 * @return int
	 */
	protected function blocked( array $who, string $stage = '' ): int {
		return (int) $this->rules->check( $who, $stage )?->id;
	}

	/**
	 * What adding a rule was refused with, or '' when it was taken.
	 *
	 * @param string $type   The type.
	 * @param string $value  What was typed.
	 * @param string $action `block` or `allow`.
	 *
	 * @return string The error code.
	 */
	protected function refused( string $type, string $value, string $action = 'block' ): string {
		$result = $this->rules->add(
			[
				'action' => $action,
				'type'   => $type,
				'value'  => $value,
			]
		);

		return $result instanceof WP_Error ? $result->get_error_code() : '';
	}
}
