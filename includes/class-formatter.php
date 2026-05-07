<?php
/**
 * Public-safe formatters for WP_Post objects.
 *
 * Per the formatters-as-security-surface principle: this class returns ONLY
 * fields that are safe for public consumption. The wall lives in the data
 * source (only published posts) and the field whitelist (no admin meta).
 * There is no flag to flip — the formatter literally cannot return admin
 * fields because it never reads them.
 *
 * @package WP_MCP_Discovery
 */

namespace WP_MCP_Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Formatter {

	/**
	 * Convert a WP_Post into a public-safe array.
	 *
	 * @param \WP_Post $post Published post.
	 * @return array
	 */
	public static function public_post( \WP_Post $post ): array {
		// Refuse to format anything not publicly published.
		if ( 'publish' !== $post->post_status ) {
			return array();
		}
		if ( ! empty( $post->post_password ) ) {
			return array();
		}

		$out = array(
			'id'             => (int) $post->ID,
			'type'           => $post->post_type,
			'title'          => get_the_title( $post ),
			'slug'           => $post->post_name,
			'url'            => get_permalink( $post ),
			'excerpt'        => self::clean_excerpt( $post ),
			'date_published' => mysql2date( 'c', $post->post_date_gmt ),
			'date_modified'  => mysql2date( 'c', $post->post_modified_gmt ),
			'featured_image' => self::featured_image_url( $post ),
			'taxonomies'     => self::public_taxonomies( $post ),
		);

		// Allow per-post-type override / enrichment.
		$out = apply_filters( 'wp_mcp_discovery_formatter', $out, $post );
		$out = apply_filters( 'wp_mcp_discovery_formatter_' . $post->post_type, $out, $post );

		return $out;
	}

	/**
	 * Same as public_post but includes the full content for "get" tools.
	 */
	public static function public_post_with_content( \WP_Post $post ): array {
		$base = self::public_post( $post );
		if ( empty( $base ) ) {
			return array();
		}
		$base['content_html']     = apply_filters( 'the_content', $post->post_content );
		$base['content_markdown'] = self::content_as_markdown( $post );
		return $base;
	}

	private static function clean_excerpt( \WP_Post $post ): string {
		$excerpt = $post->post_excerpt;
		if ( empty( $excerpt ) ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '…' );
		}
		return wp_strip_all_tags( $excerpt );
	}

	private static function featured_image_url( \WP_Post $post ): ?string {
		$thumb_id = (int) get_post_thumbnail_id( $post );
		if ( $thumb_id <= 0 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $thumb_id, 'large' );
		return $src ? $src[0] : null;
	}

	private static function public_taxonomies( \WP_Post $post ): array {
		$out  = array();
		$taxs = get_object_taxonomies( $post->post_type, 'objects' );
		foreach ( $taxs as $tax_name => $tax ) {
			if ( empty( $tax->public ) ) {
				continue;
			}
			$terms = wp_get_post_terms( $post->ID, $tax_name, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				$out[ $tax_name ] = $terms;
			}
		}
		return $out;
	}

	private static function content_as_markdown( \WP_Post $post ): string {
		// Lightweight HTML → Markdown-ish for AI consumption.
		// Keep simple; the goal is text fidelity, not perfect markdown.
		$html = apply_filters( 'the_content', $post->post_content );
		$html = preg_replace( '#<h1[^>]*>(.*?)</h1>#is', "# $1\n\n", $html );
		$html = preg_replace( '#<h2[^>]*>(.*?)</h2>#is', "## $1\n\n", $html );
		$html = preg_replace( '#<h3[^>]*>(.*?)</h3>#is', "### $1\n\n", $html );
		$html = preg_replace( '#<h4[^>]*>(.*?)</h4>#is', "#### $1\n\n", $html );
		$html = preg_replace( '#<p[^>]*>(.*?)</p>#is', "$1\n\n", $html );
		$html = preg_replace( '#<li[^>]*>(.*?)</li>#is', "- $1\n", $html );
		$html = preg_replace( '#<(?:ul|ol)[^>]*>(.*?)</(?:ul|ol)>#is', "$1\n", $html );
		$html = preg_replace( '#<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '[$2]($1)', $html );
		$html = preg_replace( '#<strong[^>]*>(.*?)</strong>#is', '**$1**', $html );
		$html = preg_replace( '#<em[^>]*>(.*?)</em>#is', '*$1*', $html );
		$html = preg_replace( '#<code[^>]*>(.*?)</code>#is', '`$1`', $html );
		$html = wp_strip_all_tags( $html );
		$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$html = preg_replace( "/\n{3,}/", "\n\n", $html );
		return trim( $html );
	}
}
