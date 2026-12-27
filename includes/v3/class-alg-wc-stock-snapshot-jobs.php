<?php
/**
 * Stock History - Background jobs: import of 2.x history, the stock check (periodic, by link, by hand) and pruning.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Jobs' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Jobs class.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_Jobs {

		/**
		 * Products per batch.
		 *
		 * @var int
		 */
		const BATCH = 200;

		/**
		 * Action Scheduler group.
		 *
		 * @var string
		 */
		const GROUP = 'stock-snapshot-for-woocommerce';

		/**
		 * Import state option: status (pending|running|done), last_id, items, rows, started, finished.
		 *
		 * @var string
		 */
		const IMPORT_OPTION = 'alg_wc_stock_snapshot_import';

		/**
		 * Check state option: status (idle|running), last_id, index, items, changes, started, finished, by.
		 *
		 * @var string
		 */
		const CHECK_OPTION = 'alg_wc_stock_snapshot_check';

		/**
		 * State of the one-time pass over rows saved before 3.0.2: status (running|done), last_id.
		 *
		 * @var string
		 */
		const REPAIR_OPTION = 'alg_wc_stock_snapshot_repair';

		/**
		 * Periodic action (name kept from 2.x so existing schedules keep running).
		 *
		 * @var string
		 */
		const PERIODIC_ACTION = 'alg_wc_stock_snapshot_action';

		/**
		 * Periodic action name (2.x property `action_scheduler->action`).
		 *
		 * @var string
		 */
		public $action = self::PERIODIC_ACTION;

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

			add_action( 'alg_wc_stock_snapshot_import_batch', array( $this, 'import_batch' ) );
			add_action( 'alg_wc_stock_snapshot_check_batch', array( $this, 'check_batch' ) );
			add_action( 'alg_wc_stock_snapshot_repair_batch', array( $this, 'repair_batch' ) );
			add_action( 'alg_wc_stock_snapshot_prune', array( $this, 'prune' ) );

			// Periodic check: same action, option and interval as 2.x.
			if ( 'yes' === get_option( 'alg_wc_stock_snapshot_action_scheduler', 'yes' ) ) {
				add_action( 'init', array( $this, 'schedule_periodic' ) );
				add_action( self::PERIODIC_ACTION, array( $this, 'run_periodic' ) );
			} else {
				add_action( 'init', array( $this, 'unschedule_periodic' ) );
			}
			add_action( 'init', array( $this, 'schedule_prune' ) );

			// Check by link (2.x "Allow snapshots via URL").
			if ( 'yes' === get_option( 'alg_wc_stock_snapshot_url', 'no' ) ) {
				add_action( 'init', array( $this, 'check_by_link' ) );
			}

			register_deactivation_hook( ALG_WC_STOCK_SNAPSHOT_FILE, array( $this, 'deactivate' ) );

			// 2.x used WP-Cron before Action Scheduler.
			if ( wp_next_scheduled( 'alg_wc_stock_snapshot' ) ) {
				wp_clear_scheduled_hook( 'alg_wc_stock_snapshot' );
			}
		}

		/**
		 * Interval in seconds (2.x option; at least 1 hour from 3.0.0 on, see COMPAT).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return int
		 */
		public static function interval() {
			return max( HOUR_IN_SECONDS, (int) get_option( 'alg_wc_stock_snapshot_action_scheduler_interval', DAY_IN_SECONDS ) );
		}

		/**
		 * Schedule the periodic check (keeps the 2.x action and its args, so the existing schedule is reused).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function schedule_periodic() {
			if ( ! function_exists( 'as_has_scheduled_action' ) ) {
				return;
			}
			$interval = self::interval();
			if ( false === as_has_scheduled_action( self::PERIODIC_ACTION, array( $interval ) ) ) {
				as_unschedule_all_actions( self::PERIODIC_ACTION );
				as_schedule_recurring_action( time() + $interval, $interval, self::PERIODIC_ACTION, array( $interval ) );
			}
		}

		/**
		 * Remove the periodic check.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function unschedule_periodic() {
			if ( function_exists( 'as_unschedule_all_actions' ) && function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::PERIODIC_ACTION ) ) {
				as_unschedule_all_actions( self::PERIODIC_ACTION );
			}
		}

		/**
		 * Deactivation: stop our scheduled work (history stays).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function deactivate() {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::PERIODIC_ACTION );
				as_unschedule_all_actions( 'alg_wc_stock_snapshot_check_batch' );
				as_unschedule_all_actions( 'alg_wc_stock_snapshot_repair_batch' );
				as_unschedule_all_actions( 'alg_wc_stock_snapshot_prune' );
				as_unschedule_all_actions( 'alg_wc_stock_snapshot_report_email_action' );
				as_unschedule_all_actions( 'alg_wc_stock_snapshot_digest' );
			}
		}

		/**
		 * Periodic run.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function run_periodic() {
			$this->start_check( 'schedule' );
		}

		/**
		 * Check by link: `?alg_wc_stock_snapshot=<key>` (2.x address kept).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function check_by_link() {
			if ( ! isset( $_GET['alg_wc_stock_snapshot'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- secret key link for server cron, checked below.
				return;
			}
			$given = sanitize_text_field( wp_unslash( $_GET['alg_wc_stock_snapshot'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- secret key link.
			$key   = (string) get_option( 'alg_wc_stock_snapshot_url_secret', '' );
			if ( strlen( $key ) < 8 || ! hash_equals( $key, $given ) ) {
				status_header( 403 );
				nocache_headers();
				die( esc_html__( 'Invalid URL secret key.', 'stock-snapshot-for-woocommerce' ) );
			}
			$started = $this->start_check( 'link' );
			nocache_headers();
			die( esc_html( $started ? __( 'Stock check started.', 'stock-snapshot-for-woocommerce' ) : __( 'A stock check is already running.', 'stock-snapshot-for-woocommerce' ) ) );
		}

		/**
		 * Is a check running?
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public function check_running() {
			$state = get_option( self::CHECK_OPTION, array() );
			if ( empty( $state['status'] ) || 'running' !== $state['status'] ) {
				return false;
			}
			// A run that stalled for 2 hours is considered finished.
			return ( ! empty( $state['touched'] ) && ( time() - (int) $state['touched'] ) < 2 * HOUR_IN_SECONDS );
		}

		/**
		 * Start a stock check (compares every product's stock with its last row and records differences).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $by schedule|link|manual.
		 * @param bool   $now Run the first batch in this request (manual runs on small stores).
		 *
		 * @return bool Started.
		 */
		public function start_check( $by = 'manual', $now = false ) {
			if ( $this->check_running() ) {
				return false;
			}
			update_option(
				self::CHECK_OPTION,
				array(
					'status'  => 'running',
					'by'      => $by,
					'last_id' => 0,
					'index'   => 0,
					'items'   => 0,
					'changes' => 0,
					'started' => time(),
					'touched' => time(),
				),
				false
			);

			/** This action is documented in 2.x: fires when a full stock snapshot starts. */
			do_action( 'alg_wc_stock_snapshot_take_snapshot_start' );

			if ( $now || ! function_exists( 'as_enqueue_async_action' ) ) {
				$this->check_batch();
			} else {
				as_enqueue_async_action( 'alg_wc_stock_snapshot_check_batch', array(), self::GROUP );
			}
			return true;
		}

		/**
		 * One batch of the stock check.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 */
		public function check_batch() {
			$state = get_option( self::CHECK_OPTION, array() );
			if ( empty( $state['status'] ) || 'running' !== $state['status'] ) {
				return;
			}
			if ( $this->import_needed() && function_exists( 'as_schedule_single_action' ) ) {
				// Compare with imported history, not with nothing: wait for the import of 2.x history.
				$this->start_import();
				$state['touched'] = time();
				update_option( self::CHECK_OPTION, $state, false );
				as_schedule_single_action( time() + 5 * MINUTE_IN_SECONDS, 'alg_wc_stock_snapshot_check_batch', array(), self::GROUP );
				return;
			}
			$do_variations = Alg_WC_Stock_Snapshot_Recorder::do_variations();
			$do_total      = Alg_WC_Stock_Snapshot_Recorder::do_parent_total();
			$source        = ( 'link' === $state['by'] ? 'check_link' : ( 'manual' === $state['by'] ? 'check_manual' : 'check' ) );
			$ids           = $this->product_ids_after( (int) $state['last_id'], self::BATCH );

			foreach ( $ids as $product_id ) {
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					continue;
				}
				$items = array( $product );
				if ( $do_variations && $product->is_type( 'variable' ) ) {
					foreach ( $product->get_children() as $child_id ) {
						$child = wc_get_product( $child_id );
						if ( $child ) {
							$items[] = $child;
						}
					}
				}
				$total_row = 0; // Total row of a main product that also has its own stock.
				$total_qty = 0;
				$child_qty = 0;
				foreach ( $items as $item ) {
					$is_parent = ( $item === $product );
					$is_total  = ( $is_parent && $do_total && $do_variations && $product->is_type( 'variable' ) );
					$stock     = ( $is_parent && $do_total && $product->is_type( 'variable' ) ) ?
						Alg_WC_Stock_Snapshot_Recorder::total_stock( $product ) :
						( $item->get_manage_stock() && ( $is_parent || 'parent' !== $item->get_manage_stock() ) ? $item->get_stock_quantity() : null );
					if ( $is_parent && $product->is_type( 'variable' ) && ! Alg_WC_Stock_Snapshot_Log::same( Alg_WC_Stock_Snapshot_Log::num( $stock ), $this->log->last_stock( $product_id ) ) ) {
						$own = $product->get_manage_stock() ? $product->get_stock_quantity() : null;
						$this->log->switch_level( $product_id, $stock, $do_total ? $own : Alg_WC_Stock_Snapshot_Recorder::total_stock( $product ) );
					}
					$prev      = $this->log->last_stock( $item->get_id() );
					$row       = $this->log->record(
						$item->get_id(),
						$stock,
						array(
							'source'    => $source,
							'parent_id' => $is_parent ? 0 : $product->get_id(),
							'is_total'  => ( $is_total && ! $product->get_manage_stock() ),
						)
					);
					if ( $row ) {
						$qty = ( is_numeric( $prev ) && null !== $stock ) ? $stock - $prev : 0;
						if ( ! $is_parent ) {
							$child_qty += $qty;
						} elseif ( $is_total && $product->get_manage_stock() ) {
							$total_row = $row;
							$total_qty = $qty;
						}
						++$state['changes'];
					}

					/** Fires per product in a full check, same arguments as 2.x (prev_stock is "-" when unknown). */
					do_action( 'alg_wc_stock_snapshot_take_snapshot_product', $item->get_id(), $item, $stock, (int) $state['index'], ( false === $prev ? '-' : $prev ) );
					++$state['index'];
					++$state['items'];
				}
				if ( $total_row && $child_qty && Alg_WC_Stock_Snapshot_Log::same( (float) $total_qty, (float) $child_qty ) ) {
					$this->log->mark_total( $total_row, '' ); // Only its variations changed.
				}
				$state['last_id'] = $product_id;
			}

			$this->log->flush();
			$state['touched'] = time();

			if ( count( $ids ) < self::BATCH ) {
				$state['status']   = 'idle';
				$state['finished'] = time();
				update_option( self::CHECK_OPTION, $state, false );
				update_option( 'alg_wc_stock_snapshot_last_check', array( 'time' => time(), 'items' => $state['items'], 'changes' => $state['changes'], 'by' => $state['by'] ), false );

				/** Fires when a full stock snapshot ends (2.x). */
				do_action( 'alg_wc_stock_snapshot_take_snapshot_end' );
				return;
			}

			update_option( self::CHECK_OPTION, $state, false );
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( 'alg_wc_stock_snapshot_check_batch', array(), self::GROUP );
			} else {
				$this->check_batch();
			}
		}

		/**
		 * Product ids (not variations) after an id, any status but trash.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $after Last id done.
		 * @param int $limit Limit.
		 *
		 * @return int[]
		 */
		protected function product_ids_after( $after, $limit ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset paging over products for a background job.
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status NOT IN ('trash','auto-draft') AND ID > %d ORDER BY ID ASC LIMIT %d", $after, $limit ) ) );
		}

		/*
		 * Import of 2.x history.
		 */

		/**
		 * Does 2.x history exist that was not imported yet?
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public function import_needed() {
			$state = get_option( self::IMPORT_OPTION, array() );
			return ( empty( $state['status'] ) || 'done' !== $state['status'] );
		}

		/**
		 * Start the import (once; safe to call again).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param bool $now Run the first batch in this request.
		 */
		public function start_import( $now = false ) {
			$state = get_option( self::IMPORT_OPTION, array() );
			if ( ! empty( $state['status'] ) && 'done' === $state['status'] ) {
				return;
			}
			if ( empty( $state['status'] ) ) {
				global $wpdb;
				$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_alg_wc_stock_snapshot'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time import count.
				$state = array(
					'status'  => ( $total ? 'running' : 'done' ),
					'last_id' => 0,
					'items'   => 0,
					'total'   => $total,
					'rows'    => 0,
					'started' => time(),
				);
				if ( ! $total ) {
					$state['finished'] = time();
				}
				update_option( self::IMPORT_OPTION, $state, false );
				if ( ! $total ) {
					return;
				}
			}
			if ( $now || ! function_exists( 'as_enqueue_async_action' ) ) {
				$this->import_batch();
			} elseif ( ! as_has_scheduled_action( 'alg_wc_stock_snapshot_import_batch' ) ) {
				as_enqueue_async_action( 'alg_wc_stock_snapshot_import_batch', array(), self::GROUP );
			}
		}

		/**
		 * One import batch: 2.x rows of up to BATCH products become log rows (only changes; the first row is the
		 * starting level). 2.x meta is left untouched, so going back to 2.3.1 keeps working.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function import_batch() {
			$state = get_option( self::IMPORT_OPTION, array() );
			if ( empty( $state['status'] ) || 'running' !== $state['status'] ) {
				return;
			}
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- background import, keyset paging.
			$metas = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_alg_wc_stock_snapshot' AND meta_id > %d ORDER BY meta_id ASC LIMIT %d", (int) $state['last_id'], self::BATCH ), ARRAY_A );

			$already = $this->imported_products( wp_list_pluck( $metas, 'post_id' ) );

			foreach ( $metas as $meta ) {
				$state['last_id'] = (int) $meta['meta_id'];
				++$state['items'];
				$product_id = (int) $meta['post_id'];
				if ( isset( $already[ $product_id ] ) ) {
					continue; // Imported by an earlier, interrupted run.
				}
				$rows = maybe_unserialize( $meta['meta_value'] );
				if ( ! is_array( $rows ) || ! $rows ) {
					continue;
				}
				ksort( $rows, SORT_NUMERIC );
				$parent_id = (int) wp_get_post_parent_id( $product_id );
				$prev      = false;
				foreach ( $rows as $time => $row ) {
					$stock = is_array( $row ) ? ( isset( $row['stock'] ) ? $row['stock'] : null ) : $row;
					$stock = Alg_WC_Stock_Snapshot_Log::num( $stock );
					if ( false === $prev ) {
						$args            = self::legacy_args( $row );
						$args['context'] = '#' . count( $rows ) . ' ' . $args['context']; // 2.x row count: the "new stock" rule of the shortcode needs it.
						$this->insert_legacy( $product_id, $parent_id, (int) $time, null, $stock, $args, true );
						++$state['rows'];
						$prev = $stock;
						continue;
					}
					if ( Alg_WC_Stock_Snapshot_Log::same( $prev, $stock ) ) {
						continue; // Unchanged snapshot.
					}
					$args = self::legacy_args( $row );
					$this->insert_legacy( $product_id, $parent_id, (int) $time, $prev, $stock, $args, ( null === $prev ) );
					++$state['rows'];
					$prev = $stock;
				}
			}

			$this->log->flush();
			if ( count( $metas ) < self::BATCH ) {
				$state['status']   = 'done';
				$state['finished'] = time();
				update_option( self::IMPORT_OPTION, $state, false );
				return;
			}
			update_option( self::IMPORT_OPTION, $state, false );
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( 'alg_wc_stock_snapshot_import_batch', array(), self::GROUP );
			} else {
				$this->import_batch();
			}
		}

		/**
		 * Products that already have imported rows.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $ids Product ids.
		 *
		 * @return array id => true
		 */
		protected function imported_products( $ids ) {
			if ( ! $ids ) {
				return array();
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$in    = implode( ',', array_map( 'absint', $ids ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, integer list.
			$found = $wpdb->get_col( "SELECT DISTINCT product_id FROM {$table} WHERE product_id IN ({$in}) AND context LIKE 'v2:%'" );
			return array_fill_keys( array_map( 'intval', $found ), true );
		}

		/**
		 * Insert one imported row.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int        $product_id Product.
		 * @param int        $parent_id  Parent.
		 * @param int        $time       Unix time.
		 * @param float|null $before     Before.
		 * @param float|null $after      After.
		 * @param array      $args       source, order_id, user_id, context.
		 * @param bool       $first      First row (no change).
		 */
		protected function insert_legacy( $product_id, $parent_id, $time, $before, $after, $args, $first ) {
			global $wpdb;
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
				Alg_WC_Stock_Snapshot_Log::table(),
				array(
					'product_id'   => $product_id,
					'parent_id'    => $parent_id,
					'created_gmt'  => gmdate( 'Y-m-d H:i:s', $time ),
					'stock_before' => $first ? null : $before,
					'stock_after'  => $after,
					'change_qty'   => ( $first || null === $before || null === $after ) ? null : ( $after - $before ),
					'source'       => $args['source'],
					'order_id'     => $args['order_id'],
					'user_id'      => $args['user_id'],
					'context'      => substr( 'v2:' . $args['context'], 0, 191 ),
					'note'         => '',
				)
			);
		}

		/**
		 * Map a 2.x row to source, order, user and context.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param mixed $row 2.x row (number, or array with stock, hook, user_id, request_uri, action, post_type, order_id).
		 *
		 * @return array
		 */
		public static function legacy_args( $row ) {
			$args = array(
				'source'   => 'other',
				'order_id' => 0,
				'user_id'  => 0,
				'context'  => '',
			);
			if ( ! is_array( $row ) ) {
				return $args;
			}
			$hook   = isset( $row['hook'] ) ? (string) $row['hook'] : '';
			$uri    = isset( $row['request_uri'] ) ? (string) $row['request_uri'] : '';
			$action = isset( $row['action'] ) ? (string) $row['action'] : '';

			$args['user_id']  = isset( $row['user_id'] ) ? absint( $row['user_id'] ) : 0;
			$args['order_id'] = isset( $row['order_id'] ) ? absint( $row['order_id'] ) : 0;
			$args['context']  = $hook . ( '' !== $uri ? ' ' . $uri : '' ) . ( '' !== $action ? ' ' . $action : '' );

			if ( 'alg_wc_stock_snapshot_action' === $hook || 'alg_wc_stock_snapshot' === $hook ) {
				$args['source'] = 'check';
			} elseif ( 'alg_wc_stock_snapshot_tools_take_snapshot' === $hook || 'alg_wc_stock_snapshot_settings_saved' === $hook ) {
				$args['source'] = 'check_manual';
			} elseif ( 'init' === $hook && false !== strpos( $uri, 'alg_wc_stock_snapshot=' ) ) {
				$args['source'] = 'check_link';
			} elseif ( $args['order_id'] || false !== strpos( $uri, 'wc-ajax=checkout' ) || false !== strpos( $uri, '/wc/store' ) ) {
				$args['source'] = 'order';
			} elseif ( in_array( $action, array( 'woocommerce_save_order_items', 'woocommerce_add_order_item', 'woocommerce_remove_order_item', 'woocommerce_refund_line_items' ), true ) ) {
				$args['source'] = ( 'woocommerce_refund_line_items' === $action ? 'refund' : 'order_edit' );
			} elseif ( 'inline-save' === $action ) {
				$args['source'] = 'quick_edit';
			} elseif ( 'woocommerce_do_ajax_product_import' === $action ) {
				$args['source'] = 'import';
			} elseif ( 0 === strpos( $uri, '/wp-json/' ) ) {
				$args['source'] = 'rest';
			} elseif ( false !== strpos( $uri, 'post.php' ) || 'woocommerce_save_variations' === $action ) {
				$args['source'] = 'edit';
			} elseif ( false !== strpos( $uri, 'edit.php' ) ) {
				$args['source'] = 'bulk_edit';
			} elseif ( 0 === strpos( $hook, 'woocommerce_update_product' ) ) {
				$args['source'] = 'edit';
			}
			return $args;
		}

		/*
		 * One-time pass over rows saved before 3.0.2: marks the totals of variable products that repeat the changes of
		 * their variations, and the rows written by Undo. Amounts, dates, reasons and notes stay as they are.
		 */

		/**
		 * Is the pass still to be done?
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @return bool
		 */
		public function repair_needed() {
			$state = get_option( self::REPAIR_OPTION, array() );
			return ( empty( $state['status'] ) || 'done' !== $state['status'] );
		}

		/**
		 * Start the pass, after the import of 2.x history (safe to call again).
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 */
		public function start_repair() {
			if ( $this->import_needed() || ! $this->repair_needed() ) {
				return;
			}
			if ( ! function_exists( 'as_enqueue_async_action' ) || ! get_option( self::REPAIR_OPTION ) ) {
				$this->repair_batch( 2 ); // The first two seconds at once: most stores need no more.
			} elseif ( ! as_has_scheduled_action( 'alg_wc_stock_snapshot_repair_batch' ) ) {
				as_enqueue_async_action( 'alg_wc_stock_snapshot_repair_batch', array(), self::GROUP );
			}
		}

		/**
		 * One batch: up to BATCH variable products, or the given time.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int $seconds Start no other product after this time.
		 */
		public function repair_batch( $seconds = 15 ) {
			if ( ! $this->repair_needed() ) {
				return;
			}
			$stop  = microtime( true ) + max( 1, (int) $seconds );
			$state = get_option( self::REPAIR_OPTION, array() );
			if ( empty( $state['status'] ) ) {
				$state = array(
					'status'  => 'running',
					'last_id' => 0,
					'undo'    => 0,
				);
				update_option( self::REPAIR_OPTION, $state, false ); // Saved first: if this request ends early, the background goes on.
			}
			if ( empty( $state['undo'] ) ) {
				$this->repair_undo_rows();
				$state['undo'] = 1;
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, integer list, one-time background pass.
			$parents = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT parent_id FROM {$table} WHERE parent_id > %d ORDER BY parent_id ASC LIMIT %d", $state['last_id'], self::BATCH ) ) );
			if ( $parents ) {
				$in   = implode( ',', $parents );
				$main = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT product_id FROM {$table} WHERE product_id IN ({$in}) AND parent_id = 0 AND change_qty IS NOT NULL" ) );
				foreach ( $parents as $id ) {
					if ( microtime( true ) >= $stop ) {
						break;
					}
					if ( in_array( $id, $main, true ) ) {
						$this->repair_totals( $id );
					}
					$state['last_id'] = $id;
				}
			}
			// phpcs:enable
			$more            = ( count( $parents ) === self::BATCH || ( $parents && end( $parents ) !== $state['last_id'] ) );
			$state['status'] = ( $more ? 'running' : 'done' );
			update_option( self::REPAIR_OPTION, $state, false );
			if ( $more && function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( 'alg_wc_stock_snapshot_repair_batch', array(), self::GROUP );
			}
		}

		/**
		 * Mark the total rows of one variable product.
		 *
		 * A main product without its own stock only has total rows. When it has its own stock, or totals are off now, a
		 * row is a total only when its amount equals the change of the variations at that time.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int $product_id Main product.
		 */
		protected function repair_totals( $product_id ) {
			$own    = ( 'yes' === get_post_meta( $product_id, '_manage_stock', true ) );
			$on     = Alg_WC_Stock_Snapshot_Recorder::do_parent_total();
			$strict = ( $own || ! $on );
			if ( $own && ! $on ) {
				return; // Its rows are its own stock.
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_gmt, stock_before, stock_after, change_qty, source FROM {$table} WHERE product_id = %d ORDER BY created_gmt ASC, id ASC", $product_id ), ARRAY_A );
			$children = $wpdb->get_results( $wpdb->prepare( "SELECT id, product_id, created_gmt, stock_after, change_qty, source FROM {$table} WHERE parent_id = %d ORDER BY created_gmt ASC, id ASC", $product_id ), ARRAY_A );
			// phpcs:enable
			foreach ( $rows as $i => $r ) {
				$rows[ $i ]['time'] = strtotime( $r['created_gmt'] . ' UTC' );
				// A change writes the variation first; a stock check writes the main product first, then its variations.
				$rows[ $i ]['end'] = $rows[ $i ]['time'] + ( 0 === strpos( $r['source'], 'check' ) ? MINUTE_IN_SECONDS : 2 );
			}
			$changes = array();
			foreach ( $children as $i => $c ) {
				$children[ $i ]['time'] = strtotime( $c['created_gmt'] . ' UTC' );
				if ( null !== $c['change_qty'] ) {
					$changes[] = array( $children[ $i ]['time'], (float) $c['change_qty'] );
				}
			}
			$own_ids = $own ? $this->own_stock_rows( $rows, $children, (float) get_post_meta( $product_id, '_stock', true ) ) : array();
			$totals  = array();
			$prev    = 0;
			$first   = 0;
			$n       = count( $changes );
			foreach ( $rows as $r ) {
				while ( $first < $n && $changes[ $first ][0] < $prev - 2 ) {
					++$first;
				}
				if ( isset( $own_ids[ $r['id'] ] ) ) {
					if ( $own_ids[ $r['id'] ] ) {
						$totals[] = (int) $r['id'];
					}
				} elseif ( null !== $r['change_qty'] ) {
					$qty   = (float) $r['change_qty'];
					$sum   = 0.0;
					$found = false;
					for ( $i = $first; $i < $n && $changes[ $i ][0] <= $r['end'] && ! $found; $i++ ) {
						$found = ( ! $strict || ( $changes[ $i ][0] >= $r['time'] - 2 && Alg_WC_Stock_Snapshot_Log::same( $qty, $changes[ $i ][1] ) ) );
						$sum  += ( $changes[ $i ][0] > $prev ? $changes[ $i ][1] : 0 );
					}
					if ( $found || ( $sum && Alg_WC_Stock_Snapshot_Log::same( $qty, $sum ) ) ) {
						$totals[] = (int) $r['id'];
					}
				}
				$prev = $r['time'];
			}
			$this->log->mark_totals( $totals );
		}

		/**
		 * Main product with its own stock: which rows are not a change of that stock?
		 *
		 * 3.0.0 and 3.0.1 saved its own stock on its own changes and the total on changes of a variation. Each switch
		 * between the two made a jump as big as the stock of all variations. After the first jump the own stock is known,
		 * and with it what every row is.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param array $rows     Rows of the main product, oldest first.
		 * @param array $children Rows of its variations, oldest first.
		 * @param float $now      Its own stock now.
		 *
		 * @return bool[] Row id => true: total or jump, false: change of its own stock. Rows that cannot be told are left out.
		 */
		protected function own_stock_rows( $rows, $children, $now ) {
			$same  = array( 'Alg_WC_Stock_Snapshot_Log', 'same' );
			$out   = array();
			$own   = null; // Own stock, once known.
			$early = array(); // Rows before the first jump.
			$stock = array(); // Stock of each variation at the time of the row.
			$near  = 0;
			$at    = 0;
			$n     = count( $children );
			foreach ( $rows as $i => $r ) {
				if ( $i && 'start' === $r['source'] ) {
					// Written by 3.0.2 or newer, which marks its total rows itself.
					if ( $early && ! $out && array_sum( $stock ) && $same( $rows[ $i - 1 ]['stock_after'] + array_sum( $stock ), (float) $r['stock_after'] ) ) {
						$out = array_fill_keys( $early, false ); // This total followed its own stock: so far all rows were that.
					}
					foreach ( array_slice( $rows, $i ) as $x ) {
						$out[ $x['id'] ] = false;
					}
					break;
				}
				$check = ( 0 === strpos( $r['source'], 'check' ) );
				while ( $at < $n && ( $children[ $at ]['time'] < $r['time'] || ( $check ? ( $children[ $at ]['time'] <= $r['end'] && 0 === strpos( $children[ $at ]['source'], 'check' ) ) : ( $children[ $at ]['time'] === $r['time'] && (int) $children[ $at ]['id'] < (int) $r['id'] ) ) ) ) {
					$stock[ $children[ $at ]['product_id'] ] = (float) $children[ $at ]['stock_after'];
					$near                                    = $children[ $at ]['time'];
					++$at;
				}
				if ( null === $r['change_qty'] ) {
					continue;
				}
				$qty   = (float) $r['change_qty'];
				$after = (float) $r['stock_after'];
				$all   = array_sum( $stock );
				$with  = ( $check || $near >= $r['time'] - 2 ); // A variation changed too.
				if ( $all && ( $qty > 0 ? $with : 'outside' === $r['source'] ) && $same( abs( $qty ), $all ) ) {
					$out[ $r['id'] ] = true;
					if ( null === $own && $qty > 0 ) {
						$out += array_fill_keys( $early, false ); // Up to here every row was its own stock.
					}
					$own = ( $qty > 0 ? (float) $r['stock_before'] : $after );
				} elseif ( null === $own ) {
					$early[] = $r['id'];
				} elseif ( $with && 'outside' !== $r['source'] && $same( $after - $all, $own ) ) {
					$out[ $r['id'] ] = true;
				} elseif ( 'outside' === $r['source'] || $same( $after, $own + $qty ) || $same( $after - $all, $own + $qty ) ) {
					$out[ $r['id'] ] = false;
					$own            += $qty;
				}
			}
			if ( $early && ! $out && array_sum( $stock ) && $same( (float) $rows[ count( $rows ) - 1 ]['stock_after'], $now ) ) {
				$out = array_fill_keys( $early, false ); // No jump, and the last row is its own stock: all rows are.
			}
			return $out;
		}

		/**
		 * Mark the rows that Undo wrote in 3.0.0 and 3.0.1.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 */
		protected function repair_undo_rows() {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, one-time pass over adjustments made by hand.
			$rows = $wpdb->get_results( "SELECT id, product_id, source, context, change_qty, note FROM {$table} WHERE source = 'adjust' AND context = 'reason:other' AND INSTR(note, '#') > 0", ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$of = $this->log->undo_of( $r );
				if ( $of ) {
					$this->log->update( (int) $r['id'], array( 'context' => $r['context'] . ' undo:' . $of ) );
				}
			}
		}

		/*
		 * Pruning (setting "Keep history").
		 */

		/**
		 * Days to keep (0: forever).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return int
		 */
		public static function keep_days() {
			return max( 0, (int) get_option( 'alg_wc_stock_snapshot_keep_days', 0 ) );
		}

		/**
		 * Schedule the daily prune when a limit is set.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function schedule_prune() {
			if ( ! function_exists( 'as_has_scheduled_action' ) ) {
				return;
			}
			$has = as_has_scheduled_action( 'alg_wc_stock_snapshot_prune' );
			if ( self::keep_days() && ! $has ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'alg_wc_stock_snapshot_prune', array(), self::GROUP );
			} elseif ( ! self::keep_days() && $has ) {
				as_unschedule_all_actions( 'alg_wc_stock_snapshot_prune' );
			}
		}

		/**
		 * Prune old rows.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return int Rows deleted.
		 */
		public function prune() {
			$days = self::keep_days();
			if ( ! $days ) {
				return 0;
			}
			return $this->log->prune( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		}
	}

endif;
