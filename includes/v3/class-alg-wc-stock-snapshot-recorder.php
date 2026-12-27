<?php
/**
 * Stock History - Recorder: writes a log row for every stock change, with the reason (order, refund, edit...).
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Recorder' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Recorder class.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_Recorder {

		/**
		 * Log.
		 *
		 * @var Alg_WC_Stock_Snapshot_Log
		 */
		public $log;

		/**
		 * Stock before the change, per product, captured before WooCommerce writes it.
		 *
		 * @var array
		 */
		protected $before = array();

		/**
		 * Row ids written in this request, per product (latest last).
		 *
		 * @var array
		 */
		protected $rows = array();

		/**
		 * Total row written with the last row of a variation in this request (variation id => row id).
		 *
		 * @var array
		 */
		protected $total_rows = array();

		/**
		 * Order context while WooCommerce changes stock for an order: array( source, order_id ).
		 *
		 * @var array|null
		 */
		protected $order_context = null;

		/**
		 * Constructor.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param Alg_WC_Stock_Snapshot_Log $log Log.
		 */
		public function __construct( $log ) {
			$this->log = $log;

			if ( ! $this->is_live() ) {
				return;
			}

			// Value before the change.
			add_action( 'woocommerce_product_before_set_stock', array( $this, 'remember_before' ) );
			add_action( 'woocommerce_variation_before_set_stock', array( $this, 'remember_before' ) );
			add_action( 'woocommerce_before_product_object_save', array( $this, 'remember_before_save' ) );

			// The change (product saves and direct stock updates from orders, REST, imports, apps).
			add_action( 'woocommerce_product_set_stock', array( $this, 'stock_set' ), PHP_INT_MAX );
			add_action( 'woocommerce_variation_set_stock', array( $this, 'stock_set' ), PHP_INT_MAX );

			// Order context (set before WooCommerce changes stock, cleared after).
			add_filter( 'woocommerce_can_reduce_order_stock', array( $this, 'order_reduce_start' ), PHP_INT_MAX, 2 );
			add_action( 'woocommerce_reduce_order_stock', array( $this, 'order_end' ) );
			add_filter( 'woocommerce_can_restore_order_stock', array( $this, 'order_restore_start' ), PHP_INT_MAX, 2 );
			add_action( 'woocommerce_restore_order_stock', array( $this, 'order_end' ) );
			add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', array( $this, 'order_item_adjust_start' ), PHP_INT_MAX, 2 );

			// Per item: attach the order to the row just written (covers any path that skipped the start filters).
			add_action( 'woocommerce_reduce_order_item_stock', array( $this, 'order_item_reduced' ), 10, 3 );
			add_action( 'woocommerce_restore_order_item_stock', array( $this, 'order_item_restored' ), 10, 4 );
			add_action( 'woocommerce_restock_refunded_item', array( $this, 'item_refunded' ), 10, 5 );
		}

		/**
		 * Record changes as they happen (option kept from 2.x: "Product update snapshots").
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public function is_live() {
			return ( 'yes' === get_option( 'alg_wc_stock_snapshot_product_update', 'yes' ) );
		}

		/**
		 * Record variations (option kept from 2.x).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public static function do_variations() {
			return ( 'yes' === get_option( 'alg_wc_stock_snapshot_include_variations', 'yes' ) );
		}

		/**
		 * Record a total line for variable products (option kept from 2.x: "Append variations").
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public static function do_parent_total() {
			return ( 'yes' === get_option( 'alg_wc_stock_snapshot_count_children', 'no' ) );
		}

		/**
		 * Record who and where (option kept from 2.x: "Extra data").
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public static function do_details() {
			return ( 'yes' === get_option( 'alg_wc_stock_snapshot_extra_data', 'yes' ) );
		}

		/**
		 * Remember the stock before a direct update.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param WC_Product $product Product.
		 */
		public function remember_before( $product ) {
			if ( $product instanceof WC_Product && ! array_key_exists( $product->get_id(), $this->before ) ) {
				$this->before[ $product->get_id() ] = ( $product->get_manage_stock() ? $product->get_stock_quantity() : null );
			}
		}

		/**
		 * Remember the stored stock before a product save.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param WC_Product $product Product.
		 */
		public function remember_before_save( $product ) {
			$id = ( $product instanceof WC_Product ) ? $product->get_id() : 0;
			if ( $id && ! array_key_exists( $id, $this->before ) ) {
				$manage = get_post_meta( $id, '_manage_stock', true );
				$stock  = get_post_meta( $id, '_stock', true );
				$this->before[ $id ] = ( 'yes' === $manage && '' !== $stock ) ? $stock : null;
			}
		}

		/**
		 * Stock was set: write the row.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param WC_Product $product Product.
		 */
		public function stock_set( $product ) {
			if ( ! $product instanceof WC_Product ) {
				return;
			}
			$id          = $product->get_id();
			$is_var      = $product->is_type( 'variation' );
			$stock       = $product->get_manage_stock() ? $product->get_stock_quantity() : null;
			$before      = array_key_exists( $id, $this->before ) ? $this->before[ $id ] : false;
			$ctx         = $this->context();
			unset( $this->before[ $id ] );

			if ( $product->is_type( 'variable' ) ) {
				$this->write_main( $product, $stock, $before, $ctx );
				return;
			}

			if ( ! $is_var || self::do_variations() ) {
				$this->write( $id, $stock, $before, $ctx, $is_var ? $product->get_parent_id() : 0 );
			}

			if ( $is_var && self::do_parent_total() ) {
				$parent_id = $product->get_parent_id();
				$parent    = $parent_id ? wc_get_product( $parent_id ) : null;
				if ( $parent ) {
					$total = self::total_stock( $parent );
					if ( is_numeric( $before ) && null !== $stock && null !== $total ) {
						$this->log->switch_level( $parent_id, $total - $stock + $before, $parent->get_manage_stock() ? $parent->get_stock_quantity() : null );
					}
					if ( ! self::do_variations() && 'adjust' === $ctx['source'] ) {
						$ctx['context'] .= ' of:' . $id; // Undo on this row would change the main product, not the variation.
					}
					// The variation has its own row: mark this one, so sums over products count the change once.
					$this->total_rows[ $id ] = $this->write( $parent_id, $total, false, $ctx, 0, self::do_variations() );
				}
			}
		}

		/**
		 * The own stock of a variable product was set. With "Total of variable products" on, its rows hold the total.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param WC_Product $product Main product.
		 * @param mixed      $stock   Own stock after (null: not tracked).
		 * @param mixed      $before  Own stock before (false: unknown, null: not tracked).
		 * @param array      $ctx     Context.
		 */
		protected function write_main( $product, $stock, $before, $ctx ) {
			$id     = $product->get_id();
			$others = self::variations_stock( $product );
			$sum    = function ( $own ) use ( $others ) {
				return ( null === $others || false === $own ) ? $own : (float) $own + $others;
			};
			$on     = self::do_parent_total();
			$new    = $on ? $sum( $stock ) : $stock;
			$old    = $on ? $sum( $before ) : $before;
			if ( false !== $before ) {
				$this->log->switch_level( $id, $old, $on ? $before : $sum( $before ) );
				if ( $on && ( null === $before ) !== ( null === $stock ) && ! Alg_WC_Stock_Snapshot_Log::same( Alg_WC_Stock_Snapshot_Log::num( $old ), Alg_WC_Stock_Snapshot_Log::num( $new ) ) ) {
					// Tracking of the own stock was turned on or off: a new level, not a change.
					$this->log->record(
						$id,
						$new,
						array(
							'source'  => $ctx['source'],
							'user_id' => $ctx['user_id'],
							'context' => $ctx['context'],
							'note'    => isset( $ctx['note'] ) ? $ctx['note'] : '',
							'before'  => null,
						)
					);
					return;
				}
			}
			$this->write( $id, $new, $old, $ctx, 0 );
		}

		/**
		 * Write a row; when the known "before" differs from the last row, first record the unexplained gap.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param int        $id        Product ID.
		 * @param mixed      $stock     Stock after.
		 * @param mixed      $before    Stock before (false: unknown).
		 * @param array      $ctx       Context.
		 * @param int        $parent_id Parent ID.
		 * @param bool       $is_total  Total of variations that have their own rows.
		 *
		 * @return int Row ID.
		 */
		protected function write( $id, $stock, $before, $ctx, $parent_id, $is_total = false ) {
			$last = $this->log->last_stock( $id );
			if ( false !== $before ) {
				$before = Alg_WC_Stock_Snapshot_Log::num( $before );
				if ( false === $last ) {
					// No history yet: the value before this change is the starting level.
					$this->log->record( $id, $before, array( 'source' => 'start', 'parent_id' => $parent_id ) );
				} elseif ( ! Alg_WC_Stock_Snapshot_Log::same( $last, $before ) ) {
					// Changed earlier without WooCommerce knowing (direct database edit, another tool).
					$this->log->record( $id, $before, array( 'source' => 'outside', 'parent_id' => $parent_id ) );
				}
			}
			$row_id = $this->log->record(
				$id,
				$stock,
				array(
					'source'    => $ctx['source'],
					'order_id'  => $ctx['order_id'],
					'user_id'   => $ctx['user_id'],
					'context'   => $ctx['context'],
					'note'      => ! empty( $ctx['note'] ) ? $ctx['note'] : self::request_note( $id, $stock, $ctx, $parent_id ),
					'parent_id' => $parent_id,
					'is_total'  => $is_total,
				)
			);
			if ( $row_id ) {
				$this->rows[ $id ][] = $row_id;
			}
			return $row_id;
		}

		/**
		 * Own text for the page or request a change came from (2.x filter), saved as the note of the row.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int   $product_id Product ID.
		 * @param mixed $stock      Stock after.
		 * @param array $ctx        Context.
		 * @param int   $parent_id  Parent ID.
		 *
		 * @return string
		 */
		protected static function request_note( $product_id, $stock, $ctx, $parent_id ) {
			if ( ! self::do_details() || ! isset( $_SERVER['REQUEST_URI'] ) || ! has_filter( 'alg_wc_stock_snapshot_request_uri_desc' ) ) {
				return '';
			}
			$data = array(
				'stock'       => $stock,
				'hook'        => ( $parent_id ? 'woocommerce_update_product_variation' : 'woocommerce_update_product' ),
				'user_id'     => get_current_user_id(),
				'request_uri' => sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ),
			);
			// phpcs:disable WordPress.Security.NonceVerification -- reading the request only to label the change.
			if ( '/wp-admin/admin-ajax.php' === $data['request_uri'] && isset( $_REQUEST['action'] ) ) {
				$data['action'] = sanitize_text_field( wp_unslash( $_REQUEST['action'] ) );
			}
			if ( isset( $_REQUEST['post_type'] ) ) {
				$data['post_type'] = sanitize_text_field( wp_unslash( $_REQUEST['post_type'] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification
			if ( $ctx['order_id'] ) {
				$data['order_id'] = $ctx['order_id'];
			}

			/**
			 * Filters the text for the request a change came from (2.x filter; from 3.0.2 on it runs when the change is saved).
			 *
			 * @param string|false $desc       Own text, or false for none.
			 * @param array        $data       stock, hook, user_id, request_uri, and when known action, post_type, order_id.
			 * @param int          $product_id Product ID.
			 * @param bool         $is_short   Short text wanted.
			 */
			$desc = apply_filters( 'alg_wc_stock_snapshot_request_uri_desc', false, $data, $product_id, true );
			return is_scalar( $desc ) ? (string) $desc : '';
		}

		/**
		 * Total stock of a variable product (its own stock plus its variations).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param WC_Product $product Product.
		 *
		 * @return float|null
		 */
		public static function total_stock( $product ) {
			$stock  = $product->get_manage_stock() ? $product->get_stock_quantity() : null;
			$others = self::variations_stock( $product );
			return ( null === $others ) ? $stock : (float) $stock + $others;
		}

		/**
		 * Stock of the variations that track their own (null: none does).
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param WC_Product $product Main product.
		 *
		 * @return float|null
		 */
		public static function variations_stock( $product ) {
			$stock = null;
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child && $child->get_manage_stock() && 'parent' !== $child->get_manage_stock() && null !== $child->get_stock_quantity() ) {
						$stock = (float) $stock + $child->get_stock_quantity();
					}
				}
			}
			return $stock;
		}

		/**
		 * Order context starts: stock reduced for an order.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param bool     $can   Pass through.
		 * @param WC_Order $order Order.
		 *
		 * @return bool
		 */
		public function order_reduce_start( $can, $order ) {
			if ( $can && $order instanceof WC_Order ) {
				$this->order_context = array( 'order', $order->get_id() );
			}
			return $can;
		}

		/**
		 * Order context starts: stock put back for a cancelled or failed order.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param bool     $can   Pass through.
		 * @param WC_Order $order Order.
		 *
		 * @return bool
		 */
		public function order_restore_start( $can, $order ) {
			if ( $can && $order instanceof WC_Order ) {
				$this->order_context = array( 'order_cancel', $order->get_id() );
			}
			return $can;
		}

		/**
		 * Order context starts: an admin edits order items and WooCommerce adjusts the stock of one item.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param bool                  $prevent Pass through.
		 * @param WC_Order_Item_Product $item    Item.
		 *
		 * @return bool
		 */
		public function order_item_adjust_start( $prevent, $item ) {
			if ( ! $prevent && is_object( $item ) && method_exists( $item, 'get_order_id' ) ) {
				$this->order_context = array( 'order_edit', $item->get_order_id() );
			}
			return $prevent;
		}

		/**
		 * Order context ends.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function order_end() {
			$this->order_context = null;
		}

		/**
		 * Attach an order to the last row written for a product in this request.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param int    $product_id Product ID.
		 * @param string $source     Source.
		 * @param int    $order_id   Order ID.
		 */
		protected function attach_order( $product_id, $source, $order_id ) {
			// The product's row and, for a variation, the total row written with it. Each row is attached once.
			$row_ids = array(
				empty( $this->rows[ $product_id ] ) ? 0 : end( $this->rows[ $product_id ] ),
				empty( $this->total_rows[ $product_id ] ) ? 0 : $this->total_rows[ $product_id ],
			);
			unset( $this->rows[ $product_id ], $this->total_rows[ $product_id ] );
			foreach ( array_filter( $row_ids ) as $row_id ) {
				$this->log->update(
					$row_id,
					array(
						'source'   => $source,
						'order_id' => (int) $order_id,
					)
				);
			}
		}

		/**
		 * Item stock reduced for an order.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param WC_Order_Item_Product $item   Item.
		 * @param array                 $change Change.
		 * @param WC_Order              $order  Order.
		 */
		public function order_item_reduced( $item, $change, $order ) {
			$product = ( is_array( $change ) && isset( $change['product'] ) ) ? $change['product'] : null;
			if ( $product instanceof WC_Product && $order instanceof WC_Order ) {
				$this->attach_order( $product->get_stock_managed_by_id(), 'order', $order->get_id() );
			}
		}

		/**
		 * Item stock restored for an order.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param WC_Order_Item_Product $item      Item.
		 * @param mixed                 $new_stock New stock.
		 * @param mixed                 $old_stock Old stock.
		 * @param WC_Order              $order     Order.
		 */
		public function order_item_restored( $item, $new_stock, $old_stock, $order ) {
			if ( is_object( $item ) && method_exists( $item, 'get_product' ) && $order instanceof WC_Order ) {
				$product = $item->get_product();
				if ( $product ) {
					$this->attach_order( $product->get_stock_managed_by_id(), 'order_cancel', $order->get_id() );
				}
			}
		}

		/**
		 * Refunded item put back in stock.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int        $product_id Product ID.
		 * @param mixed      $old_stock  Old stock.
		 * @param mixed      $new_stock  New stock.
		 * @param WC_Order   $order      Order.
		 * @param WC_Product $product    Product.
		 */
		public function item_refunded( $product_id, $old_stock, $new_stock, $order, $product = null ) {
			if ( $order instanceof WC_Order ) {
				$id = ( $product instanceof WC_Product ) ? $product->get_stock_managed_by_id() : (int) $product_id;
				$this->attach_order( $id, 'refund', $order->get_id() );
			}
		}

		/**
		 * Where the current change comes from.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array source, order_id, user_id, context
		 */
		public function context() {
			$details = self::do_details();
			$ctx     = array(
				'source'   => 'other',
				'order_id' => 0,
				'user_id'  => $details ? get_current_user_id() : 0,
				'context'  => '',
			);

			// phpcs:disable WordPress.Security.NonceVerification -- reading the request only to label the change.
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification

			if ( null !== $this->order_context ) {
				$ctx['source']   = $this->order_context[0];
				$ctx['order_id'] = (int) $this->order_context[1];
			} elseif ( did_action( 'woocommerce_product_import_before_import' ) || ( wp_doing_ajax() && 'woocommerce_do_ajax_product_import' === $action ) ) {
				$ctx['source'] = 'import';
			} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				$ctx['source']  = 'rest';
				$ctx['context'] = $details ? (string) wp_parse_url( $uri, PHP_URL_PATH ) : '';
			} elseif ( wp_doing_ajax() ) {
				switch ( $action ) {
					case 'inline-save':
						$ctx['source'] = 'quick_edit';
						break;
					case 'woocommerce_save_variations':
					case 'woocommerce_bulk_edit_variations':
						$ctx['source'] = 'edit';
						break;
					case 'woocommerce_save_order_items':
					case 'woocommerce_add_order_item':
					case 'woocommerce_remove_order_item':
					case 'woocommerce_refund_line_items':
						$ctx['source'] = 'order_edit';
						break;
					default:
						$ctx['source']  = 'other';
						$ctx['context'] = $details ? 'ajax:' . $action : '';
				}
			} elseif ( is_admin() && false !== strpos( $uri, 'edit.php' ) && isset( $_REQUEST['bulk_edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- label only.
				$ctx['source'] = 'bulk_edit';
			} elseif ( is_admin() && ( false !== strpos( $uri, 'post.php' ) || false !== strpos( $uri, 'post-new.php' ) ) ) {
				$ctx['source'] = 'edit';
			} elseif ( wp_doing_cron() ) {
				$ctx['source']  = 'other';
				$ctx['context'] = 'cron';
			} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
				$ctx['source']  = 'other';
				$ctx['context'] = 'cli';
			} elseif ( $details && '' !== $uri ) {
				$ctx['context'] = (string) wp_parse_url( $uri, PHP_URL_PATH );
			}

			/**
			 * Filters where a stock change comes from (source, order_id, user_id, context).
			 *
			 * @param array $ctx Context.
			 */
			return apply_filters( 'alg_wc_stock_snapshot_change_context', $ctx );
		}
	}

endif;
