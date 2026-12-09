<?php
/**
 * Ambassador credit (spec "Referral, attribution and tier logic"). Decided 8 December 2026: an
 * experience counts when it is both published and its proof verified (if_experience_verified, the
 * same event as badges and invite credits). Credit is taken back when a counted experience stops
 * being published, and a Fraud decision flags the referring ambassador.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Fields\Fields;
use InternFeel\Moderation\Decisions;
use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * _if_amb_credited on an experience: "1" while it counts, "revoked" once it stopped counting.
 */
final class Credit {

	public const META = Fields::PREFIX . 'amb_credited';

	/**
	 * When the experience last started counting, for the weekly update and the overview chart.
	 */
	public const AT_META = Fields::PREFIX . 'amb_credited_at';

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_action( 'if_experience_verified', array( self::class, 'on_verified' ), 20 );
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 20, 3 );
		add_action( 'if_moderation_reason', array( self::class, 'on_reason' ), 10, 3 );
	}

	/**
	 * A referred experience became published and verified.
	 *
	 * @param int $post_id Experience.
	 */
	public static function on_verified( int $post_id ): void {
		self::credit( $post_id );
	}

	/**
	 * Count an experience for its ambassador, once: they must still be active and their season active
	 * or in review (approvals in the review window count).
	 *
	 * @param int $post_id Experience.
	 * @return bool Whether it was counted now.
	 */
	public static function credit( int $post_id ): bool {
		$ambassador = Roster::get( Links::referred_by( $post_id ) );
		if ( null === $ambassador || '1' === get_post_meta( $post_id, self::META, true ) || 'publish' !== get_post_status( $post_id ) ) {
			return false;
		}
		$season = Seasons::get( $ambassador['season_id'] );
		if ( 'active' !== $ambassador['status'] || null === $season || ! in_array( $season['status'], array( 'active', 'review' ), true ) ) {
			return false;
		}

		update_post_meta( $post_id, self::META, '1' );
		update_post_meta( $post_id, self::AT_META, current_time( 'mysql', true ) );
		$count = self::recount( $ambassador['id'] );
		Roster::update( $ambassador['id'], array( 'last_credit_at' => current_time( 'mysql', true ) ) );

		if ( 1 === $count ) {
			Notices::send(
				$ambassador['user_id'],
				sprintf(
					/* translators: %d: approved experiences needed for Bronze. */
					__( 'Your first referred experience is live! 1 of %d to Bronze. Keep sharing your link.', 'internfeel' ),
					$season['thresholds']['bronze']
				),
				Pages::url( 'dashboard' ),
				'first:' . $ambassador['id']
			);
		}
		Tiers::check( $ambassador['id'] );

		return true;
	}

	/**
	 * Take the credit back when a counted experience is removed, rejected, trashed or unpublished,
	 * and give it again if it is published once more.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Experience.
	 */
	public static function on_transition( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'post' !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		$state = (string) get_post_meta( $post->ID, self::META, true );

		if ( 'publish' === $old_status && '1' === $state ) {
			self::revoke( $post->ID );
		} elseif ( 'publish' === $new_status && 'revoked' === $state && 'verified' === get_post_meta( $post->ID, Fields::PREFIX . 'verification_status', true ) ) {
			delete_post_meta( $post->ID, self::META );
			self::credit( $post->ID );
		}
	}

	/**
	 * Take back an experience's credit and re-run the tier check. Admins are told when that costs the
	 * ambassador a tier (Tiers::check).
	 *
	 * @param int $post_id Experience.
	 */
	public static function revoke( int $post_id ): void {
		$ambassador = Roster::get( Links::referred_by( $post_id ) );
		update_post_meta( $post_id, self::META, 'revoked' );
		if ( null === $ambassador ) {
			return;
		}
		self::recount( $ambassador['id'] );
		Log::add( 0, 'ambassador', $ambassador['id'], 'credit_revoked', (string) $post_id );
		Tiers::check( $ambassador['id'] );
	}

	/**
	 * A moderation decision with a reason category. Fraud flags the referring ambassador for review.
	 *
	 * @param int    $post_id  Experience.
	 * @param string $category Reason category.
	 * @param int    $actor    Admin.
	 */
	public static function on_reason( int $post_id, string $category, int $actor ): void {
		if ( 'fraud' !== $category ) {
			return;
		}
		$ambassador = Roster::get( Links::referred_by( $post_id ) );
		if ( null === $ambassador ) {
			return;
		}
		Roster::update( $ambassador['id'], array( 'flagged' => 1 ) );
		Log::add( $actor, 'ambassador', $ambassador['id'], 'flag', 'fraud', (string) $post_id );
	}

	/**
	 * Count an ambassador's experiences that count now, and store it.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return int
	 */
	public static function recount( int $ambassador_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count over two meta keys; WP_Query would load every post.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
				JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s AND a.meta_value = %s
				JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s AND c.meta_value = '1'
				WHERE p.post_type = 'post' AND p.post_status = 'publish'",
				Links::POST_META,
				(string) $ambassador_id,
				self::META
			)
		);
		Roster::update( $ambassador_id, array( 'approved_count' => $count ) );

		return $count;
	}

	/**
	 * Every experience referred by an ambassador, newest first, with only what the ambassador may
	 * see: date, status and the reason category. Never the author, text or proof.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return list<array{id: int, submitted: string, status: string, category: string, anonymous: bool}>
	 */
	public static function referrals( int $ambassador_id ): array {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'pending', 'publish', 'draft', 'rejected', 'removed' ),
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one ambassador's referrals in a season.
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one ambassador's referrals.
					array(
						'key'   => Links::POST_META,
						'value' => (string) $ambassador_id,
					),
				),
			)
		);

		$rows = array();
		foreach ( $posts as $post_id ) {
			$post_id = (int) $post_id;
			$rows[]  = array(
				'id'        => $post_id,
				'submitted' => (string) get_post_meta( $post_id, Links::POST_AT_META, true ),
				'status'    => self::referral_status( $post_id ),
				'category'  => (string) get_post_meta( $post_id, Decisions::CATEGORY_META, true ),
				'anonymous' => (bool) get_post_meta( $post_id, Fields::PREFIX . 'is_anonymous', true ),
			);
		}

		return $rows;
	}

	/**
	 * An ambassador's numbers: clicks, sign-ups, submitted, pending, approved, not approved, the
	 * approval rate (approved out of decided) and the latest activity.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return array{clicks: int, signups: int, submitted: int, pending: int, approved: int, not_approved: int, rate: float|null, low_rate: bool, last_activity: string}
	 */
	public static function summary( int $ambassador_id ): array {
		$counts = array(
			'pending'      => 0,
			'approved'     => 0,
			'not_approved' => 0,
			'removed'      => 0,
		);
		$last   = '';
		$rows   = self::referrals( $ambassador_id );
		foreach ( $rows as $row ) {
			++$counts[ $row['status'] ];
			$last = max( $last, $row['submitted'] );
		}
		global $wpdb;
		$table   = Tables::name( 'amb_events' );
		$latest  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created_at) FROM {$table} WHERE ambassador_id = %d", $ambassador_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
		$failed  = $counts['not_approved'] + $counts['removed'];
		$decided = $counts['approved'] + $failed;
		$rate    = $decided > 0 ? $counts['approved'] / $decided : null;

		return array(
			'clicks'        => Links::count( $ambassador_id, 'click' ),
			'signups'       => Links::count( $ambassador_id, 'signup' ),
			'submitted'     => count( $rows ),
			'pending'       => $counts['pending'],
			'approved'      => $counts['approved'],
			'not_approved'  => $failed,
			'rate'          => $rate,
			// The spec's fraud signal: under 50% approved, with at least 5 submissions.
			'low_rate'      => null !== $rate && $rate < 0.5 && count( $rows ) >= 5,
			'last_activity' => max( $last, $latest ),
		);
	}

	/**
	 * A referral's status as the ambassador sees it: approved (counts), pending, not_approved or
	 * removed.
	 *
	 * @param int $post_id Experience.
	 * @return string
	 */
	public static function referral_status( int $post_id ): string {
		$status = (string) get_post_status( $post_id );
		if ( '1' === get_post_meta( $post_id, self::META, true ) ) {
			return 'approved';
		}
		if ( in_array( $status, array( 'rejected' ), true ) || 'rejected' === get_post_meta( $post_id, Fields::PREFIX . 'verification_status', true ) ) {
			return 'not_approved';
		}
		if ( in_array( $status, array( 'removed', 'trash' ), true ) ) {
			return 'removed';
		}

		return 'pending';
	}
}
