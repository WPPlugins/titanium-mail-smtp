<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TMSMTP_Lite_Admin {
	public static function register() {
		add_action( 'admin_post_tmsmtp_lite_dns', array( __CLASS__, 'process_dns' ) );
		add_action( 'admin_post_tmsmtp_lite_clear', array( __CLASS__, 'clear_log' ) );
	}

	private static function tools_url( $tab, $args = array() ) {
		return add_query_arg( array( 'page' => 'titanium-mail-smtp-tools', 'tab' => $tab ) + $args, admin_url( 'admin.php' ) );
	}

	public static function process_dns() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to use this tool.', 'titanium-mail-smtp' ) );
		}
		check_admin_referer( 'tmsmtp_lite_dns' );
		$value  = isset( $_POST['dns_domain'] ) && is_string( $_POST['dns_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['dns_domain'] ) ) : '';
		$result = TMSMTP_DNS_Check::check( $value );
		set_transient( 'tmsmtp_lite_dns_' . get_current_user_id(), is_wp_error( $result ) ? $result->get_error_message() : $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::tools_url( 'dns-check', array( 'tmsmtp_dns_result' => 1 ) ) );
		exit;
	}

	public static function clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to use this tool.', 'titanium-mail-smtp' ) );
		}
		check_admin_referer( 'tmsmtp_lite_clear' );
		$confirmed = isset( $_POST['confirm_clear'] ) && '1' === $_POST['confirm_clear'];
		$ok = $confirmed && ( ! get_option( TMSMTP_Lite_Storage::SCHEMA_OPTION ) || TMSMTP_Lite_Storage::clear() );
		wp_safe_redirect( self::tools_url( 'email-log', array( 'tmsmtp_lite_clear' => $ok ? 'cleared' : 'failed' ) ) );
		exit;
	}

	public static function render_dns( $from_email ) {
		$domain = preg_replace( '/^.*@/', '', $from_email );
		echo '<div class="tmsmtp-card"><h2>' . esc_html__( 'Domain authentication check', 'titanium-mail-smtp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Check SPF, DMARC and common DKIM records for a sending domain.', 'titanium-mail-smtp' ) . '</p>';
		if ( filter_input( INPUT_GET, 'tmsmtp_dns_result', FILTER_VALIDATE_INT ) ) {
			$key = 'tmsmtp_lite_dns_' . get_current_user_id();
			$result = get_transient( $key );
			delete_transient( $key );
			if ( is_string( $result ) ) {
				echo '<p role="status"><strong>' . esc_html( $result ) . '</strong></p>';
			}
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tmsmtp_lite_dns">';
		wp_nonce_field( 'tmsmtp_lite_dns' );
		echo '<label for="tmsmtp_dns_domain">' . esc_html__( 'Sending domain', 'titanium-mail-smtp' ) . '</label> ';
		echo '<input class="regular-text" id="tmsmtp_dns_domain" name="dns_domain" maxlength="253" value="' . esc_attr( $domain ) . '" placeholder="example.com" required>';
		echo '<div class="tmsmtp-submit-row"><button class="button tmsmtp-btn">' . esc_html__( 'Check DNS', 'titanium-mail-smtp' ) . '</button></div></form></div>';
	}

	public static function render_log( $settings ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page    = max( 1, (int) filter_input( INPUT_GET, 'log_page', FILTER_VALIDATE_INT, array( 'options' => array( 'max_range' => 1000000 ) ) ) );
		$labels  = array(
			'all'      => __( 'All', 'titanium-mail-smtp' ),
			'accepted' => __( 'Sent', 'titanium-mail-smtp' ),
			'failed'   => __( 'Failed', 'titanium-mail-smtp' ),
			'offline'  => __( 'Offline', 'titanium-mail-smtp' ),
		);
		$status = filter_input( INPUT_GET, 'log_status' );
		$status = is_string( $status ) && isset( $labels[ $status ] ) ? $status : 'all';
		$ready  = get_option( TMSMTP_Lite_Storage::SCHEMA_OPTION );
		if ( $ready && TMSMTP_Lite_Storage::SCHEMA !== (int) $ready ) {
			TMSMTP_Lite_Storage::ready();
		}
		$rows   = $ready ? TMSMTP_Lite_Storage::entries( $page, $status ) : array();
		$counts = $ready ? TMSMTP_Lite_Storage::status_counts() : array_fill_keys( array_keys( $labels ), 0 );

		echo '<div class="tmsmtp-card tms-email-log-card">';
		echo '<div class="tmsmtp-card-head"><div><span class="tmsmtp-mini-label">' . esc_html__( 'Email Log', 'titanium-mail-smtp' ) . '</span><h2>' . esc_html__( '7-day email log', 'titanium-mail-smtp' ) . '</h2><p>';
		echo esc_html__( 'Review recent WordPress email activity. Message bodies and attachments are excluded.', 'titanium-mail-smtp' );
		echo '</p></div><div class="tms-email-log-card-actions"><span class="tmsmtp-pill">' . esc_html( number_format_i18n( $counts['all'] ) ) . '</span></div></div>';
		if ( empty( $settings['lite_log_enabled'] ) && empty( $settings['offline_mode'] ) ) {
			$url = add_query_arg( array( 'page' => 'titanium-mail-smtp-settings', 'tab' => 'misc' ), admin_url( 'admin.php' ) );
			echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Enable email logging in Settings', 'titanium-mail-smtp' ) . '</a></p>';
		}
		$clear = filter_input( INPUT_GET, 'tmsmtp_lite_clear' );
		if ( in_array( $clear, array( 'cleared', 'failed' ), true ) ) {
			echo '<p role="status">' . esc_html( 'cleared' === $clear ? __( 'The email log was cleared.', 'titanium-mail-smtp' ) : __( 'The email log could not be cleared.', 'titanium-mail-smtp' ) ) . '</p>';
		}

		echo '<div class="tms-email-log-summary">';
		foreach ( $labels as $key => $label ) {
			$url = self::tools_url( 'email-log', array( 'log_status' => $key ) );
			echo '<a class="tms-email-log-count' . ( $status === $key ? ' is-active' : '' ) . '" href="' . esc_url( $url ) . '"><strong>' . esc_html( number_format_i18n( $counts[ $key ] ) ) . '</strong><span>' . esc_html( $label ) . '</span></a>';
		}
		echo '</div>';

		if ( empty( $rows ) ) {
			echo '<div class="tms-email-log-empty"><p>' . esc_html__( 'There are no emails in this view.', 'titanium-mail-smtp' ) . '</p></div>';
		} else {
			self::render_log_table( array_slice( $rows, 0, TMSMTP_Lite_Storage::PAGE_SIZE ), $labels );
		}
		$total_pages = (int) ceil( $counts[ $status ] / TMSMTP_Lite_Storage::PAGE_SIZE );
		if ( $total_pages > 1 ) {
			$pagination = paginate_links( array(
				'base'      => self::tools_url( 'email-log', array( 'log_status' => $status, 'log_page' => '%#%' ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $total_pages,
				'prev_text' => __( 'Previous', 'titanium-mail-smtp' ),
				'next_text' => __( 'Next', 'titanium-mail-smtp' ),
			) );
			if ( $pagination ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $pagination ) . '</div></div>';
			}
		}
		if ( $counts['all'] > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tmsmtp-submit-row"><input type="hidden" name="action" value="tmsmtp_lite_clear">';
			wp_nonce_field( 'tmsmtp_lite_clear' );
			echo '<label><input type="checkbox" name="confirm_clear" value="1" required> ' . esc_html__( 'Delete all entries from the 7-day email log', 'titanium-mail-smtp' ) . '</label> <button class="button tmsmtp-btn" type="submit">' . esc_html__( 'Clear Log', 'titanium-mail-smtp' ) . '</button></form>';
		}
		echo '</div>';
	}

	private static function render_log_table( $rows, $labels ) {
		$columns = array(
			__( 'Date', 'titanium-mail-smtp' ),
			__( 'Status', 'titanium-mail-smtp' ),
			__( 'Recipient', 'titanium-mail-smtp' ),
			__( 'Subject', 'titanium-mail-smtp' ),
			__( 'Connection', 'titanium-mail-smtp' ),
			__( 'Source', 'titanium-mail-smtp' ),
		);
		echo '<div class="tms-log-table-wrap"><table class="widefat striped tms-log-table"><thead><tr>';
		foreach ( $columns as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$outcome = $row['outcome'];
			$style   = 'accepted' === $outcome ? 'sent' : $outcome;
			$label   = 'accepted' === $outcome ? __( 'Accepted for sending', 'titanium-mail-smtp' ) : ( $labels[ $outcome ] ?? '—' );
			$subject = '' !== $row['subject'] ? $row['subject'] : __( '(No subject)', 'titanium-mail-smtp' );
			$source  = TMSMTP_Email_Log_Display::source_label( $row['source'] );

			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i:s', (int) $row['created_at'] ) ) . '</td>';
			echo '<td><div class="tms-email-status-stack"><span class="tms-email-status tms-email-status--' . esc_attr( $style ) . '">' . esc_html( $label ) . '</span>';
			if ( '' !== $row['error_code'] ) {
				echo '<code class="tms-email-log-error-code">' . esc_html( $row['error_code'] ) . '</code>';
			}
			echo '</div></td>';
			echo '<td class="tms-email-log-recipient">' . esc_html( '' !== $row['recipients'] ? $row['recipients'] : '—' ) . '</td>';
			echo '<td><span class="tms-email-log-subject" title="' . esc_attr( $subject ) . '">' . esc_html( wp_html_excerpt( $subject, 70, '…' ) ) . '</span></td>';
			echo '<td>' . esc_html( TMSMTP_Email_Log_Display::provider_label( $row['provider'] ) ) . '</td>';
			echo '<td>' . esc_html( '' !== $source ? $source : '—' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function render_reports( $settings ) {
		$summary = get_option( TMSMTP_Lite_Storage::SCHEMA_OPTION ) ? TMSMTP_Lite_Storage::latest_report() : null;
		$recipient = $settings['lite_summary_recipient'] ?? get_option( 'admin_email' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tmsmtp-card">';
		wp_nonce_field( 'tmsmtp_save' );
		echo '<input type="hidden" name="action" value="tmsmtp_save"><input type="hidden" name="tmsmtp_tab" value="reports">';
		echo '<h2>' . esc_html__( 'Weekly email summary', 'titanium-mail-smtp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Receive accepted and failed send totals for the previous week after 09:00 on Mondays, in your WordPress site time zone. The summary is skipped when there is no sending activity.', 'titanium-mail-smtp' ) . '</p>';
		echo '<p><label><input type="checkbox" name="tmsmtp[lite_summary_enabled]" value="1" ' . checked( ! empty( $settings['lite_summary_enabled'] ), true, false ) . '> ' . esc_html__( 'Send a weekly email summary', 'titanium-mail-smtp' ) . '</label></p>';
		echo '<p><label for="tmsmtp_lite_summary_recipient">' . esc_html__( 'Recipient', 'titanium-mail-smtp' ) . '</label> <input type="email" class="regular-text" id="tmsmtp_lite_summary_recipient" name="tmsmtp[lite_summary_recipient]" value="' . esc_attr( $recipient ) . '"></p>';
		if ( $summary ) {
			$states = array(
				'sent'      => __( 'Accepted for sending', 'titanium-mail-smtp' ),
				'failed'    => __( 'Failed', 'titanium-mail-smtp' ),
				'attempted' => __( 'Attempted', 'titanium-mail-smtp' ),
			);
			echo '<p>' . esc_html__( 'Last weekly summary', 'titanium-mail-smtp' ) . ' <strong>' . esc_html( $summary['report_day'] . ' · ' . ( $states[ $summary['report_state'] ] ?? '' ) ) . '</strong></p>';
		}
		echo '<div class="tmsmtp-submit-row"><button type="submit" class="button tmsmtp-btn">' . esc_html__( 'Save Settings', 'titanium-mail-smtp' ) . '</button></div></form>';
	}
}
