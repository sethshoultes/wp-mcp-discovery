<?php
/**
 * Per-IP rate limiter for the public MCP endpoint.
 *
 * Calibrated for AI client traffic shape: shared egress, dozens of legitimate
 * connection attempts per IP per hour. Defaults to 60/hr, configurable in
 * settings.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rate_Limiter {

	const TRANSIENT_PREFIX = 'wpmcpd_rl_';

	public static function check( string $key_suffix = 'mcp' ): bool {
		$limit = Settings::rate_limit_per_hour();
		if ( $limit <= 0 ) {
			return true;
		}
		$ip       = self::get_client_ip();
		$key      = self::TRANSIENT_PREFIX . $key_suffix . '_' . md5( $ip );
		$attempts = (int) get_transient( $key );
		if ( $attempts >= $limit ) {
			return false;
		}
		set_transient( $key, $attempts + 1, HOUR_IN_SECONDS );
		return true;
	}

	public static function get_client_ip(): string {
		$candidates = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'REMOTE_ADDR',
		);
		foreach ( $candidates as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				if ( strpos( $value, ',' ) !== false ) {
					$value = trim( explode( ',', $value )[0] );
				}
				if ( filter_var( $value, FILTER_VALIDATE_IP ) ) {
					return $value;
				}
			}
		}
		return '0.0.0.0';
	}
}
