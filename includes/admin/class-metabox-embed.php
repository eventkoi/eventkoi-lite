<?php
/**
 * Embeddable native editor for third-party metaboxes.
 *
 * Renders the real WordPress classic edit screen for an event, stripped down
 * to only third-party metaboxes (ACF, Rank Math, Yoast, Pods, etc.), so it can
 * be shown inside an iframe in the EventKoi event editor. Because this is the
 * genuine post.php form, every core field stays present and populated (just
 * visually hidden), so the native save never blanks a field. Activated only
 * when the request carries the ek_embed flag on an event edit screen.
 *
 * @package EventKoi\Admin
 */

namespace EventKoi\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Metabox_Embed.
 */
class Metabox_Embed {

	/**
	 * Query flag that switches an event edit screen into embed mode.
	 */
	const FLAG = 'ek_embed';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_init_embed' ), 1 );
		// Registered unconditionally: the save POST does not carry the GET
		// flags, so it is recognised via a hidden form marker instead.
		add_filter( 'redirect_post_location', array( $this, 'preserve_embed_redirect' ), 100 );
		add_filter( 'wp_insert_post_data', array( $this, 'preserve_core_post_fields' ), 999, 2 );
	}

	/**
	 * Stop an embedded save from writing the event's own fields.
	 *
	 * The embed is a real post.php form, so it posts the core fields alongside
	 * the plugin metaboxes. Those values are whatever the post held when the
	 * iframe loaded, which is stale the moment the editor changes anything, and
	 * the form's publish control would also push a draft live.
	 *
	 * Only the metaboxes belong to this form, so every core field is restored
	 * from the database and the embed can no longer alter the event itself.
	 *
	 * @param array $data    Sanitised post data heading for the database.
	 * @param array $postarr Raw post array, including the ID.
	 * @return array
	 */
	public function preserve_core_post_fields( $data, $postarr ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core verified the edit nonce before this filter; this only reads a routing marker.
		if ( empty( $_POST['_ek_embed'] ) ) {
			return $data;
		}

		$post_id = absint( $postarr['ID'] ?? 0 );
		if ( ! $post_id ) {
			return $data;
		}

		$existing = get_post( $post_id );
		if ( ! $existing || 'eventkoi_event' !== $existing->post_type ) {
			return $data;
		}

		$preserve = array(
			'post_title',
			'post_name',
			'post_content',
			'post_excerpt',
			'post_status',
			'post_date',
			'post_date_gmt',
			'post_parent',
			'menu_order',
			'comment_status',
			'ping_status',
		);

		foreach ( $preserve as $field ) {
			if ( isset( $existing->$field ) ) {
				$data[ $field ] = $existing->$field;
			}
		}

		return $data;
	}

	/**
	 * Whether the current request is an embed-mode event edit screen.
	 *
	 * @return bool
	 */
	private function is_embed_request() {
		global $pagenow;

		if ( ! is_admin() || 'post.php' !== ( $pagenow ?? '' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view-routing flag, no state change.
		if ( empty( $_GET[ self::FLAG ] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view-routing flag.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		if ( ! $post_id || 'eventkoi_event' !== get_post_type( $post_id ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id );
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

		// Force the classic editor so third-party metaboxes render (and so the
		// screen carries the standard post.php form we can submit intact).
		//
		// PHP_INT_MAX, not a polite 100: plenty of themes and plugins insist on
		// the block editor from their own filter, and any priority above ours
		// wins. When that happened the iframe loaded Gutenberg, every plugin
		// metabox was rendered into a container this embed's CSS does not lay
		// out, and the panel showed an empty box with no explanation — the
		// fields were in the DOM at zero height (helpdesk GRJIWBGX).
		add_filter( 'use_block_editor_for_post', '__return_false', PHP_INT_MAX );

		// The content editor is hidden in here, but core's expanding-editor
		// script still focuses it while the form loads. That pulled the
		// keyboard out of the event's own fields, so a title being typed
		// stopped mid-word.
		add_filter( 'wp_editor_expand', '__return_false', PHP_INT_MAX );

		// Nothing stays hidden in here. A box unticked once under Screen
		// Options on the native edit screen is rendered display:none, and the
		// embed hides Screen Options, so there was no way to get it back: the
		// customer saw an empty panel on one site and a working one on the
		// next, with identical plugins (helpdesk GRJIWBGX). The native screen
		// keeps the preference; this view exists to show plugin fields.
		add_filter( 'hidden_meta_boxes', '__return_empty_array', PHP_INT_MAX );

		add_filter( 'admin_body_class', array( $this, 'add_body_class' ) );
		add_action( 'admin_head', array( $this, 'print_embed_css' ), 999 );
		add_action( 'admin_footer', array( $this, 'print_embed_js' ), 999 );

		// Strip core + EventKoi metaboxes, leaving only third-party ones.
		add_action( 'add_meta_boxes', array( $this, 'strip_non_third_party_boxes' ), 9999 );

		// Marker so the save POST (which lacks the GET flags) can be recognised
		// and the redirect kept on the embedded screen.
		add_action( 'edit_form_top', array( $this, 'print_embed_marker_field' ) );
	}

	/**
	 * Output a hidden marker inside the post form so the save redirect can tell
	 * the submission came from the embedded editor.
	 *
	 * @return void
	 */
	public function print_embed_marker_field() {
		echo '<input type="hidden" name="_ek_embed" value="1" />';
	}

	/**
	 * Keep the post-save redirect on the embedded screen.
	 *
	 * Without this the redirect drops the embed flags and the event edit screen
	 * bounces back to the EventKoi React editor inside the iframe.
	 *
	 * @param string $location Redirect URL chosen by core after saving.
	 * @return string
	 */
	public function preserve_embed_redirect( $location ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core already verified the edit nonce before this filter; this only reads a routing marker to preserve the view.
		if ( empty( $_POST['_ek_embed'] ) ) {
			return $location;
		}

		return add_query_arg(
			array(
				'eventkoi_native' => '1',
				self::FLAG        => '1',
				// Core's own message arg does not survive the event redirect, so
				// the panel is told a save landed with a marker we control.
				'ek_saved'        => '1',
			),
			$location
		);
	}

	/**
	 * Add a scoping body class.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function add_body_class( $classes ) {
		return $classes . ' eventkoi-metabox-embed';
	}

	/**
	 * Remove core WordPress and EventKoi metaboxes from the embedded screen.
	 *
	 * Only third-party plugin panels should remain. The Publish box is kept so
	 * the embed has its own save control (independent of EventKoi's Save).
	 *
	 * @return void
	 */
	public function strip_non_third_party_boxes() {
		$screen = 'eventkoi_event';

		// Core boxes to remove per context. The submit (Publish) box is kept.
		$core = array(
			'normal'   => array( 'postexcerpt', 'trackbacksdiv', 'postcustom', 'commentstatusdiv', 'commentsdiv', 'revisionsdiv', 'slugdiv', 'authordiv' ),
			'side'     => array( 'formatdiv', 'pageparentdiv', 'postimagediv', 'categorydiv', 'tagsdiv-post_tag' ),
			'advanced' => array(),
		);

		foreach ( $core as $context => $ids ) {
			foreach ( $ids as $id ) {
				remove_meta_box( $id, $screen, $context );
			}
		}

		// Remove EventKoi's own taxonomy boxes (calendars, event categories, tags)
		// and any box whose id is namespaced to the plugin, so the embed shows
		// only external plugin panels.
		global $wp_meta_boxes;
		if ( empty( $wp_meta_boxes[ $screen ] ) || ! is_array( $wp_meta_boxes[ $screen ] ) ) {
			return;
		}

		foreach ( $wp_meta_boxes[ $screen ] as $context => $priorities ) {
			if ( ! is_array( $priorities ) ) {
				continue;
			}
			foreach ( $priorities as $priority => $boxes ) {
				if ( ! is_array( $boxes ) ) {
					continue;
				}
				foreach ( array_keys( $boxes ) as $box_id ) {
					if ( 0 === strpos( (string) $box_id, 'eventkoi' ) || 0 === strpos( (string) $box_id, 'tagsdiv-event' ) || false !== strpos( (string) $box_id, 'event_cal' ) || false !== strpos( (string) $box_id, 'eventkoi_event_cat' ) ) {
						remove_meta_box( $box_id, $screen, $context );
					}
				}
			}
		}
	}

	/**
	 * Print CSS that hides admin chrome and the core editor fields.
	 *
	 * Fields remain in the DOM (so the native save still submits their current
	 * values); they are only hidden from view.
	 *
	 * @return void
	 */
	public function print_embed_css() {
		?>
		<style id="eventkoi-metabox-embed-css">
			html.wp-toolbar { padding-top: 0 !important; }
			#adminmenumain, #wpadminbar, #wpfooter, #screen-meta, #screen-meta-links,
			.wrap > h1.wp-heading-inline, .wrap > .page-title-action,
			.wrap > hr.wp-header-end, #wpbody-content > .wrap > .notice,
			.notice, .updated, .update-nag, .error,
			#titlediv, #postdivrich, #slugdiv,
			/* Elementor's own edit button: the event editor offers it in the
				panel header instead, so the embedded copy would be a duplicate. */
			#elementor-switch-mode, #elementor-editor {
				display: none !important;
			}
			/* #post-body-content holds the title and editor, which are hidden
				above by id. It is NOT hidden wholesale, because ACF renders a
				field group positioned "High (after title)" into this same
				container, and hiding the container took those groups with it
				(helpdesk GRJIWBGX). Its own core children are gone, so it
				collapses to nothing when a plugin has put nothing there. */
			#post-body-content {
				float: none !important;
				width: 100% !important;
				margin: 0 !important;
				min-height: 0 !important;
			}
			html, body.wp-admin { background: transparent !important; }
			body { margin: 0 !important; padding: 0 !important; }
			#wpcontent, #wpbody, #wpbody-content { margin: 0 !important; padding: 0 !important; }
			#wpbody-content .wrap { margin: 0 !important; padding: 0 !important; }
			#poststuff { padding: 0 !important; margin: 0 !important; min-width: 0 !important; }
			#poststuff:after, #post-body:after { display: none !important; }

			/* Stack into one column: plugin fields first, update action last. */
			#post-body.columns-2 { display: flex !important; flex-direction: column !important; margin: 0 0 -16px !important; }
			#post-body.columns-2 #post-body-content { order: 0; }
			#post-body.columns-2 #postbox-container-1 { order: 2; float: none; width: 100% !important; margin: 0 !important; }
			#post-body.columns-2 #postbox-container-2 { order: 1; width: 100% !important; margin: 0 !important; }
			/* Collapse the empty sortable areas so they add no blank space. */
			.meta-box-sortables { min-height: 0 !important; }
			.meta-box-sortables:empty { display: none !important; }

			/* Keep each plugin's metabox as its own titled, collapsible card so it stays clear which fields belong to which plugin. Only the reorder arrows go. */
			.postbox { margin: 0 0 16px !important; }
			/* Every card keeps its space, also where one group ends and the next
				starts. The negative margin takes back the space after the last card,
				whichever group that card is in. */
			#post-body { margin-bottom: -16px !important; }
			#post-body.columns-1 { display: flow-root !important; }
			/* ACF offsets its "High (after title)" group for the native screen,
				which pulls the next card over it here. */
			#acf_after_title-sortables { margin: 0 !important; }
			.postbox .handle-order-higher, .postbox .handle-order-lower { display: none !important; }

			/* Clean white cards with a hairline border instead of WP's gray chrome. */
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
			.postbox .handle-actions .handlediv { color: #71717a !important; }

			/* The Publish box stays in the DOM so the form can still be submitted,
				but the parent panel provides the Update buttons. */
			#submitdiv { display: none !important; }
		</style>
		<?php
	}

	/**
	 * Print JS that reports the document height to the parent window so the
	 * iframe can auto-size, and never sits behind a scrollbar.
	 *
	 * @return void
	 */
	public function print_embed_js() {
		$origin = esc_js( home_url() );
		?>
		<script id="eventkoi-metabox-embed-js">
		( function () {
			// Starts negative so the first report always fires, even while the
			// parent keeps the iframe hidden (height 0) awaiting the box count.
			var lastHeight = -100;
			function measure() {
				// The document can never be shorter than the iframe viewport, so
				// measuring it ratchets: collapsing a metabox would leave dead
				// space. Measure the content wrapper instead.
				var el = document.getElementById( 'poststuff' );
				if ( el ) {
					var r = el.getBoundingClientRect();
					return Math.ceil( r.height + Math.max( 0, r.top + ( window.pageYOffset || 0 ) ) );
				}
				var b = document.body, e = document.documentElement;
				return Math.max( b.scrollHeight, b.offsetHeight, e.scrollHeight, e.offsetHeight );
			}
			function countBoxes() {
				var boxes = document.querySelectorAll( '#poststuff .postbox' );
				var n = 0;
				for ( var i = 0; i < boxes.length; i++ ) {
					if ( 'submitdiv' !== boxes[ i ].id ) { n++; }
				}
				return n;
			}
			function post( msg ) {
				msg.eventkoiMetaboxEmbed = true;
				try {
					window.parent.postMessage( msg, '<?php echo $origin; // phpcs:ignore ?>' );
				} catch ( err ) {}
			}
			// The media library, link dialog and SEO pop-ups are fixed to this
			// frame, which is as tall as all the boxes. The parent shrinks the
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
			function report() {
				checkModal();
				if ( lastModal ) { return; }
				var h = measure();
				if ( Math.abs( h - lastHeight ) < 2 ) { return; }
				lastHeight = h;
				post( { type: 'height', height: h, boxes: countBoxes() } );
			}
			window.addEventListener( 'load', report );
			document.addEventListener( 'DOMContentLoaded', report );
			// ACF and SEO panels expand, add rows, and toggle, so keep syncing.
			setInterval( report, 700 );
			if ( window.ResizeObserver ) {
				try {
					var ro = new ResizeObserver( report );
					ro.observe( document.body );
					var ps = document.getElementById( 'poststuff' );
					if ( ps ) { ro.observe( ps ); }
				} catch ( err ) {}
			}
			if ( window.MutationObserver ) {
				try {
					new MutationObserver( checkModal ).observe( document.body, { attributes: true, attributeFilter: [ 'class' ] } );
				} catch ( err ) {}
			}
			// Editing anything here marks the panel unsaved, so the parent can
			// badge it and warn before the page is left.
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
			// The event's own fields never save from here (the server restores
			// them), and plugins sync them from script, so they never count.
			var CORE = { post_title: 1, content: 1, excerpt: 1, post_name: 1, post_status: 1, post_password: 1, visibility: 1, menu_order: 1, parent_id: 1, comment_status: 1, ping_status: 1, aa: 1, mm: 1, jj: 1, hh: 1, mn: 1, ss: 1 };
			function isCore( target ) {
				return !! ( target && target.name && CORE[ target.name ] );
			}
			// A rich text field's hidden text area is synced from the editor,
			// which is watched on its own below.
			function isEditorCopy( target ) {
				return !! ( target && target.id && window.tinymce && window.tinymce.get && window.tinymce.get( target.id ) );
			}
			function inForm( target ) {
				var f = document.getElementById( 'post' );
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
			// The event's own content editor is hidden here and is skipped.
			function watchEditor( editor ) {
				if ( ! editor || ! editor.on || 'content' === editor.id ) { return; }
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

			// A save leaves this document, so an unload is the signal that the
			// submit actually went through rather than failing validation.
			var navigating = false;
			window.addEventListener( 'beforeunload', function () { navigating = true; } );

			// The post-save redirect stamps ek_saved so the panel can confirm.
			function reportLoaded() {
				post( { type: 'loaded', saved: /[?&]ek_saved=1/.test( window.location.search ) } );
			}
			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', reportLoaded );
			} else {
				reportLoaded();
			}

			// The parent panel owns the Update buttons; it asks for the save.
			window.addEventListener( 'message', function ( e ) {
				if ( e.origin !== window.location.origin ) { return; }
				var d = e.data;
				if ( ! d || ! d.eventkoiMetaboxEmbed || 'submit' !== d.type ) { return; }

				var btn = document.getElementById( 'publish' ) || document.getElementById( 'save-post' );
				if ( ! btn ) {
					post( { type: 'blocked' } );
					return;
				}
				btn.click();
				// Plugins such as ACF validate over AJAX before submitting, and
				// stop on failure. No unload by now means the save never left.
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
