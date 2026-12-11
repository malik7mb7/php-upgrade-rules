<?php
// Made-up code that uses features deprecated in PHP 8.1 to 8.3. It is only used by the tests.

class Report
{
    public function title($name)
    {
        $clean = filter_var($name, FILTER_SANITIZE_STRING);
        $when = strftime('%Y-%m-%d');
        $hello = "Hello {$clean} on {$when}";
        return utf8_encode($hello) . self::class;
    }
}
