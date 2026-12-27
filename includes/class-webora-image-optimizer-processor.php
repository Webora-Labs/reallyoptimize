<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes one image file. Shared by uploads and bulk optimization.
 *
 * Never overwrites another file, never flattens an animation and never
 * replaces an image with a larger file of the same size and orientation.
 */
class Webora_Image_Optimizer_Processor {

	const EXTENSIONS = array(
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	/**
	 * Whether the server can write a format.
	 */
	public static function supports( $mime ) {
		return wp_image_editor_supports( array( 'mime_type' => $mime ) );
	}

	/**
	 * Convert an image to another format, next to the original.
	 *
	 * The original file stays in place.
	 *
	 * @return array|false Editor result ('path', 'width', 'height', …) or false when nothing was converted.
	 */
	public static function convert( $file, $mime, $target_mime, $quality, $max_w = 0, $max_h = 0 ) {
		if ( ! isset( self::EXTENSIONS[ $target_mime ] ) || ! self::supports( $target_mime ) || self::is_animated( $file, $mime ) ) {
			return false;
		}

		$name  = pathinfo( $file, PATHINFO_FILENAME ) . '.' . self::EXTENSIONS[ $target_mime ];
		$saved = self::write( $file, $name, $target_mime, $quality, $max_w, $max_h );

		if ( ! $saved ) {
			return false;
		}

		if ( ! $saved['resized'] && filesize( $saved['path'] ) >= filesize( $file ) ) {
			wp_delete_file( $saved['path'] );
			return false;
		}

		return $saved;
	}

	/**
	 * Compress and/or resize an image, keeping its format and path.
	 *
	 * @return array|false Editor result or false when the file was left as it is.
	 */
	public static function shrink( $file, $mime, $quality, $max_w = 0, $max_h = 0 ) {
		if ( self::is_animated( $file, $mime ) ) {
			return false;
		}

		$name  = pathinfo( $file, PATHINFO_FILENAME ) . '-webora-tmp.' . pathinfo( $file, PATHINFO_EXTENSION );
		$saved = self::write( $file, $name, $mime, $quality, $max_w, $max_h );

		if ( ! $saved ) {
			return false;
		}

		if ( ! $saved['resized'] && filesize( $saved['path'] ) >= filesize( $file ) ) {
			wp_delete_file( $saved['path'] );
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Swaps two files in the uploads folder without a moment when the image is missing.
		if ( ! @rename( $saved['path'], $file ) ) {
			wp_delete_file( $saved['path'] );
			return false;
		}

		clearstatcache( true, $file );
		$saved['path'] = $file;
		return $saved;
	}

	/**
	 * Whether an image is larger than the given limits.
	 */
	public static function exceeds( $file, $max_w, $max_h ) {
		$size = wp_getimagesize( $file );
		return $size && ( $size[0] > $max_w || $size[1] > $max_h );
	}

	/**
	 * Save a rotated and resized copy under a free file name in the same folder.
	 */
	private static function write( $file, $name, $mime, $quality, $max_w, $max_h ) {
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return false;
		}

		// The saved file may lose its EXIF data, so apply the orientation first.
		$editor->maybe_exif_rotate();

		$resized = false;
		$size    = $editor->get_size();
		if ( $max_w && $max_h && ( $size['width'] > $max_w || $size['height'] > $max_h ) ) {
			if ( is_wp_error( $editor->resize( $max_w, $max_h, false ) ) ) {
				return false;
			}
			$resized = true;
		}

		// GD cannot save an indexed PNG as WebP or AVIF. A full-size crop makes it true color.
		if ( ! $resized && 'image/png' !== $mime && $editor instanceof WP_Image_Editor_GD && self::is_indexed_png( $file ) ) {
			$editor->crop( 0, 0, $size['width'], $size['height'] );
		}

		$dir         = dirname( $file );
		$set_quality = static function () use ( $quality ) {
			return $quality;
		};

		// The editor resets its quality when the format changes, a filter does not.
		add_filter( 'wp_editor_set_quality', $set_quality, PHP_INT_MAX );
		add_filter( 'jpeg_quality', $set_quality, PHP_INT_MAX );
		add_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );
		$editor->set_quality( $quality );
		$saved = $editor->save( $dir . '/' . wp_unique_filename( $dir, $name ), $mime );
		remove_filter( 'wp_editor_set_quality', $set_quality, PHP_INT_MAX );
		remove_filter( 'jpeg_quality', $set_quality, PHP_INT_MAX );
		remove_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			return false;
		}

		clearstatcache( true, $saved['path'] );
		if ( $saved['mime-type'] !== $mime || ! filesize( $saved['path'] ) ) {
			wp_delete_file( $saved['path'] );
			return false;
		}

		$saved['resized'] = $resized;
		return $saved;
	}

	private static function is_indexed_png( $file ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$header = file_get_contents( $file, false, null, 0, 26 );
		return is_string( $header ) && 26 === strlen( $header ) && "\x89PNG" === substr( $header, 0, 4 ) && 3 === ord( $header[25] );
	}

	/**
	 * Whether a GIF, PNG or WebP file is animated. Image editors keep only one frame.
	 */
	private static function is_animated( $file, $mime ) {
		if ( ! in_array( $mime, array( 'image/gif', 'image/png', 'image/webp' ), true ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$data = file_get_contents( $file );
		if ( false === $data ) {
			return true;
		}

		if ( 'image/gif' === $mime ) {
			return preg_match_all( '/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $data ) > 1;
		}
		if ( 'image/png' === $mime ) {
			$pixels = strpos( $data, 'IDAT' );
			return false !== strpos( false === $pixels ? $data : substr( $data, 0, $pixels ), 'acTL' );
		}
		return 'VP8X' === substr( $data, 12, 4 ) && (bool) ( ord( $data[20] ) & 2 );
	}
}
