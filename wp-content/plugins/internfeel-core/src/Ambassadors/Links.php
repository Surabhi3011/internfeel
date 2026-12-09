<?php
/**
 * Ambassador links and attribution (spec "Referral, attribution and tier logic"): /r/a/{code}/
 * keeps the code in a 30-day cookie, logs a click and sends the visitor to the share page. A
 * sign-up records the ambassador; a submission stores which ambassador referred it, once.
 *
 * Student invites (Invites module, /join/?ref=) are a separate link type and are not touched.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Content\Pages;
use InternFeel\Fields\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * The cookie holds the last ambassador link clicked; it wins over earlier ones.
 */
final class Links {

	public const COOKIE      = 'if_amb';
	public const COOKIE_DAYS = 30;
	public const QUERY_VAR   = 'if_amb';

	/**
	 * Student meta: the ambassador whose link they signed up through, and when.
	 */
	public const SIGNUP_META    = Fields::PREFIX . 'amb_signup_id';
	public const SIGNUP_AT_META = Fields::PREFIX . 'amb_signup_at';

	/**
	 * Experience meta: the ambassador credited for it (0 when none), and when that was set.
	 */
	public const POST_META    = Fields::PREFIX . 'amb_id';
	public const POST_AT_META = Fields::PREFIX . 'amb_at';

	/**
	 * The /r/a/{code}/ rule.
	 */
	public static function rewrite(): void {
		add_rewrite_rule( '^r/a/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * Let WordPress read the code from the rewrite rule.
	 *
	 * @param string[] $vars Public query variables.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Handle a visit to an ambassador link: never cached, always redirected.
	 */
	public static function handle(): void {
		$code = (string) get_query_var( self::QUERY_VAR );
		if ( '' === $code ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		wp_safe_redirect( self::visit( $code, get_current_user_id() ), 302 );
		exit;
	}

	/**
	 * Count a click and remember the code, then say where to go: the share page. An ambassador
	 * opening their own link is sent there too, but nothing is counted or kept.
	 *
	 * @param string $code   Referral code from the link.
	 * @param int    $viewer Signed-in visitor, or 0.
	 * @return string Where to send the visitor.
	 */
	public static function visit( string $code, int $viewer ): string {
		$target     = Pages::url( 'submit' );
		$ambassador = Roster::by_code( $code );
		if ( null === $ambassador || ! self::is_live( $ambassador ) || ( $viewer > 0 && $viewer === $ambassador['user_id'] ) ) {
			return $target;
		}

		self::record( $ambassador['id'], 'click', $viewer );
		self::set_cookie( $ambassador['referral_code'] );

		return $target;
	}

	/**
	 * On sign-up (email or Google) with an ambassador cookie, record the ambassador once. The cookie
	 * stays, so the new student's first submission is credited too.
	 *
	 * @param int $user_id New user.
	 */
	public static function attribute_signup( int $user_id ): void {
		if ( is_user_logged_in() || metadata_exists( 'user', $user_id, self::SIGNUP_META ) ) {
			return;
		}

		$ambassador = self::from_cookie();
		if ( null === $ambassador || $ambassador['user_id'] === $user_id ) {
			return;
		}

		update_user_meta( $user_id, self::SIGNUP_META, $ambassador['id'] );
		update_user_meta( $user_id, self::SIGNUP_AT_META, current_time( 'mysql', true ) );
		self::record( $ambassador['id'], 'signup', $user_id );
	}

	/**
	 * At an experience's first submission, store the ambassador who referred it: the last link the
	 * author clicked, else the ambassador they signed up through. It is set once (0 when nobody
	 * qualifies) and never changes. An ambassador never credits themselves, and nothing is credited
	 * outside the ambassador's active season.
	 *
	 * @param int $post_id Experience.
	 * @param int $author  Its author.
	 */
	public static function attribute_submission( int $post_id, int $author ): void {
		if ( metadata_exists( 'post', $post_id, self::POST_META ) ) {
			return;
		}

		$candidates = array();
		if ( get_current_user_id() === $author ) {
			$candidates[] = self::from_cookie();
		}
		$signup = (int) get_user_meta( $author, self::SIGNUP_META, true );
		if ( $signup > 0 ) {
			$candidates[] = Roster::get( $signup );
		}

		$credited = 0;
		foreach ( $candidates as $ambassador ) {
			if ( null !== $ambassador && self::can_credit( $ambassador, $author ) ) {
				$credited = $ambassador['id'];
				break;
			}
		}

		update_post_meta( $post_id, self::POST_META, $credited );
		if ( $credited > 0 ) {
			update_post_meta( $post_id, self::POST_AT_META, current_time( 'mysql', true ) );
		}
	}

	/**
	 * The ambassador credited for an experience, or 0.
	 *
	 * @param int $post_id Experience.
	 * @return int
	 */
	public static function referred_by( int $post_id ): int {
		return (int) get_post_meta( $post_id, self::POST_META, true );
	}

	/**
	 * Whether an ambassador can be credited for an author's submission made now.
	 *
	 * @param array<string, mixed> $ambassador Ambassador.
	 * @param int                  $author     Author.
	 * @phpstan-param array{id: int, user_id: int, season_id: int, status: string} $ambassador
	 * @return bool
	 */
	public static function can_credit( array $ambassador, int $author ): bool {
		if ( 'active' !== $ambassador['status'] || $ambassador['user_id'] === $author ) {
			return false;
		}
		$season = Seasons::get( $ambassador['season_id'] );

		return null !== $season && Seasons::accepts_credit( $season );
	}

	/**
	 * Store a click or sign-up.
	 *
	 * @param int    $ambassador_id Ambassador.
	 * @param string $kind          click or signup.
	 * @param int    $user_id       The student, when known.
	 */
	public static function record( int $ambassador_id, string $kind, int $user_id = 0 ): void {
		global $wpdb;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_events' ),
			array(
				'ambassador_id' => $ambassador_id,
				'kind'          => $kind,
				'user_id'       => $user_id,
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * How many events of one kind an ambassador has.
	 *
	 * @param int    $ambassador_id Ambassador.
	 * @param string $kind          click or signup.
	 * @return int
	 */
	public static function count( int $ambassador_id, string $kind ): int {
		global $wpdb;

		$table = Tables::name( 'amb_events' );

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ambassador_id = %d AND kind = %s", $ambassador_id, $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
	}

	/**
	 * Whether a link should count: the ambassador is active and their season is not a draft or closed.
	 *
	 * @param array<string, mixed> $ambassador Ambassador.
	 * @phpstan-param array{status: string, season_id: int} $ambassador
	 * @return bool
	 */
	private static function is_live( array $ambassador ): bool {
		$season = Seasons::get( $ambassador['season_id'] );

		return 'active' === $ambassador['status'] && null !== $season && ! in_array( $season['status'], array( 'draft', 'closed' ), true );
	}

	/**
	 * The ambassador in the visitor's cookie, if any.
	 *
	 * @return array<string, mixed>|null
	 * @phpstan-return array{id: int, user_id: int, season_id: int, status: string, referral_code: string}|null
	 */
	private static function from_cookie(): ?array {
		$code = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		return '' === $code ? null : Roster::by_code( $code );
	}

	/**
	 * Keep the code for 30 days, replacing any earlier ambassador's.
	 *
	 * @param string $code Referral code.
	 */
	private static function set_cookie( string $code ): void {
		$_COOKIE[ self::COOKIE ] = $code;
		if ( headers_sent() ) {
			return;
		}
		$path = defined( 'COOKIEPATH' ) && '' !== (string) constant( 'COOKIEPATH' ) ? (string) constant( 'COOKIEPATH' ) : '/';
		setcookie(
			self::COOKIE,
			$code,
			array(
				'expires'  => time() + self::COOKIE_DAYS * DAY_IN_SECONDS,
				'path'     => $path,
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
