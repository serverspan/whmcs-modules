<?php

declare(strict_types=1);

use ServerSpan\Cycle\Terms;
use ServerSpan\Cycle\Switcher;

define('WHMCS', true);
$base = __DIR__ . '/../modules/addons/serverspancycle';
require $base . '/serverspancycle.php';

function check(bool $valid, string $test): void
{
    if (!$valid) {
        throw new RuntimeException($test);
    }
}

function add_hook($name, $priority, $callback): void
{
    check($name === 'ClientAreaProductDetailsOutput', 'event');
    check(str_contains($callback(['service' => (object) ['id' => 118]]), 'service=118"'), 'service link');
    check($callback([]) === '', 'no service');
}

require $base . '/hooks.php';

$s = (object) [
    'packageid' => 4, 'domainstatus' => 'Active', 'regdate' => '2025-01-01',
    'nextduedate' => '2026-03-01', 'nextinvoicedate' => '2026-03-01',
    'billingcycle' => 'Monthly', 'amount' => '9.99', 'promoid' => 0, 'subscriptionid' => '',
];
$rates = (object) ['monthly' => '9.99', 'annually' => '99.99', 'quarterly' => '-1',
    'semiannually' => '60', 'biennially' => '0.00', 'triennially' => '299.99'];
$config = ['products' => '1, 4'];
check(Terms::eligible($s, $config, '2026-02-01'), 'eligible');
check(!Terms::eligible($s, [], '2026-02-01'), 'disabled by default');
foreach (['packageid' => 44, 'domainstatus' => 'Suspended', 'promoid' => 1, 'subscriptionid' => 'sub',
    'qty' => 2, 'nextinvoicedate' => '2026-04-01', 'regdate' => '2026-01-30', 'amount' => '0'] as $field => $bad) {
    $changed = clone $s;
    $changed->$field = $bad;
    check(!Terms::eligible($changed, $config, '2026-02-01'), $field);
}
$offers = Terms::offers($s, $rates, 'Longer');
check(count($offers) === 3 && $offers['Annually'] === ['price' => '99.99','monthly' => '8.33','saving' => '19.89'], 'rates');
check($offers['Semi-Annually']['saving'] === '', 'no fake savings');
check(Terms::offers($s, $rates, 'Shorter') === [], 'monthly shortest');
$s->billingcycle = 'Annually';
check(!Terms::offers($s, $rates, 'Both'), 'custom price');
$s->amount = '99.99';
check(count(Terms::offers($s, $rates, 'Shorter')) === 2, 'annual to shorter');
check(Terms::cents('0.009') === -1 && Terms::cents('0.0100') === 1, 'decimal validation');
$_SERVER['REQUEST_METHOD'] = 'GET';
$csrf = serverspancycle_nonce('test');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['ssc'] = $csrf;
check(serverspancycle_nonce('test') === $csrf, 'csrf');
try {
    serverspancycle_nonce('other');
    throw new LogicException('cross-scope token accepted');
} catch (RuntimeException $e) {
    check($e->getMessage() === Switcher::BLOCKED, 'wrong rejection');
}
echo "Billing Cycle Switcher checks passed\n";
require __DIR__ . '/workflow.php';
