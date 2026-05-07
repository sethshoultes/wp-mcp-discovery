<?php
/**
 * Serves /.well-known/mcp.json so AI agents can discover the MCP endpoint
 * without being told the URL out of band.
 *
 * When discovery is OFF, returns 404 (never leaks the endpoint's existence).
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Discovery_File {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 1 );
	}

	public static function add_rewrite_rule() {
		add_rewrite_rule(
			'^\.well-known/mcp\.json$',
			'index.php?wp_mcp_discovery_well_known=1',
			'top'
		);
	}

	public static function add_query_var( $vars ) {
		$vars[] = 'wp_mcp_discovery_well_known';
		return $vars;
	}

	public static function maybe_serve() {
		if ( ! get_query_var( 'wp_mcp_discovery_well_known' ) ) {
			return;
		}

		// Discovery is OFF → 404. Don't leak that the surface exists.
		if ( ! Settings::is_enabled() ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}

		$payload = array(
			'name'        => apply_filters( 'wp_mcp_discovery_server_name', get_bloginfo( 'name' ) ),
			'description' => apply_filters( 'wp_mcp_discovery_server_description', get_bloginfo( 'description' ) ),
			'protocol'    => 'mcp',
			'version'     => MCP_Server::PROTOCOL_VERSION,
			'endpoints'   => array(
				'public' => rest_url( REST_Controller::NAMESPACE_V1 . '/mcp' ),
			),
			'auth_required' => false,
			'transport'     => 'http',
			'site'          => home_url( '/' ),
		);

		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'Access-Control-Allow-Origin: *' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}
}
