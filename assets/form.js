/**
 * form.js — Front-end AJAX submission handler
 *
 * Loaded on every front-end page via front-enqueue.php (Phase 3).
 * myformData is injected by wp_localize_script() and contains:
 *   myformData.ajaxUrl  — the correct admin-ajax.php URL
 *   myformData.action   — 'myform_submit'
 *
 * We use the native fetch() API — no jQuery AJAX.
 * jQuery is available in WordPress but fetch() is cleaner and
 * supported in every browser that matters today.
 *
 * The listener is attached to the document (event delegation).
 * This means it works even if the form is injected into the DOM
 * after the script loads (e.g. inside a tab or modal).
 */

( function () {

    'use strict';

    // ── Attach listener via event delegation ─────────────────────────────
    // We listen on document for submit events, then check if the
    // submitting element is one of our forms (data-myform="1").
    // This is more reliable than querySelectorAll('.mf-wrap form')
    // which only catches forms present at DOMContentLoaded time.

    document.addEventListener( 'submit', function ( e ) {

        var form = e.target;

        // Only intercept forms we own
        if ( ! form.dataset.myform ) return;

        // Prevent the browser's default full-page form submission
        e.preventDefault();

        handleSubmit( form );
    } );


    // ── Main submit handler ───────────────────────────────────────────────

    function handleSubmit( form ) {

        var wrapper  = form.closest( '.mf-wrap' );
        var response = wrapper ? wrapper.querySelector( '.mf-response' ) : null;
        var submit   = form.querySelector( '[type="submit"]' );

        // Clear any previous response message
        if ( response ) {
            response.innerHTML   = '';
            response.className   = 'mf-response';
        }

        // ── Client-side validation ────────────────────────────────────────
        // HTML5 checkValidity() runs the browser's built-in validation
        // (required, type=email, minlength etc.) before we send anything.
        // This gives instant feedback without a network round trip.

        if ( ! form.checkValidity() ) {
            form.reportValidity(); // shows browser's native validation UI
            return;
        }

        // ── Disable submit button while request is in flight ──────────────
        // Prevents double-submission if the user clicks quickly.

        var originalText = '';
        if ( submit ) {
            originalText       = submit.value || submit.textContent;
            submit.disabled    = true;
            if ( submit.tagName === 'INPUT' ) {
                submit.value   = 'Sending…';
            } else {
                submit.textContent = 'Sending…';
            }
        }

        // ── Build FormData ────────────────────────────────────────────────
        // FormData automatically picks up every named field in the form,
        // including file inputs, checkboxes, and radio buttons.

        var data = new FormData( form );

        // Add the WordPress AJAX action — required by admin-ajax.php router
        data.append( 'action', myformData.action );

        // ── Send via fetch() ──────────────────────────────────────────────

        fetch( myformData.ajaxUrl, {
            method      : 'POST',
            body        : data,
            credentials : 'same-origin', // sends cookies (needed for nonce validation)
        } )
        .then( function ( res ) {
            // WordPress always returns JSON for wp_send_json_* — parse it even on 4xx/5xx.
            return res.json().then( function ( json ) {
                return { ok: res.ok, json: json };
            } );
        } )
        .then( function ( result ) {
            var json = result.json;

            // WordPress wraps all wp_send_json_success/error responses in:
            //   { success: true/false, data: { message: '...' } }

            if ( json.success ) {
                showMessage( response, json.data.message, 'success' );
                form.reset(); // clear all fields on success
            } else {
                var msg = json.data && json.data.message
                    ? json.data.message
                    : 'Something went wrong. Please try again.';

                showMessage( response, msg, 'error' );

                if ( json.data && json.data.fields ) {
                    highlightFields( form, json.data.fields );
                }
            }
        } )
        .catch( function ( err ) {
            showMessage(
                response,
                'Connection error. Please check your internet and try again.',
                'error'
            );
            console.error( 'myform error:', err );
        } )
        .finally( function () {
            // Always re-enable the submit button, success or failure
            if ( submit ) {
                submit.disabled = false;
                if ( submit.tagName === 'INPUT' ) {
                    submit.value = originalText;
                } else {
                    submit.textContent = originalText;
                }
            }
        } );
    }


    // ── UI helpers ────────────────────────────────────────────────────────

    /**
     * Display a success or error message in the .mf-response div.
     * Uses inline styles so no extra stylesheet is required —
     * the host theme can override with .mf-response.success / .error rules.
     */
    function showMessage( container, text, type ) {

        if ( ! container ) return;

        var isSuccess = type === 'success';

        container.innerHTML = '<p style="margin:0; padding:10px 14px; border-radius:4px; font-size:14px; background:' +
            ( isSuccess ? '#edfaef' : '#fce8e6' ) +
            '; color:' +
            ( isSuccess ? '#00650f' : '#9b1c1c' ) +
            '; border:1px solid ' +
            ( isSuccess ? '#a7f3b0' : '#f5c2be' ) +
            ';">' + escapeHtml( text ) + '</p>';

        container.className = 'mf-response ' + type;

        // Scroll the message into view if it's off-screen
        container.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
    }

    /**
     * Add a red outline to fields that failed server-side validation.
     * Uses a data attribute to track which fields we styled so we can
     * clean them up on the next submit attempt.
     */
    function highlightFields( form, fieldNames ) {
        fieldNames.forEach( function ( name ) {
            var field = form.querySelector( '[name="' + name + '"]' );

            if ( ! field && name.slice( -2 ) === '[]' ) {
                field = form.querySelector( '[name="' + name.slice( 0, -2 ) + '"]' );
            }

            if ( field ) {
                field.style.outline      = '2px solid #e53e3e';
                field.style.outlineOffset = '1px';
                // Remove highlight when the user starts typing in the field
                field.addEventListener( 'input', function clearHighlight() {
                    field.style.outline      = '';
                    field.style.outlineOffset = '';
                    field.removeEventListener( 'input', clearHighlight );
                } );
            }
        } );
    }

    /**
     * Escape HTML special characters before inserting server-returned
     * text into the DOM. Never use innerHTML with unescaped server data.
     */
    function escapeHtml( str ) {
        var div = document.createElement( 'div' );
        div.appendChild( document.createTextNode( str ) );
        return div.innerHTML;
    }

} )();