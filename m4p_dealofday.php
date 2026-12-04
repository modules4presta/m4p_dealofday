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

    private const DEFAULTS = [
        'M4P_DOD_PRODUCTS' => '',
        'M4P_DOD_ROTATION_START' => '',
        'M4P_DOD_CUTOFF' => '14:00',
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
        $this->version = '1.1.2';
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

    // ---- Back office -------------------------------------------------------------------------

    public function getContent(): string
    {
        if (Tools::getValue('action') === 'searchProducts') {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode($this->searchProducts((string) Tools::getValue('q')), JSON_UNESCAPED_UNICODE));
        }
        $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
        $this->context->controller->addJS($this->_path . 'views/js/admin.js');
        $output = Tools::isSubmit('submitM4pDealofday') ? $this->save() : '';

        return $output . $this->renderForm();
    }

    private function save(): string
    {
        $errors = [];
        $dealIds = $this->postedIds('M4P_DOD_PRODUCTS');
        if (count($dealIds) > self::MAX_DEAL_PRODUCTS) {
            $errors[] = $this->trans('Choose at most %max% products for the deal of the day.', ['%max%' => self::MAX_DEAL_PRODUCTS], 'Modules.M4pdealofday.Admin');
        }
        foreach (['M4P_DOD_CUTOFF', 'M4P_DOD_NEXT'] as $key) {
            if (!preg_match(self::TIME_PATTERN, trim((string) Tools::getValue($key)))) {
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
            return $this->displayError(implode('<br>', array_unique($errors)));
        }

        if (implode(',', $dealIds) !== (string) Configuration::get('M4P_DOD_PRODUCTS')) {
            Configuration::updateValue('M4P_DOD_ROTATION_START', date('Y-m-d'));
        }
        Configuration::updateValue('M4P_DOD_PRODUCTS', implode(',', $dealIds));
        Configuration::updateValue('M4P_DOD_CUTOFF', $this->normalizeTime((string) Tools::getValue('M4P_DOD_CUTOFF')));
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

        return $this->displayConfirmation($this->trans('Settings saved.', [], 'Modules.M4pdealofday.Admin'));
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

    private function renderPicker(string $name, array $ids): string
    {
        $this->context->smarty->assign('m4pDodPicker', [
            'name' => $name,
            'value' => implode(',', $ids),
            'products' => json_encode($this->productsByIds($ids), JSON_UNESCAPED_UNICODE),
            'search_url' => $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/product-picker.tpl');
    }

    private function renderForm(): string
    {
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitM4pDealofday';
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->languages = $this->context->controller->getLanguages();
        foreach (array_keys(self::DEFAULTS) as $key) {
            $helper->fields_value[$key] = Tools::getValue($key, Configuration::get($key));
        }
        foreach (self::LANG_KEYS as $key) {
            foreach (Language::getIDs(false) as $idLang) {
                $helper->fields_value[$key][$idLang] = Tools::getValue($key . '_' . $idLang, (string) Configuration::get($key, $idLang));
            }
        }

        $idLang = (int) $this->context->language->id;
        $dealIds = $this->parseIds((string) $helper->fields_value['M4P_DOD_PRODUCTS']);
        $sourceIds = $this->parseIds((string) $helper->fields_value['M4P_DOD_SOURCE_PRODUCTS']);
        $features = [['id' => 0, 'name' => $this->trans('Do not show', [], 'Modules.M4pdealofday.Admin')]];
        foreach (Feature::getFeatures($idLang) as $feature) {
            $features[] = ['id' => (int) $feature['id_feature'], 'name' => $feature['name']];
        }
        $save = ['title' => $this->trans('Save', [], 'Modules.M4pdealofday.Admin')];

        return $helper->generateForm([
            ['form' => [
                'legend' => ['title' => $this->trans('Section', [], 'Modules.M4pdealofday.Admin'), 'icon' => 'icon-tags'],
                'input' => [
                    ['type' => 'text', 'name' => 'M4P_DOD_TITLE', 'lang' => true, 'label' => $this->trans('Title', [], 'Modules.M4pdealofday.Admin')],
                    [
                        'type' => 'text', 'name' => 'M4P_DOD_ALL_LABEL', 'lang' => true,
                        'label' => $this->trans('Link next to the title', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('Leave empty to hide the link.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'text', 'name' => 'M4P_DOD_ALL_URL', 'lang' => true,
                        'label' => $this->trans('Link address', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('A full address or a path such as /pl/promocje. Leave empty for the shop\'s promotions page.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'switch', 'name' => 'M4P_DOD_LOGGED_ONLY', 'is_bool' => true,
                        'label' => $this->trans('Prices for logged-in customers only', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('Visitors who are not logged in see a link to log in instead of the price and the cart button.', [], 'Modules.M4pdealofday.Admin'),
                        'values' => [
                            ['id' => 'logged_only_on', 'value' => 1, 'label' => $this->trans('Yes', [], 'Admin.Global')],
                            ['id' => 'logged_only_off', 'value' => 0, 'label' => $this->trans('No', [], 'Admin.Global')],
                        ],
                    ],
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $this->trans('Deal of the day', [], 'Modules.M4pdealofday.Admin'), 'icon' => 'icon-time'],
                'input' => [
                    [
                        'type' => 'html', 'name' => 'M4P_DOD_PRODUCTS',
                        'label' => $this->trans('Products', [], 'Modules.M4pdealofday.Admin'),
                        'html_content' => $this->renderPicker('M4P_DOD_PRODUCTS', $dealIds),
                        'desc' => $this->rotationDescription($dealIds),
                    ],
                    [
                        'type' => 'text', 'name' => 'M4P_DOD_CUTOFF', 'class' => 'fixed-width-sm',
                        'label' => $this->trans('Orders until', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('The countdown runs to this hour, e.g. 14:00. After it the card shows tomorrow\'s product.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'text', 'name' => 'M4P_DOD_NEXT', 'class' => 'fixed-width-sm',
                        'label' => $this->trans('Next deal from', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('Shown after the countdown ends, e.g. 6:00.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    ['type' => 'text', 'name' => 'M4P_DOD_KICKER_OPEN', 'lang' => true, 'label' => $this->trans('Badge until the cut-off', [], 'Modules.M4pdealofday.Admin')],
                    ['type' => 'text', 'name' => 'M4P_DOD_KICKER_NEXT', 'lang' => true, 'label' => $this->trans('Badge after the cut-off', [], 'Modules.M4pdealofday.Admin')],
                    [
                        'type' => 'text', 'name' => 'M4P_DOD_POOL', 'class' => 'fixed-width-sm',
                        'label' => $this->trans('Quantity on offer today', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('The bar shows how much of it was ordered since midnight. 0: no bar.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                    ['type' => 'text', 'name' => 'M4P_DOD_POOL_UNIT', 'lang' => true, 'class' => 'fixed-width-sm', 'label' => $this->trans('Unit of the quantity', [], 'Modules.M4pdealofday.Admin')],
                    [
                        'type' => 'select', 'name' => 'M4P_DOD_FEATURE_PACK',
                        'label' => $this->trans('Packaging from the feature', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('Its value is shown under the product name.', [], 'Modules.M4pdealofday.Admin'),
                        'options' => ['query' => $features, 'id' => 'id', 'name' => 'name'],
                    ],
                    [
                        'type' => 'select', 'name' => 'M4P_DOD_FEATURE_UNIT',
                        'label' => $this->trans('Price unit from the feature', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('Shown after the price, e.g. "net / kg". Without a value the unit from the product\'s price tab is used.', [], 'Modules.M4pdealofday.Admin'),
                        'options' => ['query' => $features, 'id' => 'id', 'name' => 'name'],
                    ],
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $this->trans('Other promotions', [], 'Modules.M4pdealofday.Admin'), 'icon' => 'icon-list'],
                'input' => [
                    [
                        'type' => 'text', 'name' => 'M4P_DOD_COUNT', 'class' => 'fixed-width-sm',
                        'label' => $this->trans('Number of products next to the deal', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('0: only the deal card. At most %max%.', ['%max%' => self::MAX_PRODUCTS], 'Modules.M4pdealofday.Admin'),
                    ],
                    [
                        'type' => 'select', 'name' => 'M4P_DOD_SOURCE', 'class' => 'js-m4p-dod-source',
                        'label' => $this->trans('Products shown', [], 'Modules.M4pdealofday.Admin'),
                        'options' => ['query' => [
                            ['id' => 'discounted', 'name' => $this->trans('Products with a current discount', [], 'Modules.M4pdealofday.Admin')],
                            ['id' => 'category', 'name' => $this->trans('Products from a category', [], 'Modules.M4pdealofday.Admin')],
                            ['id' => 'products', 'name' => $this->trans('Chosen products', [], 'Modules.M4pdealofday.Admin')],
                        ], 'id' => 'id', 'name' => 'name'],
                    ],
                    [
                        'type' => 'select', 'name' => 'M4P_DOD_SOURCE_CATEGORY', 'form_group_class' => 'js-m4p-dod-source-category',
                        'label' => $this->trans('Category', [], 'Modules.M4pdealofday.Admin'),
                        'desc' => $this->trans('Products in the order set in the category.', [], 'Modules.M4pdealofday.Admin'),
                        'options' => ['query' => $this->categoryOptions($idLang), 'id' => 'id', 'name' => 'name'],
                    ],
                    [
                        'type' => 'html', 'name' => 'M4P_DOD_SOURCE_PRODUCTS', 'form_group_class' => 'js-m4p-dod-source-products',
                        'label' => $this->trans('Chosen products', [], 'Modules.M4pdealofday.Admin'),
                        'html_content' => $this->renderPicker('M4P_DOD_SOURCE_PRODUCTS', $sourceIds),
                        'desc' => $this->trans('Shown in this order; inactive products are skipped.', [], 'Modules.M4pdealofday.Admin'),
                    ],
                ],
                'submit' => $save,
            ]],
        ]);
    }

    private function categoryOptions(int $idLang): array
    {
        $options = [['id' => 0, 'name' => '–']];
        foreach (Category::getCategories($idLang, false, false) as $category) {
            $depth = (int) $category['level_depth'];
            if ($depth < 1) {
                continue;
            }
            $options[] = ['id' => (int) $category['id_category'], 'name' => str_repeat('– ', $depth - 1) . $category['name']];
        }

        return $options;
    }

    private function rotationDescription(array $dealIds): string
    {
        $text = $this->trans('Search by name or reference. The first product is the deal today, the next one tomorrow and so on in a loop; the order starts again from the first product when you change the list. A product without a current discount (a specific price) is skipped for the next one.', [], 'Modules.M4pdealofday.Admin');
        if ($dealIds === []) {
            return $text . ' ' . $this->trans('No product: only the other promotions are shown.', [], 'Modules.M4pdealofday.Admin');
        }
        $names = [];
        foreach ($this->productsByIds($dealIds) as $product) {
            $names[$product['id']] = $product['name'] . ($product['reference'] !== '' ? ' (' . $product['reference'] . ')' : '');
        }
        $today = $this->rotation(new DateTimeImmutable('today'))[0] ?? 0;
        $tomorrow = $this->rotation(new DateTimeImmutable('tomorrow'))[0] ?? 0;

        return $text . ' ' . $this->trans('Today: %today%. Tomorrow: %tomorrow%.', [
            '%today%' => $names[$today] ?? '–',
            '%tomorrow%' => $names[$tomorrow] ?? '–',
        ], 'Modules.M4pdealofday.Admin');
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
        $openTo = $this->secondsOfDay((string) Configuration::get('M4P_DOD_CUTOFF'), 14 * 3600);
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
