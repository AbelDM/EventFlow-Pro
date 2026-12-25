<?php
/**
 * Native PSR-4 Autoloader for EventFlow Pro.
 *
 * Used automatically when Composer's vendor/autoload.php is not present.
 *
 * @package EventFlowPro
 */

declare(strict_types=1);

namespace EventFlowPro;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {

	/**
	 * Namespace prefix mapped to the base includes directory.
	 */
	private const PREFIX = 'EventFlowPro\\';

	/**
	 * Whether the autoloader has already been registered.
	 */
	private static bool $registered = false;

	/**
	 * Register the SPL autoloader.
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		spl_autoload_register( array( self::class, 'autoload' ) );
		self::$registered = true;
	}

	/**
	 * Resolve a fully qualified class name into its file path under includes/.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function autoload( string $class_name ): void {
		$prefix_length = strlen( self::PREFIX );

		if ( strncmp( self::PREFIX, $class_name, $prefix_length ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class_name, $prefix_length );
		$file           = EFP_PLUGIN_DIR . 'includes/' . str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
