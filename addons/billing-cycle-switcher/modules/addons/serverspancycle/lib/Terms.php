<?php

declare(strict_types=1);

namespace ServerSpan\Cycle;

final class Terms
{
    public const MONTHS = [
        'Monthly' => 1, 'Quarterly' => 3, 'Semi-Annually' => 6,
        'Annually' => 12, 'Biennially' => 24, 'Triennially' => 36,
    ];

    public static function cents(mixed $value): int
    {
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2})0*)?$/D', (string) $value, $m)) {
            return -1;
        }
        return 100 * (int) $m[1] + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public static function money(int $value): string
    {
        return number_format($value / 100, 2, '.', '');
    }

    public static function eligible(object $s, array $settings, string $today): bool
    {
        $ids = trim($settings['products'] ?? '');
        return ($ids === '*' || in_array((string) $s->packageid, array_map('trim', explode(',', $ids)), true))
            && $s->domainstatus === 'Active' && isset(self::MONTHS[$s->billingcycle])
            && $s->nextduedate > $today && $s->nextduedate === $s->nextinvoicedate
            && $s->regdate > '0000-00-00'
            && $s->regdate <= date('Y-m-d', strtotime('-' . max(0, (int) ($settings['age'] ?? 30)) . ' days', strtotime($today)))
            && !$s->promoid && !$s->subscriptionid && (int) ($s->qty ?? 1) === 1
            && self::cents($s->amount) > 0;
    }

    public static function offers(object $s, object $rates, string $direction): array
    {
        $current = self::MONTHS[$s->billingcycle] ?? 0;
        $amount = self::cents($s->amount);
        $prices = [];
        foreach (self::MONTHS as $term => $months) {
            $column = strtolower(str_replace('-', '', $term));
            $prices[$term] = self::cents($rates->$column ?? null);
        }
        if (!$current || $amount <= 0 || $prices[$s->billingcycle] !== $amount) {
            return [];
        }
        $offers = [];
        foreach (self::MONTHS as $term => $months) {
            $price = $prices[$term];
            if ($price <= 0 || $current === $months || !in_array($direction, ['Both', $months > $current ? 'Longer' : 'Shorter'], true)) {
                continue;
            }
            $delta = $amount * $months - $price * $current;
            $offers[$term] = [
                'price' => self::money($price),
                'monthly' => self::money((int) round($price / $months)),
                'saving' => $delta >= $current ? self::money(intdiv($delta, $current)) : '',
            ];
        }
        return $offers;
    }
}
