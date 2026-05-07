<?php
/**
 * Settings access — single source of truth for stored config.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	const DEFAULTS = array(
		'enabled'             => false,
		'enabled_post_types'  => array(),
		'rate_limit_per_hour' => 60,
	);

	public static function init() {
		// Reserved for future settings-related hooks (cache invalidation, etc.).
	}

	public static function get_all(): array {
		$stored = get_option( WP_MCP_DISCOVERY_OPTION_KEY, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::DEFAULTS );
	}

	public static function get( string $key ) {
		$all = self::get_all();
		return $all[ $key ] ?? null;
	}

	public static function update( array $patch ): bool {
		$current = self::get_all();
		$next    = array_merge( $current, $patch );

		// Coerce types defensively.
		$next['enabled']             = (bool) $next['enabled'];
		$next['enabled_post_types']  = array_values( array_filter( array_map( 'sanitize_key', (array) $next['enabled_post_types'] ) ) );
		$next['rate_limit_per_hour'] = max( 0, (int) $next['rate_limit_per_hour'] );

		return update_option( WP_MCP_DISCOVERY_OPTION_KEY, $next );
	}

	public static function is_enabled(): bool {
		return (bool) self::get( 'enabled' );
	}

	public static function is_post_type_enabled( string $post_type ): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}
		$enabled = self::get( 'enabled_post_types' );
		return in_array( $post_type, (array) $enabled, true );
	}

	public static function rate_limit_per_hour(): int {
		return (int) self::get( 'rate_limit_per_hour' );
	}
}
