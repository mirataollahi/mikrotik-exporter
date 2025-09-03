<?php

namespace App\Format;

class PrometheusFormatter
{
    /**
     * Convert metrics array to Prometheus text format.
     *
     * @param array $metrics
     * @param string $prefix Optional prefix for metric names (default: 'mikrotik')
     * @return string
     */
    public static function make(array $metrics, string $prefix = 'mikrotik'): string
    {
        $lines = [];

        $flatten = function (array $array, array $labels = [], string $path = '') use (&$flatten, &$lines, $prefix) {
            foreach ($array as $key => $value) {
                $metricKey = $path === '' ? $key : $path . '_' . $key;

                if (is_array($value)) {
                    // recurse deeper
                    $flatten($value, array_merge($labels, ['scope' => (string)$key]), $metricKey);
                } else {
                    if ($value === null || $value === '') {
                        continue;
                    }

                    $name = strtolower($prefix . '_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $metricKey));

                    // convert booleans to 0/1
                    if (is_bool($value)) {
                        $value = $value ? 1 : 0;
                    }

                    // strings become labels, not metric values
                    if (!is_numeric($value)) {
                        $lines[] = sprintf('%s{value="%s"} 1', $name, addslashes((string)$value));
                    } else {
                        $labelString = '';
                        if (!empty($labels)) {
                            $pairs = [];
                            foreach ($labels as $lk => $lv) {
                                $pairs[] = sprintf('%s="%s"', $lk, addslashes($lv));
                            }
                            $labelString = '{' . implode(',', $pairs) . '}';
                        }
                        $lines[] = sprintf('%s%s %s', $name, $labelString, $value);
                    }
                }
            }
        };
        $flatten($metrics);
        return implode("\n", $lines) . "\n";
    }
}
