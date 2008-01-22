<?php
class BidzMoney
{
    public static function parseZar($amount)
    {
        if (!is_string($amount)) {
            throw new InvalidArgumentException('The amount must be entered as text.');
        }

        $amount = trim($amount);
        if (!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException('Enter a rand amount with no more than two decimal places.');
        }

        $parts = explode('.', $amount, 2);
        $whole = ltrim($parts[0], '0');
        if ($whole == '') {
            $whole = '0';
        }
        $fraction = isset($parts[1]) ? str_pad($parts[1], 2, '0', STR_PAD_RIGHT) : '00';
        $cents = ltrim($whole . $fraction, '0');
        if ($cents == '') {
            $cents = '0';
        }

        self::assertIntegerRange($cents);
        return $cents;
    }

    public static function formatZar($cents)
    {
        if (is_int($cents)) {
            $digits = (string) $cents;
        } elseif (is_string($cents)) {
            $digits = $cents;
        } else {
            throw new InvalidArgumentException('The amount must be an integer number of cents.');
        }

        if (!preg_match('/^[0-9]+$/D', $digits)) {
            throw new InvalidArgumentException('The amount must be a non-negative integer number of cents.');
        }

        $digits = ltrim($digits, '0');
        if ($digits == '') {
            $digits = '0';
        }
        self::assertIntegerRange($digits);
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -2);
        $fraction = substr($digits, -2);
        $groups = array();

        while (strlen($whole) > 3) {
            array_unshift($groups, substr($whole, -3));
            $whole = substr($whole, 0, -3);
        }
        array_unshift($groups, $whole);

        return 'R ' . implode(',', $groups) . '.' . $fraction;
    }

    private static function assertIntegerRange($digits)
    {
        $maximum = '18446744073709551615';
        if (strlen($digits) > strlen($maximum)
            || (strlen($digits) == strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            throw new InvalidArgumentException('The amount is larger than an unsigned database amount can store.');
        }
    }
}
?>
