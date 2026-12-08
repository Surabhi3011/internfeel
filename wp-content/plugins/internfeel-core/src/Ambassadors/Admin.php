<?php
/**
 * The Ambassadors menu in wp-admin (spec "Admin workflow"): one menu with tabs. Forms post to admin-post.php
 * and every write checks the nonce and the moderate capability.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Auth\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * The menu, its tabs and the form handler. Each tab's screen is a static render method; handlers
 * are keyed by the form's "do" field.
 */
final class Admin {

	public const SLUG   = 'internfeel-ambassadors';
	public const ACTION = 'if_amb_admin';

	/**
	 * Add the menu.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'Campus Ambassadors', 'internfeel' ),
			__( 'Ambassadors', 'internfeel' ),
			Roles::MODERATE,
			self::SLUG,
			array( self::class, 'render' ),
			'dashicons-groups',
			4
		);
	}

	/**
	 * Tabs and their screens, in menu order. Later phases add theirs through if_amb_admin_tabs.
	 *
	 * @return array<string, array{0: string, 1: callable(): void}>
	 */
	public static function tabs(): array {
		$tabs = array(
			'overview'     => array( __( 'Overview', 'internfeel' ), array( OverviewScreen::class, 'render' ) ),
			'seasons'      => array( __( 'Seasons', 'internfeel' ), array( SeasonsScreen::class, 'render' ) ),
			'applications' => array( __( 'Applications', 'internfeel' ), array( ApplicationsScreen::class, 'render' ) ),
			'ambassadors'  => array( __( 'Ambassadors', 'internfeel' ), array( AmbassadorsScreen::class, 'render' ) ),
			'rewards'      => array( __( 'Rewards', 'internfeel' ), array( RewardsScreen::class, 'render' ) ),
			'colleges'     => array( __( 'Colleges', 'internfeel' ), array( CollegesScreen::class, 'render' ) ),
		);

		/**
		 * Admin tabs: key => [label, render callback].
		 *
		 * @param array<string, array{0: string, 1: callable(): void}> $tabs Tabs.
		 */
		return (array) apply_filters( 'if_amb_admin_tabs', $tabs );
	}

	/**
	 * A tab's address, with optional extra query arguments.
	 *
	 * @param string               $tab  Tab key.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( string $tab = 'seasons', array $args = array() ): string {
		return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * The screen: tab links, the last action's notice, then the tab.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::MODERATE ) ) {
			return;
		}

		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a tab.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$tab = array_key_exists( $tab, $tabs ) ? $tab : (string) array_key_first( $tabs );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a random key for this request's notice.
		$key    = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$notice = '' === $key ? false : get_transient( 'if_amb_notice_' . get_current_user_id() . '_' . $key );
		if ( '' !== $key ) {
			delete_transient( 'if_amb_notice_' . get_current_user_id() . '_' . $key );
		}
		?>
		<div class="wrap if-amb-admin">
			<h1><?php esc_html_e( 'Campus Ambassadors', 'internfeel' ); ?></h1>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $item ) : ?>
					<a class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( $key ) ); ?>"><?php echo esc_html( $item[0] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice <?php echo ! empty( $notice['ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( (string) ( $notice['message'] ?? '' ) ); ?></p></div>
			<?php endif; ?>
			<style>
				.if-amb-admin .if-amb-inline { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
				.if-amb-admin .if-amb-flag { color: #b32d2e; font-weight: 600; }
				.if-amb-admin .if-amb-cards { display: flex; flex-wrap: wrap; gap: 12px; margin: 16px 0; }
				.if-amb-admin .if-amb-card { background: #fff; border: 1px solid #c3c4c7; padding: 12px 16px; min-width: 140px; }
				.if-amb-admin .if-amb-card strong { display: block; font-size: 22px; }
			</style>
			<?php call_user_func( $tabs[ $tab ][1] ); ?>
		</div>
		<?php
	}

	/**
	 * The hidden fields every form needs.
	 *
	 * @param string $what Handler key.
	 * @param string $tab  Tab to come back to.
	 */
	public static function form_fields( string $what, string $tab ): void {
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<input type="hidden" name="do" value="<?php echo esc_attr( $what ); ?>">
		<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
		<?php
		wp_nonce_field( self::ACTION . '_' . $what );
	}

	/**
	 * Handlers for each form, keyed by "do". Later phases add theirs through if_amb_admin_handlers.
	 *
	 * @return array<string, callable(array<string, mixed>, int): (string|\WP_Error)>
	 */
	public static function handlers(): array {
		$handlers = array(
			'save_season'        => array( SeasonsScreen::class, 'save' ),
			'season_status'      => array( SeasonsScreen::class, 'status' ),
			'add_ambassador'     => array( AmbassadorsScreen::class, 'add' ),
			'remove_ambassador'  => array( AmbassadorsScreen::class, 'remove' ),
			'decide_application' => array( ApplicationsScreen::class, 'decide' ),
			'bulk_applications'  => array( ApplicationsScreen::class, 'bulk' ),
			'college'            => array( CollegesScreen::class, 'handle' ),
			'revoke_certificate' => array( AmbassadorsScreen::class, 'revoke' ),
			'ambassador_note'    => array( AmbassadorsScreen::class, 'note' ),
			'decide_reward'      => array( RewardsScreen::class, 'decide' ),
			'award'              => array( RewardsScreen::class, 'award' ),
		);

		/**
		 * Admin form handlers: key => callback( $post, $actor ) returning a message or an error.
		 *
		 * @param array<string, callable> $handlers Handlers.
		 */
		return (array) apply_filters( 'if_amb_admin_handlers', $handlers );
	}

	/**
	 * Run one form, then go back to its tab with the result.
	 */
	public static function handle(): void {
		if ( ! current_user_can( Roles::MODERATE ) ) {
			wp_die( esc_html__( 'Only admins can do this.', 'internfeel' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked next, per handler.
		$what = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		check_admin_referer( self::ACTION . '_' . $what );

		$handlers = self::handlers();
		$post     = (array) wp_unslash( $_POST );
		$result   = isset( $handlers[ $what ] )
			? call_user_func( $handlers[ $what ], $post, get_current_user_id() )
			: new \WP_Error( 'if_unknown', __( 'Unknown action.', 'internfeel' ) );

		// Each result gets its own key in the redirect, so two tabs (or two admins sharing an account)
		// never see each other's notices.
		$key = strtolower( wp_generate_password( 12, false ) );
		set_transient(
			'if_amb_notice_' . get_current_user_id() . '_' . $key,
			array(
				'ok'      => ! is_wp_error( $result ),
				'message' => is_wp_error( $result ) ? $result->get_error_message() : (string) $result,
			),
			MINUTE_IN_SECONDS
		);

		$tab  = isset( $post['tab'] ) && is_string( $post['tab'] ) ? sanitize_key( $post['tab'] ) : 'seasons';
		$args = array( 'notice' => $key );
		foreach ( array( 'season', 'application', 'status' ) as $keep ) {
			if ( isset( $post[ 'back_' . $keep ] ) && is_scalar( $post[ 'back_' . $keep ] ) ) {
				$args[ $keep ] = sanitize_key( (string) $post[ 'back_' . $keep ] );
			}
		}
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	/**
	 * The season chosen on a screen (?season=), else the current one, else the newest.
	 *
	 * @return array<string, mixed>|null
	 * @phpstan-return array{id: int, name: string, slug: string, applications_open_at: string, applications_close_at: string, starts_at: string, ends_at: string, review_ends_at: string, status: string, thresholds: array<string, int>, caps: array<string, int>, whatsapp_link: string, created_at: string}|null
	 */
	public static function chosen_season(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing what to view.
		$id = isset( $_GET['season'] ) ? absint( $_GET['season'] ) : 0;
		if ( $id > 0 ) {
			$season = Seasons::get( $id );
			if ( null !== $season ) {
				return $season;
			}
		}
		$current = Seasons::current();
		if ( null !== $current ) {
			return $current;
		}
		$all = Seasons::all();

		return $all[0] ?? null;
	}

	/**
	 * A season picker that reloads the tab.
	 *
	 * @param string $tab      Tab key.
	 * @param int    $selected Selected season.
	 */
	public static function season_picker( string $tab, int $selected ): void {
		$seasons = Seasons::all();
		if ( count( $seasons ) < 2 ) {
			return;
		}
		?>
		<form method="get" class="if-amb-inline">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<label for="if-amb-season"><?php esc_html_e( 'Season', 'internfeel' ); ?></label>
			<select id="if-amb-season" name="season">
				<?php foreach ( $seasons as $season ) : ?>
					<option value="<?php echo esc_attr( (string) $season['id'] ); ?>" <?php selected( $season['id'], $selected ); ?>><?php echo esc_html( $season['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button" type="submit"><?php esc_html_e( 'Show', 'internfeel' ); ?></button>
		</form>
		<?php
	}
}
