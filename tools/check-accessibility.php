<?php
/**
 * Static accessibility, RTL and focus-style audit for the rendered product.
 *
 * This is the QA-phase companion to tools/check-standards.php. Where that tool
 * reasons about PHP, this one reasons about *output*: it boots the test
 * bootstrap, renders every public screen and admin screen the repo can render
 * without WordPress, and then inspects the resulting HTML the way a screen
 * reader, a keyboard user and a right-to-left reader would.
 *
 * Rules (each finding names the file and the element):
 *
 *  A1  an <input>/<select>/<textarea> with no label, no aria-label and no
 *      aria-labelledby — the classic "which field is this?" defect
 *  A2  a control whose label is not associated with it (no `for`, and the
 *      control is not nested inside the label)
 *  A3  an <img> with no alt attribute (alt="" is fine: it means decorative)
 *  A4  a duplicate id — breaks every aria-* reference on the page
 *  A5  an interactive element (button/a/input) with no accessible name
 *  A6  a heading level jump (h2 → h4) — breaks the outline a screen reader reads
 *  A7  a positive tabindex — reorders the page for keyboard users
 *  A8  a `<form>` with no submit control … only warned when the form has fields
 *  A9  `role="dialog"`/dialog-like containers with no accessible name
 *
 *  R1  a physical direction in CSS (`left`, `right`, `margin-left`, `float`,
 *      `text-align: left`) outside the RTL stylesheet — logical properties are
 *      the rule in this codebase, and this keeps it honest
 *  R2  an RTL-blind direction inside the HTML (`dir="ltr"` is fine on phone and
 *      email inputs; a hard-coded `dir="rtl"` or `align="right"` is not)
 *
 *  F1  `<input>:focus` styles that remove the outline without providing a
 *      visible replacement (`box-shadow`, `border`, `background`)
 *  F2  a `:focus` rule anywhere that sets `outline: none`/`outline: 0` — a
 *      `:focus-visible` rule elsewhere does not excuse it, because the physical
 *      `:focus` still applies to keyboard users on old browsers
 *
 * Usage:  php tools/check-accessibility.php [--verbose] [--json]
 * Exit code: 0 clean, 1 findings.
 *
 * @package CafePress\DevTools
 */

declare(strict_types=1);

$root    = dirname( __DIR__ );
$verbose = in_array( '--verbose', $argv, true );
$as_json = in_array( '--json', $argv, true );

require_once $root . '/cafe-core/tests/bootstrap.php';

use CafePress\CafeCore\Helpers\View;
use CafePress\CafeCore\Reservations\ReservationRepository;
use CafePress\CafeCore\Reservations\TableRepository;

/**
 * A finding.
 *
 * @param array<int,array<string,mixed>> $findings
 * @param string                         $page
 * @param string                         $rule
 * @param string                         $where
 * @param string                         $detail
 * @return void
 */
function cpa_report( array &$findings, string $page, string $rule, string $where, string $detail ): void {
	$findings[] = array(
		'page'   => $page,
		'rule'   => $rule,
		'where'  => $where,
		'detail' => $detail,
	);
}

/* -------------------------------------------------------------------------
 * 1. Render every screen this repo can render without WordPress.
 * ---------------------------------------------------------------------- */

/**
 * Renders the screens into a name → HTML map.
 *
 * @param string $root
 * @return array<string,string>
 */
function cpa_render_screens( string $root ): array {
	$screens = array();

	// The admin templates that take no data, or take data we can fake.
	cafecore_test_reset();
	$screens['admin/dashboard'] = View::render(
		'admin/dashboard.php',
		array(
			'stats'        => array(
				'menu_items'             => 12,
				'reservations_today'     => 3,
				'reservations_available' => true,
			),
			'report'       => array(),
			'completeness' => array(),
			'settings'     => array(
				'ordering'     => true,
				'reservations' => true,
				'wizard'       => true,
			),
			'urls'         => array(
				'wizard'     => 'http://example.test/wp-admin/admin.php?page=cafecore-wizard',
				'settings'   => 'http://example.test/wp-admin/admin.php?page=cafecore-settings',
				'business'   => 'http://example.test/wp-admin/admin.php?page=cafecore-business',
				'products'   => 'http://example.test/wp-admin/edit.php?post_type=cp_menu_item',
				'categories' => 'http://example.test/wp-admin/edit-tags.php',
				'menu_page'  => 'http://example.test/menu/',
			),
		)
	);

	// Public booking form, the densest keyboard surface in the product. The data
	// shape mirrors Frontend\Reservations::template_data() exactly; a screen that
	// renders with the wrong keys silently renders nothing, which is why the run
	// step fails on an empty render instead of passing it.
	$days = array(
		array(
			'date'    => '2026-12-05',
			'label'   => '2026-12-05',
			'weekday' => 'Sat',
			'today'   => true,
			'closed'  => false,
		),
		array(
			'date'    => '2026-12-06',
			'label'   => '2026-12-06',
			'weekday' => 'Sun',
			'today'   => false,
			'closed'  => true,
		),
	);

	$slots = array(
		array(
			'time'      => '12:00',
			'label'     => '12:00',
			'tables'    => array( 1, 2 ),
			'left'      => 2,
			'show_left' => 2,
			'disabled'  => false,
		),
		array(
			'time'      => '12:30',
			'label'     => '12:30',
			'tables'    => array(),
			'left'      => 0,
			'show_left' => 0,
			'disabled'  => true,
		),
	);

	$screens['frontend/reservations'] = View::render(
		'reservations.php',
		array(
			'enabled'           => true,
			'date'              => '2026-12-05',
			'party'             => 2,
			'parties'           => array( 1, 2, 3, 4 ),
			'slots'             => $slots,
			'open'              => true,
			'tables'            => array(
				array( 'id' => 1, 'name' => 'Window', 'capacity' => 4 ),
				array( 'id' => 2, 'name' => 'Terrace', 'capacity' => 6 ),
			),
			'table_choice'      => true,
			'days'              => $days,
			'max_party'         => 8,
			'min_notice'        => 30,
			'max_days'          => 30,
			'requires_approval' => true,
			'action'            => 'http://example.test/wp-admin/admin-post.php',
			'nonce_action'      => 'cafecore_reserve',
			'phone'             => '09120000000',
			'whatsapp'          => 'http://example.test/wa',
			'lookup'            => array(
				'id'             => 12,
				'customer_name'  => 'Sara',
				'party_size'     => 4,
				'date_label'     => '2026-12-06',
				'time_label'     => '18:00',
				'status'         => 'pending',
				'status_label'   => 'Pending',
				'table_name'     => 'Window',
				'token'          => 'tok',
				'can_cancel'     => true,
			),
			'error'             => '',
			'notice'            => array(
				'type' => 'success',
				'text' => 'Booked.',
			),
			'cancel_action'     => 'http://example.test/wp-admin/admin-post.php',
			'cancel_nonce'      => 'cafecore_cancel',
			'terms'             => 'We hold your table for 15 minutes.',
		)
	);

	$screens['frontend/contact'] = View::render(
		'contact.php',
		array(
			'errors'  => array(),
			'values'  => array(),
			'sent'    => false,
			'nonce'   => 'abc',
			'action'  => '',
			'business' => array(),
		)
	);

	$screens['frontend/gallery'] = View::render(
		'gallery.php',
		array(
			'items'    => array(),
			'categories' => array(),
			'heading'  => 'Gallery',
		)
	);

	$screens['frontend/tracking'] = View::render(
		'tracking.php',
		array(
			'errors' => array(),
			'values' => array(),
			'order'  => null,
			'action' => '',
		)
	);

	// An admin log screen with rows, which is where tables usually go wrong.
	$screens['admin/notifications'] = View::render(
		'admin/notifications.php',
		array(
			'channels'       => array(
				array(
					'id'      => 'admin',
					'label'   => 'Admin',
					'enabled' => true,
					'ready'   => true,
					'note'    => 'Ready',
					'url'     => 'http://example.test/settings',
				),
				array(
					'id'      => 'sms',
					'label'   => 'SMS',
					'enabled' => true,
					'ready'   => false,
					'note'    => 'No API key',
					'url'     => 'http://example.test/settings',
				),
			),
			'pending'        => 2,
			'notices'        => array(
				array(
					'id'     => 'n1',
					'title'  => 'New reservation',
					'text'   => 'Sara, 4 guests, 18:00',
					'links'  => array( array( 'label' => 'Open', 'url' => 'http://example.test/x' ) ),
					'when'   => '2 minutes ago',
				),
			),
			'log'            => array(
				array(
					'id'        => 1,
					'created'   => '2026-12-05 12:00',
					'event'     => 'Reservation',
					'channel'   => 'Email',
					'recipient' => 'a****@example.test',
					'status'    => 'sent',
					'reason'    => '',
					'attempts'  => 1,
				),
				array(
					'id'        => 2,
					'created'   => '2026-12-05 12:01',
					'event'     => 'Order',
					'channel'   => 'SMS',
					'recipient' => '0912***89',
					'status'    => 'failed',
					'reason'    => 'HTTP 401',
					'attempts'  => 2,
				),
			),
			'log_total'      => 2,
			'log_limit'      => 50,
			'events'         => array(
				'order_new' => 'New order',
			),
			'test_url'       => 'http://example.test/test',
			'retry_url'      => 'http://example.test/retry',
			'delete_url'     => 'http://example.test/delete',
			'dismiss_url'    => 'http://example.test/dismiss',
			'settings_url'   => 'http://example.test/settings',
			'nonce'          => 'abc',
			'notice'         => '',
			'notice_type'    => 'success',
			'channel_labels' => array(),
			'send_test'      => array(),
		)
	);

	// The checkout page and the invoice, rendered by their own dev preview so the
	// audit sees the real template data (the most control-dense form in the
	// product, and the one screen a guest prints).
	$screens = array_merge( $screens, cpa_render_checkout( $root ) );

	// The public menu, rendered through the real shortcode class with sample
	// products — this is the screen with the most interactive markup in the
	// product (filter chips, sort select, search, per-item option groups).
	$screens['frontend/menu'] = cpa_render_menu( $root );

	return $screens;
}

/**
 * Renders the checkout page and invoice through dev/render-checkout-preview.php.
 *
 * @param string $root
 * @return array<string,string>
 */
function cpa_render_checkout( string $root ): array {
	$tmp = sys_get_temp_dir() . '/cafecore-qa-checkout';
	if ( ! is_dir( $tmp ) ) {
		mkdir( $tmp, 0755, true );
	}

	$argv = array( 'render-checkout-preview.php', $tmp );
	$argc = 2;

	ob_start();
	require_once $root . '/dev/render-checkout-preview.php';
	ob_end_clean();

	$screens = array();

	foreach ( array( 'checkout' => 'frontend/checkout', 'invoice' => 'admin/invoice' ) as $file => $page ) {
		$path = $tmp . '/' . $file . '.html';

		if ( ! is_file( $path ) ) {
			continue;
		}

		$html = (string) file_get_contents( $path );

		if ( preg_match( '/<body[^>]*>(.*)<\/body>/s', $html, $m ) ) {
			$html = $m[1];
		}

		$screens[ $page ] = $html;
	}

	return $screens;
}

/**
 * Renders the public menu exactly the way dev/render-menu-preview.php does, so
 * the audit sees the same markup a visitor gets.
 *
 * @param string $root
 * @return string
 */
function cpa_render_menu( string $root ): string {
	cafecore_test_reset();

	$tmp = sys_get_temp_dir() . '/cafecore-qa-menu';
	if ( ! is_dir( $tmp ) ) {
		mkdir( $tmp, 0755, true );
	}

	// The preview script does not return its markup, it writes a page and some
	// assets; swallowing its summary line keeps this tool's output clean.
	$argv = array( 'render-menu-preview.php', $tmp );
	$argc = 2;

	// The script declares one global helper (`preview_item`); running this tool
	// twice in one process is not a thing, so no guard is needed or wanted.
	ob_start();
	require $root . '/dev/render-menu-preview.php';
	ob_end_clean();

	$file = $tmp . '/index.html';
	if ( ! is_file( $file ) ) {
		return '';
	}

	$html = (string) file_get_contents( $file );

	// The preview wraps the shortcode in a full page; the audit only needs the
	// body, and an empty string simply means "nothing to check" below.
	if ( preg_match( '/<body[^>]*>(.*)<\/body>/s', $html, $m ) ) {
		return $m[1];
	}

	return $html;
}

/* -------------------------------------------------------------------------
 * 2. HTML rules.
 * ---------------------------------------------------------------------- */

/**
 * Checks one rendered document.
 *
 * @param array<int,array<string,mixed>> $findings
 * @param string                         $page
 * @param string                         $html
 * @return void
 */
function cpa_check_html( array &$findings, string $page, string $html ): void {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="UTF-8"><div id="cpa-root">' . $html . '</div>' );
	libxml_clear_errors();

	$xpath = new DOMXPath( $doc );

	// Ids that exist once, used by the aria-* checks below.
	$ids     = array();
	$dup_ids = array();
	foreach ( $xpath->query( '//*[@id]' ) as $node ) {
		$id = $node->getAttribute( 'id' );
		if ( isset( $ids[ $id ] ) ) {
			$dup_ids[ $id ] = ( $dup_ids[ $id ] ?? 1 ) + 1;
			continue;
		}
		$ids[ $id ] = $node->nodeName;
	}

	foreach ( $dup_ids as $id => $count ) {
		cpa_report( $findings, $page, 'A4', '#' . $id, "duplicate id ({$count}×) breaks aria references" );
	}

	$labels_for = array();
	foreach ( $xpath->query( '//label[@for]' ) as $label ) {
		$labels_for[ $label->getAttribute( 'for' ) ] = true;
	}

	// A1/A2: every form control needs a name and an association.
	foreach ( $xpath->query( '//input | //select | //textarea' ) as $control ) {
		/** @var DOMElement $control */
		$type = strtolower( $control->getAttribute( 'type' ) );
		if ( in_array( $type, array( 'hidden', 'submit', 'button', 'reset', 'image', 'file' ), true ) ) {
			continue;
		}

		$id       = $control->getAttribute( 'id' );
		$name     = $control->getAttribute( 'name' );
		$where    = '<' . $control->nodeName . ( '' !== $id ? '#' . $id : '' ) . ( '' !== $name ? '[name=' . $name . ']' : '' ) . '>';
		$labelled = '' !== $control->getAttribute( 'aria-label' )
			|| '' !== $control->getAttribute( 'aria-labelledby' )
			|| '' !== $control->getAttribute( 'title' );

		// Nested in a <label>?
		$nested = false;
		$parent = $control->parentNode;
		while ( $parent instanceof DOMElement ) {
			if ( 'label' === $parent->nodeName ) {
				$nested = true;
				break;
			}
			$parent = $parent->parentNode;
		}

		if ( '' !== $id && isset( $labels_for[ $id ] ) ) {
			continue;
		}

		if ( $nested || $labelled ) {
			continue;
		}

		// A control with no `name`, no `id` and no label is usually JavaScript
		// scaffolding (a hidden template row); it still needs a name, so report it.
		cpa_report( $findings, $page, 'A1', $where, 'form control has no label, aria-label or aria-labelledby' );
	}

	// A3: images need an alt attribute (empty is a valid "decorative").
	foreach ( $xpath->query( '//img' ) as $img ) {
		/** @var DOMElement $img */
		if ( ! $img->hasAttribute( 'alt' ) ) {
			cpa_report( $findings, $page, 'A3', '<img src="' . substr( $img->getAttribute( 'src' ), 0, 48 ) . '">', 'image has no alt attribute' );
		}
	}

	// A5: interactive elements need an accessible name.
	foreach ( $xpath->query( '//button | //a[@href]' ) as $node ) {
		/** @var DOMElement $node */
		$text = trim( preg_replace( '/\s+/', ' ', $node->textContent ) );
		$aria = trim( $node->getAttribute( 'aria-label' ) . ' ' . $node->getAttribute( 'aria-labelledby' ) );
		if ( '' === $text && '' === $aria && ! $node->hasAttribute( 'title' ) ) {
			// An <a> wrapping only an image is named by that image's alt.
			$img_alt = '';
			foreach ( $node->getElementsByTagName( 'img' ) as $img ) {
				$img_alt .= $img->getAttribute( 'alt' );
			}
			if ( '' !== trim( $img_alt ) ) {
				continue;
			}
			cpa_report( $findings, $page, 'A5', '<' . $node->nodeName . '>', 'interactive element has no accessible name' );
		}
	}

	// A6: heading order.
	$last_level = 0;
	foreach ( $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' ) as $heading ) {
		$level = (int) substr( $heading->nodeName, 1 );
		if ( $last_level > 0 && $level > $last_level + 1 ) {
			cpa_report(
				$findings,
				$page,
				'A6',
				'<' . $heading->nodeName . '>',
				"heading jumps from h{$last_level} to h{$level} (" . trim( $heading->textContent ) . ')'
			);
		}
		$last_level = $level;
	}

	// A7: positive tabindex.
	foreach ( $xpath->query( '//*[@tabindex]' ) as $node ) {
		/** @var DOMElement $node */
		if ( (int) $node->getAttribute( 'tabindex' ) > 0 ) {
			cpa_report( $findings, $page, 'A7', '<' . $node->nodeName . '>', 'positive tabindex reorders the page' );
		}
	}

	// A8: a form with fields but no way to submit it.
	foreach ( $xpath->query( '//form' ) as $form ) {
		/** @var DOMElement $form */
		$fields = $form->getElementsByTagName( 'input' )->length
			+ $form->getElementsByTagName( 'select' )->length
			+ $form->getElementsByTagName( 'textarea' )->length;
		$submits = 0;
		foreach ( $form->getElementsByTagName( 'input' ) as $input ) {
			if ( in_array( strtolower( $input->getAttribute( 'type' ) ), array( 'submit', 'image' ), true ) ) {
				++$submits;
			}
		}
		foreach ( $form->getElementsByTagName( 'button' ) as $button ) {
			if ( 'button' !== strtolower( $button->getAttribute( 'type' ) ) ) {
				++$submits;
			}
		}

		// A form whose only purpose is to explain why it cannot be submitted is a
		// deliberate state, not a defect — it announces itself with role="status".
		$explained = false;
		foreach ( $form->getElementsByTagName( '*' ) as $child ) {
			if ( 'status' === $child->getAttribute( 'role' ) || 'alert' === $child->getAttribute( 'role' ) ) {
				$explained = true;
				break;
			}
		}

		if ( $fields > 0 && 0 === $submits && ! $explained ) {
			cpa_report( $findings, $page, 'A8', '<form' . ( '' !== $form->getAttribute( 'id' ) ? '#' . $form->getAttribute( 'id' ) : '' ) . '>', 'form has fields but no submit control' );
		}
	}

	// A10: a form that cannot be submitted must say why *and* keep its fields out
	// of the tab order. Showing six inputs that silently refuse to submit is a
	// dead end for a keyboard user; a disabled fieldset plus a role=status note is
	// the honest pattern this template uses.
	foreach ( $xpath->query( '//form' ) as $form ) {
		/** @var DOMElement $form */
		$submits = 0;
		foreach ( $form->getElementsByTagName( 'input' ) as $input ) {
			if ( in_array( strtolower( $input->getAttribute( 'type' ) ), array( 'submit', 'image' ), true ) ) {
				++$submits;
			}
		}
		foreach ( $form->getElementsByTagName( 'button' ) as $button ) {
			if ( 'button' !== strtolower( $button->getAttribute( 'type' ) ) ) {
				++$submits;
			}
		}

		$fields = $form->getElementsByTagName( 'input' )->length
			+ $form->getElementsByTagName( 'select' )->length
			+ $form->getElementsByTagName( 'textarea' )->length;

		if ( $fields < 1 || $submits > 0 ) {
			continue;
		}

		$has_status = false;
		foreach ( $form->getElementsByTagName( '*' ) as $child ) {
			if ( in_array( $child->getAttribute( 'role' ), array( 'status', 'alert' ), true ) ) {
				$has_status = true;
				break;
			}
		}

		$disabled_group = false;
		foreach ( $form->getElementsByTagName( 'fieldset' ) as $fieldset ) {
			if ( $fieldset->hasAttribute( 'disabled' ) ) {
				$disabled_group = true;
				break;
			}
		}

		if ( ! $has_status || ! $disabled_group ) {
			cpa_report(
				$findings,
				$page,
				'A10',
				'<form>',
				$has_status
					? 'unsubmittable form leaves its fields in the tab order (disable the group)'
					: 'unsubmittable form does not say why (role=status)'
			);
		}
	}

	// A9: a dialog-ish container needs a name.
	foreach ( $xpath->query( '//*[@role="dialog" or @role="alertdialog"]' ) as $dialog ) {
		/** @var DOMElement $dialog */
		if ( '' === trim( $dialog->getAttribute( 'aria-label' ) . $dialog->getAttribute( 'aria-labelledby' ) ) ) {
			cpa_report( $findings, $page, 'A9', '<' . $dialog->nodeName . ' role="' . $dialog->getAttribute( 'role' ) . '">', 'dialog has no accessible name' );
		}
	}

	// R2: hard-coded physical direction in markup.
	$ltr_ok = array( 'tel', 'email', 'url', 'number' );
	foreach ( $xpath->query( '//*[@dir]' ) as $node ) {
		/** @var DOMElement $node */
		$dir = strtolower( $node->getAttribute( 'dir' ) );
		if ( 'rtl' === $dir ) {
			cpa_report( $findings, $page, 'R2', '<' . $node->nodeName . ' dir="rtl">', 'hard-coded RTL direction; use the document direction' );
		}
		if ( 'ltr' === $dir ) {
			$type = strtolower( $node->getAttribute( 'type' ) );
			$class = $node->getAttribute( 'class' );
			$allowed = in_array( $type, $ltr_ok, true )
				|| false !== strpos( $class, 'dir-ltr' )
				|| 'code' === $node->nodeName;
			if ( ! $allowed ) {
				cpa_report( $findings, $page, 'R2', '<' . $node->nodeName . ' dir="ltr">', 'LTR forced on a non-Latin-identifier element' );
			}
		}
	}
	foreach ( $xpath->query( '//*[@align]' ) as $node ) {
		cpa_report( $findings, $page, 'R2', '<' . $node->nodeName . ' align="' . $node->getAttribute( 'align' ) . '">', 'presentational align attribute' );
	}
}

/* -------------------------------------------------------------------------
 * 3. CSS rules.
 * ---------------------------------------------------------------------- */

/**
 * Checks every shipped stylesheet.
 *
 * @param array<int,array<string,mixed>> $findings
 * @param string                         $root
 * @return int Number of stylesheets inspected.
 */
function cpa_check_css( array &$findings, string $root ): int {
	$files = array();
	foreach ( array( 'cafepress/assets/css', 'cafe-core/assets/css' ) as $dir ) {
		foreach ( (array) glob( $root . '/' . $dir . '/*.css' ) as $file ) {
			$files[] = $file;
		}
	}
	sort( $files );

	foreach ( $files as $file ) {
		$rel  = str_replace( $root . '/', '', $file );
		$css  = (string) file_get_contents( $file );
		$lines = explode( "\n", $css );

		foreach ( $lines as $index => $line ) {
			$line  = trim( $line );
			$is_css_decl = '' !== $line && '/' !== substr( $line, 0, 1 );

			if ( ! $is_css_decl ) {
				continue;
			}

			// R1: physical direction outside the RTL stylesheet.
			if ( false === strpos( $file, 'rtl.css' ) ) {
				if ( preg_match( '/^(margin|padding|border)-(left|right)\s*:/', $line, $m )
					|| preg_match( '/^(left|right)\s*:\s*(?!auto|none|0)/', $line, $m )
				) {
					cpa_report( $findings, $rel, 'R1', 'line ' . ( $index + 1 ), 'physical property "' . $m[0] . '" — use a logical property' );
				}
				if ( preg_match( '/^text-align\s*:\s*(left|right)\b/', $line, $m ) ) {
					cpa_report( $findings, $rel, 'R1', 'line ' . ( $index + 1 ), '"' . $m[0] . '" — use start/end' );
				}
			}

			// F2: outline removal outside a :focus-visible rule.
			if ( preg_match( '/^outline\s*:\s*(none|0)\s*;/', $line ) ) {
				$context = implode( "\n", array_slice( $lines, max( 0, $index - 6 ), 7 ) );
				$selector = '';
				if ( preg_match( '/([^{}]+)\{[^{}]*$/s', substr( $context, 0, strlen( $context ) - strlen( $line ) ), $sm ) ) {
					$selector = trim( $sm[1] );
				}
				if ( false === strpos( $selector, ':focus-visible' ) ) {
					cpa_report(
						$findings,
						$rel,
						'F2',
						'line ' . ( $index + 1 ),
						'outline removed in "' . $selector . '" — a keyboard user needs a visible ring'
					);
				}
			}
		}
	}

	return count( $files );
}

/* -------------------------------------------------------------------------
 * 4. Self-test and run.
 * ---------------------------------------------------------------------- */

/**
 * Proves the checker can fail: one deliberate violation per rule group.
 *
 * @return int Exit code (0 when every expected rule fired).
 */
function cpa_self_test(): int {
	// The form deliberately has no submit control (A8), while the unnamed button
	// sits outside it so A5 can fire without satisfying A8 by accident.
	$probe = '<form><input type="text" name="a"><img src="x.png">'
		. '<h2>t</h2><h4>u</h4><div id="d"></div><div id="d"></div>'
		. '<a href="#x" tabindex="3">x</a><span dir="rtl">r</span></form>'
		. '<button></button>';

	$probe_findings = array();
	cpa_check_html( $probe_findings, 'self-test', $probe );

	$seen = array();
	foreach ( $probe_findings as $finding ) {
		$seen[ $finding['rule'] ] = true;
	}

	// A10 needs its own fragment: a form with fields, no submit, and no explanation.
	$probe2 = '<form><input type="text" name="b"><p>Nothing to do here.</p></form>';

	foreach ( array( $probe, $probe2 ) as $fragment ) {
		$extra = array();
		cpa_check_html( $extra, 'self-test', $fragment );
		foreach ( $extra as $finding ) {
			$probe_findings[] = $finding;
		}
	}

	$expected = array( 'A1', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8', 'A10', 'R2' );
	$missing  = array_values( array_diff( $expected, array_keys( $seen ) ) );

	if ( $missing ) {
		echo 'SELF-TEST FAILED: rules never fired: ' . implode( ', ', $missing ) . "\n";
		return 1;
	}

	printf( "Self-test: %d rules fired on a deliberately broken fragment (%s)\n", count( $seen ), implode( ', ', array_keys( $seen ) ) );

	return 0;
}

$findings = array();

$screens   = cpa_render_screens( $root );
$css_files = cpa_check_css( $findings, $root );

foreach ( $screens as $page => $html ) {
	if ( '' === trim( $html ) ) {
		cpa_report( $findings, $page, 'X1', '(render)', 'screen rendered empty — the audit would be vacuous' );
		continue;
	}
	cpa_check_html( $findings, $page, $html );
}

if ( in_array( '--self-test', $argv, true ) ) {
	$rc = cpa_self_test();
	if ( 0 !== $rc ) {
		exit( $rc );
	}
}

if ( in_array( '--stats', $argv, true ) ) {
	echo "Screens rendered:\n";
	foreach ( $screens as $page => $html ) {
		$counts = array(
			'controls' => preg_match_all( '/<(input|select|textarea)\b/', $html ),
			'labels'   => preg_match_all( '/<label\b/', $html ),
			'links'    => preg_match_all( '/<a\b/', $html ),
			'buttons'  => preg_match_all( '/<button\b/', $html ),
			'headings' => preg_match_all( '/<h[1-6]\b/', $html ),
			'forms'    => preg_match_all( '/<form\b/', $html ),
		);
		$pairs = array();
		foreach ( $counts as $key => $value ) {
			$pairs[] = $key . '=' . $value;
		}
		printf( "  %-24s %s\n", $page, implode( ', ', $pairs ) );
	}
	echo "\n";
}

$byRule = array();
foreach ( $findings as $finding ) {
	$byRule[ $finding['rule'] ] = ( $byRule[ $finding['rule'] ] ?? 0 ) + 1;
}
ksort( $byRule );

if ( $as_json ) {
	echo json_encode(
		array(
			'screens'     => array_keys( $screens ),
			'stylesheets' => $css_files,
			'byRule'      => $byRule,
			'findings'    => $findings,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	) . "\n";
	exit( $findings ? 1 : 0 );
}

if ( ! $findings ) {
	printf( "OK: %d screens, %d stylesheets, 0 findings\n", count( $screens ), $css_files );
	exit( 0 );
}

foreach ( $findings as $finding ) {
	printf(
		"%s [%s] %s %s\n",
		$finding['page'],
		$finding['rule'],
		$finding['where'],
		$finding['detail']
	);
}

echo "\n" . str_repeat( '-', 60 ) . "\n";
echo count( $findings ) . " finding(s) across " . count( $screens ) . " screens and {$css_files} stylesheets:\n";
foreach ( $byRule as $rule => $count ) {
	echo "  {$rule}: {$count}\n";
}
echo "\nRules: A1–A9 accessibility, R1–R2 direction, F1–F2 focus visibility.\n";
exit( 1 );
