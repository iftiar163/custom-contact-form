<?php
/**
 * Front-end asset enqueuing
 *
 * Loads form.js on the front end only — not in wp-admin.
 * form.js (Phase 5) handles AJAX submission.
 *
 * We use wp_enqueue_scripts (front end) not admin_enqueue_scripts (admin).
 * The is_admin() check is a safety net — the hook itself is front-end only,
 * but being explicit never hurts.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Enqueue front-end JS when a shortcode is rendered.
 * Called from the shortcode handler so assets load only on pages that need them.
 */
function myform_enqueue_front_assets() {

    static $enqueued = false;
    if ( $enqueued || is_admin() ) {
        return;
    }

    $enqueued = true;

    wp_enqueue_script(
        'myform-form',
        MYFORM_URL . 'assets/form.js',
        array( 'jquery' ),
        MYFORM_VERSION,
        true
    );

    wp_localize_script(
        'myform-form',
        'myformData',
        array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'action'  => 'myform_submit',
        )
    );
}