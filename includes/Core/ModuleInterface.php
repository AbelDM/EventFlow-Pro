<?php
/**
 * Contract for all EventFlow Pro internal modular addons.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ModuleInterface {

	/**
	 * Unique module identifier (e.g., 'view_fullcal', 'tickets_wc', 'rsvp').
	 */
	public function get_id(): string;

	/**
	 * Human-readable module name.
	 */
	public function get_name(): string;

	/**
	 * Short description shown in the Modules admin panel.
	 */
	public function get_description(): string;

	/**
	 * Module category slug: views | ticketing | rsvp | community | content | ai.
	 */
	public function get_category(): string;

	/**
	 * Boot the module hooks and services.
	 */
	public function boot(): void;
}
