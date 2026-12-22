<?php
/**
 * Platform definitions for Phase 1.
 *
 * Hardcodes the six supported platforms and exposes them through a filter
 * so future code or other plugins can register additional platforms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Platforms {

	private static ?array $platforms = null;

	/**
	 * Get all registered platforms.
	 *
	 * @return array<string, array{slug: string, display_name: string, default_label: string, icon_file: string}>
	 */
	public static function get_all(): array {
		if ( null !== self::$platforms ) {
			return self::$platforms;
		}

		$platforms = array(
			'reddit'   => array(
				'slug'          => 'reddit',
				'display_name'  => __( 'Reddit', 'aifirstsaas-community' ),
				'default_label' => __( 'Reddit discussion', 'aifirstsaas-community' ),
				'icon_file'     => 'reddit.svg',
			),
			'github'   => array(
				'slug'          => 'github',
				'display_name'  => __( 'GitHub', 'aifirstsaas-community' ),
				'default_label' => __( 'GitHub', 'aifirstsaas-community' ),
				'icon_file'     => 'github.svg',
			),
			'x'        => array(
				'slug'          => 'x',
				'display_name'  => __( 'X/Twitter', 'aifirstsaas-community' ),
				'default_label' => __( 'X/Twitter discussion', 'aifirstsaas-community' ),
				'icon_file'     => 'x.svg',
			),
			'linkedin' => array(
				'slug'          => 'linkedin',
				'display_name'  => __( 'LinkedIn', 'aifirstsaas-community' ),
				'default_label' => __( 'LinkedIn', 'aifirstsaas-community' ),
				'icon_file'     => 'linkedin.svg',
			),
			'youtube'  => array(
				'slug'          => 'youtube',
				'display_name'  => __( 'YouTube', 'aifirstsaas-community' ),
				'default_label' => __( 'YouTube', 'aifirstsaas-community' ),
				'icon_file'     => 'youtube.svg',
			),
			'discord'    => array(
				'slug'          => 'discord',
				'display_name'  => __( 'Discord', 'aifirstsaas-community' ),
				'default_label' => __( 'Discord community', 'aifirstsaas-community' ),
				'icon_file'     => 'discord.svg',
			),
			'hackernews' => array(
				'slug'          => 'hackernews',
				'display_name'  => __( 'Hacker News', 'aifirstsaas-community' ),
				'default_label' => __( 'Hacker News discussion', 'aifirstsaas-community' ),
				'icon_file'     => 'hackernews.svg',
			),
			'bluesky'    => array(
				'slug'          => 'bluesky',
				'display_name'  => __( 'Bluesky', 'aifirstsaas-community' ),
				'default_label' => __( 'Bluesky', 'aifirstsaas-community' ),
				'icon_file'     => 'bluesky.svg',
			),
			'devto'      => array(
				'slug'          => 'devto',
				'display_name'  => __( 'Dev.to', 'aifirstsaas-community' ),
				'default_label' => __( 'Dev.to article', 'aifirstsaas-community' ),
				'icon_file'     => 'devto.svg',
			),
			'web'        => array(
				'slug'          => 'web',
				'display_name'  => __( 'Web', 'aifirstsaas-community' ),
				'default_label' => __( 'Web link', 'aifirstsaas-community' ),
				'icon_file'     => 'web.svg',
			),
		);

		/** @var array<string, array> $platforms Filterable platform list. */
		self::$platforms = apply_filters( 'aifirst_community_platforms', $platforms );

		return self::$platforms;
	}

	/**
	 * Get a single platform by slug.
	 */
	public static function get( string $slug ): ?array {
		$platforms = self::get_all();
		return $platforms[ $slug ] ?? null;
	}

	/**
	 * Check if a platform slug is valid.
	 */
	public static function is_valid( string $slug ): bool {
		return isset( self::get_all()[ $slug ] );
	}

	/**
	 * Phase 1 platform slugs (community discussion links + bulk import + meta box).
	 */
	private static array $phase1_slugs = array( 'reddit', 'github', 'x', 'linkedin', 'youtube', 'discord' );

	/**
	 * Get only the original Phase 1 platforms.
	 */
	public static function get_phase1(): array {
		return array_intersect_key( self::get_all(), array_flip( self::$phase1_slugs ) );
	}

	/**
	 * Check if a slug is a valid Phase 1 platform.
	 */
	public static function is_phase1_valid( string $slug ): bool {
		return in_array( $slug, self::$phase1_slugs, true );
	}

	/**
	 * Get the default label for a platform.
	 */
	public static function get_default_label( string $slug ): string {
		$platform = self::get( $slug );
		return $platform ? $platform['default_label'] : '';
	}

	/**
	 * Load an SVG icon from the assets/icons/ directory.
	 */
	public static function get_icon_svg( string $slug ): string {
		$platform = self::get( $slug );
		if ( ! $platform ) {
			return '';
		}

		$file = AIFIRST_COMMUNITY_DIR . 'assets/icons/' . $platform['icon_file'];
		if ( ! file_exists( $file ) ) {
			return '';
		}

		return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file
	}

	/**
	 * Load an SVG icon and sanitise it for safe output.
	 */
	public static function get_icon_svg_safe( string $slug ): string {
		$svg = self::get_icon_svg( $slug );
		if ( '' === $svg ) {
			return '';
		}

		return wp_kses( $svg, self::allowed_svg_tags() );
	}

	/**
	 * Allowed HTML tags/attributes for inline SVG output.
	 */
	private static function allowed_svg_tags(): array {
		return array(
			'svg'     => array(
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'class'           => true,
			),
			'path'    => array(
				'd'      => true,
				'fill'   => true,
				'stroke' => true,
			),
			'circle'  => array(
				'cx'     => true,
				'cy'     => true,
				'r'      => true,
				'fill'   => true,
				'stroke' => true,
			),
			'rect'    => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
				'fill'   => true,
				'stroke' => true,
			),
			'line'    => array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'polygon' => array(
				'points' => true,
				'fill'   => true,
				'stroke' => true,
			),
		);
	}
}
