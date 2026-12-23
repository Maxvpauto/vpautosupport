<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

use Glpi\Plugin\Hooks;
use GlpiPlugin\Vpautosupport\Portal;

use GlpiPlugin\Vpautosupport\Resolution;
use GlpiPlugin\Vpautosupport\Statistics;
use GlpiPlugin\Vpautosupport\ResolutionTask;

function plugin_init_vpautosupport(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['vpautosupport'] = 'front/check.php';
    $PLUGIN_HOOKS[Hooks::HELPDESK_MENU_ENTRY]['vpautosupport'] = '/front/index.php';
    $PLUGIN_HOOKS[Hooks::HELPDESK_MENU_ENTRY_ICON]['vpautosupport'] = 'ti ti-headset';
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['vpautosupport'] = ['helpdesk' => [Portal::class, Statistics::class]];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['vpautosupport'][ITILFollowup::class] = [Resolution::class, 'guardFollowup'];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['vpautosupport'][Ticket::class] = [Resolution::class, 'guardTicket'];
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['vpautosupport'][Ticket::class] = [ResolutionTask::class, 'created'];
    $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['vpautosupport'][Ticket::class] = [ResolutionTask::class, 'changed'];
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['vpautosupport'][Ticket::class] = [ResolutionTask::class, 'purged'];
}

function plugin_version_vpautosupport(): array
{
    return [
        'name' => 'Support VPauto',
        'version' => '1.1.0',
        'author' => 'VPauto',
        'license' => 'GPLv3+',
        'homepage' => 'https://www.vpauto.fr/',
        'requirements' => [
            'glpi' => ['min' => '11.0.8', 'max' => '11.1.0'],
            'php' => ['min' => '8.2'],
        ],
    ];
}

function plugin_vpautosupport_check_config($verbose = false): bool
{
    return extension_loaded('fileinfo') && extension_loaded('mbstring');
}
