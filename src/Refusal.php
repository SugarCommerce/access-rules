<?php
/**
 * Why a value will not do as a rule.
 *
 * @package SugarCommerce\AccessRules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules;

/**
 * The answer a type's reader gives instead of a value: a reason, which
 * becomes the end of the error code, and the word it is said in.
 *
 * The readers in Types/ are plain functions and know nothing of a plugin's
 * prefix or its sentences. Rules turns this into the WP_Error the plugin
 * shows, in the plugin's words and with the plugin's code.
 *
 * @since 1.0.0
 */
final class Refusal {

	/**
	 * Say why a value was refused.
	 *
	 * @param string $reason The end of the code: `not_ip`, `range_too_wide`.
	 * @param string $word   The sentence's key in Words, when it is not the
	 *                       reason itself (two sentences can share a code).
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly string $reason,
		public readonly string $word = '',
	) {}

	/**
	 * The sentence's key.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function word(): string {
		return '' !== $this->word ? $this->word : $this->reason;
	}
}
