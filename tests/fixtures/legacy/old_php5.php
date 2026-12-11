<?php
// Made-up code in the style of a PHP 5 project. It is only used by the tests.

class Invoice
{
    public function Invoice($total)
    {
        $this->total = $total;
    }
}

function find_lines($text)
{
    if (ereg('^[0-9]+', $text)) {
        return mysql_query('SELECT 1');
    }
    return array();
}
