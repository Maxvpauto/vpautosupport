<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use Session;
use Ticket;

/** Aucun accès via Portal::api, aucune injection dans Portal::page. */
final class Statistics
{
    private const PROFILES = ['super-admin', 'admin', 'administrator', 'administrateur', 'technician', 'technicien'];

    public static function staff(): bool
    {
        return Session::getLoginUserID() > 0 && !Session::isCron() && !Session::isInventory()
            && Session::getCurrentInterface() === 'central'
            && in_array(mb_strtolower(trim((string) ($_SESSION['glpiactiveprofile']['name'] ?? ''))), self::PROFILES, true)
            && Ticket::canView();
    }

    public static function allowed(): bool
    {
        $entity = Session::getActiveEntity();
        return self::staff() && is_numeric($entity) && (int) $entity >= 0
            && Session::haveAccessToEntity((int) $entity)
            && in_array((int) $entity, array_map('intval', Session::getActiveEntities()), true);
    }

    public static function getMenuContent(): array
    {
        return self::allowed() ? [
            'title' => 'Satisfaction VPauto', 'icon' => 'ti ti-star',
            'page' => '/plugins/vpautosupport/front/stats.php',
        ] : [];
    }

    public static function report(array $params): array
    {
        global $DB;
        if (!self::allowed()) {
            throw new \RuntimeException('Accès refusé.');
        }
        $from = $params['from'] ?? date('Y-m-01');
        $to = $params['to'] ?? date('Y-m-d');
        foreach ([$from, $to] as $date) {
            if (!is_string($date) || !preg_match('/^\d{4}-\d\d-\d\d$/D', $date)
                || \DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') !== $date) {
                throw new SubmissionError('Date invalide.');
            }
        }
        if ($from > $to) {
            throw new SubmissionError('Période invalide.');
        }
        $filters = [];
        $options = ['category' => [], 'tech' => [], 'team' => []];
        foreach (array_keys($options) as $key) {
            $filters[$key] = filter_var($params[$key] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($filters[$key] === false) {
                throw new SubmissionError('Filtre invalide.');
            }
        }
        $start = $DB->fetchAssoc($DB->doQuery('SELECT since FROM glpi_plugin_vpautosupport_settings WHERE id=1'));
        if (!$start) {
            throw new \RuntimeException('Initialisation incomplète.');
        }
        $since = $start['since'];
        $criteria = Ticket::getCriteriaFromProfile();
        if (empty($criteria['WHERE']) && !Session::haveRight('ticket', Ticket::READALL)) {
            throw new \RuntimeException('Droits de lecture insuffisants.');
        }
        $criteria['SELECT'] = ['glpi_tickets.id', 'glpi_tickets.itilcategories_id', 'glpi_tickets.closedate'];
        $criteria['FROM'] = 'glpi_tickets';
        $criteria['WHERE'][] = [
            'glpi_tickets.entities_id' => (int) Session::getActiveEntity(),
            'glpi_tickets.is_deleted' => 0, 'glpi_tickets.status' => Ticket::CLOSED,
            'glpi_tickets.closedate' => ['>=', max($since, $from . ' 00:00:00')],
        ];
        $criteria['WHERE'][] = ['glpi_tickets.closedate' => ['<=', $to . ' 23:59:59']];
        $criteria['ORDER'] = ['glpi_tickets.closedate DESC', 'glpi_tickets.id DESC'];
        $tickets = [];
        foreach ($DB->request($criteria) as $ticket) {
            $tickets[(int) $ticket['id']] = $ticket;
        }
        $closed = $rated = $quality = $speed = 0;
        $recent = [];
        // Les jointures de visibilité et les affectations multiples ne gonflent jamais les moyennes.
        foreach (array_chunk($tickets, 500, true) as $batch) {
            $ids = array_keys($batch);
            $categories = array_unique(array_filter(array_column($batch, 'itilcategories_id')));
            if ($categories) {
                foreach ($DB->request(['SELECT' => ['id', 'completename'], 'FROM' => 'glpi_itilcategories',
                    'WHERE' => ['id' => array_values($categories)]]) as $c) {
                    $options['category'][$c['id']] = $c['completename'];
                }
            }
            $assigned = $reviews = [];
            foreach (['tech' => ['glpi_tickets_users', 'glpi_users', 'users_id'],
                      'team' => ['glpi_groups_tickets', 'glpi_groups', 'groups_id']] as $type => [$table, $names, $fk]) {
                foreach ($DB->request([
                    'SELECT' => $type === 'tech' ? ['a.tickets_id', 'n.id', 'n.firstname', 'n.realname'] : ['a.tickets_id', 'n.id', 'n.name'],
                    'FROM' => $table . ' AS a',
                    'INNER JOIN' => [$names . ' AS n' => ['ON' => ['n' => 'id', 'a' => $fk]]],
                    'WHERE' => ['a.tickets_id' => $ids, 'a.type' => \CommonITILActor::ASSIGN, 'n.id' => ['>', 0]],
                ]) as $actor) {
                    $label = $type === 'tech' ? trim($actor['firstname'] . ' ' . $actor['realname']) : $actor['name'];
                    $options[$type][$actor['id']] = $label ?: 'N° ' . $actor['id'];
                    $assigned[$actor['tickets_id']][$type][$actor['id']] = true;
                }
            }
            foreach ($DB->request(['FROM' => 'glpi_plugin_vpautosupport_ratings',
                'WHERE' => ['tickets_id' => $ids], 'ORDER' => 'id ASC']) as $row) {
                if ($row['closedate'] === $batch[$row['tickets_id']]['closedate']) {
                    $reviews[$row['tickets_id']] = $row;
                }
            }
            foreach ($batch as $id => $ticket) {
                if (($filters['category'] && $filters['category'] !== (int) $ticket['itilcategories_id'])
                    || ($filters['tech'] && empty($assigned[$id]['tech'][$filters['tech']]))
                    || ($filters['team'] && empty($assigned[$id]['team'][$filters['team']]))) {
                    continue;
                }
                ++$closed;
                if (isset($reviews[$id])) {
                    $review = $reviews[$id];
                    ++$rated;
                    $quality += (int) $review['quality'];
                    $speed += (int) $review['speed'];
                    if (count($recent) < 30) {
                        $recent[] = $review;
                    }
                }
            }
        }
        foreach ($options as &$list) {
            natcasesort($list);
        }
        unset($list);
        return compact('since', 'from', 'to', 'filters', 'options', 'closed', 'rated', 'recent') + [
            'quality' => $rated ? $quality / $rated : null,
            'speed' => $rated ? $speed / $rated : null,
            'rate' => $closed ? 100 * $rated / $closed : null,
        ];
    }
}
