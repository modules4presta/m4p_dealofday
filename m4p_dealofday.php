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

use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingLazyArray;
use PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;
use PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever;

class M4p_Dealofday extends Module
{
    private const TIME_PATTERN = '/^([01]?\d|2[0-3]):[0-5]\d$/';
    private const MAX_PRODUCTS = 12;
    private const MAX_DEAL_PRODUCTS = 60;
    private const SEARCH_LIMIT = 20;
    private const SOURCES = ['discounted', 'category', 'products'];
    private const PAGE_ID = 'm4p-dealofday';
    private const SUBMIT = 'submitM4pDealofday';
    private const CORE_MODULE = 'm4p_core';
    private const DEFAULT_CUTOFF = '14:00';

    private const DEFAULTS = [
        'M4P_DOD_PRODUCTS' => '',
        'M4P_DOD_ROTATION_START' => '',
        'M4P_DOD_CUTOFF' => '',
        'M4P_DOD_NEXT' => '06:00',
        'M4P_DOD_POOL' => 0,
        'M4P_DOD_COUNT' => 3,
        'M4P_DOD_SOURCE' => 'discounted',
        'M4P_DOD_SOURCE_CATEGORY' => 0,
        'M4P_DOD_SOURCE_PRODUCTS' => '',
        'M4P_DOD_FEATURE_UNIT' => 0,
        'M4P_DOD_FEATURE_PACK' => 0,
        'M4P_DOD_LOGGED_ONLY' => 1,
    ];
    private const LANG_KEYS = ['M4P_DOD_TITLE', 'M4P_DOD_ALL_LABEL', 'M4P_DOD_ALL_URL', 'M4P_DOD_KICKER_OPEN', 'M4P_DOD_KICKER_NEXT', 'M4P_DOD_POOL_UNIT'];
    private const FEATURE_NAMES = [
        'M4P_DOD_FEATURE_UNIT' => ['unit', 'jednostka'],
        'M4P_DOD_FEATURE_PACK' => ['packaging', 'opakowanie'],
    ];

    public function __construct()
    {
        $this->name = 'm4p_dealofday';
        $this->tab = 'front_office_features';
        $this->version = '1.2.0';
        $this->author = 'Modules4Presta';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('Deal of the day', [], 'Modules.M4pdealofday.Admin');
        $this->description = $this->trans('A home page promotions section led by one product with a countdown to the order cut-off and a meter of the quantity ordered today.', [], 'Modules.M4pdealofday.Admin');
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        if (!parent::install() || !$this->registerHook(['displayHome', 'actionFrontControllerSetMedia'])) {
            return false;
        }
        foreach (self::DEFAULTS as $key => $value) {
            Configuration::updateValue($key, $value);
        }
        foreach ($this->defaultFeatureIds() as $key => $idFeature) {
            Configuration::updateValue($key, $idFeature);
        }
        foreach ($this->defaultLangValues() as $key => $values) {
            Configuration::updateValue($key, $values);
        }

        return true;
    }

    public function uninstall(): bool
    {
        foreach (array_merge(array_keys(self::DEFAULTS), self::LANG_KEYS) as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /** Texts of the section in every language, as they read before they could be edited. */
    public function defaultLangValues(): array
    {
        $values = array_fill_keys(self::LANG_KEYS, []);
        foreach (Language::getLanguages(false) as $language) {
            $idLang = (int) $language['id_lang'];
            $locale = $language['locale'];
            $values['M4P_DOD_TITLE'][$idLang] = $this->trans('Promotions', [], 'Modules.M4pdealofday.Shop', $locale);
            $values['M4P_DOD_ALL_LABEL'][$idLang] = $this->trans('All promotions', [], 'Modules.M4pdealofday.Shop', $locale);
            $values['M4P_DOD_ALL_URL'][$idLang] = '';
            $values['M4P_DOD_KICKER_OPEN'][$idLang] = $this->trans('Deal of the day', [], 'Modules.M4pdealofday.Shop', $locale);
            $values['M4P_DOD_KICKER_NEXT'][$idLang] = $this->trans('Tomorrow\'s deal', [], 'Modules.M4pdealofday.Shop', $locale);
            $values['M4P_DOD_POOL_UNIT'][$idLang] = 'kg';
        }

        return $values;
    }

    /** The shop's "Unit" and "Packaging" features, found by their English or Polish name; 0 when missing. */
    public function defaultFeatureIds(): array
    {
        $ids = array_fill_keys(array_keys(self::FEATURE_NAMES), 0);
        foreach (Feature::getFeatures((int) Configuration::get('PS_LANG_DEFAULT')) as $feature) {
            $name = Tools::strtolower(trim((string) $feature['name']));
            foreach (self::FEATURE_NAMES as $key => $accepted) {
                if ($ids[$key] === 0 && in_array($name, $accepted, true)) {
                    $ids[$key] = (int) $feature['id_feature'];
                }
            }
        }

        return $ids;
    }

    public function getContent(): string
    {
        if (Tools::getValue('action') === 'searchProducts') {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode($this->searchProducts((string) Tools::getValue('q')), JSON_UNESCAPED_UNICODE));
        }
        $alerts = [];
        if (Tools::isSubmit(self::SUBMIT)) {
            $errors = $this->save();
            if ($errors === []) {
                Tools::redirectAdmin($this->adminUrl(['saved' => 1]));
            }
            foreach ($errors as $error) {
                $alerts[] = ['type' => 'danger', 'text' => $error];
            }
        }
        if (Tools::getValue('saved')) {
            $alerts[] = ['type' => 'success', 'text' => $this->trans('Settings saved.', [], 'Modules.M4pdealofday.Admin')];
        }

        $controller = $this->context->controller;
        foreach (['m4p-admin', 'admin'] as $file) {
            $controller->addCSS($this->_path . 'views/css/' . $file . '.css?v=' . filemtime(__DIR__ . '/views/css/' . $file . '.css'), 'all');
            $controller->addJS($this->_path . 'views/js/' . $file . '.js?v=' . filemtime(__DIR__ . '/views/js/' . $file . '.js'));
        }
        $this->context->smarty->assign('m4p_page', $this->adminPage($alerts));

        return $this->context->smarty->fetch(__DIR__ . '/views/templates/admin/m4p-admin/page.tpl');
    }

    private function adminUrl(array $params = []): string
    {
        return $this->context->link->getAdminLink('AdminModules', true, [], array_merge(['configure' => $this->name], $params));
    }

    /** @return string[] what to correct; empty when everything was saved */
    private function save(): array
    {
        $errors = [];
        $dealIds = $this->postedIds('M4P_DOD_PRODUCTS');
        if (count($dealIds) > self::MAX_DEAL_PRODUCTS) {
            $errors[] = $this->trans('Choose at most %max% products for the deal of the day.', ['%max%' => self::MAX_DEAL_PRODUCTS], 'Modules.M4pdealofday.Admin');
        }
        foreach (['M4P_DOD_CUTOFF', 'M4P_DOD_NEXT'] as $key) {
            $time = trim((string) Tools::getValue($key));
            if (($time !== '' || $key !== 'M4P_DOD_CUTOFF') && !preg_match(self::TIME_PATTERN, $time)) {
                $errors[] = $this->trans('Enter the hours as HH:MM, e.g. 14:00.', [], 'Modules.M4pdealofday.Admin');
                break;
            }
        }
        $pool = (float) str_replace(',', '.', (string) Tools::getValue('M4P_DOD_POOL'));
        if ($pool < 0) {
            $errors[] = $this->trans('The quantity on offer cannot be negative.', [], 'Modules.M4pdealofday.Admin');
        }
        $source = (string) Tools::getValue('M4P_DOD_SOURCE');
        if (!in_array($source, self::SOURCES, true)) {
            $source = self::DEFAULTS['M4P_DOD_SOURCE'];
        }
        $idCategory = (int) Tools::getValue('M4P_DOD_SOURCE_CATEGORY');
        if ($source === 'category' && !Validate::isLoadedObject(new Category($idCategory))) {
            $errors[] = $this->trans('Choose the category of the other promotions.', [], 'Modules.M4pdealofday.Admin');
        }
        $sourceIds = $this->postedIds('M4P_DOD_SOURCE_PRODUCTS');
        if ($source === 'products' && $sourceIds === []) {
            $errors[] = $this->trans('Choose the products of the other promotions.', [], 'Modules.M4pdealofday.Admin');
        }
        foreach (Language::getIDs(false) as $idLang) {
            $url = trim((string) Tools::getValue('M4P_DOD_ALL_URL_' . $idLang));
            if ($url !== '' && !Validate::isAbsoluteUrl($url) && (strpos($url, '/') !== 0 || strpos($url, '//') === 0)) {
                $errors[] = $this->trans('Enter the link address as a full address (https://...) or a path starting with /.', [], 'Modules.M4pdealofday.Admin');
                break;
            }
        }
        if ($errors !== []) {
            return array_values(array_unique($errors));
        }

        if (implode(',', $dealIds) !== (string) Configuration::get('M4P_DOD_PRODUCTS')) {
            Configuration::updateValue('M4P_DOD_ROTATION_START', date('Y-m-d'));
        }
        Configuration::updateValue('M4P_DOD_PRODUCTS', implode(',', $dealIds));
        $cutoff = trim((string) Tools::getValue('M4P_DOD_CUTOFF'));
        Configuration::updateValue('M4P_DOD_CUTOFF', $cutoff === '' ? '' : $this->normalizeTime($cutoff));
        Configuration::updateValue('M4P_DOD_NEXT', $this->normalizeTime((string) Tools::getValue('M4P_DOD_NEXT')));
        Configuration::updateValue('M4P_DOD_POOL', $pool);
        Configuration::updateValue('M4P_DOD_COUNT', min(self::MAX_PRODUCTS, max(0, (int) Tools::getValue('M4P_DOD_COUNT'))));
        Configuration::updateValue('M4P_DOD_SOURCE', $source);
        Configuration::updateValue('M4P_DOD_SOURCE_CATEGORY', max(0, $idCategory));
        Configuration::updateValue('M4P_DOD_SOURCE_PRODUCTS', implode(',', array_slice($sourceIds, 0, self::MAX_PRODUCTS)));
        Configuration::updateValue('M4P_DOD_FEATURE_UNIT', max(0, (int) Tools::getValue('M4P_DOD_FEATURE_UNIT')));
        Configuration::updateValue('M4P_DOD_FEATURE_PACK', max(0, (int) Tools::getValue('M4P_DOD_FEATURE_PACK')));
        Configuration::updateValue('M4P_DOD_LOGGED_ONLY', (int) (bool) Tools::getValue('M4P_DOD_LOGGED_ONLY'));
        foreach (self::LANG_KEYS as $key) {
            $values = [];
            foreach (Language::getIDs(false) as $idLang) {
                $values[$idLang] = trim((string) Tools::getValue($key . '_' . $idLang));
            }
            Configuration::updateValue($key, $values);
        }

        return [];
    }

    /** Ids of existing products from a picker's comma-separated value, in the chosen order. */
    private function postedIds(string $key): array
    {
        $ids = $this->parseIds((string) Tools::getValue($key));
        if ($ids === []) {
            return [];
        }
        $existing = array_map('intval', array_column(Db::getInstance()->executeS(
            'SELECT id_product FROM `' . _DB_PREFIX_ . 'product` WHERE id_product IN (' . implode(',', $ids) . ')',
        ) ?: [], 'id_product'));

        return array_values(array_intersect($ids, $existing));
    }

    private function parseIds(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $value)), static function (int $id): bool {
            return $id > 0;
        })));
    }

    private function normalizeTime(string $time): string
    {
        [$hours, $minutes] = array_map('intval', explode(':', trim($time)));

        return sprintf('%02d:%02d', $hours, $minutes);
    }

    /** Products whose name or reference contains the query, for the product picker. */
    private function searchProducts(string $query): array
    {
        $query = trim($query);
        if (Tools::strlen($query) < 2) {
            return [];
        }
        $like = pSQL(addcslashes($query, '%_\\'));
        $where = 'pl.name LIKE \'%' . $like . '%\' OR p.reference LIKE \'%' . $like . '%\'';
        if (ctype_digit($query)) {
            $where .= ' OR p.id_product = ' . (int) $query;
        }

        return $this->productSummaries($where, self::SEARCH_LIMIT);
    }

    /** Id, name and reference of the given products in their given order. */
    private function productsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $found = [];
        foreach ($this->productSummaries('p.id_product IN (' . implode(',', array_map('intval', $ids)) . ')', 0) as $row) {
            $found[$row['id']] = $row;
        }

        return array_values(array_filter(array_map(static function (int $id) use ($found): ?array {
            return $found[$id] ?? null;
        }, $ids)));
    }

    private function productSummaries(string $where, int $limit): array
    {
        $idShop = (int) $this->context->shop->id;
        $query = new DbQuery();
        $query->select('p.id_product, p.reference, pl.name')
            ->from('product', 'p')
            ->innerJoin('product_shop', 'ps', 'ps.id_product = p.id_product AND ps.id_shop = ' . $idShop)
            ->innerJoin('product_lang', 'pl', 'pl.id_product = p.id_product AND pl.id_shop = ' . $idShop . ' AND pl.id_lang = ' . (int) $this->context->language->id)
            ->where($where)
            ->orderBy('pl.name');
        if ($limit > 0) {
            $query->limit($limit);
        }

        return array_map(static function (array $row): array {
            return ['id' => (int) $row['id_product'], 'name' => (string) $row['name'], 'reference' => (string) $row['reference']];
        }, Db::getInstance()->executeS($query) ?: []);
    }

    private function adminPage(array $alerts): array
    {
        $languages = [];
        foreach (Language::getLanguages(false) as $language) {
            $languages[] = ['id' => (int) $language['id_lang'], 'iso' => (string) $language['iso_code'], 'name' => (string) $language['name']];
        }
        $enabled = Module::isEnabled($this->name);
        $repository = 'https://github.com/modules4presta/' . $this->name;

        return [
            'id' => self::PAGE_ID,
            'action' => $this->adminUrl(),
            'submit_name' => self::SUBMIT,
            'lang_id' => (int) $this->context->language->id,
            'languages' => $languages,
            'header' => [
                'logo' => $this->_path . 'views/img/brand/m4p-free.svg',
                'mark' => 'DD',
                'name' => $this->displayName,
                'purpose' => $this->trans('Promotions on the home page, led by one product with a countdown to the order cut-off.', [], 'Modules.M4pdealofday.Admin'),
                'version' => $this->version,
                'enabled' => $enabled,
                'status' => $enabled ? $this->trans('Enabled', [], 'Modules.M4pdealofday.Admin') : $this->trans('Disabled', [], 'Modules.M4pdealofday.Admin'),
                'update' => $this->updateState(),
                'links' => [
                    ['label' => $this->trans('Documentation', [], 'Modules.M4pdealofday.Admin'), 'url' => $repository . '#readme'],
                    ['label' => $this->trans('Changes', [], 'Modules.M4pdealofday.Admin'), 'url' => $repository . '/blob/main/CHANGELOG.md'],
                    ['label' => $this->trans('Help', [], 'Modules.M4pdealofday.Admin'), 'url' => $repository . '/issues'],
                ],
            ],
            'tiles' => $this->stateTiles(),
            'alerts' => $alerts,
            'tabs' => [
                ['id' => 'deal', 'label' => $this->trans('Deal of the day', [], 'Modules.M4pdealofday.Admin'), 'cards' => $this->dealCards()],
                ['id' => 'others', 'label' => $this->trans('Other promotions', [], 'Modules.M4pdealofday.Admin'), 'cards' => $this->otherCards()],
                ['id' => 'section', 'label' => $this->trans('Heading and prices', [], 'Modules.M4pdealofday.Admin'), 'cards' => $this->sectionCards()],
            ],
            'i18n' => [
                'state' => $this->trans('Module state', [], 'Modules.M4pdealofday.Admin'),
                'tasks' => $this->trans('Settings', [], 'Modules.M4pdealofday.Admin'),
                'changed' => $this->trans('Changed fields: %count%', [], 'Modules.M4pdealofday.Admin'),
                'saving' => $this->trans('Saving…', [], 'Modules.M4pdealofday.Admin'),
                'discard' => $this->trans('Discard changes', [], 'Modules.M4pdealofday.Admin'),
                'save' => $this->trans('Save changes', [], 'Modules.M4pdealofday.Admin'),
                'select_all' => $this->trans('Select all', [], 'Modules.M4pdealofday.Admin'),
                'selected' => $this->trans('Selected %checked% of %total%', [], 'Modules.M4pdealofday.Admin'),
                'field_language' => $this->trans('Field language', [], 'Modules.M4pdealofday.Admin'),
                'filled' => $this->trans('Filled in', [], 'Modules.M4pdealofday.Admin'),
                'empty' => $this->trans('Empty', [], 'Modules.M4pdealofday.Admin'),
                'empty_languages' => $this->trans('Empty languages: %count%', [], 'Modules.M4pdealofday.Admin'),
                'on' => $this->trans('Yes', [], 'Modules.M4pdealofday.Admin'),
                'off' => $this->trans('No', [], 'Modules.M4pdealofday.Admin'),
            ],
        ];
    }

    /** The posted value after a failed save, otherwise the saved one. */
    private function formValue(string $key): string
    {
        return (string) Tools::getValue($key, Configuration::get($key));
    }

    /** @return array<int, string> */
    private function formLang(string $key): array
    {
        $values = [];
        foreach (Language::getIDs(false) as $idLang) {
            $values[(int) $idLang] = (string) Tools::getValue($key . '_' . $idLang, (string) Configuration::get($key, (int) $idLang));
        }

        return $values;
    }

    /** @return array<int, array<string, mixed>> */
    private function dealCards(): array
    {
        $features = $this->featureOptions();

        return [
            [
                'title' => $this->trans('Products in turn', [], 'Modules.M4pdealofday.Admin'),
                'desc' => $this->trans('The first product is the deal today, the next one tomorrow and so on in a loop; the order starts again from the first product when the list changes. A product without a current discount (a specific price) is skipped for the next one. No product: only the other promotions are shown.', [], 'Modules.M4pdealofday.Admin'),
                'fields' => [$this->pickerField('M4P_DOD_PRODUCTS', $this->trans('Products', [], 'Modules.M4pdealofday.Admin'), '')],
            ],
            [
                'title' => $this->trans('Hours', [], 'Modules.M4pdealofday.Admin'),
                'fields' => [
                    [
                        'type' => 'text', 'narrow' => true, 'name' => 'M4P_DOD_CUTOFF', 'value' => $this->formValue('M4P_DOD_CUTOFF'), 'placeholder' => $this->sharedCutoff(),
                        'label' => $this->trans('Orders until', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('The countdown runs to this hour. After it the card shows tomorrow\'s product. Empty: the order cut-off of the shop (%time%).', ['%time%' => $this->sharedCutoff()], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'text', 'narrow' => true, 'name' => 'M4P_DOD_NEXT', 'value' => $this->formValue('M4P_DOD_NEXT'), 'placeholder' => '06:00',
                        'label' => $this->trans('Next deal from', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('Shown after the countdown ends.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    ['type' => 'ml_text', 'name' => 'M4P_DOD_KICKER_OPEN', 'value' => $this->formLang('M4P_DOD_KICKER_OPEN'), 'label' => $this->trans('Badge until the cut-off', [], 'Modules.M4pdealofday.Admin')],
                    ['type' => 'ml_text', 'name' => 'M4P_DOD_KICKER_NEXT', 'value' => $this->formLang('M4P_DOD_KICKER_NEXT'), 'label' => $this->trans('Badge after the cut-off', [], 'Modules.M4pdealofday.Admin')],
                ],
            ],
            [
                'title' => $this->trans('Ordered today', [], 'Modules.M4pdealofday.Admin'),
                'desc' => $this->trans('A bar under the product shows how much of the quantity on offer was ordered since midnight.', [], 'Modules.M4pdealofday.Admin'),
                'fields' => [
                    [
                        'type' => 'number', 'name' => 'M4P_DOD_POOL', 'value' => $this->formValue('M4P_DOD_POOL'), 'min' => 0,
                        'label' => $this->trans('Quantity on offer today', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('0: no bar.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    ['type' => 'ml_text', 'name' => 'M4P_DOD_POOL_UNIT', 'value' => $this->formLang('M4P_DOD_POOL_UNIT'), 'label' => $this->trans('Unit of the quantity', [], 'Modules.M4pdealofday.Admin')],
                ],
            ],
            [
                'title' => $this->trans('Product details on the card', [], 'Modules.M4pdealofday.Admin'),
                'fields' => [
                    [
                        'type' => 'select', 'name' => 'M4P_DOD_FEATURE_PACK', 'value' => $this->formValue('M4P_DOD_FEATURE_PACK'), 'options' => $features,
                        'label' => $this->trans('Packaging from the feature', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('Its value is shown under the product name.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'select', 'name' => 'M4P_DOD_FEATURE_UNIT', 'value' => $this->formValue('M4P_DOD_FEATURE_UNIT'), 'options' => $features,
                        'label' => $this->trans('Price unit from the feature', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('Shown after the price, e.g. "net / kg". Without a value the unit from the product\'s price tab is used.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                ],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function otherCards(): array
    {
        return [[
            'title' => $this->trans('Products next to the deal', [], 'Modules.M4pdealofday.Admin'),
            'fields' => [
                [
                    'type' => 'number', 'name' => 'M4P_DOD_COUNT', 'value' => $this->formValue('M4P_DOD_COUNT'), 'min' => 0, 'max' => self::MAX_PRODUCTS,
                    'label' => $this->trans('Number of products', [], 'Modules.M4pdealofday.Admin'),
                    'help' => $this->trans('0: only the deal card. At most %max%.', ['%max%' => self::MAX_PRODUCTS], 'Modules.M4pdealofday.Admin'),
                ],
                [
                    'type' => 'select', 'name' => 'M4P_DOD_SOURCE', 'value' => $this->formValue('M4P_DOD_SOURCE'), 'options' => $this->sourceOptions(),
                    'label' => $this->trans('Products shown', [], 'Modules.M4pdealofday.Admin'),
                ],
                [
                    'type' => 'select', 'name' => 'M4P_DOD_SOURCE_CATEGORY', 'value' => $this->formValue('M4P_DOD_SOURCE_CATEGORY'),
                    'options' => $this->categoryOptions((int) $this->context->language->id),
                    'label' => $this->trans('Category', [], 'Modules.M4pdealofday.Admin'),
                    'help' => $this->trans('Products in the order set in the category.', [], 'Modules.M4pdealofday.Admin'),
                ],
                $this->pickerField('M4P_DOD_SOURCE_PRODUCTS', $this->trans('Chosen products', [], 'Modules.M4pdealofday.Admin'), $this->trans('Shown in this order; inactive products are skipped.', [], 'Modules.M4pdealofday.Admin')),
            ],
        ]];
    }

    /** @return array<int, array<string, mixed>> */
    private function sectionCards(): array
    {
        return [
            [
                'title' => $this->trans('Section heading', [], 'Modules.M4pdealofday.Admin'),
                'fields' => [
                    ['type' => 'ml_text', 'name' => 'M4P_DOD_TITLE', 'value' => $this->formLang('M4P_DOD_TITLE'), 'label' => $this->trans('Title', [], 'Modules.M4pdealofday.Admin')],
                    [
                        'type' => 'ml_text', 'name' => 'M4P_DOD_ALL_LABEL', 'value' => $this->formLang('M4P_DOD_ALL_LABEL'),
                        'label' => $this->trans('Link next to the title', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('Empty: no link.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'ml_text', 'name' => 'M4P_DOD_ALL_URL', 'value' => $this->formLang('M4P_DOD_ALL_URL'),
                        'label' => $this->trans('Link address', [], 'Modules.M4pdealofday.Admin'),
                        'help' => $this->trans('A full address or a path such as /pl/promocje. Empty: the shop\'s promotions page.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                ],
            ],
            [
                'title' => $this->trans('Prices', [], 'Modules.M4pdealofday.Admin'),
                'layout' => 'rows',
                'fields' => [[
                    'type' => 'switch', 'name' => 'M4P_DOD_LOGGED_ONLY', 'value' => (int) $this->formValue('M4P_DOD_LOGGED_ONLY'),
                    'label' => $this->trans('Prices for logged-in customers only', [], 'Modules.M4pdealofday.Admin'),
                    'help' => $this->trans('Visitors who are not logged in see a link to log in instead of the price and the cart button.', [], 'Modules.M4pdealofday.Admin'),
                ]],
            ],
        ];
    }

    private function pickerField(string $name, string $label, string $help): array
    {
        $ids = $this->parseIds($this->formValue($name));
        $this->context->smarty->assign('m4pDodPicker', [
            'id' => self::PAGE_ID . '-' . $name,
            'name' => $name,
            'label' => $label,
            'help' => $help,
            'value' => implode(',', $ids),
            'products' => json_encode($this->productsByIds($ids), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
            'search_url' => $this->adminUrl(),
        ]);

        return ['type' => 'html', 'html' => $this->context->smarty->fetch(__DIR__ . '/views/templates/admin/product-picker.tpl')];
    }

    /** @return array<int, array{value: string, label: string}> */
    private function sourceOptions(): array
    {
        return [
            ['value' => 'discounted', 'label' => $this->trans('Products with a current discount', [], 'Modules.M4pdealofday.Admin')],
            ['value' => 'category', 'label' => $this->trans('Products from a category', [], 'Modules.M4pdealofday.Admin')],
            ['value' => 'products', 'label' => $this->trans('Chosen products', [], 'Modules.M4pdealofday.Admin')],
        ];
    }

    /** @return array<int, array{value: string, label: string}> */
    private function featureOptions(): array
    {
        $options = [['value' => '0', 'label' => $this->trans('Do not show', [], 'Modules.M4pdealofday.Admin')]];
        foreach (Feature::getFeatures((int) $this->context->language->id) as $feature) {
            $options[] = ['value' => (string) (int) $feature['id_feature'], 'label' => (string) $feature['name']];
        }

        return $options;
    }

    /** @return array<int, array{value: string, label: string}> */
    private function categoryOptions(int $idLang): array
    {
        $options = [['value' => '0', 'label' => '–']];
        foreach (Category::getCategories($idLang, false, false) as $category) {
            $depth = (int) $category['level_depth'];
            if ($depth < 1) {
                continue;
            }
            $options[] = ['value' => (string) (int) $category['id_category'], 'label' => str_repeat('– ', $depth - 1) . $category['name']];
        }

        return $options;
    }

    /**
     * Update line of the header from m4p_core's update check; null hides it when m4p_core is not there.
     *
     * @return array{type: string, label: string, url: string}|null
     */
    private function updateState(): ?array
    {
        if (!Module::isEnabled(self::CORE_MODULE)) {
            return null;
        }
        Module::getInstanceByName(self::CORE_MODULE);
        if (!class_exists('M4pCoreUpdates')) {
            return null;
        }
        foreach (M4pCoreUpdates::components() as $row) {
            if ($row['theme'] || $row['name'] !== $this->name) {
                continue;
            }
            if ($row['state'] === M4pCoreUpdates::STATE_UPDATE) {
                return ['type' => 'info', 'label' => $this->trans('Version %version% available', ['%version%' => $row['available']], 'Modules.M4pdealofday.Admin'), 'url' => (string) $row['url']];
            }
            if ($row['state'] === M4pCoreUpdates::STATE_CURRENT) {
                return ['type' => 'success', 'label' => $this->trans('Up to date', [], 'Modules.M4pdealofday.Admin'), 'url' => ''];
            }
        }

        return ['type' => 'neutral', 'label' => $this->trans('Updates: not checked', [], 'Modules.M4pdealofday.Admin'), 'url' => ''];
    }

    /** @return array<int, array<string, mixed>> */
    private function stateTiles(): array
    {
        $info = $this->trans('Information', [], 'Modules.M4pdealofday.Admin');
        $names = [];
        foreach ($this->productsByIds($this->parseIds((string) Configuration::get('M4P_DOD_PRODUCTS'))) as $product) {
            $names[$product['id']] = $product['name'];
        }
        $today = $this->rotation(new DateTimeImmutable('today'))[0] ?? 0;
        $tomorrow = $this->rotation(new DateTimeImmutable('tomorrow'))[0] ?? 0;
        $window = $this->dealWindow();
        $count = (int) Configuration::get('M4P_DOD_COUNT');
        $sources = array_column($this->sourceOptions(), 'label', 'value');

        return [
            [
                'label' => $this->trans('Deal of the day today', [], 'Modules.M4pdealofday.Admin'),
                'value' => $names[$today] ?? $this->trans('None', [], 'Modules.M4pdealofday.Admin'),
                'note' => isset($names[$tomorrow]) && count($names) > 1 ? $this->trans('Tomorrow: %name%', ['%name%' => $names[$tomorrow]], 'Modules.M4pdealofday.Admin') : '',
                'state' => isset($names[$today]) ? 'ok' : 'empty',
                'state_label' => $info,
            ],
            [
                'label' => $this->trans('Orders until', [], 'Modules.M4pdealofday.Admin'),
                'value' => $this->formatHour($window['to']),
                'note' => $this->trans('Next deal from %time%', ['%time%' => $this->formatHour($window['from'])], 'Modules.M4pdealofday.Admin')
                    . ((string) Configuration::get('M4P_DOD_CUTOFF') === '' ? ' – ' . $this->trans('cut-off of the shop', [], 'Modules.M4pdealofday.Admin') : ''),
                'url' => (string) Configuration::get('M4P_DOD_CUTOFF') === '' ? $this->coreSettingsUrl() : '',
                'state' => 'ok', 'state_label' => $info,
            ],
            [
                'label' => $this->trans('Other promotions', [], 'Modules.M4pdealofday.Admin'),
                'value' => $count,
                'note' => $count ? (string) ($sources[(string) Configuration::get('M4P_DOD_SOURCE')] ?? '') : '',
                'state' => $count ? 'ok' : 'empty', 'state_label' => $info,
            ],
        ];
    }

    /** The deal's own cut-off, else the order cut-off of the shop. */
    private function cutoff(): string
    {
        $own = trim((string) Configuration::get('M4P_DOD_CUTOFF'));

        return preg_match(self::TIME_PATTERN, $own) ? $own : $this->sharedCutoff();
    }

    /** The order cut-off set in m4p_core for the whole shop; 14:00 without it. */
    public function sharedCutoff(): string
    {
        $cutoff = Module::isEnabled(self::CORE_MODULE) ? trim((string) Configuration::get('M4P_CORE_ORDER_CUTOFF')) : '';

        return preg_match(self::TIME_PATTERN, $cutoff) ? $cutoff : self::DEFAULT_CUTOFF;
    }

    private function coreSettingsUrl(): string
    {
        if (!Module::isEnabled(self::CORE_MODULE) || !Tab::getIdFromClassName('AdminM4pCoreSettings')) {
            return '';
        }

        return $this->context->link->getAdminLink('AdminM4pCoreSettings', true, [], ['section' => 'delivery']);
    }

    // ---- Front office ------------------------------------------------------------------------

    public function hookActionFrontControllerSetMedia(): void
    {
        if (($this->context->controller->php_self ?? '') !== 'index') {
            return;
        }
        $base = 'modules/' . $this->name . '/views/';
        $this->context->controller->registerStylesheet('m4p-dealofday', $base . 'css/front.css', [
            'media' => 'all', 'priority' => 150, 'version' => (string) filemtime(__DIR__ . '/views/css/front.css'),
        ]);
        // In the head with defer: the theme may delay bottom scripts until the first interaction.
        $this->context->controller->registerJavascript('m4p-dealofday', $base . 'js/front.js', [
            'position' => 'head', 'priority' => 150, 'attributes' => 'defer', 'version' => (string) filemtime(__DIR__ . '/views/js/front.js'),
        ]);
    }

    public function hookDisplayHome(): string
    {
        $idLang = (int) $this->context->language->id;
        $window = $this->dealWindow();
        $day = new DateTimeImmutable($window['now'] >= $window['to'] ? 'tomorrow' : 'today');
        $deal = $this->dealProduct($day);
        $products = $this->otherPromotions($deal ? (int) $deal['id_product'] : 0);
        if (!$deal && !$products) {
            return '';
        }
        $allUrl = (string) Configuration::get('M4P_DOD_ALL_URL', $idLang);

        $this->context->smarty->assign('m4pDeal', [
            'title' => (string) Configuration::get('M4P_DOD_TITLE', $idLang),
            'all_label' => (string) Configuration::get('M4P_DOD_ALL_LABEL', $idLang),
            'all_url' => $allUrl !== '' ? $allUrl : $this->context->link->getPageLink('prices-drop'),
            'deal' => $deal ? $this->dealCard($deal, $window) : null,
            'products' => $products,
            'theme_icons' => $this->context->smarty->templateExists('_partials/icon.tpl'),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/deal.tpl');
    }

    /** Deal product ids in the order they are tried on the given day: the day's product first. */
    private function rotation(DateTimeImmutable $day): array
    {
        $ids = $this->parseIds((string) Configuration::get('M4P_DOD_PRODUCTS'));
        $count = count($ids);
        if ($count < 2) {
            return $ids;
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', (string) Configuration::get('M4P_DOD_ROTATION_START')) ?: $day;
        $index = (((int) $start->diff($day)->format('%r%a')) % $count + $count) % $count;

        return array_merge(array_slice($ids, $index), array_slice($ids, 0, $index));
    }

    /** The day's product from the list, presented, or the next one that is on sale with a current discount. */
    private function dealProduct(DateTimeImmutable $day): ?ProductListingLazyArray
    {
        foreach ($this->rotation($day) as $idProduct) {
            if (!$this->isListed($idProduct)) {
                continue;
            }
            $deal = $this->present([['id_product' => $idProduct]])[0] ?? null;
            if ($deal && !empty($deal['has_discount'])) {
                return $deal;
            }
        }

        return null;
    }

    private function isListed(int $idProduct): bool
    {
        $product = new Product($idProduct, false, (int) $this->context->language->id);

        return Validate::isLoadedObject($product) && $product->active && in_array($product->visibility, ['both', 'catalog'], true)
            && $product->isAssociatedToShop((int) $this->context->shop->id);
    }

    private function otherPromotions(int $excludedId): array
    {
        $count = (int) Configuration::get('M4P_DOD_COUNT');
        if ($count <= 0) {
            return [];
        }
        $rows = array_slice(array_values(array_filter($this->otherPromotionRows($count + 1), static function (array $row) use ($excludedId): bool {
            return (int) $row['id_product'] !== $excludedId;
        })), 0, $count);

        $presented = $this->present($rows);
        foreach ($presented as $product) {
            $ends = $this->discountEnd($product);
            if ($ends !== '') {
                $product['m4p_deal_ends'] = $ends;
            }
        }

        return $presented;
    }

    private function otherPromotionRows(int $limit): array
    {
        $idLang = (int) $this->context->language->id;
        switch ((string) Configuration::get('M4P_DOD_SOURCE')) {
            case 'category':
                $category = new Category((int) Configuration::get('M4P_DOD_SOURCE_CATEGORY'), $idLang);

                return Validate::isLoadedObject($category) && $category->active
                    ? ($category->getProducts($idLang, 1, $limit, 'position') ?: [])
                    : [];
            case 'products':
                $rows = [];
                foreach ($this->parseIds((string) Configuration::get('M4P_DOD_SOURCE_PRODUCTS')) as $idProduct) {
                    if (count($rows) >= $limit) {
                        break;
                    }
                    if ($this->isListed($idProduct)) {
                        $rows[] = ['id_product' => $idProduct];
                    }
                }

                return $rows;
            default:
                return Product::getPricesDrop($idLang, 0, $limit) ?: [];
        }
    }

    /** The day the product's current discount ends, as "until d.m", or '' when it has no end date. */
    private function discountEnd($product): string
    {
        $to = (string) ($product['specific_prices']['to'] ?? '');
        $time = strpos($to, '0000-00-00') === 0 ? false : strtotime($to);
        if (!$time) {
            return '';
        }

        $date = class_exists('M4pCoreDates') ? M4pCoreDates::day($time) : date('j.m', $time);

        return $this->trans('until %date%', ['%date%' => $date], 'Modules.M4pdealofday.Shop');
    }

    private function present(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $assembler = new ProductAssembler($this->context);
        $presenterFactory = new ProductPresenterFactory($this->context);
        $presenter = new ProductListingPresenter(
            new ImageRetriever($this->context->link),
            $this->context->link,
            new PriceFormatter(),
            new ProductColorsRetriever(),
            $this->context->getTranslator(),
        );
        $settings = $presenterFactory->getPresentationSettings();

        $presented = [];
        foreach ($assembler->assembleProducts($rows) as $row) {
            $presented[] = $presenter->present($settings, $row, $this->context->language);
        }

        return $presented;
    }

    private function dealCard(ProductListingLazyArray $deal, array $window): array
    {
        $idLang = (int) $this->context->language->id;
        $showPrice = !empty($deal['show_price'])
            && (!Configuration::get('M4P_DOD_LOGGED_ONLY') || $this->context->customer->isLogged());
        $pool = (float) Configuration::get('M4P_DOD_POOL');
        $ordered = $pool > 0 ? $this->orderedToday((int) $deal['id_product']) : 0.0;
        $features = $this->featureValues($deal['features'] ?? []);
        $unit = $features[(int) Configuration::get('M4P_DOD_FEATURE_UNIT')] ?? '';

        return [
            'product' => $deal,
            'show_price' => $showPrice,
            'can_buy' => $showPrice && !empty($deal['add_to_cart_url']),
            'tax_label' => Product::getTaxCalculationMethod((int) $this->context->customer->id) === PS_TAX_EXC
                ? $this->trans('net', [], 'Modules.M4pdealofday.Shop')
                : $this->trans('gross', [], 'Modules.M4pdealofday.Shop'),
            'unit' => $unit !== '' ? $unit : (string) ($deal['unity'] ?? ''),
            'pack' => $features[(int) Configuration::get('M4P_DOD_FEATURE_PACK')] ?? '',
            'pool' => $pool > 0 ? [
                'total' => $this->formatQuantity($pool),
                'ordered' => $this->formatQuantity(min($ordered, $pool)),
                'percent' => (int) round(min(1, $ordered / $pool) * 100),
                'unit' => (string) Configuration::get('M4P_DOD_POOL_UNIT', $idLang),
            ] : null,
            'clock' => $this->clock($window),
            'refresh' => count($this->parseIds((string) Configuration::get('M4P_DOD_PRODUCTS'))) > 1,
            'ends' => $this->discountEnd($deal),
            'theme_qty' => $this->context->smarty->templateExists('components/qty-input.tpl'),
            'login_url' => $this->context->link->getPageLink('authentication', null, null, ['back' => $deal['url']]),
        ];
    }

    /** The product's feature values by feature id; the first value wins for a feature with several. */
    private function featureValues(array $features): array
    {
        $values = [];
        foreach ($features as $feature) {
            $idFeature = (int) ($feature['id_feature'] ?? 0);
            if ($idFeature > 0 && !isset($values[$idFeature])) {
                $values[$idFeature] = (string) $feature['value'];
            }
        }

        return $values;
    }

    /** Quantity of the product in today's orders of this shop, cancelled and failed orders left out. */
    private function orderedToday(int $idProduct): float
    {
        $excludedStates = array_filter([(int) Configuration::get('PS_OS_CANCELED'), (int) Configuration::get('PS_OS_ERROR')]);
        $query = new DbQuery();
        $query->select('SUM(od.product_quantity)')
            ->from('order_detail', 'od')
            ->innerJoin('orders', 'o', 'o.id_order = od.id_order')
            ->where('od.product_id = ' . $idProduct)
            ->where('o.id_shop = ' . (int) $this->context->shop->id)
            ->where('o.date_add >= CURDATE()');
        if ($excludedStates) {
            $query->where('o.current_state NOT IN (' . implode(',', $excludedStates) . ')');
        }

        return (float) Db::getInstance()->getValue($query);
    }

    private function formatQuantity(float $quantity): string
    {
        $decimals = floor($quantity) === $quantity ? 0 : 1;

        return number_format($quantity, $decimals, ',', "\u{00A0}");
    }

    /** Seconds after midnight: when the deal opens, when orders close and now. */
    private function dealWindow(): array
    {
        $openFrom = $this->secondsOfDay((string) Configuration::get('M4P_DOD_NEXT'), 6 * 3600);
        $openTo = $this->secondsOfDay($this->cutoff(), 14 * 3600);
        if ($openTo <= $openFrom) {
            $openFrom = 0;
        }

        return ['from' => $openFrom, 'to' => $openTo, 'now' => time() - strtotime('today')];
    }

    /**
     * The deal is open from the next-deal hour to the cut-off. While open the clock counts down to the cut-off;
     * outside it the card shows when the next deal starts. The script switches between the two from the seconds
     * the server rendered, so the visitor's clock and time zone do not matter.
     */
    private function clock(array $window): array
    {
        $idLang = (int) $this->context->language->id;
        ['from' => $openFrom, 'to' => $openTo, 'now' => $now] = $window;
        $open = $now >= $openFrom && $now < $openTo;
        $beforeStart = $now < $openFrom;
        $toClose = $open ? $openTo - $now : 0;
        $toOpen = $open ? 0 : ($beforeStart ? $openFrom - $now : 86400 - $now + $openFrom);
        $hours = intdiv($toClose, 3600);
        $minutes = intdiv($toClose % 3600, 60);
        $seconds = $toClose % 60;
        $start = $this->formatHour($openFrom);

        $texts = [
            'kicker_open' => (string) Configuration::get('M4P_DOD_KICKER_OPEN', $idLang),
            'kicker_tomorrow' => (string) Configuration::get('M4P_DOD_KICKER_NEXT', $idLang),
            'open_label' => $this->trans('until %time% today', ['%time%' => $this->formatHour($openTo)], 'Modules.M4pdealofday.Shop'),
            'closed_text' => $this->trans('from %time%', ['%time%' => $start], 'Modules.M4pdealofday.Shop'),
            'hours' => $this->trans('orders %from%–%to%', ['%from%' => $start, '%to%' => $this->formatHour($openTo)], 'Modules.M4pdealofday.Shop'),
        ];

        return $texts + [
            'open' => $open,
            'to_close' => $toClose,
            'to_open' => $toOpen,
            'open_length' => $openTo - $openFrom,
            'kicker' => $open || $beforeStart ? $texts['kicker_open'] : $texts['kicker_tomorrow'],
            'text' => $open ? sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds) : $texts['closed_text'],
            'datetime' => $open ? sprintf('PT%dH%dM%dS', $hours, $minutes, $seconds) : '',
            'label' => $open ? $texts['open_label'] : '',
        ];
    }

    /** "HH:MM" as seconds after midnight; the fallback for an empty or broken value. */
    private function secondsOfDay(string $time, int $fallback): int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $match) || (int) $match[1] > 23 || (int) $match[2] > 59) {
            return $fallback;
        }

        return (int) $match[1] * 3600 + (int) $match[2] * 60;
    }

    private function formatHour(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}
