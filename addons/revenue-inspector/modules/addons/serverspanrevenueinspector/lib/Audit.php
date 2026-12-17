<?php

declare(strict_types=1);

namespace ServerSpan\WHMCS\RevenueInspector;

final class Audit
{
    public const MONTHS = [
        'Monthly' => 1, 'Quarterly' => 3, 'Semi-Annually' => 6,
        'Annually' => 12, 'Biennially' => 24, 'Triennially' => 36,
    ];

    public static function cents(string $value): int
    {
        if (!preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,2})0*)?$/D', $value, $m)) {
            throw new \UnexpectedValueException('Invalid amount');
        }
        $amount = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');
        return $m[1] === '-' ? -$amount : $amount;
    }

    public static function inspect(object $row, string $today, int $threshold): array
    {
        $months = self::MONTHS[$row->billingcycle] ?? null;
        if (!$months) {
            return [];
        }
        $amount = self::cents((string) $row->amount);
        $flags = [];
        $price = null;
        $gap = 0;
        if ($amount === 0) {
            $flags[] = 'Zero recurring fee';
        } elseif ($amount < 0) {
            $flags[] = 'Negative fee';
        }
        if ($row->nextduedate && $row->nextduedate !== '0000-00-00' && $row->nextduedate < $today) {
            $flags[] = 'Past service due date';
        }
        if ($row->kind === 'Service' && $amount >= 0) {
            $key = strtolower(str_replace('-', '', $row->billingcycle));
            if ($row->promoid || $row->configured || (int) $row->qty !== 1) {
                $flags[] = 'Custom pricing skipped';
            } elseif (!isset($row->$key) || self::cents((string) $row->$key) < 0) {
                $flags[] = 'No catalogue rate';
            } else {
                $price = self::cents((string) $row->$key);
                $gap = max(0, $price - $amount);
                if ($gap > 0) {
                    $flags[] = $gap * 100 >= $price * $threshold ? 'Large shortfall' : 'Below catalogue';
                } elseif ($amount > $price) {
                    $flags[] = 'Above catalogue';
                }
            }
        }
        // 72 divides evenly by every supported cycle. Round only after summing.
        $factor = intdiv(72, $months);
        return [$flags, $amount, $price, $amount * $factor, $gap * $factor];
    }
}
