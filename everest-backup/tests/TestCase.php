<?php
/**
 * Base Test Case Class for Everest Backup Tests
 *
 * @package Everest_Backup\Tests
 */

namespace Everest_Backup\Tests;

abstract class TestCase {

	/**
	 * Total assertions executed in current test.
	 *
	 * @var int
	 */
	public $assertions_count = 0;

	/**
	 * Expected exception class name.
	 *
	 * @var string|null
	 */
	protected $expected_exception = null;

	/**
	 * Expected exception code.
	 *
	 * @var int|null
	 */
	protected $expected_exception_code = null;

	/**
	 * Setup before each test method.
	 */
	protected function setUp() {
		global $mock_wp_options, $mock_wp_transients, $mock_current_user, $mock_nonce_valid, $mock_auth_cookie_cleared, $mock_wp_die_handler;
		$mock_wp_options          = array();
		$mock_wp_transients       = array();
		$mock_nonce_valid         = true;
		$mock_auth_cookie_cleared = false;
		$mock_wp_die_handler      = null;
		$mock_current_user        = array(
			'id'           => 1,
			'roles'        => array( 'administrator' ),
			'capabilities' => array( 'manage_options' => true ),
		);
		$this->expected_exception      = null;
		$this->expected_exception_code = null;
	}

	/**
	 * Teardown after each test method.
	 */
	protected function tearDown() {
		// Clean up any test lock or procstat files if generated.
		if ( defined( 'EVEREST_BACKUP_LOCKFILE_PATH' ) && file_exists( EVEREST_BACKUP_LOCKFILE_PATH ) ) {
			@unlink( EVEREST_BACKUP_LOCKFILE_PATH );
		}
		if ( defined( 'EVEREST_BACKUP_PROC_STAT_PATH' ) && file_exists( EVEREST_BACKUP_PROC_STAT_PATH ) ) {
			@unlink( EVEREST_BACKUP_PROC_STAT_PATH );
		}
	}

	/**
	 * Expect an exception to be thrown during the test.
	 *
	 * @param string   $exception_class
	 * @param int|null $code
	 */
	public function expectException( $exception_class, $code = null ) {
		$this->expected_exception      = $exception_class;
		$this->expected_exception_code = $code;
	}

	/**
	 * Run a single test method.
	 *
	 * @param string $method
	 * @return array
	 */
	public function runTest( $method ) {
		$this->setUp();
		$this->assertions_count = 0;
		$passed                 = false;
		$error_message          = null;
		$start_time             = microtime( true );

		try {
			$this->$method();

			if ( null !== $this->expected_exception ) {
				throw new \AssertionError( "Failed asserting that exception {$this->expected_exception} was thrown." );
			}
			$passed = true;
		} catch ( \Throwable $e ) {
			if ( null !== $this->expected_exception && is_a( $e, $this->expected_exception ) ) {
				if ( null !== $this->expected_exception_code && $e->getCode() !== $this->expected_exception_code ) {
					$error_message = "Expected exception code {$this->expected_exception_code}, but got {$e->getCode()}";
				} else {
					$passed = true;
				}
			} else {
				$error_message = $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine();
			}
		} finally {
			$this->tearDown();
		}

		$time = microtime( true ) - $start_time;

		return array(
			'method'     => $method,
			'passed'     => $passed,
			'assertions' => $this->assertions_count,
			'error'      => $error_message,
			'time'       => $time,
		);
	}

	// -------------------------------------------------------------
	// Assertions
	// -------------------------------------------------------------

	public function assertTrue( $condition, $message = '' ) {
		$this->assertions_count++;
		if ( true !== $condition ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that condition is true.' );
		}
	}

	public function assertFalse( $condition, $message = '' ) {
		$this->assertions_count++;
		if ( false !== $condition ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that condition is false.' );
		}
	}

	public function assertEquals( $expected, $actual, $message = '' ) {
		$this->assertions_count++;
		if ( $expected != $actual ) {
			$exp_str = is_scalar( $expected ) ? (string) $expected : json_encode( $expected );
			$act_str = is_scalar( $actual ) ? (string) $actual : json_encode( $actual );
			throw new \AssertionError( $message ? $message : "Failed asserting that $act_str matches expected $exp_str." );
		}
	}

	public function assertSame( $expected, $actual, $message = '' ) {
		$this->assertions_count++;
		if ( $expected !== $actual ) {
			$exp_str = is_scalar( $expected ) ? (string) $expected : json_encode( $expected );
			$act_str = is_scalar( $actual ) ? (string) $actual : json_encode( $actual );
			throw new \AssertionError( $message ? $message : "Failed asserting that $act_str is strictly identical to $exp_str." );
		}
	}

	public function assertNotEquals( $expected, $actual, $message = '' ) {
		$this->assertions_count++;
		if ( $expected == $actual ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that values are not equal.' );
		}
	}

	public function assertNull( $actual, $message = '' ) {
		$this->assertions_count++;
		if ( null !== $actual ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that value is null.' );
		}
	}

	public function assertNotNull( $actual, $message = '' ) {
		$this->assertions_count++;
		if ( null === $actual ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that value is not null.' );
		}
	}

	public function assertEmpty( $actual, $message = '' ) {
		$this->assertions_count++;
		if ( ! empty( $actual ) ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that value is empty.' );
		}
	}

	public function assertNotEmpty( $actual, $message = '' ) {
		$this->assertions_count++;
		if ( empty( $actual ) ) {
			throw new \AssertionError( $message ? $message : 'Failed asserting that value is not empty.' );
		}
	}

	public function assertCount( $expectedCount, $array, $message = '' ) {
		$this->assertions_count++;
		$actualCount = is_countable( $array ) ? count( $array ) : 0;
		if ( $actualCount !== $expectedCount ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that array count ($actualCount) matches expected ($expectedCount)." );
		}
	}

	public function assertContains( $needle, $haystack, $message = '' ) {
		$this->assertions_count++;
		$found = false;
		if ( is_array( $haystack ) || $haystack instanceof \Traversable ) {
			foreach ( $haystack as $item ) {
				if ( $item === $needle ) {
					$found = true;
					break;
				}
			}
		}
		if ( ! $found ) {
			$needle_str = is_scalar( $needle ) ? (string) $needle : json_encode( $needle );
			throw new \AssertionError( $message ? $message : "Failed asserting that collection contains '$needle_str'." );
		}
	}

	public function assertNotContains( $needle, $haystack, $message = '' ) {
		$this->assertions_count++;
		$found = false;
		if ( is_array( $haystack ) || $haystack instanceof \Traversable ) {
			foreach ( $haystack as $item ) {
				if ( $item === $needle ) {
					$found = true;
					break;
				}
			}
		}
		if ( $found ) {
			$needle_str = is_scalar( $needle ) ? (string) $needle : json_encode( $needle );
			throw new \AssertionError( $message ? $message : "Failed asserting that collection does not contain '$needle_str'." );
		}
	}

	public function assertArrayHasKey( $key, $array, $message = '' ) {
		$this->assertions_count++;
		if ( ! is_array( $array ) || ! array_key_exists( $key, $array ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that array contains key '$key'." );
		}
	}

	public function assertArrayNotHasKey( $key, $array, $message = '' ) {
		$this->assertions_count++;
		if ( is_array( $array ) && array_key_exists( $key, $array ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that array does not contain key '$key'." );
		}
	}

	public function assertStringContainsString( $needle, $haystack, $message = '' ) {
		$this->assertions_count++;
		if ( false === strpos( (string) $haystack, (string) $needle ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that '$haystack' contains '$needle'." );
		}
	}

	public function assertStringNotContainsString( $needle, $haystack, $message = '' ) {
		$this->assertions_count++;
		if ( false !== strpos( (string) $haystack, (string) $needle ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that '$haystack' does not contain '$needle'." );
		}
	}

	public function assertFileExists( $filename, $message = '' ) {
		$this->assertions_count++;
		if ( ! file_exists( $filename ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that file '$filename' exists." );
		}
	}

	public function assertFileDoesNotExist( $filename, $message = '' ) {
		$this->assertions_count++;
		if ( file_exists( $filename ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that file '$filename' does not exist." );
		}
	}

	public function assertStringStartsWith( $prefix, $string, $message = '' ) {
		$this->assertions_count++;
		if ( 0 !== strpos( (string) $string, (string) $prefix ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that '$string' starts with '$prefix'." );
		}
	}

	public function assertStringEndsWith( $suffix, $string, $message = '' ) {
		$this->assertions_count++;
		$str = (string) $string;
		$suf = (string) $suffix;
		if ( substr( $str, -strlen( $suf ) ) !== $suf ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that '$str' ends with '$suf'." );
		}
	}

	public function assertMatchesRegularExpression( $pattern, $string, $message = '' ) {
		$this->assertions_count++;
		if ( ! preg_match( $pattern, (string) $string ) ) {
			throw new \AssertionError( $message ? $message : "Failed asserting that '$string' matches regex '$pattern'." );
		}
	}

	public function fail( $message = '' ) {
		throw new \AssertionError( $message ? $message : 'Test failed explicitly.' );
	}
}
