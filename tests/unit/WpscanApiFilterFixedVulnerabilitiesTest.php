<?php
/**
 * Test vipgoci_wpscan_filter_fixed_vulnerabilities() function.
 *
 * @package Automattic/vip-go-ci
 */

declare(strict_types=1);

namespace Vipgoci\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Class that implements the testing.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
#[CoversFunction( 'vipgoci_wpscan_filter_fixed_vulnerabilities' )]
final class WpscanApiFilterFixedVulnerabilitiesTest extends TestCase {
	/**
	 * Setup function. Require file.
	 *
	 * @return void
	 */
	protected function setUp() :void {
		require_once __DIR__ . '/../../wpscan-api.php';
	}

	/**
	 * Test common usage of the function.
	 *
	 * @return void
	 */
	public function testFilterFixedVulnerabilitiesCommonUsage(): void {
		// Unfiltered results.
		$results_unfiltered = array(
			'my-plugin' => array(
				'vulnerabilities' => array(
					array(
						'id'             => 'test-124',
						'title'          => 'My plugin <= 0.9.8',
						'created_at'     => '2018-01-01T01:01:01.000Z',
						'updated_at'     => '2018-01-01T01:01:01.000Z',
						'published_date' => '2018-01-01T01:01:01.000Z',
						'description'    => 'Description string',
						'poc'            => '',
						'vuln_type'      => 'XSS',
						'references'     => array(),
						'cvss'           => '',
						'affected_versions' => array( array( 'fixed_in' => '0.9.9' ) ),
					),
					array(
						'id'             => 'test-125',
						'title'          => 'My plugin <= 0.9.9',
						'created_at'     => '2018-02-01T01:01:01.000Z',
						'updated_at'     => '2018-02-01T01:01:01.000Z',
						'published_date' => '2018-02-01T01:01:01.000Z',
						'description'    => 'Description string',
						'poc'            => '',
						'vuln_type'      => 'XSS',
						'references'     => array(),
						'cvss'           => '',
						'affected_versions' => array( array( 'fixed_in' => '1.0.0' ) ),
					),
					array(
						'id'             => 'test-200',
						'title'          => 'My plugin <= 1.1.0',
						'created_at'     => '2019-01-01T01:01:01.000Z',
						'updated_at'     => '2019-01-01T01:01:01.000Z',
						'published_date' => '2019-01-01T01:01:01.000Z',
						'description'    => 'Description string 2',
						'poc'            => '',
						'vuln_type'      => 'XSS',
						'references'     => array(),
						'cvss'           => '',
						'affected_versions' => array( array( 'fixed_in' => '1.1.1' ) ),
					),
				),
			),
		);

		// Expected results after filtering.
		$results_expected = array(
			'my-plugin' => array(
				'vulnerabilities' => array(
					array(
						'id'             => 'test-200',
						'title'          => 'My plugin <= 1.1.0',
						'created_at'     => '2019-01-01T01:01:01.000Z',
						'updated_at'     => '2019-01-01T01:01:01.000Z',
						'published_date' => '2019-01-01T01:01:01.000Z',
						'description'    => 'Description string 2',
						'poc'            => '',
						'vuln_type'      => 'XSS',
						'references'     => array(),
						'cvss'           => '',
						'affected_versions' => array( array( 'fixed_in' => '1.1.1' ) ),
					),
				),
			),
		);

		// Filter results.
		$results_filtered = vipgoci_wpscan_filter_fixed_vulnerabilities(
			'my-plugin',
			'1.0.0',
			$results_unfiltered
		);

		// Assert if the results are same as the expected ones.
		$this->assertSame(
			$results_expected,
			$results_filtered
		);
	}

	/**
	 * Keep unfixed advisories while filtering fixes at or before the installed version.
	 *
	 * @return void
	 */
	public function testRetainsUnfixedVulnerabilitiesAlongsideFutureFixes(): void {
		$results = array(
			'my-plugin' => array(
				'vulnerabilities' => array(
					array( 'id' => 'unfixed', 'affected_versions' => array( array( 'fixed_in' => null ) ) ),
					array( 'id' => 'fixed-before', 'affected_versions' => array( array( 'fixed_in' => '0.9.9' ) ) ),
					array( 'id' => 'fixed-at', 'affected_versions' => array( array( 'fixed_in' => '1.0.0' ) ) ),
					array( 'id' => 'fixed-later', 'affected_versions' => array( array( 'fixed_in' => '1.1.0' ) ) ),
					array( 'id' => 'missing-ranges' ),
					null,
					'invalid advisory',
					42,
				),
			),
		);

		$this->assertSame(
			array(
				'my-plugin' => array(
					'vulnerabilities'   => array(
						array( 'id' => 'unfixed', 'affected_versions' => array( array( 'fixed_in' => null ) ) ),
						array( 'id' => 'fixed-later', 'affected_versions' => array( array( 'fixed_in' => '1.1.0' ) ) ),
					),
				),
			),
			vipgoci_wpscan_filter_fixed_vulnerabilities( 'my-plugin', '1.0.0', $results )
		);
	}

	/**
	 * The same advisory can have separate fixes for different product lines.
	 */
	#[DataProvider( 'backportedFixCases' )]
	public function testFiltersBackportedFixes( string $version, array $expected_ids ): void {
		$report = array(
			'my-plugin' => array(
				'vulnerabilities' => array(
					array(
						'id'                => 'backported-advisory',
						'affected_versions' => array(
							array( 'introduced_in' => '3.0.0', 'fixed_in' => '5.4.5' ),
							array( 'introduced_in' => '11.3.0', 'fixed_in' => '13.0.4' ),
							array( 'introduced_in' => '15.1.0', 'fixed_in' => '17.0.6' ),
							array( 'introduced_in' => '20.0.0', 'fixed_in' => '20.2.8' ),
							array( 'introduced_in' => '25.0.0', 'fixed_in' => '26.0.3' ),
							array( 'introduced_in' => '32.0.0', 'fixed_in' => '32.0.8' ),
							array( 'introduced_in' => '35.0.0', 'fixed_in' => '35.0.7' ),
						),
					),
				),
			),
		);

		$filtered = vipgoci_wpscan_filter_fixed_vulnerabilities( 'my-plugin', $version, $report );

		$this->assertSame( $expected_ids, array_column( $filtered['my-plugin']['vulnerabilities'], 'id' ) );
	}

	/**
	 * Installed versions around and between the affected ranges.
	 */
	public static function backportedFixCases(): array {
		return array(
			'before first affected version' => array( '2.9.9', array() ),
			'introduced version'            => array( '25.0.0', array( 'backported-advisory' ) ),
			'affected by a later range'     => array( '26.0.0', array( 'backported-advisory' ) ),
			'fixed version'                 => array( '26.0.3', array() ),
			'between product lines'         => array( '26.4.0', array() ),
		);
	}

	/**
	 * Unusable range data must neither match nor mask a later valid range.
	 */
	public function testSkipsMalformedRanges(): void {
		$results = array(
			'my-plugin' => array(
				'vulnerabilities' => array(
					array( 'id' => 'malformed-list', 'affected_versions' => '2.0.0' ),
					array( 'id' => 'empty-list', 'affected_versions' => array() ),
					array(
						'id'                => 'malformed-ranges',
						'affected_versions' => array(
							null,
							array( 'introduced_in' => '1.0.0' ),
							array( 'introduced_in' => false, 'fixed_in' => '2.0.0' ),
							array( 'fixed_in' => 2 ),
						),
					),
					array(
						'id'                => 'valid-after-malformed',
						'affected_versions' => array(
							'not-a-range',
							array( 'fixed_in' => '2.0.0' ),
						),
					),
				),
			),
		);

		$filtered = vipgoci_wpscan_filter_fixed_vulnerabilities( 'my-plugin', '1.0.0', $results );

		$this->assertSame( array( 'valid-after-malformed' ), array_column( $filtered['my-plugin']['vulnerabilities'], 'id' ) );
	}

	/**
	 * Test invalid usage of the function.
	 *
	 * @return void
	 */
	public function testFilterFixedVulnerabilitiesInvalidUsage(): void {
		// Filter results.
		$results_filtered = vipgoci_wpscan_filter_fixed_vulnerabilities(
			'my-plugin',
			'1.0.0',
			array() // Invalid parameter.
		);

		// Assert if null is returned.
		$this->assertNull(
			$results_filtered
		);
	}
}
