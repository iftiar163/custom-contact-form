<?php
/**
 * Database installation — creates the submissions table on activation.
 *
 * We use a custom table (not wp_postmeta) because:
 *   - Submissions can be high volume — a busy form could have thousands of rows.
 *   - wp_postmeta wasn't designed for arbitrary tabular data queries.
 *   - We want to query by form_id, date range, and search fields efficiently.
 *   - A dedicated table lets us add indexes correctly.
 *
 * dbDelta() is WordPress's safe schema upgrade function. It compares the
 * CREATE TABLE statement to what exists and only makes necessary changes.
 * This means running it on an already-installed table is safe — it won't
 * wipe data. We call it on every activation, not just first install.
 *
 * IMPORTANT: dbDelta() is picky about SQL formatting:
 *   - Two spaces before the column type
 *   - PRIMARY KEY must be on its own line with two spaces indent
 *   - No trailing commas
 *   - Use KEY not INDEX
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function myform_install_db() {

    global $wpdb;

    $table      = $wpdb->prefix . 'myform_submissions';
    $charset_collate = $wpdb->get_charset_collate();

    // dbDelta() is in wp-admin/includes/upgrade.php — not loaded by default
    // on the front end, so we load it explicitly here.
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  fields longtext NOT NULL,
  ip_address varchar(45) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY form_id (form_id),
  KEY created_at (created_at)
) {$charset_collate};";

    dbDelta( $sql );

    // Store the DB version in options so future updates can run migrations
    update_option( 'myform_db_version', '1.0' );
}