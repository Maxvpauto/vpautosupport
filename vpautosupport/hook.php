<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

use GlpiPlugin\Vpautosupport\ResolutionTask;

function plugin_vpautosupport_install(): bool
{
    global $DB;
    // Aucun balayage des tickets déjà résolus à l’installation.
    $DB->doQuery("CREATE TABLE IF NOT EXISTS glpi_plugin_vpautosupport_cycles (
        tickets_id INT UNSIGNED NOT NULL PRIMARY KEY,
        cycle CHAR(32) NOT NULL,
        solvedate TIMESTAMP NOT NULL,
        reminded TINYINT UNSIGNED NOT NULL DEFAULT 0,
        KEY due (reminded, solvedate)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $DB->doQuery("CREATE TABLE IF NOT EXISTS glpi_plugin_vpautosupport_ratings (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tickets_id INT UNSIGNED NOT NULL,
        users_id INT UNSIGNED NOT NULL,
        revision CHAR(64) NOT NULL,
        closedate TIMESTAMP NOT NULL,
        quality TINYINT UNSIGNED NOT NULL,
        speed TINYINT UNSIGNED NOT NULL,
        comment TEXT NOT NULL,
        UNIQUE KEY once_per_version (tickets_id, revision),
        KEY per_closure (tickets_id, closedate),
        CHECK (quality BETWEEN 1 AND 5 AND speed BETWEEN 1 AND 5)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $DB->doQuery("CREATE TABLE IF NOT EXISTS glpi_plugin_vpautosupport_settings (
        id INT UNSIGNED NOT NULL PRIMARY KEY,
        since TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $DB->doQuery("INSERT IGNORE INTO glpi_plugin_vpautosupport_settings (id) VALUES (1)");
    return (new CronTask())->getFromDBbyName(ResolutionTask::class, 'VpautoResolve')
        || CronTask::register(ResolutionTask::class, 'VpautoResolve', 900, [
            'mode' => CronTask::MODE_INTERNAL, 'state' => CronTask::STATE_WAITING,
        ]);
}

function plugin_vpautosupport_uninstall(): bool
{
    global $DB;
    // Conserver les avis et la date de départ pour un retour arrière.
    if ($DB->tableExists('glpi_plugin_vpautosupport_cycles')) {
        $DB->doQuery('DROP TABLE glpi_plugin_vpautosupport_cycles');
    }
    return CronTask::unregister('vpautosupport');
}
