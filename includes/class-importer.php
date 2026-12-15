<?php
/**
 * CSV contact import: validate, parse, preview and commit.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Safe CSV import. Rows are parsed once, held briefly in a transient, then committed.
 */
class SIMPace_Importer {

	const MAX_BYTES = 2097152;
	const MAX_ROWS  = 5000;
	const FIELDS    = array( 'skip', 'first_name', 'last_name', 'full_name', 'phone', 'email', 'group' );

	/**
	 * Validate and parse an uploaded file.
	 *
	 * @param array $file    One entry of $_FILES.
	 * @param int   $user_id Current user.
	 * @return array|WP_Error token, filename, headers, sample, total_rows, suggested.
	 */
	public static function parse_upload( array $file, $user_id ) {
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'simpace_upload', __( 'The file did not upload. Try again.', 'simpace' ), array( 'status' => 400 ) );
		}
		if ( (int) $file['size'] > self::MAX_BYTES ) {
			return new WP_Error( 'simpace_upload_size', __( 'The file is larger than 2 MB. Split it and import in parts.', 'simpace' ), array( 'status' => 400 ) );
		}
		$name = isset( $file['name'] ) ? sanitize_file_name( $file['name'] ) : 'import.csv';
		$type = wp_check_filetype(
			$name,
			array(
				'csv' => 'text/csv',
				'txt' => 'text/plain',
			)
		);
		if ( empty( $type['ext'] ) ) {
			return new WP_Error( 'simpace_upload_type', __( 'Upload a .csv file.', 'simpace' ), array( 'status' => 400 ) );
		}
		$raw = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded temp file.
		if ( false === $raw || '' === trim( $raw ) ) {
			return new WP_Error( 'simpace_upload_empty', __( 'The file is empty.', 'simpace' ), array( 'status' => 400 ) );
		}
		if ( false !== strpos( $raw, "\0" ) ) {
			return new WP_Error( 'simpace_upload_binary', __( 'That does not look like a text CSV file.', 'simpace' ), array( 'status' => 400 ) );
		}
		return self::hold( self::parse_csv( self::to_utf8( $raw ) ), $name, $user_id );
	}

	/**
	 * Validate parsed rows and keep them for the next steps.
	 *
	 * @param array[] $parsed  Rows including the header row.
	 * @param string  $name    File name.
	 * @param int     $user_id User id.
	 * @return array|WP_Error
	 */
	public static function hold( array $parsed, $name, $user_id ) {
		if ( count( $parsed ) < 2 ) {
			return new WP_Error( 'simpace_upload_rows', __( 'The file needs a header row and at least one contact.', 'simpace' ), array( 'status' => 400 ) );
		}
		$headers = array_shift( $parsed );
		if ( count( $parsed ) > self::MAX_ROWS ) {
			/* translators: %d: maximum number of rows. */
			return new WP_Error( 'simpace_upload_rows_max', sprintf( __( 'The file has more than %d contacts. Split it and import in parts.', 'simpace' ), self::MAX_ROWS ), array( 'status' => 400 ) );
		}
		$token = wp_generate_password( 20, false, false );
		set_transient(
			'simpace_import_' . $token,
			array(
				'user'    => (int) $user_id,
				'headers' => $headers,
				'rows'    => $parsed,
			),
			HOUR_IN_SECONDS
		);
		return array(
			'token'      => $token,
			'filename'   => $name,
			'headers'    => $headers,
			'sample'     => array_slice( $parsed, 0, 3 ),
			'total_rows' => count( $parsed ),
			'suggested'  => self::suggest_mapping( $headers ),
		);
	}

	/**
	 * Parse CSV text, detecting the delimiter.
	 *
	 * @param string $raw UTF-8 text.
	 * @return array[]
	 */
	public static function parse_csv( $raw ) {
		$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
		$first = (string) strtok( $raw, "\n" );
		$delim = ',';
		$best  = substr_count( $first, ',' );
		foreach ( array( ';', "\t" ) as $d ) {
			if ( substr_count( $first, $d ) > $best ) {
				$best  = substr_count( $first, $d );
				$delim = $d;
			}
		}
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream.
		fwrite( $fh, $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream.
		rewind( $fh );
		$rows = array();
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard fgetcsv loop.
		while ( false !== ( $line = fgetcsv( $fh, 0, $delim, '"', '' ) ) ) {
			$line = array_map( 'trim', array_map( 'strval', $line ) );
			if ( '' === implode( '', $line ) ) {
				continue;
			}
			$rows[] = $line;
			if ( count( $rows ) > self::MAX_ROWS + 2 ) {
				break;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		return $rows;
	}

	/**
	 * Convert non-UTF-8 text (common from Excel) to UTF-8.
	 *
	 * @param string $raw Text.
	 * @return string
	 */
	private static function to_utf8( $raw ) {
		if ( mb_check_encoding( $raw, 'UTF-8' ) ) {
			return $raw;
		}
		return mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
	}

	/**
	 * Guess a field for each header.
	 *
	 * @param string[] $headers Header cells.
	 * @return string[]
	 */
	public static function suggest_mapping( array $headers ) {
		$out  = array();
		$used = array();
		foreach ( $headers as $i => $h ) {
			$h     = strtolower( $h );
			$field = 'skip';
			if ( preg_match( '/phone|mobile|tel|gsm|cell|number/', $h ) ) {
				$field = 'phone';
			} elseif ( preg_match( '/e-?mail/', $h ) ) {
				$field = 'email';
			} elseif ( preg_match( '/first/', $h ) ) {
				$field = 'first_name';
			} elseif ( preg_match( '/last|surname|family/', $h ) ) {
				$field = 'last_name';
			} elseif ( preg_match( '/full|name/', $h ) ) {
				$field = 'full_name';
			} elseif ( preg_match( '/group|ministry|team|department|class/', $h ) ) {
				$field = 'group';
			}
			if ( 'skip' !== $field && isset( $used[ $field ] ) ) {
				$field = 'skip';
			}
			$used[ $field ] = true;
			$out[ $i ]      = $field;
		}
		return $out;
	}

	/**
	 * Load a held import for this user.
	 *
	 * @param string $token   Token.
	 * @param int    $user_id User id.
	 * @return array|WP_Error
	 */
	public static function load( $token, $user_id ) {
		$held = get_transient( 'simpace_import_' . sanitize_key( $token ) );
		if ( ! is_array( $held ) || (int) $held['user'] !== (int) $user_id ) {
			return new WP_Error( 'simpace_import_expired', __( 'This import expired. Upload the file again.', 'simpace' ), array( 'status' => 410 ) );
		}
		return $held;
	}

	/**
	 * Work out (and optionally apply) the import.
	 *
	 * @param array  $held     Held import.
	 * @param array  $mapping  Column index => field.
	 * @param string $mode     skip or update (for numbers already in the list).
	 * @param int    $group_id Group to add everyone to (0 for none).
	 * @param bool   $commit   Apply the changes.
	 * @return array|WP_Error new, existing, invalid, duplicates_in_file, problems, created, updated.
	 */
	public static function run( array $held, array $mapping, $mode, $group_id, $commit ) {
		$cols = array();
		foreach ( $mapping as $idx => $field ) {
			if ( in_array( $field, self::FIELDS, true ) && 'skip' !== $field ) {
				$cols[ $field ] = (int) $idx;
			}
		}
		if ( ! isset( $cols['phone'] ) ) {
			return new WP_Error( 'simpace_import_phone', __( 'Choose which column holds the phone number.', 'simpace' ), array( 'status' => 400 ) );
		}
		if ( $group_id && ! SIMPace_Groups::find( $group_id ) ) {
			return new WP_Error( 'simpace_import_group', __( 'That group no longer exists.', 'simpace' ), array( 'status' => 400 ) );
		}

		$res  = array(
			'new'                => 0,
			'existing'           => 0,
			'invalid'            => 0,
			'duplicates_in_file' => 0,
			'problems'           => array(),
			'created'            => 0,
			'updated'            => 0,
		);
		$seen = array();
		$cell = function ( $row, $field ) use ( $cols ) {
			return isset( $cols[ $field ], $row[ $cols[ $field ] ] ) ? trim( $row[ $cols[ $field ] ] ) : '';
		};

		foreach ( $held['rows'] as $n => $row ) {
			$line  = $n + 2; // Header is line 1.
			$raw   = $cell( $row, 'phone' );
			$phone = SIMPace_Contacts::normalize_phone( $raw );
			if ( ! $phone['ok'] ) {
				++$res['invalid'];
				$res['problems'][] = array(
					'row'    => $line,
					'value'  => $raw,
					'reason' => SIMPace_Contacts::phone_reason( $phone['reason'] ),
				);
				continue;
			}
			$e164 = $phone['e164'];
			if ( isset( $seen[ $e164 ] ) ) {
				++$res['duplicates_in_file'];
				continue;
			}
			$seen[ $e164 ] = true;

			$first = $cell( $row, 'first_name' );
			$last  = $cell( $row, 'last_name' );
			$full  = $cell( $row, 'full_name' );
			if ( '' !== $full && '' === $first && '' === $last ) {
				$parts = preg_split( '/\s+/', $full, 2 );
				$first = $parts[0];
				$last  = isset( $parts[1] ) ? $parts[1] : '';
			}
			$email = $cell( $row, 'email' );
			if ( '' !== $email && '' === sanitize_email( $email ) ) {
				$email = '';
			}

			$existing = SIMPace_Contacts::find_by_phone( $e164 );
			if ( $existing ) {
				++$res['existing'];
			} else {
				++$res['new'];
			}
			if ( ! $commit ) {
				continue;
			}

			$contact_id = 0;
			if ( $existing ) {
				$contact_id = (int) $existing['id'];
				if ( 'update' === $mode ) {
					$data = array();
					if ( '' !== $first || '' !== $last ) {
						$data['first_name'] = $first;
						$data['last_name']  = $last;
					}
					if ( '' !== $email ) {
						$data['email'] = $email;
					}
					if ( $data ) {
						SIMPace_Contacts::save( $data, $contact_id );
						++$res['updated'];
					}
				}
			} else {
				$saved = SIMPace_Contacts::save(
					array(
						'first_name'     => $first,
						'last_name'      => $last,
						'phone'          => $raw,
						'email'          => $email,
						'consent_source' => 'import',
					)
				);
				if ( is_wp_error( $saved ) ) {
					$res['problems'][] = array(
						'row'    => $line,
						'value'  => $raw,
						'reason' => $saved->get_error_message(),
					);
					continue;
				}
				$contact_id = (int) $saved['id'];
				++$res['created'];
			}

			if ( $contact_id ) {
				if ( $group_id ) {
					SIMPace_Groups::add_contacts( $group_id, array( $contact_id ) );
				}
				$gname = $cell( $row, 'group' );
				if ( '' !== $gname ) {
					$g = SIMPace_Groups::find_by_name( sanitize_text_field( $gname ) );
					if ( ! $g ) {
						$g = SIMPace_Groups::save( array( 'name' => $gname ) );
					}
					if ( is_array( $g ) ) {
						SIMPace_Groups::add_contacts( (int) $g['id'], array( $contact_id ) );
					}
				}
			}
		}
		$res['problems'] = array_slice( $res['problems'], 0, self::MAX_ROWS );
		return $res;
	}

	/**
	 * Make a cell safe to open in a spreadsheet (CSV injection).
	 *
	 * Valid E.164 numbers are left alone, so exported contacts stay usable.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	public static function safe_cell( $value ) {
		$value = (string) $value;
		if ( preg_match( '/^\+\d{7,15}$/', $value ) ) {
			return $value;
		}
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
