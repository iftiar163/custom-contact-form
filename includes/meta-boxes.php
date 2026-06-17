<?php
/**
 * Meta Boxes — Phase 2
 *
 * Adds three meta boxes to the myform edit screen:
 *   1. HTML canvas  — textarea to paste raw form HTML
 *   2. CSS editor   — textarea for per-form styles
 *   3. Shortcode    — read-only display + copy button
 *
 * Data flow on save:
 *   POST → myform_save_meta() → sanitize → update_post_meta()
 *
 * Data flow on render:
 *   get_post_meta() → esc_textarea() → displayed in textarea
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── 1. Register the meta boxes ──────────────────────────────────────────────

add_action( 'add_meta_boxes', 'myform_add_meta_boxes' );

function myform_add_meta_boxes() {

    // HTML canvas — main column, high priority so it sits right under the title
    add_meta_box(
        'myform_html',              // unique ID
        'HTML canvas',              // box title shown in wp-admin
        'myform_html_box_cb',       // callback that renders the box HTML
        'myform',                   // which post type to show it on
        'normal',                   // column: 'normal' (main) or 'side'
        'high'                      // position priority within the column
    );

    // CSS editor — main column, below HTML canvas
    add_meta_box(
        'myform_css',
        'CSS editor',
        'myform_css_box_cb',
        'myform',
        'normal',
        'default'
    );

    // Shortcode display — sidebar
    add_meta_box(
        'myform_shortcode',
        'Shortcode',
        'myform_shortcode_box_cb',
        'myform',
        'side',
        'high'
    );
}

// ─── 2. Render callbacks ─────────────────────────────────────────────────────

/**
 * HTML canvas box
 * We use wp_nonce_field() ONCE here (not in every box) to protect the save action.
 * A nonce is a one-time token that proves the save request came from our own form,
 * not from a malicious third-party site (CSRF protection).
 */
function myform_html_box_cb( $post ) {
    // Generate a nonce field. We check this in myform_save_meta().
    wp_nonce_field( 'myform_save_meta', 'myform_nonce' );

    // Retrieve existing saved HTML, or empty string for new forms
    $html = get_post_meta( $post->ID, '_myform_html', true );
    ?>
    <p class="description">
        Paste your form HTML below. If you omit a <code>&lt;form&gt;</code> tag, one is added automatically.
        Use <code>class="input--box"</code> on field wrappers — do <strong>not</strong> add
        <code>mf-wrap-<?php echo (int) $post->ID; ?></code> yourself; the shortcode adds that wrapper.
        Include <code>&lt;input&gt;</code> fields for each label. Do not add <code>method</code> or
        <code>action</code> — submission is handled via AJAX automatically.
    </p>
    <textarea
        id="myform_html"
        name="myform_html"
        rows="20"
        style="width:100%; font-family:monospace; font-size:13px; background:#1e1e1e; color:#d4d4d4; padding:12px; box-sizing:border-box; border-radius:4px; border:1px solid #2d2d2d; line-height:1.6;"
    ><?php echo esc_textarea( $html ); ?></textarea>
    <?php
}

/**
 * CSS editor box
 * Styles entered here get scoped to a unique wrapper div in Phase 4,
 * so they can't bleed out into the rest of the page.
 */
function myform_css_box_cb( $post ) {
    $css = get_post_meta( $post->ID, '_myform_css', true );
    ?>
    <p class="description">
        Write CSS for this form. It will be automatically scoped so it only
        affects <em>this</em> form and not the rest of your site.
        You can use SCSS-style nesting — it's compiled safely.
    </p>
    <textarea
        id="myform_css"
        name="myform_css"
        rows="14"
        style="width:100%; font-family:monospace; font-size:13px; background:#1e1e1e; color:#d4d4d4; padding:12px; box-sizing:border-box; border-radius:4px; border:1px solid #2d2d2d; line-height:1.6;"
    ><?php echo esc_textarea( $css ); ?></textarea>
    <?php
}

/**
 * Shortcode box
 * For new (unsaved) posts, the post ID already exists — WordPress creates
 * the post row in the DB as an auto-draft as soon as you click "Add New".
 * So $post->ID is always valid here.
 */
function myform_shortcode_box_cb( $post ) {
    $shortcode = '[myform id="' . $post->ID . '"]';
    ?>
    <p class="description">Copy this shortcode and paste it into any page or post.</p>

    <div style="display:flex; align-items:center; gap:6px; margin-top:8px;">
        <input
            type="text"
            id="myform_shortcode_display"
            value="<?php echo esc_attr( $shortcode ); ?>"
            readonly
            style="flex:1; font-family:monospace; font-size:13px; font-weight:600; color:#2271b1; background:#f0f6fc; border:1px solid #72aee6; padding:6px 8px; border-radius:3px;"
        />
        <button
            type="button"
            id="myform_copy_btn"
            class="button"
            onclick="myformCopyShortcode()"
        >Copy</button>
    </div>

    <p id="myform_copy_msg" style="display:none; color:#00a32a; font-size:12px; margin-top:6px;">
        &#10003; Copied to clipboard!
    </p>

    <script>
    function myformCopyShortcode() {
        var input = document.getElementById('myform_shortcode_display');
        var msg   = document.getElementById('myform_copy_msg');
        // Modern clipboard API — supported in all current browsers
        navigator.clipboard.writeText(input.value).then(function() {
            msg.style.display = 'block';
            setTimeout(function() { msg.style.display = 'none'; }, 2000);
        });
    }
    </script>
    <?php
}

// ─── 3. Save meta ────────────────────────────────────────────────────────────

/**
 * Allowed HTML tags for pasted form markup.
 *
 * wp_kses_post() strips <form> and <input> (removed from post context in WP 5.0.1),
 * which leaves saved forms with no fields. We extend post tags with form elements.
 */
function myform_get_allowed_html() {

    $allowed = wp_kses_allowed_html( 'post' );

    $allowed['form'] = array(
        'action'       => true,
        'method'       => true,
        'class'        => true,
        'id'           => true,
        'enctype'      => true,
        'name'         => true,
        'novalidate'   => true,
        'target'       => true,
        'data-form-id' => true,
        'data-myform'  => true,
    );

    $allowed['input'] = array(
        'type'         => true,
        'name'         => true,
        'id'           => true,
        'class'        => true,
        'value'        => true,
        'placeholder'  => true,
        'required'     => true,
        'disabled'     => true,
        'readonly'     => true,
        'min'          => true,
        'max'          => true,
        'step'         => true,
        'maxlength'    => true,
        'minlength'    => true,
        'pattern'      => true,
        'checked'      => true,
        'multiple'     => true,
        'accept'       => true,
        'autocomplete' => true,
        'size'         => true,
        'list'         => true,
    );

    $allowed['select'] = array(
        'name'     => true,
        'id'       => true,
        'class'    => true,
        'required' => true,
        'disabled' => true,
        'multiple' => true,
        'size'     => true,
    );

    $allowed['option'] = array(
        'value'    => true,
        'selected' => true,
        'disabled' => true,
        'label'    => true,
    );

    $allowed['optgroup'] = array(
        'label'    => true,
        'disabled' => true,
    );

    $allowed['datalist'] = array(
        'id' => true,
    );

    $allowed['textarea'] = array_merge(
        isset( $allowed['textarea'] ) ? $allowed['textarea'] : array(),
        array(
            'id'       => true,
            'class'    => true,
            'required' => true,
            'placeholder' => true,
        )
    );

    return $allowed;
}

add_action( 'save_post_myform', 'myform_save_meta', 10, 2 );

/**
 * Runs every time a myform post is saved (manual save, autosave, quick-edit).
 * We guard against autosaves and permission issues before touching the DB.
 *
 * @param int     $post_id  The ID of the post being saved
 * @param WP_Post $post     The full post object
 */
function myform_save_meta( $post_id, $post ) {

    // Guard 1: autosaves — WordPress calls save_post during autosave too.
    // We don't want to save partial data while the user is still typing.
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;

    // Guard 2: nonce verification — confirms the request came from our form.
    // If the nonce field is absent or invalid, bail out immediately.
    if (
        ! isset( $_POST['myform_nonce'] ) ||
        ! wp_verify_nonce( $_POST['myform_nonce'], 'myform_save_meta' )
    ) return;

    // Guard 3: permissions — only users who can edit this post should save meta.
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;

    // ── Save HTML ──────────────────────────────────────────────────────────
    // wp_kses_post() strips <form> and <input>, so use form-specific allow list.
    if ( isset( $_POST['myform_html'] ) ) {
        update_post_meta(
            $post_id,
            '_myform_html',
            wp_kses( wp_unslash( $_POST['myform_html'] ), myform_get_allowed_html() )
        );
    }

    // ── Save CSS ───────────────────────────────────────────────────────────
    // CSS isn't HTML so wp_kses_post() would mangle it.
    // We use sanitize_textarea_field() which strips tags and normalises
    // whitespace, then store it as-is. CSS cannot execute code on its own.
    if ( isset( $_POST['myform_css'] ) ) {
        update_post_meta(
            $post_id,
            '_myform_css',
            sanitize_textarea_field( wp_unslash( $_POST['myform_css'] ) )
        );
    }

    // ── Save shortcode string (for reference) ─────────────────────────────
    // We store the shortcode in meta so other parts of the plugin (e.g. a
    // submissions list) can display it without reconstructing it.
    update_post_meta( $post_id, '_myform_shortcode', '[myform id="' . $post_id . '"]' );
}
