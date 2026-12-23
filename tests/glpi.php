<?php
declare(strict_types=1);

use GlpiPlugin\Vpautosupport\Portal;
use GlpiPlugin\Vpautosupport\ResolutionTask;
use GlpiPlugin\Vpautosupport\Statistics;
use GlpiPlugin\Vpautosupport\SubmissionError;
use GlpiPlugin\Vpautosupport\Support;

if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true'
    || ($argv[1] ?? '') !== getenv('RUNNER_TEMP') . '/glpi' || !chdir($argv[1])) {
    exit(1);
}
ob_start();
require_once getcwd() . '/vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
function checkIt($value, string $test): void
{
    if (!$value) {
        throw new RuntimeException('ÉCHEC ' . $test);
    }
    fwrite(STDOUT, "OK · $test\n");
}
checkIt($DB->dbdefault === 'vpauto_test' && Plugin::isPluginActive('vpautosupport'), 'base jetable et plugin actif');
Plugin::load('vpautosupport', true);
$CFG_GLPI['use_notifications'] = 0;
$_SERVER['REQUEST_METHOD'] = 'GET';
function ciLogin(string $name): int
{
    Session::destroy();
    Session::start();
    $auth = new Auth();
    $auth->user = new User();
    if (!$auth->user->getFromDBbyName($name)) {
        throw new RuntimeException('Compte absent ' . $name);
    }
    $auth->auth_succeded = true;
    Session::init($auth);
    if (!$auth->auth_succeded || !Session::getLoginUserID() || !Session::getCurrentInterface()) {
        throw new RuntimeException('Session ' . $name);
    }
    return (int) Session::getLoginUserID();
}
function ciSolved(): int
{
    $admin = ciLogin('glpi');
    $requester = new User();
    $requester->getFromDBbyName('post-only');
    $uid = (int) $requester->getID();
    $ticket = new Ticket();
    $id = (int) $ticket->add(['entities_id' => 0, 'name' => 'CI VPauto', 'content' => 'Incident fictif',
        '_users_id_requester' => $uid, '_users_id_assign' => $admin]);
    if (!$id || !(new ITILSolution())->add(['itemtype' => Ticket::class, 'items_id' => $id,
        'content' => 'Solution fictive']) || !$ticket->getFromDB($id) || (int) $ticket->fields['status'] !== Ticket::SOLVED) {
        throw new RuntimeException('Fixture SOLVED');
    }
    ciLogin('post-only');
    if (!$ticket->can($id, READ) || !$ticket->canApprove()) {
        throw new RuntimeException('Droits demandeur');
    }
    return $id;
}
function statusOf(int $id): int
{
    $ticket = new Ticket();
    return $ticket->getFromDB($id) ? (int) $ticket->fields['status'] : -1;
}
function postAnswer(int $id, array $data, string $action = 'approve'): int
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['action' => $action, 'id' => (string) $id] + $data;
    $result = Portal::api();
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    if ($result->getStatusCode() >= 500) {
        throw new RuntimeException('Échec inattendu du contrôleur');
    }
    return $result->getStatusCode();
}
function info(int $id): array
{
    $row = (new Support())->detail($id);
    return ['solutionId' => (string) $row['solutionId'], 'revision' => $row['revision']];
}
function runCron(): void
{
    $task = new CronTask();
    checkIt($task->getFromDBbyName(ResolutionTask::class, 'VpautoResolve'), 'action automatique enregistrée');
    $_SESSION['glpicronuserrunning'] = 'cron_VpautoResolve';
    try {
        checkIt(ResolutionTask::cronVpautoResolve($task) >= 0, 'action automatique sans erreur');
    } finally {
        unset($_SESSION['glpicronuserrunning']);
    }
}
function ageTicket(int $id, int $days): void
{
    global $DB;
    $DB->doQuery("UPDATE glpi_tickets SET solvedate=DATE_SUB(NOW(), INTERVAL $days DAY),
        date=DATE_SUB(NOW(), INTERVAL 10 DAY) WHERE id=$id");
    $DB->doQuery("UPDATE glpi_plugin_vpautosupport_cycles SET solvedate=DATE_SUB(NOW(), INTERVAL $days DAY) WHERE tickets_id=$id");
}
try {
    $admin = ciLogin('glpi');
    checkIt(Statistics::allowed() && Statistics::getMenuContent(), 'administrateur · menu GLPI');
    checkIt(!str_contains(Portal::page()->getContent(), 'stats.php'), 'aucun lien statistiques sur le portail administrateur');
    ciLogin('tech');
    checkIt(Statistics::allowed() && Statistics::getMenuContent(), 'technicien · menu GLPI');
    checkIt(!str_contains(Portal::page()->getContent(), 'stats.php'), 'aucun lien statistiques sur le portail technicien');
    checkIt(Statistics::report([])['rated'] === 0, 'statistiques initiales vides');
    $menu = Html::generateMenuSession(true);
    checkIt(isset($menu['helpdesk']['content'][strtolower(Statistics::class)]), 'menu Assistance GLPI du technicien');
    $profile = $_SESSION['glpiactiveprofile'];
    $_SESSION['glpiactiveprofile']['name'] = 'Observateur';
    checkIt(!Statistics::allowed() && !Statistics::getMenuContent(), 'autre profil central refusé');
    $_SESSION['glpiactiveprofile'] = $profile;
    ciLogin('glpi');
    $tech = new User();
    $tech->getFromDBbyName('tech');
    $techId = (int) $tech->getID();
    $DB->update('glpi_users', ['firstname'=>'Camille','realname'=>'Test'], ['id'=>$techId]);
    $requester = new User();
    $requester->getFromDBbyName('post-only');
    $groupId = (int) (new Group())->add(['name'=>'Assistance CI', 'entities_id'=>0, 'is_assign'=>1]);
    $open = (int) (new Ticket())->add(['entities_id'=>0, 'name'=>'CI Affectation', 'content'=>'Cas fictif',
        '_users_id_requester'=>(int) $requester->getID()]);
    $support = new Support();
    ciLogin('post-only');
    $row = $support->detail($open);
    checkIt(!$row['technicians'] && !$row['teams'], 'aucune affectation');
    ciLogin('glpi');
    checkIt((new Group_Ticket())->add(['tickets_id'=>$open,'groups_id'=>$groupId,'type'=>CommonITILActor::ASSIGN]), 'affecter une équipe');
    ciLogin('post-only');
    $row = $support->detail($open);
    checkIt(!$row['technicians'] && $row['teams'] === ['Assistance CI'], 'équipe seule dans le détail');
    checkIt($support->listMine()[0]['teams'] === ['Assistance CI'], 'équipe seule dans la liste');
    ciLogin('glpi');
    checkIt((new Ticket_User())->add(['tickets_id'=>$open,'users_id'=>$techId,'type'=>CommonITILActor::ASSIGN]), 'affecter un technicien');
    ciLogin('post-only');
    $row = $support->detail($open);
    checkIt($row['technicians'] === ['Camille Test'] && !$row['teams'], 'technicien prioritaire dans le détail');
    $row = $support->listMine()[0];
    checkIt($row['technicians'] === ['Camille Test'] && !$row['teams'], 'technicien prioritaire dans la liste');
    $id = ciSolved();
    checkIt(!Statistics::allowed() && !Statistics::getMenuContent(), 'profil demandeur sans menu');
    $denied = require GLPI_ROOT . '/plugins/vpautosupport/front/stats.php';
    checkIt($denied->getStatusCode() === 403, 'demandeur · URL directe interdite');
    $_GET = ['action' => 'stats'];
    checkIt(Portal::api()->getStatusCode() === 400, 'portail sans API statistiques');
    $_GET = [];
    $support = new Support();
    $row = $support->listMine()[0];
    checkIt($row['canApprove'] && $row['canRefuse'] && $row['solutionId'] > 0, 'résolution dans la liste');
    checkIt(ResolutionTask::cycle($id) !== null, 'nouveau cycle de résolution');
    $payload = info($id);
    foreach ([[], ['quality'=>'5'], ['speed'=>'5'], ['quality'=>'0', 'speed'=>'2'], ['quality'=>'6','speed'=>'4'],
        ['speed'=>['2'],'quality'=>'4'], ['speed'=>'2.1','quality'=>'3']] as $invalid) {
        checkIt(postAnswer($id, $payload + $invalid) === 422 && statusOf($id) === Ticket::SOLVED, 'contrôle des deux notes');
    }
    checkIt(postAnswer($id, $payload + ['comment'=>'  '], 'refuse') === 422, 'motif de refus obligatoire');
    $valid = $payload + ['quality'=>'5', 'speed'=>'3', 'comment'=>'Avis privé <test>'];
    checkIt(postAnswer($id, ['revision'=>'périmée'] + $valid) === 422, 'version obsolète refusée');
    $followup = new ITILFollowup();
    checkIt(!$followup->add(['itemtype'=>Ticket::class,'items_id'=>$id,'content'=>'','add_close'=>1])
        && statusOf($id) === Ticket::SOLVED, 'pas de validation native sans notes pour le demandeur');
    $t = new Ticket();
    $t->update(['id'=>$id, 'status'=>Ticket::CLOSED]);
    checkIt(statusOf($id) === Ticket::SOLVED, 'pas de clôture directe sans avis pour le demandeur');
    ciLogin('glpi');
    checkIt(postAnswer($id, $valid) === 422, 'seul le demandeur peut noter depuis le portail');
    ciLogin('post-only');
    checkIt(postAnswer($id, $valid) === 200 && statusOf($id) === Ticket::CLOSED, 'avis et clôture');
    checkIt(postAnswer($id, $valid) === 422, 'double validation refusée');
    checkIt(!str_contains(json_encode($support->detail($id), JSON_UNESCAPED_UNICODE), 'Avis privé'), 'commentaire privé absent du ticket');
    $refused = ciSolved();
    checkIt(postAnswer($refused, info($refused) + ['comment'=>'Toujours bloqué'], 'refuse') === 200
        && statusOf($refused) < Ticket::SOLVED && !ResolutionTask::cycle($refused), 'refus et réouverture sans relance');
    $manual = ciSolved();
    ciLogin('tech');
    (new Ticket())->update(['id'=>$manual,'status'=>Ticket::CLOSED]);
    checkIt(statusOf($manual) === Ticket::CLOSED, 'technicien · clôture sans note');
    $notify = ciSolved();
    $auto = ciSolved();
    $old = ciSolved();
    ciLogin('glpi');
    $DB->delete('glpi_plugin_vpautosupport_cycles', ['tickets_id'=>$old]);
    ageTicket($old, 9);
    $DB->doQuery('UPDATE glpi_plugin_vpautosupport_settings SET since=DATE_SUB(NOW(),INTERVAL 8 DAY)');
    ageTicket($auto, 4);
    runCron();
    checkIt(!ResolutionTask::cycle($auto)['reminded'] && statusOf($auto) === Ticket::SOLVED, 'aucune action à J+4');
    ageTicket($auto, 5);
    runCron();
    checkIt(ResolutionTask::cycle($auto)['reminded'] && statusOf($auto) === Ticket::SOLVED, 'J+5 traité une fois, notifications désactivées');
    $DB->update('glpi_tickets_users', ['use_notification'=>1,'alternative_email'=>'requester@example.org'],
        ['tickets_id'=>$notify,'type'=>CommonITILActor::REQUESTER]);
    $DB->update('glpi_tickets_users', ['use_notification'=>1,'alternative_email'=>'tech@example.org'],
        ['tickets_id'=>$notify,'type'=>CommonITILActor::ASSIGN]);
    $CFG_GLPI['url_base'] = 'https://helpdesk.example.org/glpi';
    $CFG_GLPI['use_notifications'] = $CFG_GLPI['notifications_mailing'] = 1;
    $CFG_GLPI['noreply_email'] = 'support@example.org';
    $CFG_GLPI['noreply_email_name'] = 'Support CI';
    ageTicket($notify, 5);
    runCron();
    runCron();
    $queue = (new QueuedNotification())->find(['event'=>'vpautosupport_reminder','items_id'=>$notify]);
    $queued = reset($queue);
    checkIt(count($queue) === 1 && $queued['recipient'] === 'requester@example.org'
        && str_contains($queued['body_text'], '/plugins/vpautosupport/front/index.php#ticket-' . $notify),
        'J+5 · une notification en file pour le demandeur seul, lien direct, aucun envoi');
    $CFG_GLPI['use_notifications'] = $CFG_GLPI['notifications_mailing'] = 0;
    ageTicket($auto, 7);
    runCron();
    checkIt(statusOf($auto) === Ticket::CLOSED && statusOf($old) === Ticket::SOLVED, 'J+7 sans toucher au stock historique');
    $stats = Statistics::report([]);
    checkIt($stats['rated'] === 1 && $stats['closed'] === 3 && $stats['quality'] == 5 && $stats['speed'] == 3,
        'moyennes indépendantes et participation 1 sur 3');
    checkIt(Statistics::report(['tech'=>$admin])['rated'] === 1, 'filtre technicien');
    $page = require GLPI_ROOT . '/plugins/vpautosupport/front/stats.php';
    checkIt($page->getStatusCode() === 200 && str_contains($page->getContent(), 'Qualité de la résolution')
        && !str_contains($page->getContent(), 'Avis privé <test>'), 'page GLPI de statistiques et échappement');
    fwrite(STDOUT, "SUCCÈS · GLPI 11.0.8\n");
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ' ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
ob_end_clean();
