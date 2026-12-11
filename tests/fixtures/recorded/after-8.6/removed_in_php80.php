<?php
// Made-up code that uses features removed in PHP 8.0. It is only used by the tests.

function cart_items($cart)
{
    $out = array();
    while (list($key, $value) = each($cart)) {
        $out[] = $key . '=' . $value;
    }
    $first = $cart[0];
    $sorter = create_function('$a, $b', 'return $a - $b;');
    $price = (float) '9.5';
    $check = is_float($price);
    $label = ($price > 10 ? 'big' : $price > 5) ? 'medium' : 'small';
    $joined = implode(',', $out);
    $empty = (unset) $first;
    return money_format('%i', $price) . $label . $joined;
}
