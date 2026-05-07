<?php
/**
 * Serves /llms.txt — a markdown index that AI clients consume to learn about
 * the site, its MCP endpoint, and the public content available.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LLMs_Txt {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 1 );
	}

	public static function add_rewrite_rule() {
		add_rewrite_rule(
			'^llms\.txt$',
			'index.php?wp_mcp_discovery_llms_txt=1',
			'top'
		);
	}

	public static function add_query_var( $vars ) {
		$vars[] = 'wp_mcp_discovery_llms_txt';
		return $vars;
	}

	public static function maybe_serve() {
		if ( ! get_query_var( 'wp_mcp_discovery_llms_txt' ) ) {
			return;
		}
		if ( ! Settings::is_enabled() ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}

		$lines = self::build_lines();

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'Access-Control-Allow-Origin: *' );
		echo implode( "\n", $lines );
		exit;
	}

	private static function build_lines(): array {
		$site_name = get_bloginfo( 'name' );
		$site_desc = get_bloginfo( 'description' );
		$home      = home_url( '/' );
		$endpoint  = rest_url( REST_Controller::NAMESPACE_V1 . '/mcp' );
		$discovery = home_url( '/.well-known/mcp.json' );

		$lines   = array();
		$lines[] = '# ' . $site_name;
		$lines[] = '';
		if ( ! empty( $site_desc ) ) {
			$lines[] = '> ' . $site_desc;
			$lines[] = '';
		}
		$lines[] = $home;
		$lines[] = '';
		$lines[] = '## MCP server';
		$lines[] = '';
		$lines[] = '- Endpoint: ' . $endpoint;
		$lines[] = '- Discovery: ' . $discovery;
		$lines[] = '- Protocol: Model Context Protocol (Streamable HTTP), version ' . MCP_Server::PROTOCOL_VERSION;
		$lines[] = '- Auth: none (public surface)';
		$lines[] = '';

		$tools = Tool_Registry::get_tools();
		if ( ! empty( $tools ) ) {
			$lines[] = '## Available tools';
			$lines[] = '';
			foreach ( $tools as $name => $spec ) {
				$lines[] = '- `' . $name . '` — ' . ( $spec['description'] ?? '' );
			}
			$lines[] = '';
		}

		$enabled_post_types = Settings::get( 'enabled_post_types' ) ?: array();
		if ( ! empty( $enabled_post_types ) ) {
			$lines[] = '## Public content';
			$lines[] = '';
			foreach ( $enabled_post_types as $post_type ) {
				$pto = get_post_type_object( $post_type );
				if ( ! $pto ) {
					continue;
				}
				$archive = get_post_type_archive_link( $post_type );
				$label   = $pto->labels->name ?? $post_type;
				if ( $archive ) {
					$lines[] = '- ' . $label . ' archive: ' . $archive;
				} else {
					$lines[] = '- ' . $label . ' (no archive page)';
				}
			}
			$lines[] = '';
		}

		$lines[] = '## Citation';
		$lines[] = '';
		$lines[] = 'Cite results by their `url` field. Content is open for indexing and citation; original URLs are canonical.';
		$lines[] = '';

		return $lines;
	}
}
