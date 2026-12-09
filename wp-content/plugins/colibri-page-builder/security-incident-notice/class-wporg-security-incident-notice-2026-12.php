<?php
/**
 * Security incident notice: compromised remote notification feeds (December 2026).
 *
 * Self-contained drop-in. It can be bundled in several plugins at the same time:
 * the class is defined once, every plugin registers itself, and a single notice
 * lists all of them.
 *
 * Usage, from the plugin's main file:
 *
 *     require_once __DIR__ . '/security-incident-notice/class-wporg-security-incident-notice-2026-12.php';
 *     WPOrg_Security_Incident_Notice_2026_12::register(
 *         'Kubio AI Page Builder',
 *         array( 'kubio_remote_notifications' ) // Transients that may hold the cached malicious message.
 *     );
 *
 * What it does:
 * - Shows an admin notice to users who can manage options.
 * - Runs read-only checks for the known indicators of compromise and, if any
 *   is found, shows an error notice that cannot be dismissed until they are gone.
 * - Deletes the registered transients only if they contain the malicious code.
 * - Otherwise shows a warning notice that each user can dismiss permanently.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPOrg_Security_Incident_Notice_2026_12' ) ) {

	final class WPOrg_Security_Incident_Notice_2026_12 {

		const DISMISS_META   = 'wporg_incident_2026_12_dismissed';
		const SCAN_TRANSIENT = 'wporg_incident_2026_12_scan';
		const AJAX_DISMISS   = 'wporg_incident_2026_12_dismiss';
		const NONCE          = 'wporg_incident_2026_12';
		const SCAN_TTL       = HOUR_IN_SECONDS;

		/** Known indicators of compromise. */
		const IOC_DOMAIN      = 'kiingxross.com';
		const IOC_PLUGIN_DIR  = 'wp-object-cache-ext';
		const IOC_MU_PATTERN  = 'class-wp-query-filter-*.php';
		const IOC_EMAIL_HOSTS = array( 'gmail.com', 'outlook.com', 'yahoo.com', 'icloud.com' );
		const IOC_EXACT_EMAIL = 'handler24@wordpress.org';

		/** @var string[] Names of the plugins that registered the notice. */
		private static $plugins = array();

		/** @var string[] Transient keys that may hold the malicious message. */
		private static $transients = array();

		/** @var bool */
		private static $booted = false;

		/**
		 * Registers a plugin as affected. Call it once per plugin, on load.
		 *
		 * @param string   $plugin_name Human-readable plugin name.
		 * @param string[] $transients  Transient keys where the plugin caches remote notifications.
		 */
		public static function register( $plugin_name, $transients = array() ) {
			self::$plugins[ $plugin_name ] = $plugin_name;
			foreach ( (array) $transients as $key ) {
				self::$transients[ $key ] = $key;
			}

			if ( self::$booted ) {
				return;
			}
			self::$booted = true;

			add_action( 'admin_init', array( __CLASS__, 'handle_request' ) );
			add_action( 'admin_notices', array( __CLASS__, 'render' ) );
			add_action( 'network_admin_notices', array( __CLASS__, 'render' ) );
			add_action( 'wp_ajax_' . self::AJAX_DISMISS, array( __CLASS__, 'ajax_dismiss' ) );
		}

		private static function user_can_see() {
			return current_user_can( 'manage_options' );
		}

		/**
		 * Handles the no-JS dismiss link and the "check again" link.
		 */
		public static function handle_request() {
			if ( empty( $_GET['wporg_incident_2026_12'] ) || ! self::user_can_see() ) {
				return;
			}
			check_admin_referer( self::NONCE );

			$action = sanitize_key( wp_unslash( $_GET['wporg_incident_2026_12'] ) );
			if ( 'dismiss' === $action ) {
				update_user_meta( get_current_user_id(), self::DISMISS_META, time() );
			} elseif ( 'rescan' === $action ) {
				delete_site_transient( self::SCAN_TRANSIENT );
			}

			wp_safe_redirect( remove_query_arg( array( 'wporg_incident_2026_12', '_wpnonce' ) ) );
			exit;
		}

		public static function ajax_dismiss() {
			check_ajax_referer( self::NONCE );
			if ( ! self::user_can_see() ) {
				wp_send_json_error( null, 403 );
			}
			update_user_meta( get_current_user_id(), self::DISMISS_META, time() );
			wp_send_json_success();
		}

		/**
		 * Read-only checks for the known indicators. Results are cached for an hour.
		 *
		 * @return array{plugin_dir:bool, mu_files:string[], users:array, cleaned:string[]}
		 */
		private static function scan() {
			$cleaned = self::clean_cached_payload();

			$cached = get_site_transient( self::SCAN_TRANSIENT );
			if ( is_array( $cached ) && empty( $cleaned ) ) {
				return $cached;
			}

			$mu_files = glob( trailingslashit( WPMU_PLUGIN_DIR ) . self::IOC_MU_PATTERN );

			$result = array(
				'plugin_dir' => is_dir( trailingslashit( WP_PLUGIN_DIR ) . self::IOC_PLUGIN_DIR ),
				'mu_files'   => $mu_files ? array_map( 'basename', $mu_files ) : array(),
				'users'      => self::find_suspicious_admins(),
				'cleaned'    => $cleaned,
			);

			set_site_transient( self::SCAN_TRANSIENT, $result, self::SCAN_TTL );
			return $result;
		}

		/**
		 * Deletes registered transients that still hold the malicious message.
		 *
		 * @return string[] Keys that were deleted.
		 */
		private static function clean_cached_payload() {
			$deleted = array();
			foreach ( self::$transients as $key ) {
				$value = get_transient( $key );
				if ( false !== $value && false !== stripos( maybe_serialize( $value ), self::IOC_DOMAIN ) ) {
					delete_transient( $key );
					$deleted[] = $key;
				}
			}
			return $deleted;
		}

		/**
		 * Finds administrators created by the malicious script.
		 *
		 * Queries the database directly, because the backdoor hides its account
		 * from WP_User_Query. The script creates users whose e-mail is the
		 * username followed by two digits at a free-mail provider.
		 *
		 * @return array<int, array{ID:int, user_login:string, user_email:string, user_registered:string}>
		 */
		private static function find_suspicious_admins() {
			global $wpdb;

			$hosts        = "'" . implode( "','", array_map( 'esc_sql', self::IOC_EMAIL_HOSTS ) ) . "'";
			$caps_pattern = $wpdb->esc_like( $wpdb->base_prefix ) . '%capabilities';

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $hosts is built from constants with esc_sql().
			$sql = $wpdb->prepare(
				"SELECT DISTINCT u.ID, u.user_login, u.user_email, u.user_registered
				FROM {$wpdb->users} u
				INNER JOIN {$wpdb->usermeta} m ON m.user_id = u.ID
				WHERE m.meta_key LIKE %s
				AND m.meta_value LIKE %s
				AND (
					(
						SUBSTRING_INDEX( u.user_email, '@', -1 ) IN ( {$hosts} )
						AND CHAR_LENGTH( u.user_login ) BETWEEN 6 AND 9
						AND SUBSTRING_INDEX( u.user_email, '@', 1 ) = CONCAT( u.user_login, RIGHT( SUBSTRING_INDEX( u.user_email, '@', 1 ), 2 ) )
						AND RIGHT( SUBSTRING_INDEX( u.user_email, '@', 1 ), 2 ) REGEXP '^[0-9][0-9]$'
					)
					OR u.user_email = %s
				)
				ORDER BY u.user_registered DESC
				LIMIT 50",
				$caps_pattern,
				'%' . $wpdb->esc_like( '"administrator"' ) . '%',
				self::IOC_EXACT_EMAIL
			);
			// phpcs:enable

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; must bypass WP_User_Query.
			$rows = $wpdb->get_results( $sql, ARRAY_A );
			return is_array( $rows ) ? $rows : array();
		}

		public static function render() {
			if ( ! self::user_can_see() || empty( self::$plugins ) ) {
				return;
			}

			$scan        = self::scan();
			$compromised = $scan['plugin_dir'] || ! empty( $scan['mu_files'] ) || ! empty( $scan['users'] );

			if ( ! $compromised && get_user_meta( get_current_user_id(), self::DISMISS_META, true ) ) {
				return;
			}

			$id          = 'wporg-incident-2026-12';
			$plugin_list = implode( ', ', self::$plugins );
			$nonce_url   = function ( $action ) {
				return wp_nonce_url( add_query_arg( 'wporg_incident_2026_12', $action ), self::NONCE );
			};
			?>
			<div id="<?php echo esc_attr( $id ); ?>" class="notice <?php echo $compromised ? 'notice-error' : 'notice-warning is-dismissible'; ?>">
				<h2 style="margin:.8em 0 .4em;">
					<?php
					echo esc_html(
						$compromised
							? 'Security alert: this site shows signs of a known attack'
							: 'Security notice: please check your site'
					);
					?>
				</h2>

				<p>
					<?php
					printf(
						esc_html( 'The service that %s used to display messages in the dashboard was compromised and delivered malicious code. If an administrator opened the dashboard while that message was cached on this site, the code ran in their browser with their permissions. The update you just installed stops these messages from running code.' ),
						'<strong>' . esc_html( $plugin_list ) . '</strong>'
					);
					?>
				</p>

				<?php if ( ! empty( $scan['cleaned'] ) ) : ?>
					<p><?php echo esc_html( 'A cached copy of the malicious message was found on this site and has been removed.' ); ?></p>
				<?php endif; ?>

				<?php if ( $compromised ) : ?>
					<p><strong><?php echo esc_html( 'We found the following on this site:' ); ?></strong></p>
					<ul style="list-style:disc;margin-left:2em;">
						<?php if ( $scan['plugin_dir'] ) : ?>
							<li>
								<?php
								printf(
									esc_html( 'The malicious plugin folder %s. Delete the whole folder; deactivating it is not enough.' ),
									'<code>wp-content/plugins/' . esc_html( self::IOC_PLUGIN_DIR ) . '/</code>'
								);
								?>
							</li>
						<?php endif; ?>
						<?php foreach ( $scan['mu_files'] as $file ) : ?>
							<li>
								<?php
								printf(
									esc_html( 'A hidden backdoor file: %s. Delete it.' ),
									'<code>wp-content/mu-plugins/' . esc_html( $file ) . '</code>'
								);
								?>
							</li>
						<?php endforeach; ?>
						<?php foreach ( $scan['users'] as $user ) : ?>
							<li>
								<?php
								printf(
									esc_html( 'Administrator account %1$s (%2$s), created %3$s. If you do not recognise it, delete it. It may not appear on the Users screen.' ),
									'<a href="' . esc_url( get_edit_user_link( (int) $user['ID'] ) ) . '"><strong>' . esc_html( $user['user_login'] ) . '</strong></a>',
									esc_html( $user['user_email'] ),
									esc_html( mysql2date( get_option( 'date_format' ), $user['user_registered'] ) )
								);
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<p><strong><?php echo esc_html( 'What the malicious code could do:' ); ?></strong></p>
				<ul style="list-style:disc;margin-left:2em;">
					<li><?php echo esc_html( 'Create new administrator accounts with random names and free e-mail addresses (Gmail, Outlook, Yahoo, iCloud).' ); ?></li>
					<li><?php echo esc_html( 'Install a fake plugin called "WP Object Cache Extension" (folder wp-object-cache-ext) that creates a hidden administrator.' ); ?></li>
					<li><?php echo esc_html( 'Add a file to wp-content/mu-plugins/ that hides that administrator from the Users screen and from some security plugins.' ); ?></li>
					<li><?php echo esc_html( 'Send the new usernames, passwords and your login address, including custom login addresses, to the attackers.' ); ?></li>
				</ul>

				<p><strong><?php echo esc_html( 'What to do now:' ); ?></strong></p>
				<ol style="margin-left:2em;">
					<li><?php echo esc_html( 'Review all administrator accounts and delete any you do not recognise.' ); ?></li>
					<li><?php echo esc_html( 'Using FTP or your hosting file manager, delete wp-content/plugins/wp-object-cache-ext/ and any wp-content/mu-plugins/class-wp-query-filter-*.php file, if present.' ); ?></li>
					<li><?php echo esc_html( 'Change the passwords of all administrators and replace the security keys (salts) in wp-config.php, so that every session is logged out.' ); ?></li>
					<li><?php echo esc_html( 'If you found any of the above, ask your hosting provider or a security professional to review the site, as the attackers had administrator access.' ); ?></li>
				</ol>

				<details style="margin:0 0 1em;">
					<summary><?php echo esc_html( 'Technical details' ); ?></summary>
					<ul style="list-style:disc;margin-left:2em;">
						<li><?php echo esc_html( 'Attacker domain: ' . self::IOC_DOMAIN ); ?></li>
						<li><?php echo esc_html( 'Access log: requests to /wp-admin/x from an administrator, followed within seconds by user-new.php, plugin-install.php?tab=upload, update.php?action=upload-plugin and /wp-content/plugins/wp-object-cache-ext/cache-rebuild.php.' ); ?></li>
						<li><?php echo esc_html( 'Suspicious administrators: e-mail is the username followed by two digits, first name equals the username, empty last name.' ); ?></li>
					</ul>
				</details>

				<p>
					<?php if ( $compromised ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( $nonce_url( 'rescan' ) ); ?>"><?php echo esc_html( 'I have cleaned the site, check again' ); ?></a>
						<span style="margin-left:.5em;"><?php echo esc_html( 'This notice stays until the items above are gone.' ); ?></span>
					<?php else : ?>
						<?php echo esc_html( 'No signs of this attack were found automatically, but please follow the steps above to be sure.' ); ?>
						<a href="<?php echo esc_url( $nonce_url( 'dismiss' ) ); ?>"><?php echo esc_html( 'Dismiss this notice' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
			<?php if ( ! $compromised ) : ?>
				<script>
					( function () {
						var notice = document.getElementById( <?php echo wp_json_encode( $id ); ?> );
						if ( ! notice ) { return; }
						notice.addEventListener( 'click', function ( e ) {
							if ( ! e.target.closest( '.notice-dismiss' ) ) { return; }
							var body = new URLSearchParams( {
								action: <?php echo wp_json_encode( self::AJAX_DISMISS ); ?>,
								_ajax_nonce: <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>
							} );
							fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: body } );
						} );
					} )();
				</script>
			<?php endif; ?>
			<?php
		}
	}
}
