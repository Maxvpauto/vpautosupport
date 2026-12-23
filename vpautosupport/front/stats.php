<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

use GlpiPlugin\Vpautosupport\Statistics;
use GlpiPlugin\Vpautosupport\SubmissionError;
use Symfony\Component\HttpFoundation\Response;

if (!defined('GLPI_ROOT')) {
    http_response_code(404);
    exit;
}
if (!Plugin::isPluginActive('vpautosupport')) {
    return new Response('', 404);
}
Session::checkLoginUser();
$headers = ['Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff'];
if (!Statistics::allowed()) {
    return new Response('Accès refusé.', 403, $headers);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    return new Response('', 405, ['Allow' => 'GET'] + $headers);
}
try {
    $data = Statistics::report($_GET);
} catch (SubmissionError $e) {
    return new Response('Filtres invalides.', 400, $headers);
}
$e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$number = static fn($n, $suffix) => $n === null ? '—' : number_format($n, 1, ',', ' ') . $suffix;
ob_start();
Html::header('Satisfaction VPauto', $_SERVER['PHP_SELF'], 'helpdesk', Statistics::class);
?>
<div class="container-xl py-3">
    <h1 class="mb-1"><i class="ti ti-star text-warning" aria-hidden="true"></i> Satisfaction VPauto</h1>
    <p class="text-muted">Tickets clos de l’entité active, dans la limite de vos droits. Suivi depuis le <?= $e(Html::convDateTime($data['since'])) ?>.</p>
    <form method="get" class="card card-body mb-3">
        <div class="row g-2 align-items-end">
            <?php foreach (['from' => 'Clôturés du', 'to' => 'Au'] as $name => $label): ?>
                <label class="col-md-2"><?= $label ?>
                    <input type="date" class="form-control mt-1" name="<?= $name ?>" value="<?= $e($data[$name]) ?>" required>
                </label>
            <?php endforeach; ?>
            <?php foreach (['category' => 'Catégorie', 'tech' => 'Technicien', 'team' => 'Équipe'] as $key => $label): ?>
                <label class="col-md-2"><?= $label ?>
                    <select class="form-select mt-1" name="<?= $key ?>"><option value="0">Ensemble</option>
                    <?php foreach ($data['options'][$key] as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= $data['filters'][$key] === (int) $id ? 'selected' : '' ?>><?= $e($name) ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>
            <?php endforeach; ?>
            <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Appliquer</button></div>
        </div>
    </form>
    <div class="row g-3 mb-3">
        <?php foreach ([
            'Qualité de la résolution' => $number($data['quality'], ' / 5'),
            'Vitesse perçue' => $number($data['speed'], ' / 5'),
            'Avis / tickets clos' => $data['rated'] . ' / ' . $data['closed'],
            'Participation' => $number($data['rate'], ' %'),
        ] as $label => $value): ?>
            <div class="col-sm-6 col-lg-3"><div class="card card-body">
                <div class="text-muted"><?= $label ?></div><strong class="h1 my-1"><?= $e($value) ?></strong>
            </div></div>
        <?php endforeach; ?>
    </div>
    <p>Les clôtures sans avis comptent dans le total des tickets clos. Seuls les avis entrent dans les moyennes. Les filtres utilisent les affectations actuelles.</p>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Derniers avis · 30 maximum</h2></div>
        <div class="table-responsive"><table class="table table-vcenter">
        <thead><tr><th>Ticket</th><th>Clôture</th><th>Qualité</th><th>Vitesse</th><th>Commentaire</th></tr></thead>
        <tbody>
        <?php if (!$data['recent']): ?><tr><td colspan="5" class="text-muted p-4">Aucun avis pour cette sélection.</td></tr><?php endif; ?>
        <?php foreach ($data['recent'] as $row): ?>
            <tr>
                <td><a href="<?= $e(Ticket::getFormURLWithID((int) $row['tickets_id'])) ?>">#<?= (int) $row['tickets_id'] ?></a></td>
                <td><?= $e(Html::convDateTime($row['closedate'])) ?></td>
                <td><?= (int) $row['quality'] ?> / 5</td><td><?= (int) $row['speed'] ?> / 5</td>
                <td class="text-break"><?= nl2br($e($row['comment'] ?: '—')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
</div>
<?php
Html::footer();
return new Response(ob_get_clean(), 200, $headers);
