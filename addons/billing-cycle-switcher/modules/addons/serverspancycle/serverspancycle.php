<?php

declare(strict_types=1);

use ServerSpan\Cycle\Switcher;
use WHMCS\Database\Capsule;
use WHMCS\Authentication\CurrentUser;

if (!defined('WHMCS')) {
    exit;
}
require_once __DIR__ . '/lib/Terms.php';
require_once __DIR__ . '/lib/Switcher.php';

function serverspancycle_config(): array
{
    return [
        'name' => 'ServerSpan Billing Cycle Switcher', 'author' => 'ServerSpan',
        'version' => '1.0.0-beta.1', 'description' => 'Review or automate account-owner renewal term changes.',
        'fields' => [
            'products' => ['FriendlyName' => 'Product IDs', 'Type' => 'text', 'Description' => 'Comma separated, * for all, blank disables switching'],
            'mode' => ['FriendlyName' => 'Approval', 'Type' => 'dropdown', 'Options' => 'Review,Automatic', 'Default' => 'Review'],
            'direction' => ['FriendlyName' => 'Allowed changes', 'Type' => 'dropdown', 'Options' => 'Longer,Shorter,Both', 'Default' => 'Longer'],
            'age' => ['FriendlyName' => 'Minimum service age (days)', 'Type' => 'text', 'Default' => '30'],
            'cooldown' => ['FriendlyName' => 'Days between changes (minimum 1)', 'Type' => 'text', 'Default' => '30'],
        ],
    ];
}

function serverspancycle_activate(): array
{
    if (!Capsule::schema()->hasTable(Switcher::TABLE)) {
        Capsule::schema()->create(Switcher::TABLE, function ($table) {
            $table->increments('id');
            foreach (['client','actor','service','staff'] as $name) {
                $table->unsignedInteger($name)->default(0);
            }
            foreach (['target','summary','fingerprint','status'] as $name) {
                $table->string($name);
            }
            $table->dateTime('updated');
            $table->index(['service','status'], 'ssc_service_status');
        });
    }
    return ['status' => 'success', 'description' => 'Configure eligible product IDs and staff permissions.'];
}

function serverspancycle_deactivate(): array
{
    return ['status' => 'success', 'description' => 'Request history retained.'];
}

function serverspancycle_nonce(string $scope): string
{
    $key = 'ssc_' . $scope;
    $_SESSION[$key] ??= bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Switcher::check(is_string($_POST['ssc'] ?? null) && hash_equals($_SESSION[$key], $_POST['ssc']));
    }
    return $_SESSION[$key];
}

function serverspancycle_clientarea(array $vars): array
{
    $view = ['error' => '', 'notice' => '', 'quote' => null, 'review' => ($vars['mode'] ?? '') !== 'Automatic'];
    try {
        $auth = new CurrentUser();
        $client = (int) $auth->client()?->id;
        $user = (int) $auth->user()?->id;
        Switcher::check(!$auth->isMasqueradingAdmin());
        Switcher::owner($client, $user);
        $service = (int) ($_GET['service'] ?? 0);
        $view['nonce'] = serverspancycle_nonce("client_{$client}_{$user}");
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Switcher::check(($_POST["confirm"] ?? "") === "1");
            Switcher::request($vars, $client, $user, $service, $_POST['term'] ?? '', $_POST['quote'] ?? '');
            $view['notice'] = $view['review'] ? 'Submitted for staff review.' : 'Renewal term changed. Your paid period is unchanged.';
        } elseif (Capsule::table(Switcher::TABLE)->where(['client' => $client, 'service' => $service, 'status' => 'Pending'])->exists()) {
            $view['notice'] = 'A request is awaiting staff review.';
        } else {
            $view['quote'] = Switcher::quote($vars, $client, $service);
        }
    } catch (Throwable $e) {
        $view['error'] = Switcher::BLOCKED;
    }
    return ['pagetitle' => 'Change billing cycle', 'requirelogin' => true, 'templatefile' => 'switch', 'vars' => $view];
}

function serverspancycle_output(array $vars): void
{
    $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    try {
        $staff = (int) ($_SESSION['adminid'] ?? 0);
        Switcher::check($staff > 0);
        $nonce = serverspancycle_nonce("admin_$staff");
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['decision'] ?? '';
            Switcher::check(in_array($action, ['approve','decline'], true));
            Switcher::decide($vars, (int) ($_POST['request'] ?? 0), $staff, $action === 'approve');
            echo '<div class="alert alert-success">Decision recorded.</div>';
        }
    } catch (Throwable $e) {
        echo '<div class="alert alert-danger">Unable to process request. Check eligibility and current pricing. Reload to review.</div>';
        return;
    }
    echo '<h3>Pending requests and latest 100 decisions</h3><table class="table table-striped"><thead><tr>';
    foreach (['Request','Client','User','Service','Term, fee and renewal','Updated','Staff (0 = automatic)','Status'] as $label) {
        echo '<th>' . $label . '</th>';
    }
    echo '</tr></thead><tbody>';
    $requests = Capsule::table(Switcher::TABLE)->where('status', 'Pending')->orderBy('id')->get();
    $history = Capsule::table(Switcher::TABLE)->where('status', '!=', 'Pending')->orderBy('updated', 'desc')->limit(100)->get();
    foreach (array_merge($requests->all(), $history->all()) as $r) {
        echo '<tr>';
        foreach (['id','client','actor','service','summary','updated','staff'] as $field) {
            echo '<td>' . $escape($r->$field) . '</td>';
        }
        echo '<td>' . $escape($r->status);
        if ($r->status === 'Pending') {
            echo '<form method="post">' . generate_token() . '<input type="hidden" name="ssc" value="' . $nonce . '">
                <input type="hidden" name="request" value="' . (int) $r->id . '">
                <button name="decision" value="approve" class="btn btn-success">Approve</button>
                <button name="decision" value="decline" class="btn btn-default">Decline</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}
