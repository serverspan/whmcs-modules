<?php

declare(strict_types=1);

use WHMCS\Database\Capsule;
use ServerSpan\WHMCS\RevenueInspector\Audit;

if (!defined('WHMCS')) {
    exit;
}
require_once __DIR__ . '/lib/Audit.php';

function serverspanrevenueinspector_config(): array
{
    return [
        'name' => 'ServerSpan Revenue Inspector',
        'description' => 'Read-only audit of active recurring services and addons.',
        'author' => 'ServerSpan',
        'version' => '1.0.0-beta.1',
        'fields' => [
            'threshold' => ['FriendlyName' => 'Large shortfall (%)', 'Type' => 'text', 'Default' => '25'],
            'exclude' => ['FriendlyName' => 'Excluded product IDs (comma separated)', 'Type' => 'text'],
        ],
    ];
}

function serverspanrevenueinspector_rows(array $exclude): Generator
{
    $qty = Capsule::schema()->hasColumn('tblhosting', 'qty') ? 'h.qty' : '1 as qty';
    foreach (['Service', 'Addon'] as $kind) {
        $service = $kind === 'Service';
        $id = $service ? 'h.id' : 'a.id';
        $last = 0;
        do {
            $q = Capsule::table('tblhosting as h')
                ->join('tblclients as c', 'c.id', '=', 'h.userid')
                ->join('tblcurrencies as u', 'u.id', '=', 'c.currency')
                ->where($id, '>', $last)->orderBy($id)->limit(500);
            if ($exclude) {
                $q->whereNotIn('h.packageid', $exclude);
            }
            if ($service) {
                $q->where('h.domainstatus', 'Active')
                    ->leftJoin('tblpricing as p', function ($join) {
                        $join->on('p.relid', '=', 'h.packageid')->on('p.currency', '=', 'c.currency')
                            ->where('p.type', '=', 'product');
                    })
                    ->selectRaw("h.amount,h.billingcycle,h.nextduedate,h.promoid,$qty,
                        p.monthly,p.quarterly,p.semiannually,p.annually,p.biennially,p.triennially,
                        exists(select 1 from tblhostingconfigoptions x where x.relid=h.id) as configured");
            } else {
                $q->join('tblhostingaddons as a', 'a.hostingid', '=', 'h.id')
                    ->where('a.status', 'Active')
                    ->selectRaw('a.recurring as amount,a.billingcycle,a.nextduedate');
            }
            $rows = $q->selectRaw("$id as recordid,h.id as serviceid,h.packageid,h.userid,u.code")->get();
            foreach ($rows as $row) {
                $last = (int) $row->recordid;
                $row->kind = $kind;
                yield $row;
            }
        } while (count($rows) === 500);
    }
}

function serverspanrevenueinspector_output(array $vars): void
{
    $threshold = max(1, min(100, (int) ($vars['threshold'] ?? 25)));
    $exclude = array_filter(array_map('intval', explode(',', $vars['exclude'] ?? '')));
    $today = date('Y-m-d');
    $money = static fn ($value) => number_format($value / 100, 2, '.', '');
    $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $totals = [];
    $items = [];
    $headers = ['Type','ID','Client','Service','Product','Currency','Cycle','Fee','Catalogue','Due','Review'];
    try {
        foreach (serverspanrevenueinspector_rows($exclude) as $row) {
            $result = Audit::inspect($row, $today, $threshold);
            if (!$result) {
                continue;
            }
            [$flags, $fee, $price, $monthly, $gap] = $result;
            $code = $row->code;
            $totals[$code] ??= [0, 0, 0, 0];
            $totals[$code][0]++;
            $totals[$code][1] += $monthly;
            $totals[$code][2] += $gap;
            $totals[$code][3] += (int) ($price !== null);
            if ($flags) {
                $items[] = [$row->kind, $row->recordid, $row->userid, $row->serviceid, $row->packageid,
                    $code, $row->billingcycle, $money($fee), $price === null ? '' : $money($price),
                    $row->nextduedate, implode(' / ', $flags)];
            }
        }
    } catch (Throwable $e) {
        echo '<div class="alert alert-danger">Audit incomplete. Check WHMCS schema compatibility and database access.</div>';
        return;
    }
    echo '<h3>Recurring billing review</h3><p>Active recurring items only. Monthly gaps include below-catalogue services only. Check negotiated rates before acting.</p>';
    foreach ($totals as $code => [$count, $mrr, $gap, $compared]) {
        echo '<div class="well"><strong>' . $escape($code) . ' &nbsp; ' . $money($mrr / 72)
            . ' MRR</strong> &nbsp; Monthly gap ' . $money($gap / 72) . ' &nbsp; Annualized gap '
            . $money($gap / 6) . " &nbsp; $compared catalogue comparisons across $count recurring items</div>";
    }
    if (!$items) {
        echo $totals ? 'No findings.' : 'No eligible recurring items.';
        return;
    }
    echo '<p><input id="ri-filter" type="search" placeholder="Filter findings" aria-label="Filter findings"> 
        <button type="button" class="btn btn-default" id="ri-export">Export filtered CSV</button></p>
        <div class="table-responsive"><table class="table table-striped" id="ri-table"><thead><tr><th>'
        . implode('</th><th>', $headers) . '</th></tr></thead><tbody>';
    foreach ($items as $item) {
        echo '<tr><td>' . implode('</td><td>', array_map($escape, $item)) . '</td></tr>';
    }
    echo <<<'HTML'
</tbody></table></div>
<script>
(() => {
    const table = document.getElementById('ri-table');
    document.getElementById('ri-filter').oninput = function () {
        for (const row of table.tBodies[0].rows) {
            row.hidden = !row.innerText.toLowerCase().includes(this.value.toLowerCase());
        }
    };
    document.getElementById('ri-export').onclick = () => {
        const quote = value => '"' + value.replace(/^\s*[=+@-]/, match => "'" + match).replace(/"/g, '""') + '"';
        const csv = Array.from(table.rows).filter(row => !row.hidden)
            .map(row => Array.from(row.cells, cell => quote(cell.textContent)).join(',')).join('\r\n');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([csv], {type:'text/csv;charset=utf-8'}));
        link.download = 'revenue-review.csv';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 5000);
    };
})();
</script>
HTML;
}
