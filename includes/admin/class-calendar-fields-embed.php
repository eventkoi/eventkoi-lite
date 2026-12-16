<?php
/**
 * Embeddable native editor for fields other plugins add to calendars.
 *
 * Renders the real WordPress term edit screen for a calendar, stripped down to
 * the fields other plugins add there (ACF, Pods, Yoast, Rank Math, etc.), so it
 * can be shown inside an iframe in the EventKoi calendar editor. The calendar's
 * own name, slug, parent and description belong to the EventKoi editor, so they
 * are hidden here and never saved from here. Activated only when the request
 * carries the ek_embed flag on a calendar edit screen.
 *
 * @package EventKoi\Admin
 */

namespace EventKoi\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calendar_Fields_Embed.
 */
class Calendar_Fields_Embed {

	/**
	 * Query flag that switches a calendar edit screen into embed mode.
	 */
	const FLAG = 'ek_embed';

	/**
	 * Calendar taxonomy.
	 */
	const TAXONOMY = 'event_cal';

	/**
	 * Fields the EventKoi calendar editor owns.
	 */
	const CORE_FIELDS = array( 'name', 'slug', 'parent', 'description' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'load-term.php', array( $this, 'maybe_init_embed' ) );
		add_action( 'load-edit-tags.php', array( $this, 'keep_core_fields_on_save' ) );
		add_filter( 'redirect_term_location', array( $this, 'mark_save_result' ), 100, 2 );
	}

	/**
	 * Tell the embed whether its save went through.
	 *
	 * Core reports the result with message and error args, but the admin strips
	 * those from the address bar as the page loads, before the embed can read
	 * them. A marker of our own survives.
	 *
	 * @param string       $location Redirect URL chosen by core after saving.
	 * @param \WP_Taxonomy $tax      Taxonomy being saved.
	 * @return string
	 */
	public function mark_save_result( $location, $tax ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core already verified the update-tag nonce; this only reads a routing marker.
		if ( empty( $_POST['_ek_embed'] ) || ! is_object( $tax ) || self::TAXONOMY !== $tax->name ) {
			return $location;
		}

		$query = array();
		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );

		$saved = isset( $query['message'] ) && '3' === (string) $query['message'] && empty( $query['error'] );

		return add_query_arg( 'ek_saved', $saved ? '1' : '0', remove_query_arg( 'ek_saved', $location ) );
	}

	/**
	 * Stop an embedded save from writing the calendar's own fields.
	 *
	 * The embed is the real term form, so it would post the name, slug, parent
	 * and description as they were when the iframe loaded. Those are edited in
	 * the EventKoi editor and are stale the moment anything changes there, so
	 * they are dropped and core keeps the stored values.
	 *
	 * @return void
	 */
	public function keep_core_fields_on_save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Core verifies the update-tag nonce right after this; this only removes fields, it saves nothing.
		if ( empty( $_POST['_ek_embed'] ) || empty( $_POST['action'] ) || 'editedtag' !== $_POST['action'] ) {
			return;
		}

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		if ( self::TAXONOMY !== $taxonomy ) {
			return;
		}

		foreach ( self::CORE_FIELDS as $field ) {
			unset( $_POST[ $field ], $_REQUEST[ $field ] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Whether the current request is an embed-mode calendar edit screen.
	 *
	 * @return bool
	 */
	private function is_embed_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view-routing flags, no state change.
		if ( empty( $_GET[ self::FLAG ] ) ) {
			return false;
		}

		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		$term_id  = isset( $_GET['tag_ID'] ) ? absint( $_GET['tag_ID'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( self::TAXONOMY !== $taxonomy || ! $term_id ) {
			return false;
		}

		return current_user_can( 'edit_term', $term_id );
	}

	/**
	 * Wire the embed-mode hooks when the request qualifies.
	 *
	 * @return void
	 */
	public function maybe_init_embed() {
		if ( ! $this->is_embed_request() ) {
			return;
		}

		add_filter( 'admin_body_class', array( $this, 'add_body_class' ) );
		add_action( 'admin_head', array( $this, 'print_embed_css' ), 999 );
		add_action( 'admin_footer', array( $this, 'print_embed_js' ), 999 );

		add_action( self::TAXONOMY . '_term_edit_form_top', array( $this, 'print_embed_marker_field' ) );

		// Brackets around what other plugins print below the core fields, so
		// the embed can tell whether there is anything to show.
		add_action( self::TAXONOMY . '_edit_form', array( $this, 'print_fields_start' ), PHP_INT_MIN );
		add_action( self::TAXONOMY . '_edit_form', array( $this, 'print_fields_end' ), PHP_INT_MAX );
	}

	/**
	 * Output a hidden marker so the save can be recognised as an embed save.
	 *
	 * @return void
	 */
	public function print_embed_marker_field() {
		echo '<input type="hidden" name="_ek_embed" value="1" />';
	}

	/**
	 * Open the bracket around other plugins' fields.
	 *
	 * @return void
	 */
	public function print_fields_start() {
		echo '<span id="eventkoi-term-fields-start" hidden></span>';
	}

	/**
	 * Close the bracket around other plugins' fields.
	 *
	 * @return void
	 */
	public function print_fields_end() {
		echo '<span id="eventkoi-term-fields-end" hidden></span>';
	}

	/**
	 * Add scoping body classes.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function add_body_class( $classes ) {
		return $classes . ' eventkoi-metabox-embed eventkoi-term-embed';
	}

	/**
	 * Print CSS that hides admin chrome and the calendar's own fields.
	 *
	 * @return void
	 */
	public function print_embed_css() {
		?>
		<style id="eventkoi-term-embed-css">
			html.wp-toolbar { padding-top: 0 !important; }
			#adminmenumain, #wpadminbar, #wpfooter, #screen-meta, #screen-meta-links,
			.wrap > h1, #ajax-response, .notice, .updated, .update-nag, .error,
			#edittag .term-name-wrap, #edittag .term-slug-wrap,
			#edittag .term-parent-wrap, #edittag .term-description-wrap,
			/* Yoast swaps the description for its own editor with this id. */
			#wp-description-wrap,
			/* The parent panel provides the Save buttons. */
			#edittag .edit-tag-actions {
				display: none !important;
			}
			html, body.wp-admin { background: transparent !important; }
			/* The parent sizes the frame to the fields, so it never scrolls. */
			html, body { overflow: hidden !important; }
			body { margin: 0 !important; padding: 0 !important; }
			#wpcontent, #wpbody, #wpbody-content { margin: 0 !important; padding: 0 !important; }
			#wpbody-content .wrap { margin: 0 !important; padding: 0 !important; }
			#edittag { max-width: none !important; margin: 0 !important; display: flow-root !important; }
			#edittag > .form-table { margin: 0 0 16px !important; }
			#edittag > .form-table.eventkoi-term-empty { display: none !important; }
			#edittag > h2 {
				margin: 0 0 4px !important;
				font-size: 13px !important;
				font-weight: 600 !important;
				color: #18181b !important;
			}
			#edittag .form-table th { padding-left: 0 !important; }
			.postbox { margin: 0 0 16px !important; }
			.postbox .handle-order-higher, .postbox .handle-order-lower { display: none !important; }
			.postbox {
				background: #fff !important;
				border: 1px solid #e4e4e7 !important;
				border-radius: 8px !important;
				box-shadow: none !important;
			}
			.postbox .postbox-header {
				background: transparent !important;
				border-bottom: 1px solid #e4e4e7 !important;
			}
			.postbox.closed .postbox-header { border-bottom: 0 !important; }
			.postbox .postbox-header .hndle,
			.postbox .postbox-header h2 {
				font-size: 13px !important;
				font-weight: 600 !important;
				color: #18181b !important;
			}
		</style>
		<?php
	}

	/**
	 * Print JS that sizes the iframe, reports edits and saves on request.
	 *
	 * Uses the same messages as the event embed, so the parent panel handles
	 * both the same way.
	 *
	 * @return void
	 */
	public function print_embed_js() {
		$origin = esc_js( home_url() );
		?>
		<script id="eventkoi-term-embed-js">
		( function () {
			var CORE_ROW = /(^|\s)term-(name|slug|parent|description)-wrap(\s|$)/;
			var lastHeight = -100;

			function form() {
				return document.getElementById( 'edittag' );
			}
			function isShown( el ) {
				return !! ( el && ( el.offsetWidth || el.offsetHeight || el.getClientRects().length ) );
			}
			// Rows other plugins add to the core table.
			function extraRows() {
				var f = form();
				var table = f ? f.querySelector( ':scope > .form-table' ) : null;
				if ( ! table ) { return 0; }
				var n = 0;
				var rows = table.querySelectorAll( 'tr' );
				for ( var i = 0; i < rows.length; i++ ) {
					if ( ! CORE_ROW.test( rows[ i ].className ) && isShown( rows[ i ] ) ) { n++; }
				}
				table.classList.toggle( 'eventkoi-term-empty', 0 === n );
				return n;
			}
			// What other plugins print below the core table.
			function extraBlocks() {
				var start = document.getElementById( 'eventkoi-term-fields-start' );
				var end = document.getElementById( 'eventkoi-term-fields-end' );
				if ( ! start || ! end ) { return 0; }
				var n = 0;
				for ( var el = start.nextElementSibling; el && el !== end; el = el.nextElementSibling ) {
					if ( /^(SCRIPT|STYLE|LINK|INPUT|TEMPLATE)$/.test( el.tagName ) ) { continue; }
					if ( isShown( el ) ) { n++; }
				}
				return n;
			}
			function countBoxes() {
				return extraRows() + extraBlocks();
			}
			// The bottom of the last visible field, so the last box's margin
			// does not leave a gap or a scrollbar.
			function measure() {
				var f = form();
				if ( ! f ) { return 0; }
				var bottom = 0;
				for ( var i = 0; i < f.children.length; i++ ) {
					var el = f.children[ i ];
					if ( ! isShown( el ) ) { continue; }
					bottom = Math.max( bottom, el.getBoundingClientRect().bottom );
				}
				return Math.ceil( bottom + ( window.pageYOffset || 0 ) );
			}
			function post( msg ) {
				msg.eventkoiMetaboxEmbed = true;
				try {
					window.parent.postMessage( msg, '<?php echo $origin; // phpcs:ignore ?>' );
				} catch ( err ) {}
			}
			// The media library, link dialog and SEO pop-ups are fixed to this
			// frame, which is as tall as all the fields. The parent shrinks the
			// frame to the screen while one is open, so it is fully in view.
			var lastModal = false;
			function modalOpen() {
				var b = document.body;
				return !! ( b && ( b.classList.contains( 'modal-open' ) || document.querySelector( '.mce-fullscreen' ) ) );
			}
			function checkModal() {
				var open = modalOpen();
				if ( open === lastModal ) { return; }
				lastModal = open;
				post( { type: 'modal', open: open } );
			}

			var lastBoxes = -1;
			function report() {
				checkModal();
				if ( lastModal ) { return; }
				var h = measure();
				var boxes = countBoxes();
				if ( Math.abs( h - lastHeight ) < 2 && boxes === lastBoxes ) { return; }
				lastHeight = h;
				lastBoxes = boxes;
				post( { type: 'height', height: h, boxes: boxes } );
			}
			window.addEventListener( 'load', report );
			document.addEventListener( 'DOMContentLoaded', report );
			setInterval( report, 700 );
			if ( window.ResizeObserver ) {
				try {
					var ro = new ResizeObserver( report );
					ro.observe( document.body );
				} catch ( err ) {}
			}
			if ( window.MutationObserver ) {
				try {
					new MutationObserver( checkModal ).observe( document.body, { attributes: true, attributeFilter: [ 'class' ] } );
				} catch ( err ) {}
			}

			// Plugins set values from script while they start up, so a change
			// only counts once the person has pressed or typed something here.
			var touched = false;
			function touch() { touched = true; }
			document.addEventListener( 'pointerdown', touch, true );
			document.addEventListener( 'keydown', touch, true );

			var dirty = false;
			function markDirty() {
				if ( dirty || ! touched ) { return; }
				dirty = true;
				post( { type: 'dirty' } );
			}
			// The calendar's own fields never save from here, and plugins
			// sync them from script, so they never count.
			var CORE = { name: 1, slug: 1, parent: 1, description: 1 };
			function isCore( target ) {
				return !! ( target && target.name && CORE[ target.name ] );
			}
			// A rich text field's hidden text area is synced from the editor,
			// which is watched on its own below.
			function isEditorCopy( target ) {
				return !! ( target && target.id && window.tinymce && window.tinymce.get && window.tinymce.get( target.id ) );
			}
			function inForm( target ) {
				var f = form();
				return !! ( f && target && target.nodeType && f.contains( target ) );
			}
			function scriptChangeCounts( target ) {
				return inForm( target ) && ! isCore( target ) && ! isEditorCopy( target );
			}
			// Typing counts anywhere, which covers pop-ups such as the SEO
			// snippet editors. A change made from script only counts inside the
			// form, so the media library's own filters do not.
			function onNativeChange( e ) {
				if ( e.isTrusted ? ! isCore( e.target ) : scriptChangeCounts( e.target ) ) { markDirty(); }
			}
			document.addEventListener( 'input', onNativeChange, true );
			document.addEventListener( 'change', onNativeChange, true );
			// Dropdowns, date pickers and image fields set their value from
			// script and announce it with a jQuery event, which never reaches
			// the listeners above.
			if ( window.jQuery ) {
				window.jQuery( document ).on( 'change input', function ( e ) {
					if ( ! e.originalEvent && scriptChangeCounts( e.target ) ) { markDirty(); }
				} );
			}
			// Rich text fields type inside their own iframe, so their edits
			// never reach this document's events either. Opening the link
			// dialog drops a placeholder link into the text until it closes,
			// so a change only counts when the text differs from how it loaded.
			function watchEditor( editor ) {
				if ( ! editor || ! editor.on ) { return; }
				var initial = null;
				function content() {
					try { return editor.getContent(); } catch ( err ) { return null; }
				}
				if ( editor.initialized ) {
					initial = content();
				} else {
					editor.on( 'init', function () { initial = content(); } );
				}
				editor.on( 'keydown mousedown', touch );
				editor.on( 'input change undo redo ExecCommand', function () {
					setTimeout( function () {
						var now = content();
						if ( null === now || null === initial || -1 !== now.indexOf( '_wp_link_placeholder' ) ) { return; }
						if ( now !== initial ) { markDirty(); }
					}, 0 );
				} );
			}
			function watchEditors() {
				if ( ! window.tinymce || ! window.tinymce.on ) { return; }
				( window.tinymce.editors || [] ).forEach( watchEditor );
				window.tinymce.on( 'AddEditor', function ( e ) { watchEditor( e.editor ); } );
			}
			if ( 'complete' === document.readyState ) {
				watchEditors();
			} else {
				window.addEventListener( 'load', watchEditors );
			}

			var navigating = false;
			window.addEventListener( 'beforeunload', function () { navigating = true; } );

			// A save lands back here with ek_saved=1, or ek_saved=0 when the
			// update failed.
			function reportLoaded() {
				post( { type: 'loaded', saved: /[?&]ek_saved=1(&|$)/.test( window.location.search ) } );
			}
			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', reportLoaded );
			} else {
				reportLoaded();
			}

			window.addEventListener( 'message', function ( e ) {
				if ( e.origin !== window.location.origin ) { return; }
				var d = e.data;
				if ( ! d || ! d.eventkoiMetaboxEmbed || 'submit' !== d.type ) { return; }

				var f = form();
				var btn = f ? f.querySelector( '.edit-tag-actions [type=submit]' ) : null;
				if ( ! btn ) {
					post( { type: 'blocked' } );
					return;
				}
				// Rich text fields write back to their textarea on save.
				if ( window.tinymce && window.tinymce.triggerSave ) {
					window.tinymce.triggerSave();
				}
				btn.click();
				setTimeout( function () {
					if ( navigating ) { return; }
					post( { type: 'blocked', validation: !! document.querySelector( '.acf-error, .acf-notice.-error, .form-invalid' ) } );
				}, 4000 );
			} );
		} )();
		</script>
		<?php
	}
}
