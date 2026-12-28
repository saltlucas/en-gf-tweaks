<?php
/**
 * Plugin Name:       EN Gravity Forms Tweaks
 * Description:       Shared Gravity Forms fixes for the application forms: no auto-save prompt, Conversational Forms Next-button fix, state abbreviations, 5-day upload cleanup, cache buster. Moved from the Educated Nannies theme's functions.php so every site gets the same code.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Educated Nannies
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'gfcb_enable_cache_buster', '__return_true' );

/**
 * WP-Cron: Delete Gravity Forms uploaded files older than 5 days.
 * Gives Zapier ample time to transfer files to Google Drive before removal.
 */
function en_gft_schedule_upload_cleanup() {
    if ( ! wp_next_scheduled( 'en_gf_upload_cleanup' ) ) {
        wp_schedule_event( time(), 'daily', 'en_gf_upload_cleanup' );
    }
}
add_action( 'wp', 'en_gft_schedule_upload_cleanup' );

add_action( 'en_gf_upload_cleanup', 'en_gft_delete_old_uploads' );
function en_gft_delete_old_uploads() {
    $upload_dir = wp_upload_dir();
    $gf_dir     = trailingslashit( $upload_dir['basedir'] ) . 'gravity_forms';

    if ( ! is_dir( $gf_dir ) ) {
        return;
    }

    $cutoff = time() - ( 5 * DAY_IN_SECONDS );

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $gf_dir, RecursiveDirectoryIterator::SKIP_DOTS ),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ( $iterator as $file ) {
        if ( ! $file->isFile() ) {
            continue;
        }
        // Leave Gravity Forms security placeholders in place
        $filename = $file->getFilename();
        if ( $filename === 'index.html' || $filename === '.htaccess' ) {
            continue;
        }
        if ( $file->getMTime() < $cutoff ) {
            @unlink( $file->getPathname() );
        }
    }
}

add_filter( 'gpasc_visitor_prompt_enabled', '__return_false' );


/**
 * Gravity Forms Conversational Forms: fix stale Next-button state after conditional logic.
 *
 * In GF core's gf_apply_field_rule(), the field-action callback (which fires
 * gform_post_conditional_logic and gform/conditionalLogic/applyRules/end) runs BEFORE
 * gf_do_next_button_action() updates the page's .gform_next_button data-conditional-logic.
 * The Conversational add-on reads that attribute on applyRules/end, so it sees the old value.
 * Re-sync one tick later, mirroring the add-on's own xe()/ge()/pe()/be()/_e() logic.
 *
 * Only printed on pages where the Conversational theme script was actually output.
 * Verified against Gravity Forms 3.2.3.1 / Conversational Forms 1.8.0 — re-check after updates.
 */
add_action( 'wp_footer', 'en_gft_gfcf_next_button_sync_fix', 21 ); // after wp_print_footer_scripts (20)
function en_gft_gfcf_next_button_sync_fix() {
	// A theme that still has its own copy of this fix prints it already.
	if ( function_exists( 'en_gfcf_next_button_sync_fix' ) ) {
		return;
	}
	if ( ! wp_script_is( 'gform_conversational_scripts_theme', 'done' ) ) {
		return;
	}
	?>
<script>
(function ($) {
	if (!$) return;
	// Same field filter the add-on uses when deciding if the active field is the last on its page.
	var FIELD_SEL = '.gfield:not(.gfield_visibility_hidden):not(.gfield--type-hidden):not(.gform_hidden)' +
		':not(.spacer):not(.gfield--input-type-hiddenproduct):not(.gfield--type-honeypot)';

	$(document).on('gform_post_conditional_logic', function (e, formId) {
		setTimeout(function () {
			var step = document.querySelector('#gform_' + formId + ' .gfield.active-step');
			if (!step) return;
			var page = step.closest('.gform_page');
			if (!page) return;
			var pageNext = page.querySelector('.gform_next_button');
			if (!pageNext) return;
			var fields = page.querySelectorAll(FIELD_SEL);
			if (!fields.length || fields[fields.length - 1] !== step) return;

			var show = pageNext.getAttribute('data-conditional-logic') !== 'hidden';
			var fieldNext = step.querySelector('.gform-conversational__nav-button--next-' + step.id);
			var topNext = document.querySelector('[data-js="gform-conversational-nav-next"]');

			if (fieldNext) {
				fieldNext.toggleAttribute('disabled', !show);
				if (fieldNext.parentElement) fieldNext.parentElement.classList.toggle('active', show);
			}
			if (topNext) topNext.toggleAttribute('disabled', !show);
		}, 0);
	});
})(window.jQuery);
</script>
	<?php
}

/**
 * Convert US state names to their abbreviations in Gravity Forms.
 */
add_filter( 'gform_us_states', function ( $states ) {
    $abbr = [
        'Alabama'=>'AL','Alaska'=>'AK','Arizona'=>'AZ','Arkansas'=>'AR','California'=>'CA',
        'Colorado'=>'CO','Connecticut'=>'CT','Delaware'=>'DE','District of Columbia'=>'DC',
        'Florida'=>'FL','Georgia'=>'GA','Hawaii'=>'HI','Idaho'=>'ID','Illinois'=>'IL',
        'Indiana'=>'IN','Iowa'=>'IA','Kansas'=>'KS','Kentucky'=>'KY','Louisiana'=>'LA',
        'Maine'=>'ME','Maryland'=>'MD','Massachusetts'=>'MA','Michigan'=>'MI','Minnesota'=>'MN',
        'Mississippi'=>'MS','Missouri'=>'MO','Montana'=>'MT','Nebraska'=>'NE','Nevada'=>'NV',
        'New Hampshire'=>'NH','New Jersey'=>'NJ','New Mexico'=>'NM','New York'=>'NY',
        'North Carolina'=>'NC','North Dakota'=>'ND','Ohio'=>'OH','Oklahoma'=>'OK','Oregon'=>'OR',
        'Pennsylvania'=>'PA','Rhode Island'=>'RI','South Carolina'=>'SC','South Dakota'=>'SD',
        'Tennessee'=>'TN','Texas'=>'TX','Utah'=>'UT','Vermont'=>'VT','Virginia'=>'VA',
        'Washington'=>'WA','West Virginia'=>'WV','Wisconsin'=>'WI','Wyoming'=>'WY',
    ];
    $out = [];
    foreach ( $states as $name ) {
        $out[] = $abbr[ $name ] ?? $name; // leaves territories/armed forces as-is
    }
    return $out;
} );

/**
 * Secure PDF download for admins: GET /wp-json/secure-pdf/v1/get?entry_id=123&name=Jane%20Doe
 *
 * Gravity PDF builds the PDF for the entry, streams it, then deletes the temporary file. Uses the
 * entry's own form's PDF (the first active one), so it works for every form without a hard-coded
 * template ID. Pass &pdf_id= to pick a specific PDF on that form.
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'secure-pdf/v1',
			'/get',
			array(
				'methods'             => 'GET',
				'callback'            => 'en_gft_serve_secure_pdf',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'entry_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);
	}
);

function en_gft_serve_secure_pdf( WP_REST_Request $request ) {
	if ( ! class_exists( 'GPDFAPI' ) ) {
		return new WP_Error( 'pdf_error', 'Gravity PDF not active.', array( 'status' => 500 ) );
	}

	$entry = GFAPI::get_entry( absint( $request->get_param( 'entry_id' ) ) );
	if ( is_wp_error( $entry ) || empty( $entry ) ) {
		return new WP_Error( 'invalid_entry', 'Entry not found.', array( 'status' => 404 ) );
	}

	$form   = GFAPI::get_form( $entry['form_id'] );
	$pdfs   = (array) rgar( $form, 'gfpdf_form_settings' );
	$pdf_id = sanitize_key( (string) $request->get_param( 'pdf_id' ) );

	if ( '' === $pdf_id || ! isset( $pdfs[ $pdf_id ] ) ) {
		$pdf_id = '';
		foreach ( $pdfs as $id => $pdf ) {
			if ( ! empty( $pdf['active'] ) ) {
				$pdf_id = (string) $id;
				break;
			}
		}
	}

	if ( '' === $pdf_id ) {
		return new WP_Error( 'pdf_error', 'This form has no active PDF.', array( 'status' => 404 ) );
	}

	$pdf_path = GPDFAPI::create_pdf( $entry['id'], $pdf_id );

	if ( is_wp_error( $pdf_path ) || ! is_string( $pdf_path ) || ! file_exists( $pdf_path ) ) {
		status_header( 500 );
		exit( 'PDF could not be generated.' );
	}

	$name = sanitize_file_name( (string) $request->get_param( 'name' ) );

	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: inline; filename="' . $name . '_Application.pdf"' );
	header( 'Content-Length: ' . filesize( $pdf_path ) );

	readfile( $pdf_path );
	unlink( $pdf_path );

	exit;
}
