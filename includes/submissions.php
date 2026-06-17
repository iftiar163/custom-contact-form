<?php
/**
 * Submissions viewer — Phase 5
 *
 * Registers an admin submenu page under MyForm that renders a
 * WP_List_Table showing every submission stored in wp_myform_submissions.
 *
 * Features:
 *   - Filter by form
 *   - Full-text search across all field values
 *   - Bulk delete
 *   - Per-row delete
 *   - CSV export
 *   - Pagination (20 per page)
 *   - View full submission in a detail panel
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── 1. Register the submenu page ─────────────────────────────────────────────

add_action( 'admin_menu', 'myform_register_submissions_page' );

function myform_register_submissions_page() {
    add_submenu_page(
        'edit.php?post_type=myform',   // parent: our CPT menu
        'Form Submissions',            // page <title>
        'Submissions',                 // menu label
        'manage_options',              // capability required
        'myform-submissions',          // menu slug
        'myform_submissions_page_cb'   // render callback
    );
}


// ─── 2. Load WP_List_Table base class ────────────────────────────────────────
// WP_List_Table is not autoloaded on every admin page — only on pages that
// WordPress itself uses it. We load it manually wherever we need it.

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}


// ─── 3. Our list table class ──────────────────────────────────────────────────

class Myform_Submissions_Table extends WP_List_Table {

    /** @var string  Current search query */
    private $search = '';

    /** @var int     Filtered form ID (0 = all forms) */
    private $form_id = 0;

    public function __construct() {
        parent::__construct( array(
            'singular' => 'submission',
            'plural'   => 'submissions',
            'ajax'     => false,
        ) );

        $this->search  = isset( $_GET['s'] )       ? sanitize_text_field( wp_unslash( $_GET['s'] ) )       : '';
        $this->form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
    }

    // ── Column definitions ─────────────────────────────────────────────────

    public function get_columns() {
        return array(
            'cb'         => '<input type="checkbox" />',
            'id'         => '#',
            'form_name'  => 'Form',
            'fields'     => 'Fields submitted',
            'ip_address' => 'IP address',
            'created_at' => 'Date',
            'actions'    => 'Actions',
        );
    }

    // Which columns are sortable
    public function get_sortable_columns() {
        return array(
            'id'         => array( 'id', true ),
            'created_at' => array( 'created_at', true ),
        );
    }

    // Checkbox column — required for bulk actions
    public function column_cb( $item ) {
        return '<input type="checkbox" name="submission_ids[]" value="' . absint( $item['id'] ) . '">';
    }

    // ID column
    public function column_id( $item ) {
        return '<strong>#' . absint( $item['id'] ) . '</strong>';
    }

    // Form name column — shows the post title of the parent form
    public function column_form_name( $item ) {
        $title = get_the_title( $item['form_id'] );
        $label = $title ?: 'Form #' . $item['form_id'];
        return '<span style="display:inline-block;padding:2px 8px;background:#e6f1fb;color:#185fa5;border-radius:3px;font-size:11px;font-weight:600;">'
               . esc_html( $label ) . '</span>';
    }

    // Fields column — render each key:value as a pill
    public function column_fields( $item ) {
        $fields = json_decode( $item['fields'], true );
        if ( ! is_array( $fields ) || empty( $fields ) ) return '—';

        $pills = '';
        foreach ( $fields as $key => $val ) {
            // Truncate long values to 40 chars for the table view
            $display_val = mb_strlen( $val ) > 40
                ? mb_substr( $val, 0, 40 ) . '…'
                : $val;

            $pills .= '<span style="display:inline-block;background:#f0f0f1;border-radius:10px;padding:2px 8px;font-size:11px;margin:2px 2px 2px 0;">'
                    . esc_html( $key ) . ': '
                    . '<strong>' . esc_html( $display_val ) . '</strong>'
                    . '</span>';
        }

        return '<div style="display:flex;flex-wrap:wrap;gap:2px;">' . $pills . '</div>';
    }

    // IP address column
    public function column_ip_address( $item ) {
        return '<span style="color:#50575e;font-family:monospace;font-size:11px;">'
               . esc_html( $item['ip_address'] ) . '</span>';
    }

    // Date column — human-readable diff + full date on hover
    public function column_created_at( $item ) {
        $timestamp = strtotime( $item['created_at'] );
        $diff      = human_time_diff( $timestamp, current_time( 'timestamp' ) );
        $full_date = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );

        return '<span title="' . esc_attr( $full_date ) . '" style="color:#50575e;white-space:nowrap;cursor:default;">'
               . esc_html( $diff ) . ' ago</span>';
    }

    // Actions column — View and Delete links
    public function column_actions( $item ) {
        $submission_id = absint( $item['id'] );

        // Delete URL includes a nonce for security
        $delete_url = wp_nonce_url(
            add_query_arg( array(
                'page'          => 'myform-submissions',
                'action'        => 'delete',
                'submission_id' => $submission_id,
            ), admin_url( 'edit.php?post_type=myform' ) ),
            'myform_delete_submission_' . $submission_id
        );

        // View URL opens the detail panel via JS
        $view_url = add_query_arg( array(
            'page'          => 'myform-submissions',
            'action'        => 'view',
            'submission_id' => $submission_id,
        ), admin_url( 'edit.php?post_type=myform' ) );

        return '<a href="' . esc_url( $view_url ) . '" style="color:#2271b1;font-size:11px;margin-right:8px;">View</a>'
             . '<a href="' . esc_url( $delete_url ) . '" style="color:#a00;font-size:11px;" '
             . 'onclick="return confirm(\'Delete this submission?\')">Delete</a>';
    }

    // Default column fallback
    public function column_default( $item, $column_name ) {
        return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '—';
    }

    // ── Bulk actions ───────────────────────────────────────────────────────

    public function get_bulk_actions() {
        return array( 'bulk_delete' => 'Delete' );
    }

    // ── Data fetching ──────────────────────────────────────────────────────

    public function prepare_items() {
        global $wpdb;

        $table       = $wpdb->prefix . 'myform_submissions';
        $per_page    = 20;
        $current_page = $this->get_pagenum();
        $offset      = ( $current_page - 1 ) * $per_page;

        // Build WHERE clause dynamically
        $where  = 'WHERE 1=1';
        $params = array();

        if ( $this->form_id ) {
            $where   .= ' AND form_id = %d';
            $params[] = $this->form_id;
        }

        if ( $this->search ) {
            // Search inside the JSON fields column — LIKE is sufficient for this
            $where   .= ' AND fields LIKE %s';
            $params[] = '%' . $wpdb->esc_like( $this->search ) . '%';
        }

        // ORDER BY
        $orderby = isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], array( 'id', 'created_at' ), true )
            ? sanitize_key( $_GET['orderby'] )
            : 'id';

        $order = isset( $_GET['order'] ) && strtoupper( $_GET['order'] ) === 'ASC' ? 'ASC' : 'DESC';

        // Total count for pagination
        if ( ! empty( $params ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} {$where}",
                $params
            ) );
        } else {
            $total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        }

        // Fetch the current page of results
        $query = "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
        array_push( $params, $per_page, $offset );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $this->items = $wpdb->get_results( $wpdb->prepare( $query, $params ), ARRAY_A );

        // Register column headers and pagination
        $this->_column_headers = array(
            $this->get_columns(),
            array(),
            $this->get_sortable_columns(),
        );

        $this->set_pagination_args( array(
            'total_items' => $total,
            'per_page'    => $per_page,
            'total_pages' => ceil( $total / $per_page ),
        ) );
    }
}


// ─── 4. Page render callback ──────────────────────────────────────────────────

function myform_submissions_page_cb() {

    // ── Handle single delete ───────────────────────────────────────────────
    if (
        isset( $_GET['action'], $_GET['submission_id'] ) &&
        $_GET['action'] === 'delete'
    ) {
        $id = absint( $_GET['submission_id'] );
        check_admin_referer( 'myform_delete_submission_' . $id );
        myform_delete_submission( $id );

        wp_safe_redirect( remove_query_arg( array( 'action', 'submission_id', '_wpnonce' ) ) );
        exit;
    }

    // ── Handle bulk delete ─────────────────────────────────────────────────
    if (
        isset( $_POST['action'], $_POST['submission_ids'] ) &&
        $_POST['action'] === 'bulk_delete'
    ) {
        check_admin_referer( 'bulk-submissions' );
        $ids = array_map( 'absint', (array) $_POST['submission_ids'] );
        foreach ( $ids as $id ) {
            myform_delete_submission( $id );
        }
    }

    // ── Handle CSV export ──────────────────────────────────────────────────
    if ( isset( $_GET['action'] ) && $_GET['action'] === 'export_csv' ) {
        check_admin_referer( 'myform_export_csv' );
        myform_export_csv( isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0 );
        exit; // myform_export_csv() outputs headers and dies
    }

    // ── Handle single view ─────────────────────────────────────────────────
    $view_id   = isset( $_GET['action'], $_GET['submission_id'] ) && $_GET['action'] === 'view'
                 ? absint( $_GET['submission_id'] )
                 : 0;

    // ── Build the table ────────────────────────────────────────────────────
    $table = new Myform_Submissions_Table();
    $table->prepare_items();

    // Counts for the stats bar
    global $wpdb;
    $db_table   = $wpdb->prefix . 'myform_submissions';
    $total      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$db_table}" );
    $this_week  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$db_table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)" );
    $today      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$db_table} WHERE DATE(created_at) = CURDATE()" );

    // All forms for the filter dropdown
    $forms = get_posts( array(
        'post_type'      => 'myform',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );

    $current_form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
    $search_val      = isset( $_GET['s'] )        ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

    // Export CSV URL
    $export_url = wp_nonce_url(
        add_query_arg( array(
            'page'    => 'myform-submissions',
            'action'  => 'export_csv',
            'form_id' => $current_form_id,
        ), admin_url( 'edit.php?post_type=myform' ) ),
        'myform_export_csv'
    );

    // ── If viewing a single submission, show detail panel ─────────────────
    if ( $view_id ) {
        myform_render_submission_detail( $view_id );
        return;
    }

    ?>
    <div class="wrap">

        <h1 class="wp-heading-inline">Form submissions</h1>
        <hr class="wp-header-end">

        <?php // Stats bar ?>
        <div style="display:flex;gap:20px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:3px;padding:10px 16px;margin:12px 0;font-size:13px;">
            <span>Total: <strong><?php echo $total; ?></strong></span>
            <span>This week: <strong><?php echo $this_week; ?></strong></span>
            <span>Today: <strong><?php echo $today; ?></strong></span>
        </div>

        <?php // Filter + search bar ?>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:10px;">

            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <input type="hidden" name="post_type" value="myform">
                <input type="hidden" name="page"      value="myform-submissions">

                <select name="form_id" onchange="this.form.submit()"
                    style="padding:5px 8px;border:1px solid #c3c4c7;border-radius:3px;font-size:13px;">
                    <option value="0" <?php selected( $current_form_id, 0 ); ?>>All forms</option>
                    <?php foreach ( $forms as $f ) : ?>
                        <option value="<?php echo $f->ID; ?>" <?php selected( $current_form_id, $f->ID ); ?>>
                            <?php echo esc_html( $f->post_title ); ?> (ID <?php echo $f->ID; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="search" name="s" value="<?php echo esc_attr( $search_val ); ?>"
                    placeholder="Search submissions…"
                    style="padding:5px 8px;border:1px solid #c3c4c7;border-radius:3px;font-size:13px;width:220px;">

                <button type="submit" class="button">Search</button>
            </form>

            <a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">
                Export CSV
            </a>

        </div>

        <?php // The table ?>
        <form method="post">
            <?php
            $table->display();
            ?>
        </form>

    </div>
    <?php
}


// ─── 5. Single submission detail view ────────────────────────────────────────

function myform_render_submission_detail( $id ) {
    global $wpdb;

    $table = $wpdb->prefix . 'myform_submissions';
    $row   = $wpdb->get_row( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE id = %d",
        $id
    ), ARRAY_A );

    if ( ! $row ) {
        echo '<div class="wrap"><p>Submission not found.</p></div>';
        return;
    }

    $fields    = json_decode( $row['fields'], true ) ?: array();
    $back_url  = remove_query_arg( array( 'action', 'submission_id' ) );
    $form_name = get_the_title( $row['form_id'] ) ?: 'Form #' . $row['form_id'];
    $timestamp = strtotime( $row['created_at'] );
    $full_date = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );

    // Delete URL for the detail page
    $delete_url = wp_nonce_url(
        add_query_arg( array(
            'page'          => 'myform-submissions',
            'action'        => 'delete',
            'submission_id' => $id,
        ), admin_url( 'edit.php?post_type=myform' ) ),
        'myform_delete_submission_' . $id
    );

    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Submission #<?php echo absint( $id ); ?></h1>
        <a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action">← Back to all submissions</a>
        <hr class="wp-header-end">

        <div style="max-width:680px;margin-top:16px;">

            <?php // Meta info card ?>
            <div style="background:#f6f7f7;border:1px solid #c3c4c7;border-radius:4px;padding:14px 18px;margin-bottom:16px;display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:13px;">
                <div><span style="color:#50575e;">Form:</span> <strong><?php echo esc_html( $form_name ); ?></strong></div>
                <div><span style="color:#50575e;">Submission ID:</span> <strong>#<?php echo absint( $id ); ?></strong></div>
                <div><span style="color:#50575e;">Date:</span> <strong><?php echo esc_html( $full_date ); ?></strong></div>
                <div><span style="color:#50575e;">IP address:</span> <code><?php echo esc_html( $row['ip_address'] ); ?></code></div>
                <?php if ( $row['user_agent'] ) : ?>
                <div style="grid-column:span 2;"><span style="color:#50575e;">Browser:</span> <span style="font-size:11px;"><?php echo esc_html( mb_substr( $row['user_agent'], 0, 120 ) ); ?></span></div>
                <?php endif; ?>
            </div>

            <?php // Fields table ?>
            <div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;overflow:hidden;">
                <div style="background:#f6f7f7;border-bottom:1px solid #c3c4c7;padding:8px 14px;font-size:12px;font-weight:600;color:#50575e;text-transform:uppercase;letter-spacing:.5px;">
                    Submitted fields
                </div>
                <table style="width:100%;border-collapse:collapse;">
                    <?php foreach ( $fields as $key => $val ) : ?>
                    <tr style="border-bottom:1px solid #f0f0f1;">
                        <td style="padding:10px 14px;font-size:13px;font-weight:600;color:#1d2327;width:180px;background:#fafafa;white-space:nowrap;">
                            <?php echo esc_html( $key ); ?>
                        </td>
                        <td style="padding:10px 14px;font-size:13px;color:#1d2327;">
                            <?php echo nl2br( esc_html( $val ) ); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <?php // Delete button ?>
            <div style="margin-top:16px;">
                <a href="<?php echo esc_url( $delete_url ); ?>"
                   class="button"
                   style="color:#a00;border-color:#a00;"
                   onclick="return confirm('Delete this submission permanently?')">
                    Delete submission
                </a>
            </div>

        </div>
    </div>
    <?php
}


// ─── 6. Delete helper ─────────────────────────────────────────────────────────

function myform_delete_submission( $id ) {
    global $wpdb;
    $wpdb->delete(
        $wpdb->prefix . 'myform_submissions',
        array( 'id' => absint( $id ) ),
        array( '%d' )
    );
}


// ─── 7. CSV export ────────────────────────────────────────────────────────────
//
// Streams a CSV file directly to the browser.
// We output HTTP headers first, then the CSV row by row.
// PHP's output buffering is turned off so rows stream immediately —
// important for large exports that would otherwise time out.

function myform_export_csv( $form_id = 0 ) {
    global $wpdb;

    $table  = $wpdb->prefix . 'myform_submissions';
    $where  = $form_id ? $wpdb->prepare( 'WHERE form_id = %d', $form_id ) : '';
    $rows   = $wpdb->get_results(
        "SELECT * FROM {$table} {$where} ORDER BY id DESC",
        ARRAY_A
    );

    // Build the complete set of field keys across all submissions so the
    // CSV header row covers every possible field name.
    $all_keys = array();
    foreach ( $rows as $row ) {
        $fields = json_decode( $row['fields'], true ) ?: array();
        foreach ( array_keys( $fields ) as $k ) {
            if ( ! in_array( $k, $all_keys, true ) ) {
                $all_keys[] = $k;
            }
        }
    }

    // HTTP headers that tell the browser to download a CSV file
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="myform-submissions-' . date( 'Y-m-d' ) . '.csv"' );
    header( 'Pragma: no-cache' );
    header( 'Expires: 0' );

    // Open output stream and write UTF-8 BOM so Excel handles accents correctly
    $out = fopen( 'php://output', 'w' );
    fprintf( $out, chr(0xEF) . chr(0xBB) . chr(0xBF) );

    // Header row
    $header = array_merge(
        array( 'ID', 'Form', 'IP address', 'Date' ),
        $all_keys
    );
    fputcsv( $out, $header );

    // Data rows
    foreach ( $rows as $row ) {
        $fields    = json_decode( $row['fields'], true ) ?: array();
        $form_name = get_the_title( $row['form_id'] ) ?: 'Form #' . $row['form_id'];

        $line = array(
            $row['id'],
            $form_name,
            $row['ip_address'],
            $row['created_at'],
        );

        // Output each field value in the correct column, empty string if field
        // wasn't present in this particular submission
        foreach ( $all_keys as $k ) {
            $line[] = isset( $fields[ $k ] ) ? $fields[ $k ] : '';
        }

        fputcsv( $out, $line );
    }

    fclose( $out );
    exit;
}