<?php
/**
 * Minimal, dependency-free test runner (PHPUnit-compatible assertions).
 *
 * Usage:  php tools/run-tests.php [--filter=Name]
 *
 * Why not PHPUnit: the shipped ZIP must not carry dev dependencies, and shared
 * hosts rarely have Composer. These test files use the same assertion names as
 * PHPUnit, so CI can run them through real PHPUnit later by swapping the runner.
 *
 * Tests live in cafepresso/tests/{unit,integration}/*.php and call
 *   test('human readable name', function () { Assert::same(1, 1); });
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root = dirname(__DIR__);

/* -------------------------------------------------------------------------
 * Tiny assertion helpers
 * ---------------------------------------------------------------------- */
final class Assert {

	/** @var int */
	public static $assertions = 0;

	/**
	 * @param mixed  $expected
	 * @param mixed  $actual
	 * @param string $message
	 * @return void
	 * @throws RuntimeException When the comparison fails.
	 */
	public static function same( $expected, $actual, string $message = '' ): void {
		++self::$assertions;
		if ( $expected !== $actual ) {
			throw new RuntimeException(
				trim( $message . "\n  expected: " . self::export( $expected ) . "\n  actual:   " . self::export( $actual ) )
			);
		}
	}

	/**
	 * @param mixed  $condition
	 * @param string $message
	 * @return void
	 */
	public static function true( $condition, string $message = '' ): void {
		++self::$assertions;
		if ( true !== $condition ) {
			throw new RuntimeException( $message ?: 'Expected true, got ' . self::export( $condition ) );
		}
	}

	/**
	 * @param mixed  $condition
	 * @param string $message
	 * @return void
	 */
	public static function false( $condition, string $message = '' ): void {
		++self::$assertions;
		if ( false !== $condition ) {
			throw new RuntimeException( $message ?: 'Expected false, got ' . self::export( $condition ) );
		}
	}

	/**
	 * @param mixed  $expected
	 * @param mixed  $actual
	 * @param string $message
	 * @return void
	 */
	public static function equals( $expected, $actual, string $message = '' ): void {
		++self::$assertions;
		if ( $expected != $actual ) { // phpcs:ignore Universal.Operators.StrictComparisons
			throw new RuntimeException( trim( $message . "\n  expected: " . self::export( $expected ) . "\n  actual:   " . self::export( $actual ) ) );
		}
	}

	/**
	 * @param float  $expected
	 * @param float  $actual
	 * @param float  $delta
	 * @param string $message
	 * @return void
	 */
	public static function floatEquals( float $expected, float $actual, float $delta = 0.0001, string $message = '' ): void {
		++self::$assertions;
		if ( abs( $expected - $actual ) > $delta ) {
			throw new RuntimeException( trim( $message . "\n  expected: {$expected} ± {$delta}\n  actual:   {$actual}" ) );
		}
	}

	/**
	 * @param mixed  $actual
	 * @param string $message
	 * @return void
	 */
	public static function null( $actual, string $message = '' ): void {
		++self::$assertions;
		if ( null !== $actual ) {
			throw new RuntimeException( $message ?: 'Expected null, got ' . self::export( $actual ) );
		}
	}

	/**
	 * @param mixed  $actual
	 * @param string $message
	 * @return void
	 */
	public static function notNull( $actual, string $message = '' ): void {
		++self::$assertions;
		if ( null === $actual ) {
			throw new RuntimeException( $message ?: 'Expected a value, got null' );
		}
	}

	/**
	 * @param string $needle
	 * @param string $haystack
	 * @param string $message
	 * @return void
	 */
	public static function contains( string $needle, string $haystack, string $message = '' ): void {
		++self::$assertions;
		if ( false === strpos( $haystack, $needle ) ) {
			throw new RuntimeException( trim( ( $message ? $message . "\n" : '' ) . "  '{$needle}' not found in: " . self::export( $haystack ) ) );
		}
	}

	/**
	 * @param callable $fn
	 * @param string   $exceptionClass
	 * @param string   $message
	 * @return void
	 */
	public static function throws( callable $fn, string $exceptionClass, string $message = '' ): void {
		++self::$assertions;
		try {
			$fn();
		} catch ( Throwable $e ) {
			if ( $e instanceof $exceptionClass ) {
				return;
			}
			throw new RuntimeException( 'Expected ' . $exceptionClass . ', got ' . get_class( $e ) . ': ' . $e->getMessage() );
		}
		throw new RuntimeException( $message ?: 'Expected ' . $exceptionClass . ' but nothing was thrown' );
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private static function export( $value ): string {
		if ( null === $value ) {
			return 'null';
		}
		if ( false === $value ) {
			return 'false';
		}
		if ( true === $value ) {
			return 'true';
		}
		if ( is_scalar( $value ) ) {
			return var_export( $value, true );
		}
		return json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ?: gettype( $value );
	}
}

/* -------------------------------------------------------------------------
 * Registration + execution
 * ---------------------------------------------------------------------- */
$GLOBALS['cp_tests'] = array();

/**
 * Register a test.
 *
 * @param string   $name
 * @param callable $fn
 * @return void
 */
function test( string $name, callable $fn ): void {
	$GLOBALS['cp_tests'][ $name ] = $fn;
}

$filter = '';
foreach ( $argv as $arg ) {
	if ( 0 === strpos( $arg, '--filter=' ) ) {
		$filter = substr( $arg, 9 );
	}
}

// WordPress/WooCommerce stubs for unit-testing pure classes.
$bootstrap = $root . '/cafepresso/tests/bootstrap.php';
if ( is_file( $bootstrap ) ) {
	require $bootstrap;
}

$files = array();
foreach ( array( 'unit', 'integration' ) as $dir ) {
	$pattern = $root . '/cafepresso/tests/' . $dir . '/*Test.php';
	foreach ( glob( $pattern ) ?: array() as $file ) {
		$files[] = $file;
	}
}
sort( $files );

foreach ( $files as $file ) {
	require_once $file;
}

$tests = $GLOBALS['cp_tests'];
if ( '' !== $filter ) {
	$tests = array_filter(
		$tests,
		static function ( $name ) use ( $filter ) {
			return false !== stripos( $name, $filter );
		},
		ARRAY_FILTER_USE_KEY
	);
}

$passed = 0;
$failed = 0;
$failures = array();

foreach ( $tests as $name => $fn ) {
	try {
		// Isolate tests: a shared fake WordPress store otherwise makes the result
		// depend on declaration order.
		if ( function_exists( 'cafecore_test_reset' ) ) {
			cafecore_test_reset();
		}

		$fn();
		++$passed;
		echo "  ok   {$name}\n";
	} catch ( Throwable $e ) {
		++$failed;
		$failures[] = array( $name, $e );
		echo "  FAIL {$name}\n";
	}
}

echo "\n" . str_repeat( '-', 60 ) . "\n";
if ( 0 === $failed && 0 === $passed ) {
	echo "No tests discovered yet (cafepresso/tests/*/*Test.php).\n";
	echo "This runner is ready; tests are added with each phase (see docs/development.md).\n";
	exit( 0 );
}

foreach ( $failures as $failure ) {
	echo "\nFAILED: {$failure[0]}\n";
	echo '  ' . str_replace( "\n", "\n  ", $failure[1]->getMessage() ) . "\n";
	if ( $failure[1] instanceof RuntimeException ) {
		echo '  at ' . $failure[1]->getFile() . ':' . $failure[1]->getLine() . "\n";
	}
}

printf( "\nResult: %d passed, %d failed, %d assertions\n", $passed, $failed, Assert::$assertions );
exit( $failed > 0 ? 1 : 0 );
