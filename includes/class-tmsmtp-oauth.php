<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAuth helpers for Gmail and Microsoft 365 API delivery.
 *
 * No third-party SDK is loaded. All HTTP communication uses the WordPress HTTP API.
 */
final class TMSMTP_OAuth {
	const GOOGLE_SCOPE    = 'https://www.googleapis.com/auth/gmail.send';
	const MICROSOFT_SCOPE = 'offline_access https://graph.microsoft.com/Mail.Send https://graph.microsoft.com/Mail.ReadWrite';

	public static function callback_url( $action = 'tmsmtp_core_oauth_callback' ) {
		$action = 'tmsmtp_oauth_callback' === $action ? 'tmsmtp_oauth_callback' : 'tmsmtp_core_oauth_callback';
		return admin_url( 'admin-post.php?action=' . $action );
	}

	public static function valid_provider( $provider ) {
		return in_array( sanitize_key( (string) $provider ), array( 'gmail', 'microsoft' ), true );
	}

	public static function normalize_tenant( $tenant ) {
		$tenant = trim( is_scalar( $tenant ) ? (string) $tenant : '' );
		if ( '' === $tenant ) {
			return 'common';
		}
		if ( in_array( strtolower( $tenant ), array( 'common', 'organizations', 'consumers' ), true ) ) {
			return strtolower( $tenant );
		}
		return 1 === preg_match( '/^[A-Za-z0-9.-]{1,128}$/', $tenant ) ? $tenant : '';
	}

	public static function authorization_url( $provider, $connection, $state, $redirect_uri = '' ) {
		$provider     = sanitize_key( (string) $provider );
		$connection   = is_array( $connection ) ? $connection : array();
		$state        = trim( is_scalar( $state ) ? (string) $state : '' );
		$redirect_uri = $redirect_uri ? esc_url_raw( $redirect_uri ) : self::callback_url();
		$client_id    = trim( (string) ( $connection[ $provider . '_client_id' ] ?? '' ) );
		if ( ! self::valid_provider( $provider ) || '' === $client_id || '' === $state || '' === $redirect_uri ) {
			return new WP_Error( 'tmsmtp_oauth_config', __( 'The OAuth authorization request is incomplete.', 'titanium-mail-smtp' ) );
		}

		if ( 'gmail' === $provider ) {
			return add_query_arg(
				array(
					'client_id'              => $client_id,
					'redirect_uri'           => $redirect_uri,
					'response_type'          => 'code',
					'scope'                  => self::GOOGLE_SCOPE,
					'access_type'            => 'offline',
					'prompt'                 => 'consent',
					'include_granted_scopes' => 'true',
					'state'                  => $state,
				),
				'https://accounts.google.com/o/oauth2/v2/auth'
			);
		}

		$tenant = self::normalize_tenant( $connection['microsoft_tenant'] ?? 'common' );
		if ( '' === $tenant ) {
			return new WP_Error( 'tmsmtp_oauth_tenant', __( 'The Microsoft tenant value is invalid.', 'titanium-mail-smtp' ) );
		}
		return add_query_arg(
			array(
				'client_id'     => $client_id,
				'redirect_uri'  => $redirect_uri,
				'response_type' => 'code',
				'response_mode' => 'query',
				'scope'         => self::MICROSOFT_SCOPE,
				'prompt'        => 'select_account',
				'state'         => $state,
			),
			'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/authorize'
		);
	}

	public static function exchange_code( $provider, $connection, $code, $redirect_uri = '' ) {
		$provider     = sanitize_key( (string) $provider );
		$connection   = is_array( $connection ) ? $connection : array();
		$code         = trim( is_scalar( $code ) ? (string) $code : '' );
		$redirect_uri = $redirect_uri ? esc_url_raw( $redirect_uri ) : self::callback_url();
		if ( ! self::valid_provider( $provider ) || '' === $code ) {
			return new WP_Error( 'tmsmtp_oauth_code', __( 'The OAuth authorization code is missing or invalid.', 'titanium-mail-smtp' ) );
		}

		$client_id     = trim( (string) ( $connection[ $provider . '_client_id' ] ?? '' ) );
		$client_secret = trim( (string) ( $connection[ $provider . '_client_secret' ] ?? '' ) );
		if ( '' === $client_id || '' === $client_secret ) {
			return new WP_Error( 'tmsmtp_oauth_credentials', __( 'OAuth Client ID and Client Secret are required.', 'titanium-mail-smtp' ) );
		}

		$body = array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'code'          => $code,
			'redirect_uri'  => $redirect_uri,
			'grant_type'    => 'authorization_code',
		);
		if ( 'gmail' === $provider ) {
			$url = 'https://oauth2.googleapis.com/token';
		} else {
			$tenant = self::normalize_tenant( $connection['microsoft_tenant'] ?? 'common' );
			if ( '' === $tenant ) {
				return new WP_Error( 'tmsmtp_oauth_tenant', __( 'The Microsoft tenant value is invalid.', 'titanium-mail-smtp' ) );
			}
			$url           = 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token';
			$body['scope'] = self::MICROSOFT_SCOPE;
		}

		$result = self::token_request( $provider, $url, $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['refresh_token'] ) && ! empty( $connection[ $provider . '_refresh_token' ] ) ) {
			$result['refresh_token'] = (string) $connection[ $provider . '_refresh_token' ];
		}
		if ( empty( $result['refresh_token'] ) ) {
			return new WP_Error( 'tmsmtp_oauth_refresh_missing', __( 'The provider did not return a refresh token. Reconnect the account and grant offline access.', 'titanium-mail-smtp' ) );
		}
		return $result;
	}

	public static function access_token( $provider, $connection, $force_refresh = false ) {
		$provider   = sanitize_key( (string) $provider );
		$connection = is_array( $connection ) ? $connection : array();
		if ( ! self::valid_provider( $provider ) ) {
			return new WP_Error( 'tmsmtp_oauth_provider', __( 'The OAuth provider is invalid.', 'titanium-mail-smtp' ) );
		}

		$access  = trim( (string) ( $connection[ $provider . '_access_token' ] ?? '' ) );
		$expires = absint( $connection[ $provider . '_expires' ] ?? 0 );
		if ( ! $force_refresh && '' !== $access && $expires > time() + 120 ) {
			return $access;
		}

		$refresh       = trim( (string) ( $connection[ $provider . '_refresh_token' ] ?? '' ) );
		$client_id     = trim( (string) ( $connection[ $provider . '_client_id' ] ?? '' ) );
		$client_secret = trim( (string) ( $connection[ $provider . '_client_secret' ] ?? '' ) );
		if ( '' === $refresh || '' === $client_id || '' === $client_secret ) {
			return new WP_Error( 'tmsmtp_oauth_not_connected', __( 'The OAuth account is not connected. Save the credentials and connect the account first.', 'titanium-mail-smtp' ) );
		}

		$body = array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'refresh_token' => $refresh,
			'grant_type'    => 'refresh_token',
		);
		if ( 'gmail' === $provider ) {
			$url = 'https://oauth2.googleapis.com/token';
		} else {
			$tenant = self::normalize_tenant( $connection['microsoft_tenant'] ?? 'common' );
			if ( '' === $tenant ) {
				return new WP_Error( 'tmsmtp_oauth_tenant', __( 'The Microsoft tenant value is invalid.', 'titanium-mail-smtp' ) );
			}
			$url = 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token';
		}

		$result = self::token_request( $provider, $url, $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['refresh_token'] = ! empty( $result['refresh_token'] ) ? (string) $result['refresh_token'] : $refresh;
		$result['connected_at']  = absint( $connection[ $provider . '_connected_at' ] ?? time() );
		do_action(
			'tmsmtp_oauth_tokens_updated',
			$provider,
			sanitize_key( (string) ( $connection['_tmsmtp_connection_id'] ?? 'primary' ) ),
			$result,
			! empty( $connection['_tmsmtp_network_shared'] ),
			sanitize_key( (string) ( $connection['_tmsmtp_oauth_storage'] ?? 'core' ) )
		);
		return (string) $result['access_token'];
	}

	public static function revoke_connection( $provider, $connection ) {
		$provider   = sanitize_key( (string) $provider );
		$connection = is_array( $connection ) ? $connection : array();
		if ( ! self::valid_provider( $provider ) ) {
			return new WP_Error( 'tmsmtp_oauth_provider', __( 'The OAuth provider is invalid.', 'titanium-mail-smtp' ) );
		}

		if ( 'microsoft' === $provider ) {
			return array(
				'remote_supported' => false,
				'remote_revoked'   => false,
			);
		}

		$token = trim( (string) ( $connection['gmail_refresh_token'] ?? '' ) );
		if ( '' === $token ) {
			$token = trim( (string) ( $connection['gmail_access_token'] ?? '' ) );
		}
		if ( '' === $token ) {
			return array(
				'remote_supported' => true,
				'remote_revoked'   => true,
			);
		}

		$response = wp_remote_post(
			'https://oauth2.googleapis.com/revoke',
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				'headers'             => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
				),
				'body'                => array( 'token' => $token ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'tmsmtp_oauth_revoke_http', __( 'Google token revocation could not be confirmed. The local OAuth tokens can still be removed from this site.', 'titanium-mail-smtp' ) );
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== absint( $code ) ) {
			return new WP_Error( 'tmsmtp_oauth_revoke', __( 'Google token revocation could not be confirmed. The local OAuth tokens can still be removed from this site.', 'titanium-mail-smtp' ) );
		}
		return array(
			'remote_supported' => true,
			'remote_revoked'   => true,
		);
	}

	private static function token_request( $provider, $url, $body ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout'             => 30,
				'redirection'         => 0,
				'limit_response_size' => 262144,
				'headers'             => array( 'Accept' => 'application/json' ),
				'body'                => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'tmsmtp_oauth_http', $response->get_error_message() );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();
		if ( $code < 200 || $code >= 300 || empty( $data['access_token'] ) ) {
			$description = '';
			foreach ( array( 'error_description', 'error' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
					$description = sanitize_text_field( (string) $data[ $key ] );
					break;
				}
			}
			$description = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 400 ) : substr( $description, 0, 400 );
			return new WP_Error(
				'tmsmtp_oauth_token',
				sprintf(
					/* translators: 1: OAuth provider name, 2: HTTP status code, 3: provider error text. */
					__( '%1$s OAuth token request failed (HTTP %2$d). %3$s', 'titanium-mail-smtp' ),
					'gmail' === $provider ? 'Google' : 'Microsoft',
					absint( $code ),
					$description
				)
			);
		}

		$expires_in = max( 60, absint( $data['expires_in'] ?? 3600 ) );
		return array(
			'access_token'  => (string) $data['access_token'],
			'refresh_token' => isset( $data['refresh_token'] ) && is_scalar( $data['refresh_token'] ) ? (string) $data['refresh_token'] : '',
			'expires'       => time() + $expires_in,
			'connected_at'  => time(),
		);
	}
}
