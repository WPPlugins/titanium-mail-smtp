<?php
/**
 * More Plugins administration page.
 *
 * @package TitaniumMailSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the shared Titanium plugin showcase.
 */
final class TMSMTP_More_Plugins {

	/**
	 * Renders the Titanium plugin showcase.
	 *
	 * @return void
	 */
	public function render() {
		$plugins = $this->get_plugins();
		?>
		<section class="titanium-mm-more-plugins-showcase">
			<header class="titanium-mm-more-plugins-hero">
				<div class="titanium-mm-more-plugins-hero-copy">
					<span class="titanium-mm-more-plugins-suite-label">
						<?php esc_html_e( 'AdminPlugins Titanium Suite', 'titanium-mail-smtp' ); ?>
					</span>
					<h2>
						<span><?php esc_html_e( 'More Titanium', 'titanium-mail-smtp' ); ?></span>
						<?php esc_html_e( 'plugins.', 'titanium-mail-smtp' ); ?>
					</h2>
					<p><?php esc_html_e( 'Eight focused WordPress tools, with their most useful capabilities clearly separated.', 'titanium-mail-smtp' ); ?></p>
				</div>

				<div class="titanium-mm-more-plugins-hero-seal" aria-hidden="true">
					<span class="titanium-mm-more-plugins-plug-mark"><i></i></span>
					<strong>Next Gen</strong>
					<small>AdminPlugins</small>
				</div>
			</header>

			<div class="titanium-mm-more-plugins-grid">
				<?php foreach ( $plugins as $plugin ) : ?>
					<article class="titanium-mm-more-plugin-card titanium-mm-more-plugin-card--<?php echo esc_attr( sanitize_html_class( $plugin['accent'] ) ); ?>">
						<header class="titanium-mm-more-plugin-header">
							<div class="titanium-mm-more-plugin-icon" aria-hidden="true">
								<img
									src="<?php echo esc_url( TMSMTP_URL . 'assets/more-plugins/' . $plugin['image'] ); ?>"
									alt=""
									loading="lazy"
									decoding="async"
								>
							</div>

							<div class="titanium-mm-more-plugin-heading">
								<span class="titanium-mm-more-plugins-kicker">
									<?php echo esc_html( $plugin['kicker'] ); ?>
								</span>
								<h3><?php echo esc_html( $plugin['title'] ); ?></h3>
							</div>
						</header>

						<ul class="titanium-mm-more-plugin-features" aria-label="<?php esc_attr_e( 'Plugin highlights', 'titanium-mail-smtp' ); ?>">
							<?php foreach ( $plugin['features'] as $feature ) : ?>
								<li><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>

						<div class="titanium-mm-more-plugin-actions">
							<a
								class="titanium-mm-more-plugin-button"
								href="<?php echo esc_url( $plugin['url'] ); ?>"
								target="_blank"
								rel="noopener noreferrer"
							>
								<?php esc_html_e( 'View Plugin', 'titanium-mail-smtp' ); ?>
							</a>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Returns the eight companion-plugin cards shown by Mail SMTP.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_plugins() {
		return array(
			array(
				'image'    => 'advanced-user-roles.webp',
				'accent'   => 'teal',
				'kicker'   => __( 'Roles & access', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium User Role Manager, Capabilities & Access Control', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Visual role and capability management', 'titanium-mail-smtp' ),
					__( 'Create, clone and compare WordPress roles', 'titanium-mail-smtp' ),
					__( 'Multiple roles and Smart Rules', 'titanium-mail-smtp' ),
					__( 'Role and login-based content control', 'titanium-mail-smtp' ),
					__( 'User filters and admin access controls', 'titanium-mail-smtp' ),
					__( 'Import, export and safety backups', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/titanium-user-role-manager/',
			),
			array(
				'image'    => 'advanced-menu-rules.webp',
				'accent'   => 'violet',
				'kicker'   => __( 'Menu visibility', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Nav Menu Roles & Visibility Rules', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Server-side menu visibility — no CSS hiding', 'titanium-mail-smtp' ),
					__( 'Logged-in, logged-out and WordPress role rules', 'titanium-mail-smtp' ),
					__( 'Page and post location targeting', 'titanium-mail-smtp' ),
					__( 'Advanced AND / OR condition groups in Pro', 'titanium-mail-smtp' ),
					__( 'Membership plugin visibility rules in Pro', 'titanium-mail-smtp' ),
					__( 'Linked-page Access Protection and denied actions in Pro', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/advanced-menu-rules/',
			),
			array(
				'image'    => 'titanium-webp-optimizer.webp',
				'accent'   => 'purple',
				'kicker'   => __( 'Image optimization', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Unlimited WebP Optimizer', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Unlimited local WebP conversion', 'titanium-mail-smtp' ),
					__( 'Automatic conversion for new uploads', 'titanium-mail-smtp' ),
					__( '1 Click optimization and background queues', 'titanium-mail-smtp' ),
					__( 'Media Library status database and refresh tools', 'titanium-mail-smtp' ),
					__( 'Diagnostics and unregistered uploads management', 'titanium-mail-smtp' ),
					__( 'AVIF and Website Optimization suite in Pro', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/webp-optimizer/',
			),
			array(
				'image'    => 'titanium-secure-downloads.webp',
				'accent'   => 'cyan',
				'kicker'   => __( 'Downloads & redirects', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Secure Downloads & Link Redirects', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Destination URLs hidden from button HTML', 'titanium-mail-smtp' ),
					__( 'Unlimited downloads and redirects', 'titanium-mail-smtp' ),
					__( 'Complete Button Studio with live preview', 'titanium-mail-smtp' ),
					__( 'Local file delivery and sharing-link conversion', 'titanium-mail-smtp' ),
					__( 'Conditional access, passwords, Turnstile and Terms in Pro', 'titanium-mail-smtp' ),
					__( 'Detailed history and rolling statistics in Pro', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/titanium-secure-downloads/',
			),
			array(
				'image'    => 'titanium-service-zones.webp',
				'accent'   => 'blue',
				'kicker'   => __( 'Selective maintenance', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Service Zones – Maintenance Mode, Coming Soon & Page Control', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Three independent Service Zones in Free', 'titanium-mail-smtp' ),
					__( 'WordPress Page, exact path and wildcard targeting', 'titanium-mail-smtp' ),
					__( 'Service Notice or HTTP 503 only where needed', 'titanium-mail-smtp' ),
					__( 'Impact Preview, Safety Check and conflict detection', 'titanium-mail-smtp' ),
					__( 'Optional public Service Status page and JSON endpoint', 'titanium-mail-smtp' ),
					__( 'Scheduling, countdowns and advanced targeting in Pro', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/titanium-service-zones/',
			),
			array(
				'image'    => 'titanium-error-intelligence.webp',
				'accent'   => 'orange',
				'kicker'   => __( 'PHP diagnostics', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Error Intelligence – PHP Error Monitor & Diagnostics', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Grouped critical errors with seven-day intelligence', 'titanium-mail-smtp' ),
					__( 'Spike, periodic, burst and persistence detection', 'titanium-mail-smtp' ),
					__( 'Privacy-reduced Request Impact Map', 'titanium-mail-smtp' ),
					__( 'Version-aware source lifecycle tracking', 'titanium-mail-smtp' ),
					__( 'Monitoring self-test and live wp-admin alerts', 'titanium-mail-smtp' ),
					__( 'Local log viewer, file tools and private log location', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/titanium-error-intelligence/',
			),
			array(
				'image'    => 'titanium-compatibility-control.webp',
				'accent'   => 'green',
				'kicker'   => __( 'Plugin compatibility', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Compatibility Control – Rollback, Download & Update History', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'WordPress and PHP compatibility metadata on Plugins', 'titanium-mail-smtp' ),
					__( 'Detailed installed-plugin inventory', 'titanium-mail-smtp' ),
					__( 'WordPress.org repository health signals', 'titanium-mail-smtp' ),
					__( 'Local plugin Update History', 'titanium-mail-smtp' ),
					__( 'Official WordPress.org rollback tools', 'titanium-mail-smtp' ),
					__( 'Download installed-version ZIPs plus Site Health checks', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/titanium-compatibility-control/',
			),
			array(
				'image'    => 'titanium-site-watch.webp',
				'accent'   => 'sitewatch',
				'kicker'   => __( 'Website monitoring', 'titanium-mail-smtp' ),
				'title'    => __( 'Titanium Site Watch – Website Monitoring, Downtime & Ecommerce Health Alerts', 'titanium-mail-smtp' ),
				'features' => array(
					__( 'Local database, maintenance, AJAX and SSL checks', 'titanium-mail-smtp' ),
					__( 'External uptime monitoring when connected', 'titanium-mail-smtp' ),
					__( 'Logged-in protected-page verification', 'titanium-mail-smtp' ),
					__( 'Critical Content text and Element ID checks', 'titanium-mail-smtp' ),
					__( 'Dedicated 11-check WooCommerce Health diagnostics', 'titanium-mail-smtp' ),
					__( 'Email, Telegram and Discord incident alerts', 'titanium-mail-smtp' ),
				),
				'url'      => 'https://adminplugins.com/titanium-site-watch/',
			),
		);
	}
}
