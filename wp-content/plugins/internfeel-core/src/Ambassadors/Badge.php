<?php
/**
 * The "Verified Ambassador – Season N" badge (spec "Profile badge"). There is no public profile page,
 * so it shows next to the ambassador's name on their named experiences and comments and on their
 * dashboard (plan.md section 4), linking to their certificate's verify page.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Certificates\Certificates;

defined( 'ABSPATH' ) || exit;

/**
 * Bronze and above, from the newest season in which the student holds a valid certificate.
 */
final class Badge {

	/**
	 * The badge for a student, or null.
	 *
	 * @param int $user_id Student.
	 * @return array{label: string, url: string}|null
	 */
	public static function for_user( int $user_id ): ?array {
		if ( $user_id <= 0 ) {
			return null;
		}

		global $wpdb;
		$certificates = Tables::name( 'amb_certificates' );
		$ambassadors  = Tables::name( 'ambassadors' );
		$id           = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own tables.
			$wpdb->prepare(
				"SELECT c.id FROM {$certificates} c JOIN {$ambassadors} a ON a.id = c.ambassador_id WHERE c.user_id = %d AND c.revoked = 0 AND c.replaced_by = '' AND a.status = 'active' ORDER BY c.season_id DESC, c.issued_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
				$user_id
			)
		);

		$badge = null;
		if ( is_string( $id ) ) {
			$certificate = AmbassadorCertificates::get( $id );
			$season      = null === $certificate ? null : Seasons::get( $certificate['season_id'] );
			if ( null !== $season ) {
				$badge = array(
					/* translators: %s: season name, such as "Season 1". */
					'label' => sprintf( __( 'Verified Ambassador – %s', 'internfeel' ), $season['name'] ),
					'url'   => Certificates::verify_url( $id ),
				);
			}
		}
		return $badge;
	}

	/**
	 * The badge as HTML, or ''.
	 *
	 * @param int $user_id Student.
	 * @return string
	 */
	public static function html( int $user_id ): string {
		$badge = self::for_user( $user_id );
		if ( null === $badge ) {
			return '';
		}

		return '<a class="if-amb-badge" href="' . esc_url( $badge['url'] ) . '">' . esc_html( $badge['label'] ) . '</a>';
	}
}
