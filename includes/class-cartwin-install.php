<?php
/**
 * Activation: creates the custom tables, seeds the default templates and runs upgrades.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

// Every table name here comes from the fixed map in tables() or from $wpdb; no query in this file takes a value from outside.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own tables: created with dbDelta on activation, brought to the current layout on upgrade, dropped on uninstall.

final class CartWin_Install {

	/**
	 * Version of the database layout.
	 */
	const DB_VERSION = CARTWIN_VERSION;

	/**
	 * The layout the tables are brought to independently of the plugin version.
	 *
	 * Bumped when columns are added, so existing installs receive them without a version change.
	 */
	const SCHEMA_REVISION = 3;

	/**
	 * Shortest wait between two attempts to create what is missing.
	 */
	const RETRY_INTERVAL = 10 * MINUTE_IN_SECONDS;

	/**
	 * What the last attempt found missing (names, and when it ran), or null when the
	 * layout is in place. Known on "init" (maybe_upgrade()), so that the parts of the
	 * plugin that write to the tables can stand back while something is missing.
	 *
	 * @var array|null
	 */
	private static $db_error = null;

	/**
	 * Runs on plugin activation.
	 */
	public static function activate() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Never ask for the templates or the scheduled job when the layout did not arrive
		// completely: that would only add failed queries on top of the missing ones. The
		// notice on the admin screens says what is missing, and the plugin tries again.
		if ( ! self::install() ) {
			CartWin_Logger::error(
				'system',
				'Plugin activated, but its database tables are not complete; the database version was not recorded',
				array(
					'missing' => self::$db_error['missing'],
					'reason'  => isset( self::$db_error['reason'] ) ? self::$db_error['reason'] : '',
				)
			);

			return;
		}

		self::seed_templates();
		self::schedule_cron();
		CartWin_Logger::info( 'system', 'Plugin activated: tables checked, templates and the scheduled job are in place', array( 'version' => self::DB_VERSION ) );
	}

	/**
	 * Brings the tables to the layout of this version and records the database version.
	 *
	 * The version is only recorded once the layout is complete. dbDelta() does not report
	 * a statement it could not run: a database user without the CREATE or ALTER permission
	 * loses a table or a column without a word. So the layout is read back from the
	 * database instead of being trusted.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return bool Whether every table and column of the layout is in place.
	 */
	public static function install() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		// What the database says to a statement of the attempt goes into the notice, once,
		// instead of into debug.log on every retry. dbDelta() looks tables up with errors
		// suppressed already (a table that is not there yet answers with an error).
		$shown      = $wpdb->show_errors;
		$suppressed = $wpdb->suppress_errors( true );
		$seen       = isset( $GLOBALS['EZSQL_ERROR'] ) ? count( (array) $GLOBALS['EZSQL_ERROR'] ) : 0;
		$wpdb->hide_errors();

		foreach ( self::schema() as $sql ) {
			dbDelta( $sql );
		}

		$missing = self::missing();
		$refused = array_slice( (array) ( isset( $GLOBALS['EZSQL_ERROR'] ) ? $GLOBALS['EZSQL_ERROR'] : array() ), $seen );

		$wpdb->show_errors = $shown;
		$wpdb->suppress_errors( $suppressed );

		if ( $missing ) {
			// Nothing is recorded as installed for a layout that is not in place. The next
			// request reads the option and tries again (not more often than RETRY_INTERVAL).
			self::$db_error = array(
				'missing' => $missing,
				'reason'  => self::refusal( $refused ),
				'time'    => time(),
			);
			delete_option( 'cartwin_db_version' );
			update_option( 'cartwin_db_error', self::$db_error, false );

			return false;
		}

		self::$db_error = null;
		delete_option( 'cartwin_db_error' );
		update_option( 'cartwin_db_version', self::DB_VERSION, false );

		// The lock of the engine is a row of its own, so that taking it is one UPDATE.
		if ( false === get_option( CartWin_Scheduler::LOCK, false ) ) {
			add_option( CartWin_Scheduler::LOCK, 0, '', 'no' );
		}

		return true;
	}

	/**
	 * What the database said to the first statement of an attempt it did not run.
	 *
	 * @param array $refused What wpdb recorded during the attempt: query and error string.
	 * @return string Empty when every statement ran, or the attempt was cut short without an answer.
	 */
	private static function refusal( array $refused ) {
		foreach ( $refused as $entry ) {
			if ( isset( $entry['query'], $entry['error_str'] ) && ! preg_match( '/^\s*(DESCRIBE|SHOW)\b/i', (string) $entry['query'] ) ) {
				return trim( substr( (string) $entry['error_str'], 0, 200 ) );
			}
		}

		return '';
	}

	/**
	 * Tables and columns of the layout that the database does not have.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return array Names: a table, or "table.column".
	 */
	public static function missing() {
		global $wpdb;

		$shown      = $wpdb->show_errors;
		$suppressed = $wpdb->suppress_errors( true );
		$missing    = array();

		foreach ( self::schema() as $key => $sql ) {
			$table = self::table( $key );
			// The same statement dbDelta() goes by: no rows means the table is not there.
			$rows    = (array) $wpdb->get_results( "DESCRIBE {$table};" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a table name of this plugin.
			$columns = array();

			foreach ( $rows as $row ) {
				// "Field" is the name WordPress' database class gives the first column of a DESCRIBE result.
				if ( isset( $row->Field ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- the column name of the database, not a name of this plugin.
					$columns[ strtolower( $row->Field ) ] = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- as above.
				}
			}

			if ( ! $columns ) {
				$missing[] = $table;
				continue;
			}

			foreach ( self::columns( $sql ) as $column ) {
				if ( ! isset( $columns[ $column ] ) ) {
					$missing[] = $table . '.' . $column;
				}
			}
		}

		$wpdb->show_errors = $shown;
		$wpdb->suppress_errors( $suppressed );

		return $missing;
	}

	/**
	 * Column names of one CREATE TABLE statement of schema().
	 *
	 * @param string $sql Statement.
	 * @return array
	 */
	private static function columns( $sql ) {
		$open  = strpos( $sql, '(' );
		$body  = trim( substr( $sql, $open + 1, strrpos( $sql, ')' ) - $open - 1 ) );
		$names = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $line ) {
			$line = trim( $line );
			// Keys are written in capitals; every other line starts with the name of a column.
			if ( preg_match( '/^([a-z_]+)\s+/i', $line, $match ) && ! preg_match( '/^(PRIMARY|UNIQUE|KEY|INDEX|FULLTEXT|SPATIAL|CONSTRAINT|FOREIGN)\b/i', $line ) ) {
				$names[] = strtolower( $match[1] );
			}
		}

		return $names;
	}

	/**
	 * Looks for tables or columns that went missing after the installation, and puts them back.
	 *
	 * Runs at the start of every engine run: the run touches every table, so this is where a
	 * layout damaged later — a restore of an old backup, a cleanup plugin — comes to light and
	 * is repaired before it costs failed queries.
	 *
	 * @return bool Whether the layout is complete now.
	 */
	public static function tables_in_place() {
		$missing = self::missing();

		if ( ! $missing ) {
			return true;
		}

		CartWin_Logger::error( 'system', 'Tables or columns of the plugin are missing; trying to put them back', array( 'missing' => $missing ) );

		return self::install();
	}

	/**
	 * Whether the database has the layout the plugin works with.
	 *
	 * @return bool
	 */
	public static function ready() {
		return empty( self::$db_error );
	}

	/**
	 * Whether another attempt may run now.
	 *
	 * @param array $error What the last attempt found missing, and when.
	 * @return bool
	 */
	private static function retry_now( array $error ) {
		// Whoever can see the notice may just have removed the cause: never make them wait.
		if ( is_admin() && current_user_can( 'activate_plugins' ) ) {
			return true;
		}

		// Everyone else gets at most one attempt in RETRY_INTERVAL: a database that refuses
		// the tables must not cost every visitor a round of CREATE TABLE.
		return ! isset( $error['time'] ) || ( time() - (int) $error['time'] ) >= self::RETRY_INTERVAL;
	}

	/**
	 * Tells the administrator what the database is missing.
	 *
	 * Shown on every admin screen until an installation succeeds, because an incomplete
	 * layout makes every screen of the plugin fail. Read from the last attempt of this
	 * request (maybe_upgrade()), so it costs nothing while the tables are in place.
	 */
	public static function database_notice() {
		if ( empty( self::$db_error['missing'] ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'CartWin could not finish setting up its database tables, so the plugin is not working yet.', 'cartwin' );
		echo '</strong></p><p>';
		echo esc_html__( 'Missing:', 'cartwin' ) . ' <code>' . esc_html( implode( ', ', (array) self::$db_error['missing'] ) ) . '</code>';
		echo '</p>';

		if ( ! empty( self::$db_error['reason'] ) ) {
			echo '<p>' . esc_html__( 'The database answered:', 'cartwin' ) . ' <code>' . esc_html( (string) self::$db_error['reason'] ) . '</code></p>';
		}

		echo '<p>';
		echo esc_html__( 'Please ask your host to let the database user create and alter tables. CartWin tries again by itself; you can also deactivate and activate it again.', 'cartwin' );
		echo '</p></div>';
	}

	/**
	 * Re-runs the installer when the plugin was updated, and applies the one-time
	 * database maintenance to every site.
	 *
	 * The maintenance runs once, tracked by its own flag: the version number stays
	 * put, so sites that receive updated files without an activation round still
	 * get the maintenance, and join the weekly reporting.
	 *
	 * Runs on "init", right after the text domain loaded (CartWin_Plugin::wire()):
	 * the maintenance works with the names of the preset templates, in the site's
	 * language, and a translation asked for earlier makes WordPress report a notice.
	 */
	public static function maybe_upgrade() {
		$previous = get_option( 'cartwin_db_version' );
		$revision = (int) get_option( 'cartwin_schema_revision' );

		if ( (string) self::DB_VERSION !== (string) $previous || $revision < self::SCHEMA_REVISION ) {
			// An earlier attempt left something missing: the option says what, and when.
			self::$db_error = get_option( 'cartwin_db_error' );

			if ( is_array( self::$db_error ) && ! self::retry_now( self::$db_error ) ) {
				// Tried a moment ago. Every step below would only add failed queries on top of
				// the missing ones; the admin notice says what is wrong, and the plugin's parts
				// that write to the tables stand back (ready()) until the layout is complete.
				return;
			}

			if ( false === $previous && self::rename_working_title() ) {
				// Nothing is recorded yet: a new installation, or one made before the tables changed their names.
				$previous = get_option( 'cartwin_db_version' );
			}

			if ( (string) self::DB_VERSION !== (string) $previous || $revision < self::SCHEMA_REVISION ) {
				// install() records the version itself, and only once the layout is complete.
				if ( ! self::install() ) {
					return;
				}

				self::seed_templates();

				// Columns added after the first release: existing tables are brought up to
				// the current layout even while the plugin version stays put.
				if ( $revision < self::SCHEMA_REVISION ) {
					update_option( 'cartwin_schema_revision', self::SCHEMA_REVISION, false );
				}
			}
		}

		$maintenance = (int) get_option( 'cartwin_maintenance_done' );
		if ( $maintenance < 4 ) {
			global $wpdb;
			$carts_table = self::table( 'carts' );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $carts_table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $maintenance < 2 ) {
					self::personalise_default_subjects();
				}
				// A faulty cleanup of an earlier build emptied the preset bodies: put them back.
				self::repair_empty_preset_bodies();
				self::retire_fallback_link();
					}
			update_option( 'cartwin_maintenance_done', '4', false );
			CartWin_Logger::info( 'system', 'Database maintenance applied: preset bodies repaired, fallback paragraph removed, reporting scheduled' );
		}

		// Messages sent before the subject column existed carry none: fill in what the
		// customer received, as far as it can be reconstructed, once per site. A batch at a time,
		// so that no visitor's request waits for the whole history.
		if ( '1' !== get_option( 'cartwin_subjects_backfilled' ) ) {
			self::backfill_step();
		}
	}

	/**
	 * Goes on filling in the subjects of messages sent before the subject column existed.
	 */
	public static function continue_backfill() {
		if ( '1' !== get_option( 'cartwin_subjects_backfilled' ) ) {
			self::backfill_step();
		}
	}

	/**
	 * One batch of the subject back fill, then either the end or a job that goes on in a minute.
	 */
	private static function backfill_step() {
		global $wpdb;

		// A half-created layout has no messages table: the notice already covers it, and a
		// query here would only write a database error to the log on every request.
		if ( ! self::table_exists( self::table( 'messages' ) ) ) {
			return;
		}

		$done = self::backfill_subjects();
		$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::table( 'messages' ) . " WHERE subject = '' AND channel = 'email' AND status IN ('sent','failed') AND ( template_id > 0 OR title <> '' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- fixed table, fixed values.
		if ( $left && $done ) {
			// More are waiting: continue as a job of their own, not in a visitor's request.
			if ( ! wp_next_scheduled( 'cartwin_subjects_backfill' ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'cartwin_subjects_backfill' );
			}
		} else {
			// Finished, or nothing more can be done (a message whose template gives no subject).
			update_option( 'cartwin_subjects_backfilled', '1', false );
		}
	}

	/**
	 * Stores the subject of messages that were sent before the subject column existed.
	 *
	 * The subject is rendered again from the cart as it is stored now. A template that was
	 * edited since, or a cart whose customer details arrived later, gives a slightly different
	 * text than the customer saw at the time; that is still closer than the template's name.
	 * A message whose template no longer exists gets the title recorded with it. Messages of
	 * other channels are left alone (they have no subject).
	 *
	 * @return int Messages that were given a subject by this call.
	 */
	private static function backfill_subjects() {
		global $wpdb;
		$data   = CartWin_Data::instance();
		$table  = self::table( 'messages' );
		$ids    = (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE subject = '' AND channel = 'email' AND status IN ('sent','failed') AND ( template_id > 0 OR title <> '' ) ORDER BY id ASC LIMIT 500" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- fixed table, fixed values.
		$done   = 0;
		$cache  = array();
		foreach ( $ids as $id ) {
			$message = $data->get_message( (int) $id );
			if ( ! $message ) {
				continue;
			}
			if ( ! array_key_exists( $message['cart_id'], $cache ) ) {
				$cache[ $message['cart_id'] ] = $data->get_cart( (int) $message['cart_id'] );
			}
			$cart     = $cache[ $message['cart_id'] ];
			$template = $data->get_template( (int) $message['template_id'] );
			if ( ! $cart ) {
				continue;
			}
			if ( $template ) {
				$subject = CartWin_Channel_Email::instance()->render_title( (string) $template['subject'], $cart, array() );
			} else {
				// A template that is not here any more (usually one of the previous plugin's, whose
				// messages were imported): the title recorded with the message is all there is.
				$subject = (string) $message['title'];
			}
			if ( '' !== $subject ) {
				$data->update_message( (int) $id, array( 'subject' => $subject ) );
				$done++;
			}
		}
		if ( $done ) {
			CartWin_Logger::info( 'system', 'Stored the subject of ' . $done . ' earlier sent email(s)', array( 'messages' => $done ) );
		}

		return $done;
	}

	/**
	 * The prefix the tables, the options, the scheduled job and the log folder carried while the
	 * plugin was briefly named CartBack, before its release.
	 */
	const OLD_PREFIX = 'cartback_';

	/**
	 * Removes the plain-text copy of the button link from every template that carries it.
	 *
	 * The paragraph under the button that asked the shopper to paste the link into the
	 * browser has no place in front of a customer: the button is the link, and a shopper
	 * whose client shows it can simply press it. The presets and the rows already stored
	 * are both cleaned.
	 */
	private static function retire_fallback_link() {
		global $wpdb;

		$table = self::table( 'templates' );
		$rows  = $wpdb->get_results( "SELECT id, body FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return;
		}

		foreach ( $rows as $row ) {
			$body  = (string) $row['body'];
			$clean = self::strip_fallback_paragraph( $body );

			if ( $clean === $body ) {
				continue;
			}

			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'body'       => $clean,
					'updated_at' => cartwin_now(),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Removes the paragraph that asked the shopper to paste the button link into the
	 * browser. Works on the plain text of each paragraph, so a translated copy is found
	 * too, and it can never touch anything outside that one paragraph.
	 *
	 * @param string $body Template body.
	 * @return string
	 */
	private static function strip_fallback_paragraph( $body ) {
		$paragraph = '<p style="margin:14px 0 0;font-size:12px;line-height:1.6;color:#8a8f98;word-break:break-all;">If the button does not work, copy this link into your browser:<br>{{cart.checkout_url}}</p>';

		$body = str_replace( array( $paragraph . "\n", $paragraph ), '', $body );
		if ( false === stripos( $body, 'copy this link' ) ) {
			return $body;
		}

		$chunks = explode( '</p>', $body );
		$kept   = '';
		$last   = count( $chunks ) - 1;

		foreach ( $chunks as $i => $chunk ) {
			$closes  = $i < $last;
			$text    = $closes ? $chunk . '</p>' : $chunk;
			$is_link = $closes && false !== stripos( $chunk, 'copy this link' ) && false !== strpos( $chunk, '{{cart.checkout_url}}' );
			if ( $is_link ) {
				continue;
			}
			$kept .= $text;
		}

		return $kept;
	}

	/**
	 * Puts the preset bodies back on preset rows that were emptied by a faulty cleanup.
	 *
	 * Only a row whose body is empty and whose name is one of the three presets is filled,
	 * so a template the store wrote itself is never touched.
	 */
	private static function repair_empty_preset_bodies() {
		global $wpdb;

		$table = self::table( 'templates' );
		$rows  = $wpdb->get_results( "SELECT id, name, body FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return;
		}

		$presets = self::preset_bodies();

		foreach ( $rows as $row ) {
			if ( '' !== trim( (string) $row['body'] ) ) {
				continue;
			}
			$name = (string) $row['name'];
			if ( ! isset( $presets[ $name ] ) ) {
				continue;
			}

			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'body'       => $presets[ $name ],
					'updated_at' => cartwin_now(),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * The bodies of the three presets, named as in the seed.
	 *
	 * @return array Name => body.
	 */
	private static function preset_bodies() {
		$bodies = array();

		foreach ( self::preset_templates() as $template ) {
			$bodies[ $template['name'] ] = $template['body'];
		}

		return $bodies;
	}

	/**
	 * Adds the customer's name to the preset subjects, where an earlier build had taken it out.
	 */
	private static function personalise_default_subjects() {
		global $wpdb;

		$table    = self::table( 'templates' );
		$subjects = array(
			'Did you leave something behind?' => 'Did you leave something behind, {{customer.firstname}}?',
			'Any questions about your order?' => 'Any questions about your order, {{customer.firstname}}?',
		);

		foreach ( $subjects as $from => $to ) {
			$wpdb->update(
				$table,
				array(
					'subject'    => $to,
					'updated_at' => cartwin_now(),
				),
				array( 'subject' => $from ),
				array( '%s', '%s' ),
				array( '%s' )
			);
		}
	}

	/**
	 * Brings an installation over from the plugin's previous name.
	 *
	 * Under that name the tables, the options, the scheduled job, the marker on coupons and the
	 * activity-log folder carried the prefix "cartback_". The tables and options are renamed
	 * here, data kept; the entries of the old activity log move into the protected log folder
	 * and the old files are removed.
	 * The plugin was not published under the old name, so this only concerns installations
	 * from its development.
	 *
	 * @return bool Whether something of the old name was found.
	 */
	private static function rename_working_title() {
		global $wpdb;

		$tables = self::tables();
		$found  = false !== get_option( 'cartback_settings' );
		if ( ! $found ) {
			foreach ( $tables as $table ) {
				if ( self::table_exists( str_replace( 'cartwin_', self::OLD_PREFIX, $table ) ) ) {
					$found = true;
					break;
				}
			}
		}
		if ( ! $found ) {
			return false;
		}

		$suppressed = $wpdb->suppress_errors( true );
		$renamed    = array();

		$left = array();
		foreach ( $tables as $table ) {
			$old = str_replace( 'cartwin_', self::OLD_PREFIX, $table );
			if ( ! self::table_exists( $old ) || self::table_exists( $table ) ) {
				continue;
			}
			if ( false !== $wpdb->query( "RENAME TABLE {$old} TO {$table}" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names of this plugin.
				$renamed[] = $table;
			} else {
				$left[ $old ] = $wpdb->last_error; // Taken at once: the next query would clear it.
			}
		}
		if ( $left ) {
			// Not every table made it: the plugin goes on with an empty table for the rest rather than
			// with half a set. What could not be renamed stays where it is, untouched.
			$wpdb->suppress_errors( $suppressed );
			CartWin_Logger::error( 'system', 'Not every table of the previous name could be renamed; their data is untouched', array( 'renamed' => $renamed, 'left' => $left ) );

			return true;
		}

		foreach ( array( 'settings', 'db_version', 'templates_seeded', 'cron_hook', 'weekly_last', 'activated_at', 'review_dismissed' ) as $suffix ) {
			$from = self::OLD_PREFIX . $suffix;
			$to   = 'cartwin_' . $suffix;
			$row  = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $row ) {
				continue;
			}
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $to ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				// Through WordPress, so that the object cache of the site learns of the new name.
				add_option( $to, maybe_unserialize( $row->option_value ), '', $row->autoload );
			}
			delete_option( $from );
			wp_cache_delete( $from, 'options' ); // Without a persistent object cache, WordPress forgets the option itself but not this request's copy of it.
			$renamed[] = $to;
		}
		wp_cache_delete( 'alloptions', 'options' ); // The same goes for the block of options that are loaded with the site.
		// The option names the schedule of the job: the schedules are prefixed like everything else.
		$hook = get_option( 'cartwin_cron_hook' );
		if ( is_string( $hook ) && false !== strpos( $hook, self::OLD_PREFIX ) ) {
			update_option( 'cartwin_cron_hook', str_replace( self::OLD_PREFIX, 'cartwin_', $hook ), false );
		}

		// What the old name left behind in passing: transients, the scheduled job and the marker on coupons.
		$like = $wpdb->esc_like( '_transient_' . self::OLD_PREFIX ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $wpdb->esc_like( '_transient_timeout_' . self::OLD_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( array( 'cron_lock', 'logs_purged_day' ) as $transient ) {
			delete_transient( self::OLD_PREFIX . $transient );
		}
		$like = $wpdb->esc_like( 'cartback_flash_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $wpdb->esc_like( 'cartback_draft_' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		wp_clear_scheduled_hook( self::OLD_PREFIX . 'cron_run' );
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_cartwin_generated' ), array( 'meta_key' => '_' . self::OLD_PREFIX . 'generated' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a one-time renaming of the marker the old name gave the coupons it generated.

		// The activity log of the old name: its entries move into the plugin's protected log
		// folder (a secret subfolder of uploads, non-executable .log files). The old files
		// themselves — executable .php with an exit guard, at a predictable path — are not
		// carried over; once their entries are safe they are removed.
		$uploads = wp_get_upload_dir();
		$old_dir = rtrim( (string) $uploads['basedir'], '/' ) . '/cartback-logs';
		if ( class_exists( 'CartWin_Logger' ) && @is_dir( $old_dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing folder is fine.
			$moved = self::migrate_old_log_dir( $old_dir );
			if ( $moved ) {
				$renamed[] = 'the entries of ' . $moved . ' old log file(s) moved into the protected log folder, the old files removed';
			}
		}
		$wpdb->suppress_errors( $suppressed );

		if ( class_exists( 'CartWin_Settings' ) ) {
			CartWin_Settings::reset_cache();
		}
		CartWin_Logger::info( 'system', 'Installation brought over from the plugin\'s previous name: ' . count( $renamed ) . ' item(s) renamed, data kept', array( 'renamed' => $renamed ) );

		return true;
	}

	/**
	 * Moves the entries of the previous name's log files into the protected log folder.
	 *
	 * The old daily files are executable .php (an exit guard followed by one JSON entry
	 * per line) at a predictable path. Their entries are appended to the day's file in the
	 * secret log folder — through CartWin_Logger::append(), which creates that folder and its
	 * protection (a .htaccess that denies every web request) before the first line is written.
	 * An old file is removed once its entries are safe; the file itself is never carried over,
	 * so no executable code file stays behind at a predictable path. A file that could not be
	 * read, or whose entries could not be written, stays for the next run: nothing is deleted
	 * that was not moved. Files that hold no entries for a date in their name stay where they
	 * are, and with them the folder, untouched.
	 *
	 * @param string $old_dir The log folder of the previous name.
	 * @return int Number of old files whose entries were moved (or that were empty).
	 */
	private static function migrate_old_log_dir( $old_dir ) {
		$moved = 0;
		foreach ( (array) glob( rtrim( (string) $old_dir, '/' ) . '/cartback-*.php' ) as $file ) {
			if ( ! preg_match( '/cartback-(\d{4}-\d{2}-\d{2})\.php$/', (string) $file, $m ) ) {
				continue; // Not a day file: none of our business.
			}
			$raw = @file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- reading a log file inside uploads; when it cannot be read it is left alone, see below.
			if ( false === $raw ) {
				continue; // Not readable: leave it, rather than delete entries that were not moved.
			}
			$keep = array();
			foreach ( explode( "\n", (string) $raw ) as $line ) {
				if ( '{' === substr( ltrim( $line ), 0, 1 ) ) {
					$keep[] = $line;
				}
			}
			if ( $keep && ! CartWin_Logger::append( $m[1], implode( "\n", $keep ) . "\n" ) ) {
				continue; // The log folder is not available, or not everything arrived: the old file waits for the next run.
			}
			@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- removing an emptied log file inside uploads.
			$moved++;
		}

		return $moved;
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * Nothing is sent while the plugin is off, and all data stays. The scheduled jobs are taken
	 * out of WordPress' cron here: a job whose plugin is gone has no callback left, but WordPress
	 * would still start a cron run for it every quarter of an hour.
	 */
	public static function deactivate() {
		foreach ( array( CartWin_Scheduler::EVENT, 'cartwin_engine_soon', 'cartwin_subjects_backfill' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		// A run that was going on holds the lock until its moment passes; free it, so that the
		// first run after reactivating does not wait for that.
		if ( class_exists( 'CartWin_Scheduler' ) ) {
			CartWin_Scheduler::free_lock();
		}
		CartWin_Logger::info( 'system', 'Plugin deactivated: no follow-up is sent until it is activated again; the data stays' );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/**
	 * Table names.
	 *
	 * @return array
	 */
	public static function tables() {
		global $wpdb;

		return array(
			'carts'     => $wpdb->prefix . 'cartwin_carts',
			'items'     => $wpdb->prefix . 'cartwin_cart_items',
			'messages'  => $wpdb->prefix . 'cartwin_messages',
			'templates' => $wpdb->prefix . 'cartwin_templates',
			'rules'     => $wpdb->prefix . 'cartwin_rules',
		);
	}

	/**
	 * One table name.
	 *
	 * @param string $key carts|items|messages|templates|rules.
	 * @return string
	 */
	public static function table( $key ) {
		$tables = self::tables();

		return isset( $tables[ $key ] ) ? $tables[ $key ] : '';
	}

	/**
	 * CREATE TABLE statements for dbDelta.
	 *
	 * Date-times are GMT. "1970-01-01 00:00:00" means "not set".
	 *
	 * @return array
	 */
	public static function schema() {
		global $wpdb;

		$p   = $wpdb->prefix;
		$cc  = $wpdb->get_charset_collate();
		$nil = "'1970-01-01 00:00:00'";

		return array(
			'carts'     => "CREATE TABLE {$p}cartwin_carts (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	token CHAR(32) NOT NULL,
	user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	email VARCHAR(190) NOT NULL DEFAULT '',
	phone VARCHAR(32) NOT NULL DEFAULT '',
	first_name VARCHAR(100) NOT NULL DEFAULT '',
	last_name VARCHAR(100) NOT NULL DEFAULT '',
	cart_contents LONGTEXT NOT NULL,
	other_fields LONGTEXT NOT NULL,
	cart_total DECIMAL(15,4) NOT NULL DEFAULT 0,
	currency VARCHAR(8) NOT NULL DEFAULT '',
	language VARCHAR(10) NOT NULL DEFAULT '',
	status VARCHAR(20) NOT NULL DEFAULT 'normal',
	reminded TINYINT(1) NOT NULL DEFAULT 0,
	planned TINYINT(1) NOT NULL DEFAULT 0,
	recovered TINYINT(1) NOT NULL DEFAULT 0,
	recovered_order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	recovered_total DECIMAL(15,4) NOT NULL DEFAULT 0,
	unsubscribed TINYINT(1) NOT NULL DEFAULT 0,
	unsubscribed_at DATETIME NOT NULL DEFAULT {$nil},
	consent TINYINT(1) NOT NULL DEFAULT 0,
	coupon_code VARCHAR(50) NOT NULL DEFAULT '',
	legacy_id VARCHAR(64) NOT NULL DEFAULT '',
	cart_time DATETIME NOT NULL DEFAULT {$nil},
	abandoned_at DATETIME NOT NULL DEFAULT {$nil},
	completed_at DATETIME NOT NULL DEFAULT {$nil},
	PRIMARY KEY  (id),
	UNIQUE KEY token (token),
	KEY status_time (status,cart_time),
	KEY email (email),
	KEY user_id (user_id),
	KEY legacy_id (legacy_id)
) $cc;",

			'items'     => "CREATE TABLE {$p}cartwin_cart_items (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	cart_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	quantity INT NOT NULL DEFAULT 0,
	line_total DECIMAL(15,4) NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY cart_id (cart_id),
	KEY product_id (product_id)
) $cc;",

			'messages'  => "CREATE TABLE {$p}cartwin_messages (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	cart_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	template_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	channel VARCHAR(20) NOT NULL DEFAULT 'email',
	title VARCHAR(191) NOT NULL DEFAULT '',
	subject TEXT NOT NULL,
	status VARCHAR(20) NOT NULL DEFAULT 'pending',
	scheduled_at DATETIME NOT NULL DEFAULT {$nil},
	sent_at DATETIME NOT NULL DEFAULT {$nil},
	note VARCHAR(191) NOT NULL DEFAULT '',
	track_token CHAR(32) NOT NULL DEFAULT '',
	opened_at DATETIME NOT NULL DEFAULT {$nil},
	open_count INT UNSIGNED NOT NULL DEFAULT 0,
	clicked_at DATETIME NOT NULL DEFAULT {$nil},
	click_count INT UNSIGNED NOT NULL DEFAULT 0,
	unsubscribed_at DATETIME NOT NULL DEFAULT {$nil},
	coupon_code VARCHAR(50) NOT NULL DEFAULT '',
	gateway_id VARCHAR(191) NOT NULL DEFAULT '',
	attempts INT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY cart_id (cart_id),
	KEY status_scheduled (status,scheduled_at),
	KEY track_token (track_token),
	KEY sent_at (sent_at)
) $cc;",

			'templates' => "CREATE TABLE {$p}cartwin_templates (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	channel VARCHAR(20) NOT NULL DEFAULT 'email',
	name VARCHAR(191) NOT NULL DEFAULT '',
	subject TEXT NOT NULL,
	body LONGTEXT NOT NULL,
	frequency INT UNSIGNED NOT NULL DEFAULT 30,
	frequency_unit VARCHAR(10) NOT NULL DEFAULT 'minute',
	is_active TINYINT(1) NOT NULL DEFAULT 1,
	sort_order INT NOT NULL DEFAULT 0,
	meta LONGTEXT NOT NULL,
	created_at DATETIME NOT NULL DEFAULT {$nil},
	updated_at DATETIME NOT NULL DEFAULT {$nil},
	PRIMARY KEY  (id),
	KEY channel_active (channel,is_active)
) $cc;",

			'rules'     => "CREATE TABLE {$p}cartwin_rules (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	name VARCHAR(191) NOT NULL DEFAULT '',
	is_active TINYINT(1) NOT NULL DEFAULT 1,
	priority INT NOT NULL DEFAULT 10,
	match_type VARCHAR(10) NOT NULL DEFAULT 'all',
	conditions LONGTEXT NOT NULL,
	action VARCHAR(30) NOT NULL DEFAULT 'skip_templates',
	action_value LONGTEXT NOT NULL,
	created_at DATETIME NOT NULL DEFAULT {$nil},
	updated_at DATETIME NOT NULL DEFAULT {$nil},
	PRIMARY KEY  (id),
	KEY is_active_priority (is_active,priority)
) $cc;",
		);
	}

	/**
	 * The three preset templates, used at the first activation and when a preset row is repaired.
	 *
	 * @return array
	 */
	private static function preset_templates() {
		return array(
		array(
			'name'           => __( 'Friendly reminder', 'cartwin' ),
			'subject'        => __( 'Did you leave something behind, {{customer.firstname}}?', 'cartwin' ),
			'body'           => '<p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#333333;">Hi {{customer.firstname}},</p>' . "\n"
				. '<p style="margin:0 0 18px;font-size:16px;line-height:1.6;color:#333333;">Looks like you left a few things in your cart at {{site.title}}. No problem at all &ndash; they are still waiting for you, exactly where you left them.</p>' . "\n"
				. '{{cart.product.table}}' . "\n"
				. '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px auto 8px;"><tr><td style="background:#f06434;border-radius:8px;"><a href="{{cart.checkout_url}}" style="display:inline-block;padding:14px 42px;font-family:Helvetica,Arial,sans-serif;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">Complete your order</a></td></tr></table>' . "\n"
				. '<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#6b7280;">Thank you for shopping with us!</p>' . "\n" . '<p style="margin:16px 0 0;font-size:12px;line-height:1.6;color:#8a8f98;">Changed your mind? <a href="{{cart.unsubscribe}}" style="color:#8a8f98;">Stop these reminders</a>.</p>',
			'frequency'      => 30,
			'frequency_unit' => 'minute',
			'sort_order'     => 1,
		),
		array(
			'name'           => __( 'Need a hand?', 'cartwin' ),
			'subject'        => __( 'Any questions about your order, {{customer.firstname}}?', 'cartwin' ),
			'body'           => '<p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#333333;">Hi {{customer.firstname}},</p>' . "\n"
				. '<p style="margin:0 0 18px;font-size:16px;line-height:1.6;color:#333333;">Yesterday you started a checkout at {{site.title}} but did not finish. If something was holding you back &ndash; a question about shipping, payment or the products &ndash; simply reply to this email: a real person reads every message.</p>' . "\n"
				. '{{cart.product.table}}' . "\n"
				. '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px auto 8px;"><tr><td style="background:#f06434;border-radius:8px;"><a href="{{cart.checkout_url}}" style="display:inline-block;padding:14px 42px;font-family:Helvetica,Arial,sans-serif;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">Return to your cart</a></td></tr></table>' . "\n"
				. '<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#6b7280;">We are here to help!</p>' . "\n" . '<p style="margin:16px 0 0;font-size:12px;line-height:1.6;color:#8a8f98;">Changed your mind? <a href="{{cart.unsubscribe}}" style="color:#8a8f98;">Stop these reminders</a>.</p>',
			'frequency'      => 1,
			'frequency_unit' => 'day',
			'sort_order'     => 2,
		),
		array(
			'name'           => __( 'A little thank you', 'cartwin' ),
			'subject'        => __( 'A small thank-you to finish your order', 'cartwin' ),
			'body'           => '<p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#333333;">Hi {{customer.firstname}},</p>' . "\n"
				. '<p style="margin:0 0 18px;font-size:16px;line-height:1.6;color:#333333;">Still thinking it over? As a thank-you for your patience, here is a little something towards your order:</p>' . "\n"
				. '{{#if cart.coupon_code}}<p style="margin:0 0 4px;text-align:center;"><strong style="font-size:26px;letter-spacing:3px;color:#f06434;">{{cart.coupon_code}}</strong></p>{{/if}}' . "\n"
				. '{{#if cart.coupon_expiry}}<p style="margin:0 0 14px;text-align:center;font-size:13px;color:#8a8f98;">Valid until {{cart.coupon_expiry}} &ndash; don\'t let it slip away.</p>{{/if}}' . "\n"
				. '{{cart.product.table}}' . "\n"
				. '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px auto 8px;"><tr><td style="background:#f06434;border-radius:8px;"><a href="{{cart.checkout_url}}" style="display:inline-block;padding:14px 42px;font-family:Helvetica,Arial,sans-serif;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">Complete your order</a></td></tr></table>' . "\n"
				. '<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#6b7280;">Warm regards!</p>' . "\n" . '<p style="margin:16px 0 0;font-size:12px;line-height:1.6;color:#8a8f98;">Changed your mind? <a href="{{cart.unsubscribe}}" style="color:#8a8f98;">Stop these reminders</a>.</p>',
			'frequency'      => 3,
			'frequency_unit' => 'day',
			'sort_order'     => 3,
		),
		);
	}

	/**
	 * Inserts the three preset email templates on the very first activation.
	 */
	public static function seed_templates() {
		global $wpdb;

		if ( get_option( 'cartwin_templates_seeded' ) ) {
			return;
		}

		$table = self::table( 'templates' );
		$now   = cartwin_now();

		$templates = self::preset_templates();

		foreach ( $templates as $template ) {
			$wpdb->insert(
				$table,
				array(
					'channel'        => 'email',
					'name'           => $template['name'],
					'subject'        => $template['subject'],
					'body'           => $template['body'],
					'frequency'      => $template['frequency'],
					'frequency_unit' => $template['frequency_unit'],
					'is_active'      => 1,
					'sort_order'     => $template['sort_order'],
					'meta'           => wp_json_encode( array() ),
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
			);
		}

		add_option( 'cartwin_templates_seeded', 1, '', false );
	}

	/**
	 * Makes sure the cron event exists with the configured interval.
	 */
	public static function schedule_cron() {
		$interval = (int) CartWin_Settings::get( 'cron_minutes' );

		wp_clear_scheduled_hook( 'cartwin_cron_run' );

		if ( CartWin_Settings::get( 'enabled' ) ) {
			// At activation "plugins_loaded" has already passed, so the scheduler's own
			// "cron_schedules" filter is not registered yet; without the interval below,
			// wp_schedule_event() would refuse the job. The scheduler adds the same filter
			// on the next request and its "init" safety net would repair the job anyway.
			$scheduler = CartWin_Scheduler::instance();
			add_filter( 'cron_schedules', array( $scheduler, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- the intervals are the plugin's own (CartWin_Scheduler::schedules()).
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'cartwin_interval_' . $interval, 'cartwin_cron_run' );
			remove_filter( 'cron_schedules', array( $scheduler, 'schedules' ) );
		}
	}

	/**
	 * Removes everything the plugin created. Only called from uninstall.php
	 * when the "delete data" setting is on.
	 */
	public static function uninstall() {
		global $wpdb;

		wp_clear_scheduled_hook( 'cartwin_cron_run' );

		foreach ( self::tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		foreach ( array( 'cartwin_settings', 'cartwin_db_version', 'cartwin_templates_seeded', 'cartwin_weekly_last', 'cartwin_subjects_backfilled', CartWin_Scheduler::LOCK ) as $option ) {
			delete_option( $option );
		}

		delete_transient( 'cartwin_cron_lock' ); // The lock of builds before 1.0.3 was a transient.
		wp_clear_scheduled_hook( 'cartwin_subjects_backfill' );
		delete_transient( CartWin_Logger::PURGED );
		CartWin_Logger::clear_all();
	}
}
