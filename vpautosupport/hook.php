<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

// Aucun schéma supplémentaire. Les tickets restent des objets GLPI natifs.
function plugin_vpautosupport_install(): bool
{
    return true;
}

function plugin_vpautosupport_uninstall(): bool
{
    return true;
}
