<?php
/**
 * Tier A CSV loader: People + Companies & Media tabs.
 *
 * WordPress reads the People and Companies & Media CSVs so manually added
 * posts get a tier automatically when the handle matches.
 *
 * Cache: options `aifirst_community_tier_people_cache` and
 * `aifirst_community_tier_companies_cache`, refreshed every 12 hours or
 * when settings are saved.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Tiers {

	private const CACHE_TTL = 43200; // 12 hours in seconds.

	/**
	 * Look up an author handle in the Tier A CSVs.
	 *
	 * @param string $handle Raw handle (with or without @).
	 * @param string $platform Platform slug for context.
	 * @return array{tier: string, kind: string}
	 */
	public static function lookup( string $handle, string $platform = '' ): array {
		$default = array( 'tier' => 'B', 'kind' => 'person' );

		$handle = strtolower( ltrim( trim( $handle ), '@' ) );
		if ( '' === $handle ) {
			return $default;
		}

		$people    = self::get_people();
		$companies = self::get_companies();

		foreach ( $people as $row ) {
			if ( self::handle_matches( $row, $handle ) ) {
				return array( 'tier' => 'A', 'kind' => 'person' );
			}
		}

		foreach ( $companies as $row ) {
			if ( self::handle_matches_company( $row, $handle ) ) {
				$kind = self::derive_company_kind( $row['type'] ?? '' );
				return array( 'tier' => 'A', 'kind' => $kind );
			}
		}

		return $default;
	}

	/**
	 * Check if a People row matches the given handle.
	 */
	private static function handle_matches( array $row, string $handle ): bool {
		if ( 'yes' !== strtolower( $row['approve'] ?? '' ) ) {
			return false;
		}

		$fields = array( 'x_handle', 'bluesky_handle' );
		foreach ( $fields as $field ) {
			$val = strtolower( ltrim( trim( $row[ $field ] ?? '' ), '@' ) );
			if ( '' !== $val && $val === $handle ) {
				return true;
			}
		}

		if ( ! empty( $row['linkedin_url'] ) ) {
			$path   = wp_parse_url( $row['linkedin_url'], PHP_URL_PATH );
			$parts  = array_filter( explode( '/', trim( $path ?? '', '/' ) ) );
			$slug   = end( $parts );
			if ( $slug && strtolower( $slug ) === $handle ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if a Companies & Media row matches the given handle.
	 */
	private static function handle_matches_company( array $row, string $handle ): bool {
		if ( 'yes' !== strtolower( $row['approve'] ?? '' ) ) {
			return false;
		}

		$val = strtolower( ltrim( trim( $row['x_handle'] ?? '' ), '@' ) );
		return '' !== $val && $val === $handle;
	}

	/**
	 * Derive author_kind from the Companies & Media type column.
	 */
	private static function derive_company_kind( string $type ): string {
		$type = strtolower( trim( $type ) );
		$media_types = array( 'newsletter', 'news', 'podcast', 'media' );
		foreach ( $media_types as $m ) {
			if ( str_contains( $type, $m ) ) {
				return 'media';
			}
		}
		return 'company';
	}

	/* ------------------------------------------------------------------ */
	/* CSV fetching + caching                                             */
	/* ------------------------------------------------------------------ */

	public static function get_people(): array {
		return self::get_cached_csv( 'people' );
	}

	public static function get_companies(): array {
		return self::get_cached_csv( 'companies' );
	}

	private static function get_cached_csv( string $which ): array {
		$option_key = 'aifirst_community_tier_' . $which . '_cache';
		$ts_key     = 'aifirst_community_tier_' . $which . '_ts';

		$cached = get_option( $option_key, array() );
		$ts     = (int) get_option( $ts_key, 0 );

		if ( ! empty( $cached ) && ( time() - $ts ) < self::CACHE_TTL ) {
			return $cached;
		}

		$fresh = self::fetch_csv( $which );
		if ( null !== $fresh ) {
			update_option( $option_key, $fresh, false );
			update_option( $ts_key, time(), false );
			return $fresh;
		}

		return is_array( $cached ) ? $cached : array();
	}

	private static function fetch_csv( string $which ): ?array {
		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$url_key  = 'people' === $which ? 'tier_people_csv_url' : 'tier_companies_csv_url';
		$url      = $settings[ $url_key ] ?? '';

		if ( '' === $url ) {
			return null;
		}

		$response = wp_safe_remote_get( $url, array(
			'timeout'              => 15,
			'limit_response_size'  => 500000,
			'redirection'          => 3,
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return null;
		}

		return self::parse_csv( $body );
	}

	private static function parse_csv( string $body ): array {
		$lines = explode( "\n", str_replace( "\r\n", "\n", $body ) );
		if ( count( $lines ) < 2 ) {
			return array();
		}

		$header = str_getcsv( array_shift( $lines ) );
		$header = array_map( function ( $h ) {
			return strtolower( trim( $h ) );
		}, $header );

		$rows = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$fields = str_getcsv( $line );
			if ( count( $fields ) !== count( $header ) ) {
				continue;
			}
			$rows[] = array_combine( $header, $fields );
		}

		return $rows;
	}

	/**
	 * Force refresh both CSV caches (called on settings save).
	 */
	public static function refresh_cache(): void {
		foreach ( array( 'people', 'companies' ) as $which ) {
			$fresh = self::fetch_csv( $which );
			if ( null !== $fresh ) {
				update_option( 'aifirst_community_tier_' . $which . '_cache', $fresh, false );
				update_option( 'aifirst_community_tier_' . $which . '_ts', time(), false );
			}
		}
	}
}
