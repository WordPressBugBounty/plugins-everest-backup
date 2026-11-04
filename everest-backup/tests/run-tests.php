<?php
/**
 * Standalone Test Runner for Everest Backup Test Suite
 *
 * Usage: php tests/run-tests.php
 *
 * @package Everest_Backup\Tests
 */

// Load test bootstrap.
require_once __DIR__ . '/bootstrap.php';

// Suppress CLI header warnings for http_response_code.
set_error_handler(
	function ( $errno, $errstr ) {
		if ( false !== strpos( $errstr, 'http_response_code' ) ) {
			return true;
		}
		return false;
	},
	E_WARNING
);

// ANSI color helpers for terminal output.
class CLI_Format {
	const GREEN = "\033[32m";
	const RED   = "\033[31m";
	const YELLOW = "\033[33m";
	const CYAN  = "\033[36m";
	const BOLD  = "\033[1m";
	const RESET = "\033[0m";

	public static function green( $text ) {
		return self::GREEN . $text . self::RESET;
	}

	public static function red( $text ) {
		return self::RED . $text . self::RESET;
	}

	public static function yellow( $text ) {
		return self::YELLOW . $text . self::RESET;
	}

	public static function cyan( $text ) {
		return self::CYAN . $text . self::RESET;
	}

	public static function bold( $text ) {
		return self::BOLD . $text . self::RESET;
	}
}

echo "\n" . CLI_Format::bold( CLI_Format::cyan( '============================================================' ) ) . "\n";
echo CLI_Format::bold( "  EVEREST BACKUP - AUTOMATED TEST SUITE RUNNER  " ) . "\n";
echo CLI_Format::bold( CLI_Format::cyan( '============================================================' ) ) . "\n\n";

$suites = array(
	// Baseline Unit Suites
	'Unit: Security & Access Control (CVE-2026-39802)' => array(
		'file'  => __DIR__ . '/Unit/Test_Security.php',
		'class' => 'Everest_Backup\Tests\Unit\Test_Security',
	),
	'Unit: Backup Engine & Storage' => array(
		'file'  => __DIR__ . '/Unit/Test_Backup.php',
		'class' => 'Everest_Backup\Tests\Unit\Test_Backup',
	),
	'Unit: Restore & Migration Engine' => array(
		'file'  => __DIR__ . '/Unit/Test_Restore.php',
		'class' => 'Everest_Backup\Tests\Unit\Test_Restore',
	),

	// Advanced Logic & Loopholes Suites
	'Logic: Adversarial Security & Zip Slip Defense' => array(
		'file'  => __DIR__ . '/Logic/Test_Adversarial_Security.php',
		'class' => 'Everest_Backup\Tests\Logic\Test_Adversarial_Security',
	),
	'Logic: Concurrency, Locking & Crash Recovery' => array(
		'file'  => __DIR__ . '/Logic/Test_Concurrency_Locking.php',
		'class' => 'Everest_Backup\Tests\Logic\Test_Concurrency_Locking',
	),
	'Logic: Database Migration & Serialization Integrity' => array(
		'file'  => __DIR__ . '/Logic/Test_Database_Migration.php',
		'class' => 'Everest_Backup\Tests\Logic\Test_Database_Migration',
	),
	'Logic: Corrupt Archive & System Vitals Safety' => array(
		'file'  => __DIR__ . '/Logic/Test_Corrupt_Archive_Safety.php',
		'class' => 'Everest_Backup\Tests\Logic\Test_Corrupt_Archive_Safety',
	),
	'Logic: Wrapup Fault Tolerance & Post-Restore State' => array(
		'file'  => __DIR__ . '/Logic/Test_Wrapup_Fault_Tolerance.php',
		'class' => 'Everest_Backup\Tests\Logic\Test_Wrapup_Fault_Tolerance',
	),
);

$total_tests      = 0;
$total_passed     = 0;
$total_failed     = 0;
$total_assertions = 0;
$start_time       = microtime( true );

foreach ( $suites as $suite_title => $suite_info ) {
	echo CLI_Format::bold( "▶ Suite: $suite_title" ) . "\n";
	echo str_repeat( '-', 60 ) . "\n";

	if ( ! file_exists( $suite_info['file'] ) ) {
		echo CLI_Format::red( "  [ERROR] File not found: " . $suite_info['file'] ) . "\n\n";
		continue;
	}

	require_once $suite_info['file'];

	$class_name = $suite_info['class'];
	if ( ! class_exists( $class_name ) ) {
		echo CLI_Format::red( "  [ERROR] Class not found: $class_name" ) . "\n\n";
		continue;
	}

	$instance = new $class_name();
	$reflection = new ReflectionClass( $class_name );
	$methods = $reflection->getMethods( ReflectionMethod::IS_PUBLIC );

	foreach ( $methods as $method_obj ) {
		$method_name = $method_obj->getName();
		if ( 0 !== strpos( $method_name, 'test' ) ) {
			continue;
		}

		$total_tests++;
		$result = $instance->runTest( $method_name );
		$total_assertions += $result['assertions'];

		$readable_name = str_replace( '_', ' ', preg_replace( '/^test_?/', '', $method_name ) );
		$readable_name = ucfirst( $readable_name );
		$time_ms       = round( $result['time'] * 1000, 2 );

		if ( $result['passed'] ) {
			$total_passed++;
			echo '  ' . CLI_Format::green( '✓ PASS' ) . " $readable_name " . CLI_Format::cyan( "({$time_ms}ms, {$result['assertions']} assertions)" ) . "\n";
		} else {
			$total_failed++;
			echo '  ' . CLI_Format::red( '✗ FAIL' ) . " $readable_name\n";
			echo '    ' . CLI_Format::red( 'Error: ' . $result['error'] ) . "\n";
		}
	}

	echo "\n";
}

$total_time = round( microtime( true ) - $start_time, 3 );

echo CLI_Format::bold( CLI_Format::cyan( '============================================================' ) ) . "\n";
echo CLI_Format::bold( "  TEST RUN SUMMARY  " ) . "\n";
echo CLI_Format::bold( CLI_Format::cyan( '============================================================' ) ) . "\n";
echo "Total Test Suites:  " . count( $suites ) . "\n";
echo "Total Tests:        " . $total_tests . "\n";
echo "Total Assertions:   " . $total_assertions . "\n";
echo "Passed:             " . CLI_Format::green( $total_passed ) . "\n";
echo "Failed:             " . ( $total_failed > 0 ? CLI_Format::red( $total_failed ) : '0' ) . "\n";
echo "Time Taken:         " . $total_time . " seconds\n";
echo CLI_Format::bold( CLI_Format::cyan( '============================================================' ) ) . "\n";

if ( $total_failed === 0 ) {
	echo "\n" . CLI_Format::bold( CLI_Format::green( "🎉 ALL TESTS PASSED SUCCESSFULLY!" ) ) . "\n\n";
	exit( 0 );
} else {
	echo "\n" . CLI_Format::bold( CLI_Format::red( "❌ SOME TESTS FAILED. PLEASE REVIEW FAILURES ABOVE." ) ) . "\n\n";
	exit( 1 );
}
