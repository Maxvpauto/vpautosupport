<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

use CommonITILValidation;
use CronTask;
use Ticket;

final class ResolutionTask
{
    private const TABLE = 'glpi_plugin_vpautosupport_cycles';

    public static function cronInfo($name): array
    {
        return ['description' => 'Support VPauto · Rappel à J+5 puis clôture à J+7 des nouvelles résolutions'];
    }

    public static function cycle(int $id): ?array
    {
        global $DB;
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['tickets_id' => $id]]) as $row) {
            return $row;
        }
        return null;
    }

    public static function purged(Ticket $ticket): void
    {
        global $DB;
        $where = ['tickets_id' => (int) $ticket->getID()];
        $DB->delete(self::TABLE, $where);
        $DB->delete('glpi_plugin_vpautosupport_ratings', $where);
    }

    public static function created(Ticket $ticket): void
    {
        if ((int) $ticket->fields['status'] === Ticket::SOLVED) {
            self::track($ticket);
        }
    }

    public static function changed(Ticket $ticket): void
    {
        if (array_key_exists('status', $ticket->oldvalues)
            && (int) $ticket->oldvalues['status'] !== (int) $ticket->fields['status']) {
            self::track($ticket);
        }
    }

    private static function track(Ticket $ticket): void
    {
        global $DB;
        $id = (int) $ticket->getID();
        $DB->delete(self::TABLE, ['tickets_id' => $id]);
        if ((int) $ticket->fields['status'] !== Ticket::SOLVED) {
            return;
        }
        // Lire le statut enregistré. Ne jamais enrôler une date antérieure à l'installation.
        $cycle = bin2hex(random_bytes(16));
        $DB->doQuery("INSERT INTO glpi_plugin_vpautosupport_cycles (tickets_id, cycle, solvedate)
            SELECT t.id, '$cycle', t.solvedate FROM glpi_tickets t
            JOIN glpi_plugin_vpautosupport_settings s ON s.id=1
            WHERE t.id=$id AND t.status=" . Ticket::SOLVED . " AND t.is_deleted=0
            AND t.solvedate IS NOT NULL AND t.solvedate >= s.since");
    }

    private static function due(int $id = 0): array
    {
        global $DB;
        $where = $id ? " AND c.tickets_id=$id" : '';
        $result = $DB->doQuery("SELECT c.tickets_id, c.cycle,
                (c.solvedate <= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS close_now
            FROM glpi_plugin_vpautosupport_cycles c
            JOIN glpi_tickets t ON t.id=c.tickets_id AND t.solvedate=c.solvedate
            JOIN glpi_plugin_vpautosupport_settings s ON s.id=1 AND c.solvedate >= s.since
            WHERE t.status=" . Ticket::SOLVED . " AND t.is_deleted=0
              AND ((c.reminded=0 AND c.solvedate <= DATE_SUB(NOW(), INTERVAL 5 DAY))
                  OR c.solvedate <= DATE_SUB(NOW(), INTERVAL 7 DAY))
              $where ORDER BY c.solvedate, c.tickets_id LIMIT 100");
        $rows = [];
        while ($row = $DB->fetchAssoc($result)) {
            $rows[] = $row;
        }
        return $rows;
    }

    private static function process(array $candidate): int
    {
        global $DB;
        $id = (int) $candidate['tickets_id'];
        return Resolution::locked($id, static function () use ($DB, $id, $candidate) {
            $current = self::due($id)[0] ?? null;
            $ticket = new Ticket();
            if (!$current || $current['cycle'] !== $candidate['cycle'] || !$ticket->getFromDB($id)) {
                return 0;
            }
            $where = ['tickets_id' => $id, 'cycle' => $current['cycle']];
            if ((int) (Resolution::latest($id)['status'] ?? 0) === CommonITILValidation::REFUSED) {
                $DB->delete(self::TABLE, $where);
                return 0;
            }
            if ($current['close_now']) {
                // Comme closeticket, sans approbation au nom du demandeur et sans avis artificiel.
                if (!$ticket->update(['id' => $id, 'status' => Ticket::CLOSED, '_auto_update' => true])
                    || !$ticket->getFromDB($id) || (int) $ticket->fields['status'] !== Ticket::CLOSED) {
                    throw new \RuntimeException('Clôture non confirmée.');
                }
                $DB->delete(self::TABLE, $where);
                return 1;
            }
            $queued = Reminder::enqueue($ticket);
            $DB->update(self::TABLE, ['reminded' => 1], $where);
            return $queued;
        });
    }

    public static function cronVpautoResolve(CronTask $task): int
    {
        if (!\Plugin::isPluginActive('vpautosupport') || !\Session::isCron()) {
            return 0;
        }
        $volume = 0;
        $failed = 0;
        foreach (self::due() as $row) {
            try {
                $volume += self::process($row);
            } catch (\Throwable $e) {
                ++$failed;
                $task->log('Ticket ' . (int) $row['tickets_id'] . ' · opération annulée · ' . get_class($e));
            }
        }
        $task->addVolume($volume);
        return $failed ? -1 : (int) ($volume > 0);
    }
}
