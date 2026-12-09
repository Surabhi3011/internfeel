<?php
/**
 * Scheduled and season messages (spec "Emails and notifications" 5, 8, 9, 10 and 11). Decided
 * 8 December 2026: they are dashboard notifications, never emails (plan.md section 4).
 *
 * One daily WP-Cron event (if_amb_daily) does the work: the referred-rejection digest every day, the
 * weekly progress update on Mondays, and the "14 days left" reminder once per season. A cPanel cron
 * job calls wp-cron.php so it runs on time behind the page cache (development.md, scheduled jobs).
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Fields\Fields;
use InternFeel\Moderation\Decisions;

defined( 'ABSPATH' ) || exit;

/**
 * The weekly update and the reminder honour the ambassador's opt-out (_if_amb_updates_off); the
 * others are transactional.
 */
final class Engagement {

	public const EVENT        = 'if_amb_daily';
	public const OPT_OUT_META = Fields::PREFIX . 'amb_updates_off';
	public const DIGEST_META  = Fields::PREFIX . 'amb_digest';

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::EVENT, array( self::class, 'daily' ) );
		add_action( 'if_moderation_reason', array( self::class, 'queue_rejection' ), 20, 2 );
		add_action( 'if_amb_season_status', array( self::class, 'on_status' ), 20, 2 );
		add_action( 'if_amb_dashboard_settings', array( self::class, 'setting' ) );
		add_action( 'if_amb_settings_saved', array( self::class, 'save_setting' ), 10, 2 );
	}

	/**
	 * Schedule the daily run at 09:00 in the site's time zone, once.
	 */
	public static function schedule(): void {
		if ( false !== wp_next_scheduled( self::EVENT ) ) {
			return;
		}
		$next = new \DateTimeImmutable( 'today 09:00', wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next = $next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'daily', self::EVENT );
	}

	/**
	 * The daily run.
	 *
	 * @param int $now Unix time; defaults to now (tests pass one).
	 */
	public static function daily( int $now = 0 ): void {
		$now = $now > 0 ? $now : time();
		self::send_digests();

		foreach ( Seasons::all() as $season ) {
			if ( 'active' !== $season['status'] ) {
				continue;
			}
			$days_left = (int) ceil( ( Seasons::timestamp( $season['ends_at'] ) - $now ) / DAY_IN_SECONDS );
			if ( $days_left <= 14 && $days_left > 0 ) {
				self::reminder( $season, $days_left );
			}
			if ( '1' === wp_date( 'N', $now ) && $now >= Seasons::timestamp( $season['starts_at'] ) && $days_left > 0 ) {
				self::weekly( $season, $now );
			}
		}
	}

	/**
	 * 8. Queue a referred experience's rejection for the ambassador's daily digest (category only).
	 *
	 * @param int    $post_id  Experience.
	 * @param string $category Reason category.
	 */
	public static function queue_rejection( int $post_id, string $category ): void {
		$ambassador = Roster::get( Links::referred_by( $post_id ) );
		if ( null === $ambassador || 'not_approved' !== Credit::referral_status( $post_id ) ) {
			return;
		}
		$queue   = get_user_meta( $ambassador['user_id'], self::DIGEST_META, true );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = $category;
		update_user_meta( $ambassador['user_id'], self::DIGEST_META, array_values( $queue ) );
	}

	/**
	 * Send and clear every queued digest.
	 */
	public static function send_digests(): void {
		$users  = get_users(
			array(
				'meta_key' => self::DIGEST_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the few ambassadors with something queued.
				'fields'   => 'ID',
				'number'   => 500,
			)
		);
		$labels = Decisions::categories();
		foreach ( $users as $user_id ) {
			$user_id = (int) $user_id;
			$stored  = get_user_meta( $user_id, self::DIGEST_META, true );
			$queue   = array_filter( is_array( $stored ) ? $stored : array(), static fn( mixed $item ): bool => is_string( $item ) && '' !== $item );
			delete_user_meta( $user_id, self::DIGEST_META );
			if ( array() === $queue ) {
				continue;
			}
			$reasons = array();
			foreach ( array_count_values( $queue ) as $category => $count ) {
				$reasons[] = ( $labels[ $category ] ?? $labels['other'] ) . ( $count > 1 ? ' ×' . $count : '' );
			}
			Notices::send(
				$user_id,
				sprintf(
					/* translators: 1: number of experiences, 2: reasons, such as "Proof unclear ×2, Duplicate". */
					_n( '%1$d experience you referred wasn’t approved. Reason: %2$s.', '%1$d experiences you referred weren’t approved. Reasons: %2$s.', count( $queue ), 'internfeel' ),
					count( $queue ),
					implode( ', ', $reasons )
				),
				Pages::url( 'dashboard' ),
				'digest:' . $user_id . ':' . wp_date( 'Y-m-d' )
			);
		}
	}

	/**
	 * 10. "14 days left", once per season, to active ambassadors who haven't turned updates off.
	 *
	 * @param array<string, mixed> $season    Season.
	 * @param int                  $days_left Days left.
	 * @phpstan-param array{id: int, name: string, thresholds: array<string, int>} $season
	 */
	private static function reminder( array $season, int $days_left ): void {
		foreach ( self::recipients( $season['id'] ) as $ambassador ) {
			$gap = self::gap( $ambassador, $season );
			Notices::send(
				$ambassador['user_id'],
				sprintf(
					/* translators: 1: days left, 2: season name, 3: progress, such as "3 more for Silver". */
					__( '%1$d days left in %2$s. %3$s Push to finish strong!', 'internfeel' ),
					$days_left,
					$season['name'],
					$gap
				),
				Pages::url( 'dashboard' ),
				'reminder:' . $season['id'] . ':' . $ambassador['id']
			);
		}
	}

	/**
	 * 9. The weekly progress update (Mondays).
	 *
	 * @param array<string, mixed> $season Season.
	 * @param int                  $now    Unix time.
	 * @phpstan-param array{id: int, name: string, ends_at: string, thresholds: array<string, int>} $season
	 */
	private static function weekly( array $season, int $now ): void {
		$week = wp_date( 'o-W', $now );
		$days = (int) ceil( ( Seasons::timestamp( $season['ends_at'] ) - $now ) / DAY_IN_SECONDS );
		foreach ( self::recipients( $season['id'] ) as $ambassador ) {
			$standing = Leaderboard::for_ambassador( $ambassador['id'] );
			Notices::send(
				$ambassador['user_id'],
				sprintf(
					/* translators: 1: approved this week, 2: total approved, 3: rank, 4: progress, 5: days left. */
					__( 'Your week on InternFeel: %1$d approved this week, %2$d in total, rank %3$d. %4$s %5$d days left.', 'internfeel' ),
					self::approved_since( $ambassador['id'], $now - WEEK_IN_SECONDS ),
					$ambassador['approved_count'],
					null === $standing ? 0 : $standing['rank'],
					self::gap( $ambassador, $season ),
					$days
				),
				Pages::url( 'dashboard' ),
				'weekly:' . $ambassador['id'] . ':' . $week
			);
		}
	}

	/**
	 * 5 and 11. Season start (status Active) and season results (status Closed), to every ambassador
	 * in the season.
	 *
	 * @param int    $season_id Season.
	 * @param string $status    New status.
	 */
	public static function on_status( int $season_id, string $status ): void {
		$season = Seasons::get( $season_id );
		if ( null === $season || ! in_array( $status, array( 'active', 'closed' ), true ) ) {
			return;
		}
		foreach ( Roster::for_season( $season_id, 'active' ) as $ambassador ) {
			if ( 'active' === $status ) {
				$message = sprintf(
					/* translators: 1: season name, 2: Bronze target, 3: end date. */
					__( '%1$s is live: start sharing! Your link and share kit are on your ambassador dashboard. Bronze is %2$d approved experiences; the season ends %3$s.', 'internfeel' ),
					$season['name'],
					$season['thresholds']['bronze'],
					Seasons::local( $season['ends_at'], 'j M Y' )
				);
				$link = Pages::url( 'dashboard' );
			} else {
				$tier    = 'none' === $ambassador['current_tier'] ? __( 'Ambassador', 'internfeel' ) : AmbassadorCertificates::tier_label( $ambassador['current_tier'] );
				$message = sprintf(
					/* translators: 1: season name, 2: final tier, 3: approved count. */
					__( '%1$s results are in: you finished as %2$s with %3$d approved experiences. See the Campus Leads, top college and Wall of Fame.', 'internfeel' ),
					$season['name'],
					$tier,
					$ambassador['approved_count']
				);
				$link = Pages::url( 'wall-of-fame' );
			}
			Notices::send( $ambassador['user_id'], $message, $link, $status . ':' . $season_id . ':' . $ambassador['id'] );
		}
	}

	/**
	 * The opt-out checkbox on the dashboard's settings.
	 *
	 * @param array<string, mixed> $ambassador Ambassador.
	 */
	public static function setting( array $ambassador ): void {
		$off = '1' === get_user_meta( (int) $ambassador['user_id'], self::OPT_OUT_META, true );
		?>
		<div class="if-field if-check">
			<input type="checkbox" id="if-amb-updates" name="updates" value="1" <?php checked( ! $off ); ?>>
			<label for="if-amb-updates"><?php esc_html_e( 'Send me the weekly progress update and the end-of-season reminder.', 'internfeel' ); ?></label>
		</div>
		<?php
	}

	/**
	 * Save the opt-out.
	 *
	 * @param int              $ambassador_id Ambassador.
	 * @param \WP_REST_Request $request       The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function save_setting( int $ambassador_id, \WP_REST_Request $request ): void {
		$ambassador = Roster::get( $ambassador_id );
		if ( null === $ambassador ) {
			return;
		}
		if ( in_array( (string) $request->get_param( 'updates' ), array( '1', 'on', 'true' ), true ) ) {
			delete_user_meta( $ambassador['user_id'], self::OPT_OUT_META );
		} else {
			update_user_meta( $ambassador['user_id'], self::OPT_OUT_META, '1' );
		}
	}

	/**
	 * Active ambassadors in a season who haven't turned the updates off.
	 *
	 * @param int $season_id Season.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<array{id: int, user_id: int, approved_count: int, current_tier: string}>
	 */
	private static function recipients( int $season_id ): array {
		return array_values(
			array_filter(
				Roster::for_season( $season_id, 'active' ),
				static fn( array $ambassador ): bool => '1' !== get_user_meta( $ambassador['user_id'], self::OPT_OUT_META, true )
			)
		);
	}

	/**
	 * "3 more for Silver.", or "Gold reached." once at the top.
	 *
	 * @param array<string, mixed> $ambassador Ambassador.
	 * @param array<string, mixed> $season     Season.
	 * @phpstan-param array{approved_count: int} $ambassador
	 * @phpstan-param array{thresholds: array<string, int>} $season
	 * @return string
	 */
	public static function gap( array $ambassador, array $season ): string {
		foreach ( Seasons::TIERS as $tier ) {
			$need = $season['thresholds'][ $tier ] - $ambassador['approved_count'];
			if ( $need > 0 ) {
				/* translators: 1: experiences needed, 2: tier, such as "Silver". */
				return sprintf( _n( '%1$d more for %2$s.', '%1$d more for %2$s.', $need, 'internfeel' ), $need, ucfirst( $tier ) );
			}
		}

		return __( 'Gold reached.', 'internfeel' );
	}

	/**
	 * How many of an ambassador's experiences started counting since a time.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @param int $since         Unix time.
	 * @return int
	 */
	public static function approved_since( int $ambassador_id, int $since ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count over three meta keys.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
				JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s AND a.meta_value = %s
				JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s AND c.meta_value = '1'
				JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = %s AND t.meta_value >= %s
				WHERE p.post_type = 'post' AND p.post_status = 'publish'",
				Links::POST_META,
				(string) $ambassador_id,
				Credit::META,
				Credit::AT_META,
				gmdate( 'Y-m-d H:i:s', $since )
			)
		);
	}
}
