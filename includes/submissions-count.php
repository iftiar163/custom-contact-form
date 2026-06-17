<?php
/**
 * Submissions count badge
 *
 * Shows an orange bubble with today's submission count next to the
 * Submissions menu item — like WooCommerce's pending orders badge.
 * Runs on admin_menu so it fires after the submenu is registered.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', 'myform_submissions_count_badge', 20 );

function myform_submissions_count_badge() {
    global $wpdb, $submenu;

    // Count today's submissions — cache for 5 minutes so it's not a
    // DB query on every admin page load.
    $count = get_transient( 'myform_today_count' );

    if ( $count === false ) {
        $count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}myform_submissions
             WHERE DATE(created_at) = CURDATE()"
        );
        set_transient( 'myform_today_count', $count, 5 * MINUTE_IN_SECONDS );
    }

    if ( $count < 1 ) return;

    // Find our submenu entry and append the badge HTML to its label
    $parent = 'edit.php?post_type=myform';

    if ( isset( $submenu[ $parent ] ) ) {
        foreach ( $submenu[ $parent ] as &$item ) {
            if ( isset( $item[2] ) && $item[2] === 'myform-submissions' ) {
                $item[0] .= ' <span class="awaiting-mod">' . $count . '</span>';
                break;
            }
        }
        unset( $item );
    }
}

// Clear the transient whenever a new submission comes in so the badge
// updates without waiting for the cache to expire.
add_action( 'myform_submission_saved', 'myform_clear_count_cache' );

function myform_clear_count_cache() {
    delete_transient( 'myform_today_count' );
}