<?php
/**
 * Stock Snapshot for WooCommerce - Shortcodes Class
 *
 * @version 3.0.0
 * @since   1.2.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot\Shortcodes
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Shortcodes' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Shortcodes class.
	 *
	 * @version 3.0.0
	 * @since   1.2.0
	 */
	class Alg_WC_Stock_Snapshot_Shortcodes {

		/**
		 * Constructor.
		 *
		 * @version 3.0.0
		 * @since   1.2.0
		 */
		public function __construct() {
			add_shortcode( 'alg_wc_stock_snapshot_restocked', array( $this, 'stock_snapshot_restocked_shortcode' ) );
			add_action( 'alg_wc_stock_snapshot_logged', array( $this, 'clear_cache' ) );
		}

		/**
		 * Cache group version (bumped when the log changes, so cached lists expire at once).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return string
		 */
		protected function cache_version() {
			$v = get_option( 'alg_wc_stock_snapshot_restocked_ver', '' );
			if ( '' === $v ) {
				$v = (string) time();
				update_option( 'alg_wc_stock_snapshot_restocked_ver', $v, false );
			}
			return $v;
		}

		/**
		 * The log changed: cached lists are stale. Writes at most once a minute.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function clear_cache() {
			$v = (int) get_option( 'alg_wc_stock_snapshot_restocked_ver', 0 );
			if ( time() - $v >= MINUTE_IN_SECONDS ) {
				update_option( 'alg_wc_stock_snapshot_restocked_ver', (string) time(), false );
			}
		}

		/**
		 * Restocked products shortcode.
		 *
		 * Attributes (2.x): min_stock_diff, columns, paginate, new_stock, total_snapshots, orderby, order, not_found_msg.
		 * New in 3.0.0: days (restocked in the last N days; replaces total_snapshots when set), limit.
		 * Since 3.0.0 only changes are stored, so total_snapshots counts the last N stock changes of each product.
		 *
		 * @version 3.0.0
		 * @since   1.1.0
		 *
		 * @param array $atts Shortcode attributes.
		 *
		 * @return string
		 */
		public function stock_snapshot_restocked_shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'min_stock_diff'  => 1,
					'columns'         => 4,
					'paginate'        => 'no',
					'new_stock'       => 'no',
					'total_snapshots' => 1,
					'days'            => 0,
					'limit'           => -1,
					'orderby'         => 'name',
					'order'           => 'ASC',
					'not_found_msg'   => '<p>' . __( 'No restocked products found.', 'stock-snapshot-for-woocommerce' ) . '</p>',
				),
				$atts,
				'alg_wc_stock_snapshot_restocked'
			);

			$ids = $this->get_ids( $atts );

			// Perfect Brands filter from the shop URL: only applied to the cached list, never part of the cache key.
			if ( $ids && isset( $_REQUEST['pwb-brand-filter'] ) && taxonomy_exists( 'pwb-brand' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public shop filter, read only.
				$slugs = array_filter( array_map( 'sanitize_title', explode( ',', sanitize_text_field( wp_unslash( $_REQUEST['pwb-brand-filter'] ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public shop filter, read only.
				if ( $slugs ) {
					$in  = get_objects_in_term(
						array_map(
							function ( $slug ) {
								$term = get_term_by( 'slug', $slug, 'pwb-brand' );
								return $term ? (int) $term->term_id : 0;
							},
							array_slice( $slugs, 0, 20 )
						),
						'pwb-brand'
					);
					$ids = is_wp_error( $in ) ? array() : array_values( array_intersect( $ids, array_map( 'intval', $in ) ) );
				}
			}

			if ( (int) $atts['limit'] > 0 ) {
				$ids = array_slice( $ids, 0, (int) $atts['limit'] );
			}

			if ( empty( $ids ) ) {
				return wp_kses_post( $atts['not_found_msg'] );
			}

			return do_shortcode(
				'[products' .
					' ids="' . implode( ',', array_map( 'absint', $ids ) ) . '"' .
					' limit="-1"' .
					' columns="' . absint( $atts['columns'] ) . '"' .
					' orderby="post__in"' .
					' paginate="' . ( wc_string_to_bool( $atts['paginate'] ) ? 'true' : 'false' ) . '"' .
				']'
			);
		}

		/**
		 * Product ids for the attributes (cached for an hour, not autoloaded, keyed only by shortcode attributes).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $atts Attributes.
		 *
		 * @return int[]
		 */
		public function get_ids( $atts ) {
			$key_atts = array(
				'min'   => (float) $atts['min_stock_diff'],
				'new'   => wc_string_to_bool( $atts['new_stock'] ),
				'total' => max( 1, (int) $atts['total_snapshots'] ),
				'days'  => max( 0, (int) $atts['days'] ),
				'by'    => sanitize_key( $atts['orderby'] ),
				'ord'   => ( 'DESC' === strtoupper( $atts['order'] ) ? 'DESC' : 'ASC' ),
			);
			$key      = 'alg_wc_stock_snapshot_rs_' . md5( wp_json_encode( $key_atts ) . $this->cache_version() );
			$ids      = get_transient( $key );
			if ( is_array( $ids ) ) {
				return $ids;
			}
			$ids = $this->compute( $key_atts );
			set_transient( $key, $ids, HOUR_IN_SECONDS ); // With an expiry, so not autoloaded.
			return $ids;
		}

		/**
		 * Compute the list.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $a Normalized attributes.
		 *
		 * @return int[]
		 */
		protected function compute( $a ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;

			// Candidates: products (not variations) in stock now that have history.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table and WooCommerce lookup table; result cached by the caller.
			$candidates = $wpdb->get_col(
				"SELECT DISTINCT l.product_id FROM {$table} l
				JOIN {$wpdb->prefix}wc_product_meta_lookup m ON m.product_id = l.product_id AND m.stock_status = 'instock'
				JOIN {$wpdb->posts} p ON p.ID = l.product_id AND p.post_type = 'product' AND p.post_status = 'publish'"
			);
			$found = array();
			foreach ( array_map( 'intval', $candidates ) as $pid ) {
				if ( $a['days'] ) {
					$since  = gmdate( 'Y-m-d H:i:s', time() - $a['days'] * DAY_IN_SECONDS );
					$start  = $this->log_stock_at( $pid, $since );
					$latest = $this->log_rows( $pid, 1 );
					if ( ! $latest ) {
						continue;
					}
					$now = (float) $latest[0]['stock_after'];
					if ( false === $start ) {
						if ( $a['new'] && $now > 0 && $latest[0]['created_gmt'] >= $since ) {
							$found[ $pid ] = $latest[0]['created_gmt'];
						}
						continue;
					}
					if ( $now - (float) $start >= $a['min'] ) {
						$found[ $pid ] = $this->last_rise_time( $pid, $since );
					}
					continue;
				}

				// 2.x rule on the last N+1 rows: latest stock minus an earlier one reaches the minimum.
				$rows  = array_reverse( $this->log_rows( $pid, $a['total'] + 1 ) );
				$count = count( $rows );
				if ( 1 === $count ) {
					if ( $a['new'] && (float) $rows[0]['stock_after'] > 0 && $this->is_only_row( $pid ) ) {
						$found[ $pid ] = $rows[0]['created_gmt'];
					}
					continue;
				}
				$latest = (float) $rows[ $count - 1 ]['stock_after'];
				for ( $i = 1; $i <= $a['total'] && $i < $count; $i++ ) {
					$check = $count - ( $i + 1 );
					if ( $latest - (float) $rows[ $check ]['stock_after'] >= $a['min'] ) {
						$found[ $pid ] = $rows[ $check + 1 ]['created_gmt'];
						break;
					}
				}
			}
			// phpcs:enable

			if ( ! $found ) {
				return array();
			}

			if ( 'last_restocked' === $a['by'] ) {
				if ( 'ASC' === $a['ord'] ) {
					asort( $found );
				} else {
					arsort( $found );
				}
				return array_map( 'intval', array_keys( $found ) );
			}

			// Same ordering as 2.x (wc_get_products orderby/order on the found ids).
			return array_map(
				'intval',
				wc_get_products(
					array(
						'include' => array_keys( $found ),
						'limit'   => -1,
						'return'  => 'ids',
						'orderby' => $a['by'],
						'order'   => $a['ord'],
					)
				)
			);
		}

		/**
		 * Last rows of a product, newest first.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $pid   Product.
		 * @param int $limit Rows.
		 *
		 * @return array
		 */
		protected function log_rows( $pid, $limit ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $wpdb->get_results( $wpdb->prepare( "SELECT stock_after, created_gmt FROM {$table} WHERE product_id = %d ORDER BY created_gmt DESC, id DESC LIMIT %d", $pid, $limit ), ARRAY_A );
		}

		/**
		 * Is the product's history a single row?
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $pid Product.
		 *
		 * @return bool
		 */
		protected function is_only_row( $pid ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT created_gmt, context FROM {$table} WHERE product_id = %d ORDER BY created_gmt DESC, id DESC LIMIT 2", $pid ), ARRAY_A );
			if ( 1 !== count( $rows ) ) {
				return false;
			}
			// Imported from 2.x: new only when 2.x had a single snapshot (unchanged snapshots are not stored any more).
			if ( 0 === strpos( $rows[0]['context'], 'v2:#' ) ) {
				return ( 0 === strpos( $rows[0]['context'], 'v2:#1 ' ) );
			}
			// Recorded by 3.x: new until the next stock check (2.x: until the next snapshot).
			$last = get_option( 'alg_wc_stock_snapshot_last_check', array() );
			return ( empty( $last['time'] ) || strtotime( $rows[0]['created_gmt'] . ' UTC' ) >= (int) $last['time'] - HOUR_IN_SECONDS );
		}

		/**
		 * Stock at a moment from the log (false when unknown).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int    $pid Product.
		 * @param string $gmt GMT date.
		 *
		 * @return float|false
		 */
		protected function log_stock_at( $pid, $gmt ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$v = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(stock_after, 0) FROM {$table} WHERE product_id = %d AND created_gmt < %s ORDER BY created_gmt DESC, id DESC LIMIT 1", $pid, $gmt ) );
			return ( null === $v ) ? false : (float) $v;
		}

		/**
		 * Time of the last rise since a date.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int    $pid   Product.
		 * @param string $since GMT date.
		 *
		 * @return string
		 */
		protected function last_rise_time( $pid, $since ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created_gmt) FROM {$table} WHERE product_id = %d AND created_gmt >= %s AND change_qty > 0", $pid, $since ) );
		}

		/**
		 * Sort last restocked ascending (2.x public method).
		 *
		 * @version 2.3.0
		 * @since   1.1.3
		 *
		 * @param array $a First array.
		 * @param array $b Second array.
		 *
		 * @return int Comparison result.
		 */
		public function sort_last_restocked_asc( $a, $b ) {
			return ( $a['time'] === $b['time'] ? 0 : ( $a['time'] < $b['time'] ? -1 : 1 ) );
		}

		/**
		 * Sort last restocked descending (2.x public method).
		 *
		 * @version 2.3.0
		 * @since   1.1.3
		 *
		 * @param array $a First array.
		 * @param array $b Second array.
		 *
		 * @return int Comparison result.
		 */
		public function sort_last_restocked_desc( $a, $b ) {
			return ( $a['time'] === $b['time'] ? 0 : ( $a['time'] > $b['time'] ? -1 : 1 ) );
		}
	}

endif;

return new Alg_WC_Stock_Snapshot_Shortcodes();
