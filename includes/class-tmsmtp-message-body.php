<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TMSMTP_Message_Body {
	const CONVERT_OPTION = 'convert_plain_text_to_html';

	public static function conversion_enabled() {
		$settings = get_option( TMSMTP_Plugin::OPTION, array() );
		return ! is_array( $settings ) || ! empty( $settings[ self::CONVERT_OPTION ] ?? 1 );
	}

	/**
	 * Preserve the API mailers' existing HTML detection for unlabelled mail.
	 *
	 * Return the HTML body, whether to derive the text part, and whether HTML was generated.
	 */
	public static function api_html( $message, $content_type, $has_content_type_header, $include_generated_html = true ) {
		$mime_type = strtolower( trim( explode( ';', $content_type, 2 )[0] ) );
		$convert   = 'text/plain' === $mime_type && self::conversion_enabled();
		$markup    = (bool) preg_match( '/<(?:!doctype\s+html|html|body|table|div|p|br|img|a)(?:\s|>)/i', $message );

		if ( $markup && ! ( $convert && $has_content_type_header ) ) {
			return array( $message, true, false );
		}
		if ( false !== stripos( $content_type, 'text/html' ) ) {
			return array( nl2br( make_clickable( esc_html( $message ) ) ), false, false );
		}

		if ( $convert && $include_generated_html && '' !== $message ) {
			return array( self::from_plain_text( $message ), false, true );
		}
		return array( null, false, false );
	}

	public static function from_plain_text( $message, $charset = 'UTF-8' ) {
		if ( '' === $message ) {
			return '';
		}

		// Match URLs in the original text so angle brackets and HTML entities stay outside hrefs.
		$pattern = '~(?<![\w/])https?://[^\s<>"\'\x00-\x1f\x7f\\\\]+~i';
		$html    = '';
		$offset  = 0;
		while ( 1 === preg_match( $pattern, $message, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			list( $segment, $position ) = $match[0];
			$html  .= htmlspecialchars( substr( $message, $offset, $position - $offset ), ENT_QUOTES | ENT_SUBSTITUTE, $charset );
			$offset = $position + strlen( $segment );

			$url = rtrim( $segment, '.,;:!?' );
			foreach ( array( '(' => ')', '[' => ']' ) as $open => $close ) {
				$excess = substr_count( $url, $close ) - substr_count( $url, $open );
				if ( $excess > 0 ) {
					$trailing = strlen( $url ) - strlen( rtrim( $url, $close ) );
					$url      = substr( $url, 0, strlen( $url ) - min( $excess, $trailing ) );
				}
			}
			if ( ! wp_parse_url( $url, PHP_URL_HOST ) ) {
				$html .= htmlspecialchars( $segment, ENT_QUOTES | ENT_SUBSTITUTE, $charset );
				continue;
			}

			$escaped = htmlspecialchars( $url, ENT_QUOTES | ENT_SUBSTITUTE, $charset );
			$html   .= '<a href="' . $escaped . '">' . $escaped . '</a>';
			$html   .= htmlspecialchars( substr( $segment, strlen( $url ) ), ENT_QUOTES | ENT_SUBSTITUTE, $charset );
		}
		return nl2br( $html . htmlspecialchars( substr( $message, $offset ), ENT_QUOTES | ENT_SUBSTITUTE, $charset ) );
	}
}
