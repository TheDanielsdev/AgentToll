<?php
/**
 * Plugin Name:       AgentToll
 * Plugin URI:        https://github.com/TheDanielsdev/AgentToll
 * Description:       HTTP 402 micropayment middleware for WordPress. Detects AI crawlers, blocks free scraping, and requires a payment token before serving post content.
 * Version:           0.3.1-beta
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            AgentToll contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agenttoll
 *
 * @package AgentToll
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'AGENTTOLL_VERSION' ) || defined( 'AGENTTOLL_DIR' ) ) {
	if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		if ( ! function_exists( 'deactivate_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( 'agenttoll-wp/agenttoll-wp.php', true );
		}
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-info is-dismissible"><p>'
					. esc_html__( 'AgentToll deactivated the legacy "AgentToll WP" (agenttoll-wp) plugin entry. You may safely delete the old agenttoll-wp folder.', 'agenttoll' )
					. '</p></div>';
			}
		);
	}
	return;
}

define( 'AGENTTOLL_VERSION', '0.3.1-beta' );
define( 'AGENTTOLL_DB_VERSION', '0.3.1-beta.1' );
define( 'AGENTTOLL_FILE', __FILE__ );
define( 'AGENTTOLL_DIR', plugin_dir_path( __FILE__ ) );

if ( PHP_VERSION_ID < 80100 ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>'
				. esc_html__( 'AgentToll requires PHP 8.1 or newer.', 'agenttoll' )
				. '</p></div>';
		}
	);
	return;
}

require_once AGENTTOLL_DIR . 'includes/class-settings.php';
require_once AGENTTOLL_DIR . 'includes/class-settlement-adapter.php';
require_once AGENTTOLL_DIR . 'includes/class-logger.php';
require_once AGENTTOLL_DIR . 'includes/class-payments.php';
require_once AGENTTOLL_DIR . 'includes/class-payment-verifier.php';
require_once AGENTTOLL_DIR . 'includes/class-interceptor.php';

if ( is_admin() ) {
	require_once AGENTTOLL_DIR . 'includes/class-admin.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once AGENTTOLL_DIR . 'includes/class-cli.php';
}

/**
 * Plugin orchestrator.
 */
final class AgentToll_Plugin {

	/**
	 * Boot the plugin hooks and services.
	 */
	public static function boot(): void {
		self::maybe_upgrade();

		$logger   = new AgentToll_Logger();
		$payments = new AgentToll_Payments();
		$verifier = new AgentToll_Payment_Verifier( $payments );

		$verifier->register();
		( new AgentToll_Interceptor( $verifier, $logger ) )->register();

		add_action( 'agenttoll_reconcile_pending', array( $verifier, 'reconcile_pending' ) );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'agenttoll_reconcile_pending' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'agenttoll_reconcile_pending' );
		}

		add_action( 'update_option_' . AgentToll_Settings::OPTION, array( AgentToll_Settings::class, 'flush_cache' ) );

		if ( is_admin() ) {
			( new AgentToll_Admin( $logger, $payments ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'AgentToll_CLI' ) ) {
			AgentToll_CLI::register();
		}
	}

	/**
	 * Install default options and database tables on activation.
	 */
	public static function activate(): void {
		AgentToll_Settings::install_defaults();
		AgentToll_Logger::install();
		AgentToll_Payments::install();
		update_option( 'agenttoll_db_version', AGENTTOLL_DB_VERSION );
	}

	/**
	 * Run database schema upgrades when DB version changes.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'agenttoll_db_version' ) !== AGENTTOLL_DB_VERSION ) {
			AgentToll_Logger::install();
			AgentToll_Payments::install();
			AgentToll_Settings::migrate_on_upgrade();
			update_option( 'agenttoll_db_version', AGENTTOLL_DB_VERSION );
		}
	}
}

add_action( 'plugins_loaded', array( 'AgentToll_Plugin', 'boot' ) );
register_activation_hook( __FILE__, array( 'AgentToll_Plugin', 'activate' ) );
