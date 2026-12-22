<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace GlpiPlugin\Vpautosupport;

/** Seuls les messages de validation contrôlés par le portail sont affichables. */
final class SubmissionError extends \InvalidArgumentException
{
}
