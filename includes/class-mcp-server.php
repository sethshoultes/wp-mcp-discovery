<?php
/**
 * MCP server — JSON-RPC 2.0 dispatcher.
 *
 * Implements initialize, tools/list, tools/call, ping, and notifications/*.
 * Stateless. No auth. The public surface.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_Server {

	const PROTOCOL_VERSION = '2025-03-26';

	public static function handle( $body ) {
		// Batch
		if ( is_array( $body ) && isset( $body[0] ) ) {
			$out = array();
			foreach ( $body as $req ) {
				$resp = self::dispatch( $req );
				if ( null !== $resp ) {
					$out[] = $resp;
				}
			}
			return $out;
		}
		return self::dispatch( $body );
	}

	private static function dispatch( $req ) {
		if ( ! is_array( $req ) || empty( $req['method'] ) ) {
			return self::error( $req['id'] ?? null, -32600, 'Invalid Request' );
		}
		$id     = $req['id'] ?? null;
		$method = (string) $req['method'];
		$params = (array) ( $req['params'] ?? array() );

		switch ( $method ) {
			case 'initialize':
				return self::result(
					$id,
					array(
						'protocolVersion' => self::PROTOCOL_VERSION,
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array(
							'name'    => apply_filters( 'wp_mcp_discovery_server_name', get_bloginfo( 'name' ) ),
							'version' => WP_MCP_DISCOVERY_VERSION,
						),
						'instructions'    => apply_filters(
							'wp_mcp_discovery_server_instructions',
							sprintf( 'Public MCP server for %s. Use search and get_<post_type> tools to read public content. Cite results by their url field.', get_bloginfo( 'name' ) )
						),
					)
				);

			case 'notifications/initialized':
			case 'notifications/cancelled':
			case 'notifications/progress':
				return null;

			case 'tools/list':
				$tools = Tool_Registry::get_tools();
				$out   = array();
				foreach ( $tools as $name => $spec ) {
					$out[] = array(
						'name'        => $name,
						'description' => (string) ( $spec['description'] ?? '' ),
						'inputSchema' => $spec['input_schema'] ?? array( 'type' => 'object' ),
					);
				}
				return self::result( $id, array( 'tools' => $out ) );

			case 'tools/call':
				$tools = Tool_Registry::get_tools();
				$name  = (string) ( $params['name'] ?? '' );
				$args  = (array) ( $params['arguments'] ?? array() );
				if ( ! isset( $tools[ $name ] ) ) {
					return self::error( $id, -32601, "Unknown tool: {$name}" );
				}
				$spec    = $tools[ $name ];
				$context = (array) ( $spec['context'] ?? array() );
				$handler = $spec['handler'] ?? null;
				if ( ! is_callable( $handler ) ) {
					return self::error( $id, -32603, "Tool handler not callable for {$name}" );
				}
				try {
					$out = call_user_func( $handler, $args, $context );
					do_action( 'wp_mcp_discovery_tool_invoked', $name, $args, $out );
					return self::result(
						$id,
						array(
							'content' => array(
								array(
									'type' => 'text',
									'text' => self::format_text( $name, $out ),
								),
							),
							'isError' => isset( $out['error'] ),
						)
					);
				} catch ( \Throwable $e ) {
					return self::result(
						$id,
						array(
							'isError' => true,
							'content' => array(
								array(
									'type' => 'text',
									'text' => 'Tool execution failed: ' . $e->getMessage(),
								),
							),
						)
					);
				}

			case 'ping':
				return self::result( $id, new \stdClass() );

			default:
				return self::error( $id, -32601, "Method not found: {$method}" );
		}
	}

	private static function format_text( string $tool_name, $out ): string {
		if ( isset( $out['error'] ) ) {
			return 'Error: ' . $out['error'];
		}
		return wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	private static function result( $id, $result ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	private static function error( $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}
}
