<?php
/**
 * The program's messages to students (spec "Emails and notifications"). Decided 8 December 2026:
 * they are dashboard notifications only, never emails (plan.md section 4).
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Notify\Notify;

defined( 'ABSPATH' ) || exit;

/**
 * One method per event. Each notification carries an event key, so it is raised once.
 */
final class Notices {

	public const TYPE = 'ambassador';

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_action( 'if_amb_application_received', array( self::class, 'received' ) );
		add_action( 'if_amb_application_decided', array( self::class, 'decided' ), 10, 2 );
		add_action( 'if_amb_added', array( self::class, 'welcome' ) );
		add_action( 'if_amb_removed', array( self::class, 'removed' ), 10, 2 );
	}

	/**
	 * Raise one ambassador notification.
	 *
	 * @param int    $user_id Student.
	 * @param string $message Message.
	 * @param string $link    Link on this site.
	 * @param string $key     Event key.
	 * @return bool
	 */
	public static function send( int $user_id, string $message, string $link, string $key ): bool {
		return Notify::add( $user_id, self::TYPE, $message, $link, 'amb:' . $key );
	}

	/**
	 * 1. Application received.
	 *
	 * @param int $id Application ID.
	 */
	public static function received( int $id ): void {
		$application = Applications::get( $id );
		$season      = null === $application ? null : Seasons::get( $application['season_id'] );
		if ( null === $application || null === $season ) {
			return;
		}
		self::send(
			$application['user_id'],
			sprintf(
				/* translators: 1: season name, 2: start date, 3: end date. */
				__( 'We got your InternFeel Ambassador application. You’ll hear from us within 5 days. %1$s runs %2$s to %3$s.', 'internfeel' ),
				$season['name'],
				Seasons::local( $season['starts_at'], 'j M Y' ),
				Seasons::local( $season['ends_at'], 'j M Y' )
			),
			Pages::url( 'apply' ),
			'received:' . $id
		);
	}

	/**
	 * 3 and 4. Application rejected or waitlisted (approval is the welcome).
	 *
	 * @param int    $id     Application ID.
	 * @param string $status New status.
	 */
	public static function decided( int $id, string $status ): void {
		$application = Applications::get( $id );
		if ( null === $application ) {
			return;
		}
		if ( 'rejected' === $status ) {
			$message = __( 'Thank you for applying to the InternFeel Ambassador Program. We can’t offer you a place this season. Please keep sharing experiences, and apply again next season.', 'internfeel' );
		} elseif ( 'waitlisted' === $status ) {
			$message = __( 'You’re on the InternFeel Ambassador waitlist. We’ll reach out if a spot opens this season.', 'internfeel' );
		} else {
			return;
		}
		self::send( $application['user_id'], $message, Pages::url(), $status . ':' . $id );
	}

	/**
	 * 2. Welcome, with the referral link.
	 *
	 * @param int $id Ambassador ID.
	 */
	public static function welcome( int $id ): void {
		$ambassador = Roster::get( $id );
		if ( null === $ambassador ) {
			return;
		}
		self::send(
			$ambassador['user_id'],
			sprintf(
				/* translators: %s: the ambassador's referral link. */
				__( 'You’re an InternFeel Campus Ambassador! Your link is %s. Your ambassador dashboard has your share kit, the guidelines and the WhatsApp community.', 'internfeel' ),
				Roster::link( $ambassador['referral_code'] )
			),
			Pages::url( 'dashboard' ),
			'welcome:' . $id
		);
	}

	/**
	 * 12. Removed from the program.
	 *
	 * @param int    $id     Ambassador ID.
	 * @param string $reason Why.
	 */
	public static function removed( int $id, string $reason ): void {
		$ambassador = Roster::get( $id );
		if ( null === $ambassador ) {
			return;
		}
		self::send(
			$ambassador['user_id'],
			/* translators: %s: reason. */
			sprintf( __( 'You have been removed from the InternFeel Ambassador Program: %s. Any ambassador certificates are revoked. Questions: contact@internfeel.com.', 'internfeel' ), $reason ),
			Pages::url(),
			'removed:' . $id
		);
	}
}
