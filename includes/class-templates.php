<?php
/**
 * Saved message templates.
 *
 * Stored in one WordPress option (a short list), so no database table is needed.
 * The list logic is pure (apply_save, apply_delete) and unit tested.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Message templates.
 */
class SIMPace_Templates {

	const OPTION = 'simpace_templates';

	const MAX = 100;

	const MAX_NAME = 80;

	const MAX_BODY = 1600;

	/**
	 * All templates, newest first.
	 *
	 * @return array[] Each: id, name, body.
	 */
	public static function all() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Create or update a template.
	 *
	 * @param string $name Name.
	 * @param string $body Message text.
	 * @param int    $id   Existing id, or 0 for new.
	 * @return array|WP_Error The saved template.
	 */
	public static function save( $name, $body, $id = 0 ) {
		$res = self::apply_save( self::all(), sanitize_text_field( (string) $name ), sanitize_textarea_field( (string) $body ), (int) $id );
		if ( is_string( $res ) ) {
			$messages = array(
				'name'      => __( 'Give the template a name.', 'simpace' ),
				'name_long' => __( 'The template name is too long.', 'simpace' ),
				'body'      => __( 'The template message is empty.', 'simpace' ),
				'body_long' => __( 'The template message is too long.', 'simpace' ),
				'limit'     => __( 'You have reached the limit of saved templates. Delete one first.', 'simpace' ),
				'missing'   => __( 'Template not found.', 'simpace' ),
			);
			return new WP_Error( 'simpace_template_' . $res, $messages[ $res ], array( 'status' => 'missing' === $res ? 404 : 400 ) );
		}
		update_option( self::OPTION, $res['list'], false );
		return $res['template'];
	}

	/**
	 * Delete a template.
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$list = self::apply_delete( self::all(), (int) $id );
		if ( null === $list ) {
			return false;
		}
		update_option( self::OPTION, $list, false );
		return true;
	}

	/**
	 * Pure: the list after saving, or an error code.
	 *
	 * @param array[] $items Current list.
	 * @param string  $name Name.
	 * @param string  $body Body.
	 * @param int     $id   Existing id or 0.
	 * @return array|string array( 'list' => ..., 'template' => ... ) or name, name_long, body, body_long, limit, missing.
	 */
	public static function apply_save( array $items, $name, $body, $id = 0 ) {
		$name = trim( $name );
		$body = trim( $body );
		if ( '' === $name ) {
			return 'name';
		}
		if ( self::length( $name ) > self::MAX_NAME ) {
			return 'name_long';
		}
		if ( '' === $body ) {
			return 'body';
		}
		if ( self::length( $body ) > self::MAX_BODY ) {
			return 'body_long';
		}
		if ( $id > 0 ) {
			foreach ( $items as $i => $t ) {
				if ( (int) $t['id'] === $id ) {
					$items[ $i ] = array(
						'id'   => $id,
						'name' => $name,
						'body' => $body,
					);
					return array(
						'list'     => array_values( $items ),
						'template' => $items[ $i ],
					);
				}
			}
			return 'missing';
		}
		if ( count( $items ) >= self::MAX ) {
			return 'limit';
		}
		$max = 0;
		foreach ( $items as $t ) {
			$max = max( $max, (int) $t['id'] );
		}
		$new = array(
			'id'   => $max + 1,
			'name' => $name,
			'body' => $body,
		);
		array_unshift( $items, $new );
		return array(
			'list'     => $items,
			'template' => $new,
		);
	}

	/**
	 * Pure: the list without a template, or null when it was not there.
	 *
	 * @param array[] $items List.
	 * @param int     $id   Id.
	 * @return array[]|null
	 */
	public static function apply_delete( array $items, $id ) {
		$out = array_values(
			array_filter(
				$items,
				function ( $t ) use ( $id ) {
					return (int) $t['id'] !== $id;
				}
			)
		);
		return count( $out ) === count( $items ) ? null : $out;
	}

	/**
	 * Character length that works with or without mbstring.
	 *
	 * @param string $s Text.
	 * @return int
	 */
	private static function length( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}
}
