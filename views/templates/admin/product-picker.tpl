{**
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<div class="m4p-dod-picker" data-m4p-dod-picker data-search-url="{$m4pDodPicker.search_url|escape:'html':'UTF-8'}"
  data-products="{$m4pDodPicker.products|escape:'html':'UTF-8'}"
  data-label-up="{l s='Move up' d='Modules.M4pdealofday.Admin'}"
  data-label-down="{l s='Move down' d='Modules.M4pdealofday.Admin'}"
  data-label-remove="{l s='Remove' d='Modules.M4pdealofday.Admin'}"
  data-label-none="{l s='No product found. Check the name or reference.' d='Modules.M4pdealofday.Admin'}">
  <input type="hidden" name="{$m4pDodPicker.name|escape:'html':'UTF-8'}" value="{$m4pDodPicker.value|escape:'html':'UTF-8'}" data-m4p-dod-picker-value>
  <ol class="m4p-dod-picker__list" data-m4p-dod-picker-list></ol>
  <div class="m4p-dod-picker__search">
    <input type="search" class="form-control" autocomplete="off" data-m4p-dod-picker-search
      placeholder="{l s='Search by name or reference' d='Modules.M4pdealofday.Admin'}"
      aria-label="{l s='Search by name or reference' d='Modules.M4pdealofday.Admin'}">
    <ul class="m4p-dod-picker__results" data-m4p-dod-picker-results hidden></ul>
  </div>
</div>
