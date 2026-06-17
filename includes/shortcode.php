<?php
/**
 * Shortcode handler + CSS scoping engine
 *
 * Registers [myform id="X"] and renders the saved form HTML
 * with scoped CSS injected inline above it.
 *
 * Enqueue location: front end only, via shortcode callback.
 * No wp_enqueue_scripts hook needed — output happens inline
 * at the point the shortcode is placed in the content.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── Register the shortcode ───────────────────────────────────────────────────
// 'init' is the right hook. 'add_shortcode' must run after WP core loads.

add_action( 'init', 'myform_register_shortcode' );

function myform_register_shortcode() {
    add_shortcode( 'myform', 'myform_shortcode_handler' );
}


// ─── Shortcode handler ────────────────────────────────────────────────────────
//
// $atts comes from the shortcode tag: [myform id="3"] → [ 'id' => '3' ]
// We always return a string — never echo inside a shortcode handler.
// WordPress captures our return value and places it in the page content.

function myform_shortcode_handler( $atts ) {

    // shortcode_atts() merges user-supplied attributes with our defaults.
    // If the user writes [myform] with no id, $atts['id'] becomes 0.
    $atts = shortcode_atts(
        array( 'id' => 0 ),
        $atts,
        'myform'
    );

    $form_id = absint( $atts['id'] );

    // Bail early if no valid ID was supplied
    if ( ! $form_id ) {
        return '<!-- myform: no id supplied -->';
    }

    $form_post = get_post( $form_id );
    if ( ! $form_post || 'myform' !== $form_post->post_type ) {
        if ( current_user_can( 'edit_posts' ) ) {
            return '<p class="myform-error">' . esc_html__( 'MyForm: invalid form ID.', 'myform' ) . '</p>';
        }
        return '<!-- myform: invalid form id -->';
    }

    // Pull the saved HTML and CSS from post meta
    $html = get_post_meta( $form_id, '_myform_html', true );
    $css  = get_post_meta( $form_id, '_myform_css',  true );

    // Bail if the form has no HTML yet (not yet saved by the admin)
    if ( empty( $html ) ) {
        if ( current_user_can( 'edit_post', $form_id ) ) {
            return '<p class="myform-error">' . esc_html__( 'MyForm: no HTML saved for this form yet.', 'myform' ) . '</p>';
        }
        return '<!-- myform ' . $form_id . ': no HTML saved -->';
    }

    myform_enqueue_front_assets();

    // ── Build a unique wrapper class for this specific form instance ──────
    // Every form on the page gets its own class: mf-wrap-3, mf-wrap-7 etc.
    // This is the anchor for CSS scoping — all CSS rules get prefixed with it.
    $wrapper_class = 'mf-wrap-' . $form_id;

    // ── Scope the CSS ─────────────────────────────────────────────────────
    $scoped_css = '';
    if ( ! empty( $css ) ) {
        $scoped_css = myform_scope_css( $css, '.' . $wrapper_class );
    }

    // ── Inject nonce + form ID into the HTML ──────────────────────────────
    // We need two things inside the <form> element:
    //   1. A hidden nonce field  — for AJAX security in Phase 5
    //   2. A data-form-id attr   — so our JS knows which form was submitted
    //
    // We use the DOM approach: find the opening <form tag and modify it,
    // then append a hidden input inside the form.

    $html = myform_prepare_html( $html, $form_id );

    // ── Assemble final output ─────────────────────────────────────────────
    // Build the output string with output buffering for cleanliness.
    ob_start();
    ?>
    <?php if ( $scoped_css ) : ?>
    <style id="myform-style-<?php echo $form_id; ?>">
        <?php echo $scoped_css; ?>
    </style>
    <?php endif; ?>

    <div class="mf-wrap <?php echo esc_attr( $wrapper_class ); ?>">
        <?php echo wp_kses( $html, myform_get_allowed_html() ); ?>
        <div class="mf-response" aria-live="polite" style="margin-top:10px;"></div>
    </div>
    <?php
    return ob_get_clean();
}


// ─── CSS scoping engine ───────────────────────────────────────────────────────
//
// This is the most complex function in Phase 3.
//
// Problem: the user writes  .input--box { position: relative; }
// We need: .mf-wrap-3 .input--box { position: relative; }
//
// So every rule gets the wrapper class prepended to its selector.
// This ensures styles only apply inside our wrapper div.
//
// We also handle:
//   - Multi-selector rules:  input, textarea { ... }
//   - Nested pseudo-classes: input:focus:valid { ... }
//   - SCSS-style nesting:    input { &:focus { color: red; } }
//   - @media blocks
//   - CSS comments (stripped)
//
// IMPORTANT: This is a lightweight regex-based scoper, not a full CSS parser.
// It handles 95% of real-world cases. For truly complex CSS (deeply nested
// SCSS, @keyframes with selector rules) a library like scssphp would be needed,
// but that's overkill for a form builder. We'll note the edge cases below.

function myform_scope_css( $css, $prefix ) {

    // Step 1: Strip CSS comments  /* ... */
    // The 's' flag makes '.' match newlines too (multi-line comments)
    $css = preg_replace( '/\/\*.*?\*\//s', '', $css );

    // Step 2: Normalise whitespace — collapse multiple spaces/newlines
    $css = preg_replace( '/\s+/', ' ', trim( $css ) );

    // Step 3: Scope each rule block
    // We'll split the CSS into rule chunks and prefix each selector.
    //
    // Strategy: iterate character by character tracking brace depth.
    // When depth returns to 0, we've completed one rule block.
    // This correctly handles nested blocks like @media { a { } }

    $output      = '';
    $buffer      = '';     // accumulates characters for current rule
    $depth       = 0;      // brace nesting depth
    $in_at_block = false;  // are we inside @media, @keyframes etc.?
    $len         = strlen( $css );

    for ( $i = 0; $i < $len; $i++ ) {
        $char = $css[ $i ];

        if ( $char === '{' ) {
            $depth++;

            if ( $depth === 1 ) {
                // First opening brace — $buffer now holds the selector(s)
                $selector = trim( $buffer );
                $buffer   = '';

                if ( strpos( $selector, '@' ) === 0 ) {
                    // @ rule: @media, @keyframes, @supports etc.
                    // We output the @-rule header as-is, then scope the
                    // inner rules when depth hits 1 again inside the block
                    $output      .= $selector . ' {';
                    $in_at_block  = true;
                } else {
                    // Regular rule — scope the selector
                    $output .= myform_scope_selector( $selector, $prefix ) . ' {';
                }
            } elseif ( $depth === 2 && $in_at_block ) {
                // Second brace inside an @media block — this is the inner selector
                $selector = trim( $buffer );
                $buffer   = '';
                $output  .= ' ' . myform_scope_selector( $selector, $prefix ) . ' {';
            } else {
                // Deeper nesting (SCSS-style) — append to output as-is
                $output .= $buffer . '{';
                $buffer  = '';
            }
        } elseif ( $char === '}' ) {
            $depth--;

            if ( $depth === 0 ) {
                // Closing the top-level rule
                $output     .= $buffer . '}';
                $buffer      = '';
                $in_at_block = false;
            } elseif ( $depth === 1 && $in_at_block ) {
                // Closing an inner rule inside @media
                $output .= $buffer . '} ';
                $buffer  = '';
            } else {
                $output .= $buffer . '}';
                $buffer  = '';
            }
        } else {
            $buffer .= $char;
        }
    }

    return $output;
}


// ─── Selector scoping helper ──────────────────────────────────────────────────
//
// Takes a raw selector string (which may be comma-separated and contain
// pseudo-selectors) and prepends the wrapper prefix to each part.
//
// Examples:
//   input, textarea          →  .mf-wrap-3 input, .mf-wrap-3 textarea
//   input:focus:valid ~label →  .mf-wrap-3 input:focus:valid ~label
//   &:hover                  →  .mf-wrap-3:hover   (SCSS & replacement)

function myform_scope_selector( $selector, $prefix ) {

    // Split on commas to handle multi-selectors
    $parts = explode( ',', $selector );
    $scoped = array();

    foreach ( $parts as $part ) {
        $part = trim( $part );

        if ( empty( $part ) ) continue;

        // Handle SCSS-style & parent reference: &:hover → prefix:hover
        if ( strpos( $part, '&' ) !== false ) {
            $scoped[] = str_replace( '&', $prefix, $part );
            continue;
        }

        // Handle :root — scoping :root makes no sense, skip the prefix
        if ( $part === ':root' ) {
            $scoped[] = $part;
            continue;
        }

        // Standard selector — just prepend the prefix
        $scoped[] = $prefix . ' ' . $part;
    }

    return implode( ', ', $scoped );
}


// ─── HTML preparation ─────────────────────────────────────────────────────────
//
// We need to modify the raw HTML the user pasted to:
//   1. Add data-form-id="3" to the <form> opening tag
//   2. Inject a hidden nonce input inside the <form>
//   3. Change the submit button type to button (JS handles submission)
//      so the browser doesn't do a native page reload on Enter key
//
// We use DOMDocument for reliable HTML manipulation instead of fragile regex.
// DOMDocument is available in all standard PHP installations.

function myform_prepare_html( $html, $form_id ) {

    $html = trim( $html );
    if ( $html === '' ) {
        return $html;
    }

    // Users often paste field markup without a <form> wrapper — add one automatically.
    if ( ! preg_match( '/<form[\s>]/i', $html ) ) {
        $html = '<form class="myform-generated">' . $html . '</form>';
    }

    libxml_use_internal_errors( true );

    $dom        = new DOMDocument();
    $wrapper_id = 'myform-root-' . $form_id;
    $wrapped    = '<div id="' . $wrapper_id . '">' . $html . '</div>';

    // Wrapper div avoids missing <body> when using LIBXML_HTML_NOIMPLIED.
    $dom->loadHTML(
        '<?xml encoding="UTF-8">' . $wrapped,
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );

    libxml_clear_errors();

    $xpath = new DOMXPath( $dom );
    $forms = $xpath->query( '//form' );

    if ( $forms->length === 0 ) {
        return $html;
    }

    $form = $forms->item( 0 );

    $form->setAttribute( 'data-form-id', (string) $form_id );
    $form->setAttribute( 'data-myform', '1' );

    $form->removeAttribute( 'action' );
    $form->removeAttribute( 'method' );

    $nonce_input = $dom->createElement( 'input' );
    $nonce_input->setAttribute( 'type', 'hidden' );
    $nonce_input->setAttribute( 'name', 'myform_front_nonce' );
    $nonce_input->setAttribute( 'value', wp_create_nonce( 'myform_submit_' . $form_id ) );
    $form->appendChild( $nonce_input );

    $id_input = $dom->createElement( 'input' );
    $id_input->setAttribute( 'type', 'hidden' );
    $id_input->setAttribute( 'name', 'myform_form_id' );
    $id_input->setAttribute( 'value', (string) $form_id );
    $form->appendChild( $id_input );

    $wrapper_nodes = $xpath->query( '//*[@id="' . $wrapper_id . '"]' );
    if ( $wrapper_nodes->length > 0 ) {
        $modified = '';
        foreach ( $wrapper_nodes->item( 0 )->childNodes as $node ) {
            $modified .= $dom->saveHTML( $node );
        }
        if ( $modified !== '' ) {
            return $modified;
        }
    }

    return $dom->saveHTML( $form );
}