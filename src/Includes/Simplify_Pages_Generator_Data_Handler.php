<?php
namespace SimplifyPagesGenerator\Includes;

use Twig\Compiler;
use Twig\Environment;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles data retrieval from various sources for Simplify Pages Generator.
 *
 * @package    Simplify_Pages_Generator
 * @subpackage Simplify_Pages_Generator/includes
 */
class Simplify_Pages_Generator_Data_Handler {

    /**
     * Retrieves data from the specified source (CSV or Google Sheet).
     *
     * @param array $set The settings array for the current virtual page set.
     * @param int   $set_id The ID of the current set, used for caching.
     * @param int|null $limit The number of data rows to retrieve (null for all).
     * @return array The retrieved data as an array of associative arrays.
     */
    public function get_source_data_for_set($set, $set_id, $limit = null) {
        // If we only need a few rows, the cache duration can be shorter.
        $transient_name = 'spg_data_cache_' . $set_id . ($limit ? '_limit_' . $limit : '');
        
        $cached_data = get_transient($transient_name);
        if (false !== $cached_data) {
            return $cached_data;
        }

        $source_type = isset($set['source_type']) ? $set['source_type'] : null;
        $data = [];

        if ($source_type === 'csv') {
            // Read the uploaded CSV straight from disk. Fetching our own upload
            // over HTTP is slower and breaks on hosts with self-signed certs or
            // blocked loopback requests.
            $csv_attachment_id = isset($set['csv_attachment_id']) ? intval($set['csv_attachment_id']) : 0;
            if ($csv_attachment_id) {
                $file_path = get_attached_file($csv_attachment_id);
                if ($file_path && file_exists($file_path)) {
                    $data = $this->parse_csv_string(file_get_contents($file_path), $limit);
                } else {
                    // Fallback: fetch via URL if the local file is unavailable.
                    $url = wp_get_attachment_url($csv_attachment_id);
                    if ($url && filter_var($url, FILTER_VALIDATE_URL)) {
                        $response = wp_remote_get($url, array('timeout' => 30));
                        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                            $data = $this->parse_csv_string(wp_remote_retrieve_body($response), $limit);
                        }
                    }
                }
            }
        } elseif ($source_type === 'gsheet') {
            $url = null;
            $gsheet_url = isset($set['gsheet_url']) ? $set['gsheet_url'] : null;
            if ($gsheet_url) {
                if (strpos((string) $gsheet_url, '/export?format=csv') === false) {
                    preg_match('/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', (string) $gsheet_url, $matches);
                    if (isset($matches[1])) {
                        $sheet_id = $matches[1];
                        $export_url = 'https://docs.google.com/spreadsheets/d/' . $sheet_id . '/export?format=csv';
                        if (preg_match('/[#&]gid=([0-9]+)/', (string) $gsheet_url, $gid_matches)) {
                            $export_url .= '&gid=' . $gid_matches[1];
                        }
                        $url = $export_url;
                    }
                } else {
                    $url = $gsheet_url;
                }
            }

            if ($url && filter_var($url, FILTER_VALIDATE_URL)) {
                $response = wp_remote_get($url, array('timeout' => 30));
                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                    $data = $this->parse_csv_string(wp_remote_retrieve_body($response), $limit);
                }
            }
        }

        $sync_frequency = isset($set['sync_frequency']) ? $set['sync_frequency'] : 'live';
        $expiration = ($sync_frequency === 'live' && $limit === null) ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS; // Cache full data longer

        // An empty result is far more often a failed fetch (network blip, moved
        // sheet, revoked sharing) than a genuinely empty source. Caching that
        // for the full duration would 404 every virtual page in the set until
        // it expired, so retry sooner instead.
        if (empty($data)) {
            $expiration = 2 * MINUTE_IN_SECONDS;
        }

        set_transient($transient_name, $data, $expiration);

        return $data;
    }

    /**
     * Parse a CSV string into an array of associative rows.
     *
     * Uses a real CSV stream parser (fgetcsv) so quoted fields containing
     * commas or embedded line breaks are handled correctly, and strips a
     * leading UTF-8 BOM so the first column header/key is not corrupted
     * (a BOM would otherwise turn "slug" into "\xEF\xBB\xBFslug" and break
     * every {{spg_slug}} placeholder for the first column).
     *
     * @param string   $csv_data Raw CSV content.
     * @param int|null $limit    Max data rows to return (null = all).
     * @return array
     */
    private function parse_csv_string($csv_data, $limit = null) {
        $data = [];
        if (!is_string($csv_data) || $csv_data === '') {
            return $data;
        }

        // Strip a leading UTF-8 BOM if present.
        $csv_data = preg_replace('/^\xEF\xBB\xBF/', '', $csv_data);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return $data;
        }
        fwrite($handle, $csv_data);
        rewind($handle);

        $header = fgetcsv($handle);
        if (is_array($header)) {
            $header = array_map(function ($h) {
                return is_string($h) ? trim($h) : $h;
            }, $header);
            $col_count = count($header);
            $row_count = 0;

            while (($row_data = fgetcsv($handle)) !== false) {
                // Skip empty lines produced by trailing newlines.
                if ($row_data === [null] || (count($row_data) === 1 && trim((string) $row_data[0]) === '')) {
                    continue;
                }
                // Pad short rows and drop overflow columns rather than skipping
                // the row: a single ragged line (a stray comma, a missing
                // trailing field) would otherwise silently remove that page.
                if (count($row_data) !== $col_count) {
                    $row_data = array_slice(array_pad($row_data, $col_count, ''), 0, $col_count);
                }

                $data[] = array_combine($header, $row_data);
                $row_count++;
                if ($limit !== null && $row_count >= $limit) {
                    break;
                }
            }
        }
        fclose($handle);

        return $data;
    }

    /**
     * Gets the data for the currently viewed virtual page.
     *
     * @return array|null The data for the current page, or null if not on a virtual page.
     */
    public function get_current_page_data() {
        global $wp_query;

        if (isset($wp_query->spg_is_virtual_page) && $wp_query->spg_is_virtual_page) {
            return $wp_query->spg_virtual_page_data;
        }

        return null;
    }
}