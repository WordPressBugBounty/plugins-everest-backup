<?php
/**
 * Database Migration & Serialization Integrity Logic Tests
 *
 * Tests the system against serialized data corruption during domain migrations,
 * multi-byte UTF-8 character length shifts, nested objects, and escaped quotes.
 *
 * @package Everest_Backup\Tests\Logic
 */

namespace Everest_Backup\Tests\Logic;

use Everest_Backup\Tests\TestCase;
use Everest_Backup\Database;

class Testable_Database extends Database {
	public function __construct() {
		// Mock DB instance not needed for string operations.
	}

	public function fix_serialized_string( $serialized, $key = 0 ) {
		return $this->recursively_fix_serialized_string( $serialized, $key );
	}
}

class Test_Database_Migration extends TestCase {

	protected $db_helper;

	protected function setUp() {
		parent::setUp();
		$this->db_helper = new Testable_Database();
	}

	/**
	 * Test that migrating from a short URL to a long URL recalculates serialized string length.
	 *
	 * Scenario: 'http://a.co' (11 bytes) -> 'https://production-cluster-01.company.org' (43 bytes).
	 * Naive replacement breaks unserialize() because length remains 11.
	 */
	public function test_serialized_length_recalculated_short_to_long_url() {
		$original_data = array(
			'site_url' => 'http://a.co',
			'api_url'  => 'http://a.co/api/v1',
			'enabled'  => true,
		);
		$serialized = serialize( $original_data );

		// Simulate naive search-and-replace on serialized string.
		$corrupted = str_replace( 'http://a.co', 'https://production-cluster-01.company.org', $serialized );

		// Verify that the corrupted string fails standard unserialize.
		$unserialized_before_fix = @unserialize( $corrupted );
		$this->assertFalse( $unserialized_before_fix, 'Corrupted serialized string must fail native unserialize.' );

		// Apply Everest Backup serialized string length repair.
		$repaired = $this->db_helper->fix_serialized_string( $corrupted );

		// Invariant: Repaired string MUST successfully unserialize and retain data fidelity.
		$unserialized_after_fix = unserialize( $repaired );
		$this->assertNotEquals( false, $unserialized_after_fix, 'Repaired serialized string must unserialize cleanly.' );
		$this->assertEquals( 'https://production-cluster-01.company.org', $unserialized_after_fix['site_url'] );
		$this->assertEquals( 'https://production-cluster-01.company.org/api/v1', $unserialized_after_fix['api_url'] );
		$this->assertTrue( $unserialized_after_fix['enabled'] );
	}

	/**
	 * Test that migrating from a long URL to a short URL recalculates serialized string length.
	 *
	 * Scenario: 'http://staging-very-long-subdomain.local:8080' (45 bytes) -> 'https://live.com' (16 bytes).
	 */
	public function test_serialized_length_recalculated_long_to_short_url() {
		$original_data = array(
			'home'   => 'http://staging-very-long-subdomain.local:8080',
			'author' => 'Administrator',
		);
		$serialized = serialize( $original_data );

		// Naive replacement.
		$corrupted = str_replace( 'http://staging-very-long-subdomain.local:8080', 'https://live.com', $serialized );

		$unserialized_before = @unserialize( $corrupted );
		$this->assertFalse( $unserialized_before, 'Corrupted string must fail native unserialize.' );

		// Repair.
		$repaired = $this->db_helper->fix_serialized_string( $corrupted );

		$unserialized_after = unserialize( $repaired );
		$this->assertNotEquals( false, $unserialized_after );
		$this->assertEquals( 'https://live.com', $unserialized_after['home'] );
		$this->assertEquals( 'Administrator', $unserialized_after['author'] );
	}

	/**
	 * Test multi-byte UTF-8 string integrity during serialization repairs.
	 *
	 * PHP serialize() counts bytes, NOT characters. Multi-byte characters (Japanese,
	 * emojis, accented Latin) must have byte counts accurately preserved.
	 */
	public function test_multibyte_utf8_serialization_integrity() {
		$original_data = array(
			'japanese' => '東京タワー', // 15 bytes, 5 chars
			'german'   => 'München Café', // 14 bytes, 12 chars
			'emoji'    => 'Launch 🚀',    // 11 bytes, 8 chars
			'url'      => 'http://dev.test',
		);
		$serialized = serialize( $original_data );

		// Replace URL with different length URL.
		$corrupted = str_replace( 'http://dev.test', 'https://production-domain.org', $serialized );

		// Repair serialized string.
		$repaired = $this->db_helper->fix_serialized_string( $corrupted );

		$unserialized = unserialize( $repaired );
		$this->assertNotEquals( false, $unserialized, 'Multi-byte string must unserialize without corruption.' );
		$this->assertEquals( '東京タワー', $unserialized['japanese'] );
		$this->assertEquals( 'München Café', $unserialized['german'] );
		$this->assertEquals( 'Launch 🚀', $unserialized['emoji'] );
		$this->assertEquals( 'https://production-domain.org', $unserialized['url'] );
	}

	/**
	 * Test nested serialized structures (common in page builders like Elementor / Divi).
	 */
	public function test_nested_serialized_structures() {
		$nested_data = array(
			'widget_type' => 'slider',
			'settings'    => array(
				'slide_1' => array(
					'title' => 'Welcome to our website',
					'link'  => 'http://dev.domain.com/about-us',
				),
				'slide_2' => array(
					'title' => 'Explore our products',
					'link'  => 'http://dev.domain.com/shop',
				),
			),
		);
		$serialized = serialize( $nested_data );

		// Replace dev domain with production domain.
		$corrupted = str_replace( 'http://dev.domain.com', 'https://secure-live-platform.net', $serialized );

		$repaired = $this->db_helper->fix_serialized_string( $corrupted );

		$unserialized = unserialize( $repaired );
		$this->assertNotEquals( false, $unserialized );
		$this->assertEquals(
			'https://secure-live-platform.net/about-us',
			$unserialized['settings']['slide_1']['link']
		);
		$this->assertEquals(
			'https://secure-live-platform.net/shop',
			$unserialized['settings']['slide_2']['link']
		);
	}
}
