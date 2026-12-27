<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Webora_Image_Optimizer_Bulk {

	const META_KEY = '_webora_optimized';
	const BATCH    = 5;

	// Files replaced by a WebP version. They stay for links in existing content.
	const OLD_FILES_KEY = '_webora_replaced_files';

	public function __construct() {
		add_action( 'delete_attachment', array( $this, 'delete_old_files' ) );
	}

	// -----------------------------------------------------------------------
	// Counts
	// -----------------------------------------------------------------------

	/**
	 * JPEG and PNG images, plus the ones already converted to WebP.
	 */
	public static function count_total() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Changes with every batch, not suitable for caching.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT p.ID)
			   FROM {$wpdb->posts} p
			   LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
			  WHERE p.post_type   = 'attachment'
			    AND p.post_status = 'inherit'
			    AND ( p.post_mime_type IN ('image/jpeg','image/png') OR pm.meta_id IS NOT NULL )",
			self::META_KEY
		) );
	}

	public static function count_done() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Changes with every batch, not suitable for caching.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT p.ID)
			   FROM {$wpdb->posts} p
			   JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
			  WHERE p.post_type   = 'attachment'
			    AND p.post_status = 'inherit'",
			self::META_KEY
		) );
	}

	// -----------------------------------------------------------------------
	// Batch processing
	// -----------------------------------------------------------------------

	/**
	 * Process one batch of images, in the order of their IDs.
	 *
	 * @param int  $after_id     ID of the last image of the previous batch, 0 to start.
	 * @param bool $skip_done    Skip images already marked as optimized.
	 * @return array {
	 *   int    $processed   Images processed in this batch.
	 *   int    $last_id     Pass it as $after_id to get the next batch.
	 *   int    $total       Total images in library.
	 *   int    $done        Total images marked as optimized.
	 *   bool   $finished    True when no more images remain.
	 *   array  $log         Per-image result messages.
	 * }
	 */
	public static function process_batch( $after_id, $skip_done = true ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WP_Query cannot continue after an ID, and an offset would skip images as their type changes.
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT p.ID
			   FROM {$wpdb->posts} p
			   LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
			  WHERE p.post_type   = 'attachment'
			    AND p.post_status = 'inherit'
			    AND p.post_mime_type IN ('image/jpeg','image/png')
			    AND p.ID > %d
			    AND ( %d = 0 OR pm.meta_id IS NULL )
			  ORDER BY p.ID ASC
			  LIMIT %d",
			self::META_KEY,
			$after_id,
			$skip_done ? 1 : 0,
			self::BATCH
		) ) );

		$log = array();
		foreach ( $ids as $id ) {
			$log[] = self::process_attachment( $id );
		}

		return array(
			'processed' => count( $ids ),
			'last_id'   => $ids ? end( $ids ) : (int) $after_id,
			'total'     => self::count_total(),
			'done'      => self::count_done(),
			'finished'  => count( $ids ) < self::BATCH,
			'log'       => $log,
		);
	}

	// -----------------------------------------------------------------------
	// Single attachment
	// -----------------------------------------------------------------------

	private static function process_attachment( $attachment_id ) {
		$file = get_attached_file( $attachment_id );

		if ( ! $file || ! file_exists( $file ) ) {
			return self::result( $attachment_id, $file, 'error', __( 'File not found', 'webora-image-optimizer' ) );
		}

		$mime        = get_post_mime_type( $attachment_id );
		$quality     = (int) Webora_Image_Optimizer_Settings::get( 'img_quality' );
		$size_before = filesize( $file );

		if ( Webora_Image_Optimizer_Settings::get( 'img_webp' ) ) {
			$saved = Webora_Image_Optimizer_Processor::convert( $file, $mime, 'image/webp', $quality );

			if ( $saved ) {
				self::replace_file( $attachment_id, $file, $saved['path'] );
				update_post_meta( $attachment_id, self::META_KEY, time() );

				/* translators: %s: file name. */
				return self::result( $attachment_id, $file, 'webp', sprintf( __( 'Converted to WebP (%s)', 'webora-image-optimizer' ), wp_basename( $saved['path'] ) ) );
			}
		}

		if ( is_wp_error( wp_get_image_editor( $file ) ) ) {
			return self::result( $attachment_id, $file, 'error', __( 'The image could not be read', 'webora-image-optimizer' ) );
		}

		$saved = Webora_Image_Optimizer_Processor::shrink( $file, $mime, $quality );
		update_post_meta( $attachment_id, self::META_KEY, time() );

		if ( ! $saved ) {
			return self::result( $attachment_id, $file, 'ok', __( 'Already small enough', 'webora-image-optimizer' ) );
		}

		$size_after = filesize( $file );
		$metadata   = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $metadata ) ) {
			$metadata['filesize'] = $size_after;
			$metadata['width']    = $saved['width'];
			$metadata['height']   = $saved['height'];
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		return self::result(
			$attachment_id,
			$file,
			'ok',
			sprintf(
				/* translators: 1: size, for example 120 KB, 2: percentage. */
				__( 'Saved %1$s (%2$s%%)', 'webora-image-optimizer' ),
				size_format( $size_before - $size_after ),
				round( ( $size_before - $size_after ) / $size_before * 100, 1 )
			)
		);
	}

	private static function result( $attachment_id, $file, $status, $message ) {
		return array(
			'id'      => $attachment_id,
			'file'    => wp_basename( (string) $file ),
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Point an attachment to its WebP version and create the image sizes for it.
	 */
	private static function replace_file( $attachment_id, $old_file, $new_file ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$metadata = wp_get_attachment_metadata( $attachment_id );
		$old      = array( wp_basename( $old_file ) );
		if ( is_array( $metadata ) ) {
			if ( ! empty( $metadata['original_image'] ) ) {
				$old[] = $metadata['original_image'];
			}
			if ( ! empty( $metadata['sizes'] ) ) {
				$old = array_merge( $old, wp_list_pluck( $metadata['sizes'], 'file' ) );
			}
		}
		$known = get_post_meta( $attachment_id, self::OLD_FILES_KEY, true );
		update_post_meta( $attachment_id, self::OLD_FILES_KEY, array_values( array_unique( array_merge( is_array( $known ) ? $known : array(), $old ) ) ) );

		update_attached_file( $attachment_id, $new_file );
		wp_update_post( array(
			'ID'             => $attachment_id,
			'post_mime_type' => 'image/webp',
		) );
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $new_file ) );
	}

	/**
	 * Delete the replaced files together with their attachment.
	 */
	public function delete_old_files( $attachment_id ) {
		$files = get_post_meta( $attachment_id, self::OLD_FILES_KEY, true );
		$file  = get_attached_file( $attachment_id );
		if ( ! is_array( $files ) || ! $file ) {
			return;
		}
		foreach ( $files as $name ) {
			wp_delete_file_from_directory( dirname( $file ) . '/' . wp_basename( $name ), dirname( $file ) );
		}
	}

	// -----------------------------------------------------------------------
	// Reset optimization marks
	// -----------------------------------------------------------------------

	public static function reset() {
		delete_post_meta_by_key( self::META_KEY );
	}
}
