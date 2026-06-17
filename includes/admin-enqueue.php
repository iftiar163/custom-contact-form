<?php
/**
 * Admin asset enqueuing
 *
 * We load our admin CSS only on the myform edit screen —
 * not on every wp-admin page. This is best practice.
 *
 * get_current_screen() tells us which admin page we're on.
 * For a CPT edit screen, screen->post_type === 'myform'.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_enqueue_scripts', 'myform_admin_enqueue' );

function myform_admin_enqueue( $hook ) {

    // $hook is something like 'post.php' or 'post-new.php' on edit screens.
    // We only want to load assets on the CPT edit screen.
    $screen = get_current_screen();

    if ( ! $screen || $screen->post_type !== 'myform' ) return;

    wp_enqueue_style(
        'myform-admin',                          // handle (unique name)
        MYFORM_URL . 'assets/admin.css',         // URL to the file
        array(),                                 // dependencies (none)
        MYFORM_VERSION                           // version for cache-busting
    );

    // admin.js is currently empty — it will hold tab switching / preview
    // logic in a future enhancement. We enqueue it now so the handle exists.
    wp_enqueue_script(
        'myform-admin',
        MYFORM_URL . 'assets/admin.js',
        array( 'jquery' ),                       // depends on jQuery (bundled in WP)
        MYFORM_VERSION,
        true                                     // load in footer (best practice)
    );
}
