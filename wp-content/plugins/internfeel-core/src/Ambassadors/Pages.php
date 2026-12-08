<?php
/**
 * The program's public pages under /ambassadors/ (spec "Pages and features to build"). They are not
 * WordPress pages: a rewrite rule picks a theme template from the theme's ambassadors/ folder.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

defined( 'ABSPATH' ) || exit;

/**
 * /ambassadors/ and its sub-pages.
 */
final class Pages {

	public const QUERY_VAR = 'if_amb_page';

	/**
	 * Sub-pages and their titles. "home" is /ambassadors/ itself.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'home'         => __( 'Campus Ambassador Program', 'internfeel' ),
			'apply'        => __( 'Apply to be a Campus Ambassador', 'internfeel' ),
			'dashboard'    => __( 'Ambassador dashboard', 'internfeel' ),
			'leaderboard'  => __( 'Ambassador leaderboard', 'internfeel' ),
			'wall-of-fame' => __( 'Ambassador Wall of Fame', 'internfeel' ),
			'guidelines'   => __( 'Ambassador guidelines', 'internfeel' ),
			'terms'        => __( 'Ambassador program terms', 'internfeel' ),
		);
	}

	/**
	 * Pages that hold personal details or forms: never cached or indexed.
	 */
	public const PRIVATE_PAGES = array( 'apply', 'dashboard' );

	/**
	 * The rewrite rules. Schema step 14 flushes them once.
	 */
	public static function rewrite(): void {
		add_rewrite_rule( '^ambassadors/?$', 'index.php?' . self::QUERY_VAR . '=home', 'top' );
		$subpages = implode( '|', array_map( 'preg_quote', array_diff( array_keys( self::all() ), array( 'home' ) ) ) );
		add_rewrite_rule( '^ambassadors/(' . $subpages . ')/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * Let WordPress read the page key.
	 *
	 * @param string[] $vars Public query variables.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * The page being shown, or '' when this is not an ambassador page.
	 *
	 * @return string
	 */
	public static function current(): string {
		$page = (string) get_query_var( self::QUERY_VAR );

		return array_key_exists( $page, self::all() ) ? $page : '';
	}

	/**
	 * A page's address.
	 *
	 * @param string $page Page key; "home" for /ambassadors/.
	 * @return string
	 */
	public static function url( string $page = 'home' ): string {
		return home_url( 'home' === $page ? '/ambassadors/' : '/ambassadors/' . $page . '/' );
	}

	/**
	 * Use the theme's ambassadors/{page}.php.
	 *
	 * @param string $template Template WordPress chose.
	 * @return string
	 */
	public static function template( string $template ): string {
		$page = self::current();
		if ( '' === $page ) {
			return $template;
		}

		global $wp_query;

		$file = locate_template( 'ambassadors/' . $page . '.php' );
		if ( '' === $file ) {
			// A page the theme does not have (yet): a plain 404.
			$wp_query->set_404();
			status_header( 404 );

			return get_404_template();
		}

		$wp_query->is_404 = false;
		status_header( 200 );

		return $file;
	}

	/**
	 * The page's title in the browser tab.
	 *
	 * @param array<string, string> $parts Title parts.
	 * @return array<string, string>
	 */
	public static function title( array $parts ): array {
		$page = self::current();
		if ( '' !== $page ) {
			$parts['title'] = self::all()[ $page ];
		}

		return $parts;
	}

	/**
	 * The same title when Yoast SEO prints it (Yoast ignores document_title_parts).
	 *
	 * @param string $title Yoast's title.
	 * @return string
	 */
	public static function yoast_title( string $title ): string {
		$page = self::current();

		return '' === $page ? $title : self::all()[ $page ] . ' - ' . get_bloginfo( 'name' );
	}

	/**
	 * Keep the private pages out of search engines.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		return in_array( self::current(), self::PRIVATE_PAGES, true ) ? wp_robots_no_robots( $robots ) : $robots;
	}
}
