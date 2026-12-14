<?php
/**
 * Shrinks WebP uploads that are larger than the configured maximum.
 *
 * @package BeaverImageOptimizer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Brings oversized native WebP uploads down to the plugin's maximum size.
 *
 * WordPress scales any upload wider or taller than 2560px at upload time and
 * keeps the original beside a `-scaled` copy — but only when the server's
 * image editor can write that format. A WebP uploaded where PHP has no WebP
 * writer (a local XAMPP build, an older host) is stored as it arrived, often
 * 6000 to 9000px and several megabytes, and moves to the live site that way.
 * The JPEG/PNG converter never sees these files: they already are WebP.
 *
 * This pass finds them and does what core would have done:
 *
 * - "Keep originals" on: writes `name-scaled.webp`, points the attachment at
 *   it and records the untouched file as `original_image`, exactly the shape
 *   core gives a big upload. Links to the original file keep working, and
 *   Regenerate Thumbnails and the image editor understand the result.
 * - "Keep originals" off: replaces the file in place under the same name, so
 *   every link to it — including ones a page builder stored as plain URLs —
 *   keeps working while the disk space is actually freed. The new file is
 *   written beside the old one first and only swapped in once it has been
 *   read back as a valid, smaller WebP.
 *
 * Thumbnail sizes are left alone: they were made from the original and stay
 * correct. Only native WebP attachments are considered; a WebP this plugin
 * converted was already capped to the maximum size when it was made.
 *
 * Every attachment that is tried is marked first, so a request that dies on
 * one image (memory, time) never picks the same image up again in a loop.
 *
 * @since 1.4.0
 */
class Beaver_Image_Shrink {

	/**
	 * Per-attachment record of the shrink: status, sizes before and after.
	 */
	const META = '_beaver_io_shrink';

	/**
	 * Suffix of the file written beside the original before it is swapped in.
	 */
	const TEMP_SUFFIX = '.beaver-io-tmp.webp';

	/**
	 * The maximum width and height an image may keep, 0 meaning no limit.
	 *
	 * @since 1.4.0
	 *
	 * @return int[] Array of width and height.
	 */
	public static function limits() {
		return array(
			(int) Beaver_Image_Optimizer::get_setting( 'max_width', 2560 ),
			(int) Beaver_Image_Optimizer::get_setting( 'max_height', 2560 ),
		);
	}

	/**
	 * Whether this server's image editor can write WebP at all.
	 *
	 * Without it every attempt would fail and be recorded as a failure, so
	 * nothing is tried.
	 *
	 * @since 1.4.0
	 *
	 * @return bool
	 */
	public static function can_run() {
		return (bool) wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Whether the given dimensions exceed the configured maximum.
	 *
	 * @since 1.4.0
	 *
	 * @param int $width  Width in pixels.
	 * @param int $height Height in pixels.
	 * @return bool
	 */
	public static function is_oversized( $width, $height ) {
		list( $max_w, $max_h ) = self::limits();

		return ( $max_w > 0 && (int) $width > $max_w ) || ( $max_h > 0 && (int) $height > $max_h );
	}

	/**
	 * Native WebP attachments that are bigger than the maximum and not yet
	 * tried.
	 *
	 * @since 1.4.0
	 *
	 * @param int $limit Maximum IDs to return, -1 for all.
	 * @return int[] Attachment IDs, oldest first.
	 */
	public static function find( $limit = -1 ) {
		global $wpdb;

		list( $max_w, $max_h ) = self::limits();

		if ( $max_w < 1 && $max_h < 1 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed scan per request, results change as images are shrunk.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, s.meta_value AS shrink, c.meta_value AS converted
				 FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s
				 LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s
				 WHERE p.post_type = 'attachment'
				   AND p.post_status = 'inherit'
				   AND p.post_mime_type = 'image/webp'
				 ORDER BY p.ID ASC",
				self::META,
				Beaver_Image_Optimizer::META_STATUS
			)
		);

		$ids = array();

		foreach ( (array) $rows as $row ) {
			// A WebP this plugin made from a JPEG or PNG: already capped.
			if ( null !== $row->converted && 'skipped' !== $row->converted ) {
				continue;
			}

			// Tried before, whatever the outcome. Failures come back only
			// through clear_failed(), once, so one can never loop.
			if ( null !== $row->shrink ) {
				continue;
			}

			$ids[] = (int) $row->ID;
		}

		/**
		 * Filters which native WebP attachments the shrink pass may look at.
		 *
		 * Runs before the size check, so it can only narrow the list: an
		 * image that is not oversized is never shrunk whatever is returned.
		 *
		 * @since 1.4.0
		 *
		 * @param int[] $ids Attachment IDs not tried yet, oldest first.
		 */
		$ids = array_values( array_intersect( $ids, array_map( 'intval', (array) apply_filters( 'beaver_io_shrink_candidates', $ids ) ) ) );

		$found = array();

		// Metadata is read in chunks so a large library is not loaded at once.
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			update_meta_cache( 'post', $chunk );

			foreach ( $chunk as $id ) {
				$meta = wp_get_attachment_metadata( $id );

				if ( ! is_array( $meta ) || ! empty( $meta['original_image'] ) ) {
					continue;
				}

				if ( self::is_oversized( $meta['width'] ?? 0, $meta['height'] ?? 0 ) ) {
					$found[] = $id;

					if ( $limit > 0 && count( $found ) >= $limit ) {
						return $found;
					}
				}
			}
		}

		return $found;
	}

	/**
	 * Forgets earlier failures so the next pass tries those images again.
	 *
	 * @since 1.4.0
	 *
	 * @return int Number of images cleared.
	 */
	public static function clear_failed() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- small, admin-only.
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) );
		$cleared = 0;

		foreach ( (array) $rows as $row ) {
			$record = maybe_unserialize( $row->meta_value );

			if ( is_array( $record ) && in_array( $record['status'] ?? '', array( 'failed', 'running' ), true ) ) {
				delete_post_meta( (int) $row->post_id, self::META );
				++$cleared;
			}
		}

		return $cleared;
	}

	/**
	 * Count and total bytes of the images waiting, plus what was done so far.
	 *
	 * @since 1.4.0
	 *
	 * @return array {
	 *     @type int    $pending       Images waiting.
	 *     @type int    $pending_bytes Their current total size on disk.
	 *     @type int    $done          Images shrunk so far.
	 *     @type int    $saved_bytes   Bytes those are smaller by, in the files pages use.
	 *     @type int    $failed        Images that could not be shrunk.
	 *     @type string $last_error    The most recent failure reason, if any.
	 * }
	 */
	public static function summary() {
		global $wpdb;

		$pending = self::find();
		$bytes   = 0;

		foreach ( $pending as $id ) {
			$file = get_attached_file( $id );

			if ( $file && is_file( $file ) ) {
				$bytes += (int) filesize( $file );
			}
		}

		$summary = array(
			'pending'       => count( $pending ),
			'pending_bytes' => $bytes,
			'done'          => 0,
			'saved_bytes'   => 0,
			'failed'        => 0,
			'last_error'    => '',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- small, admin-only report.
		$records = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) );
		$latest  = 0;

		foreach ( (array) $records as $raw ) {
			$record = maybe_unserialize( $raw );

			if ( ! is_array( $record ) || empty( $record['status'] ) ) {
				continue;
			}

			if ( 'shrunk' === $record['status'] ) {
				++$summary['done'];
				$summary['saved_bytes'] += max( 0, (int) ( $record['before_bytes'] ?? 0 ) - (int) ( $record['after_bytes'] ?? 0 ) );
			} else {
				++$summary['failed'];

				if ( (int) ( $record['time'] ?? 0 ) >= $latest ) {
					$latest                = (int) ( $record['time'] ?? 0 );
					$summary['last_error'] = (string) ( $record['message'] ?? '' );
				}
			}
		}

		return $summary;
	}

	/**
	 * Shrinks one attachment.
	 *
	 * @since 1.4.0
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $dry_run       Report what would happen without writing.
	 * @return array {
	 *     @type string $status       'shrunk', 'skipped' or 'failed'.
	 *     @type string $message      Translated summary.
	 *     @type string $file         Base name of the file worked on.
	 *     @type int    $before_bytes Size of the file pages used before.
	 *     @type int    $after_bytes  Size of the file pages use now.
	 *     @type string $from         Dimensions before, e.g. "8256x5504".
	 *     @type string $to           Dimensions after.
	 * }
	 */
	public static function shrink( $attachment_id, $dry_run = false ) {
		$attachment_id = (int) $attachment_id;
		$result        = array(
			'id'           => $attachment_id,
			'status'       => 'skipped',
			'message'      => '',
			'file'         => '',
			'before_bytes' => 0,
			'after_bytes'  => 0,
			'from'         => '',
			'to'           => '',
		);

		if ( 'image/webp' !== get_post_mime_type( $attachment_id ) ) {
			$result['message'] = __( 'Not a WebP image.', 'beaver-image-optimizer' );

			return $result;
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		$file = get_attached_file( $attachment_id );

		if ( ! is_array( $meta ) || ! $file || ! is_file( $file ) ) {
			return self::fail( $attachment_id, $result, __( 'The image file is missing from disk.', 'beaver-image-optimizer' ), $dry_run );
		}

		$result['file'] = wp_basename( $file );

		if ( ! empty( $meta['original_image'] ) ) {
			$result['message'] = __( 'Already scaled.', 'beaver-image-optimizer' );

			return $result;
		}

		if ( ! Beaver_Image_Optimizer::is_inside_uploads( $file ) ) {
			return self::fail( $attachment_id, $result, __( 'The image lives outside the uploads folder.', 'beaver-image-optimizer' ), $dry_run );
		}

		// The file itself, not the metadata, decides: metadata can be stale.
		$size = wp_getimagesize( $file );

		if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) || ( isset( $size['mime'] ) && 'image/webp' !== $size['mime'] ) ) {
			return self::fail( $attachment_id, $result, __( 'The file could not be read as a WebP image.', 'beaver-image-optimizer' ), $dry_run );
		}

		$width                  = (int) $size[0];
		$height                 = (int) $size[1];
		$result['from']         = $width . 'x' . $height;
		$result['before_bytes'] = (int) filesize( $file );

		if ( ! self::is_oversized( $width, $height ) ) {
			$result['message'] = __( 'Already within the maximum size.', 'beaver-image-optimizer' );

			return $result;
		}

		list( $max_w, $max_h ) = self::limits();
		$target                = wp_constrain_dimensions( $width, $height, $max_w, $max_h );
		$result['to']          = $target[0] . 'x' . $target[1];

		if ( $dry_run ) {
			$result['status']  = 'shrunk';
			$result['message'] = __( 'Would be shrunk.', 'beaver-image-optimizer' );

			return $result;
		}

		// Marked before any work: if this request dies on the image, the
		// next scan skips it instead of dying on it again.
		update_post_meta(
			$attachment_id,
			self::META,
			array(
				'status'  => 'running',
				'message' => __( 'The server stopped while shrinking this image, most likely out of memory.', 'beaver-image-optimizer' ),
				'time'    => time(),
			)
		);

		wp_raise_memory_limit( 'image' );

		if ( ! Beaver_Image_Converter::has_memory_for( $width, $height ) ) {
			return self::fail( $attachment_id, $result, __( 'Not enough memory on this server to resize an image this large.', 'beaver-image-optimizer' ) );
		}

		$editor = wp_get_image_editor( $file, array( 'mime_type' => 'image/webp' ) );

		if ( is_wp_error( $editor ) ) {
			return self::fail( $attachment_id, $result, $editor->get_error_message() );
		}

		$editor->set_quality( Beaver_Image_Optimizer::current_quality() );

		$resized = $editor->resize( $max_w > 0 ? $max_w : null, $max_h > 0 ? $max_h : null, false );

		if ( is_wp_error( $resized ) ) {
			return self::fail( $attachment_id, $result, $resized->get_error_message() );
		}

		$keep = (bool) Beaver_Image_Optimizer::get_setting( 'keep_originals', 1 );
		$dir  = dirname( $file );

		if ( $keep ) {
			// The name core gives it. wp_unique_filename() is only a fallback:
			// it never returns "name-scaled" beside "name" on purpose.
			$dest = $editor->generate_filename( 'scaled', null, 'webp' );

			if ( file_exists( $dest ) ) {
				$dest = trailingslashit( $dir ) . wp_unique_filename( $dir, wp_basename( $dest ) );
			}
		} else {
			$dest = $file . self::TEMP_SUFFIX;
		}

		$saved = $editor->save( $dest, 'image/webp' );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
				wp_delete_file( $saved['path'] );
			}

			return self::fail( $attachment_id, $result, is_wp_error( $saved ) ? $saved->get_error_message() : __( 'The resized image could not be saved.', 'beaver-image-optimizer' ) );
		}

		$new_path = $saved['path'];
		$check    = wp_getimagesize( $new_path );
		clearstatcache( true, $new_path );
		$new_bytes = (int) filesize( $new_path );

		if ( ! is_array( $check ) || (int) $check[0] < 1 || ( isset( $check['mime'] ) && 'image/webp' !== $check['mime'] ) || $new_bytes < 1 || $new_bytes >= $result['before_bytes'] ) {
			wp_delete_file( $new_path );

			return self::fail( $attachment_id, $result, __( 'The resized image came out no smaller, so the original was kept.', 'beaver-image-optimizer' ) );
		}

		if ( $keep ) {
			// The same shape core's own big-image scaling gives an upload.
			$relative = _wp_relative_upload_path( $new_path );

			update_attached_file( $attachment_id, $relative );

			$meta['file']           = $relative;
			$meta['original_image'] = wp_basename( $file );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- same-folder atomic swap; WP_Filesystem has no rename.
			if ( ! @rename( $new_path, $file ) ) {
				wp_delete_file( $new_path );

				return self::fail( $attachment_id, $result, __( 'The resized image could not replace the original. Check the uploads folder permissions.', 'beaver-image-optimizer' ) );
			}

			$new_path = $file;
		}

		$meta['width']    = (int) $check[0];
		$meta['height']   = (int) $check[1];
		$meta['filesize'] = $new_bytes;

		wp_update_attachment_metadata( $attachment_id, $meta );

		$result['status']      = 'shrunk';
		$result['after_bytes'] = $new_bytes;
		$result['to']          = $meta['width'] . 'x' . $meta['height'];
		$result['message']     = $keep
			? __( 'Shrunk. The original is kept beside it.', 'beaver-image-optimizer' )
			: __( 'Shrunk in place.', 'beaver-image-optimizer' );

		update_post_meta(
			$attachment_id,
			self::META,
			array(
				'status'       => 'shrunk',
				'mode'         => $keep ? 'scaled' : 'in-place',
				'from'         => $result['from'],
				'to'           => $result['to'],
				'before_bytes' => $result['before_bytes'],
				'after_bytes'  => $new_bytes,
				'version'      => BEAVER_IO_VERSION,
				'time'         => time(),
			)
		);

		/**
		 * Fires after a WebP upload has been shrunk.
		 *
		 * @since 1.4.0
		 *
		 * @param int   $attachment_id Attachment ID.
		 * @param array $result        Result report.
		 */
		do_action( 'beaver_io_webp_shrunk', $attachment_id, $result );

		return $result;
	}

	/**
	 * Shrinks the next few images, within this request's time budget.
	 *
	 * @since 1.4.0
	 *
	 * @param int  $max   Most images to try in this call.
	 * @param bool $retry First forget earlier failures, so they are tried again.
	 * @return array {
	 *     @type array $items     Result of each image tried.
	 *     @type int   $remaining Images still waiting after this call.
	 *     @type bool  $locked    True when another batch was running and nothing was done.
	 *     @type bool  $unsupported True when this server cannot write WebP and nothing was done.
	 * }
	 */
	public static function run_batch( $max = 3, $retry = false ) {
		if ( ! self::can_run() ) {
			return array(
				'items'       => array(),
				'remaining'   => count( self::find() ),
				'locked'      => false,
				'unsupported' => true,
			);
		}

		$token = Beaver_Image_Optimizer::acquire_batch_lock();

		if ( false === $token ) {
			return array(
				'items'     => array(),
				'remaining' => count( self::find() ),
				'locked'    => true,
			);
		}

		$items   = array();
		$started = microtime( true );
		$budget  = Beaver_Image_Optimizer::time_budget();

		try {
			if ( $retry ) {
				self::clear_failed();
			}

			foreach ( self::find( max( 1, (int) $max ) ) as $id ) {
				// One big image can take several seconds; leave room for it.
				if ( ! empty( $items ) && microtime( true ) - $started > $budget * 0.5 ) {
					break;
				}

				$items[] = self::shrink( $id );
			}
		} finally {
			Beaver_Image_Optimizer::release_batch_lock( $token );
		}

		return array(
			'items'     => $items,
			'remaining' => count( self::find() ),
			'locked'    => false,
		);
	}

	/**
	 * Records a failure on the attachment and returns the result.
	 *
	 * @since 1.4.0
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $result        Result being built.
	 * @param string $message       Translated reason.
	 * @param bool   $dry_run       Leave nothing behind.
	 * @return array
	 */
	private static function fail( $attachment_id, $result, $message, $dry_run = false ) {
		$result['status']  = 'failed';
		$result['message'] = $message;

		if ( ! $dry_run ) {
			update_post_meta(
				$attachment_id,
				self::META,
				array(
					'status'  => 'failed',
					'message' => $message,
					'time'    => time(),
				)
			);
		}

		return $result;
	}
}
