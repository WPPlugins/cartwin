<?php
/**
 * Activity log: every step of the abandoned-cart flow is recorded, so the
 * timings can be tuned against what really happened.
 *
 * One file per day, inside wp-content/uploads/cartwin-logs/<secret>/, where
 * <secret> is a folder name only this site knows (stored in the options table,
 * generated once). The files carry a .log extension PHP does not execute, the
 * folder turns off directory listing and denies every web request, and each
 * entry is one JSON line:
 *
 *   {"time":"2026-01-01T12:00:00+00:00","level":"info","source":"send",
 *    "message":"Reminder sent","context":{"message":12,"cart":3,"to":"…"}}
 *
 * Levels: debug < info < warning < error. The "Log detail" setting decides
 * which of them are written; when logging is off, nothing is written.
 *
 * Writing a log entry must never disturb the shop: a full disk or a folder
 * that cannot be written produces no warning on the page.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Logger {

	const DIR_NAME = 'cartwin-logs';
	const PURGED   = 'cartwin_logs_purged_day';

	/**
	 * Option that holds the name of the secret folder inside the log directory.
	 */
	const SECRET = 'cartwin_log_secret';

	/**
	 * The five characters that could open a PHP tag or break out of a string are written as
	 * JSON escapes, so the raw text of a file can never gain meaning as markup.
	 */
	const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

	/**
	 * Level order, lowest first.
	 *
	 * @var array
	 */
	private static $levels = array( 'debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3 );

	/**
	 * Where the entries come from, in the order of the flow.
	 *
	 * @return array Source => label.
	 */
	public static function sources() {
		return array(
			'capture'  => __( 'Capture', 'cartwin' ),
			'engine'   => __( 'Engine', 'cartwin' ),
			'send'     => __( 'Sending', 'cartwin' ),
			'email'    => __( 'Email', 'cartwin' ),
			'sms'      => __( 'SMS', 'cartwin' ),
			'whatsapp' => __( 'WhatsApp', 'cartwin' ),
			'links'    => __( 'Links and tracking', 'cartwin' ),
			'order'    => __( 'Orders', 'cartwin' ),
			'coupon'   => __( 'Coupons', 'cartwin' ),
			'webhook'  => __( 'Webhooks', 'cartwin' ),
			'import'   => __( 'Import', 'cartwin' ),
			'admin'    => __( 'Store owner', 'cartwin' ),
			'system'   => __( 'System', 'cartwin' ),
			'log'      => __( 'Log', 'cartwin' ),
		);
	}

	/**
	 * @var string|null The log folder of this request: '' when logging is not possible.
	 */
	private static $dir;

	/**
	 * @var bool Stops trying after the first entry that could not be written.
	 */
	private static $broken = false;

	/**
	 * Writes one entry, when logging is on and the level passes the setting.
	 *
	 * @param string $level   debug|info|warning|error.
	 * @param string $source  Origin: capture, engine, send, links, order, … see sources().
	 * @param string $message One line, for a human.
	 * @param array  $context Details for the store owner: cart, message, template, address, …
	 * @return bool Whether the entry was written.
	 */
	public static function add( $level, $source, $message, array $context = array() ) {
		if ( self::$broken || ! isset( self::$levels[ $level ] ) || ! self::accepted( $level ) ) {
			return false;
		}

		$file = self::today_file();
		if ( '' === $file ) {
			return false;
		}

		$entry = wp_json_encode(
			array(
				'time'    => gmdate( 'Y-m-d\TH:i:sP' ),
				'level'   => $level,
				'source'  => (string) $source,
				'message' => (string) $message,
				'context' => self::compact( $context ),
			),
			self::JSON_FLAGS
		);
		if ( ! is_string( $entry ) ) {
			return false;
		}

		$written = @file_put_contents( $file, $entry . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $written ) {
			self::$broken = true;
		}

		return (bool) $written;
	}

	/**
	 * Tracking detail: which cart, why something was skipped, what the engine did.
	 *
	 * @param string $source  Origin.
	 * @param string $message Message.
	 * @param array  $context Details.
	 */
	public static function debug( $source, $message, array $context = array() ) {
		self::add( 'debug', $source, $message, $context );
	}

	/**
	 * A step of the flow: captured, abandoned, sent, restored, recovered.
	 *
	 * @param string $source  Origin.
	 * @param string $message Message.
	 * @param array  $context Details.
	 */
	public static function info( $source, $message, array $context = array() ) {
		self::add( 'info', $source, $message, $context );
	}

	/**
	 * Something was refused or is off, without stopping the flow.
	 *
	 * @param string $source  Origin.
	 * @param string $message Message.
	 * @param array  $context Details.
	 */
	public static function warning( $source, $message, array $context = array() ) {
		self::add( 'warning', $source, $message, $context );
	}

	/**
	 * Something failed: a mail, a gateway, the engine.
	 *
	 * @param string $source  Origin.
	 * @param string $message Message.
	 * @param array  $context Details.
	 */
	public static function error( $source, $message, array $context = array() ) {
		self::add( 'error', $source, $message, $context );
	}

	/**
	 * Keeps an entry readable: long strings are cut, long lists are shortened, objects become their name.
	 *
	 * @param mixed $value Context.
	 * @return mixed
	 */
	private static function compact( $value, $depth = 0 ) {
		if ( is_string( $value ) ) {
			return mb_strlen( $value ) > 240 ? mb_substr( $value, 0, 240 ) . '…' : $value;
		}
		if ( is_array( $value ) ) {
			if ( $depth > 2 || count( $value ) > 25 ) {
				return count( $value ) . ' items';
			}
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ (string) $key ] = self::compact( $item, $depth + 1 );
			}

			return $out;
		}
		if ( is_object( $value ) ) {
			return get_class( $value );
		}
		if ( is_resource( $value ) ) {
			return 'resource';
		}

		return $value;
	}

	/**
	 * Whether the settings let this level be written.
	 *
	 * @param string $level Level.
	 * @return bool
	 */
	private static function accepted( $level ) {
		if ( ! CartWin_Settings::get( 'log_enabled' ) ) {
			return false;
		}
		$floor = 'debug' === CartWin_Settings::get( 'log_level' ) ? 'debug' : 'info';

		return self::$levels[ $level ] >= self::$levels[ $floor ];
	}

	/**
	 * The log folder, created on demand together with its protection.
	 *
	 * Every write of the plugin comes through here: today's entries through path(), the entries
	 * an earlier build left in another place through migrate() and append(). So a file only ever
	 * appears in a folder that is protected already — an empty index.html, and a .htaccess that
	 * denies every web request, in the log folder and in the secret folder inside it.
	 *
	 * When the protection cannot be put in place the folder is not used: the log stays off for
	 * the request, rather than writing what a customer typed at the checkout into a folder
	 * anybody could read.
	 *
	 * @return string Empty when there is no writable, protected uploads folder.
	 */
	private static function dir() {
		if ( null !== self::$dir ) {
			return self::$dir;
		}
		self::$dir = '';
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return '';
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		/**
		 * Filters the folder the activity log is written to.
		 *
		 * @param string $dir Folder, inside the uploads folder by default.
		 */
		$base = (string) apply_filters( 'cartwin_log_dir', trailingslashit( $uploads['basedir'] ) . self::DIR_NAME );
		if ( '' === $base || ( ! is_dir( $base ) && ! @wp_mkdir_p( $base ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return '';
		}
		if ( ! self::protect( $base ) ) {
			return '';
		}

		// The entries live one level deeper, in a folder whose name only this site knows.
		$secret = (string) get_option( self::SECRET );
		if ( ! preg_match( '/^[a-f0-9]{20}$/', $secret ) ) {
			$secret = substr( bin2hex( random_bytes( 10 ) ), 0, 20 );
			update_option( self::SECRET, $secret, false );
		}
		$dir = $base . '/' . $secret;
		if ( ! is_dir( $dir ) && ! @wp_mkdir_p( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return '';
		}
		if ( ! self::protect( $dir ) ) {
			return '';
		}
		self::$dir = $dir;

		self::migrate( $base, $dir );

		return $dir;
	}

	/**
	 * Puts the protection files of a log folder in place.
	 *
	 * The .htaccess denies every web request; the index.html is an empty page for a server that
	 * lists folders and takes no notice of the former.
	 *
	 * @param string $dir Folder.
	 * @return bool Whether both are there afterwards, as regular files. (A folder of the same name is not a protection.)
	 */
	private static function protect( $dir ) {
		$htaccess = $dir . '/.htaccess';
		if ( ! is_file( $htaccess ) ) {
			// Built from "\n" on purpose: the rule goes out with line feeds, whatever line endings this file has.
			$rule = "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
			@file_put_contents( $htaccess, $rule ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection for the plugin's own log folder; when it cannot be written the folder is not used (see the return).
			if ( ! is_file( $htaccess ) ) {
				return false; // Without the deny rule the folder is not protected, so it is not used and nothing else is written into it.
			}
		}
		if ( ! is_file( $dir . '/index.html' ) ) {
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection for the plugin's own log folder.
		}

		return is_file( $dir . '/index.html' );
	}

	/**
	 * The file of one day: the one that is written to.
	 *
	 * The last part of the name follows from the secret folder and the date, so every request
	 * computes the same name and two requests that write in the same moment share one file.
	 * A file that an earlier build named differently is still the file of its day.
	 *
	 * The folder the file lies in exists by then, together with its protection (see dir()).
	 *
	 * @param string $date Y-m-d.
	 * @return string Empty for a date that is not a date.
	 */
	public static function path( $date ) {
		$dir  = self::dir();
		$date = preg_replace( '/[^0-9-]/', '', (string) $date );
		if ( '' === $dir || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}
		$files = self::day_files( $dir, $date );
		if ( $files ) {
			return $files[0];
		}

		return $dir . '/cartwin-' . $date . '-' . substr( hash_hmac( 'sha256', 'file:' . $date, (string) get_option( self::SECRET ) ), 0, 6 ) . '.log';
	}

	/**
	 * Appends lines to the file of one day.
	 *
	 * For entries that an earlier build of the plugin kept in another place. The folder and its
	 * protection are created first (path() leads through dir()), so the lines never land in an
	 * unprotected folder.
	 *
	 * @param string $date Y-m-d.
	 * @param string $text Lines, each ending in a line break.
	 * @return bool Whether everything arrived.
	 */
	public static function append( $date, $text ) {
		$file = self::path( $date );
		if ( '' === $file ) {
			return false;
		}
		$written = @file_put_contents( $file, $text, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- appending to the plugin's own log file; the result is what is returned.

		return strlen( $text ) === $written;
	}

	/**
	 * Every file that holds the entries of one day, by name. There is normally exactly one.
	 *
	 * @param string $dir  Log folder.
	 * @param string $date Y-m-d.
	 * @return array
	 */
	private static function day_files( $dir, $date ) {
		$files = (array) glob( $dir . '/cartwin-' . $date . '-*.log' );
		sort( $files, SORT_STRING );

		return array_values( $files );
	}

	/**
	 * Moves log files written by an earlier build into the secret folder.
	 *
	 * The old files sat at a predictable path and carried a .php extension with an
	 * exit guard. Their entries are kept and written to non-executable .log files
	 * inside the secret folder; an old file is removed once its entries are there.
	 * One that could not be read, or whose entries could not be written, stays.
	 *
	 * Called from dir(), which protected both folders before it comes here.
	 *
	 * @param string $base The log folder, as earlier builds used it.
	 * @param string $dir  The secret folder the entries live in now.
	 */
	private static function migrate( $base, $dir ) {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		foreach ( (array) glob( $base . '/cartwin-*.php' ) as $old ) {
			if ( ! preg_match( '/cartwin-(\d{4}-\d{2}-\d{2})\.php$/', (string) $old, $m ) ) {
				continue;
			}
			$raw = @file_get_contents( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- reading the plugin's own log file of an earlier build, inside uploads; when it cannot be read it is left alone, see below.
			if ( false === $raw ) {
				continue; // Not readable: leave it, rather than lose its entries.
			}
			$keep = array();
			foreach ( explode( "\n", (string) $raw ) as $line ) {
				if ( '{' === substr( ltrim( $line ), 0, 1 ) ) {
					$keep[] = $line;
				}
			}
			$new  = $dir . '/cartwin-' . $m[1] . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 ) . '.log';
			$text = implode( "\n", $keep ) . ( $keep ? "\n" : '' );
			$size = @file_put_contents( $new, $text, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing the plugin's own log file; the result is checked on the next line.
			if ( strlen( $text ) !== $size ) {
				@unlink( $new ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- the incomplete copy, if there is one.
				continue; // The entries are not safe yet: the old file stays for the next run.
			}
			@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- removing the plugin's own log file, whose entries were just moved.
		}
	}

	/**
	 * Today's file. dir() put the protection files in place before it answers.
	 *
	 * @return string Empty when logging is not possible.
	 */
	public static function today_file() {
		return self::path( gmdate( 'Y-m-d' ) );
	}

	/**
	 * The log files, newest first.
	 *
	 * @return array Each with date, file, size, entries.
	 */
	public static function files() {
		$dir   = self::dir();
		$files = array();
		if ( '' === $dir ) {
			return $files;
		}
		foreach ( (array) glob( $dir . '/cartwin-*.log' ) as $file ) {
			if ( ! preg_match( '/cartwin-(\d{4}-\d{2}-\d{2})-[a-f0-9]{4,8}\.log$/', (string) $file, $m ) ) {
				continue;
			}
			$files[] = array(
				'date'    => $m[1],
				'file'    => $file,
				'size'    => (int) @filesize( $file ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file the cleanup removed a moment ago reads as 0 bytes.
				'entries' => self::count_entries( $file ),
			);
		}
		usort(
			$files,
			function ( $a, $b ) {
				return strcmp( $b['date'], $a['date'] );
			}
		);

		return $files;
	}

	/**
	 * Number of entries in a file. An entry is one line that starts with a brace, the first one too.
	 *
	 * @param string $file File.
	 * @return int
	 */
	private static function count_entries( $file ) {
		$raw = (string) @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- reading the plugin's own log file inside uploads.

		return '' === trim( $raw ) ? 0 : (int) preg_match_all( '#^\{#m', $raw );
	}

	/**
	 * The entries of one day, newest first, after the filters. Every file of the day is read.
	 *
	 * @param string $date  Y-m-d.
	 * @param array  $args  Optional: level, source, search, limit.
	 * @return array Array( 'entries' => the last "limit" matches, 'total' => matches before the limit ).
	 */
	public static function entries( $date, array $args = array() ) {
		$result = array( 'entries' => array(), 'total' => 0 );
		$dir    = self::dir();
		$date   = preg_replace( '/[^0-9-]/', '', (string) $date );
		if ( '' === $dir || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! self::day_files( $dir, $date ) ) {
			return $result;
		}

		$level   = isset( $args['level'] ) && isset( self::$levels[ $args['level'] ] ) ? $args['level'] : '';
		$source  = isset( $args['source'] ) ? sanitize_key( (string) $args['source'] ) : '';
		$search  = isset( $args['search'] ) ? trim( strtolower( sanitize_text_field( (string) $args['search'] ) ) ) : '';
		$limit   = max( 1, min( 2000, isset( $args['limit'] ) ? (int) $args['limit'] : 300 ) );

		$matched = array();
		foreach ( self::day_files( $dir, $date ) as $file ) {
			$handle = @fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged -- reading the plugin's own log file; one that vanished is skipped on the next line.
			if ( ! $handle ) {
				continue;
			}

			while ( false !== ( $line = fgets( $handle ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- the loop ends when fgets() returns false.
				if ( '{' !== substr( ltrim( $line ), 0, 1 ) ) {
					continue; // The exit guard and blank lines.
				}
				$entry = json_decode( $line, true );
				if ( ! is_array( $entry ) || ! isset( $entry['level'], $entry['source'], $entry['message'] ) ) {
					continue;
				}
				if ( '' !== $level && $level !== $entry['level'] ) {
					continue;
				}
				if ( '' !== $source && $source !== $entry['source'] ) {
					continue;
				}
				// Searched in the entry as it reads, not in the line of the file, where < & ' " are escapes.
				if ( '' !== $search && false === strpos( strtolower( (string) wp_json_encode( $entry ) ), $search ) ) {
					continue;
				}
				$matched[] = $entry;
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the plugin's own log file.
		}

		return array(
			'entries' => array_reverse( array_slice( $matched, -$limit ) ),
			'total'   => count( $matched ),
		);
	}

	/**
	 * The text of one day's log, without the exit guard: for downloads. Every file of the day is read.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function plain( $date ) {
		$out  = array();
		$dir  = self::dir();
		$date = preg_replace( '/[^0-9-]/', '', (string) $date );
		if ( '' === $dir || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}
		foreach ( self::day_files( $dir, $date ) as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}
			foreach ( (array) file( $file, FILE_IGNORE_NEW_LINES ) as $line ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- reading the plugin's own log file.
				if ( '{' !== substr( ltrim( $line ), 0, 1 ) ) {
					continue;
				}
				$entry = json_decode( $line, true );
				if ( ! is_array( $entry ) ) {
					$out[] = $line;
					continue;
				}
				$context = isset( $entry['context'] ) ? (string) wp_json_encode( $entry['context'] ) : '';
				$out[]   = sprintf( '%s  %-7s %-9s %s %s', $entry['time'], $entry['level'], $entry['source'], $entry['message'], '' !== $context && '{}' !== $context && 'null' !== $context ? $context : '' );
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * Removes every entry about the given carts and addresses, from every log file.
	 *
	 * Used when a customer asks for their data to be erased.
	 *
	 * @param array $cart_ids Cart ids.
	 * @param array $emails   Email addresses.
	 * @param array $phones   Phone numbers, in whatever form they were written.
	 * @return int Entries removed.
	 */
	public static function forget( array $cart_ids, array $emails = array(), array $phones = array() ) {
		$removed = 0;
		$ids     = array_values( array_filter( array_map( 'intval', $cart_ids ) ) );
		$emails  = array_values( array_filter( array_map( 'strtolower', array_map( 'trim', array_map( 'strval', $emails ) ) ) ) );
		$numbers = array();
		$cc      = (string) CartWin_Settings::get( 'sms_default_cc' );
		foreach ( $phones as $phone ) {
			// The log holds a number as the shopper typed it and in the form it was sent in: both are
			// compared in their international form.
			$digits = preg_replace( '/\D+/', '', cartwin_normalize_phone( (string) $phone, $cc ) );
			if ( strlen( $digits ) >= 7 ) {
				$numbers[] = $digits;
			}
		}
		$numbers = array_values( array_unique( $numbers ) );
		if ( ! $ids && ! $emails && ! $numbers ) {
			return 0;
		}

		foreach ( self::files() as $info ) {
			$lines  = (array) file( $info['file'], FILE_IGNORE_NEW_LINES );
			$kept   = array();
			$change = false;
			foreach ( $lines as $line ) {
				$entry = '{' === substr( ltrim( $line ), 0, 1 ) ? json_decode( $line, true ) : null;
				if ( is_array( $entry ) && self::mentions( $entry, $ids, $emails, $numbers, 0, $cc ) ) {
					$change = true;
					$removed++;
					continue;
				}
				$kept[] = $line;
			}
			if ( $change ) {
				if ( $kept ) {
					$kept[] = '';
				}
				@file_put_contents( $info['file'], implode( "\n", $kept ), LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- rewriting the plugin's own log file.
			}
		}

		return $removed;
	}

	/**
	 * Whether an entry is about one of the given carts, addresses or numbers.
	 *
	 * A cart id only counts under a key that means a cart: a message id, a user id or an amount
	 * is a number too, and would remove the entries of other customers. Addresses and numbers
	 * are compared by their value, wherever in the entry they appear.
	 *
	 * @param array  $entry   Entry.
	 * @param array  $ids     Cart ids.
	 * @param array  $emails  Lower-cased email addresses.
	 * @param array  $numbers Phone numbers in their international form, digits only.
	 * @param int    $depth   How deep in the context we are.
	 * @param string $cc      The store's default country code.
	 * @return bool
	 */
	private static function mentions( array $entry, array $ids, array $emails, array $numbers, $depth = 0, $cc = '1' ) {
		$context = isset( $entry['context'] ) && is_array( $entry['context'] ) ? $entry['context'] : array();
		foreach ( $context as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( $depth < 3 && self::mentions( array( 'context' => $value ), $ids, $emails, $numbers, $depth + 1, $cc ) ) {
					return true;
				}
				continue;
			}
			if ( ! is_scalar( $value ) || is_bool( $value ) ) {
				continue;
			}
			$number = (int) $value;
			if ( $ids && is_string( $key ) && in_array( $key, array( 'cart', 'cart_id' ), true ) && $number > 0 && trim( (string) $value ) === (string) $number && in_array( $number, $ids, true ) ) {
				return true;
			}
			$text = strtolower( trim( (string) $value ) );
			if ( '' === $text ) {
				continue;
			}
			if ( $emails && in_array( $text, $emails, true ) ) {
				return true;
			}
			if ( $numbers && strlen( preg_replace( '/\D+/', '', $text ) ) >= 7 && in_array( preg_replace( '/\D+/', '', cartwin_normalize_phone( $text, $cc ) ), $numbers, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Deletes every log file.
	 *
	 * @return int Files removed.
	 */
	public static function clear_all() {
		$removed = 0;
		foreach ( self::files() as $info ) {
			if ( @unlink( $info['file'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- removing the plugin's own log files; the result is what is counted.
				$removed++;
			}
		}
		delete_transient( self::PURGED );

		return $removed;
	}

	/**
	 * Deletes log files older than the configured number of days. Runs at most once a day.
	 *
	 * @param int $days Days to keep.
	 * @return int Files removed.
	 */
	public static function purge_old( $days ) {
		$today = gmdate( 'Y-m-d' );
		if ( get_transient( self::PURGED ) === $today ) {
			return 0;
		}
		set_transient( self::PURGED, $today, DAY_IN_SECONDS );

		$cutoff  = gmdate( 'Y-m-d', strtotime( $today ) - max( 1, (int) $days ) * DAY_IN_SECONDS );
		$removed = 0;
		foreach ( self::files() as $info ) {
			if ( $info['date'] < $cutoff && @unlink( $info['file'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- removing the plugin's own expired log files; the result is what is counted.
				$removed++;
			}
		}

		return $removed;
	}
}
