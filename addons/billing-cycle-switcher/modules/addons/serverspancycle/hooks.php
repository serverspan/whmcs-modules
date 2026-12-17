<?php

if (!defined('WHMCS')) {
    exit;
}

add_hook('ClientAreaProductDetailsOutput', 1, static function (array $vars) {
    $id = (int) ($vars['service']->id ?? 0);
    if (!$id || ($vars["service"]->domainStatus ?? $vars["service"]->domainstatus ?? "Active") !== "Active") {
        return '';
    }
    return '<a class="btn btn-default" href="index.php?m=serverspancycle&amp;service=' . $id . '">Change billing cycle</a>';
});
