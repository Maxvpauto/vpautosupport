<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

use GlpiPlugin\Vpautosupport\Portal;
use Symfony\Component\HttpFoundation\Response;

// GLPI 11 charge ce contrôleur via son point d'entrée public et son pare-feu.
if (!defined('GLPI_ROOT')) {
    http_response_code(404);
    exit;
}
if (!Plugin::isPluginActive('vpautosupport')) {
    return new Response('', 404);
}
Session::checkLoginUser();
return Portal::page();
