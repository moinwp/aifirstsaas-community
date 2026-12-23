<?php
/**
 * CSV Bulk Importer for community links.
 *
 * Processes uploaded CSV files from the Bulk Import admin page.
 * Expected columns: tool_slug, platform, url, label, description
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Importer {

	public function __construct() {
		add_action( 'admin_init', array( $this, 'handle_csv_upload' ) );
	}

	public function handle_csv_upload(): void {
		if ( ! isset( $_POST['aifirst_community_import_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['aifirst_community_import_nonce'] ) ),
			'aifirst_community_csv_import'
		) ) {
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			$this->redirect_with_notice( 'error', __( 'No file uploaded.', 'aifirstsaas-community' ) );
			return;
		}

		$file = sanitize_text_field( $_FILES['csv_file']['tmp_name'] );

		if ( ! is_uploaded_file( $file ) ) {
			$this->redirect_with_notice( 'error', __( 'Invalid upload.', 'aifirstsaas-community' ) );
			return;
		}

		$update_existing = isset( $_POST['update_existing'] );

		$result = $this->process_csv( $file, $update_existing );

		$msg = sprintf(
			/* translators: 1: imported count, 2: skipped count, 3: error count */
			__( 'Import complete: %1$d imported, %2$d skipped, %3$d errors.', 'aifirstsaas-community' ),
			$result['imported'],
			$result['skipped'],
			$result['errors']
		);

		$type = $result['errors'] > 0 ? 'warning' : 'success';
		$this->redirect_with_notice( $type, $msg );
	}

	/**
	 * @return array{imported: int, skipped: int, errors: int, error_details: string[]}
	 */
	public function process_csv( string $file_path, bool $update_existing = false ): array {
		$result = array(
			'imported'      => 0,
			'skipped'       => 0,
			'errors'        => 0,
			'error_details' => array(),
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			$result['errors']++;
			$result['error_details'][] = __( 'Could not open file.', 'aifirstsaas-community' );
			return $result;
		}

		$header = fgetcsv( $handle );
		if ( ! $header ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$result['errors']++;
			$result['error_details'][] = __( 'Empty CSV file.', 'aifirstsaas-community' );
			return $result;
		}

		$header    = array_map( 'strtolower', array_map( 'trim', $header ) );
		$col_index = array_flip( $header );

		$required = array( 'tool_slug', 'platform', 'url' );
		foreach ( $required as $col ) {
			if ( ! isset( $col_index[ $col ] ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: %s: missing column name */
					__( 'Missing required column: %s', 'aifirstsaas-community' ),
					$col
				);
				return $result;
			}
		}

		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_community_links';
		$row_num = 1;

		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$row_num++;

			if ( count( $row ) < 3 ) {
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: %d: row number */
					__( 'Row %d: not enough columns.', 'aifirstsaas-community' ),
					$row_num
				);
				continue;
			}

			$tool_slug   = sanitize_key( trim( $row[ $col_index['tool_slug'] ] ?? '' ) );
			$platform    = sanitize_key( trim( $row[ $col_index['platform'] ] ?? '' ) );
			$url         = esc_url_raw( trim( $row[ $col_index['url'] ] ?? '' ), array( 'https' ) );
			$label       = sanitize_text_field( trim( $row[ $col_index['label'] ] ?? '' ) );
			$description = sanitize_text_field( trim( $row[ $col_index['description'] ] ?? '' ) );

			if ( '' === $tool_slug || '' === $platform || '' === $url ) {
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: %d: row number */
					__( 'Row %d: missing required value (tool_slug, platform, or url).', 'aifirstsaas-community' ),
					$row_num
				);
				continue;
			}

			if ( ! AIFirst_Community_Platforms::is_phase1_valid( $platform ) ) {
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: 1: row number, 2: platform value */
					__( 'Row %1$d: invalid platform "%2$s".', 'aifirstsaas-community' ),
					$row_num,
					$platform
				);
				continue;
			}

			if ( strlen( $url ) > 2048 ) {
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: %d: row number */
					__( 'Row %d: URL exceeds 2048 characters.', 'aifirstsaas-community' ),
					$row_num
				);
				continue;
			}

			$tool = AIFirst_Community_Core_Bridge::get_tool_by_slug( $tool_slug );
			if ( ! $tool ) {
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: 1: row number, 2: slug */
					__( 'Row %1$d: tool "%2$s" not found.', 'aifirstsaas-community' ),
					$row_num,
					$tool_slug
				);
				continue;
			}

			$tool_id = (int) $tool['tool_id'];

			if ( mb_strlen( $label ) > 100 ) {
				$label = mb_substr( $label, 0, 100 );
			}
			if ( mb_strlen( $description ) > 255 ) {
				$description = mb_substr( $description, 0, 255 );
			}

			// Check for existing link with same tool_id + url.
			$existing = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT link_id FROM {$table} WHERE tool_id = %d AND url = %s LIMIT 1",
					$tool_id,
					$url
				)
			);

			if ( $existing ) {
				if ( $update_existing ) {
					$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$table,
						array(
							'platform'    => $platform,
							'label'       => $label,
							'description' => $description,
							'updated_at'  => current_time( 'mysql' ),
						),
						array( 'link_id' => (int) $existing ),
						array( '%s', '%s', '%s', '%s' ),
						array( '%d' )
					);
					$result['imported']++;
					AIFirst_Community_Query::clear_tool_cache( $tool_id );
				} else {
					$result['skipped']++;
				}
				continue;
			}

			$max_order = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT MAX(display_order) FROM {$table} WHERE tool_id = %d",
					$tool_id
				)
			);

			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'tool_id'         => $tool_id,
					'platform'        => $platform,
					'url'             => $url,
					'label'           => $label,
					'description'     => $description,
					'display_order'   => $max_order + 1,
					'is_active'       => 1,
					'last_reviewed'   => current_time( 'Y-m-d' ),
					'source_type'     => 'csv_import',
					'source_metadata' => null,
					'created_at'      => current_time( 'mysql' ),
					'updated_at'      => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
			);

			if ( $wpdb->insert_id ) {
				$result['imported']++;
				AIFirst_Community_Query::clear_tool_cache( $tool_id );
			} else {
				$result['errors']++;
				$result['error_details'][] = sprintf(
					/* translators: %d: row number */
					__( 'Row %d: database insert failed.', 'aifirstsaas-community' ),
					$row_num
				);
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $result;
	}

	private function redirect_with_notice( string $type, string $message ): void {
		set_transient( 'aifirst_community_import_notice', array(
			'type'    => $type,
			'message' => $message,
		), 30 );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'aifirst-community-import' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}
}
