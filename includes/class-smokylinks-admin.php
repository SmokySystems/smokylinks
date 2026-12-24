<?php
/**
 * Admin screens: link report, settings, editor panel assets.
 *
 * @package SmokyLinks
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Report table: every published page with its inbound and outbound link counts.
 */
class SmokyLinks_Report_Table extends WP_List_Table {

	/**
	 * Set up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'page',
				'plural'   => 'pages',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'title'    => __( 'Title', 'smokylinks' ),
			'type'     => __( 'Type', 'smokylinks' ),
			'inbound'  => __( 'Links in', 'smokylinks' ),
			'outbound' => __( 'Links out', 'smokylinks' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title'    => array( 'title', false ),
			'inbound'  => array( 'inbound', true ),
			'outbound' => array( 'outbound', false ),
		);
	}

	/**
	 * Filter links above the table.
	 *
	 * @return array
	 */
	protected function get_views() {
		global $wpdb;

		$table = esc_sql( SmokyLinks_Index::table() );
		$types = SmokyLinks_Index::post_types();
		if ( empty( $types ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table. Placeholder lists are generated from the number of values and every value goes through prepare(); ORDER BY comes from a whitelist.
		$all = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type IN ({$placeholders})", $types ) );

		$orphans = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type IN ({$placeholders}) AND NOT EXISTS (SELECT 1 FROM {$table} x WHERE x.target_id = p.ID)", $types ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$current = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
		$base    = admin_url( 'admin.php?page=smokylinks' );

		return array(
			'all'     => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $base ),
				'orphans' === $current ? '' : ' class="current"',
				esc_html__( 'All', 'smokylinks' ),
				$all
			),
			'orphans' => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'view', 'orphans', $base ) ),
				'orphans' === $current ? ' class="current"' : '',
				esc_html__( 'Orphan pages', 'smokylinks' ),
				$orphans
			),
		);
	}

	/**
	 * Query and set the items.
	 */
	public function prepare_items() {
		global $wpdb;

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

		$table = esc_sql( SmokyLinks_Index::table() );
		$types = SmokyLinks_Index::post_types();
		if ( empty( $types ) ) {
			$this->items = array();
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$per_page = 20;
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$offset   = ( $paged - 1 ) * $per_page;
		$orphans  = isset( $_GET['view'] ) && 'orphans' === sanitize_key( wp_unslash( $_GET['view'] ) );
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$orderby  = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'inbound';
		$order    = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'DESC' : 'ASC';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$columns = array(
			'title'    => 'p.post_title',
			'inbound'  => 'inbound',
			'outbound' => 'outbound',
		);
		$orderby = isset( $columns[ $orderby ] ) ? $columns[ $orderby ] : 'inbound';

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$where        = "p.post_status = 'publish' AND p.post_type IN ({$placeholders})";
		$args         = $types;

		if ( '' !== $search ) {
			$where .= ' AND p.post_title LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		if ( $orphans ) {
			$where .= " AND NOT EXISTS (SELECT 1 FROM {$table} x WHERE x.target_id = p.ID)";
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table. Placeholder lists are generated from the number of values and every value goes through prepare(); ORDER BY comes from a whitelist.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$where}", $args ) );

		$this->items = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type,
					(SELECT COUNT(*) FROM {$table} li WHERE li.target_id = p.ID) AS inbound,
					(SELECT COUNT(*) FROM {$table} lo WHERE lo.source_id = p.ID) AS outbound
				FROM {$wpdb->posts} p
				WHERE {$where}
				ORDER BY {$orderby} {$order}, p.ID ASC
				LIMIT %d OFFSET %d",
				array_merge( $args, array( $per_page, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Title column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_title( $item ) {
		$title = '' !== $item['post_title'] ? $item['post_title'] : __( '(no title)', 'smokylinks' );
		$edit  = get_edit_post_link( (int) $item['ID'] );
		$out   = $edit
			? sprintf( '<strong><a href="%s">%s</a></strong>', esc_url( $edit ), esc_html( $title ) )
			: '<strong>' . esc_html( $title ) . '</strong>';

		$actions = array(
			'view' => sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( (int) $item['ID'] ) ), esc_html__( 'View', 'smokylinks' ) ),
		);

		return $out . $this->row_actions( $actions );
	}

	/**
	 * Default column output.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'type':
				$object = get_post_type_object( $item['post_type'] );
				return esc_html( $object ? $object->labels->singular_name : $item['post_type'] );
			case 'inbound':
				return '0' === (string) $item['inbound']
					? '<span style="color:#b32d2e;font-weight:600;">0</span>'
					: esc_html( (string) (int) $item['inbound'] );
			case 'outbound':
				return esc_html( (string) (int) $item['outbound'] );
		}
		return '';
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No pages found.', 'smokylinks' );
	}
}

/**
 * Admin screens and editor assets.
 */
class SmokyLinks_Admin {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_classic_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'classic_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SMOKYLINKS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=smokylinks' ) ) . '">' . esc_html__( 'Link report', 'smokylinks' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'SmokyLinks', 'smokylinks' ),
			__( 'SmokyLinks', 'smokylinks' ),
			'manage_options',
			'smokylinks',
			array( __CLASS__, 'render_report' ),
			'dashicons-admin-links',
			80
		);
		add_submenu_page( 'smokylinks', __( 'Link report', 'smokylinks' ), __( 'Link report', 'smokylinks' ), 'manage_options', 'smokylinks', array( __CLASS__, 'render_report' ) );
		add_submenu_page( 'smokylinks', __( 'SmokyLinks settings', 'smokylinks' ), __( 'Settings', 'smokylinks' ), 'manage_options', 'smokylinks-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'smokylinks',
			'smokylinks_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$types = array();
		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $type ) {
				$type = sanitize_key( $type );
				if ( post_type_exists( $type ) ) {
					$types[] = $type;
				}
			}
		}
		if ( empty( $types ) ) {
			$types = array( 'post', 'page' );
		}

		$max = isset( $input['max_suggestions'] ) ? absint( $input['max_suggestions'] ) : 15;
		$max = max( 1, min( 50, $max ) );

		// Content types changed, so the index has to be rebuilt.
		update_option( 'smokylinks_indexed', '0', false );

		return array(
			'post_types'      => $types,
			'max_suggestions' => $max,
		);
	}

	/**
	 * Scripts for the report page.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function admin_assets( $hook ) {
		if ( 'toplevel_page_smokylinks' !== $hook ) {
			return;
		}

		wp_enqueue_script( 'smokylinks-admin', SMOKYLINKS_URL . 'assets/admin.js', array( 'wp-api-fetch' ), SMOKYLINKS_VERSION, true );
		wp_localize_script(
			'smokylinks-admin',
			'smokylinksAdmin',
			array(
				/* translators: 1: number of pages processed, 2: total number of pages */
				'progress' => __( 'Scanned %1$d of %2$d pages…', 'smokylinks' ),
				'failed'   => __( 'Something went wrong. Please try again.', 'smokylinks' ),
			)
		);
	}

	/**
	 * Block editor panel.
	 */
	public static function editor_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! in_array( $screen->post_type, SmokyLinks_Index::post_types(), true ) ) {
			return;
		}

		wp_enqueue_script(
			'smokylinks-editor',
			SMOKYLINKS_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-editor', 'wp-block-editor' ),
			SMOKYLINKS_VERSION,
			true
		);
		wp_set_script_translations( 'smokylinks-editor', 'smokylinks', SMOKYLINKS_DIR . 'languages' );
	}

	/**
	 * Is this a classic-editor screen for a post type the plugin works with?
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	private static function is_classic_screen( $post ) {
		return $post instanceof WP_Post
			&& in_array( $post->post_type, SmokyLinks_Index::post_types(), true )
			&& ! use_block_editor_for_post( $post );
	}

	/**
	 * Suggestions box for the classic editor.
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 */
	public static function add_classic_meta_box( $post_type, $post ) {
		if ( ! self::is_classic_screen( $post ) ) {
			return;
		}
		add_meta_box( 'smokylinks-suggestions', __( 'Internal link suggestions', 'smokylinks' ), array( __CLASS__, 'render_classic_meta_box' ), $post_type, 'side', 'default' );
	}

	/**
	 * Meta box content; the script fills it in.
	 */
	public static function render_classic_meta_box() {
		?>
		<p><button type="button" class="button button-primary" id="smokylinks-find"><?php esc_html_e( 'Find link suggestions', 'smokylinks' ); ?></button> <span class="spinner" id="smokylinks-spinner" style="float:none;"></span></p>
		<p id="smokylinks-message" style="color:#b32d2e;" aria-live="polite"></p>
		<ul id="smokylinks-results" style="margin:0;padding:0;list-style:none;"></ul>
		<?php
	}

	/**
	 * Script for the classic editor box.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function classic_assets( $hook ) {
		global $post;

		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! self::is_classic_screen( $post ) ) {
			return;
		}

		wp_enqueue_script( 'smokylinks-classic', SMOKYLINKS_URL . 'assets/classic.js', array( 'wp-api-fetch', 'wp-i18n' ), SMOKYLINKS_VERSION, true );
		wp_set_script_translations( 'smokylinks-classic', 'smokylinks', SMOKYLINKS_DIR . 'languages' );
		wp_localize_script( 'smokylinks-classic', 'smokylinksClassic', array( 'postId' => (int) $post->ID ) );
	}

	/**
	 * Link report page.
	 */
	public static function render_report() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$indexed = '1' === get_option( 'smokylinks_indexed', '0' );
		$table   = new SmokyLinks_Report_Table();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SmokyLinks – Link report', 'smokylinks' ); ?></h1>

			<?php if ( ! $indexed ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'The link index has not been built yet. Click “Scan all pages” to count the internal links on your site.', 'smokylinks' ); ?></p></div>
			<?php endif; ?>

			<p>
				<button type="button" class="button button-primary" id="smokylinks-reindex"><?php esc_html_e( 'Scan all pages', 'smokylinks' ); ?></button>
				<span id="smokylinks-reindex-status" style="margin-left:10px;" aria-live="polite"></span>
			</p>
			<p class="description"><?php esc_html_e( 'Orphan pages have no internal links pointing to them. Search engines and visitors find them hard to reach. Add links to them from related pages.', 'smokylinks' ); ?></p>

			<form method="get">
				<input type="hidden" name="page" value="smokylinks" />
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
				if ( isset( $_GET['view'] ) && 'orphans' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) {
					echo '<input type="hidden" name="view" value="orphans" />';
				}
				$table->views();
				$table->search_box( __( 'Search pages', 'smokylinks' ), 'smokylinks-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Settings page.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = SmokyLinks_Index::settings();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SmokyLinks settings', 'smokylinks' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'smokylinks' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Content types', 'smokylinks' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $post_types as $type ) : ?>
									<label style="display:block;margin-bottom:4px;">
										<input type="checkbox" name="smokylinks_settings[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $settings['post_types'], true ) ); ?> />
										<?php echo esc_html( $type->labels->name ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Link suggestions and the report cover these content types. After changing this, scan all pages again on the Link report screen.', 'smokylinks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="smokylinks-max"><?php esc_html_e( 'Suggestions per post', 'smokylinks' ); ?></label></th>
						<td><input type="number" id="smokylinks-max" name="smokylinks_settings[max_suggestions]" value="<?php echo esc_attr( (string) (int) $settings['max_suggestions'] ); ?>" min="1" max="50" class="small-text" /></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
