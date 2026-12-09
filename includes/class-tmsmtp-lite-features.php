<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TMSMTP_Lite_Features {
	const CRON_HOOK = 'tmsmtp_lite_hourly';
	const DISCORD_THROTTLE = 'tmsmtp_lite_discord_throttle';
	private static $sending_summary = false;

	public static function register() {
		add_filter( 'pre_wp_mail', array( __CLASS__, 'maybe_capture_offline' ), PHP_INT_MIN + 1, 2 );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'mail_succeeded' ), 5 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'ensure_cron' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
	}

	public static function settings() {
		$settings = get_option( TMSMTP_Plugin::OPTION, array() );
		return is_array( $settings ) ? $settings : array();
	}

	private static function uses_pro_runtime() {
		return (bool) apply_filters( 'tmsmtp_lite_defer_to_pro', false );
	}

	public static function offline() {
		return ! empty( self::settings()['offline_mode'] );
	}

	public static function sending_summary() {
		return self::$sending_summary;
	}

	public static function maybe_capture_offline( $result, $args ) {
		if ( null !== $result || ! self::offline() || self::uses_pro_runtime() ) {
			return $result;
		}
		self::record( 'offline', $args );
		return true;
	}

	public static function mail_succeeded( $args ) {
		if ( self::observe_delivery() ) {
			self::record( 'accepted', $args );
		}
	}

	public static function mail_failed( $error ) {
		if ( ! is_wp_error( $error ) || ! self::observe_delivery() ) {
			return;
		}
		$args = $error->get_error_data();
		$args = is_array( $args['mail_args'] ?? null ) ? $args['mail_args'] : $args;
		if ( ! is_array( $args ) || ! array_key_exists( 'to', $args ) ) {
			// A failure reported without WordPress mail arguments cannot describe a message reliably.
			return;
		}
		$code = substr( sanitize_key( $error->get_error_code() ), 0, 80 );
		self::record( 'failed', $args, $code );

		$settings = self::settings();
		if ( ! empty( $settings['lite_discord_enabled'] ) && ! empty( $settings['alert_discord_webhook'] )
			&& ! TMSMTP_Plugin::is_intentional_recipient_suppression( $error ) && ! get_transient( self::DISCORD_THROTTLE ) ) {
			set_transient( self::DISCORD_THROTTLE, 1, MINUTE_IN_SECONDS );
			self::send_discord( $settings['alert_discord_webhook'], $code );
		}
	}

	private static function observe_delivery() {
		if ( self::$sending_summary || TMSMTP_Plugin::instance()->is_internal_mail() || self::offline() ) {
			return false;
		}
		$settings = self::settings();
		return ( ! empty( $settings['lite_log_enabled'] ) || ! empty( $settings['lite_summary_enabled'] ) || ! empty( $settings['lite_discord_enabled'] ) )
			&& ! self::uses_pro_runtime();
	}

	private static function record( $outcome, $args, $error_code = '' ) {
		$settings = self::settings();
		$logging  = 'offline' === $outcome || ! empty( $settings['lite_log_enabled'] );
		$counting = 'offline' !== $outcome && ! empty( $settings['lite_summary_enabled'] );
		if ( ( ! $logging && ! $counting ) || ! TMSMTP_Lite_Storage::ready() ) {
			return;
		}
		if ( $logging ) {
			TMSMTP_Lite_Storage::write( array(
				'created_at' => time(),
				'outcome'    => $outcome,
				'provider'   => TMSMTP_Plugin::instance()->mailer_for_log( 'offline' === $outcome ),
				'source'     => self::limit( sanitize_text_field( TMSMTP_Free_Routing::detect_mail_initiator() ) ),
				'subject'    => self::limit( sanitize_text_field( is_scalar( $args['subject'] ?? null ) ? (string) $args['subject'] : '' ) ),
				'recipients' => implode( ', ', TMSMTP_API_Mailers::recipient_emails( $args['to'] ?? array() ) ),
				'error_code' => $error_code,
			) );
		}
		if ( $counting ) {
			TMSMTP_Lite_Storage::record_count( wp_date( 'Y-m-d' ), $outcome );
		}
	}

	private static function limit( $value ) {
		return preg_match( '/^.{0,191}/us', $value, $match ) ? $match[0] : '';
	}

	public static function discord_url( $value ) {
		$url = trim( is_scalar( $value ) ? (string) $value : '' );
		// Discord supplies an HTTPS URL containing only the webhook ID and token.
		return strlen( $url ) <= 512 && preg_match( '~\Ahttps://(?:discord\.com|discordapp\.com)/api(?:/v[0-9]+)?/webhooks/[0-9]+/[A-Za-z0-9_-]+/?(?:\?thread_id=[0-9]+)?\z~i', $url )
			? esc_url_raw( $url, array( 'https' ) ) : '';
	}

	private static function send_discord( $value, $error_code ) {
		$url = self::discord_url( $value );
		if ( '' === $url ) {
			return;
		}
		$content = sprintf(
			/* translators: 1: website hostname, 2: WordPress mail error code. */
			__( 'Titanium Mail SMTP: email sending failed on %1$s (%2$s).', 'titanium-mail-smtp' ),
			wp_parse_url( home_url(), PHP_URL_HOST ),
			$error_code ?: 'wp_mail_failed'
		);
		wp_safe_remote_post( $url, array(
			'timeout'             => 3,
			'redirection'         => 0,
			'limit_response_size' => 1024,
			'headers'             => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'                => wp_json_encode( array( 'content' => $content, 'allowed_mentions' => array( 'parse' => array() ) ) ),
		) );
	}

	public static function ensure_cron() {
		$settings = self::settings();
		if ( empty( $settings['lite_log_enabled'] ) && empty( $settings['lite_summary_enabled'] ) && empty( $settings['offline_mode'] )
			&& ! get_option( TMSMTP_Lite_Storage::SCHEMA_OPTION ) ) {
			return true;
		}
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return true;
		}
		$scheduled = wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
		return (bool) $scheduled || (bool) wp_next_scheduled( self::CRON_HOOK );
	}

	public static function run_cron() {
		$settings = self::settings();
		if ( ! get_option( TMSMTP_Lite_Storage::SCHEMA_OPTION ) && empty( $settings['lite_summary_enabled'] ) ) {
			return;
		}
		if ( ! TMSMTP_Lite_Storage::ready() ) {
			return;
		}
		TMSMTP_Lite_Storage::prune();
		if ( empty( $settings['lite_summary_enabled'] ) || ! empty( $settings['offline_mode'] ) || self::uses_pro_runtime() ) {
			return;
		}
		self::send_weekly_summary( $settings, current_datetime() );
	}

	private static function send_weekly_summary( $settings, DateTimeImmutable $now ) {
		$recipient = $settings['lite_summary_recipient'] ?? '';
		if ( ! is_string( $recipient ) || ! is_email( $recipient ) ) {
			return;
		}
		$end = $now->modify( 'monday this week' )->setTime( 0, 0 );
		if ( $now < $end->setTime( 9, 0 ) ) {
			return;
		}

		$start       = $end->modify( '-7 days' );
		$period      = $end->format( 'Y-m-d' );
		$totals      = TMSMTP_Lite_Storage::report_totals( $start->format( 'Y-m-d' ), $period );
		$accepted    = (int) ( $totals['accepted'] ?? 0 );
		$failed      = (int) ( $totals['failed'] ?? 0 );
		if ( ( 0 === $accepted && 0 === $failed ) || ! TMSMTP_Lite_Storage::claim_report( $period ) ) {
			return;
		}

		$subject = sprintf(
			/* translators: %s: website name. */
			__( '[%s] Weekly email summary', 'titanium-mail-smtp' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$message = sprintf(
			/* translators: 1 and 2: opening and closing dates, 3: emails accepted for sending, 4: failed send attempts. */
			__( "WordPress email activity from %1\$s to %2\$s\n\nAccepted for sending: %3\$d\nFailed: %4\$d", 'titanium-mail-smtp' ),
			wp_date( 'Y-m-d', $start->getTimestamp() ),
			wp_date( 'Y-m-d', $end->modify( '-1 day' )->getTimestamp() ),
			$accepted,
			$failed
		);

		self::$sending_summary = true;
		try {
			$sent = wp_mail( $recipient, $subject, $message );
		} finally {
			self::$sending_summary = false;
			TMSMTP_Lite_Storage::finish_report( $period, ! empty( $sent ) );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function uninstall() {
		self::deactivate();
		delete_transient( self::DISCORD_THROTTLE );
		TMSMTP_Lite_Storage::uninstall();
	}
}
