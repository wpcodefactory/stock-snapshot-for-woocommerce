<?php
/**
 * Stock History - Log storage (one row per stock change, indexed table).
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Snapshot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Snapshot_Log' ) ) :

	/**
	 * Alg_WC_Stock_Snapshot_Log class.
	 *
	 * Rows: id, product_id, parent_id, created_gmt, stock_before, stock_after, change_qty, source, order_id, user_id,
	 * context, note. `stock_before` and `change_qty` are NULL on the first row of a product (its starting level).
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	class Alg_WC_Stock_Snapshot_Log {

		/**
		 * Table schema version.
		 *
		 * @var int
		 */
		const DB_VERSION = 2;

		/**
		 * Option with the installed schema version.
		 *
		 * @var string
		 */
		const DB_VERSION_OPTION = 'alg_wc_stock_snapshot_db_version';

		/**
		 * Mark at the end of `context` on the total row of a variable product, when the same change is also saved on
		 * the variation. Sums over products leave these rows out, so nothing counts twice.
		 *
		 * @var string
		 */
		const TOTAL_MARK = '[total]';

		/**
		 * Option: "yes" once a marked total row exists (stores without totals keep the lighter queries).
		 *
		 * @var string
		 */
		const TOTALS_OPTION = 'alg_wc_stock_snapshot_has_totals';

		/**
		 * Last stock per product seen in this request (product id => stock or null).
		 *
		 * @var array
		 */
		protected $last = array();

		/**
		 * Table name.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return string
		 */
		public static function table() {
			global $wpdb;
			if ( ! isset( $wpdb->alg_wc_stock_log ) ) {
				self::register_table();
			}
			return $wpdb->alg_wc_stock_log;
		}

		/**
		 * Register the table on $wpdb ($wpdb->alg_wc_stock_log), so it follows switch_to_blog() on multisite.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public static function register_table() {
			global $wpdb;
			if ( ! in_array( 'alg_wc_stock_log', $wpdb->tables, true ) ) {
				$wpdb->tables[] = 'alg_wc_stock_log';
			}
			$wpdb->alg_wc_stock_log = $wpdb->prefix . 'alg_wc_stock_log';
		}

		/**
		 * Create or upgrade the table when the stored schema version is older.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public static function maybe_install() {
			if ( (int) get_option( self::DB_VERSION_OPTION, 0 ) >= self::DB_VERSION ) {
				return;
			}
			self::install();
		}

		/**
		 * Create the table.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public static function install() {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$table   = $wpdb->alg_wc_stock_log;
			$collate = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_gmt datetime NOT NULL,
				stock_before decimal(19,4) NULL,
				stock_after decimal(19,4) NULL,
				change_qty decimal(19,4) NULL,
				source varchar(32) NOT NULL DEFAULT '',
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				context varchar(191) NOT NULL DEFAULT '',
				note varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY product_time (product_id,created_gmt),
				KEY parent_time (parent_id,created_gmt),
				KEY time_cover (created_gmt,source,change_qty),
				KEY product_stock (product_id,stock_after,created_gmt),
				KEY order_id (order_id),
				KEY source_time (source,created_gmt)
				) {$collate};"
			);
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true ); // Autoloaded: read on every request by maybe_install().
		}

		/**
		 * Does the table exist?
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return bool
		 */
		public static function exists() {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			return ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, no cache wanted.
		}

		/**
		 * Normalize a stock value (null stays null).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param mixed $stock Stock.
		 *
		 * @return float|null
		 */
		public static function num( $stock ) {
			if ( null === $stock || '' === $stock || false === $stock ) {
				return null;
			}
			return (float) $stock;
		}

		/**
		 * Last recorded stock of a product (false when the product has no rows).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int $product_id Product ID.
		 *
		 * @return float|null|false
		 */
		public function last_stock( $product_id ) {
			$product_id = (int) $product_id;
			if ( array_key_exists( $product_id, $this->last ) ) {
				return $this->last[ $product_id ];
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT stock_after FROM {$table} WHERE product_id = %d ORDER BY created_gmt DESC, id DESC LIMIT 1", $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, cached per request in $this->last.
			$value = ( $row ? self::num( $row['stock_after'] ) : false );
			$this->last[ $product_id ] = $value;
			return $value;
		}

		/**
		 * Add a row when the stock differs from the last recorded value. Returns the row id, or 0 when nothing changed.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param int   $product_id Product ID.
		 * @param mixed $stock      New stock (null: the product does not track stock).
		 * @param array $args       source, order_id, user_id, context, note, parent_id, time (Unix, GMT), before (forced previous value), force, is_total (total of variations that have their own rows).
		 *
		 * @return int
		 */
		public function record( $product_id, $stock, $args = array() ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 ) {
				return 0;
			}
			$stock  = self::num( $stock );
			$before = ( array_key_exists( 'before', $args ) ? self::num( $args['before'] ) : $this->last_stock( $product_id ) );
			$first  = ( false === $before && ! array_key_exists( 'before', $args ) );
			if ( false === $before ) {
				$before = null;
			}
			if ( ! $first && empty( $args['force'] ) && self::same( $before, $stock ) ) {
				return 0;
			}
			if ( $first && null === $stock ) {
				// A product that does not track stock and has no history: nothing worth a row.
				$this->last[ $product_id ] = null;
				return 0;
			}
			$change = ( $first || null === $before || null === $stock ) ? null : ( $stock - $before );
			$data   = array(
				'product_id'   => $product_id,
				'parent_id'    => isset( $args['parent_id'] ) ? (int) $args['parent_id'] : (int) wp_get_post_parent_id( $product_id ),
				'created_gmt'  => gmdate( 'Y-m-d H:i:s', isset( $args['time'] ) ? (int) $args['time'] : time() ),
				'stock_before' => ( $first ? null : $before ),
				'stock_after'  => $stock,
				'change_qty'   => $change,
				'source'       => isset( $args['source'] ) ? substr( sanitize_key( $args['source'] ), 0, 32 ) : 'edit',
				'order_id'     => isset( $args['order_id'] ) ? absint( $args['order_id'] ) : 0,
				'user_id'      => isset( $args['user_id'] ) ? absint( $args['user_id'] ) : 0,
				'context'      => isset( $args['context'] ) ? substr( (string) $args['context'], 0, 191 ) : '',
				'note'         => isset( $args['note'] ) ? substr( sanitize_text_field( (string) $args['note'] ), 0, 255 ) : '',
			);
			if ( ! empty( $args['is_total'] ) ) {
				$data['context'] = self::with_total_mark( $data['context'] );
				update_option( self::TOTALS_OPTION, 'yes', false );
			}
			global $wpdb;
			$ok = $wpdb->insert( self::table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			if ( ! $ok ) {
				return 0;
			}
			$this->last[ $product_id ] = $stock;
			$id = (int) $wpdb->insert_id;

			/**
			 * Fires after a stock change row was added.
			 *
			 * @param int   $id   Row ID.
			 * @param array $data Row data.
			 */
			do_action( 'alg_wc_stock_snapshot_logged', $id, $data );
			return $id;
		}

		/**
		 * Update fields of a row (order attribution after the fact).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param int   $id   Row ID.
		 * @param array $data Fields.
		 */
		public function update( $id, $data ) {
			global $wpdb;
			$wpdb->update( self::table(), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		}

		/**
		 * Start a new level when the setting "Total of variable products" was changed: the last row holds the main product's
		 * own stock and the next one its total, or the other way round. That difference is not a stock change.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int   $product_id Main product ID.
		 * @param mixed $level      Stock before the next change, with the setting as it is now.
		 * @param mixed $other      The same moment with the setting the other way.
		 */
		public function switch_level( $product_id, $level, $other ) {
			$last  = $this->last_stock( $product_id );
			$level = self::num( $level );
			if ( false !== $last && ! self::same( $last, $level ) && self::same( $last, self::num( $other ) ) ) {
				$this->record(
					$product_id,
					$level,
					array(
						'source' => 'start',
						'before' => null,
					)
				);
			}
		}

		/**
		 * Context with the total mark.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param string $context Context.
		 *
		 * @return string
		 */
		protected static function with_total_mark( $context ) {
			return ltrim( substr( (string) $context, 0, 190 - strlen( self::TOTAL_MARK ) ) . ' ' . self::TOTAL_MARK );
		}

		/**
		 * Mark a saved row as the total of variations that have their own rows.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int    $id      Row ID.
		 * @param string $context Its context now.
		 */
		public function mark_total( $id, $context ) {
			if ( false !== strpos( (string) $context, self::TOTAL_MARK ) ) {
				return;
			}
			$this->update( $id, array( 'context' => self::with_total_mark( $context ) ) );
			update_option( self::TOTALS_OPTION, 'yes', false );
		}

		/**
		 * Mark many saved rows as totals.
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param int[] $ids Row IDs.
		 */
		public function mark_totals( $ids ) {
			if ( ! $ids ) {
				return;
			}
			global $wpdb;
			$table = self::table();
			update_option( self::TOTALS_OPTION, 'yes', false );
			foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $part ) {
				$in = implode( ',', $part );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, integer list.
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET context = LTRIM(CONCAT(LEFT(context, %d), ' ', %s)) WHERE id IN ({$in}) AND INSTR(context, %s) = 0", 190 - strlen( self::TOTAL_MARK ), self::TOTAL_MARK, self::TOTAL_MARK ) );
			}
		}

		/**
		 * SQL condition that leaves out marked total rows (empty when the store has none).
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @return string Starts with " AND ", or ''. No placeholders or percent signs.
		 */
		public static function no_totals_sql() {
			return ( 'yes' === get_option( self::TOTALS_OPTION, 'no' ) ) ? " AND INSTR(context, '" . self::TOTAL_MARK . "') = 0" : '';
		}

		/**
		 * The adjustment that a row undid (0: the row is not an undo).
		 *
		 * @version 3.0.2
		 * @since   3.0.2
		 *
		 * @param array $row Row.
		 *
		 * @return int Row ID.
		 */
		public function undo_of( $row ) {
			if ( 'adjust' !== $row['source'] ) {
				return 0;
			}
			if ( preg_match( '/ undo:(\d+)/', $row['context'], $m ) ) {
				return (int) $m[1];
			}
			// 3.0.0 and 3.0.1 only wrote "undo of change #12" (translated) in the note: check that row 12 is the undone one.
			if ( 'reason:other' !== $row['context'] || null === $row['change_qty'] || ! preg_match_all( '/#(\d+)/', $row['note'], $m ) ) {
				return 0;
			}
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			foreach ( array_map( 'intval', $m[1] ) as $id ) {
				$of = $wpdb->get_row( $wpdb->prepare( "SELECT product_id, source, context, change_qty FROM {$table} WHERE id = %d AND id < %d", $id, $row['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
				if (
					$of && 'adjust' === $of['source'] && (int) $of['product_id'] === (int) $row['product_id'] && null !== $of['change_qty'] &&
					false !== strpos( $of['context'], ' undone' ) && self::same( (float) $of['change_qty'], - (float) $row['change_qty'] )
				) {
					return $id;
				}
			}
			return 0;
		}

		/**
		 * Forget cached last values (after bulk imports or deletes).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 */
		public function flush() {
			$this->last = array();
		}

		/**
		 * Two stock values are equal (null aware).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param float|null $a A.
		 * @param float|null $b B.
		 *
		 * @return bool
		 */
		public static function same( $a, $b ) {
			if ( null === $a || null === $b ) {
				return ( null === $a && null === $b );
			}
			return ( abs( $a - $b ) < 0.00005 );
		}

		/**
		 * Build the WHERE clause for a query.
		 *
		 * @version 3.0.2
		 * @since   3.0.0
		 *
		 * @param array $q product_id, product_ids, include_children, from (GMT Y-m-d H:i:s), to (GMT, exclusive), source (string or array), user_id, order_id, direction (in|out), changes_only, no_totals.
		 *
		 * @return string
		 */
		protected function where( $q ) {
			global $wpdb;
			$w = array( '1=1' );
			if ( ! empty( $q['product_ids'] ) ) {
				$ids = implode( ',', array_map( 'absint', (array) $q['product_ids'] ) );
				$w[] = ( ! empty( $q['include_children'] ) ? "(product_id IN ({$ids}) OR parent_id IN ({$ids}))" : "product_id IN ({$ids})" );
			} elseif ( ! empty( $q['product_id'] ) ) {
				$w[] = ( ! empty( $q['include_children'] ) ?
					$wpdb->prepare( '(product_id = %d OR parent_id = %d)', $q['product_id'], $q['product_id'] ) :
					$wpdb->prepare( 'product_id = %d', $q['product_id'] ) );
			}
			if ( ! empty( $q['from'] ) ) {
				$w[] = $wpdb->prepare( 'created_gmt >= %s', $q['from'] );
			}
			if ( ! empty( $q['to'] ) ) {
				$w[] = $wpdb->prepare( 'created_gmt < %s', $q['to'] );
			}
			if ( ! empty( $q['source'] ) ) {
				$sources = array_map( 'sanitize_key', (array) $q['source'] );
				$w[]     = "source IN ('" . implode( "','", array_map( 'esc_sql', $sources ) ) . "')";
			}
			if ( ! empty( $q['user_id'] ) ) {
				$w[] = $wpdb->prepare( 'user_id = %d', $q['user_id'] );
			}
			if ( ! empty( $q['order_id'] ) ) {
				$w[] = $wpdb->prepare( 'order_id = %d', $q['order_id'] );
			}
			if ( ! empty( $q['direction'] ) ) {
				$w[] = ( 'in' === $q['direction'] ? 'change_qty > 0' : 'change_qty < 0' );
			}
			if ( ! empty( $q['changes_only'] ) ) {
				$w[] = 'change_qty IS NOT NULL';
			}
			if ( ! empty( $q['no_totals'] ) ) {
				return implode( ' AND ', $w ) . self::no_totals_sql();
			}
			return implode( ' AND ', $w );
		}

		/**
		 * Query rows, newest first.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $q        Filters (see where()) plus per_page, page, order (DESC|ASC).
		 * @param bool  $do_count Also return the total.
		 *
		 * @return array { rows, total }
		 */
		public function query( $q = array(), $do_count = true ) {
			global $wpdb;
			$table    = $wpdb->alg_wc_stock_log;
			$where    = $this->where( $q );
			$per_page = isset( $q['per_page'] ) ? max( 1, (int) $q['per_page'] ) : 50;
			$page     = isset( $q['page'] ) ? max( 1, (int) $q['page'] ) : 1;
			$order    = ( isset( $q['order'] ) && 'ASC' === $q['order'] ) ? 'ASC' : 'DESC';
			$offset   = ( $page - 1 ) * $per_page;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, WHERE built with prepare() in where().
			$rows  = $wpdb->get_results( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_gmt {$order}, id {$order} LIMIT {$offset}, {$per_page}", ARRAY_A );
			$total = ( $do_count ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ) : null );
			// phpcs:enable
			return array(
				'rows'  => $rows ? $rows : array(),
				'total' => $total,
			);
		}

		/**
		 * Walk every matching row in chunks, oldest first (exports).
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array    $q        Filters.
		 * @param callable $callback Called with each row.
		 */
		public function each( $q, $callback ) {
			global $wpdb;
			$table   = $wpdb->alg_wc_stock_log;
			$where   = $this->where( $q );
			$last_id = 0;
			$asc     = ( isset( $q['order'] ) && 'ASC' === $q['order'] );
			$cursor  = $asc ? 0 : PHP_INT_MAX;
			do {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, keyset paging.
				if ( $asc ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} AND id > %d ORDER BY id ASC LIMIT 1000", $cursor ), ARRAY_A );
				} else {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} AND id < %d ORDER BY id DESC LIMIT 1000", $cursor ), ARRAY_A );
				}
				// phpcs:enable
				foreach ( $rows as $row ) {
					call_user_func( $callback, $row );
					$cursor = (int) $row['id'];
				}
			} while ( count( $rows ) === 1000 );
			unset( $last_id );
		}

		/**
		 * Sum of changes grouped by source and direction in a period.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $q Filters.
		 *
		 * @return array source => array( in, out, rows )
		 */
		public function totals_by_source( $q ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$where = $this->where( $q );
			$rows  = $wpdb->get_results( "SELECT source, SUM(CASE WHEN change_qty > 0 THEN change_qty ELSE 0 END) AS qty_in, SUM(CASE WHEN change_qty < 0 THEN -change_qty ELSE 0 END) AS qty_out, COUNT(*) AS n FROM {$table} WHERE {$where} AND change_qty IS NOT NULL GROUP BY source", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$out   = array();
			foreach ( (array) $rows as $r ) {
				$out[ $r['source'] ] = array(
					'in'   => (float) $r['qty_in'],
					'out'  => (float) $r['qty_out'],
					'rows' => (int) $r['n'],
				);
			}
			return $out;
		}

		/**
		 * Units in and out per local day in a period.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param array $q Filters (from, to in GMT).
		 *
		 * @return array Y-m-d (local) => array( in, out, sold )
		 */
		public function daily( $q ) {
			global $wpdb;
			$table  = $wpdb->alg_wc_stock_log;
			$where  = $this->where( $q );
			$offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DATE(DATE_ADD(created_gmt, INTERVAL %d SECOND)) AS d,
					SUM(CASE WHEN change_qty > 0 THEN change_qty ELSE 0 END) AS qty_in,
					SUM(CASE WHEN change_qty < 0 THEN -change_qty ELSE 0 END) AS qty_out,
					SUM(CASE WHEN change_qty < 0 AND source = 'order' THEN -change_qty WHEN change_qty > 0 AND source IN ('order_cancel','refund') THEN -change_qty ELSE 0 END) AS sold
					FROM {$table} WHERE {$where} AND change_qty IS NOT NULL GROUP BY d ORDER BY d ASC",
					$offset
				),
				ARRAY_A
			);
			// phpcs:enable
			$out = array();
			foreach ( (array) $rows as $r ) {
				$out[ $r['d'] ] = array(
					'in'   => (float) $r['qty_in'],
					'out'  => (float) $r['qty_out'],
					'sold' => (float) $r['sold'],
				);
			}
			return $out;
		}

		/**
		 * Stock of products at a moment (last row before it). Products with no row before it are left out.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $at_gmt      GMT Y-m-d H:i:s (exclusive).
		 * @param array  $product_ids Limit to these ids (empty: all).
		 *
		 * @return array product_id => stock (float|null)
		 */
		public function stock_at( $at_gmt, $product_ids = array() ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$in    = ( $product_ids ? ' AND product_id IN (' . implode( ',', array_map( 'absint', $product_ids ) ) . ')' : '' );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT l.product_id, l.stock_after FROM {$table} l
					JOIN ( SELECT product_id, MAX(created_gmt) AS mc FROM {$table} WHERE created_gmt < %s{$in} GROUP BY product_id ) m ON m.product_id = l.product_id AND l.created_gmt = m.mc
					ORDER BY l.id ASC",
					$at_gmt
				),
				ARRAY_A
			);
			// phpcs:enable
			$out = array();
			foreach ( (array) $rows as $r ) {
				$out[ (int) $r['product_id'] ] = self::num( $r['stock_after'] ); // Latest time wins; same second: highest id.
			}
			return $out;
		}

		/**
		 * Number of rows and the oldest row date.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return array { rows, oldest }
		 */
		public function stats() {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$row   = $wpdb->get_row( "SELECT COUNT(*) AS n, MIN(created_gmt) AS oldest FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return array(
				'rows'   => $row ? (int) $row['n'] : 0,
				'oldest' => $row ? $row['oldest'] : null,
			);
		}

		/**
		 * Delete rows older than a date, keeping each product's last row before it as its starting level.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @param string $before_gmt GMT date.
		 *
		 * @return int Rows deleted.
		 */
		public function prune( $before_gmt ) {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			// The latest row of each product before the cutoff (by time, then id) stays as its starting point.
			$keep = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT MAX(l.id) FROM {$table} l
					JOIN ( SELECT product_id, MAX(created_gmt) AS mc FROM {$table} WHERE created_gmt < %s GROUP BY product_id ) m ON m.product_id = l.product_id AND l.created_gmt = m.mc
					GROUP BY l.product_id",
					$before_gmt
				)
			);
			$n    = 0;
			foreach ( array_chunk( array_map( 'intval', $keep ), 500 ) as $chunk ) {
				$ids = implode( ',', $chunk );
				$wpdb->query( "UPDATE {$table} SET stock_before = NULL, change_qty = NULL WHERE id IN ({$ids})" );
			}
			$not = ( $keep ? ' AND id NOT IN (' . implode( ',', array_map( 'intval', $keep ) ) . ')' : '' );
			do {
				$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_gmt < %s{$not} LIMIT 5000", $before_gmt ) );
				$n      += $deleted;
			} while ( 5000 === $deleted );
			// phpcs:enable
			$this->flush();
			return $n;
		}

		/**
		 * Delete all rows.
		 *
		 * @version 3.0.0
		 * @since   3.0.0
		 *
		 * @return int
		 */
		public function truncate() {
			global $wpdb;
			$table = $wpdb->alg_wc_stock_log;
			$n     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table, merchant asked to delete history.
			$this->flush();
			return $n;
		}
	}

	Alg_WC_Stock_Snapshot_Log::register_table();

endif;
