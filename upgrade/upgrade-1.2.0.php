<?php

/**
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * An empty cut-off follows the order cut-off of the shop; a deal whose cut-off equals it starts to follow it.
 */
function upgrade_module_1_2_0($module): bool
{
    if (trim((string) Configuration::get('M4P_DOD_CUTOFF')) !== $module->sharedCutoff()) {
        return true;
    }

    return Configuration::updateValue('M4P_DOD_CUTOFF', '');
}
