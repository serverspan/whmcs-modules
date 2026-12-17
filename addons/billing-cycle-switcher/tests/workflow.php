<?php

declare(strict_types=1);

// In-memory adapter verifies the request lifecycle without booting WHMCS.
use ServerSpan\Cycle\Switcher;

final class Fixture
{
    public static array $tables;
    private array $items;

    public static function connection(): self
    {
        return new self();
    }

    public static function table(string $name): self
    {
        $q = new self();
        $q->items = self::$tables[$name] ?? [];
        return $q;
    }

    public function transaction(callable $fn): mixed
    {
        $before = serialize(self::$tables);
        try {
            return $fn();
        } catch (Throwable $e) {
            self::$tables = unserialize($before);
            throw $e;
        }
    }

    public function where($key, $op = null, $value = null): self
    {
        if (is_array($key)) {
            foreach ($key as $column => $expected) {
                $this->where($column, $expected);
            }
            return $this;
        }
        $this->items = array_filter($this->items, fn ($r) => $op === '>=' ? $r->$key >= $value : $r->$key == $op);
        return $this;
    }

    public function whereIn($key, $values): self
    {
        $this->items = array_filter($this->items, fn ($r) => in_array($r->$key, $values, true));
        return $this;
    }

    public function whereNotIn($key, $values): self
    {
        $this->items = array_filter($this->items, fn ($r) => !in_array($r->$key, $values, true));
        return $this;
    }

    public function join(...$args): self { return $this; }
    public function lockForUpdate(): self { return $this; }
    public function first(): mixed { return reset($this->items) ?: null; }
    public function exists(): bool { return (bool) $this->items; }
    public function value($key): mixed { return $this->first()->$key; }

    public function insertGetId($fields): int
    {
        $id = count(self::$tables[Switcher::TABLE]) + 1;
        self::$tables[Switcher::TABLE][] = (object) ($fields + ['id' => $id]);
        return $id;
    }

    public function update($fields): void
    {
        foreach ($fields as $key => $value) {
            $this->first()->$key = $value;
        }
    }
}

class_alias(Fixture::class, 'WHMCS\Database\Capsule');

function localAPI($command, $params): array
{
    global $failApi, $sent;
    if ($command === "SendAdminEmail") { return ["result" => "success"]; }
    if ($command === 'SendEmail') {
        $sent++;
    } elseif ($command === 'UpdateClientProduct') {
        $s = Fixture::$tables['tblhosting'][0];
        $s->billingcycle = $params['billingcycle'];
        $s->amount = $params['recurringamount'];
        if ($failApi) {
            return ['result' => 'error'];
        }
    } else {
        throw new LogicException($command);
    }
    return ['result' => 'success'];
}

function blocked(callable $callback): void
{
    try {
        $callback();
        throw new LogicException('Expected refusal');
    } catch (RuntimeException $e) {
        check($e->getMessage() === Switcher::BLOCKED, 'unexpected failure');
    }
}

$sent = 0;
$failApi = false;
$due = date('Y-m-d', strtotime('+2 months'));
$s->billingcycle = 'Monthly';
$s->amount = '9.99';
$s->nextduedate = $s->nextinvoicedate = $due;
Fixture::$tables = [
    Switcher::TABLE => [],
    'tblhosting' => [(object) ((array) $s + ['userid' => 3, 'id' => 7, 'paymentmethod' => 'banktransfer'])],
    'tblusers_clients' => [(object) ['client_id' => 3, 'auth_user_id' => 9, 'owner' => 1]],
    'tblclients' => [(object) ['id' => 3, 'currency' => 1]],
    'tblproducts' => [(object) ['id' => 4, 'name' => 'Starter', 'paytype' => 'recurring']],
    'tblpricing' => [(object) ((array) $rates + ['type' => 'product', 'relid' => 4, 'currency' => 1])],
    'tblcurrencies' => [(object) ['id' => 1, 'code' => 'EUR']],
];
$initial = serialize(Fixture::$tables);
$hash = Switcher::quote($config, 3, 7)['fingerprint'];
$submit = fn () => Switcher::request($config, 3, 9, 7, 'Annually', $hash);
$approve = fn () => Switcher::decide($config, 1, 42, true);
blocked(fn () => Switcher::request($config, 3, 8, 7, 'Annually', $hash));
blocked(fn () => Switcher::quote($config, 4, 7));
Fixture::$tables['tblinvoiceitems as i'] = [(object) ['i.relid' => 7, 'i.type' => 'Hosting', 'v.status' => 'Unpaid']];
blocked($submit);
unset(Fixture::$tables['tblinvoiceitems as i']);
$submit();
blocked($submit);
Fixture::$tables['tblpricing'][0]->annually = '101.00';
blocked($approve);
Fixture::$tables['tblpricing'][0]->annually = '99.99';
$failApi = true;
blocked($approve);
check(Fixture::$tables['tblhosting'][0]->amount === '9.99' && !$sent, 'rollback');
$failApi = false;
$approve();
blocked($approve);
check(Fixture::$tables['tblhosting'][0]->amount === '99.99' && $sent === 1, 'approved once');
blocked(fn () => Switcher::quote($config + ['direction' => 'Both'], 3, 7));
Fixture::$tables = unserialize($initial);
$config['mode'] = 'Automatic';
Switcher::request($config, 3, 9, 7, 'Annually', Switcher::quote($config, 3, 7)['fingerprint']);
check(Fixture::$tables[Switcher::TABLE][0]->status === 'Applied' && $sent === 2, 'automatic');
echo "Billing workflow checks passed\n";
