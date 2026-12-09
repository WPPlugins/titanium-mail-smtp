<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TMSMTP_Email_Log_Display {
	public static function source_label( $source ) {
		$source = trim( wp_normalize_path( (string) $source ) );
		if ( '' === $source ) {
			return '';
		}
		if ( 'wp-core' === $source ) {
			return __( 'WordPress core', 'titanium-mail-smtp' );
		}

		// Current rows use relative paths. Older imports can include a WordPress path prefix.
		$source = preg_replace( '~^.*(?:^|/)(?:mu-plugins|plugins|themes)/~', '', $source );
		$source = ltrim( $source, '/' );
		$root   = explode( '/', $source, 2 )[0];
		$slug   = basename( $root, '.php' );
		if ( in_array( $slug, array( 'titanium-mail-smtp', 'titanium-mail-smtp-pro' ), true ) ) {
			return __( 'Titanium Mail SMTP', 'titanium-mail-smtp' );
		}

		$plugins = self::installed_plugins();
		$plugin  = $plugins[ $source ] ?? $plugins[ $root ] ?? array();
		if ( ! empty( $plugin['Name'] ) ) {
			return wp_strip_all_tags( $plugin['Name'] );
		}
		foreach ( $plugins as $file => $data ) {
			if ( ! empty( $data['Name'] ) && ( $slug === basename( $file, '.php' ) || 0 === strpos( $file, $root . '/' ) ) ) {
				return wp_strip_all_tags( $data['Name'] );
			}
		}
		if ( $source === $slug && function_exists( 'wp_get_theme' ) ) {
			$theme = wp_get_theme( $slug );
			if ( $theme->exists() ) {
				return wp_strip_all_tags( $theme->get( 'Name' ) );
			}
		}

		return ucwords( trim( (string) preg_replace( '/[-_]+/', ' ', $slug ) ) );
	}

	private static function installed_plugins() {
		static $plugins = null;
		if ( null === $plugins ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = get_plugins() + get_mu_plugins();
		}
		return $plugins;
	}

	public static function provider_label( $provider ) {
		$labels = array(
			'default'   => __( 'WordPress mail', 'titanium-mail-smtp' ),
			'gmail'     => 'Gmail / Google Workspace',
			'microsoft' => 'Microsoft 365 / Outlook',
			'postmark'  => 'Postmark',
			'amazonses' => 'Amazon SES',
			'sendgrid'  => 'SendGrid',
			'mailgun'   => 'Mailgun',
			'brevo'     => 'Brevo',
			'smtp'      => __( 'Other SMTP', 'titanium-mail-smtp' ),
		);
		$provider = sanitize_key( (string) $provider );
		return $labels[ $provider ] ?? ( '' !== $provider ? $provider : __( 'Unknown provider', 'titanium-mail-smtp' ) );
	}
}
