<?php
/**
 * REST namespace registration. The single MCP entry point.
 *
 * POST /wp-json/wp-mcp-discovery/v1/mcp — JSON-RPC 2.0
 *  GET /wp-json/wp-mcp-discovery/v1/mcp — service info
 *
 * Public, no auth. Per-IP rate-limited. CORS-open.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class REST_Controller {

	const NAMESPACE_V1 = 'wp-mcp-discovery/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'maybe_send_cors' ), 10, 4 );
	}

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/mcp',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_get' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_post' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	public static function handle_get( \WP_REST_Request $request ) {
		if ( ! Settings::is_enabled() ) {
			return new \WP_Error( 'discovery_disabled', 'Agent discovery is not enabled on this site.', array( 'status' => 404 ) );
		}
		$tools = Tool_Registry::get_tools();
		return rest_ensure_response(
			array(
				'service'         => apply_filters( 'wp_mcp_discovery_server_name', get_bloginfo( 'name' ) ),
				'site'            => home_url( '/' ),
				'protocol'        => 'Model Context Protocol (Streamable HTTP)',
				'protocolVersion' => MCP_Server::PROTOCOL_VERSION,
				'endpoint'        => rest_url( self::NAMESPACE_V1 . '/mcp' ),
				'tools'           => array_keys( $tools ),
				'auth_required'   => false,
			)
		);
	}

	public static function handle_post( \WP_REST_Request $request ) {
		if ( ! Settings::is_enabled() ) {
			return new \WP_Error( 'discovery_disabled', 'Agent discovery is not enabled on this site.', array( 'status' => 404 ) );
		}
		if ( ! Rate_Limiter::check( 'mcp' ) ) {
			$resp = rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => null,
					'error'   => array(
						'code'    => -32000,
						'message' => 'Too many requests. Try again in an hour.',
					),
				)
			);
			$resp->set_status( 429 );
			$resp->header( 'Retry-After', '3600' );
			return $resp;
		}
		$body = json_decode( $request->get_body(), true );
		if ( null === $body ) {
			return new \WP_Error( 'parse_error', 'Invalid JSON', array( 'status' => 400 ) );
		}
		$result = MCP_Server::handle( $body );
		if ( null === $result ) {
			$resp = rest_ensure_response( null );
			$resp->set_status( 202 );
			return $resp;
		}
		return rest_ensure_response( $result );
	}

	public static function maybe_send_cors( $served, $result, $request, $server ) {
		// Add CORS headers only for our namespace.
		$route = $request->get_route();
		if ( 0 === strpos( $route, '/' . self::NAMESPACE_V1 ) ) {
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Content-Type, Mcp-Session-Id, Mcp-Protocol-Version' );
			header( 'Access-Control-Max-Age: 86400' );
		}
		return $served;
	}
}
