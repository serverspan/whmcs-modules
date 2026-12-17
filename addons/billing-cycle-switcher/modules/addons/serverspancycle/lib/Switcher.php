<?php

declare(strict_types=1);

namespace ServerSpan\Cycle;

use WHMCS\Database\Capsule as DB;
use RuntimeException;

final class Switcher
{
    public const TABLE = 'mod_serverspancycle';
    public const BLOCKED = 'This service requires a manual billing review. Contact support.';

    public static function check(bool $valid): void
    {
        if (!$valid) {
            throw new RuntimeException(self::BLOCKED);
        }
    }

    public static function owner(int $client, int $user): void
    {
        self::check($client > 0 && $user > 0 && DB::table('tblusers_clients')
            ->where(['client_id' => $client, 'auth_user_id' => $user, 'owner' => 1])->exists());
    }

    public static function quote(array $config, int $client, int $id, bool $lock = false): array
    {
        $service = DB::table('tblhosting')->where(['id' => $id, 'userid' => $client]);
        $s = ($lock ? $service->lockForUpdate() : $service)->first();
        self::check($s && Terms::eligible($s, $config, date('Y-m-d')));
        $p = DB::table('tblproducts')->where('id', $s->packageid)->first();
        $c = DB::table('tblclients')->where('id', $client)->first();
        self::check($c && $p && $p->paytype === 'recurring' && empty($c->groupid)
            && empty($p->proratabilling) && empty($p->prorata) && empty($p->overagesenabled)
            && in_array($p->freedomain ?? '', ['', 'none', '0'], true) && empty($s->promocount));
        self::check(!DB::table('tblhostingconfigoptions')->where('relid', $id)->exists()
            && !DB::table('tblcancelrequests')->where('relid', $id)->exists()
            && !DB::table('tblupgrades')->where('relid', $id)->where('status', 'Pending')->exists()
            && !DB::table('tblhostingaddons')->where('hostingid', $id)->whereIn('status', ['Active','Pending','Suspended'])->exists()
            && !DB::table('tblinvoiceitems as i')->join('tblinvoices as v', 'v.id', '=', 'i.invoiceid')
                ->where('i.relid', $id)->whereIn('i.type', ['Hosting','Upgrade'])
                ->whereNotIn('v.status', ['Paid','Cancelled','Refunded'])->exists());
        $days = max(1, (int) ($config['cooldown'] ?? 30));
        self::check(!DB::table(self::TABLE)->where(['service' => $id, 'status' => 'Applied'])
            ->where('updated', '>=', date('Y-m-d H:i:s', strtotime("-$days days")))->exists());
        $rates = DB::table('tblpricing')->where(['type' => 'product', 'relid' => $p->id, 'currency' => $c->currency])->first();
        $code = DB::table('tblcurrencies')->where('id', $c->currency)->value('code');
        self::check($rates && $code);
        $offers = Terms::offers($s, $rates, $config['direction'] ?? 'Longer');
        self::check((bool) $offers);
        $snapshot = [$client, $id, $p->id, $s->billingcycle, $s->amount, $s->nextduedate,
            $s->paymentmethod, $c->currency, $code, $offers, $config['mode'] ?? 'Review'];
        return [
            'service' => $id, 'product' => $p->name, 'current' => $s->billingcycle,
            'amount' => Terms::money(Terms::cents($s->amount)), 'currency' => $code,
            'due' => $s->nextduedate, 'offers' => $offers,
            'fingerprint' => hash('sha256', serialize($snapshot)),
        ];
    }

    public static function request(array $config, int $client, int $user, int $service, string $term, string $hash): void
    {
        $id = DB::connection()->transaction(function () use ($config, $client, $user, $service, $term, $hash) {
            self::owner($client, $user);
            $q = self::quote($config, $client, $service, true);
            self::check(isset($q['offers'][$term]) && hash_equals($q['fingerprint'], $hash));
            self::check(!DB::table(self::TABLE)->where(['service' => $service, 'status' => 'Pending'])->exists());
            return DB::table(self::TABLE)->insertGetId([
                'client' => $client, 'actor' => $user, 'service' => $service, 'target' => $term,
                'summary' => sprintf('%s %s → %s %s %s · %s', $q['current'], $q['amount'], $term,
                    $q['offers'][$term]['price'], $q['currency'], $q['due']),
                'fingerprint' => $hash, 'status' => 'Pending', 'updated' => date('Y-m-d H:i:s'),
            ]);
        });
        if (($config['mode'] ?? '') === 'Automatic') {
            self::decide($config, $id, 0, true);
        } else {
            try {
                $notice = localAPI("SendAdminEmail", [
                    "type" => "account", "customsubject" => "Billing cycle review #$id",
                    "custommessage" => "Review request #$id for service #$service in Addons > ServerSpan Billing Cycle Switcher.",
                ]);
                self::check(($notice["result"] ?? "") === "success");
            } catch (\Throwable $e) {
                logActivity("Billing Cycle Switcher: staff notification failed for request #$id");
            }
        }
    }

    public static function decide(array $config, int $id, int $admin, bool $approve): void
    {
        $row = DB::connection()->transaction(function () use ($config, $id, $admin, $approve) {
            $r = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
            self::check($r && $r->status === 'Pending');
            if ($approve) {
                self::owner((int) $r->client, (int) $r->actor);
                $q = self::quote($config, (int) $r->client, (int) $r->service, true);
                self::check(hash_equals($r->fingerprint, $q['fingerprint']) && isset($q['offers'][$r->target]));
                $price = $q['offers'][$r->target]['price'];
                $result = localAPI('UpdateClientProduct', [
                    'serviceid' => $r->service, 'billingcycle' => $r->target, 'recurringamount' => $price,
                ]);
                self::check(($result['result'] ?? '') === 'success');
                $after = DB::table('tblhosting')->where('id', $r->service)->first();
                self::check($after && $after->billingcycle === $r->target
                    && Terms::cents($after->amount) === Terms::cents($price)
                    && $after->nextduedate === $q['due'] && $after->nextinvoicedate === $q['due']);
            }
            DB::table(self::TABLE)->where('id', $id)->update([
                'status' => $approve ? 'Applied' : 'Declined', 'staff' => $admin, 'updated' => date('Y-m-d H:i:s'),
            ]);
            return $r;
        });
        try {
            $mail = localAPI('SendEmail', [
                'customtype' => 'general', 'id' => $row->client,
                'customsubject' => 'Billing cycle request ' . ($approve ? 'approved' : 'declined'),
                'custommessage' => 'Service #' . (int) $row->service . ' requested change: ' . htmlspecialchars($row->summary)
                    . ($approve ? '. Your paid period is unchanged.' : '. No change was made.'),
            ]);
            self::check(($mail['result'] ?? '') === 'success');
        } catch (\Throwable $e) {
            logActivity("Billing Cycle Switcher: confirmation failed for request #$id");
        }
    }
}
