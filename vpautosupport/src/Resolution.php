<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use CommonITILValidation;
use Glpi\RichText\RichText;
use ITILFollowup;
use ITILSolution;
use Session;
use Ticket;

final class Resolution
{
    /** Une autorisation éphémère, jamais fournie par le navigateur. */
    private static ?int $closing = null;

    private static function exempt(int $id): bool
    {
        return ($id > 0 && self::$closing === $id)
            || Session::isCron()
            || (Statistics::staff() && Session::haveRight('ticket', UPDATE));
    }

    private static function block($item): void
    {
        $item->input = false;
        Session::addMessageAfterRedirect('Pour clôturer, notez la résolution dans Support VPauto → Mes tickets.', false, ERROR);
    }

    public static function guardFollowup(ITILFollowup $item): void
    {
        $data = $item->input;
        if (($data['itemtype'] ?? '') === Ticket::class
            && (isset($data['add_close']) || !empty($data['_close']) || (int) ($data['_status'] ?? 0) === Ticket::CLOSED)
            && !self::exempt((int) ($data['items_id'] ?? 0))) {
            self::block($item);
        }
    }

    public static function guardTicket(Ticket $item): void
    {
        if ((int) ($item->fields['status'] ?? 0) !== Ticket::CLOSED
            && ((int) ($item->input['status'] ?? 0) === Ticket::CLOSED || !empty($item->input['_accepted']))
            && !self::exempt((int) $item->getID())) {
            self::block($item);
        }
    }

    public static function latest(int $id): ?array
    {
        $rows = (new ITILSolution())->find(
            ['itemtype' => Ticket::class, 'items_id' => $id],
            ['date_creation DESC', 'id DESC'], 1
        );
        return $rows ? reset($rows) : null;
    }

    public static function metadata(Ticket $ticket): array
    {
        if ((int) $ticket->fields['status'] !== Ticket::SOLVED || !$ticket->canApprove()) {
            return [];
        }
        $id = (int) $ticket->getID();
        $row = self::latest($id);
        $solutionId = (int) ($row['id'] ?? 0);
        $text = '';
        if ($row) {
            if ((int) $row['status'] === CommonITILValidation::REFUSED || !empty($row['is_private']) || !ITILSolution::canView()) {
                return [];
            }
            $solution = new ITILSolution();
            $solution->setParentItem($ticket);
            $solution->fields = $row;
            $solution->post_getFromDB();
            if (!$solution->can($solutionId, READ)) {
                return [];
            }
            $text = mb_substr(trim(RichText::getTextFromHtml((string) $row['content'], compact: true, preserve_case: true)), 0, 500);
        }
        $revision = hash('sha256', serialize([
            $id, (string) $ticket->fields['solvedate'], (string) $ticket->fields['date_mod'],
            $solutionId, $row['status'] ?? null, $row['date_mod'] ?? null, $row['content'] ?? '',
            ResolutionTask::cycle($id)['cycle'] ?? '',
        ]));
        return [
            'canApprove' => Ticket::isAllowedStatus(Ticket::SOLVED, Ticket::CLOSED),
            'canRefuse' => true,
            'solutionId' => $solutionId, 'revision' => $revision, 'solutionText' => $text,
        ];
    }

    private static function stars(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-5]$/D', (string) $value)) {
            throw new SubmissionError('Choisissez une note de 1 à 5 pour chaque critère.');
        }
        return (int) $value;
    }

    public static function locked(int $id, callable $operation): mixed
    {
        global $DB;
        $DB->beginTransaction();
        try {
            $DB->doQuery('SELECT id FROM glpi_tickets WHERE id = ' . $id . ' FOR UPDATE');
            $result = $operation();
            $DB->commit();
            return $result;
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }

    public static function respond(int $id, string $action, array $input, callable $reload, callable $html): array
    {
        if (!in_array($action, ['approve', 'refuse'], true)) {
            throw new SubmissionError('Action inconnue.');
        }
        $accept = $action === 'approve';
        $comment = Catalog::field($input, 'comment', 2000, !$accept, true);
        $ratings = $accept ? [
            'quality' => self::stars($input['quality'] ?? null),
            'speed' => self::stars($input['speed'] ?? null),
        ] : [];
        return self::locked($id, static function () use ($id, $accept, $input, $reload, $html, $comment, $ratings) {
            global $DB;
            $ticket = $reload();
            $view = self::metadata($ticket);
            $solution = $input['solutionId'] ?? null;
            if (empty($view[$accept ? 'canApprove' : 'canRefuse'])
                || (!is_string($solution) && !is_int($solution)) || (string) $solution !== (string) $view['solutionId']
                || ($input['revision'] ?? null) !== $view['revision']) {
                throw new SubmissionError('La résolution a changé ou n’est plus disponible. Actualisez vos tickets.');
            }
            $uid = (int) Session::getLoginUserID();
            $followup = new ITILFollowup();
            $followup->setParentItem($ticket);
            $data = [
                'itemtype' => Ticket::class, 'items_id' => $id, 'users_id' => $uid,
                'is_private' => 0, 'content' => $accept ? '' : $html($comment),
                ($accept ? 'add_close' : 'add_reopen') => 1,
            ];
            self::$closing = $accept ? $id : null;
            try {
                $saved = $followup->add($data);
            } finally {
                self::$closing = null;
            }
            $after = new Ticket();
            if (!$saved || !$after->getFromDB($id)
                || ($accept ? (int) $after->fields['status'] !== Ticket::CLOSED || !$after->fields['closedate']
                    : !in_array((int) $after->fields['status'], [Ticket::INCOMING, Ticket::ASSIGNED, Ticket::PLANNED], true))) {
                throw new SubmissionError('GLPI n’a pas confirmé le changement de statut. Actualisez le ticket.');
            }
            if ($accept) {
                // Le commentaire de satisfaction ne figure jamais dans les suivis du ticket.
                $DB->insert('glpi_plugin_vpautosupport_ratings', $ratings + [
                    'tickets_id' => $id, 'users_id' => $uid, 'revision' => $view['revision'],
                    'closedate' => $after->fields['closedate'], 'comment' => $comment,
                ]);
            }
            return ['id' => $id, 'status' => (int) $after->fields['status']];
        });
    }
}
