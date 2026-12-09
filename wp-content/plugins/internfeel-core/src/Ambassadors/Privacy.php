<?php
/**
 * The program's personal data (architecture.md 10): WordPress's Export and Erase Personal Data tools
 * include it, and deleting an account removes it.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

defined( 'ABSPATH' ) || exit;

/**
 * Applications hold the WhatsApp number, LinkedIn and answers; they are deleted. Ambassador rows are
 * kept for the season's totals but marked removed, and their certificates revoked, so nothing public
 * names the person any more.
 */
final class Privacy {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_action( 'deleted_user', array( self::class, 'on_deleted_user' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
	}

	/**
	 * An account was deleted.
	 *
	 * @param int $user_id Student.
	 */
	public static function on_deleted_user( int $user_id ): void {
		self::erase_user( $user_id );
	}

	/**
	 * Remove a student's program data.
	 *
	 * @param int $user_id Student.
	 * @return int How many items were removed or anonymised.
	 */
	public static function erase_user( int $user_id ): int {
		global $wpdb;

		$items = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the program's own tables.
		$items += (int) $wpdb->delete( Tables::name( 'amb_applications' ), array( 'user_id' => $user_id ) );
		$wpdb->update( Tables::name( 'amb_events' ), array( 'user_id' => 0 ), array( 'user_id' => $user_id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( self::rows( $user_id ) as $ambassador ) {
			AmbassadorCertificates::revoke_all( $ambassador['id'], __( 'The holder deleted their account.', 'internfeel' ) );
			Roster::update(
				$ambassador['id'],
				array(
					'status'              => 'removed',
					'removed_reason'      => __( 'Account deleted', 'internfeel' ),
					'leaderboard_opt_out' => 1,
					'note'                => '',
				)
			);
			++$items;
		}

		return $items;
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( array $exporters ): array {
		$exporters['internfeel-ambassadors'] = array(
			'exporter_friendly_name' => __( 'InternFeel Campus Ambassador Program', 'internfeel' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( array $erasers ): array {
		$erasers['internfeel-ambassadors'] = array(
			'eraser_friendly_name' => __( 'InternFeel Campus Ambassador Program', 'internfeel' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export a student's applications, ambassador records and certificates.
	 *
	 * @param string $email Email address.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( ! $user instanceof \WP_User ) {
			return array(
				'data' => $data,
				'done' => true,
			);
		}

		foreach ( Seasons::all() as $season ) {
			$application = Applications::for_user( $user->ID, $season['id'] );
			if ( null !== $application ) {
				$fields = array();
				foreach ( array( 'full_name', 'email', 'whatsapp', 'city', 'course', 'year_of_study', 'graduation_year', 'linkedin_url', 'instagram', 'reach', 'why', 'how', 'status', 'created_at' ) as $key ) {
					$fields[] = array(
						'name'  => $key,
						'value' => (string) $application[ $key ],
					);
				}
				$fields[] = array(
					'name'  => 'college',
					'value' => Colleges::label( $application['college_id'] ),
				);
				$data[]   = array(
					'group_id'    => 'internfeel-amb-applications',
					'group_label' => __( 'Ambassador applications', 'internfeel' ),
					'item_id'     => 'amb-application-' . $application['id'],
					'data'        => $fields,
				);
			}
		}

		foreach ( self::rows( $user->ID ) as $ambassador ) {
			$season       = Seasons::get( $ambassador['season_id'] );
			$certificates = implode( ', ', array_column( AmbassadorCertificates::for_ambassador( $ambassador['id'] ), 'id' ) );
			$data[]       = array(
				'group_id'    => 'internfeel-amb-seasons',
				'group_label' => __( 'Ambassador seasons', 'internfeel' ),
				'item_id'     => 'ambassador-' . $ambassador['id'],
				'data'        => array(
					array(
						'name'  => 'season',
						'value' => null === $season ? '' : $season['name'],
					),
					array(
						'name'  => 'referral_code',
						'value' => $ambassador['referral_code'],
					),
					array(
						'name'  => 'status',
						'value' => $ambassador['status'],
					),
					array(
						'name'  => 'tier',
						'value' => $ambassador['current_tier'],
					),
					array(
						'name'  => 'approved',
						'value' => (string) $ambassador['approved_count'],
					),
					array(
						'name'  => 'certificates',
						'value' => $certificates,
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * The privacy tool's eraser.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: int, items_retained: int, messages: list<string>, done: bool}
	 */
	public static function erase( string $email ): array {
		$user = get_user_by( 'email', $email );

		return array(
			'items_removed'  => $user instanceof \WP_User ? self::erase_user( $user->ID ) : 0,
			'items_retained' => 0,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Every ambassador row for a student.
	 *
	 * @param int $user_id Student.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<array{id: int, season_id: int, referral_code: string, status: string, current_tier: string, approved_count: int}>
	 */
	private static function rows( int $user_id ): array {
		$rows = array();
		foreach ( Seasons::all() as $season ) {
			$ambassador = Roster::for_user( $user_id, $season['id'] );
			if ( null !== $ambassador ) {
				$rows[] = $ambassador;
			}
		}

		return $rows;
	}
}
