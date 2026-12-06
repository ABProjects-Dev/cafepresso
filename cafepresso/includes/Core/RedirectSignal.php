<?php
/**
 * Control-flow signal used instead of exit() while testing.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown by Admin::finish() when the test suite runs.
 *
 * Production requests end with a redirect + exit(), which cannot be caught. A test
 * that invokes a form handler would therefore terminate the whole run, so the
 * seam below is the only way to test handlers at all.
 */
final class RedirectSignal extends \RuntimeException {

	/**
	 * Where the handler wanted to send the browser.
	 *
	 * @var string
	 */
	private $location;

	/**
	 * @param string $location Target URL.
	 */
	public function __construct( string $location ) {
		parent::__construct( 'cafecore_redirect:' . $location );

		$this->location = $location;
	}

	/**
	 * @return string
	 */
	public function location(): string {
		return $this->location;
	}
}
