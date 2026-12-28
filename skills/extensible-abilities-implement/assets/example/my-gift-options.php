<?php
/**
 * Plugin Name: My Gift Options
 * Description: Example integration with WooCommerce's extensible abilities.
 * Version: 1.0.0
 * Requires Plugins: woocommerce
 */

declare( strict_types=1 );

use Automattic\WooCommerce\Abilities\AfterCompleteContext;
use Automattic\WooCommerce\Abilities\AfterSaveContext;
use Automattic\WooCommerce\Abilities\ExtensibleAbilities;
use Automattic\WooCommerce\Abilities\ValidationContext;
use Automattic\WooCommerce\Enums\ExtensibleAbilitiesResource;

defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_extensible_abilities_init', array( 'My_Gift_Options_Abilities', 'register' ) );
register_activation_hook( __FILE__, array( 'My_Gift_Options_Store', 'create_table' ) );

/**
 * The extension's own code. It has a product meta, `_my_gift_message`, and a table with the gift boxes in stock.
 */
class My_Gift_Options_Store {

	public static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'my_gift_boxes';
	}

	public static function create_table(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . ' ( product_id bigint(20) unsigned NOT NULL, boxes int(11) NOT NULL, PRIMARY KEY  (product_id) ) ENGINE=InnoDB ' . $GLOBALS['wpdb']->get_charset_collate() );
	}

	public static function save_boxes( int $product_id, ?int $boxes ): bool {
		global $wpdb;
		return false !== ( null === $boxes
			? $wpdb->delete( self::table(), array( 'product_id' => $product_id ), array( '%d' ) )
			: $wpdb->replace( self::table(), array( 'product_id' => $product_id, 'boxes' => $boxes ), array( '%d', '%d' ) ) );
	}

	/** Boxes by product ID, only for the products that have a row. */
	public static function get_boxes( array $product_ids ): array {
		global $wpdb;
		if ( empty( $product_ids ) ) {
			return array();
		}
		$ids  = implode( ',', array_map( 'absint', $product_ids ) );
		$rows = $wpdb->get_results( 'SELECT product_id, boxes FROM ' . self::table() . " WHERE product_id IN ( $ids )" ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( 'intval', array_column( $rows, 'boxes', 'product_id' ) );
	}

	public static function find_products_with_boxes( int $minimum ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM ' . self::table() . ' WHERE boxes >= %d', $minimum ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}

/**
 * The integration.
 */
class My_Gift_Options_Abilities {

	public static function register(): void {
		// Any 11.6 version. Without "-dev", the check refuses the betas and release candidates of 11.6.
		// An extension that requires WooCommerce 11.6 leaves this out.
		if ( version_compare( WC_VERSION, '11.6.0-dev', '<' ) ) {
			return;
		}

		// In the method and not in a class constant, which would be a fatal error on a version without this class.
		$product_args = array(
			'resource'  => ExtensibleAbilitiesResource::PRODUCT,
			'namespace' => 'my-gift-options',
		);

		// A value on the object. stage_callback sets it in memory, and Core saves it with the product.
		ExtensibleAbilities::register_field(
			$product_args + array(
				'field'             => 'gift_message',
				'get_callback'      => static function ( WC_Product $product ) {
					$message = (string) $product->get_meta( '_my_gift_message' );
					return '' === $message ? null : $message;
				},
				'output_schema'     => array(
					'type'        => 'string',
					'description' => 'Message printed on the gift card. Left out when the product has none.',
				),
				'input_schema'      => array(
					'description' => 'Message printed on the gift card. null removes it.',
					'anyOf'       => array(
						array( 'type' => 'string', 'maxLength' => 200 ),
						array( 'type' => 'null' ),
					),
				),
				'validate_callback' => static function ( WC_Product $product, ?string $value ) {
					if ( null !== $value && '' === trim( $value ) ) {
						return new WP_Error( 'empty_gift_message', 'gift_message is empty. Send a text, or null to remove the message.' );
					}
					return null;
				},
				'stage_callback'    => static function ( WC_Product $product, ?string $value ): void {
					if ( null === $value ) {
						$product->delete_meta_data( '_my_gift_message' );
					} else {
						$product->update_meta_data( '_my_gift_message', sanitize_text_field( $value ) );
					}
				},
			)
		);

		// A value in the extension's own table. after_save_callback writes it, once the product has its ID.
		ExtensibleAbilities::register_field(
			$product_args + array(
				'field'               => 'gift_boxes',
				'get_callback'        => static function ( WC_Product $product, $entry ) {
					// $entry comes from the prime callback in a list, and is null in the response of a write.
					$entry = $entry ?? self::load_boxes( array( $product ) )[ $product->get_id() ] ?? array();
					return $entry['boxes'] ?? null;
				},
				'output_schema'       => array(
					'type'        => 'integer',
					'description' => 'Gift boxes in stock for the product. Left out when they are not counted.',
				),
				'input_schema'        => array(
					'description' => 'Gift boxes in stock for the product. null stops counting them.',
					'anyOf'       => array(
						array( 'type' => 'integer', 'minimum' => 0 ),
						array( 'type' => 'null' ),
					),
				),
				'after_save_callback' => static function ( WC_Product $product, ?int $value ) {
					return My_Gift_Options_Store::save_boxes( $product->get_id(), $value )
						? null
						: new WP_Error( 'gift_boxes_not_saved', 'The gift boxes could not be saved, so the product was not changed.' );
				},
			)
		);

		// One query for a whole list, instead of one per product.
		ExtensibleAbilities::register_prime( $product_args + array( 'callback' => array( __CLASS__, 'load_boxes' ) ) );

		ExtensibleAbilities::register_query_filter(
			$product_args + array(
				'filter'   => 'min_gift_boxes',
				'schema'   => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Only products with at least this many gift boxes.',
				),
				'callback' => static fn( int $value ) => array( 'include_ids' => My_Gift_Options_Store::find_products_with_boxes( $value ) ),
			)
		);

		// A rule across the whole object. It also runs when the call sends none of the fields above.
		ExtensibleAbilities::register_validator(
			$product_args + array(
				'callback' => static function ( ValidationContext $context ) {
					$product = $context->object();
					// A stored product can already break the rule, so check it only when the call changes one of its two parts.
					$changed = array_key_exists( 'virtual', $product->get_changes() ) || array_key_exists( 'gift_message', $context->sent( $product ) );
					if ( ! $context->deleting() && $changed && $product->is_virtual() && '' !== (string) $product->get_meta( '_my_gift_message' ) ) {
						return new WP_Error( 'virtual_gift', 'A virtual product cannot have a gift message. Send gift_message: null, or virtual: false.' );
					}
					return null;
				},
			)
		);

		// Rows of deleted products. A trashed product keeps its row, because it can be restored.
		ExtensibleAbilities::register_after_save(
			$product_args + array(
				'callback' => static function ( AfterSaveContext $context ) {
					foreach ( $context->deleted() as $product ) {
						if ( ! My_Gift_Options_Store::save_boxes( $product->get_id(), null ) ) {
							return new WP_Error( 'gift_boxes_not_deleted', 'The gift boxes could not be deleted, so the product was not deleted.' );
						}
					}
					return null;
				},
			)
		);

		// Side effects, once the change is final.
		ExtensibleAbilities::register_after_complete(
			$product_args + array(
				'callback' => static function ( AfterCompleteContext $context ): void {
					foreach ( $context->saved() as $product ) {
						if ( array_key_exists( 'gift_boxes', $context->sent( $product ) ) ) {
							as_enqueue_async_action( 'my_gift_options_sync_stock', array( $product->get_id() ), 'my-gift-options', true );
						}
					}
				},
			)
		);
	}

	/**
	 * @param WC_Product[] $products Products to load the boxes of.
	 * @return array<int, array{boxes: int}> Entries by product ID, only for the products that have boxes.
	 */
	public static function load_boxes( array $products ): array {
		$ids = array_map( static fn( $product ) => $product->get_id(), $products );
		return array_map( static fn( $boxes ) => array( 'boxes' => $boxes ), My_Gift_Options_Store::get_boxes( $ids ) );
	}
}
