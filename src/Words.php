<?php
/**
 * What a refusal is said in, unless the plugin says otherwise.
 *
 * @package SugarCommerce\AccessRules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules;

/**
 * The sentences, keyed by what they are about.
 *
 * Plain and about no plugin in particular: "visitors", never "buyers" or
 * "your shop". A plugin hands its own in as `words`, any key it likes,
 * and those are used first; a key it leaves out is said in these.
 *
 * Some keys fall back to another: `self_ip`, `self_email`, `self_login`,
 * `self_user_agent` and `self_asn` to `self`, so a plugin that says one
 * sentence for all of them sets `self` alone.
 *
 * @since 1.0.0
 */
final class Words {

	/**
	 * Every default sentence.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function defaults(): array {
		return [
			'bad_action'        => __( 'Choose whether to block or always allow.', 'sugarcommerce' ),
			'bad_type'          => __( 'Choose what kind of rule this is.', 'sugarcommerce' ),
			'empty'             => __( 'Enter what the rule is about.', 'sugarcommerce' ),
			'too_long'          => __( 'That is too long for a rule.', 'sugarcommerce' ),
			'not_email'         => __( 'That is not an email address.', 'sugarcommerce' ),
			'email_is_domain'   => __( 'That is an email provider, not one person’s address. Choose “Email provider” to cover everyone there.', 'sugarcommerce' ),
			'not_domain'        => __( 'That is not an email provider. Enter the part of an address after the @, such as mailinator.com.', 'sugarcommerce' ),
			'domain_is_email'   => __( 'That is one person’s address. Choose “Email address” for them, or enter only the part after the @ to cover everyone there.', 'sugarcommerce' ),
			'not_tld'           => __( 'That is not an email ending. Enter what addresses end with, such as .xyz.', 'sugarcommerce' ),
			'not_email_pattern' => __( 'Enter an email address, a domain such as @example.com or example.com, or an ending such as .ru.', 'sugarcommerce' ),
			'not_ip'            => __( 'That is not an IP address. Enter one such as 203.0.113.9, or a range such as 203.0.113.0/24.', 'sugarcommerce' ),
			'local'             => __( 'That address is this server itself, and a rule on it would stop nobody.', 'sugarcommerce' ),
			'range_too_wide'    => __( 'That range covers a very large part of the internet and would stop most of your visitors. Enter a smaller one.', 'sugarcommerce' ),
			/* translators: %d: the fewest characters a rule may have. */
			'agent_short'       => __( 'That is too short: it would match far more than you mean. Enter at least %d characters, such as python-requests.', 'sugarcommerce' ),
			'agent_ordinary'    => __( 'Ordinary browsers say that about themselves, so this would stop real visitors. Enter something only the bot says, such as python-requests or curl/.', 'sugarcommerce' ),
			'not_asn'           => __( 'That is not a network number. Enter an ASN such as AS14061, or the number alone.', 'sugarcommerce' ),
			'asn_reserved'      => __( 'That network number is private or reserved, so nobody arrives from it. Enter a public one such as AS14061.', 'sugarcommerce' ),
			'not_country'       => __( 'That is not a country. Enter its name or its two-letter code, such as GB.', 'sugarcommerce' ),
			'not_username'      => __( 'Choose an account, or enter a username.', 'sugarcommerce' ),
			/* translators: %s: the kind of rule, in lower case, such as "postcode". */
			'invalid'           => __( 'Enter a %s.', 'sugarcommerce' ),
			'block_only'        => __( 'That kind of rule can only block, never always allow.', 'sugarcommerce' ),
			'self'              => __( 'That would block you. Choose something else, or always allow yourself first.', 'sugarcommerce' ),
			'self_ip'           => __( 'That would block the connection you are using right now.', 'sugarcommerce' ),
			'self_email'        => __( 'That would block your own email address.', 'sugarcommerce' ),
			'self_login'        => __( 'That would block your own account.', 'sugarcommerce' ),
			'self_user_agent'   => __( 'That would block the browser you are using right now.', 'sugarcommerce' ),
			'self_asn'          => __( 'That would block the network you are connected through right now.', 'sugarcommerce' ),
			'exists'            => __( 'That rule is there already.', 'sugarcommerce' ),
			'not_saved'         => __( 'That could not be saved. Please try again.', 'sugarcommerce' ),
			'not_found'         => __( 'That rule is not there any more.', 'sugarcommerce' ),
		];
	}
}
