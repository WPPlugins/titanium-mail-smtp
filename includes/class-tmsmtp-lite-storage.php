<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TMSMTP_Lite_Storage {
	const SCHEMA_OPTION = 'tmsmtp_lite_storage_schema';
	const SCHEMA = 3;
	const PAGE_SIZE = 25;

	public static function ready() {
		if ( self::SCHEMA === (int) get_option( self::SCHEMA_OPTION, 0 ) ) {
			return true;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$logs = $wpdb->prefix . 'tmsmtp_lite_log';
		$days = $wpdb->prefix . 'tmsmtp_lite_daily';
		$collation = $wpdb->get_charset_collate();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check which recipient column was used by the installed build.
		$has_log = $logs === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $logs ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Never narrow a column used by the previous build during upgrade.
		$legacy_type = $has_log ? $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $logs, 'recipients' ), 1 ) : null;
		$legacy_definition = 'longtext' === $legacy_type ? 'longtext' : 'varchar(191)';

		dbDelta(
			"CREATE TABLE $logs (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				created_at bigint unsigned NOT NULL,
				outcome varchar(12) NOT NULL,
				provider varchar(24) NOT NULL,
				source varchar(191) NOT NULL,
				subject varchar(191) NOT NULL,
				recipients $legacy_definition NOT NULL,
				recipient_addresses longtext,
				error_code varchar(80) NOT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at)
			) $collation;"
		);
		dbDelta(
			"CREATE TABLE $days (
				report_day date NOT NULL,
				accepted bigint unsigned NOT NULL DEFAULT 0,
				failed bigint unsigned NOT NULL DEFAULT 0,
				report_state varchar(12) NOT NULL DEFAULT '',
				PRIMARY KEY  (report_day)
			) $collation;"
		);

		foreach ( array( $logs, $days ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return false;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify that existing installs can store untruncated addresses before marking the schema ready.
		$type = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $logs, 'recipient_addresses' ), 1 );
		if ( 'longtext' !== $type ) {
			return false;
		}

		if ( 'longtext' === $legacy_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve older long recipient lists before a rollback can narrow the legacy column.
			$migrated = $wpdb->query( $wpdb->prepare(
				'UPDATE %i SET recipient_addresses = recipients WHERE recipient_addresses IS NULL AND CHAR_LENGTH(recipients) > %d',
				$logs, 191
			) );
			if ( false === $migrated ) {
				return false;
			}
		}

		update_option( self::SCHEMA_OPTION, self::SCHEMA, false );
		return true;
	}

	public static function write( $entry ) {
		global $wpdb;
		$recipients = $entry['recipients'];
		$full_list  = strlen( $recipients ) > 191 ? $recipients : '';
		if ( '' !== $full_list ) {
			$first = explode( ', ', $recipients, 2 )[0];
			$recipients = strlen( $first ) <= 191 ? $first : '';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Per-message diagnostic event.
		return false !== $wpdb->query( $wpdb->prepare(
			"INSERT INTO %i (created_at, outcome, provider, source, subject, recipients, error_code, recipient_addresses) VALUES (%d, %s, %s, %s, %s, %s, %s, NULLIF(%s, ''))",
			$wpdb->prefix . 'tmsmtp_lite_log',
			$entry['created_at'],
			$entry['outcome'],
			$entry['provider'],
			$entry['source'],
			$entry['subject'],
			$recipients,
			$entry['error_code'],
			$full_list
		) );
	}

	public static function record_count( $day, $outcome ) {
		global $wpdb;
		$accepted = 'accepted' === $outcome ? 1 : 0;
		$failed   = 'failed' === $outcome ? 1 : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic daily counters.
		$wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (report_day, accepted, failed) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE accepted = accepted + %d, failed = failed + %d',
			$wpdb->prefix . 'tmsmtp_lite_daily', $day, $accepted, $failed, $accepted, $failed
		) );
	}

	public static function claim_report( $day ) {
		global $wpdb;
		$table = $wpdb->prefix . 'tmsmtp_lite_daily';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Concurrent cron requests share one report claim.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (report_day) VALUES (%s)', $table, $day ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only one request can claim this report.
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET report_state = 'attempted' WHERE report_day = %s AND report_state = ''", $table, $day ) );
	}

	public static function finish_report( $day, $sent ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Save outcome without recording email contents.
		$wpdb->update( $wpdb->prefix . 'tmsmtp_lite_daily', array( 'report_state' => $sent ? 'sent' : 'failed' ), array( 'report_day' => $day ) );
	}

	public static function report_totals( $start, $end ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the small daily aggregate table.
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT SUM(accepted) AS accepted, SUM(failed) AS failed FROM %i WHERE report_day >= %s AND report_day < %s',
			$wpdb->prefix . 'tmsmtp_lite_daily', $start, $end
		), ARRAY_A );
	}

	public static function latest_report() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the latest summary attempt.
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT report_day, report_state FROM %i WHERE report_state <> '' ORDER BY report_day DESC LIMIT 1",
			$wpdb->prefix . 'tmsmtp_lite_daily'
		), ARRAY_A );
	}

	public static function status_counts() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count only the retained log entries for the filter cards.
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT outcome, COUNT(*) AS total FROM %i WHERE created_at >= %d GROUP BY outcome',
			$wpdb->prefix . 'tmsmtp_lite_log', time() - WEEK_IN_SECONDS
		), OBJECT_K );
		$counts = array( 'all' => 0, 'accepted' => 0, 'failed' => 0, 'offline' => 0 );
		foreach ( (array) $rows as $outcome => $row ) {
			$counts['all'] += (int) $row->total;
			if ( 'all' !== $outcome && isset( $counts[ $outcome ] ) ) {
				$counts[ $outcome ] = (int) $row->total;
			}
		}
		return $counts;
	}

	public static function entries( $page, $outcome = 'all' ) {
		global $wpdb;
		$offset = ( max( 1, $page ) - 1 ) * self::PAGE_SIZE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Limit visible rows by age even when WP-Cron is delayed.
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE created_at >= %d AND ( %s = %s OR outcome = %s ) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
			$wpdb->prefix . 'tmsmtp_lite_log', time() - WEEK_IN_SECONDS, $outcome, 'all', $outcome, self::PAGE_SIZE + 1, $offset
		), ARRAY_A ) ?: array();
		foreach ( $rows as &$row ) {
			$row['recipients'] = $row['recipient_addresses'] ?? $row['recipients'];
			unset( $row['id'], $row['recipient_addresses'] );
		}
		unset( $row );
		return $rows;
	}

	public static function prune() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove expired metadata and bounded aggregates.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %d', $wpdb->prefix . 'tmsmtp_lite_log', time() - WEEK_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE report_day < %s', $wpdb->prefix . 'tmsmtp_lite_daily', wp_date( 'Y-m-d', time() - 21 * DAY_IN_SECONDS ) ) );
	}

	public static function clear() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit admin action.
		return false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'tmsmtp_lite_log' ) );
	}

	public static function uninstall() {
		global $wpdb;
		foreach ( array( 'tmsmtp_lite_log', 'tmsmtp_lite_daily' ) as $suffix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Remove plugin-owned tables on explicit uninstall cleanup.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $suffix ) );
		}
		delete_option( self::SCHEMA_OPTION );
	}
}
