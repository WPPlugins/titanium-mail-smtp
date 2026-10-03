<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAuth administration and token persistence for the shared Free core.
 *
 * The controller supports the Primary Connection and the one Free Additional
 * Connection. Pro-only connection/network OAuth is handled by the Pro layer.
 */
final class TMSMTP_OAuth_Controller {
	const OPTION = 'titanium_mail_smtp';
	const STATE_PREFIX = 'tmsmtp_core_oauth_state_';
	const RESULT_PREFIX = 'tmsmtp_core_oauth_result_';
	private static $instance;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_tmsmtp_core_oauth_start', array( $this, 'handle_start' ) );
		add_action( 'admin_post_tmsmtp_core_oauth_callback', array( $this, 'handle_callback' ) );
		add_action( 'admin_post_tmsmtp_core_oauth_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'tmsmtp_oauth_tokens_updated', array( $this, 'store_refreshed_tokens' ), 10, 5 );
	}

	private function state_key( $state ) {
		return self::STATE_PREFIX . substr( hash( 'sha256', (string) $state ), 0, 40 );
	}

	private function result_key() {
		return self::RESULT_PREFIX . get_current_user_id();
	}

	private function redirect_url( $connection_id = 'primary', $blog_id = 0 ) {
		$tab     = 'primary' === $connection_id ? 'connections' : 'routing';
		$blog_id = absint( $blog_id );
		$base    = $blog_id ? get_admin_url( $blog_id, 'admin.php' ) : admin_url( 'admin.php' );
		return add_query_arg( array( 'page' => 'titanium-mail-smtp-settings', 'tab' => $tab ), $base );
	}

	private function set_result( $ok, $message ) {
		set_transient(
			$this->result_key(),
			array(
				'ok'      => $ok ? 1 : 0,
				'message' => sanitize_text_field( (string) $message ),
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	public function consume_result() {
		$key    = $this->result_key();
		$result = get_transient( $key );
		if ( false !== $result ) {
			delete_transient( $key );
		}
		return is_array( $result ) ? $result : array();
	}

	private function connection( $connection_id ) {
		$connection_id = sanitize_key( (string) $connection_id );
		$option        = get_option( self::OPTION, array() );
		$option        = is_array( $option ) ? $option : array();
		if ( 'primary' === $connection_id ) {
			$connection = isset( $option['connection'] ) && is_array( $option['connection'] ) ? $option['connection'] : array();
		} else {
			$connection = isset( $option['connections'][ $connection_id ] ) && is_array( $option['connections'][ $connection_id ] ) ? $option['connections'][ $connection_id ] : array();
		}
		$secret_constants = 'primary' === $connection_id
			? array(
				'gmail_client_secret'     => array( 'TMSMTP_GMAIL_PRIMARY_CLIENT_SECRET', 'TMS_GMAIL_PRIMARY_CLIENT_SECRET' ),
				'microsoft_client_secret' => array( 'TMSMTP_MICROSOFT_PRIMARY_CLIENT_SECRET', 'TMS_MICROSOFT_PRIMARY_CLIENT_SECRET' ),
			)
			: array(
				'gmail_client_secret'     => array( 'TMSMTP_GMAIL_ADDITIONAL_CLIENT_SECRET', 'TMS_GMAIL_ADDITIONAL_CLIENT_SECRET' ),
				'microsoft_client_secret' => array( 'TMSMTP_MICROSOFT_ADDITIONAL_CLIENT_SECRET', 'TMS_MICROSOFT_ADDITIONAL_CLIENT_SECRET' ),
			);
		foreach ( $secret_constants as $field => $constants ) {
			foreach ( $constants as $constant ) {
				if ( defined( $constant ) ) {
					$value = constant( $constant );
					if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
						$connection[ $field ] = (string) $value;
					}
					break;
				}
			}
		}

		$connection['_tmsmtp_connection_id']  = $connection_id;
		$connection['_tmsmtp_oauth_storage']  = 'core';
		$connection['_tmsmtp_network_shared'] = 0;
		return $connection;
	}

	private function update_tokens( $provider, $connection_id, $tokens ) {
		$provider      = sanitize_key( (string) $provider );
		$connection_id = sanitize_key( (string) $connection_id );
		if ( ! TMSMTP_OAuth::valid_provider( $provider ) || '' === $connection_id || ! is_array( $tokens ) ) {
			return false;
		}

		$option = get_option( self::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		if ( 'primary' === $connection_id ) {
			if ( ! isset( $option['connection'] ) || ! is_array( $option['connection'] ) ) {
				return false;
			}
			$connection = $option['connection'];
		} else {
			if ( ! isset( $option['connections'][ $connection_id ] ) || ! is_array( $option['connections'][ $connection_id ] ) ) {
				return false;
			}
			$connection = $option['connections'][ $connection_id ];
		}

		if ( $provider !== sanitize_key( (string) ( $connection['mailer'] ?? '' ) ) ) {
			return false;
		}
		foreach ( array( 'access_token', 'refresh_token' ) as $key ) {
			if ( array_key_exists( $key, $tokens ) && is_scalar( $tokens[ $key ] ) ) {
				$connection[ $provider . '_' . $key ] = (string) $tokens[ $key ];
			}
		}
		if ( array_key_exists( 'expires', $tokens ) ) {
			$connection[ $provider . '_expires' ] = absint( $tokens['expires'] );
		}
		if ( array_key_exists( 'connected_at', $tokens ) ) {
			$connection[ $provider . '_connected_at' ] = absint( $tokens['connected_at'] );
		}

		if ( 'primary' === $connection_id ) {
			$option['connection'] = $connection;
			if ( isset( $option['connections']['primary'] ) && is_array( $option['connections']['primary'] ) ) {
				$option['connections']['primary'] = $connection;
			}
		} else {
			$option['connections'][ $connection_id ] = $connection;
		}
		update_option( self::OPTION, $option, false );
		return $option === get_option( self::OPTION, null );
	}

	public function store_refreshed_tokens( $provider, $connection_id, $tokens, $network, $storage = 'core' ) {
		if ( $network || 'core' !== sanitize_key( (string) $storage ) ) {
			return;
		}
		$this->update_tokens( $provider, $connection_id, is_array( $tokens ) ? $tokens : array() );
	}

	public function handle_start() {
		$provider      = isset( $_GET['provider'] ) && is_scalar( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		$connection_id = isset( $_GET['connection'] ) && is_scalar( $_GET['connection'] ) ? sanitize_key( wp_unslash( $_GET['connection'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! TMSMTP_OAuth::valid_provider( $provider ) || '' === $connection_id ) {
			wp_die( esc_html__( 'You are not allowed to connect this OAuth account.', 'titanium-mail-smtp' ), esc_html__( 'Permission denied', 'titanium-mail-smtp' ), array( 'response' => 403 ) );
		}
		check_admin_referer( 'tmsmtp_core_oauth_start_' . $provider . '_' . $connection_id );

		$connection = $this->connection( $connection_id );
		if ( empty( $connection ) || $provider !== sanitize_key( (string) ( $connection['mailer'] ?? '' ) ) ) {
			$this->set_result( false, __( 'Save the OAuth connection settings before connecting the account.', 'titanium-mail-smtp' ) );
			wp_safe_redirect( $this->redirect_url( $connection_id ) );
			exit;
		}
		if ( '' === trim( (string) ( $connection[ $provider . '_client_id' ] ?? '' ) ) || '' === trim( (string) ( $connection[ $provider . '_client_secret' ] ?? '' ) ) ) {
			$this->set_result( false, __( 'OAuth Client ID and Client Secret are required before connecting the account.', 'titanium-mail-smtp' ) );
			wp_safe_redirect( $this->redirect_url( $connection_id ) );
			exit;
		}

		$state = wp_generate_password( 64, false, false );
		$data  = array(
			'user_id'       => get_current_user_id(),
			'blog_id'       => get_current_blog_id(),
			'connection_id' => $connection_id,
			'provider'      => $provider,
			'created'       => time(),
		);
		$key = $this->state_key( $state );
		if ( ! set_transient( $key, $data, 10 * MINUTE_IN_SECONDS ) ) {
			$this->set_result( false, __( 'The OAuth security state could not be saved. No connection request was sent to the provider.', 'titanium-mail-smtp' ) );
			wp_safe_redirect( $this->redirect_url( $connection_id ) );
			exit;
		}
		$url = TMSMTP_OAuth::authorization_url( $provider, $connection, $state, TMSMTP_OAuth::callback_url() );
		if ( is_wp_error( $url ) ) {
			delete_transient( $key );
			$this->set_result( false, $url->get_error_message() );
			wp_safe_redirect( $this->redirect_url( $connection_id ) );
			exit;
		}
		wp_redirect( esc_url_raw( $url ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The destination host is fixed by the selected built-in OAuth provider.
		exit;
	}

	public function handle_callback() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External OAuth callback; the one-time stored state token is verified below and serves as CSRF/replay protection.
		$state = isset( $_GET['state'] ) && is_scalar( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		if ( '' === $state ) {
			wp_die( esc_html__( 'The OAuth state is missing.', 'titanium-mail-smtp' ), esc_html__( 'Invalid request', 'titanium-mail-smtp' ), array( 'response' => 400 ) );
		}
		$key  = $this->state_key( $state );
		$data = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $data ) || absint( $data['created'] ?? 0 ) < time() - 10 * MINUTE_IN_SECONDS ) {
			wp_die( esc_html__( 'The OAuth request expired or was already used.', 'titanium-mail-smtp' ), esc_html__( 'Invalid request', 'titanium-mail-smtp' ), array( 'response' => 400 ) );
		}

		$blog_id       = absint( $data['blog_id'] ?? 0 );
		$provider      = sanitize_key( (string) ( $data['provider'] ?? '' ) );
		$connection_id = sanitize_key( (string) ( $data['connection_id'] ?? '' ) );
		if ( get_current_user_id() !== absint( $data['user_id'] ?? 0 ) || ! current_user_can( 'manage_options' ) || ! TMSMTP_OAuth::valid_provider( $provider ) || '' === $connection_id ) {
			wp_die( esc_html__( 'The OAuth request does not belong to the current administrator.', 'titanium-mail-smtp' ), esc_html__( 'Permission denied', 'titanium-mail-smtp' ), array( 'response' => 403 ) );
		}

		$switched = is_multisite() && $blog_id && get_current_blog_id() !== $blog_id;
		if ( $switched ) {
			switch_to_blog( $blog_id );
		}
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Provider callback data is bound to the verified one-time OAuth state above.
			$provider_error = isset( $_GET['error'] ) && is_scalar( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
			if ( '' !== $provider_error ) {
				$this->set_result( false, sprintf( /* translators: %s: OAuth provider error. */ __( 'OAuth authorization was not completed: %s', 'titanium-mail-smtp' ), $provider_error ) );
			} else {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Provider callback data is bound to the verified one-time OAuth state above.
				$code       = isset( $_GET['code'] ) && is_scalar( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
				$connection = $this->connection( $connection_id );
				$result     = TMSMTP_OAuth::exchange_code( $provider, $connection, $code, TMSMTP_OAuth::callback_url() );
				if ( is_wp_error( $result ) ) {
					$this->set_result( false, $result->get_error_message() );
				} elseif ( $this->update_tokens( $provider, $connection_id, $result ) ) {
					$this->set_result( true, 'gmail' === $provider ? __( 'Google account connected successfully.', 'titanium-mail-smtp' ) : __( 'Microsoft account connected successfully.', 'titanium-mail-smtp' ) );
				} else {
					$this->set_result( false, __( 'The OAuth tokens could not be saved.', 'titanium-mail-smtp' ) );
				}
			}
		} finally {
			if ( $switched ) {
				restore_current_blog();
			}
		}
		wp_safe_redirect( $this->redirect_url( $connection_id, $blog_id ) );
		exit;
	}

	public function handle_disconnect() {
		$value = isset( $_GET['tmsmtp_oauth_disconnect'] ) && is_scalar( $_GET['tmsmtp_oauth_disconnect'] ) ? sanitize_text_field( wp_unslash( $_GET['tmsmtp_oauth_disconnect'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce carried in this value is verified below.
		$parts = explode( '|', $value, 3 );
		$provider      = isset( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
		$connection_id = isset( $parts[1] ) ? sanitize_key( $parts[1] ) : '';
		$nonce         = isset( $parts[2] ) ? sanitize_text_field( $parts[2] ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! TMSMTP_OAuth::valid_provider( $provider ) || '' === $connection_id ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this OAuth connection.', 'titanium-mail-smtp' ), esc_html__( 'Permission denied', 'titanium-mail-smtp' ), array( 'response' => 403 ) );
		}
		if ( ! wp_verify_nonce( $nonce, 'tmsmtp_core_oauth_disconnect_' . $provider . '_' . $connection_id ) ) {
			wp_die( esc_html__( 'The OAuth disconnect request could not be verified.', 'titanium-mail-smtp' ), esc_html__( 'Invalid request', 'titanium-mail-smtp' ), array( 'response' => 403 ) );
		}

		$connection = $this->connection( $connection_id );
		$revoke     = TMSMTP_OAuth::revoke_connection( $provider, $connection );
		$local      = $this->update_tokens(
			$provider,
			$connection_id,
			array( 'access_token' => '', 'refresh_token' => '', 'expires' => 0, 'connected_at' => 0 )
		);
		if ( ! $local ) {
			$this->set_result( false, __( 'The local OAuth tokens could not be removed from this site.', 'titanium-mail-smtp' ) );
		} elseif ( 'microsoft' === $provider ) {
			$this->set_result( true, __( 'Microsoft OAuth tokens were removed from this site. Microsoft account consent may remain and can be revoked from your Microsoft account.', 'titanium-mail-smtp' ) );
		} elseif ( is_wp_error( $revoke ) ) {
			$this->set_result( false, __( 'Google OAuth tokens were removed from this site, but Google authorization revocation could not be confirmed.', 'titanium-mail-smtp' ) );
		} else {
			$this->set_result( true, __( 'Google OAuth tokens were removed and the Google authorization was revoked.', 'titanium-mail-smtp' ) );
		}
		wp_safe_redirect( $this->redirect_url( $connection_id ) );
		exit;
	}

	public static function controls_html( $provider, $connection_id, $connection ) {
		$provider      = sanitize_key( (string) $provider );
		$connection_id = sanitize_key( (string) $connection_id );
		$connection    = is_array( $connection ) ? $connection : array();
		if ( ! TMSMTP_OAuth::valid_provider( $provider ) || '' === $connection_id ) {
			return '';
		}

		$refresh   = trim( (string) ( $connection[ $provider . '_refresh_token' ] ?? '' ) );
		$connected = '' !== $refresh;
		$label     = 'gmail' === $provider ? __( 'Google account', 'titanium-mail-smtp' ) : __( 'Microsoft account', 'titanium-mail-smtp' );
		$html      = '<div class="tmsmtp-oauth-controls">';
		$html     .= '<p class="description"><strong>' . esc_html__( 'Redirect URI:', 'titanium-mail-smtp' ) . '</strong> <code>' . esc_html( TMSMTP_OAuth::callback_url() ) . '</code></p>';
		$html     .= '<p class="description">' . esc_html( $connected ? sprintf( /* translators: %s: provider account label. */ __( '%s is connected.', 'titanium-mail-smtp' ), $label ) : sprintf( /* translators: %s: provider account label. */ __( '%s is not connected yet. Save these settings, then connect the account.', 'titanium-mail-smtp' ), $label ) ) . '</p>';
		if ( 'microsoft' === $provider ) {
			$html .= '<p class="description">' . esc_html__( 'Microsoft requests Mail.Send for delivery, Mail.ReadWrite for draft and large-attachment upload sessions, and offline access for token refresh.', 'titanium-mail-smtp' ) . '</p>';
		} else {
			$html .= '<p class="description">' . esc_html__( 'Google requests the Gmail send-only permission and offline access for token refresh.', 'titanium-mail-smtp' ) . '</p>';
		}
		$start_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => 'tmsmtp_core_oauth_start',
					'provider'   => $provider,
					'connection' => $connection_id,
				),
				admin_url( 'admin-post.php' )
			),
			'tmsmtp_core_oauth_start_' . $provider . '_' . $connection_id
		);
		$html .= '<a class="button" href="' . esc_url( $start_url ) . '">' . esc_html( $connected ? __( 'Reconnect account', 'titanium-mail-smtp' ) : __( 'Connect account', 'titanium-mail-smtp' ) ) . '</a>';
		if ( $connected ) {
			$disconnect_value = $provider . '|' . $connection_id . '|' . wp_create_nonce( 'tmsmtp_core_oauth_disconnect_' . $provider . '_' . $connection_id );
			$disconnect_action = add_query_arg( 'tmsmtp_oauth_disconnect', $disconnect_value, admin_url( 'admin-post.php' ) );
			$html .= ' <button type="submit" class="button" formmethod="post" formaction="' . esc_url( $disconnect_action ) . '" name="action" value="tmsmtp_core_oauth_disconnect">' . esc_html__( 'Disconnect', 'titanium-mail-smtp' ) . '</button>';
		}
		$html .= '</div>';
		return $html;
	}
}
