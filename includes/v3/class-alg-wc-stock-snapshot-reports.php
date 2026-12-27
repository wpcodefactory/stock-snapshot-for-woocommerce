<?php
/**
 * Stock History - Reports: numbers for the screens, emails and AI, read from the log with indexed queries.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Reports' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Reports class.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_Reports {

		/**
		 * Sources that add stock from a delivery or a count (restocks).
		 *
		 * @var array
		 */
		const RESTOCK_SOURCES = array( 'edit', 'quick_edit', 'bulk_edit', 'import', 'rest', 'check', 'check_link', 'check_manual', 'outside', 'other', 'adjust' );

		/**
		 * Log.
		 *
		 * @var Alg_WC_Stock_Snapshot_Log
		 */
		public $log;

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
		}

		/**
		 * Who can see stock history (screens, REST): shop managers included.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return string
		 */
		public static function cap() {
			return apply_filters( 'alg_wc_stock_snapshot_capability', 'manage_woocommerce' );
		}

		/**
		 * Reasons for a manual adjustment (loaded on every request, unlike the admin class).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array
		 */
		public static function adjust_reasons() {
			return apply_filters(
				'alg_wc_stock_snapshot_adjust_reasons',
				array(
					'received' => __( 'Delivery received', 'stock-snapshot-for-woocommerce' ),
					'count'    => __( 'Stock count correction', 'stock-snapshot-for-woocommerce' ),
					'damaged'  => __( 'Damaged', 'stock-snapshot-for-woocommerce' ),
					'lost'     => __( 'Lost or stolen', 'stock-snapshot-for-woocommerce' ),
					'returned' => __( 'Customer return', 'stock-snapshot-for-woocommerce' ),
					'own_use'  => __( 'Used in store or given away', 'stock-snapshot-for-woocommerce' ),
					'other'    => __( 'Other', 'stock-snapshot-for-woocommerce' ),
				)
			);
		}

		/**
		 * Labels of the sources (plain words for merchants).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array
		 */
		public static function source_labels() {
			return array(
				'order'        => __( 'Order', 'stock-snapshot-for-woocommerce' ),
				'order_cancel' => __( 'Order cancelled', 'stock-snapshot-for-woocommerce' ),
				'refund'       => __( 'Refund', 'stock-snapshot-for-woocommerce' ),
				'order_edit'   => __( 'Order edited', 'stock-snapshot-for-woocommerce' ),
				'edit'         => __( 'Product edited', 'stock-snapshot-for-woocommerce' ),
				'quick_edit'   => __( 'Quick edit', 'stock-snapshot-for-woocommerce' ),
				'bulk_edit'    => __( 'Bulk edit', 'stock-snapshot-for-woocommerce' ),
				'import'       => __( 'Import', 'stock-snapshot-for-woocommerce' ),
				'rest'         => __( 'App or API', 'stock-snapshot-for-woocommerce' ),
				'adjust'       => __( 'Stock adjusted', 'stock-snapshot-for-woocommerce' ),
				'check'        => __( 'Daily check', 'stock-snapshot-for-woocommerce' ),
				'check_link'   => __( 'Check by link', 'stock-snapshot-for-woocommerce' ),
				'check_manual' => __( 'Check run by hand', 'stock-snapshot-for-woocommerce' ),
				'outside'      => __( 'Changed outside WooCommerce', 'stock-snapshot-for-woocommerce' ),
				'start'        => __( 'Starting level', 'stock-snapshot-for-woocommerce' ),
				'other'        => __( 'Other', 'stock-snapshot-for-woocommerce' ),
			);
		}

		/**
		 * Label of a source.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $source Source.
		 *
		 * @return string
		 */
		public static function source_label( $source ) {
			$labels = self::source_labels();
			return isset( $labels[ $source ] ) ? $labels[ $source ] : $labels['other'];
		}

		/**
		 * Local day range to GMT bounds.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $from Local Y-m-d (inclusive).
		 * @param string $to   Local Y-m-d (inclusive).
		 *
		 * @return array { from, to } GMT Y-m-d H:i:s, `to` exclusive.
		 */
		public static function bounds( $from, $to ) {
			return array(
				'from' => get_gmt_from_date( $from . ' 00:00:00' ),
				'to'   => get_gmt_from_date( gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' ),
			);
		}

		/**
		 * Today (local Y-m-d).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $days_ago Days ago.
		 *
		 * @return string
		 */
		public static function day( $days_ago = 0 ) {
			return wp_date( 'Y-m-d', time() - $days_ago * DAY_IN_SECONDS );
		}

		/**
		 * Summary of a period.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param string $from Local Y-m-d.
		 * @param string $to   Local Y-m-d.
		 *
		 * @return array sold, returned, added, removed, changes, products, by_source
		 */
		public function summary( $from, $to ) {
			$b      = self::bounds( $from, $to );
			$by     = $this->log->totals_by_source( $b + array( 'no_totals' => true ) );
			$sum    = array(
				'sold'      => 0,
				'returned'  => 0,
				'added'     => 0,
				'removed'   => 0,
				'changes'   => 0,
				'products'  => 0,
				'by_source' => $by,
			);
			foreach ( $by as $source => $t ) {
				$sum['changes'] += $t['rows'];
				if ( 'order' === $source || 'order_edit' === $source ) {
					$sum['sold']     += $t['out'] - $t['in'];
				} elseif ( 'order_cancel' === $source || 'refund' === $source ) {
					$sum['returned'] += $t['in'];
				} else {
					$sum['added']   += $t['in'];
					$sum['removed'] += $t['out'];
				}
			}
			global $wpdb;
			$table           = $wpdb->alg_wc_stock_log;
			$once            = Alg_WC_Stock_Snapshot_Log::no_totals_sql();
			$sum['products'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT product_id) FROM {$table} WHERE created_gmt >= %s AND created_gmt < %s AND change_qty IS NOT NULL{$once}", $b['from'], $b['to'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $sum;
		}

		/**
		 * Daily units for a chart: every day of the period, in and out.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param string $from Local Y-m-d.
		 * @param string $to   Local Y-m-d.
		 * @param array  $q    Extra filters (product_id, include_children).
		 *
		 * @return array Y-m-d => in, out, sold
		 */
		public function daily( $from, $to, $q = array() ) {
			$q    = array_merge( array( 'no_totals' => empty( $q['product_id'] ) ), $q, self::bounds( $from, $to ) );
			$rows = $this->log->daily( $q );
			$out  = array();
			for ( $t = strtotime( $from ); $t <= strtotime( $to ); $t += DAY_IN_SECONDS ) {
				$d         = gmdate( 'Y-m-d', $t );
				$out[ $d ] = isset( $rows[ $d ] ) ? $rows[ $d ] : array(
					'in'   => 0,
					'out'  => 0,
					'sold' => 0,
				);
			}
			return $out;
		}

		/**
		 * Products restocked in a period: units added and the last time.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $from  Local Y-m-d.
		 * @param string $to    Local Y-m-d.
		 * @param int    $limit Limit (0: all).
		 * @param bool   $with_variations Include variations.
		 *
		 * @return array rows: product_id, parent_id, added, last_gmt
		 */
		public function restocked( $from, $to, $limit = 0, $with_variations = true ) {
			global $wpdb;
			$table   = $wpdb->alg_wc_stock_log;
			$b       = self::bounds( $from, $to );
			$sources = "'" . implode( "','", array_map( 'esc_sql', self::RESTOCK_SOURCES ) ) . "'";
			$var     = $with_variations ? '' : ' AND parent_id = 0';
			$lim     = $limit ? ' LIMIT ' . (int) $limit : '';
			$var    .= $with_variations ? Alg_WC_Stock_Snapshot_Log::no_totals_sql() : ''; // The variation is listed: not its main product too.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, constant source list.
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT product_id, MAX(parent_id) AS parent_id, SUM(change_qty) AS added, MAX(created_gmt) AS last_gmt
					FROM {$table} WHERE created_gmt >= %s AND created_gmt < %s AND change_qty > 0 AND source IN ({$sources}){$var}
					GROUP BY product_id ORDER BY last_gmt DESC{$lim}",
					$b['from'],
					$b['to']
				),
				ARRAY_A
			);
			// phpcs:enable
		}

		/**
		 * Products with the biggest drops in a period (any reason).
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param string $from  Local Y-m-d.
		 * @param string $to    Local Y-m-d.
		 * @param int    $limit Limit.
		 *
		 * @return array rows: product_id, parent_id, sold, removed
		 */
		public function top_out( $from, $to, $limit = 10 ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$b     = self::bounds( $from, $to );
			$once  = Alg_WC_Stock_Snapshot_Log::no_totals_sql();
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT product_id, MAX(parent_id) AS parent_id,
					SUM(CASE WHEN source IN ('order','order_edit') THEN -change_qty ELSE 0 END) AS sold,
					SUM(CASE WHEN source NOT IN ('order','order_edit','order_cancel','refund') AND change_qty < 0 THEN -change_qty ELSE 0 END) AS removed
					FROM {$table} WHERE created_gmt >= %s AND created_gmt < %s AND change_qty IS NOT NULL{$once}
					GROUP BY product_id HAVING sold > 0 OR removed > 0 ORDER BY (sold + removed) DESC LIMIT %d",
					$b['from'],
					$b['to'],
					$limit
				),
				ARRAY_A
			);
			// phpcs:enable
		}

		/**
		 * Units sold per product over the last N days (orders minus cancellations and refunds).
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param int   $days        Days.
		 * @param array $product_ids Limit.
		 *
		 * @return array product_id => units
		 */
		public function sold_per_product( $days, $product_ids = array() ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$in    = $product_ids ? ' AND product_id IN (' . implode( ',', array_map( 'absint', $product_ids ) ) . ')' : '';
			$once  = Alg_WC_Stock_Snapshot_Log::no_totals_sql();
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT product_id, SUM(-change_qty) AS units FROM {$table}
					WHERE created_gmt >= %s AND source IN ('order','order_edit','order_cancel','refund') AND change_qty IS NOT NULL{$in}{$once}
					GROUP BY product_id",
					gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
				),
				ARRAY_A
			);
			// phpcs:enable
			$out = array();
			foreach ( (array) $rows as $r ) {
				$out[ (int) $r['product_id'] ] = max( 0, (float) $r['units'] );
			}
			return $out;
		}

		/**
		 * Products that track stock, with their current stock (from WooCommerce's lookup table).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $where Extra SQL condition on `l` (lookup) columns, built by the caller from constants.
		 * @param int    $limit Limit (0: all).
		 *
		 * @return array rows: product_id, stock_quantity, stock_status
		 */
		public function tracked( $where = '', $limit = 0 ) {
			global $wpdb;
			$lim = $limit ? ' LIMIT ' . (int) $limit : '';
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce lookup table, conditions from constants.
			return $wpdb->get_results(
				"SELECT l.product_id, l.stock_quantity, l.stock_status, p.post_parent AS parent_id FROM {$wpdb->prefix}wc_product_meta_lookup l
				JOIN {$wpdb->posts} p ON p.ID = l.product_id AND p.post_status IN ('publish','private')
				WHERE l.stock_quantity IS NOT NULL{$where} ORDER BY l.stock_quantity ASC, l.product_id ASC{$lim}",
				ARRAY_A
			);
			// phpcs:enable
		}

		/**
		 * Out of stock now, with since when (the last row that went to zero or below).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $limit Limit (0: all).
		 *
		 * @return array rows: product_id, parent_id, stock, since_gmt (or null when unknown)
		 */
		public function out_of_stock( $limit = 0 ) {
			$rows = $this->tracked( ' AND l.stock_quantity <= 0', $limit );
			if ( ! $rows ) {
				return array();
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$ids   = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, integer list.
			$since = $wpdb->get_results( "SELECT product_id, MAX(created_gmt) AS t FROM {$table} WHERE product_id IN ({$ids}) AND stock_after <= 0 AND (stock_before > 0 OR stock_before IS NULL) GROUP BY product_id", OBJECT_K );
			$out   = array();
			foreach ( $rows as $r ) {
				$pid   = (int) $r['product_id'];
				$out[] = array(
					'product_id' => $pid,
					'parent_id'  => (int) $r['parent_id'],
					'stock'      => (float) $r['stock_quantity'],
					'since_gmt'  => isset( $since[ $pid ] ) ? $since[ $pid ]->t : null,
				);
			}
			usort(
				$out,
				function ( $a, $b ) {
					return strcmp( (string) $a['since_gmt'], (string) $b['since_gmt'] );
				}
			);
			return $out;
		}

		/**
		 * Low stock now (above zero, at or under the product's low stock amount or the store's).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $limit Limit (0: all).
		 *
		 * @return array rows: product_id, parent_id, stock, threshold
		 */
		public function low_stock( $limit = 0 ) {
			$store = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
			$rows  = $this->tracked( ' AND l.stock_quantity > 0 AND l.stock_quantity <= ' . max( $store, 1000 ), 0 );
			$out   = array();
			foreach ( $rows as $r ) {
				$product = wc_get_product( (int) $r['product_id'] );
				if ( ! $product ) {
					continue;
				}
				$threshold = wc_get_low_stock_amount( $product );
				if ( (float) $r['stock_quantity'] <= $threshold ) {
					$out[] = array(
						'product_id' => (int) $r['product_id'],
						'parent_id'  => (int) $r['parent_id'],
						'stock'      => (float) $r['stock_quantity'],
						'threshold'  => (float) $threshold,
					);
					if ( $limit && count( $out ) >= $limit ) {
						break;
					}
				}
			}
			return $out;
		}

		/**
		 * Days of stock left from the sales of the last N days, for products that sold.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $days  Sales window.
		 * @param int $limit Limit (0: all).
		 *
		 * @return array rows: product_id, parent_id, stock, per_day, days_left (sorted, fewest days first)
		 */
		public function running_out( $days = 30, $limit = 0 ) {
			$sold = $this->sold_per_product( $days );
			if ( ! $sold ) {
				return array();
			}
			global $wpdb;
			$ids = implode( ',', array_map( 'intval', array_keys( $sold ) ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce lookup table, integer list.
			$stock = $wpdb->get_results( "SELECT l.product_id, l.stock_quantity, p.post_parent FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE l.product_id IN ({$ids}) AND l.stock_quantity IS NOT NULL", OBJECT_K );
			$out   = array();
			foreach ( $sold as $pid => $units ) {
				if ( $units <= 0 || ! isset( $stock[ $pid ] ) ) {
					continue;
				}
				$per_day = $units / $days;
				$now     = (float) $stock[ $pid ]->stock_quantity;
				$out[]   = array(
					'product_id' => $pid,
					'parent_id'  => (int) $stock[ $pid ]->post_parent,
					'stock'      => $now,
					'sold'       => $units,
					'per_day'    => $per_day,
					'days_left'  => ( $now <= 0 ? 0 : $now / $per_day ),
				);
			}
			usort(
				$out,
				function ( $a, $b ) {
					return ( $a['days_left'] <=> $b['days_left'] );
				}
			);
			return $limit ? array_slice( $out, 0, $limit ) : $out;
		}

		/**
		 * Days a product was out of stock in a period (from its rows).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int    $product_id Product.
		 * @param string $from       Local Y-m-d.
		 * @param string $to         Local Y-m-d.
		 *
		 * @return float Days.
		 */
		public function days_out( $product_id, $from, $to ) {
			$b     = self::bounds( $from, $to );
			$start = $this->log->stock_at( $b['from'], array( $product_id ) );
			$level = isset( $start[ $product_id ] ) ? $start[ $product_id ] : null;
			$rows  = $this->log->query(
				array_merge(
					$b,
					array(
						'product_id' => $product_id,
						'per_page'   => 5000,
						'order'      => 'ASC',
					)
				),
				false
			)['rows'];
			$t     = strtotime( $b['from'] . ' UTC' );
			$end   = min( time(), strtotime( $b['to'] . ' UTC' ) );
			$out   = 0;
			foreach ( $rows as $r ) {
				$rt = strtotime( $r['created_gmt'] . ' UTC' );
				if ( null !== $level && $level <= 0 ) {
					$out += $rt - $t;
				}
				$level = Alg_WC_Stock_Snapshot_Log::num( $r['stock_after'] );
				$t     = $rt;
			}
			if ( null !== $level && $level <= 0 && $end > $t ) {
				$out += $end - $t;
			}
			return $out / DAY_IN_SECONDS;
		}

		/**
		 * Product name for screens (variation attributes included), with SKU.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $product_id Product.
		 *
		 * @return array name, sku, edit_url, exists
		 */
		public static function product_info( $product_id ) {
			static $cache = array();
			if ( isset( $cache[ $product_id ] ) ) {
				return $cache[ $product_id ];
			}
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				$cache[ $product_id ] = array(
					/* translators: %d: product ID. */
					'name'     => sprintf( __( 'Deleted product #%d', 'stock-snapshot-for-woocommerce' ), $product_id ),
					'sku'      => '',
					'edit_url' => '',
					'exists'   => false,
				);
				return $cache[ $product_id ];
			}
			$edit_id              = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id;
			$cache[ $product_id ] = array(
				'name'     => wp_strip_all_tags( $product->get_name() ),
				'sku'      => (string) $product->get_sku(),
				'edit_url' => get_edit_post_link( $edit_id, 'raw' ),
				'exists'   => true,
			);
			return $cache[ $product_id ];
		}

		/**
		 * Product name for History, its CSV and the emails, with its categories when the 2.x filter asks for them.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int $product_id Product.
		 *
		 * @return string
		 */
		public static function report_name( $product_id ) {
			$name = self::product_info( $product_id )['name'];

			/**
			 * Filters whether the product name is followed by its categories (2.x filter).
			 *
			 * @param bool $add Add the categories.
			 */
			if ( true !== apply_filters( 'alg_wc_stock_snapshot_report_product_name_add_category_list', false ) ) {
				return $name;
			}
			$parent_id = (int) wp_get_post_parent_id( $product_id );
			$list      = wp_strip_all_tags( (string) wc_get_product_category_list( $parent_id ? $parent_id : $product_id ) );
			return ( '' === $list ? $name : sprintf( '%s (%s)', $name, $list ) );
		}
	}

endif;
