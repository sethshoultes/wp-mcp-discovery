<?php
/**
 * Tool registry — the catalog returned by tools/list and the dispatch table
 * for tools/call. Auto-registers list/get/search tools per opted-in post type.
 * Plugin authors can register custom tools via the
 * `wp_mcp_discovery_register_tools` filter.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tool_Registry {

	public static function init() {}

	/**
	 * Build the tool catalog.
	 *
	 * @return array<string,array> name => [description, inputSchema, handler]
	 */
	public static function get_tools(): array {
		$tools = array();

		foreach ( Settings::get( 'enabled_post_types' ) ?: array() as $post_type ) {
			$pto = get_post_type_object( $post_type );
			if ( ! $pto || empty( $pto->public ) ) {
				continue;
			}
			$label = $pto->labels->name ?? $post_type;

			$tools[ "list_{$post_type}" ] = array(
				'description'  => sprintf( 'List published %s with public-safe summaries (id, title, slug, url, excerpt, date, taxonomies).', strtolower( $label ) ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
						'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
						'search' => array( 'type' => 'string', 'description' => 'Optional search query' ),
					),
				),
				'handler'      => array( __CLASS__, 'handle_list' ),
				'context'      => array( 'post_type' => $post_type ),
			);

			$tools[ "get_{$post_type}" ] = array(
				'description'  => sprintf( 'Get a single %s by id or slug, including full body content.', strtolower( $label ) ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'   => array( 'type' => 'integer', 'description' => 'Numeric post id' ),
						'slug' => array( 'type' => 'string', 'description' => 'URL slug (post_name)' ),
					),
				),
				'handler'      => array( __CLASS__, 'handle_get' ),
				'context'      => array( 'post_type' => $post_type ),
			);
		}

		// Cross-post-type search if anything is enabled.
		$enabled = Settings::get( 'enabled_post_types' ) ?: array();
		if ( ! empty( $enabled ) ) {
			$tools['search'] = array(
				'description'  => 'Search across all opted-in public post types. Returns top matches with citation URLs.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'query'  => array( 'type' => 'string', 'description' => 'Search query (required)' ),
						'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 25, 'default' => 5 ),
					),
					'required'   => array( 'query' ),
				),
				'handler'      => array( __CLASS__, 'handle_search' ),
			);
		}

		// Plugin authors can append/override.
		$tools = (array) apply_filters( 'wp_mcp_discovery_register_tools', $tools );

		return $tools;
	}

	/* ---------------- handlers ---------------- */

	public static function handle_list( array $args, array $context ) {
		$post_type = $context['post_type'] ?? 'post';
		if ( ! Settings::is_post_type_enabled( $post_type ) ) {
			return array( 'error' => 'post_type_not_enabled' );
		}

		$query_args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 50, (int) ( $args['limit'] ?? 10 ) ) ),
			'offset'         => max( 0, (int) ( $args['offset'] ?? 0 ) ),
			'has_password'   => false,
			'meta_query'     => array(
				array(
					'key'     => '_wp_mcp_discovery_excluded',
					'compare' => 'NOT EXISTS',
				),
			),
		);
		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		$query = new \WP_Query( $query_args );
		$out   = array();
		foreach ( $query->posts as $post ) {
			$formatted = Formatter::public_post( $post );
			if ( ! empty( $formatted ) ) {
				$out[] = $formatted;
			}
		}
		return array(
			'items' => $out,
			'total' => (int) $query->found_posts,
		);
	}

	public static function handle_get( array $args, array $context ) {
		$post_type = $context['post_type'] ?? 'post';
		if ( ! Settings::is_post_type_enabled( $post_type ) ) {
			return array( 'error' => 'post_type_not_enabled' );
		}

		$post = null;
		if ( ! empty( $args['id'] ) ) {
			$post = get_post( (int) $args['id'] );
		} elseif ( ! empty( $args['slug'] ) ) {
			$matches = get_posts(
				array(
					'name'           => sanitize_title( (string) $args['slug'] ),
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
				)
			);
			$post = $matches[0] ?? null;
		}

		if ( ! $post || $post->post_type !== $post_type ) {
			return array( 'error' => 'not_found' );
		}
		if ( get_post_meta( $post->ID, '_wp_mcp_discovery_excluded', true ) ) {
			return array( 'error' => 'not_found' );
		}

		$formatted = Formatter::public_post_with_content( $post );
		if ( empty( $formatted ) ) {
			return array( 'error' => 'not_found' );
		}
		return $formatted;
	}

	public static function handle_search( array $args, array $context = array() ) {
		$query_text = sanitize_text_field( (string) ( $args['query'] ?? '' ) );
		if ( '' === $query_text ) {
			return array( 'error' => 'query_required' );
		}
		$post_types = Settings::get( 'enabled_post_types' ) ?: array();
		if ( empty( $post_types ) ) {
			return array( 'items' => array(), 'total' => 0 );
		}

		$query = new \WP_Query(
			array(
				's'              => $query_text,
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, min( 25, (int) ( $args['limit'] ?? 5 ) ) ),
				'has_password'   => false,
				'meta_query'     => array(
					array(
						'key'     => '_wp_mcp_discovery_excluded',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$out = array();
		foreach ( $query->posts as $post ) {
			$formatted = Formatter::public_post( $post );
			if ( ! empty( $formatted ) ) {
				$out[] = $formatted;
			}
		}
		return array(
			'items' => $out,
			'total' => (int) $query->found_posts,
			'query' => $query_text,
		);
	}
}
