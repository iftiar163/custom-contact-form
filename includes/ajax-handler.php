<?php
/**
 * AJAX submission handler — Phase 4
 *
 * Two hooks register our handler for both logged-in and guest users:
 *   wp_ajax_myform_submit         → logged-in users
 *   wp_ajax_nopriv_myform_submit  → logged-out / guest users
 *
 * Contact forms are almost always filled by guests, so both are required.
 * The action name 'myform_submit' must match what JS sends as the 'action' field.
 *
 * Flow:
 *   1. Verify nonce
 *   2. Sanitize every submitted field
 *   3. Store the submission in a custom DB table
 *   4. Send JSON response back to JS
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── Register AJAX hooks ──────────────────────────────────────────────────────

add_action( 'wp_ajax_myform_submit',        'myform_handle_submission' );
add_action( 'wp_ajax_nopriv_myform_submit', 'myform_handle_submission' );


// ─── Main handler ─────────────────────────────────────────────────────────────

function myform_handle_submission() {

    $form_id = isset( $_POST['myform_form_id'] )
        ? absint( $_POST['myform_form_id'] )
        : 0;

    if ( ! $form_id ) {
        wp_send_json_error( array(
            'message' => 'Invalid form.',
        ) );
    }

    $nonce = isset( $_POST['myform_front_nonce'] )
        ? sanitize_text_field( wp_unslash( $_POST['myform_front_nonce'] ) )
        : '';

    if ( ! $nonce || ! wp_verify_nonce( $nonce, 'myform_submit_' . $form_id ) ) {
        wp_send_json_error( array(
            'message' => 'Security check failed. Please refresh and try again.',
        ) );
    }

    $form_post = get_post( $form_id );

    if ( ! $form_post || 'myform' !== $form_post->post_type ) {
        wp_send_json_error( array(
            'message' => 'Form not found.',
        ) );
    }

    $form_html = get_post_meta( $form_id, '_myform_html', true );

    if ( empty( $form_html ) ) {
        wp_send_json_error( array(
            'message' => 'Form not found.',
        ) );
    }

    $field_types     = myform_detect_field_types( $form_html );
    $required_fields = myform_detect_required_fields( $form_html );
    $fields          = myform_collect_submitted_fields( $field_types );

    if ( empty( $fields ) ) {
        wp_send_json_error( array(
            'message' => 'No data received.',
        ) );
    }

    $missing = array();

    foreach ( $required_fields as $field_name ) {
        if ( myform_is_empty_field_value( $fields, $field_name ) ) {
            $missing[] = $field_name;
        }
    }

    if ( ! empty( $missing ) ) {
        wp_send_json_error( array(
            'message' => 'Please fill in all required fields.',
            'fields'  => $missing,
        ) );
    }

    $submission_id = myform_store_submission( $form_id, $fields );

    if ( ! $submission_id ) {
        wp_send_json_error( array(
            'message' => 'Could not save your submission. Please try again.',
        ) );
    }

    wp_send_json_success( array(
        'message' => 'Thank you! Your message has been sent.',
        'id'      => $submission_id,
    ) );
}


// ─── DOM loader (matches shortcode.php fragment handling) ───────────────────

function myform_load_form_dom( $html ) {

    $html = trim( $html );
    if ( $html === '' ) {
        return null;
    }

    if ( ! preg_match( '/<form[\s>]/i', $html ) ) {
        $html = '<form class="myform-generated">' . $html . '</form>';
    }

    libxml_use_internal_errors( true );

    $dom = new DOMDocument();
    $dom->loadHTML(
        '<?xml encoding="UTF-8"><div id="myform-parse-root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );

    libxml_clear_errors();

    return $dom;
}


// ─── Field type detector ──────────────────────────────────────────────────────

function myform_detect_field_types( $html ) {

    $types = array();
    $dom   = myform_load_form_dom( $html );

    if ( ! $dom ) {
        return $types;
    }

    $xpath = new DOMXPath( $dom );

    $inputs = $xpath->query( '//input[@name]' );
    foreach ( $inputs as $input ) {
        $name = $input->getAttribute( 'name' );
        $type = strtolower( $input->getAttribute( 'type' ) ?: 'text' );
        if ( $name ) {
            $types[ $name ] = $type;
        }
    }

    $textareas = $xpath->query( '//textarea[@name]' );
    foreach ( $textareas as $textarea ) {
        $name = $textarea->getAttribute( 'name' );
        if ( $name ) {
            $types[ $name ] = 'textarea';
        }
    }

    $selects = $xpath->query( '//select[@name]' );
    foreach ( $selects as $select ) {
        $name = $select->getAttribute( 'name' );
        if ( $name ) {
            $types[ $name ] = 'select';
        }
    }

    return $types;
}


// ─── Required field detector ──────────────────────────────────────────────────

function myform_detect_required_fields( $html ) {

    $required = array();
    $dom      = myform_load_form_dom( $html );

    if ( ! $dom ) {
        return $required;
    }

    $xpath = new DOMXPath( $dom );
    $nodes = $xpath->query( '//input[@name and @required] | //textarea[@name and @required] | //select[@name and @required]' );

    foreach ( $nodes as $node ) {
        $name = $node->getAttribute( 'name' );
        $type = strtolower( $node->getAttribute( 'type' ) ?: 'text' );

        if ( ! $name ) {
            continue;
        }

        // Ignore submit/button controls that happen to carry required.
        if ( in_array( $type, array( 'submit', 'button', 'reset', 'image' ), true ) ) {
            continue;
        }

        $required[] = $name;
    }

    return array_values( array_unique( $required ) );
}


// ─── Collect + sanitize submitted fields ────────────────────────────────────

function myform_collect_submitted_fields( $field_types ) {

    $internal_fields = array(
        'myform_form_id',
        'myform_front_nonce',
    );

    $skip_types = array( 'submit', 'button', 'reset', 'image', 'file' );
    $fields     = array();

    foreach ( $field_types as $field_name => $type ) {
        if ( in_array( $field_name, $internal_fields, true ) ) {
            continue;
        }

        if ( in_array( $type, $skip_types, true ) ) {
            continue;
        }

        if ( 'password' === $type ) {
            continue;
        }

        $raw = myform_get_posted_field_value( $field_name );

        if ( null === $raw ) {
            continue;
        }

        if ( is_array( $raw ) ) {
            $clean_value = implode(
                ', ',
                array_map( 'sanitize_textarea_field', array_map( 'wp_unslash', $raw ) )
            );
        } else {
            $clean_value = sanitize_textarea_field( wp_unslash( $raw ) );
        }

        switch ( $type ) {
            case 'email':
                $clean_value = sanitize_email( $clean_value );
                break;
            case 'url':
                $clean_value = esc_url_raw( $clean_value );
                break;
            case 'number':
            case 'range':
                $clean_value = is_numeric( $clean_value )
                    ? (string) floatval( $clean_value )
                    : '';
                break;
            case 'checkbox':
                $clean_value = $clean_value ? '1' : '';
                break;
        }

        $fields[ $field_name ] = $clean_value;
    }

    return $fields;
}


function myform_get_posted_field_value( $field_name ) {

    if ( isset( $_POST[ $field_name ] ) ) {
        return wp_unslash( $_POST[ $field_name ] );
    }

    // PHP receives name="tags[]" as $_POST['tags'].
    if ( substr( $field_name, -2 ) === '[]' ) {
        $base_name = substr( $field_name, 0, -2 );
        if ( isset( $_POST[ $base_name ] ) ) {
            return wp_unslash( $_POST[ $base_name ] );
        }
    }

    return null;
}


function myform_is_empty_field_value( $fields, $field_name ) {

    if ( isset( $fields[ $field_name ] ) ) {
        return $fields[ $field_name ] === '';
    }

    // Required checkbox groups may use a [] suffix in HTML.
    if ( substr( $field_name, -2 ) === '[]' ) {
        $base_name = substr( $field_name, 0, -2 );
        if ( isset( $fields[ $base_name ] ) ) {
            return $fields[ $base_name ] === '';
        }
    }

    return true;
}


// ─── Submission storage ───────────────────────────────────────────────────────

function myform_store_submission( $form_id, $fields ) {

    global $wpdb;

    $table = $wpdb->prefix . 'myform_submissions';

    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
        myform_install_db();
    }

    $result = $wpdb->insert(
        $table,
        array(
            'form_id'    => $form_id,
            'fields'     => wp_json_encode( $fields ),
            'ip_address' => myform_get_ip(),
            'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] )
                ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
                : '',
            'created_at' => current_time( 'mysql' ),
        ),
        array( '%d', '%s', '%s', '%s', '%s' )
    );

    return $result ? $wpdb->insert_id : false;
}


// ─── IP helper ────────────────────────────────────────────────────────────────

function myform_get_ip() {

    $headers = array(
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'REMOTE_ADDR',
    );

    foreach ( $headers as $header ) {
        if ( empty( $_SERVER[ $header ] ) ) {
            continue;
        }

        $ip = explode( ',', wp_unslash( $_SERVER[ $header ] ) )[0];
        $ip = trim( $ip );

        if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return sanitize_text_field( $ip );
        }
    }

    return '0.0.0.0';
}
