<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TMSMTP_DNS_Check {
	public static function check( $domain ) {
		$domain = self::normalize_dns_domain( $domain );
		if ( is_wp_error( $domain ) ) {
			return $domain;
		}
		if ( ! function_exists( 'dns_get_record' ) ) {
			return new WP_Error( 'tmsmtp_dns_unavailable', __( 'DNS lookup is unavailable on this server.', 'titanium-mail-smtp' ) );
		}

		$txt = self::dns_records( $domain, DNS_TXT );
		if ( is_wp_error( $txt ) ) {
			return $txt;
		}
		$dmarc = self::dns_records( '_dmarc.' . $domain, DNS_TXT );
		if ( is_wp_error( $dmarc ) ) {
			return $dmarc;
		}
		$spf = false;
		foreach ( $txt as $record ) {
			if ( false !== stripos( (string) ( $record['txt'] ?? '' ), 'v=spf1' ) ) {
				$spf = true;
				break;
			}
		}
		$dm = false;
		foreach ( $dmarc as $record ) {
			if ( false !== stripos( (string) ( $record['txt'] ?? '' ), 'v=DMARC1' ) ) {
				$dm = true;
				break;
			}
		}
		$dkim = false;
		foreach ( array( 'default', 'postmark', 'pm', '20230601pm', 'google', 'selector1', 'selector2' ) as $selector ) {
			$records = self::dns_records( $selector . '._domainkey.' . $domain, DNS_TXT );
			if ( is_wp_error( $records ) ) {
				return $records;
			}
			if ( ! empty( $records ) ) {
				$dkim = true;
				break;
			}
		}
		return sprintf(
			/* translators: 1: SPF status, 2: DMARC status, 3: DKIM status. */
			__( 'SPF: %1$s | DMARC: %2$s | DKIM: %3$s', 'titanium-mail-smtp' ),
			$spf ? __( 'found', 'titanium-mail-smtp' ) : __( 'not found', 'titanium-mail-smtp' ),
			$dm ? __( 'found', 'titanium-mail-smtp' ) : __( 'not found', 'titanium-mail-smtp' ),
			$dkim ? __( 'common selector found', 'titanium-mail-smtp' ) : __( 'not detected with common selectors', 'titanium-mail-smtp' )
		);
	}

	private static function normalize_dns_domain( $value ) {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( '' === $value ) {
			return new WP_Error( 'tmsmtp_dns_domain_missing', __( 'Enter a sending domain to check.', 'titanium-mail-smtp' ) );
		}
		if ( false !== strpos( $value, '://' ) ) {
			$host = wp_parse_url( $value, PHP_URL_HOST );
			$value = is_string( $host ) ? $host : '';
		} else {
			$parts = preg_split( '~[/:?#]~', $value, 2 );
			$value = is_array( $parts ) && isset( $parts[0] ) ? (string) $parts[0] : '';
		}
		$value = strtolower( trim( $value, ". \t\n\r\0\x0B" ) );
		if ( function_exists( 'idn_to_ascii' ) && preg_match( '/[^\x20-\x7f]/', $value ) ) {
			$ascii = idn_to_ascii( $value, 0, defined( 'INTL_IDNA_VARIANT_UTS46' ) ? INTL_IDNA_VARIANT_UTS46 : 0 );
			if ( is_string( $ascii ) ) {
				$value = strtolower( $ascii );
			}
		}
		if ( strlen( $value ) > 253 || 1 !== preg_match( '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $value ) ) {
			return new WP_Error( 'tmsmtp_dns_domain_invalid', __( 'Enter a valid domain name, for example example.com.', 'titanium-mail-smtp' ) );
		}
		return $value;
	}

	private static function dns_records( $host, $type ) {
		$warning = '';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		set_error_handler(
			static function ( $severity, $message ) use ( &$warning ) {
				$warning = is_scalar( $message ) ? (string) $message : '';
				return true;
			}
		);
		try {
			$records = dns_get_record( $host, $type );
		} finally {
			restore_error_handler();
		}
		if ( false === $records ) {
			return new WP_Error(
				'tmsmtp_dns_lookup_failed',
				$warning
					? sprintf(
						/* translators: %s: DNS lookup error. */
						__( 'DNS lookup failed: %s', 'titanium-mail-smtp' ),
						$warning
					)
					: __( 'DNS lookup failed. Please try again.', 'titanium-mail-smtp' )
			);
		}
		return is_array( $records ) ? $records : array();
	}
}
