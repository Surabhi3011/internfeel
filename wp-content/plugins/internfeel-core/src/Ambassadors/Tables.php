<?php
/**
 * The Campus Ambassador Program's own tables (docs/ambassador-program-spec.md, architecture.md 5.9).
 * No existing table is changed: experiences and users carry the program's links as _if_ meta.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

defined( 'ABSPATH' ) || exit;

/**
 * Table names and their CREATE statements, run through dbDelta by Schema steps.
 */
final class Tables {

	/**
	 * A table's full name.
	 *
	 * @param string $name Short name, such as "amb_seasons".
	 * @return string
	 */
	public static function name( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . 'if_' . $name;
	}

	/**
	 * Every table of the program's data model: seasons, ambassadors, link events (clicks and
	 * sign-ups), colleges, applications, tier events, certificates, rewards and the "tell me when
	 * applications open" list.
	 */
	public static function create(): void {
		self::delta(
			'amb_seasons',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(100) NOT NULL,
slug varchar(100) NOT NULL,
applications_open_at datetime NOT NULL,
applications_close_at datetime NOT NULL,
starts_at datetime NOT NULL,
ends_at datetime NOT NULL,
review_ends_at datetime NOT NULL,
status varchar(20) NOT NULL,
tier_thresholds text NOT NULL,
caps text NOT NULL,
whatsapp_link varchar(255) NOT NULL DEFAULT \'\',
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug),
KEY status (status)'
		);

		self::delta(
			'ambassadors',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
season_id bigint(20) unsigned NOT NULL,
application_id bigint(20) unsigned NOT NULL DEFAULT 0,
college_id bigint(20) unsigned NOT NULL DEFAULT 0,
referral_code varchar(40) NOT NULL,
status varchar(20) NOT NULL,
is_senior tinyint(1) NOT NULL DEFAULT 0,
leaderboard_opt_out tinyint(1) NOT NULL DEFAULT 0,
current_tier varchar(20) NOT NULL DEFAULT \'none\',
approved_count int(10) unsigned NOT NULL DEFAULT 0,
last_credit_at datetime NULL,
flagged tinyint(1) NOT NULL DEFAULT 0,
removed_reason varchar(255) NOT NULL DEFAULT \'\',
removed_at datetime NULL,
note text NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY referral_code (referral_code),
UNIQUE KEY user_season (user_id,season_id),
KEY season (season_id,status)'
		);

		self::delta(
			'amb_events',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ambassador_id bigint(20) unsigned NOT NULL,
kind varchar(20) NOT NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY ambassador (ambassador_id,kind)'
		);

		self::delta(
			'amb_colleges',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(200) NOT NULL,
city varchar(100) NOT NULL DEFAULT \'\',
status varchar(20) NOT NULL,
merged_into bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status (status),
KEY name (name(50))'
		);

		self::delta(
			'amb_applications',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
season_id bigint(20) unsigned NOT NULL,
full_name varchar(200) NOT NULL,
email varchar(200) NOT NULL,
whatsapp varchar(20) NOT NULL,
college_id bigint(20) unsigned NOT NULL DEFAULT 0,
college_other varchar(200) NOT NULL DEFAULT \'\',
city varchar(100) NOT NULL,
course varchar(100) NOT NULL,
year_of_study varchar(10) NOT NULL,
graduation_year smallint(4) unsigned NOT NULL,
linkedin_url varchar(255) NOT NULL,
instagram varchar(60) NOT NULL DEFAULT \'\',
has_interned tinyint(1) NOT NULL DEFAULT 0,
reach varchar(10) NOT NULL,
why text NOT NULL,
how text NOT NULL,
status varchar(20) NOT NULL,
admin_note text NULL,
reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
reviewed_at datetime NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_season (user_id,season_id),
KEY season_status (season_id,status)'
		);

		self::delta(
			'amb_tier_events',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ambassador_id bigint(20) unsigned NOT NULL,
tier varchar(20) NOT NULL,
reached_at datetime NOT NULL,
certificate_id varchar(40) NOT NULL DEFAULT \'\',
PRIMARY KEY  (id),
UNIQUE KEY ambassador_tier (ambassador_id,tier)'
		);

		self::delta(
			'amb_certificates',
			'id varchar(40) NOT NULL,
ambassador_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
season_id bigint(20) unsigned NOT NULL,
tier varchar(20) NOT NULL,
issued_at datetime NOT NULL,
revoked tinyint(1) NOT NULL DEFAULT 0,
revoked_reason varchar(255) NOT NULL DEFAULT \'\',
revoked_at datetime NULL,
replaced_by varchar(40) NOT NULL DEFAULT \'\',
PRIMARY KEY  (id),
KEY ambassador (ambassador_id)'
		);

		self::delta(
			'amb_rewards',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ambassador_id bigint(20) unsigned NOT NULL DEFAULT 0,
season_id bigint(20) unsigned NOT NULL,
reward_type varchar(40) NOT NULL,
status varchar(20) NOT NULL,
subject varchar(255) NOT NULL DEFAULT \'\',
note text NULL,
created_at datetime NOT NULL,
fulfilled_at datetime NULL,
PRIMARY KEY  (id),
KEY season_status (season_id,status),
KEY ambassador (ambassador_id,reward_type)'
		);

		self::delta(
			'amb_notify',
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
email varchar(200) NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY email (email)'
		);
	}

	/**
	 * Run one CREATE TABLE through dbDelta.
	 *
	 * @param string $name    Short table name.
	 * @param string $columns Column and key lines; dbDelta needs one per line and two spaces after PRIMARY KEY.
	 */
	public static function delta( string $name, string $columns ): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::name( $name );
		$collate = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$table} (\n{$columns}\n) {$collate};" );
	}
}
