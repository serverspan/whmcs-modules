<?php

declare(strict_types=1);

use ServerSpan\WHMCS\RevenueInspector\Audit;

require __DIR__ . '/../modules/addons/serverspanrevenueinspector/lib/Audit.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function inspect(array $values): array
{
    return Audit::inspect((object) ($values + [
        'kind' => 'Service', 'amount' => '7.50', 'billingcycle' => 'Monthly',
        'promoid' => 0, 'configured' => 0, 'qty' => 1, 'monthly' => '10.00',
        'nextduedate' => '2026-01-01',
    ]), '2026-01-01', 25);
}

check(inspect([]) === [['Large shortfall'], 750, 1000, 54000, 18000], 'boundary');
foreach (Audit::MONTHS as $cycle => $months) {
    $column = strtolower(str_replace('-', '', $cycle));
    $result = inspect(['billingcycle' => $cycle, 'amount' => (string) $months, $column => (string) ($months * 2)]);
    check($result[3] === 7200 && $result[4] === 7200, $cycle);
}
foreach (['promoid' => 1, 'configured' => 1, 'qty' => 2] as $key => $value) {
    check(inspect([$key => $value])[2] === null, $key);
}
check(inspect(['monthly' => '-1.00'])[4] === 0, 'disabled');
check(inspect(['amount' => '12'])[4] === 0, 'above');
check(inspect(['billingcycle' => 'One Time']) === [], 'non-recurring');
check(inspect(['amount' => '0'])[4] === 72000, 'zero counted once');
check(inspect(['kind' => 'Addon','amount' => '0','nextduedate' => '2025-12-31'])[0]
    === ['Zero recurring fee', 'Past service due date'], 'addon');
check(inspect(['amount' => '10','nextduedate' => '0000-00-00'])[0] === [], 'no date');
check(Audit::cents('0.0100') === 1, 'precision');
echo "Revenue Inspector tests passed\n";
