<?php
/**
 * Fires during plugin activation.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

use EKLIB\StellarWP\Schema\Register;
use EKLIB\StellarWP\Schema\Activation;
use EKLIB\StellarWP\Schema\Config;
use EKLIB\StellarWP\DB\DB;
use EventKoi\Core\Container;
use EventKoi\Core\Tables\Charges;
use EventKoi\Core\Tables\Customers;
use EventKoi\Core\Tables\Order_Notes;
use EventKoi\Core\Tables\Orders;
use EventKoi\Core\Tables\Recurrence_Overrides;
use EventKoi\Core\Tables\Rsvps;
use EventKoi\Core\Tables\Ticket_Orders;
use EventKoi\Core\Tables\Tickets;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activator.
 */
class Activator {

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		// No instance ID yet means EventKoi was never activated on this site.
		$first_activation = ! get_option( 'eventkoi_site_instance_id' );

		// Generate and store a persistent site instance ID.
		if ( ! get_option( 'eventkoi_site_instance_id' ) ) {
			update_option( 'eventkoi_site_instance_id', wp_generate_uuid4() );
		}

		// Generate and store a developer-friendly API key.
		if ( ! get_option( 'eventkoi_api_key' ) ) {
			update_option( 'eventkoi_api_key', 'eventkoi_' . strtolower( preg_replace( '/[^a-z0-9]/i', '', wp_generate_password( 20, false, false ) ) ) );
		}

		// Offer the plugin tour to new users only: the first activation on a
		// site. Updates never run this, and re-activations skip it.
		if ( $first_activation && ! get_option( \EventKoi\API\Onboarding::COMPLETED_OPTION ) ) {
			update_option( \EventKoi\API\Onboarding::PROMPT_OPTION, 'yes' );
			update_option( \EventKoi\API\Onboarding::STARTED_OPTION, time(), false );

			if ( get_current_user_id() ) {
				delete_user_meta( get_current_user_id(), \EventKoi\API\Onboarding::STEP_META );
				delete_user_meta( get_current_user_id(), \EventKoi\API\Onboarding::UPDATED_META );
			}
		}

		// Create/update database tables.
		self::create_tables();

		// Queue a one-time rewrite rules flush after activation.
		update_option( 'eventkoi_flush_needed', 'yes' );

		Hooks::maybe_schedule_empty_auto_draft_cleanup();
	}

	/**
	 * Create/update database tables.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		try {
			$config_container = new Container();
			Config::set_container( $config_container );
			Config::set_db( DB::class );

			Register::tables(
				array(
					Orders::class,
					Charges::class,
					Customers::class,
					Order_Notes::class,
					Recurrence_Overrides::class,
					Rsvps::class,
					Tickets::class,
					Ticket_Orders::class,
				)
			);

			Activation::activate();
		} catch ( \Throwable $exception ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'EventKoi Lite schema activation failed: ' . $exception->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		// Fallback: Create tables manually if they don't exist.
		$charset_collate = $wpdb->get_charset_collate();

		$tickets_table       = $wpdb->prefix . 'eventkoi_tickets';
		$ticket_orders_table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$orders_table        = $wpdb->prefix . 'eventkoi_orders';
		$charges_table       = $wpdb->prefix . 'eventkoi_charges';
		$customers_table     = $wpdb->prefix . 'eventkoi_customers';
		$order_notes_table   = $wpdb->prefix . 'eventkoi_order_notes';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$tickets_exists       = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tickets_table ) );
		$ticket_orders_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ticket_orders_table ) );
		$orders_exists        = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_table ) );
		$charges_exists       = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $charges_table ) );
		$customers_exists     = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $customers_table ) );
		$order_notes_exists   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $order_notes_table ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		if ( ! $orders_exists ) {
			dbDelta( "CREATE TABLE {$orders_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				checkout_id varchar(100) NOT NULL,
				payment_id varchar(100) DEFAULT NULL,
				charge_id varchar(100) DEFAULT NULL,
				customer_id varchar(100) DEFAULT NULL,
				ticket_id bigint(20) unsigned NOT NULL,
				quantity int(10) unsigned NOT NULL DEFAULT '1',
				subtotal decimal(10,2) NOT NULL DEFAULT '0.00',
				total decimal(10,2) NOT NULL DEFAULT '0.00',
				item_price decimal(8,2) NOT NULL DEFAULT '0.00',
				currency varchar(10) NOT NULL DEFAULT 'usd',
				payment_status varchar(50) NOT NULL DEFAULT '',
				status varchar(50) NOT NULL DEFAULT '',
				created int(10) unsigned NOT NULL,
				expires int(10) unsigned NOT NULL,
				last_updated int(10) unsigned NOT NULL,
				live tinyint(1) unsigned NOT NULL DEFAULT '0',
				billing_type varchar(50) DEFAULT NULL,
				billing_name varchar(150) DEFAULT NULL,
				billing_email varchar(150) DEFAULT NULL,
				billing_phone varchar(50) DEFAULT NULL,
				billing_address text DEFAULT NULL,
				billing_data longtext DEFAULT NULL,
				ip_address varchar(45) DEFAULT NULL,
				gateway varchar(20) NOT NULL DEFAULT 'stripe',
				PRIMARY KEY (id),
				UNIQUE KEY checkout_id_uniq (checkout_id),
				KEY payment_id_idx (payment_id),
				KEY charge_id_idx (charge_id),
				KEY customer_id_idx (customer_id),
				KEY ticket_id_idx (ticket_id),
				KEY status_idx (status),
				KEY created_idx (created),
				KEY last_updated_idx (last_updated)
			) {$charset_collate};" );
		}

		if ( ! $charges_exists ) {
			dbDelta( "CREATE TABLE {$charges_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL DEFAULT '0',
				checkout_id varchar(100) NOT NULL,
				payment_id varchar(100) NOT NULL,
				charge_id varchar(100) NOT NULL,
				amount decimal(10,2) unsigned NOT NULL DEFAULT '0.00',
				amount_captured decimal(10,2) unsigned NOT NULL DEFAULT '0.00',
				amount_refunded decimal(10,2) unsigned NOT NULL DEFAULT '0.00',
				fees decimal(10,2) unsigned NOT NULL DEFAULT '0.00',
				net decimal(10,2) unsigned NOT NULL DEFAULT '0.00',
				currency char(3) NOT NULL DEFAULT 'USD',
				quantity smallint(5) unsigned NOT NULL DEFAULT '1',
				status varchar(20) NOT NULL DEFAULT 'succeeded',
				created int(10) unsigned NOT NULL,
				live tinyint(1) unsigned NOT NULL DEFAULT '0',
				gateway varchar(20) NOT NULL DEFAULT 'stripe',
				PRIMARY KEY (id),
				UNIQUE KEY charge_id_idx (charge_id),
				KEY order_id_idx (order_id),
				KEY payment_id_idx (payment_id),
				KEY checkout_id_idx (checkout_id),
				KEY status_idx (status)
			) {$charset_collate};" );
		}

		if ( ! $customers_exists ) {
			dbDelta( "CREATE TABLE {$customers_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				customer_id varchar(100) NOT NULL,
				name varchar(150) DEFAULT NULL,
				email varchar(150) NOT NULL,
				city varchar(75) DEFAULT NULL,
				country char(2) DEFAULT NULL,
				line1 varchar(150) DEFAULT NULL,
				line2 varchar(150) DEFAULT NULL,
				postal_code varchar(20) DEFAULT NULL,
				state varchar(75) DEFAULT NULL,
				phone varchar(30) DEFAULT NULL,
				created int(10) unsigned NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY customer_id_idx (customer_id),
				KEY user_id_idx (user_id),
				KEY email_idx (email)
			) {$charset_collate};" );
		}

		if ( ! $order_notes_exists ) {
			dbDelta( "CREATE TABLE {$order_notes_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL,
				note_key varchar(100) NOT NULL,
				note_value text DEFAULT NULL,
				type enum('system','admin','user') NOT NULL DEFAULT 'system',
				created int(10) unsigned NOT NULL,
				PRIMARY KEY (id),
				KEY order_id_idx (order_id),
				KEY type_idx (type),
				KEY created_idx (created)
			) {$charset_collate};" );
		}

		if ( ! $tickets_exists ) {
			dbDelta( "CREATE TABLE {$tickets_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				name varchar(255) NOT NULL,
				description text,
				price decimal(10,2) NOT NULL DEFAULT '0.00',
				currency varchar(3) NOT NULL DEFAULT 'USD',
				quantity_available int(11) unsigned DEFAULT NULL,
				max_per_order int(11) unsigned DEFAULT NULL,
				quantity_sold int(11) unsigned NOT NULL DEFAULT '0',
				sale_start datetime DEFAULT NULL,
				sale_end datetime DEFAULT NULL,
				terms_conditions text,
				status varchar(20) NOT NULL DEFAULT 'active',
				sort_order int(11) NOT NULL DEFAULT '0',
				created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
				updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				KEY event_id (event_id),
				KEY status (status),
				KEY sort_order (sort_order)
			) {$charset_collate};" );
		}

		if ( ! $ticket_orders_exists ) {
			dbDelta( "CREATE TABLE {$ticket_orders_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				ticket_id bigint(20) unsigned NOT NULL,
				order_id varchar(255) NOT NULL,
				customer_name varchar(255) NOT NULL,
				customer_email varchar(255) NOT NULL,
				attendee_name varchar(255) DEFAULT NULL,
				attendee_email varchar(255) DEFAULT NULL,
				attendee_meta longtext DEFAULT NULL,
				quantity int(11) unsigned NOT NULL DEFAULT '1',
				unit_price decimal(10,2) NOT NULL,
				total_amount decimal(10,2) NOT NULL,
				currency varchar(3) NOT NULL DEFAULT 'USD',
				payment_status varchar(20) NOT NULL DEFAULT 'pending',
				payment_intent_id varchar(255) DEFAULT NULL,
				charge_id varchar(255) DEFAULT NULL,
				refund_amount decimal(10,2) NOT NULL DEFAULT '0.00',
				checked_in tinyint(1) NOT NULL DEFAULT '0',
				checked_in_at datetime DEFAULT NULL,
				checkin_token varchar(255) DEFAULT NULL,
				status varchar(20) NOT NULL DEFAULT 'active',
				created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
				updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				UNIQUE KEY order_id (order_id),
				KEY event_id (event_id),
				KEY ticket_id (ticket_id),
				KEY customer_email (customer_email),
				KEY payment_status (payment_status),
				KEY status (status),
				KEY checkin_token (checkin_token)
			) {$charset_collate};" );
		}

		self::ensure_archive_columns( $orders_table, $ticket_orders_table );
		self::ensure_attendee_columns( $ticket_orders_table );
		self::maybe_upgrade_rsvp_guests();
	}

	/**
	 * Bring the RSVP table up to the guest-row schema and give every existing
	 * RSVP its unnamed guest rows. Runs once, guarded by an option, so the
	 * plugins_loaded hook can call it cheaply on every request.
	 *
	 * @return void
	 */
	public static function maybe_upgrade_rsvp_guests() {
		if ( get_option( 'eventkoi_rsvp_guest_rows_ready' ) ) {
			return;
		}

		// Only one request runs the backfill; add_option is atomic, so the
		// others skip it instead of inserting a second set of guest rows. A
		// lock older than ten minutes is treated as abandoned.
		if ( ! add_option( 'eventkoi_rsvp_guest_rows_lock', time(), '', 'no' ) ) {
			$started = (int) get_option( 'eventkoi_rsvp_guest_rows_lock' );
			if ( $started && time() - $started > 600 ) {
				delete_option( 'eventkoi_rsvp_guest_rows_lock' );
			}
			return;
		}

		try {
			self::upgrade_rsvp_guest_rows();
		} finally {
			delete_option( 'eventkoi_rsvp_guest_rows_lock' );
		}
	}

	/**
	 * The guest-row schema change and backfill. Called once, under the lock.
	 *
	 * @return void
	 */
	private static function upgrade_rsvp_guest_rows() {

		global $wpdb;
		$table = $wpdb->prefix . 'eventkoi_rsvps';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.SchemaChange -- One-shot schema upgrade; table name comes from $wpdb->prefix.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( ! $exists ) {
			return;
		}

		$columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`" );
		$by_name = array();
		foreach ( (array) $columns as $column ) {
			$by_name[ (string) $column->Field ] = $column; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		if ( ! isset( $by_name['parent_id'] ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `parent_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER `event_id`" );
		}
		if ( isset( $by_name['email'] ) && 'NO' === (string) $by_name['email']->Null ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$wpdb->query( "ALTER TABLE `{$table}` MODIFY `email` VARCHAR(150) DEFAULT NULL" );
		}

		$indexes = $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 );
		$indexes = is_array( $indexes ) ? array_unique( $indexes ) : array();
		if ( ! in_array( 'event_instance_email_parent_uniq', $indexes, true ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD UNIQUE KEY `event_instance_email_parent_uniq` (`event_id`, `instance_ts`, `email`, `parent_id`)" );
		}
		if ( in_array( 'event_instance_email_uniq', $indexes, true ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` DROP INDEX `event_instance_email_uniq`" );
		}
		if ( ! in_array( 'parent_id_idx', $indexes, true ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `parent_id_idx` (`parent_id`)" );
		}

		// RSVPs made before guest rows existed only carry a guest count. Give
		// each of them unnamed guest rows so check-in, exports and the dialog
		// treat old and new parties the same way, keeping the headcount that
		// was already checked in.
		$parents = $wpdb->get_results(
			"SELECT r.id, r.event_id, r.instance_ts, r.status, r.guests, r.checked_in, r.checked_in_count, r.checkin_status
			 FROM `{$table}` r
			 LEFT JOIN `{$table}` g ON g.parent_id = r.id
			 WHERE r.parent_id = 0 AND r.guests > 0 AND g.id IS NULL"
		);
		$now     = gmdate( 'Y-m-d H:i:s' );
		foreach ( (array) $parents as $parent ) {
			$guests          = absint( $parent->guests );
			$going           = 'going' === (string) $parent->status;
			$already_checked = max( 0, absint( $parent->checked_in_count ) - 1 );
			for ( $i = 0; $i < $guests; $i++ ) {
				$checked = $going && 'checked_in' === (string) $parent->checkin_status && $i < $already_checked;
				$wpdb->insert(
					$table,
					array(
						'event_id'         => absint( $parent->event_id ),
						'parent_id'        => absint( $parent->id ),
						'instance_ts'      => absint( $parent->instance_ts ),
						'user_id'          => null,
						'name'             => null,
						'email'            => null,
						'status'           => (string) $parent->status,
						'guests'           => 0,
						'meta'             => null,
						'checkin_token'    => $going ? \EventKoi\Core\Rsvps::new_checkin_token() : null,
						'checked_in'       => $checked ? (string) $parent->checked_in : null,
						'checked_in_count' => null,
						'checkin_status'   => $checked ? 'checked_in' : 'none',
						'created'          => $now,
						'updated'          => $now,
					)
				);
			}
		}
		// phpcs:enable

		// Autoloaded: the flag is read on every request.
		update_option( 'eventkoi_rsvp_guest_rows_ready', 1, true );
	}

	/**
	 * Add the per-seat attendee columns on installs that pre-date attendee
	 * details. Idempotent.
	 *
	 * @param string $ticket_orders_table Fully-qualified table name.
	 */
	private static function ensure_attendee_columns( $ticket_orders_table ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.SchemaChange -- One-shot schema upgrade; table name comes from $wpdb->prefix.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ticket_orders_table ) );
		if ( ! $exists ) {
			return;
		}

		$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$ticket_orders_table}`", 0 );
		$columns = is_array( $columns ) ? $columns : array();

		$alter_clauses = array();
		if ( ! in_array( 'attendee_name', $columns, true ) ) {
			$alter_clauses[] = 'ADD COLUMN `attendee_name` VARCHAR(255) DEFAULT NULL';
		}
		if ( ! in_array( 'attendee_email', $columns, true ) ) {
			$alter_clauses[] = 'ADD COLUMN `attendee_email` VARCHAR(255) DEFAULT NULL';
		}
		if ( ! in_array( 'attendee_meta', $columns, true ) ) {
			$alter_clauses[] = 'ADD COLUMN `attendee_meta` LONGTEXT DEFAULT NULL';
		}

		if ( ! empty( $alter_clauses ) ) {
			$wpdb->query( "ALTER TABLE `{$ticket_orders_table}` " . implode( ', ', $alter_clauses ) );
		}
		// phpcs:enable
	}

	/**
	 * Defensive column/index guard for the archive fields introduced in
	 * schema bumps 1.1.0 (orders) and 1.0.3 (ticket_orders).
	 */
	private static function ensure_archive_columns( $orders_table, $ticket_orders_table ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from the WordPress prefix.
		$has_is_archived = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$orders_table}` LIKE %s", 'is_archived' ) );
		if ( ! $has_is_archived ) {
			$wpdb->query( "ALTER TABLE `{$orders_table}` ADD COLUMN `is_archived` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0, ADD INDEX `is_archived_idx` (`is_archived`)" );
		}

		$has_prev_status = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$ticket_orders_table}` LIKE %s", 'archived_prev_status' ) );
		if ( ! $has_prev_status ) {
			$wpdb->query( "ALTER TABLE `{$ticket_orders_table}` ADD COLUMN `archived_prev_status` VARCHAR(20) DEFAULT NULL" );
		}
		// phpcs:enable
	}

	/**
	 * Run lightweight DB upgrades once per plugin version bump.
	 */
	public static function maybe_upgrade() {
		$stored  = get_option( 'eventkoi_db_version' );
		$current = defined( 'EVENTKOI_LITE_VERSION' ) ? EVENTKOI_LITE_VERSION : ( defined( 'EVENTKOI_VERSION' ) ? EVENTKOI_VERSION : '0' );

		if ( $stored === $current ) {
			return;
		}

		global $wpdb;
		$orders_table        = $wpdb->prefix . 'eventkoi_orders';
		$ticket_orders_table = $wpdb->prefix . 'eventkoi_ticket_orders';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		self::ensure_archive_columns( $orders_table, $ticket_orders_table );
		self::ensure_attendee_columns( $ticket_orders_table );
		self::maybe_upgrade_rsvp_guests();
		self::heal_orphaned_rsvp_instance_ts();

		if ( ! get_option( 'eventkoi_site_instance_id' ) ) {
			update_option( 'eventkoi_site_instance_id', wp_generate_uuid4() );
		}

		update_option( 'eventkoi_db_version', $current );
	}
	/**
	 * One-time repair of the overall start and end of events on listed days.
	 * They used to be stored one save late, or not at all.
	 *
	 * Runs on init, because reading an event needs WordPress to be fully loaded.
	 * Works through the events in groups, and moves on to the next group even if
	 * this one fails, so one broken event can never stop a site from loading.
	 *
	 * @return void
	 */
	public static function repair_overall_event_dates() {
		$state = get_option( 'eventkoi_overall_dates_repaired' );
		if ( '1' === $state ) {
			return;
		}

		global $wpdb;
		$group = 200;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time read of every event, whatever other plugins hide.
		$event_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				  WHERE post_type = 'eventkoi_event'
				    AND post_status IN ( 'publish', 'draft', 'pending', 'future', 'private' )
				    AND ID > %d
				  ORDER BY ID ASC
				  LIMIT %d",
				is_array( $state ) ? absint( $state['last'] ?? 0 ) : 0,
				$group
			)
		);

		update_option( 'eventkoi_overall_dates_repaired', count( $event_ids ) < $group ? '1' : array( 'last' => (int) end( $event_ids ) ) );

		foreach ( $event_ids as $event_id ) {
			// One event with broken stored dates must not stop the others.
			try {
				Event::repair_overall_dates( (int) $event_id );
			} catch ( \Throwable $e ) {
				continue;
			}
		}
	}



	/**
	 * One-shot migration to repair RSVPs orphaned by past date edits (PROD-449).
	 *
	 * For every non-recurring event with RSVP rows whose `instance_ts` no longer
	 * matches the event's current `start_timestamp`, re-key those rows to the
	 * current timestamp so the admin attendee list surfaces them again.
	 * Skips events where the move would collide with an existing row in the
	 * (event_id, instance_ts, email) unique index.
	 */
	private static function heal_orphaned_rsvp_instance_ts() {
		if ( get_option( 'eventkoi_rsvp_instance_ts_healed' ) ) {
			return;
		}

		global $wpdb;
		$rsvps_table = $wpdb->prefix . 'eventkoi_rsvps';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rsvps_table ) );
		if ( ! $exists ) {
			update_option( 'eventkoi_rsvp_instance_ts_healed', '1' );
			return;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from the WordPress prefix.
		$event_ids = $wpdb->get_col(
			"SELECT DISTINCT r.event_id
			   FROM {$rsvps_table} r
			   JOIN {$wpdb->postmeta} pm ON pm.post_id = r.event_id AND pm.meta_key = 'start_timestamp'
			  WHERE r.instance_ts <> CAST(pm.meta_value AS UNSIGNED)"
		);

		$audit_entries = array();

		foreach ( (array) $event_ids as $event_id ) {
			$event_id = (int) $event_id;
			if ( $event_id <= 0 ) {
				continue;
			}

			$date_type = get_post_meta( $event_id, 'date_type', true );
			if ( 'recurring' === $date_type ) {
				continue;
			}

			// Each listed day keeps its own RSVPs.
			if ( 'selected' === get_post_meta( $event_id, 'standard_type', true ) ) {
				continue;
			}

			$current_ts = (int) get_post_meta( $event_id, 'start_timestamp', true );
			if ( $current_ts <= 0 ) {
				continue;
			}

			// Count stale rows and would-collide rows so admins can audit
			// migration outcome instead of guessing why attendee counts shifted.
			$stale_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$rsvps_table} WHERE event_id = %d AND instance_ts <> %d",
					$event_id,
					$current_ts
				)
			);

			$would_collide = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$rsvps_table} r1
					   WHERE r1.event_id = %d
					     AND r1.instance_ts <> %d
					     AND EXISTS (
					        SELECT 1 FROM {$rsvps_table} r2
					         WHERE r2.event_id = r1.event_id
					           AND r2.instance_ts = %d
					           AND r2.email = r1.email
					     )",
					$event_id,
					$current_ts,
					$current_ts
				)
			);

			$wpdb->query(
				$wpdb->prepare(
					"UPDATE IGNORE {$rsvps_table}
					    SET instance_ts = %d
					  WHERE event_id = %d
					    AND instance_ts <> %d",
					$current_ts,
					$event_id,
					$current_ts
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$migrated = (int) $wpdb->rows_affected;
			$dropped  = max( 0, $stale_count - $migrated );

			if ( $stale_count > 0 ) {
				$audit_entries[] = array(
					'event_id'       => $event_id,
					'target_ts'      => $current_ts,
					'stale_total'    => $stale_count,
					'would_collide'  => $would_collide,
					'migrated'       => $migrated,
					'dropped_silent' => $dropped,
				);
			}
		}
		// phpcs:enable

		if ( ! empty( $audit_entries ) ) {
			update_option(
				'eventkoi_rsvp_heal_audit',
				array(
					'completed_at' => gmdate( 'c' ),
					'entries'      => $audit_entries,
				),
				false
			);
		}

		update_option( 'eventkoi_rsvp_instance_ts_healed', '1' );
	}
	/**
	 * Recreate any custom table that has gone missing.
	 *
	 * Table creation is version gated, so a table dropped or lost in a partial
	 * migration was never rebuilt and every read of it threw. Rate limited so a
	 * page making many failing reads cannot turn one broken table into a burst
	 * of schema work (XVSZTDGT).
	 *
	 * @return bool Whether anything was rebuilt.
	 */
	public static function maybe_repair_tables() {
		if ( get_transient( 'eventkoi_table_repair_attempted' ) ) {
			return false;
		}

		set_transient( 'eventkoi_table_repair_attempted', 1, 10 * MINUTE_IN_SECONDS );

		$tables = array(
			Orders::class,
			Charges::class,
			Customers::class,
			Order_Notes::class,
			Recurrence_Overrides::class,
			Rsvps::class,
			Tickets::class,
			Ticket_Orders::class,
		);

		$repaired = false;

		foreach ( $tables as $table_class ) {
			if ( ! class_exists( $table_class ) ) {
				continue;
			}

			try {
				$table = new $table_class();

				if ( $table->exists() ) {
					continue;
				}

				$table->update();
				$repaired = true;
			} catch ( \Exception $e ) {
				// A host that forbids CREATE TABLE cannot be helped from here;
				// the caller still degrades instead of fataling.
				continue;
			}
		}

		return $repaired;
	}

}
