<?php
// Made-up code that uses features deprecated in PHP 8.4 to 8.6. It is only used by the tests.

class Exporter
{
    public function export(array $rows, Logger $log = null, $handle = null)
    {
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        $count = (integer) count($rows);
        switch ($count) {
            case 0;
                return 'empty';
        }
        if (is_integer($count) && array_key_exists(null, $rows)) {
            $listing = `ls`;
        }
        define('EXPORT_DONE', true, false);
        $ch = curl_init();
        curl_close($ch);
        trigger_error('stop', E_USER_ERROR);
        return lcg_value();
    }

    public function __debugInfo()
    {
        return null;
    }
}
