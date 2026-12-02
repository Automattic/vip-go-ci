<?php
/**
 * WPScan API related functions for vip-go-ci.
 *
 * @package Automattic/vip-go-ci
 */

declare(strict_types=1);

/**
 * Call WPScan API for the plugin or theme slug specified. Return the results.
 *
 * @param string $wpscan_slug         Plugin or theme slug.
 * @param string $wpscan_type         Type of scan, plugin or theme
 *                                    -- use VIPGOCI_ADDON_PLUGIN or VIPGOCI_ADDON_THEME defines.
 * @param string $wpscan_access_token WPScan access token to use.
 *
 * @return null|array Results from WPScan API as array on success, null on failure.
 */
function vipgoci_wpscan_do_scan_via_api(
	string $wpscan_slug,
	string $wpscan_type,
	string $wpscan_access_token,
) :null|array {
	/*
	 * Construct WPScan API URL
	 */
	$wpscan_complete_url = VIPGOCI_WPSCAN_API_BASE_URL;

	if ( VIPGOCI_ADDON_PLUGIN === $wpscan_type ) {
		$wpscan_complete_url .= '/plugins';
	} elseif ( VIPGOCI_ADDON_THEME === $wpscan_type ) {
		$wpscan_complete_url .= '/themes';
	} else {
		vipgoci_sysexit(
			'Incorrect usage of $wpscan_type parameter in ' . __FUNCTION__,
			array(),
			VIPGOCI_EXIT_INTERNAL_ERROR
		);
	}

	$wpscan_complete_url .= '/' . rawurlencode( $wpscan_slug );

	/*
	 * Call WPScan API.
	 */
	vipgoci_log(
		'Calling WPScan API for slug',
		array(
			'wpscan_slug'         => $wpscan_slug,
			'wpscan_type'         => $wpscan_type,
			'wpscan_complete_url' => $wpscan_complete_url,
		),
		0
	);

	$wpscan_report_json = vipgoci_http_api_fetch_url(
		$wpscan_complete_url,
		array(
			'wpscan_token' => $wpscan_access_token,
		),
	);

	vipgoci_log(
		'WScan API returned data',
		array(
			'wpscan_slug'                => $wpscan_slug,
			'wpscan_type'                => $wpscan_type,
			'wpscan_complete_url'        => $wpscan_complete_url,
			'wpscan_report_json_preview' => vipgoci_preview_string( $wpscan_report_json ),
		),
		0
	);

	if ( null !== $wpscan_report_json ) {
		$wpscan_report = json_decode(
			$wpscan_report_json,
			true
		);
	} else {
		$wpscan_report = null;
	}

	/*
	 * Return information collected, or error.
	 */
	$log_detail = array(
		'wpscan_slug'         => $wpscan_slug,
		'wpscan_type'         => $wpscan_type,
		'wpscan_complete_url' => $wpscan_complete_url,
		'wpscan_report_json'  => $wpscan_report_json,
		'wpscan_report'       => $wpscan_report,
	);

	if ( null === $wpscan_report ) {
		vipgoci_log(
			'WPscan API returned with error',
			$log_detail,
			0,
			true // Log to IRC.
		);

		return null;
	} elseif (
		// Check if all expected keys exist.
		( ! isset( $wpscan_report[ $wpscan_slug ]['friendly_name'] ) ) ||
		( ! isset( $wpscan_report[ $wpscan_slug ]['latest_version'] ) ) ||
		( ! isset( $wpscan_report[ $wpscan_slug ]['last_updated'] ) ) ||
		( ! is_array( $wpscan_report[ $wpscan_slug ]['vulnerabilities'] ?? null ) )
	) {
		vipgoci_log(
			'WPscan API returned unexpected data',
			$log_detail,
			0,
			true // Log to IRC.
		);

		return null;
	} else {
		return $wpscan_report;
	}
}

/**
 * Keep only vulnerabilities with an affected range covering the installed version.
 *
 * @param string $wpscan_slug    Plugin or theme slug.
 * @param string $version_number Version number of the plugin to use as baseline.
 * @param array  $wpscan_results WPScan API results array.
 *
 * @return null|array WPScan results with only vulnerabilities affecting the installed version, or null on failure.
 */
function vipgoci_wpscan_filter_fixed_vulnerabilities(
	string $wpscan_slug,
	string $version_number,
	array $wpscan_results
) :null|array {
	if ( ! is_array( $wpscan_results[ $wpscan_slug ]['vulnerabilities'] ?? null ) ) {
		return null;
	}

	$affected_vulnerabilities = array();
	foreach ( $wpscan_results[ $wpscan_slug ]['vulnerabilities'] as $vulnerability ) {
		if ( ! is_array( $vulnerability ) || ! is_array( $vulnerability['affected_versions'] ?? null ) ) {
			continue;
		}

		foreach ( $vulnerability['affected_versions'] as $range ) {
			if ( ! is_array( $range ) || ! array_key_exists( 'fixed_in', $range ) ) {
				continue;
			}

			$introduced_in = $range['introduced_in'] ?? null;
			$fixed_in      = $range['fixed_in'];

			if ( null !== $introduced_in && ( ! is_string( $introduced_in ) || '' === $introduced_in ) ) {
				continue;
			}

			if ( null !== $fixed_in && ( ! is_string( $fixed_in ) || '' === $fixed_in ) ) {
				continue;
			}

			if ( null !== $introduced_in && version_compare( $version_number, $introduced_in, '<' ) ) {
				continue;
			}

			if ( null !== $fixed_in && version_compare( $version_number, $fixed_in, '>=' ) ) {
				continue;
			}

			$affected_vulnerabilities[] = $vulnerability;
			break;
		}
	}

	$wpscan_results[ $wpscan_slug ]['vulnerabilities'] = $affected_vulnerabilities;

	return $wpscan_results;
}

