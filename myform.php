<?php
/**
 * Plugin Name:  MyForm Builder
 * Plugin URI:   https://yoursite.com
 * Description:  Paste any HTML form, add CSS, get a shortcode. Submissions handled via AJAX.
 * Version:      1.0.0
 * Author:       Your Name
 * Text Domain:  myform
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── Constants ───────────────────────────────────────────────────────────────
define( 'MYFORM_VERSION', '1.0.0' );
define( 'MYFORM_DIR',     plugin_dir_path( __FILE__ ) );
define( 'MYFORM_URL',     plugin_dir_url( __FILE__ ) );

// ─── Includes ────────────────────────────────────────────────────────────────
require_once MYFORM_DIR . 'includes/cpt.php';
require_once MYFORM_DIR . 'includes/meta-boxes.php';       // ← NEW Phase 2
require_once MYFORM_DIR . 'includes/admin-enqueue.php';    // ← NEW Phase 2
require_once MYFORM_DIR . 'includes/shortcode.php';       // ← NEW Phase 3
require_once MYFORM_DIR . 'includes/front-enqueue.php';   // ← NEW Phase 3
require_once MYFORM_DIR . 'includes/install.php';       // ← NEW Phase 4
require_once MYFORM_DIR . 'includes/ajax-handler.php';  // ← NEW Phase 4
require_once MYFORM_DIR . 'includes/submissions.php';          // ← NEW Phase 5
require_once MYFORM_DIR . 'includes/submissions-count.php';    // ← NEW Phase 5

// ─── Activation / Deactivation ───────────────────────────────────────────────
register_activation_hook( __FILE__, 'myform_activate' );
function myform_activate() {
    myform_register_cpt();
    myform_install_db();
    flush_rewrite_rules();
}

register_deactivation_hook( __FILE__, 'myform_deactivate' );
function myform_deactivate() {
    flush_rewrite_rules();
}
