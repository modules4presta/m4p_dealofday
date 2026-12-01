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
 * The single deal product becomes the first entry of the product list; the new texts, the source of the other
 * promotions and the features of the card get the values the section showed before.
 *
 * @param M4p_Dealofday $module
 */
function upgrade_module_1_1_0($module): bool
{
    $idProduct = (int) Configuration::get('M4P_DOD_PRODUCT');
    $result = Configuration::updateValue('M4P_DOD_PRODUCTS', $idProduct > 0 ? (string) $idProduct : '')
        && Configuration::updateValue('M4P_DOD_ROTATION_START', date('Y-m-d'))
        && Configuration::updateValue('M4P_DOD_SOURCE', 'discounted')
        && Configuration::updateValue('M4P_DOD_SOURCE_CATEGORY', 0)
        && Configuration::updateValue('M4P_DOD_SOURCE_PRODUCTS', '');
    foreach ($module->defaultFeatureIds() as $key => $idFeature) {
        $result = $result && Configuration::updateValue($key, $idFeature);
    }
    foreach ($module->defaultLangValues() as $key => $values) {
        if (in_array($key, ['M4P_DOD_TITLE', 'M4P_DOD_POOL_UNIT'], true)) {
            continue;
        }
        $result = $result && Configuration::updateValue($key, $values);
    }

    return $result && Configuration::deleteByName('M4P_DOD_PRODUCT');
}
