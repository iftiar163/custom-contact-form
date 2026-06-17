<?php
/**
 * Custom Post Type: myform
 *
 * Each form you create is stored as a post of this type.
 * - post_title    → the form's name (e.g. "Contact Form")
 * - post_content  → the raw HTML the user pastes in
 * - post_meta     → CSS, shortcode string, submission settings
 *
 * We hook into 'init' because WordPress needs its core to be loaded before
 * you can register post types. Never call register_post_type() at the top
 * level of a file — it won't work.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', 'myform_register_cpt' );

function myform_register_cpt() {

    // 'labels' controls every string WordPress displays for this post type
    // in wp-admin menus, buttons, and notices.
    $labels = array(
        'name'               => __( 'Forms',            'myform' ),
        'singular_name'      => __( 'Form',             'myform' ),
        'menu_name'          => __( 'MyForm',           'myform' ),
        'add_new'            => __( 'Add New Form',     'myform' ),
        'add_new_item'       => __( 'Add New Form',     'myform' ),
        'edit_item'          => __( 'Edit Form',        'myform' ),
        'new_item'           => __( 'New Form',         'myform' ),
        'view_item'          => __( 'View Form',        'myform' ),
        'search_items'       => __( 'Search Forms',     'myform' ),
        'not_found'          => __( 'No forms found.',  'myform' ),
        'not_found_in_trash' => __( 'No forms in trash.', 'myform' ),
    );

    $args = array(

        'labels'              => $labels,

        // 'public' => false means this CPT has NO front-end archive or
        // single-post page. A form isn't a blog post — you don't want
        // yoursite.com/myform/contact-form to be a real page.
        // The form only appears where you place the shortcode.
        'public'              => false,

        // But we DO want it visible and editable inside wp-admin.
        'show_ui'             => true,
        'show_in_menu'        => true,

        // Which wp-admin features appear on the edit screen.
        // We intentionally EXCLUDE 'editor' (the default WP block editor)
        // because we will build our own HTML/CSS textarea meta boxes in Phase 2.
        // Including 'title' gives us the form name field at the top.
        'supports'            => array( 'title' ),

        // The dashicons library is built into WordPress admin.
        // 'dashicons-feedback' looks like a speech bubble — fitting for forms.
        // Browse all icons at: https://developer.wordpress.org/resource/dashicons/
        'menu_icon'           => 'dashicons-feedback',

        // Capability type 'post' means this CPT reuses the same
        // edit_posts / delete_posts capabilities as regular posts.
        // Simple and safe for a single-site plugin.
        'capability_type'     => 'post',

        // Allow REST API access. Set to true if you ever want a
        // Gutenberg sidebar or a headless front end. Fine to leave true.
        'show_in_rest'        => false,

        // WordPress needs a rewrite slug even though public => false,
        // because activation flush_rewrite_rules() references it.
        'rewrite'             => false,
    );

    register_post_type( 'myform', $args );
}
