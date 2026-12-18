<?php
/**
 * URL rewrite rules for /resources/community/.
 *
 * Registers the rewrite rule, query var, and template loader.
 * Flush is triggered via a flag set during activation (see activator).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Rewrite {

	public function __construct() {
		add_action( 'init', array( $this, 'register_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_filter( 'template_include', array( $this, 'template_loader' ) );
	}

	/**
	 * Register rewrite rules for the community landing page.
	 */
	public function register_rules(): void {
		add_rewrite_rule(
			'^resources/community/page/([0-9]+)/?$',
			'index.php?aifirst_community_page=1&paged=$matches[1]',
			'top'
		);

		add_rewrite_rule(
			'^resources/community/?$',
			'index.php?aifirst_community_page=1',
			'top'
		);
	}

	/**
	 * Register the custom query var.
	 *
	 * @param string[] $vars Existing query vars.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'aifirst_community_page';
		return $vars;
	}

	/**
	 * Load the community landing template when the query var is set.
	 */
	public function template_loader( string $template ): string {
		if ( ! get_query_var( 'aifirst_community_page' ) ) {
			return $template;
		}

		$custom = AIFIRST_COMMUNITY_DIR . 'templates/public/community-landing.php';

		if ( file_exists( $custom ) ) {
			return $custom;
		}

		return $template;
	}
}
