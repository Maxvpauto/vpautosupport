<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

use Glpi\Urgency;
use GlpiPlugin\Vpautosupport\Catalog;
use Symfony\Component\HttpFoundation\Response;

if (!defined('GLPI_ROOT')) {
    http_response_code(404);
    exit;
}
if (!Plugin::isPluginActive('vpautosupport')) {
    return new Response('', 404);
}
Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    return new Response('', 405, ['Allow' => 'GET']);
}
$entity = (int) Session::getActiveEntity();
if (!Session::haveAccessToEntity($entity)) {
    return new Response('Entité invalide.', 403);
}
$rows = (new Catalog($entity))->diagnostic();
$urgencies = array_intersect([2, 3, 4, 5], array_keys(Urgency::getEnabledUrgencyValuesForDropdown()));
$errors = count(array_filter($rows, static fn($line) => str_starts_with($line[3], 'À vérifier')));
$e = static fn($str) => htmlspecialchars((string) $str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$out = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>VPauto · Vérification du portail</title>'
    . '<style>body{font:16px/1.5 system-ui;color:#222d39;margin:4% auto;max-width:70rem;padding:0 1rem}'
    . 'a{color:#145473}table{border-collapse:collapse;width:100%}td,th{padding:.65rem;text-align:left;border-bottom:1px solid #ddd}'
    . 'thead{background:#242d38;color:white}tr.fail{background:#ffead8}strong{color:#a44000}</style></head><body>'
    . '<h1>Support VPauto · Vérification avant ouverture</h1>'
    . '<p>Entité n° ' . $entity . ' · ' . count($rows) . ' correspondances · <strong>' . $errors . ' à vérifier</strong></p>'
    . '<p>Niveaux d’urgence disponibles sur le portail — ' . $e(implode(', ', $urgencies) ?: 'Aucun') . '</p>'
    . '<p>Contrôle en lecture seule. La catégorie vide est volontaire pour « Je ne sais pas ». '
    . 'Testez ensuite les modèles de tickets, les règles métier et les droits avec un compte collaborateur.</p>'
    . '<p><a href="index.php">Ouvrir le portail</a></p><table><thead><tr><th>Rubrique</th><th>Précision</th><th>Catégorie attendue</th><th>Résultat</th></tr></thead><tbody>';
foreach ($rows as $line) {
    $out .= '<tr' . (str_starts_with($line[3], 'À vérifier') ? ' class="fail"' : '') . '><td>'
        . implode('</td><td>', array_map($e, $line)) . '</td></tr>';
}
return new Response($out . '</tbody></table></body></html>', 200, ['Cache-Control' => 'private, no-store']);
