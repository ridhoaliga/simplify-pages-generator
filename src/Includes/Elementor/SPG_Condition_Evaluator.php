<?php
namespace SimplifyPagesGenerator\Includes\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SPG_Condition_Evaluator {

    public function evaluate(array $conditions, string $logic, array $data_row): bool {
        if (empty($conditions)) {
            return true; // No conditions, always show.
        }

        $all_passed = true;
        $any_passed = false;

        foreach ($conditions as $condition) {
            $column = $condition['spg_column_name'] ?? ($condition['column'] ?? null);
            $operator = $condition['spg_condition'] ?? ($condition['condition'] ?? null);
            $expected_value = $condition['spg_value'] ?? ($condition['value'] ?? null);

            if ($column === null || $operator === null) {
                continue; // Skip malformed condition
            }

            $actual_value = $data_row[$column] ?? null;
            $pass = false;

            switch ($operator) {
                case 'has_any_value':
                    $pass = !empty($actual_value);
                    break;
                case 'is_empty':
                    $pass = empty($actual_value);
                    break;
                case 'equals':
                    $pass = ($actual_value == $expected_value);
                    break;
                case 'not_equals':
                    $pass = ($actual_value != $expected_value);
                    break;
                // Compare as strings so a missing column behaves like an empty
                // value. Requiring is_string() made "not contains" fail (and so
                // hide the element) whenever the column was absent from the row.
                case 'contains':
                    $pass = str_contains((string)$actual_value, (string)$expected_value);
                    break;
                case 'not_contains':
                    $pass = !str_contains((string)$actual_value, (string)$expected_value);
                    break;
                case 'greater_than':
                    $pass = is_numeric($actual_value) && is_numeric($expected_value) && (float)$actual_value > (float)$expected_value;
                    break;
                case 'greater_than_or_equals':
                    $pass = is_numeric($actual_value) && is_numeric($expected_value) && (float)$actual_value >= (float)$expected_value;
                    break;
                case 'less_than':
                    $pass = is_numeric($actual_value) && is_numeric($expected_value) && (float)$actual_value < (float)$expected_value;
                    break;
                case 'less_than_or_equals':
                    $pass = is_numeric($actual_value) && is_numeric($expected_value) && (float)$actual_value <= (float)$expected_value;
                    break;
                case 'matches_regex':
                    // preg_match returns false (not 0) on an invalid pattern, so
                    // compare against 1 explicitly. @ suppresses the warning the
                    // admin-authored pattern may raise.
                    $pattern = (string)$expected_value;
                    $pass = $pattern !== '' && @preg_match($pattern, (string)$actual_value) === 1;
                    break;
                default:
                    $pass = false;
            }

            if ($pass) {
                $any_passed = true;
            } else {
                $all_passed = false;
            }
        }

        return ($logic === 'any') ? $any_passed : $all_passed;
    }
}
