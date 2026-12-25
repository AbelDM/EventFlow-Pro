<?php
/**
 * Base class for EventFlow Pro modular addons.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AbstractModule implements ModuleInterface {

	protected Plugin $plugin;
	protected Options $options;

	/**
	 * @param Plugin  $plugin  Main plugin orchestrator.
	 * @param Options $options Options repository.
	 */
	public function __construct( Plugin $plugin, Options $options ) {
		$this->plugin  = $plugin;
		$this->options = $options;
	}

	/**
	 * Optional list of required module IDs or external plugins (e.g. 'plugin:woocommerce').
	 *
	 * @return array<int, string>
	 */
	public function get_dependencies(): array {
		return array();
	}
}
